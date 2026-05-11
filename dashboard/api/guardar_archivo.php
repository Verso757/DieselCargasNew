<?php
// dashboard/api/guardar_archivo.php
require_once __DIR__ . '/../../config.php';
header('Content-Type: application/json');
verificarAutenticacion();
$conn = getConnection();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);

$unidad_id = (int)($_POST['unidad_id'] ?? 0);
$tipo_id = (int)($_POST['tipo_documento_id'] ?? 0);
$referencia = trim($_POST['numero_referencia'] ?? '');
$emision = trim($_POST['fecha_emision'] ?? '');
$vencimiento = trim($_POST['fecha_vencimiento'] ?? '');
$alertar = (int)($_POST['alertar_dias'] ?? 30);
$monto = trim($_POST['monto'] ?? '') === '' ? null : (float)$_POST['monto'];
$notas = trim($_POST['notas'] ?? '');

if ($unidad_id <= 0 || $tipo_id <= 0) jsonResponse(['success' => false, 'message' => 'Unidad y Tipo son requeridos'], 400);

// Validar y subir archivo
if (!isset($_FILES['archivo']) || $_FILES['archivo']['error'] !== UPLOAD_ERR_OK) {
    jsonResponse(['success' => false, 'message' => 'Archivo es requerido'], 400);
}

$file = $_FILES['archivo'];
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'])) {
    jsonResponse(['success' => false, 'message' => 'Formato no permitido (solo PDF, JPG, PNG)'], 400);
}

$uploadDir = UPLOAD_DIR . 'documentos/';
if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

$fileName = 'doc_' . $unidad_id . '_' . $tipo_id . '_' . time() . '.' . $ext;
$destPath = $uploadDir . $fileName;

if (!move_uploaded_file($file['tmp_name'], $destPath)) {
    jsonResponse(['success' => false, 'message' => 'Error al guardar el archivo en el servidor'], 500);
}

try {
    $conn->beginTransaction();
    // Opcional: si quisieras archivar la póliza anterior, aquí harías un UPDATE a activo=0
    // Construir INSERT dinámico según las columnas presentes en la tabla (compatibilidad con distintos dumps)
    $table = 'unidades_documentos';
    $colCheck = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");

    // Verificar columnas obligatorias mínimas
    foreach (['unidad_id', 'tipo_documento_id'] as $needed) {
        $colCheck->execute(['t' => $table, 'c' => $needed]);
        if ((int)$colCheck->fetchColumn() === 0) {
            throw new Exception("Esquema incompatible: falta columna {$needed} en {$table}");
        }
    }

    $columns = [];
    $params = [];
    // Siempre enviar estos dos primero (ya verificados)
    $columns[] = 'unidad_id'; $params[] = $unidad_id;
    $columns[] = 'tipo_documento_id'; $params[] = $tipo_id;

    // Lista de columnas opcionales en orden preferido
    $optionals = [
        'usuario_id' => ($_SESSION['usuario_id'] ?? null),
        'numero_referencia' => $referencia ?: null,
        'archivo_path' => $fileName,
        'fecha_emision' => $emision ?: null,
        'fecha_vencimiento' => $vencimiento ?: null,
        'alertar_dias' => $alertar,
        'monto' => $monto,
        'notas' => $notas ?: null
    ];

    foreach ($optionals as $col => $val) {
        $colCheck->execute(['t' => $table, 'c' => $col]);
        if ((int)$colCheck->fetchColumn() > 0) {
            $columns[] = $col;
            $params[] = $val;
        }
    }

    if (!in_array('archivo_path', $columns)) {
        throw new Exception('Esquema incompatible: falta columna archivo_path en unidades_documentos');
    }

    $colSql = implode(', ', array_map(function($c){ return "`" . $c . "`"; }, $columns));
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $sql = "INSERT INTO unidades_documentos ({$colSql}) VALUES ({$placeholders})";

    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    $conn->commit();
    jsonResponse(['success' => true, 'message' => 'Documento guardado correctamente']);
} catch (Exception $e) {
    $conn->rollBack(); @unlink($destPath);
    jsonResponse(['success' => false, 'message' => 'Error BD: ' . $e->getMessage()], 500);
}