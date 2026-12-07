<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class Mailer
{
    public function __construct(private array $config)
    {
    }

    public function send(string $to, string $subject, string $html): void
    {
        if (trim($to) === '') {
            return;
        }

        try {
            $this->sendViaSmtp($to, $subject, $html);
        } catch (\Throwable $exception) {
            $this->logMail($to, $subject, $html, $exception->getMessage());
        }
    }

    private function sendViaSmtp(string $to, string $subject, string $html): void
    {
        $smtp = $this->config['smtp'] ?? null;
        if (!$smtp) {
            throw new RuntimeException('SMTP configuration missing.');
        }

        $socket = @stream_socket_client(
            sprintf('tcp://%s:%d', $smtp['host'], $smtp['port']),
            $errorNumber,
            $errorMessage,
            (float) ($smtp['timeout'] ?? 15),
        );

        if (!$socket) {
            throw new RuntimeException(sprintf('SMTP connection failed: %s (%d)', $errorMessage, $errorNumber));
        }

        stream_set_timeout($socket, (int) ($smtp['timeout'] ?? 15));

        try {
            $this->expect($socket, [220]);
            $ehloHost = (string) ($smtp['ehlo_host'] ?? 'localhost');
            $this->command($socket, 'EHLO ' . $ehloHost, [250]);

            if (($smtp['encryption'] ?? '') === 'tls') {
                $this->command($socket, 'STARTTLS', [220]);
                $cryptoEnabled = @stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($cryptoEnabled !== true) {
                    throw new RuntimeException('Unable to enable TLS for SMTP connection.');
                }
                $this->command($socket, 'EHLO ' . $ehloHost, [250]);
            }

            $this->command($socket, 'AUTH LOGIN', [334]);
            $this->command($socket, base64_encode((string) $smtp['username']), [334]);
            $this->command($socket, base64_encode((string) $smtp['password']), [235]);

            $this->command($socket, 'MAIL FROM:<' . $this->config['from_email'] . '>', [250]);
            $this->command($socket, 'RCPT TO:<' . $to . '>', [250, 251]);
            $this->command($socket, 'DATA', [354]);

            $headers = [
                'Date: ' . date(DATE_RFC2822),
                'From: ' . $this->config['from_name'] . ' <' . $this->config['from_email'] . '>',
                'To: <' . $to . '>',
                'Subject: ' . $this->encodeHeader($subject),
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'Content-Transfer-Encoding: 8bit',
            ];

            $message = implode("\r\n", $headers) . "\r\n\r\n" . $this->dotStuff($html) . "\r\n.";
            fwrite($socket, $message . "\r\n");
            $this->expect($socket, [250]);
            $this->command($socket, 'QUIT', [221]);
        } finally {
            fclose($socket);
        }
    }

    private function command($socket, string $command, array $expectedCodes): string
    {
        fwrite($socket, $command . "\r\n");
        return $this->expect($socket, $expectedCodes);
    }

    private function expect($socket, array $expectedCodes): string
    {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }

        if ($response === '') {
            throw new RuntimeException('SMTP server returned an empty response.');
        }

        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $expectedCodes, true)) {
            throw new RuntimeException('SMTP error: ' . trim($response));
        }

        return $response;
    }

    private function encodeHeader(string $value): string
    {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }

    private function dotStuff(string $body): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", $body);
        $stuffed = preg_replace('/^\./m', '..', $normalized);
        return str_replace("\n", "\r\n", (string) $stuffed);
    }

    private function logMail(string $to, string $subject, string $html, string $error): void
    {
        $logDir = rtrim((string) ($this->config['log_dir'] ?? ''), '/');
        if ($logDir === '') {
            return;
        }

        if (!is_dir($logDir) && !mkdir($logDir, 0755, true) && !is_dir($logDir)) {
            return;
        }

        $file = sprintf(
            '%s/%s-%s.html',
            $logDir,
            date('Ymd-His'),
            preg_replace('/[^a-z0-9]+/i', '-', $to)
        );

        file_put_contents(
            $file,
            "<h3>To: {$to}</h3><h4>Subject: {$subject}</h4><p>SMTP delivery failed: " . htmlspecialchars($error, ENT_QUOTES, 'UTF-8') . "</p>{$html}"
        );
    }
}
