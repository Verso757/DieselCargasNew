<?php
declare(strict_types=1);

// dashboard/includes/dashboard_main_open.php
// Abre el <main> de la página. El botón hamburguesa ahora vive en el navbar,
// pero conservamos el id por compatibilidad con cualquier JS legado.

$dashboard_main_class = trim((string) ($dashboard_main_class ?? ''));
$mainClasses = 'main-content' . ($dashboard_main_class !== '' ? ' ' . $dashboard_main_class : '');
?>
        <main class="<?= htmlspecialchars($mainClasses) ?>" id="dashboardMain">
