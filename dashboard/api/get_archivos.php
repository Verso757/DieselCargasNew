<?php
// dashboard/api/get_archivos.php
require_once __DIR__ . '/../../config.php';
header('Content-Type: application/json');
verificarAutenticacion();

try {
    $conn = getConnection();
    
    // 1. Cargar catálogos
    $tipos = $conn->query("SELECT id, nombre, requiere_vencimiento FROM catalogo_documentos WHERE activo = 1 ORDER BY nombre")->fetchAll();
    $unidades = $conn->query("SELECT id, numero_unidad, tipo_unidad FROM unidades WHERE activo = 1 ORDER BY numero_unidad")->fetchAll();
    
    // 2. Filtros de la tabla
    $busqueda = trim($_GET['busqueda'] ?? '');
    $tipoFiltro = (int)($_GET['tipo'] ?? 0);
    $estadoFiltro = trim($_GET['estado'] ?? 'vigente');
    
    $where = ["1=1"];
    $params = [];
    
    if ($estadoFiltro === 'historico') {
        $where[] = "d.activo = 0";
    } else {
        $where[] = "d.activo = 1";
        if ($estadoFiltro === 'vencido') {
            $where[] = "d.fecha_vencimiento IS NOT NULL AND d.fecha_vencimiento < CURDATE()";
        } elseif ($estadoFiltro === 'alerta') {
            $where[] = "d.fecha_vencimiento IS NOT NULL AND d.fecha_vencimiento >= CURDATE() AND DATEDIFF(d.fecha_vencimiento, CURDATE()) <= d.alertar_dias";
        }
    }
    
    if ($tipoFiltro > 0) { $where[] = "d.tipo_documento_id = :tipo"; $params['tipo'] = $tipoFiltro; }
    if ($busqueda !== '') { $where[] = "(u.numero_unidad LIKE :q OR d.numero_referencia LIKE :q OR c.nombre LIKE :q)"; $params['q'] = "%$busqueda%"; }
    
    $sqlWhere = implode(' AND ', $where);
    
        // Detectar si la columna usuario_id existe (puede variar entre esquemas)
        $hasUsuarioId = (int)$conn->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'unidades_documentos' AND COLUMN_NAME = 'usuario_id'")->fetchColumn() > 0;

        $subidoExpr = $hasUsuarioId ? "COALESCE(us.nombre_completo, 'Sistema') as subido_por" : "'Sistema' as subido_por";
        $joinUsuario = $hasUsuarioId ? "LEFT JOIN usuarios us ON d.usuario_id = us.id" : '';

        $sql = "SELECT d.*, u.numero_unidad, c.nombre as tipo_nombre, {$subidoExpr}, DATEDIFF(d.fecha_vencimiento, CURDATE()) as dias_restantes
            FROM unidades_documentos d
            JOIN unidades u ON d.unidad_id = u.id
            JOIN catalogo_documentos c ON d.tipo_documento_id = c.id
            {$joinUsuario}
            WHERE {$sqlWhere} ORDER BY d.fecha_creacion DESC";

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $documentos = $stmt->fetchAll();
    
    // 3. KPIs Globales
    $kpiVigentes = $conn->query("SELECT COUNT(*) FROM unidades_documentos WHERE activo = 1 AND (fecha_vencimiento IS NULL OR fecha_vencimiento >= CURDATE())")->fetchColumn();
    $kpiPorVencer = $conn->query("SELECT COUNT(*) FROM unidades_documentos WHERE activo = 1 AND fecha_vencimiento >= CURDATE() AND DATEDIFF(fecha_vencimiento, CURDATE()) <= COALESCE(alertar_dias, 30)")->fetchColumn();
    $kpiVencidos = $conn->query("SELECT COUNT(*) FROM unidades_documentos WHERE activo = 1 AND fecha_vencimiento < CURDATE()")->fetchColumn();
    
    jsonResponse([
        'success' => true, 'catalogos' => ['tipos' => $tipos, 'unidades' => $unidades], 'documentos' => $documentos, 'kpis' => ['vigentes' => $kpiVigentes, 'por_vencer' => $kpiPorVencer, 'vencidos' => $kpiVencidos]
    ]);
} catch (Exception $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 500);
}