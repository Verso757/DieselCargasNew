<?php
// api/guardar_carga.php
require_once '../config.php';
require_once '../segmentos_helper.php';
session_start();

// Incrementa si necesitas confirmar despliegue en producción
define('API_GUARDAR_CARGA_VERSION', '2026-04-08-auto-uoa-backfill');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Método no permitido'], 405);
}

// Validar campos requeridos
// Nota: en modo offline, unidad_id puede venir como 0 y se resuelve al sincronizar.
$camposRequeridos = ['litros', 'precio_litro', 'total_pagado', 'kilometraje'];
foreach ($camposRequeridos as $campo) {
    if (!isset($_POST[$campo]) || empty($_POST[$campo])) {
        jsonResponse(['success' => false, 'message' => "Campo requerido: $campo"], 400);
    }
}

// Validar unidad real
if (!isset($_POST['numero_unidad_real']) || trim($_POST['numero_unidad_real']) === '') {
    jsonResponse(['success' => false, 'message' => 'Campo requerido: numero_unidad_real'], 400);
}

// Validar archivos (permitir sin fotos para supervisor)
$usuarioRol = strtolower(trim((string)($_SESSION['rol'] ?? 'operador')));
if ($usuarioRol === 'administrador' || $usuarioRol === 'administrator') {
    $usuarioRol = 'admin';
}
$permitirSinFotos = in_array($usuarioRol, ['supervisor', 'admin', 'jefe'], true);
if (!$permitirSinFotos && (!isset($_FILES['foto_ticket']) || !isset($_FILES['foto_odometro']))) {
    jsonResponse(['success' => false, 'message' => 'Faltan fotos requeridas'], 400);
}

$conn = getConnection();
ensureSegmentosSchema($conn);

function columnExists(PDO $conn, string $table, string $column): bool {
    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c");
    $stmt->execute(['t' => $table, 'c' => $column]);
    return (int)$stmt->fetchColumn() > 0;
}

