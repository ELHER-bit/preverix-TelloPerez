<?php
require_once __DIR__ . '/includes/functions.php';

start_app_session();
$pageTitle = 'Inicio';
$activePage = '';

require __DIR__ . '/includes/header.php';
?>
<section class="panel">
    <p>Contexto comercial trazable para el objetivo R00 a R01 de Minera Las Bambas.</p>
    <p>Usa el menú para revisar el expediente, el directorio, las afirmaciones y la extracción asistida.</p>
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
    <a class="screen-link" href="extraer.php">
        <strong>Extraer afirmaciones</strong>
        <span>Proponer afirmaciones desde una fuente sin guardarlas.</span>
    </a>
    <a class="screen-link" href="mapa.php">
        <strong>Mapa</strong>
        <span>Matriz familia × nivel con cargos, evidencias y estado.</span>
    </a>
    <a class="screen-link" href="auditoria.php">
        <strong>Auditoría</strong>
        <span>Revisar vacíos, conflictos, cargos sin clasificar y umbral R01.</span>
    </a>
    <a class="screen-link" href="plan.php">
        <strong>Plan R01</strong>
        <span>Pegar, validar y aceptar el plan del agente estratega (Ruta B).</span>
    </a>
    <a class="screen-link" href="reporte.php">
        <strong>Reporte R01</strong>
        <span>Informe ejecutivo completo listo para imprimir o guardar como PDF.</span>
    </a>
    <a class="screen-link" href="informes.php">
        <strong>Informes n8n</strong>
        <span>Resúmenes de auditoría enviados automáticamente por n8n.</span>
    </a>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
