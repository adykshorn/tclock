<?php

return [
    'app' => [
        'name' => 'ICHS Timecard',
        'base_url' => 'http://timeclock.ichs-int.org',
        'timezone' => 'America/Chicago',
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'timecard_app',
        'username' => 'timecard_user',
        'password' => 'CHANGE_ME',
        'charset' => 'utf8mb4',
    ],
    'mail' => [
        'from_email' => 'timeclock@illianachristian.org',
        'from_name' => 'ICHS Timecard',
        'log_dir' => __DIR__ . '/../storage/mail',
        'smtp' => [
            'host' => 'mail.smtp2go.com',
            'port' => 2525,
            'username' => 'timeclock@illianachristian.org',
            'password' => 'CHANGE_ME',
            'encryption' => 'tls',
            'timeout' => 15,
        ],
    ],
];