try {
    $conn->beginTransaction();

    $hasCedis = columnExists($conn, 'unidades', 'cedis');

    $unidadId = isset($_POST['unidad_id']) ? intval($_POST['unidad_id']) : 0;
    $litros = floatval($_POST['litros']);
    $precioLitro = floatval($_POST['precio_litro']);
    $totalPagado = floatval($_POST['total_pagado']);
    $tipoCombustible = $_POST['tipo_combustible'] ?? 'Diesel';
    $kilometrajeActual = intval($_POST['kilometraje']);
    $gasolinera = $_POST['gasolinera'] ?? null;
    $observaciones = $_POST['observaciones'] ?? null;
    $latitud = isset($_POST['latitud']) ? floatval($_POST['latitud']) : null;
    $longitud = isset($_POST['longitud']) ? floatval($_POST['longitud']) : null;
    $cargaOffline = isset($_POST['carga_offline']) ? (intval($_POST['carga_offline']) === 1 ? 1 : 0) : 0;
    $fechaSincronizacion = $cargaOffline ? (new DateTime())->format('Y-m-d H:i:s') : null;
    $fechaCapturaDispositivo = isset($_POST['fecha_captura_dispositivo']) && $_POST['fecha_captura_dispositivo'] !== ''
        ? trim($_POST['fecha_captura_dispositivo'])
        : null;
    
    // Procesar fecha personalizada (solo supervisores/admins)
    $fechaCapturaPersonalizada = isset($_POST['fecha_captura_personalizada']) && $_POST['fecha_captura_personalizada'] !== ''
        ? trim($_POST['fecha_captura_personalizada'])
        : null;
    
    if ($fechaCapturaPersonalizada) {
        // Validar permisos
        $usuarioRol = strtolower(trim((string)($_SESSION['rol'] ?? 'operador')));
        if ($usuarioRol === 'administrador' || $usuarioRol === 'administrator') {
            $usuarioRol = 'admin';
        }
        if (!in_array($usuarioRol, ['supervisor', 'admin', 'jefe'], true)) {
            throw new Exception('No tienes permisos para especificar fecha personalizada');
        }
        
        // Validar formato y rango de fecha
        $fechaObj = DateTime::createFromFormat('Y-m-d\TH:i', $fechaCapturaPersonalizada);
        if (!$fechaObj) {
            throw new Exception('Formato de fecha inválido');
        }
        
        $ahora = new DateTime();
        $hace60Dias = (clone $ahora)->modify('-60 days');
        
        if ($fechaObj > $ahora) {
            throw new Exception('No se permiten fechas futuras');
        }
        
        if ($fechaObj < $hace60Dias) {
            throw new Exception('Solo se permiten fechas de los últimos 60 días');
        }
        
        // Usar la fecha personalizada
        $fechaCapturaDispositivo = $fechaObj->format('Y-m-d H:i:s');
    }
    
    // Resolver unidad en modo offline (si unidad_id es 0)
    if ($unidadId <= 0) {
        $qr = isset($_POST['qr_code']) ? trim((string)$_POST['qr_code']) : '';
        $numReal = isset($_POST['numero_unidad_real']) ? trim((string)$_POST['numero_unidad_real']) : '';
        $joinOperativa = getUnidadOperativaDefaultJoin('u', 'uo');
        $rutaExpr = getUnidadRutaActualExpr('u', 'uo');

        $resolverPorRuta = static function (PDO $conn, string $codigo, bool $hasCedis, string $joinOperativa, string $rutaExpr): int {
            $ruta = preg_replace('/^ruta\s*/iu', '', trim($codigo));
            if ($ruta === '') {
                return 0;
            }

            $sqlFind = "SELECT u.id
                FROM unidades u
                {$joinOperativa}
                WHERE {$rutaExpr} = :ruta
                  AND u.activo = 1";
            $sqlFind .= " ORDER BY u.numero_unidad ASC LIMIT 1";

            $stmtFind = $conn->prepare($sqlFind);
            $stmtFind->execute(['ruta' => $ruta]);
            return (int)$stmtFind->fetchColumn();
        };

        if ($qr !== '') {
            $sqlFind = "SELECT id FROM unidades WHERE qr_code = :qr AND activo = 1";
            $sqlFind .= " LIMIT 1";
            $stmtFind = $conn->prepare($sqlFind);
            $stmtFind->execute(['qr' => $qr]);
            $unidadId = (int)$stmtFind->fetchColumn();
            if ($unidadId <= 0) {
                $unidadId = $resolverPorRuta($conn, $qr, $hasCedis, $joinOperativa, $rutaExpr);
            }
        }

        if ($unidadId <= 0 && $numReal !== '') {
            $sqlFind = "SELECT id FROM unidades WHERE numero_unidad = :num AND activo = 1";
            $sqlFind .= " LIMIT 1";
            $stmtFind = $conn->prepare($sqlFind);
            $stmtFind->execute(['num' => $numReal]);
            $unidadId = (int)$stmtFind->fetchColumn();
            if ($unidadId <= 0) {
                $unidadId = $resolverPorRuta($conn, $numReal, $hasCedis, $joinOperativa, $rutaExpr);
            }
        }

        if ($unidadId <= 0) {
            throw new Exception('Unidad no encontrada para sincronizar (qr_code/numero_unidad_real)');
        }
    }

    // Validar existencia/estado de unidad
    $stmtUnidadActiva = $conn->prepare("SELECT id FROM unidades WHERE id = :id AND activo = 1 LIMIT 1");
    $stmtUnidadActiva->execute(['id' => $unidadId]);
    if (!$stmtUnidadActiva->fetchColumn()) {
        throw new Exception('Unidad no permitida o inactiva');
    }

    $kilometrajeAnterior = null;
    $diferenciaKm = null;
    $rendimiento = null;
    $diasDesdeUltimaCarga = null;
    
    // Procesar fotos (si aplica)
    $fotoTicketName = null;
    $fotoOdometroName = null;

    if (isset($_FILES['foto_ticket']) && is_uploaded_file($_FILES['foto_ticket']['tmp_name'])) {
        $fotoTicketName = generateUploadName("ticket_{$unidadId}", 'jpg');
        $fotoTicketPath = UPLOAD_TICKETS . $fotoTicketName;
        if (!compressImage($_FILES['foto_ticket']['tmp_name'], $fotoTicketPath)) {
            throw new Exception('Error al procesar foto del ticket');
        }
    } elseif (!$permitirSinFotos) {
        throw new Exception('Falta foto del ticket');
    }

    if (isset($_FILES['foto_odometro']) && is_uploaded_file($_FILES['foto_odometro']['tmp_name'])) {
        $fotoOdometroName = generateUploadName("odometro_{$unidadId}", 'jpg');
        $fotoOdometroPath = UPLOAD_ODOMETROS . $fotoOdometroName;
        if (!compressImage($_FILES['foto_odometro']['tmp_name'], $fotoOdometroPath)) {
            throw new Exception('Error al procesar foto del odómetro');
        }
    } elseif (!$permitirSinFotos) {
        throw new Exception('Falta foto del odómetro');
    }
    
    // Verificar geofencing (si hay coordenadas)
    $dentroGeofence = 1;
    if ($latitud && $longitud) {
        // Aquí podrías tener coordenadas de gasolineras autorizadas
        // Por ahora lo dejamos siempre en true
        $dentroGeofence = 1;
    }
    
    // Obtener datos de la unidad para comparar con unidad real
    $stmtUnidad = $conn->prepare("SELECT numero_unidad FROM unidades WHERE id = :unidad_id");
    $stmtUnidad->execute(['unidad_id' => $unidadId]);
    $unidadData = $stmtUnidad->fetch();
    $numeroUnidadAsignada = $unidadData ? $unidadData['numero_unidad'] : null;
    $numeroUnidadReal = trim($_POST['numero_unidad_real']);
    $fechaOperativa = $fechaCapturaDispositivo ?? date('Y-m-d H:i:s');
    $segmentContext = prepareCargaSegmentContext($conn, $unidadId, $numeroUnidadReal, $fechaOperativa);

    // Prevención: si entra una carga con fecha operativa anterior al inicio de la UOA default,
    // crear una UOA histórica para cubrir esa fecha y evitar que el dashboard la excluya
    // al filtrar por CEDIS histórico.
    $unidadIdCedis = (int)($segmentContext['unidad_id_calculo'] ?? $unidadId);
    ensureUnidadOperativaCubreFecha($conn, $unidadIdCedis, $fechaOperativa, [
        'ruta' => (string)($segmentContext['ruta_capturada'] ?? ''),
    ]);
    
    // Insertar carga (compatible con BD antiguas que aún no tienen ciertas columnas)
    $cols = [
        'unidad_id',
        'numero_unidad_real',
        'litros_cargados',
        'precio_litro',
        'total_pagado',
        'tipo_combustible',
        'kilometraje_actual',
        'kilometraje_anterior',
        'diferencia_km',
        'rendimiento',
        'dias_desde_ultima_carga',
        'latitud',
        'longitud',
        'gasolinera',
        'foto_ticket',
        'foto_odometro',
        'observaciones',
        'dentro_geofence',
        'fecha_carga',
    ];

    $values = [
        ':unidad_id',
        ':numero_unidad_real',
        ':litros',
        ':precio_litro',
        ':total_pagado',
        ':tipo_combustible',
        ':kilometraje_actual',
        ':kilometraje_anterior',
        ':diferencia_km',
        ':rendimiento',
        ':dias_desde_ultima_carga',
        ':latitud',
        ':longitud',
        ':gasolinera',
        ':foto_ticket',
        ':foto_odometro',
        ':observaciones',
        ':dentro_geofence',
        'NOW()',
    ];

    $params = [
        'unidad_id' => $unidadId,
        'numero_unidad_real' => $numeroUnidadReal,
        'litros' => $litros,
        'precio_litro' => $precioLitro,
        'total_pagado' => $totalPagado,
        'tipo_combustible' => $tipoCombustible,
        'kilometraje_actual' => $kilometrajeActual,
        'kilometraje_anterior' => $kilometrajeAnterior,
        'diferencia_km' => $diferenciaKm,
        'rendimiento' => $rendimiento,
        'dias_desde_ultima_carga' => $diasDesdeUltimaCarga,
        'latitud' => $latitud,
        'longitud' => $longitud,
        'gasolinera' => $gasolinera,
        'foto_ticket' => $fotoTicketName,
        'foto_odometro' => $fotoOdometroName,
        'observaciones' => $observaciones,
        'dentro_geofence' => $dentroGeofence,
    ];

    if (columnExists($conn, 'cargas_combustible', 'carga_offline')) {
        $cols[] = 'carga_offline';
        $values[] = ':carga_offline';
        $params['carga_offline'] = $cargaOffline;
    }
    if (columnExists($conn, 'cargas_combustible', 'fecha_sincronizacion')) {
        $cols[] = 'fecha_sincronizacion';
        $values[] = ':fecha_sincronizacion';
        $params['fecha_sincronizacion'] = $fechaSincronizacion;
    }
    if (columnExists($conn, 'cargas_combustible', 'fecha_captura_dispositivo')) {
        $cols[] = 'fecha_captura_dispositivo';
        $values[] = ':fecha_captura_dispositivo';
        $params['fecha_captura_dispositivo'] = $fechaCapturaDispositivo;
    }
    if (segmentosColumnExists($conn, 'cargas_combustible', 'ruta_capturada')) {
        $cols[] = 'ruta_capturada';
        $values[] = ':ruta_capturada';
        $params['ruta_capturada'] = $segmentContext['ruta_capturada'];
    }
    if (segmentosColumnExists($conn, 'cargas_combustible', 'unidad_id_calculo')) {
        $cols[] = 'unidad_id_calculo';
        $values[] = ':unidad_id_calculo';
        $params['unidad_id_calculo'] = $segmentContext['unidad_id_calculo'];
    }
    if (segmentosColumnExists($conn, 'cargas_combustible', 'segmento_id')) {
        $cols[] = 'segmento_id';
        $values[] = ':segmento_id';
        $params['segmento_id'] = $segmentContext['segmento_id'];
    }
    if (segmentosColumnExists($conn, 'cargas_combustible', 'es_punto_base')) {
        $cols[] = 'es_punto_base';
        $values[] = ':es_punto_base';
        $params['es_punto_base'] = $segmentContext['es_punto_base'];
    }
    if (segmentosColumnExists($conn, 'cargas_combustible', 'motivo_base')) {
        $cols[] = 'motivo_base';
        $values[] = ':motivo_base';
        $params['motivo_base'] = $segmentContext['motivo_base'];
    }

    $sql = "INSERT INTO cargas_combustible (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $values) . ")";
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    
    $cargaId = $conn->lastInsertId();

    if (!empty($segmentContext['es_punto_base'])) {
        updateSegmentStartCarga($conn, (int)$segmentContext['segmento_id'], (int)$cargaId);
    }
    recalculateSegmentById($conn, (int)$segmentContext['segmento_id']);

    $fechaExprInserted = getFechaOperativaCargaExpr($conn);
    $stmtInserted = $conn->prepare("SELECT kilometraje_anterior, diferencia_km, rendimiento, dias_desde_ultima_carga, es_punto_base, motivo_base, {$fechaExprInserted} AS fecha_operativa FROM cargas_combustible WHERE id = :id LIMIT 1");
    $stmtInserted->execute(['id' => $cargaId]);
    $cargaInsertada = $stmtInserted->fetch(PDO::FETCH_ASSOC) ?: [];
    $kilometrajeAnterior = $cargaInsertada['kilometraje_anterior'] ?? null;
    $diferenciaKm = $cargaInsertada['diferencia_km'] ?? null;
    $rendimiento = $cargaInsertada['rendimiento'] ?? null;
    $diasDesdeUltimaCarga = $cargaInsertada['dias_desde_ultima_carga'] ?? null;
    
    // Generar alertas si es necesario
    $alertas = [];

    if (!empty($cargaInsertada['es_punto_base']) && !empty($cargaInsertada['motivo_base'])) {
        $motivoBase = (string)$cargaInsertada['motivo_base'];
        $mensajesBase = [
            'inicio_ruta' => "Se inició línea base de rendimiento para la ruta {$segmentContext['ruta_capturada']}",
            'cambio_unidad' => "La ruta {$segmentContext['ruta_capturada']} está operando con una unidad distinta; se reinició el cálculo de rendimiento",
            'regreso_unidad' => "La ruta {$segmentContext['ruta_capturada']} regresó a una unidad previa; se reinició el cálculo de rendimiento",
            'reinicio_odometro' => 'Se reinició la línea base por inconsistencia de odómetro',
            'inicio_segmento' => 'Se inició una nueva línea base de rendimiento',
        ];
        $alertas[] = [
            'tipo' => 'otra',
            'descripcion' => $mensajesBase[$motivoBase] ?? 'Se inició una nueva línea base de rendimiento',
            'severidad' => 'media'
        ];
    }
    
    // Alerta: Rendimiento bajo
    if ($rendimiento && $rendimiento < RENDIMIENTO_MINIMO) {
        $alertas[] = [
            'tipo' => 'rendimiento_bajo',
            'descripcion' => "Rendimiento de {$rendimiento} km/L está por debajo del mínimo (" . RENDIMIENTO_MINIMO . " km/L)",
            'severidad' => 'alta'
        ];
    }
    
    // Alerta: Muchos días sin cargar
    if ($diasDesdeUltimaCarga && $diasDesdeUltimaCarga > DIAS_MAXIMOS_SIN_CARGA) {
        $alertas[] = [
            'tipo' => 'inconsistencia_km',
            'descripcion' => "Han pasado {$diasDesdeUltimaCarga} días desde la última carga",
            'severidad' => 'media'
        ];
    }
    
    // Alerta: Carga duplicada el mismo día
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total
        FROM cargas_combustible
        WHERE unidad_id = :unidad_id
          AND DATE(fecha_carga) = CURDATE()
          AND id != :carga_id
    ");
    $stmt->execute(['unidad_id' => $unidadId, 'carga_id' => $cargaId]);
    $resultado = $stmt->fetch();
    
    if ($resultado['total'] > 0) {
        $alertas[] = [
            'tipo' => 'carga_duplicada',
            'descripcion' => 'Ya existe otra carga registrada hoy para esta unidad',
            'severidad' => 'alta'
        ];
    }
    
    // Alerta: Fuera de geofence
    if (!$dentroGeofence) {
        $alertas[] = [
            'tipo' => 'fuera_geofence',
            'descripcion' => 'La carga se realizó fuera de las gasolineras autorizadas',
            'severidad' => 'media'
        ];
    }
    
    // Alerta: Unidad real difiere de la asignada
    if ($numeroUnidadAsignada && $numeroUnidadReal && $numeroUnidadReal !== $numeroUnidadAsignada) {
        $alertas[] = [
            'tipo' => 'otra',
            'descripcion' => "Unidad real ({$numeroUnidadReal}) difiere de la asignada a la ruta ({$numeroUnidadAsignada})",
            'severidad' => 'media'
        ];
    }
    
    // Insertar alertas
    if (!empty($alertas)) {
        $stmtAlerta = $conn->prepare("
            INSERT INTO alertas (carga_id, tipo_alerta, descripcion, severidad)
            VALUES (:carga_id, :tipo, :descripcion, :severidad)
        ");
        
        foreach ($alertas as $alerta) {
            $stmtAlerta->execute([
                'carga_id' => $cargaId,
                'tipo' => $alerta['tipo'],
                'descripcion' => $alerta['descripcion'],
                'severidad' => $alerta['severidad']
            ]);
        }
        
        // Actualizar estado de la carga a 'alerta'
        $conn->prepare("UPDATE cargas_combustible SET estado = 'alerta', motivo_alerta = :motivo WHERE id = :id")
             ->execute([
                 'id' => $cargaId,
                 'motivo' => implode('; ', array_column($alertas, 'descripcion'))
             ]);
    }
    
    if ($conn->inTransaction()) {
        $conn->commit();
    }
    
    jsonResponse([
        'success' => true,
        'message' => 'Carga registrada exitosamente',
        'api_version' => API_GUARDAR_CARGA_VERSION,
        'carga_id' => $cargaId,
        'alertas' => $alertas,
        'rendimiento' => $rendimiento ? round($rendimiento, 2) : null
    ]);
    
} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    error_log("Error en guardar_carga: " . $e->getMessage());
    jsonResponse([
        'success' => false,
        'message' => 'Error al guardar (api ' . API_GUARDAR_CARGA_VERSION . '): ' . $e->getMessage(),
        'api_version' => API_GUARDAR_CARGA_VERSION,
    ], 500);
}
?>