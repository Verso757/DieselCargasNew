<?php
declare(strict_types=1);

if (!isset($dashboard_page_title, $dashboard_page)) {
    throw new RuntimeException('Definir $dashboard_page_title y $dashboard_page antes de dashboard_head.php');
}

$dashboard_assets_ver   = $dashboard_assets_ver ?? (require __DIR__ . '/dashboard_version.php');
$dashboard_extra_styles = $dashboard_extra_styles ?? [];
$dashboard_head_scripts = $dashboard_head_scripts ?? [];
$dashboard_body_attrs   = trim((string) ($dashboard_body_attrs ?? ''));
$body_extra             = $dashboard_body_attrs !== '' ? ' ' . $dashboard_body_attrs : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#da1929">
    <title><?= htmlspecialchars($dashboard_page_title) ?></title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="apple-touch-icon" href="../logo.png">

    <!-- CSS legados (cargan PRIMERO para que el tema unificado los pueda sobrescribir) -->
    <link rel="stylesheet" href="assets/dashboard-modern.css?v=<?= htmlspecialchars($dashboard_assets_ver) ?>">
    <link rel="stylesheet" href="../assets/unified-theme.css?v=20260425">

    <!-- Estilos específicos de página -->
<?php foreach ($dashboard_extra_styles as $href): ?>
    <link rel="stylesheet" href="<?= htmlspecialchars($href) ?>">
<?php endforeach; ?>

    <!-- Tema unificado (rojo corporativo) — carga AL FINAL para tener máxima prioridad -->
    <link rel="stylesheet" href="assets/dashboard-theme.css?v=<?= htmlspecialchars($dashboard_assets_ver) ?>">

<?php foreach ($dashboard_head_scripts as $src): ?>
    <script src="<?= htmlspecialchars($src) ?>"></script>
<?php endforeach; ?>

    <!-- Forzar el tema azul profesional globalmente sobre el nuevo Navbar -->
    <style>
        :root {
            --primary: #2563eb !important;
            --primary-dark: #1d4ed8 !important;
            --primary-light: #60a5fa !important;
            --accent: #2563eb !important;
            --accent-dark: #1d4ed8 !important;
            --accent-light: #dbeafe !important;
        }
    </style>
</head>
<body data-page="<?= htmlspecialchars($dashboard_page) ?>" data-rol="<?= htmlspecialchars($dashboard_user_rol) ?>"<?= $body_extra ?>>
