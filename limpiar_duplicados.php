<?php
// Script automático para limpiar código duplicado en Taller/Gastos

echo "<pre>";

// 1. Limpiar dashboard/taller_gastos.php
$file = __DIR__ . '/dashboard/taller_gastos.php';
if (file_exists($file)) {
    $content = file_get_contents($file);
    $marker = "<?php require_once __DIR__ . '/includes/dashboard_shell_bottom.php'; ?>";
    $pos = strpos($content, $marker);
    
    if ($pos !== false) {
        $cleaned = substr($content, 0, $pos + strlen($marker)) . "\n";
        file_put_contents($file, $cleaned);
        echo "✅ ¡Éxito! El código HTML duplicado fue eliminado de taller_gastos.php.\n";
    } else {
        echo "⚠️ No se encontró el marcador o ya estaba limpio.\n";
    }
}

// 2. Eliminar copia errónea en assets/
$fileAssets = __DIR__ . '/dashboard/assets/taller_gastos.php';
if (file_exists($fileAssets)) {
    unlink($fileAssets);
    echo "✅ Archivo clonado por error (assets/taller_gastos.php) eliminado correctamente.\n";
}

echo "\n<b>¡Todo listo!</b> Ya puedes borrar este archivo (limpiar_duplicados.php) y recargar tu página web.";
echo "</pre>";
?>