<?php

function database_connection(): PDO
{
    static $connection = null;

    if ($connection instanceof PDO) {
        return $connection;
    }

    $configPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.php';
    if (!is_file($configPath)) {
        throw new RuntimeException('Falta app/config.php. Cópialo desde app/config.example.php y configura la base local.');
    }

    $config = require $configPath;
    if (!isset($config['database']) || !is_array($config['database'])) {
        throw new RuntimeException('La configuración de base de datos no es válida.');
    }

    $database = $config['database'];
    foreach (['host', 'port', 'name', 'username', 'password', 'charset'] as $requiredKey) {
        if (!array_key_exists($requiredKey, $database)) {
            throw new RuntimeException('La configuración de base de datos está incompleta.');
        }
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
