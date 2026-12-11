<?php

function load_env_file(string $envPath): array
{
    if (!is_file($envPath) || !is_readable($envPath)) {
        return [];
    }

    $vars = [];
    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return [];
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#') || !str_contains($trimmed, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $trimmed, 2);
        $key = trim($key);
        $value = trim($value);
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
            (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }
        $vars[$key] = $value;
        $_ENV[$key] = $value;
    }

    return $vars;
}

function database_connection(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $envPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.env';
    $env = load_env_file($envPath);

    $database = [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'name'     => '',
        'username' => '',
        'password' => '',
        'charset'  => 'utf8mb4',
    ];

    $configPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
    if (is_file($configPath)) {
        $config = require $configPath;
        if (isset($config['database']) && is_array($config['database'])) {
            $database = array_merge($database, $config['database']);
        }
    }

    if (!empty($env['DB_HOST'])) {
        $database['host'] = $env['DB_HOST'];
    }
    if (!empty($env['DB_PORT'])) {
        $database['port'] = (int) $env['DB_PORT'];
    }
    if (!empty($env['DB_NAME'])) {
        $database['name'] = $env['DB_NAME'];
    }
    if (array_key_exists('DB_USER', $env) && $env['DB_USER'] !== '') {
        $database['username'] = $env['DB_USER'];
    }
    if (array_key_exists('DB_PASS', $env)) {
        $database['password'] = $env['DB_PASS'];
    }
    if (!empty($env['DB_CHARSET'])) {
        $database['charset'] = $env['DB_CHARSET'];
    }

    if ($database['host'] === '' || $database['name'] === '' || $database['username'] === '') {
        throw new RuntimeException('La configuración de base de datos está incompleta. Revisa .env o app/config.php.');
    }

    $dsn = 'mysql:host=' . $database['host']
        . ';port=' . (int) $database['port']
        . ';dbname=' . $database['name']
        . ';charset=' . $database['charset'];

    $connection = new PDO($dsn, $database['username'], $database['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}