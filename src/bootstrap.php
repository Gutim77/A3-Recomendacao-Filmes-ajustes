<?php

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

spl_autoload_register(static function (string $class): void {
    $path = __DIR__ . DIRECTORY_SEPARATOR . $class . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});
