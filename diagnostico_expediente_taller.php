<?php
// Diagnóstico para Expediente Digital y Taller Gastos
session_start();

require_once __DIR__ . '/config.php';
session_start();

// Permitir ejecución desde CLI para diagnóstico: establecer usuario en sesión
if (PHP_SAPI === 'cli') {
    if (!isset($_SESSION['usuario_id'])) {
        $_SESSION['usuario_id'] = 1; // usuario temporal para diagnóstico local
    }
}

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['usuario_id'])) {
    jsonResponse(['success' => false, 'message' => 'No autenticado'], 401);
}

$diagnostico = [];

try {
    $conn = getConnection();
    
    // 1. Verificar tabla unidades_documentos
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades_documentos'");
    $stmt->execute();
    $tableExists = (int)$stmt->fetchColumn() > 0;
    $diagnostico['unidades_documentos_tabla'] = $tableExists ? '✅ Existe' : '❌ No existe';
    
    if ($tableExists) {
        $count = $conn->query("SELECT COUNT(*) FROM unidades_documentos")->fetchColumn();
        $diagnostico['unidades_documentos_registros'] = (int)$count;
        // Listar columnas para depuración
        try {
            $colsStmt = $conn->query("SHOW COLUMNS FROM unidades_documentos");
            $cols = $colsStmt->fetchAll(PDO::FETCH_ASSOC);
            $diagnostico['unidades_documentos_columns'] = array_map(function($c){ return $c['Field']; }, $cols);
        } catch (Exception $_) {
            $diagnostico['unidades_documentos_columns'] = 'No se pudo obtener columnas';
        }
    }
    
    // 2. Verificar tabla taller_gastos
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'taller_gastos'");
    $stmt->execute();
    $tableExists = (int)$stmt->fetchColumn() > 0;
    $diagnostico['taller_gastos_tabla'] = $tableExists ? '✅ Existe' : '❌ No existe';
    
    if ($tableExists) {
        $count = $conn->query("SELECT COUNT(*) FROM taller_gastos")->fetchColumn();
        $diagnostico['taller_gastos_registros'] = (int)$count;
    }
    
    // 3. Verificar catálogo de documentos
    $tipos = $conn->query("SELECT COUNT(*) FROM catalogo_documentos WHERE activo = 1")->fetchColumn();
    $diagnostico['catalogo_documentos_activos'] = (int)$tipos;
    
    // 4. Verificar unidades
    $unidades = $conn->query("SELECT COUNT(*) FROM unidades WHERE activo = 1")->fetchColumn();
    $diagnostico['unidades_activas'] = (int)$unidades;
    
    // 5. Test query de get_archivos.php (simulado) — detectar si existe usuario_id
    try {
        $hasUsuarioId = (int)$conn->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades_documentos' AND COLUMN_NAME = 'usuario_id'")->fetchColumn() > 0;
        $subidoExpr = $hasUsuarioId ? "COALESCE(us.nombre_completo, 'Sistema') as subido_por" : "'Sistema' as subido_por";
        $joinUsuario = $hasUsuarioId ? "LEFT JOIN usuarios us ON d.usuario_id = us.id" : '';

        $sqlTest = "SELECT d.*, u.numero_unidad, c.nombre as tipo_nombre, {$subidoExpr}, DATEDIFF(d.fecha_vencimiento, CURDATE()) as dias_restantes
            FROM unidades_documentos d
            JOIN unidades u ON d.unidad_id = u.id
            JOIN catalogo_documentos c ON d.tipo_documento_id = c.id
            {$joinUsuario}
            WHERE d.activo = 1
            ORDER BY d.fecha_creacion DESC
            LIMIT 5";

        $documentos = $conn->query($sqlTest)->fetchAll();
        $diagnostico['query_archivos'] = '✅ OK - ' . count($documentos) . ' documentos cargados';
    } catch (Exception $e) {
        $diagnostico['query_archivos'] = '❌ Error: ' . $e->getMessage();
    }
    
    // 6. Test KPIs
    try {
        $kpiVigentes = $conn->query("SELECT COUNT(*) FROM unidades_documentos WHERE activo = 1 AND (fecha_vencimiento IS NULL OR fecha_vencimiento >= CURDATE())")->fetchColumn();
        $kpiPorVencer = $conn->query("SELECT COUNT(*) FROM unidades_documentos WHERE activo = 1 AND fecha_vencimiento >= CURDATE() AND DATEDIFF(fecha_vencimiento, CURDATE()) <= COALESCE(alertar_dias, 30)")->fetchColumn();
        $kpiVencidos = $conn->query("SELECT COUNT(*) FROM unidades_documentos WHERE activo = 1 AND fecha_vencimiento < CURDATE()")->fetchColumn();
        
        $diagnostico['kpis'] = [
            'vigentes' => (int)$kpiVigentes,
            'por_vencer' => (int)$kpiPorVencer,
            'vencidos' => (int)$kpiVencidos,
            'status' => '✅ OK'
        ];
    } catch (Exception $e) {
        $diagnostico['kpis'] = '❌ Error: ' . $e->getMessage();
    }
    
    // 7. Verificar permisos de upload
    $uploadDir = UPLOAD_DIR . 'documentos/';
    $dirExists = is_dir($uploadDir);
    $diagnostico['upload_dir_documentos'] = $dirExists ? '✅ Existe' : '❌ No existe';
    if (!$dirExists) {
        $diagnostico['upload_dir_creando'] = @mkdir($uploadDir, 0777, true) ? '✅ Creado' : '❌ No se pudo crear';
    }
    
    $diagnostico['upload_dir_writable'] = is_writable($uploadDir) ? '✅ Escribible' : '❌ No escribible';
    
    // 8. Verificar esquema de taller_gastos
    require_once __DIR__ . '/taller_gastos_helper.php';
    ensureTallerGastosSchema($conn);
    $diagnostico['taller_gastos_schema'] = '✅ Esquema asegurado';
    
    // 9. Test cedis
    $cedis = $conn->query("SELECT COUNT(*) FROM cedis WHERE activo = 1")->fetchColumn();
    $diagnostico['cedis_activos'] = (int)$cedis;
    
    jsonResponse([
        'success' => true,
        'message' => 'Diagnóstico completado',
        'diagnostico' => $diagnostico
    ]);
    
} catch (Exception $e) {
    jsonResponse([
        'success' => false,
        'message' => 'Error al diagnosticar: ' . $e->getMessage(),
        'diagnostico' => $diagnostico ?? []
    ], 500);
}
