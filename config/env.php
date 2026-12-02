<?php
declare(strict_types=1);

/**
 * Lightweight .env loader for local XAMPP / PHP setups.
 * Never overwrites environment variables already provided by Apache or the OS.
 */
(static function (): void {
    $envPath = APP_ROOT . '/.env';
    if (!is_file($envPath) || !is_readable($envPath)) {
        return;
    }
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }
    foreach ($lines as $rawLine) {
        $line = trim($rawLine);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $eqPos = strpos($line, '=');
        if ($eqPos === false || $eqPos < 1) {
            continue;
        }
        $key = trim(substr($line, 0, $eqPos));
        if (!preg_match('/^[A-Z0-9_]+$/', $key) || getenv($key) !== false) {
            continue;
        }
        $value = trim(substr($line, $eqPos + 1));
        if (strlen($value) >= 2) {
            $first = $value[0];
            $last = $value[strlen($value) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
    }
})();
