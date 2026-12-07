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

function slugify(string $value): string
{
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    return trim($value, '-');
}

function current_url_path(): string
{
    return parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
}

function request_scheme(): string
{
    $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    if (in_array($forwardedProto, ['http', 'https'], true)) {
        return $forwardedProto;
    }

    $https = strtolower((string) ($_SERVER['HTTPS'] ?? ''));
    if ($https !== '' && $https !== 'off') {
        return 'https';
    }

    return (string) ($_SERVER['SERVER_PORT'] ?? '') === '443' ? 'https' : 'http';
}

function request_origin(): string
{
    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        return '';
    }

    return request_scheme() . '://' . $host;
}

function absolute_url(string $origin, string $path): string
{
    if (preg_match('#^https?://#i', $path) === 1) {
        return $path;
    }

    return rtrim($origin, '/') . '/' . ltrim($path, '/');
}

function safe_local_redirect_path(?string $path, string $default = '/'): string
{
    $candidate = trim((string) $path);
    if ($candidate === '') {
        return $default;
    }

    if (str_contains($candidate, '://') || str_starts_with($candidate, '//')) {
        return $default;
    }

    if (!str_starts_with($candidate, '/')) {
        return $default;
    }

    return $candidate;
}

function format_datetime(?string $datetime, string $format = 'M j, Y g:i A'): string
{
    if (!$datetime) {
        return '—';
    }

    return (new DateTimeImmutable($datetime))->format(resolve_datetime_format($format));
}

function set_time_format_preference(?string $preference): void
{
    $GLOBALS['timeclock_time_format_preference'] = normalize_time_format_preference($preference);
}

function time_format_preference(): string
{
    return normalize_time_format_preference($GLOBALS['timeclock_time_format_preference'] ?? null);
}

function normalize_time_format_preference(?string $preference): string
{
    return $preference === '24' ? '24' : '12';
}

function resolve_datetime_format(?string $format = null): string
{
    if ($format !== null) {
        if (time_format_preference() === '24') {
            return str_replace(['g:i:s A', 'g:i A'], ['H:i:s', 'H:i'], $format);
        }

        return $format;
    }

    return time_format_preference() === '24' ? 'M j, Y H:i' : 'M j, Y g:i A';
}

function format_datetime_object(DateTimeInterface $datetime, ?string $format = null): string
{
    return $datetime->format(resolve_datetime_format($format));
}

function current_datetime_for_timezone(string $timezone, string $format = 'Y-m-d H:i:s'): string
{
    try {
        $date = new DateTimeImmutable('now', new DateTimeZone($timezone));
    } catch (Throwable) {
        $date = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    return $date->format($format);
}

function badge_class(string $status): string
{
    return match ($status) {
        'approved', 'active' => 'success',
        'denied', 'deleted', 'inactive' => 'danger',
        'pending', 'suspended' => 'warning',
        'cancelled' => 'secondary',
        default => 'secondary',
    };
}

function tenant_user_role_label(string $role): string
{
    return match ($role) {
        'admin' => 'Administrator',
        'manager' => 'Manager',
        'self_managed' => 'Self Managed',
        default => 'Standard User',
    };
}

function tenant_user_is_employee_role(string $role): bool
{
    return in_array($role, ['user', 'self_managed'], true);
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

function ip_is_blocked_for_login(?string $ip, array $blockedList = []): bool
{
    if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP) || is_local_network_ip($ip)) {
        return false;
    }

    foreach ($blockedList as $entry) {
        if (ip_in_cidr($ip, $entry)) {
            return true;
        }
    }

    return false;
}

function ip_is_allowed_for_login(?string $ip, array $allowList, bool $allowAllPublicIps = false, array $blockedList = []): bool
{
    if (!$ip || !filter_var($ip, FILTER_VALIDATE_IP)) {
        return false;
    }

    if (is_local_network_ip($ip)) {
        return true;
    }

    if (ip_is_blocked_for_login($ip, $blockedList)) {
        return false;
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

function timeclock_branding(): array
{
    return [
        'app_name' => 'TimeClock',
        'time_format' => '12',
        'app_header_color' => '#162949',
        'app_background_color' => '#b3bdcc',
        'app_button_color' => '#162949',
        'app_button_text_color' => '#ffffff',
        'app_clock_card_color' => '#162949',
        'app_header_logo' => '/timeclock/public/assets/img/logo-darkbg.png',
        'app_login_logo' => '/timeclock/public/assets/img/logo-lightbg.png',
        'app_favicon' => '/timeclock/public/assets/img/icon.png',
    ];
}

function paid_time_off_category_catalog(): array
{
    return [
        'vacation' => 'Vacation',
        'sick' => 'Sick',
        'holiday' => 'Holiday',
        'personal_days' => 'Personal Days',
        'pto' => 'PTO',
    ];
}

function paid_time_off_category_label(string $category): string
{
    $catalog = paid_time_off_category_catalog();
    return $catalog[$category] ?? ucfirst($category);
}
