<?php

declare(strict_types=1);

namespace App\Core;

final class View
{
    public static function render(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        $templatePath = __DIR__ . '/../../views/' . $template . '.php';
        if (!is_file($templatePath)) {
            abort(500, 'View not found.');
        }

        require __DIR__ . '/../../views/layouts/app.php';
    }
}

