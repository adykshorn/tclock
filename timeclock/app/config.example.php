<?php

declare(strict_types=1);

return [
    'app' => [
        'name' => 'TimeClock',
        'base_url' => 'https://tclock.us',
        'timezone' => 'UTC',
        'apex_hosts' => [
            'tclock.us',
            'www.tclock.us',
            '45.76.230.17',
            'localhost',
            '127.0.0.1',
        ],
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'timeclock_app',
        'username' => 'timeclock_user',
        'password' => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],
    'mail' => [
        'from_name' => 'TimeClock Notification',
        'from_email' => 'noreply@tclock.us',
        'log_dir' => __DIR__ . '/../storage/logs/mail',
        'smtp' => [
            'host' => 'mail.smtp2go.com',
            'port' => 2525,
            'encryption' => 'tls',
            'username' => 'noreply@tclock.us',
            'password' => 'CHANGE_ME',
            'timeout' => 15,
            'ehlo_host' => 'tclock.us',
        ],
    ],
];
