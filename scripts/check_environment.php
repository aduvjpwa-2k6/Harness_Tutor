<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/bootstrap.php';

$checks = [
    'PHP version' => PHP_VERSION,
    'cURL extension' => extension_loaded('curl') ? 'OK' : 'MISSING',
    'mbstring extension' => extension_loaded('mbstring') ? 'OK' : 'MISSING',
    'PDO SQLite' => extension_loaded('pdo_sqlite') ? 'OK' : 'MISSING',
    'SQLite3 extension' => extension_loaded('sqlite3') ? 'OK' : 'MISSING',
    'proc_open' => function_exists('proc_open') ? 'OK' : 'MISSING',
    'Gemini API key configured' => (string) cfg('GEMINI_API_KEY', '') !== '' ? 'YES (value hidden)' : 'NO',
    'Gemini model' => (string) cfg('GEMINI_MODEL', 'gemini-3.8-flash'),
    'Sandbox enabled' => cfg_bool('SANDBOX_ENABLED', false) ? 'YES' : 'NO',
];

try {
    Database::init();
    $checks['SQLite database'] = 'OK';
} catch (Throwable $e) {
    $checks['SQLite database'] = 'ERROR: ' . $e->getMessage();
}

foreach ($checks as $label => $value) {
    echo str_pad($label, 28) . ': ' . $value . PHP_EOL;
}

$descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
$docker = @proc_open(['docker', 'version', '--format', '{{.Server.Version}}'], $descriptors, $pipes);
if (is_resource($docker)) {
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($docker);
    echo str_pad('Docker daemon', 28) . ': ' . ($exit === 0 ? 'OK ' . trim($out) : 'NOT READY ' . trim($err)) . PHP_EOL;
} else {
    echo str_pad('Docker CLI', 28) . ': NOT FOUND / cannot start' . PHP_EOL;
}
