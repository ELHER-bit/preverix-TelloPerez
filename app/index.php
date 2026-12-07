<?php
require_once __DIR__ . '/includes/functions.php';

start_app_session();
$pageTitle = 'Inicio';
$activePage = '';

require __DIR__ . '/includes/header.php';
?>
<section class="panel">
    <p>Contexto comercial trazable para el objetivo R00 a R01 de Minera Las Bambas.</p>
    <p>Esta entrega implementa únicamente P1: la ficha del expediente.</p>
</section>

<section class="screen-links" aria-label="Pantallas">
    <a class="screen-link" href="expediente.php">
        <strong>Ficha de expediente</strong>
        <span>Crear o editar el contexto del caso.</span>
    </a>
    <a class="screen-link" href="directorio.php">
        <strong>Directorio</strong>
        <span>Pantalla pendiente de implementación.</span>
    </a>
    <a class="screen-link" href="detalle.php">
        <strong>Detalle</strong>
        <span>Pantalla pendiente de implementación.</span>
    </a>
    <a class="screen-link" href="afirmacion.php">
        <strong>Afirmaciones</strong>
        <span>Pantalla pendiente de implementación.</span>
    </a>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
