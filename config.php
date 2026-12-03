<?php
declare(strict_types=1);

function load_env(string $path): void {
    if (!is_file($path)) return;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key); $value = trim($value);
        if ($value !== '' && ($value[0] === '"' || $value[0] === "'")) $value = trim($value, "\"'");
        if (getenv($key) === false) putenv("$key=$value");
    }
}
load_env(__DIR__ . '/.env');

function cfg(string $key, mixed $default = null): mixed {
    $v = getenv($key);
    return $v === false || $v === '' ? $default : $v;
}
function cfg_bool(string $key, bool $default = false): bool {
    $v = cfg($key, $default ? 'true' : 'false');
    return filter_var($v, FILTER_VALIDATE_BOOLEAN);
}
