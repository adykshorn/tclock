<?php

declare(strict_types=1);

function abort(int $code, string $message): never
{
    http_response_code($code);
    echo $message;
    exit;
}

function redirect_to(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function old(string $key, mixed $default = null): mixed
{
    return $_SESSION['_old'][$key] ?? $default;
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['_flash'][$key] = $message;
        return null;
    }

    $value = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $value;
}

function remember_old_input(array $input): void
{
    $_SESSION['_old'] = $input;
}

function clear_old_input(): void
{
    unset($_SESSION['_old']);
}

function request_path(): string
{
    return parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
}

function full_url(string $path): string
{
    global $config;
    return rtrim($config['app']['base_url'], '/') . $path;
}

function format_datetime(?string $datetime, string $format = 'M j, Y g:i A'): string
{
    if (!$datetime) {
        return '—';
    }

    return (new DateTimeImmutable($datetime))->format($format);
}

function badge_class(string $status): string
{
    return match ($status) {
        'approved' => 'success',
        'denied', 'deleted' => 'danger',
        'pending' => 'warning',
        default => 'secondary',
    };
}

function request_ip(): ?string
{
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? null,
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
        $_SERVER['REMOTE_ADDR'] ?? null,
    ];

    foreach ($candidates as $candidate) {
        if (!$candidate) {
            continue;
        }

        foreach (explode(',', $candidate) as $part) {
            $ip = trim($part);
            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
    }

    return null;
}

function ip_in_cidr(string $ip, string $cidr): bool
{
    if (!str_contains($cidr, '/')) {
        return $ip === $cidr;
    }

    [$subnet, $prefixLength] = explode('/', $cidr, 2);
    if (!is_numeric($prefixLength)) {
        return false;
    }

    $ipBinary = @inet_pton($ip);
    $subnetBinary = @inet_pton($subnet);
    if ($ipBinary === false || $subnetBinary === false || strlen($ipBinary) !== strlen($subnetBinary)) {
        return false;
    }

    $prefix = (int) $prefixLength;
    $maxPrefix = strlen($ipBinary) * 8;
    if ($prefix < 0 || $prefix > $maxPrefix) {
        return false;
    }

    $bytes = intdiv($prefix, 8);
    $bits = $prefix % 8;

    if ($bytes > 0 && substr($ipBinary, 0, $bytes) !== substr($subnetBinary, 0, $bytes)) {
        return false;
    }

    if ($bits === 0) {
        return true;
    }

    $mask = (0xFF << (8 - $bits)) & 0xFF;

    return (ord($ipBinary[$bytes]) & $mask) === (ord($subnetBinary[$bytes]) & $mask);
}

function is_local_network_ip(?string $ip): bool
{
    if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }

    $localRanges = [
        '10.0.0.0/8',
        '172.16.0.0/12',
        '192.168.0.0/16',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '::1/128',
        'fc00::/7',
        'fe80::/10',
    ];

    foreach ($localRanges as $range) {
        if (ip_in_cidr($ip, $range)) {
            return true;
        }
    }

    return false;
}

function parse_ip_allow_list(?string $value): array
{
    $entries = preg_split('/[\s,]+/', trim((string) $value)) ?: [];

    return array_values(array_filter(array_unique(array_map('trim', $entries)), static fn (string $entry): bool => $entry !== ''));
}

function is_valid_ip_allow_entry(string $entry): bool
{
    if (str_contains($entry, '/')) {
        [$subnet, $prefixLength] = explode('/', $entry, 2);
        if (!filter_var($subnet, FILTER_VALIDATE_IP) || !is_numeric($prefixLength)) {
            return false;
        }

        $binary = @inet_pton($subnet);
        if ($binary === false) {
            return false;
        }

        $maxPrefix = strlen($binary) * 8;
        $prefix = (int) $prefixLength;

        return $prefix >= 0 && $prefix <= $maxPrefix;
    }

    return filter_var($entry, FILTER_VALIDATE_IP) !== false;
}

function is_public_ip(?string $ip): bool
{
    if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }

    return !is_local_network_ip($ip);
}

function ip_is_allowed_for_login(?string $ip, array $allowList, bool $allowAllPublicIps = false, array $blockedList = []): bool
{
    if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }

    if (is_local_network_ip($ip)) {
        return true;
    }

    foreach ($blockedList as $entry) {
        if (ip_in_cidr($ip, $entry)) {
            return false;
        }
    }

    if ($allowAllPublicIps && is_public_ip($ip)) {
        return true;
    }

    foreach ($allowList as $entry) {
        if (ip_in_cidr($ip, $entry)) {
            return true;
        }
    }

    return false;
}
