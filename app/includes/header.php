<?php
require_once __DIR__ . '/functions.php';

$pageTitle = isset($pageTitle) ? (string) $pageTitle : 'PREVERIX';
$activePage = isset($activePage) ? (string) $activePage : '';
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= h($pageTitle) ?> | PREVERIX</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="site-header">
    <a class="brand" href="index.php">PREVERIX</a>
    <nav aria-label="Navegación principal">
        <a href="expediente.php"<?= $activePage === 'expediente' ? ' aria-current="page"' : '' ?>>Expediente</a>
        <a href="directorio.php"<?= $activePage === 'directorio' ? ' aria-current="page"' : '' ?>>Directorio</a>
        <a href="detalle.php"<?= $activePage === 'detalle' ? ' aria-current="page"' : '' ?>>Detalle</a>
        <a href="afirmacion.php"<?= $activePage === 'afirmacion' ? ' aria-current="page"' : '' ?>>Afirmaciones</a>
        <a href="extraer.php"<?= $activePage === 'extraer' ? ' aria-current="page"' : '' ?>>Extraer</a>
        <a href="mapa.php"<?= $activePage === 'mapa' ? ' aria-current="page"' : '' ?>>Mapa</a>
        <a href="auditoria.php"<?= $activePage === 'auditoria' ? ' aria-current="page"' : '' ?>>Auditoría</a>
        <a href="plan.php"<?= $activePage === 'plan' ? ' aria-current="page"' : '' ?>>Plan R01</a>
        <a href="reporte.php"<?= $activePage === 'reporte' ? ' aria-current="page"' : '' ?>>Reporte</a>
        <a href="informes.php"<?= $activePage === 'informes' ? ' aria-current="page"' : '' ?>>Informes</a>
    </nav>
</header>
<main class="container">
    <h1><?= h($pageTitle) ?></h1>
