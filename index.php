<?php
// index.php - Página principal con protección de sesión
session_start();

// Verificar si el usuario está autenticado
if (!isset($_SESSION['usuario_id'])) {
    header('Location: login.php');
    exit;
}

$usuario_nombre = $_SESSION['nombre_completo'] ?? $_SESSION['username'] ?? 'Usuario';
$usuario_rol = $_SESSION['rol'] ?? 'usuario';

// Normalizar rol para controles UI
$usuario_rol_norm = strtolower(trim((string)$usuario_rol));
if ($usuario_rol_norm === 'administrador' || $usuario_rol_norm === 'administrator') {
    $usuario_rol_norm = 'admin';
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
    <meta name="theme-color" content="#da1929">
    <title>Control de Diesel</title>
    <link rel="icon" href="logo.png" type="image/png">
    <link rel="apple-touch-icon" href="logo.png">
    <link rel="manifest" href="manifest.json">
    <style>
        :root {
            --primary: #da1929;
            --primary-dark: #b01420;
            --primary-light: #ff3545;
            --secondary: #2c3e50;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --gray-200: #e5e7eb;
            --gray-300: #d1d5db;
            --gray-400: #9ca3af;
            --gray-500: #6b7280;
            --gray-600: #4b5563;
            --gray-700: #374151;
            --gray-800: #1f2937;
            --gray-900: #111827;
            --success: #059669;
            --warning: #f59e0b;
            --danger: #ef4444;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #e9ecef 100%);
            min-height: 100vh;
            -webkit-text-size-adjust: 100%;
            -webkit-font-smoothing: antialiased;
        }

        .header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            padding: 16px;
            box-shadow: 0 4px 20px rgba(218, 25, 41, 0.25);
            position: sticky;
            top: 0;
            z-index: 1000;
        }

        @media (min-width: 480px) {
            .header {
                padding: 24px 20px;
            }
        }

        .header h1 {
            font-size: 22px;
            font-weight: 700;
            letter-spacing: -0.5px;
            margin: 0;
        }

        @media (min-width: 480px) {
            .header h1 {
                font-size: 28px;
            }
        }

        .header p {
            margin-top: 4px;
            font-size: 13px;
            opacity: 0.9;
        }

        @media (min-width: 480px) {
            .header p {
                font-size: 14px;
            }
        }

        .user-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid rgba(255, 255, 255, 0.25);
            font-size: 13px;
            font-weight: 500;
        }

        .logout-btn {
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: white;
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 600;
            font-size: 13px;
        }

        .logout-btn:hover {
            background: rgba(255, 255, 255, 0.25);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        .user-actions {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .dashboard-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.3);
            color: white;
            padding: 8px 14px;
            border-radius: 8px;
            text-decoration: none;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 700;
            font-size: 13px;
            white-space: nowrap;
        }

        .dashboard-btn:hover {
            background: rgba(255, 255, 255, 0.25);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        }

        .status-indicator {
            display: inline-block;
            width: 10px;
            height: 10px;
            border-radius: 50%;
            margin-right: 8px;
            box-shadow: 0 0 8px currentColor;
        }

        .status-online {
            background: #10b981;
            animation: pulse 2s ease-in-out infinite;
        }

        .status-offline {
            background: #ef4444;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }

        .container {
            max-width: 640px;
            margin: 0 auto;
            padding: 16px 12px 80px;
        }

        @media (min-width: 480px) {
            .container {
                padding: 24px 20px 80px;
            }
        }

        .card {
            background: white;
            border-radius: 14px;
            padding: 18px 16px;
            margin-bottom: 16px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05), 0 8px 24px rgba(0, 0, 0, 0.05);
            border: 1px solid var(--gray-100);
        }

        @media (min-width: 480px) {
            .card {
                border-radius: 16px;
                padding: 24px;
                margin-bottom: 20px;
            }
        }

        .card h2 {
            color: var(--gray-900);
            font-size: 19px;
            font-weight: 700;
            margin-bottom: 16px;
            letter-spacing: -0.3px;
        }

        @media (min-width: 480px) {
            .card h2 {
                font-size: 22px;
                margin-bottom: 20px;
            }
        }

        .menu-btn {
            width: 100%;
            padding: 16px;
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: white;
            margin-bottom: 12px;
            text-align: left;
            display: flex;
            align-items: center;
            gap: 14px;
            position: relative;
            overflow: hidden;
            min-height: 72px;
        }

        @media (min-width: 480px) {
            .menu-btn {
                padding: 20px;
                border-radius: 14px;
                font-size: 17px;
                gap: 16px;
                margin-bottom: 16px;
                min-height: auto;
            }
        }

        .menu-btn::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            width: 4px;
            height: 100%;
            background: var(--primary);
            transform: scaleY(0);
            transition: transform 0.3s ease;
        }

        .menu-btn:hover {
            border-color: var(--primary);
            background: linear-gradient(135deg, #ffffff 0%, #fff5f6 100%);
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(218, 25, 41, 0.15);
        }

        .menu-btn:hover::before {
            transform: scaleY(1);
        }

        .menu-btn:active {
            transform: translateY(0);
        }

        .menu-btn .icon {
            font-size: 32px;
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #fff5f6 0%, #ffe8ea 100%);
            border-radius: 10px;
            flex-shrink: 0;
        }

        @media (min-width: 480px) {
            .menu-btn .icon {
                font-size: 36px;
                width: 56px;
                height: 56px;
                border-radius: 12px;
            }
        }

        .menu-btn .text {
            flex: 1;
        }

        .menu-btn .text div {
            color: var(--gray-900);
        }

        .menu-btn .text small {
            display: block;
            font-weight: 400;
            color: var(--gray-500);
            margin-top: 4px;
            font-size: 13px;
            line-height: 1.4;
        }

        .form-group {
            margin-bottom: 20px;
        }

        label {
            display: block;
            font-weight: 600;
            margin-bottom: 6px;
            color: var(--gray-800);
            font-size: 14px;
        }

        @media (min-width: 480px) {
            label {
                margin-bottom: 8px;
            }
        }

        input, select, textarea {
            width: 100%;
            padding: 12px;
            border: 2px solid var(--gray-200);
            border-radius: 8px;
            font-size: 16px;
            transition: all 0.2s ease;
            font-family: inherit;
            background: white;
        }

        @media (min-width: 480px) {
            input, select, textarea {
                padding: 12px 14px;
                border-radius: 10px;
                font-size: 15px;
            }
        }

        input:focus, select:focus, textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(218, 25, 41, 0.1);
        }

        input:disabled, select:disabled, textarea:disabled {
            background: var(--gray-50);
            color: var(--gray-500);
        }

        .btn {
            width: 100%;
            padding: 13px 16px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
            overflow: hidden;
            min-height: 48px;
        }

        @media (min-width: 480px) {
            .btn {
                padding: 14px 20px;
                border-radius: 10px;
                font-size: 15px;
                min-height: auto;
            }
        }

        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(218, 25, 41, 0.3);
        }

        .btn-primary:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(218, 25, 41, 0.35);
        }

        .btn-secondary {
            background: var(--gray-600);
            color: white;
            margin-top: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
        }

        .btn-secondary:hover:not(:disabled) {
            background: var(--gray-700);
            transform: translateY(-1px);
        }

        .btn-success {
            background: linear-gradient(135deg, var(--success) 0%, #047857 100%);
            color: white;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
        }

        .btn-success:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(5, 150, 105, 0.4);
        }

        .photo-preview {
            width: 100%;
            max-height: 200px;
            object-fit: cover;
            border-radius: 10px;
            margin-top: 10px;
            border: 2px solid var(--gray-200);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }

        .scanner-container {
            position: relative;
            width: 100%;
            max-width: 400px;
            margin: 20px auto;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 8px 24px rgba(0, 0, 0, 0.15);
        }

        #video {
            width: 100%;
            height: auto;
            display: block;
        }

        .scanner-overlay {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 250px;
            height: 250px;
            border: 3px solid var(--primary);
            border-radius: 16px;
            box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.6), 0 0 20px rgba(218, 25, 41, 0.5);
        }

        .scanner-line {
            position: absolute;
            width: 100%;
            height: 3px;
            background: linear-gradient(90deg, transparent, var(--primary), transparent);
            box-shadow: 0 0 10px var(--primary);
            animation: scan 2s ease-in-out infinite;
        }

        @keyframes scan {
            0%, 100% { top: 0; opacity: 0; }
            10% { opacity: 1; }
            90% { opacity: 1; }
            100% { top: 100%; opacity: 0; }
        }

        .hidden {
            display: none !important;
        }

        .modal-overlay.hidden {
            display: none !important;
            visibility: hidden;
            opacity: 0;
            pointer-events: none;
        }

        .unidad-item {
            padding: 18px;
            border: 2px solid var(--gray-200);
            border-radius: 12px;
            margin-bottom: 12px;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            background: white;
        }

        .unidad-item:hover {
            border-color: var(--primary);
            background: linear-gradient(135deg, #ffffff 0%, #fff5f6 100%);
            transform: translateY(-2px);
            box-shadow: 0 8px 16px rgba(218, 25, 41, 0.1);
        }

        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            margin-left: 8px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-active {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            border: 1px solid #6ee7b7;
        }

        .badge-inactive {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            border: 1px solid #fca5a5;
        }

        .alert {
            padding: 14px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            border-left: 4px solid;
            font-weight: 500;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .alert-warning {
            background: #fffbeb;
            border-color: var(--warning);
            color: #92400e;
        }

        .alert-success {
            background: #d1fae5;
            border-color: var(--success);
            color: #065f46;
        }

        .loading {
            text-align: center;
            padding: 40px 20px;
        }

        .loading p {
            margin-top: 16px;
            color: var(--gray-600);
            font-weight: 500;
        }

        .spinner {
            border: 3px solid var(--gray-200);
            border-top: 3px solid var(--primary);
            border-radius: 50%;
            width: 48px;
            height: 48px;
            animation: spin 0.8s linear infinite;
            margin: 0 auto;
        }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--gray-100);
        }

        ::-webkit-scrollbar-thumb {
            background: var(--primary);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--primary-dark);
        }

        body.modal-open {
            overflow: hidden;
        }

        .section-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--gray-800);
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .form-section {
            margin-bottom: 28px;
        }

        .form-grid {
            display: grid;
            gap: 16px;
        }

        .form-group.span-2 {
            grid-column: 1 / -1;
        }

        @media (min-width: 640px) {
            .form-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .form-grid .form-group.span-2 {
                grid-column: span 2;
            }
        }

        .kpi-grid {
            display: grid;
            gap: 12px;
            margin-top: 16px;
            margin-bottom: 12px;
        }

        @media (min-width: 600px) {
            .kpi-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        .kpi-card {
            background: var(--gray-50);
            border: 1px solid var(--gray-200);
            border-radius: 12px;
            padding: 14px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.06);
        }

        .kpi-label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            color: var(--gray-500);
            letter-spacing: 0.6px;
        }

        .kpi-value {
            display: block;
            font-size: 22px;
            font-weight: 700;
            color: var(--gray-900);
            margin-top: 8px;
        }

        .kpi-sub {
            display: block;
            font-size: 12px;
            color: var(--gray-500);
            margin-top: 6px;
        }

        .historial-grid {
            display: grid;
            gap: 12px;
        }

        .historial-card {
            padding: 16px;
            border-radius: 10px;
            background: linear-gradient(135deg, #fff5f6 0%, #ffffff 100%);
            border: 1px solid var(--gray-200);
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
        }

        .historial-card strong {
            font-size: 16px;
            color: var(--gray-900);
        }

        .historial-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-top: 10px;
            font-size: 13px;
            color: var(--gray-600);
        }

        .historial-empty {
            padding: 16px;
            border-radius: 10px;
            background: var(--gray-50);
            color: var(--gray-600);
            text-align: center;
            border: 1px dashed var(--gray-200);
        }

        .modal-overlay {
            position: fixed;
            inset: 0;
            background: rgba(17, 24, 39, 0.55);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            z-index: 2000;
        }

        .modal-content {
            background: white;
            border-radius: 16px;
            width: 100%;
            max-width: 520px;
            padding: 24px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35);
            position: relative;
        }

        .modal-header {
            margin-bottom: 16px;
        }

        .modal-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            justify-content: flex-end;
            margin-top: 20px;
        }

        .modal-actions .btn {
            width: auto;
            margin-top: 0;
            min-width: 120px;
        }

        /* ========================================
           MINIMAL OVERRIDES 2026-04-20
        ======================================== */
        body {
            background: var(--gray-50);
        }

        .header {
            background: var(--primary);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.08);
        }

        .status-indicator {
            box-shadow: none;
        }

        .status-online {
            animation: none;
        }

        .card {
            border: 1px solid var(--gray-200);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.06);
        }

        .menu-btn {
            border-width: 1px;
        }

        .menu-btn:hover,
        .unidad-item:hover,
        .btn-primary:hover:not(:disabled),
        .btn-success:hover:not(:disabled),
        .btn-secondary:hover:not(:disabled),
        .logout-btn:hover,
        .dashboard-btn:hover {
            transform: none;
            box-shadow: none;
        }

        .menu-btn:hover,
        .unidad-item:hover {
            background: var(--gray-50);
        }

        .menu-btn .icon {
            background: var(--gray-50);
            border: 1px solid var(--gray-200);
        }

        input,
        select,
        textarea {
            border-width: 1px;
        }

        input:focus,
        select:focus,
        textarea:focus {
            box-shadow: 0 0 0 3px rgba(218, 25, 41, 0.12);
        }

        .btn-primary {
            background: var(--primary);
            box-shadow: none;
        }

        .btn-primary:hover:not(:disabled) {
            background: var(--primary-dark);
        }

        .btn-success {
            background: var(--success);
            box-shadow: none;
        }

        .btn-secondary {
            box-shadow: none;
        }

        .scanner-container {
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.10);
        }

        .scanner-overlay {
            box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.6);
        }

        .alert {
            animation: none;
        }

        .modal-content {
            box-shadow: 0 10px 25px rgba(0, 0, 0, 0.18);
        }
    </style>
    <link rel="stylesheet" href="assets/unified-theme.css?v=20260425">
</head>
<body data-role="<?= htmlspecialchars($usuario_rol) ?>">
    <div class="header">
        <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 8px;">
            <img src="logo.png" alt="Logo" style="width: 48px; height: 48px; object-fit: contain; background: white; padding: 4px; border-radius: 8px;">
            <div>
                <h1 style="margin: 0;">Control de Diesel</h1>
                <p style="margin: 0; opacity: 0.9;">Sistema de Gestión de Combustible</p>
            </div>
        </div>
        <div style="margin-top: 10px;">
            <span class="status-indicator" id="statusIndicator"></span>
            <span id="statusText">Verificando conexión...</span>
        </div>
        <div class="user-info">
            <span>👤 <?php echo htmlspecialchars($usuario_nombre); ?> (<?php echo htmlspecialchars($usuario_rol); ?>)</span>
            <div class="user-actions">
                <?php if (in_array($usuario_rol_norm, ['admin', 'supervisor'], true)): ?>
                    <a class="dashboard-btn" href="dashboard/index.php">📊 Dashboard</a>
                <?php endif; ?>
                <button class="logout-btn" onclick="cerrarSesion()">Cerrar Sesión</button>
            </div>
        </div>
    </div>

    <div class="container">
        <div id="alertContainer"></div>
        
        <!-- MENÚ PRINCIPAL -->
        <div class="card" id="menuPrincipal">
            <h2 style="margin-bottom: 20px;">¿Qué deseas hacer?</h2>
            
            <button class="menu-btn" onclick="iniciarRegistroCarga()">
                <span class="icon">⛽</span>
                <div class="text">
                    <div>Registrar Carga</div>
                    <small>Cargar combustible a una unidad existente</small>
                </div>
            </button>
            
            <button class="menu-btn" onclick="iniciarAltaUnidad()">
                <span class="icon">➕</span>
                <div class="text">
                    <div>Alta de Unidad</div>
                    <small>Registrar una nueva unidad en el sistema</small>
                </div>
            </button>
            
            <button class="menu-btn" onclick="verTodasUnidades()">
                <span class="icon">📋</span>
                <div class="text">
                    <div>Ver Unidades</div>
                    <small>Lista de todas las unidades registradas</small>
                </div>
            </button>

            <button class="menu-btn" onclick="verUnidadesHoy()">
                <span class="icon">📅</span>
                <div class="text">
                    <div>Control de Cargas (Hoy)</div>
                    <small>Ver cuáles ya cargaron hoy, cuántas veces y cuántos litros</small>
                </div>
            </button>
        </div>

        <!-- SCANNER QR -->
        <div class="card hidden" id="scannerCard">
            <h2 id="scannerTitle">Ingresar código</h2>
            <p style="color: #6b7280; margin-bottom: 20px;" id="scannerDesc">
                Ingresa el número de ruta, unidad o QR (sin usar cámara)
            </p>
            
            <div class="form-group" style="margin-top: 20px;">
                <label>Ruta / Unidad / Código *</label>
                <input type="text" id="qrManual" placeholder="Ej: 101, 580 o QR-001">
                <button class="btn btn-primary" style="margin-top: 10px;" onclick="procesarQRManual()">
                    Continuar
                </button>
            </div>
            
            <button class="btn btn-secondary" onclick="volverMenu()">Cancelar</button>
        </div>

        <!-- INFO UNIDAD + HISTORIAL (para carga) -->
        <div class="card hidden" id="infoUnidadCard">
            <h2>Unidad <span id="numeroUnidad"></span></h2>
            <p><strong>Ruta:</strong> <span id="rutaUnidad"></span></p>
            <p><strong>Vendedor:</strong> <span id="vendedorUnidad"></span></p>

            <div class="kpi-grid">
                <div class="kpi-card">
                    <span class="kpi-label">Última carga</span>
                    <span class="kpi-value" id="kpiLitros">--</span>
                    <span class="kpi-sub" id="kpiTotalPagado">Sin registros</span>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label">Rendimiento promedio</span>
                    <span class="kpi-value" id="kpiRendimiento">--</span>
                    <span class="kpi-sub">Basado en últimas 3 cargas</span>
                </div>
                <div class="kpi-card">
                    <span class="kpi-label">Días sin cargar</span>
                    <span class="kpi-value" id="kpiDias">--</span>
                    <span class="kpi-sub" id="kpiDiasDetalle">Sin registros</span>
                </div>
            </div>

            <h3 class="section-title">Últimas cargas registradas</h3>
            <div id="historialCargas" class="historial-grid"></div>

            <button class="btn btn-primary" onclick="continuarCarga()">Continuar con la Carga</button>
            <button class="btn btn-secondary" onclick="volverMenu()">Cancelar</button>
        </div>

        <!-- FORMULARIO CARGA DE COMBUSTIBLE -->
        <div class="card hidden" id="formCargaCard">
            <h2>Registrar Carga de Combustible</h2>
            <form id="formCarga" onsubmit="return false;">
                <div class="form-section">
                    <h3 class="section-title">Información de la unidad</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Ruta</label>
                            <input type="text" id="rutaInfo" readonly style="background: #f3f4f6; cursor: not-allowed;">
                        </div>
                        <div class="form-group">
                            <label>Unidad Real que Carga *</label>
                            <input type="text" id="numeroUnidadReal" required placeholder="Ej: 580" style="font-weight: 600;">
                            <small style="color: #6b7280; font-size: 12px; display: block; margin-top: 4px;">✏️ Editable: Si carga con otra unidad, modifica el número aquí</small>
                        </div>
                    </div>
                </div>
                <?php if (in_array($usuario_rol_norm, ['supervisor', 'admin'], true)): ?>
                <div class="form-section" style="background: #fef3c7; border-left: 4px solid #f59e0b;">
                    <h3 class="section-title" style="color: #92400e;">📅 Fecha de la Carga (Privilegio Supervisor)</h3>
                    <div class="form-grid">
                        <div class="form-group span-2">
                            <label>Fecha y Hora de la Carga</label>
                            <input type="datetime-local" id="fechaCargaPersonalizada" style="font-weight: 500;">
                            <small style="color: #92400e; font-size: 12px; display: block; margin-top: 4px;">⚠️ Dejar vacío para usar fecha/hora actual. Máximo 60 días atrás.</small>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                <div class="form-section">
                    <h3 class="section-title">Datos de la carga</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Litros Cargados *</label>
                            <input type="number" step="0.01" min="0" inputmode="decimal" id="litros" required placeholder="0.00" oninput="recalcularImportes()">
                        </div>
                        <div class="form-group">
                            <label>Precio por Litro</label>
                            <input type="number" step="0.01" min="0" inputmode="decimal" id="precioLitro" placeholder="0.00" oninput="setCalcMode('precio'); recalcularImportes()" onfocus="setCalcMode('precio')">
                        </div>
                        <div class="form-group span-2">
                            <label>Total Pagado</label>
                            <input type="number" step="0.01" min="0" inputmode="decimal" id="totalPagado" placeholder="0.00" oninput="setCalcMode('total'); recalcularImportes()" onfocus="setCalcMode('total')">
                        </div>
                        <div class="form-group">
                            <label>Tipo de Combustible</label>
                            <select id="tipoCombustible">
                                <option value="Diesel">Diesel</option>
                                <option value="Gasolina">Gasolina</option>
                            </select>
                        </div>
                        <div class="form-group span-2">
                            <label>Kilometraje Actual *</label>
                            <input type="number" min="0" inputmode="numeric" id="kilometraje" required placeholder="0">
                        </div>
                    </div>
                </div>

                <div class="form-section" id="soportesVisualesSection">
                    <h3 class="section-title">Soportes visuales</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Foto del Ticket *</label>
                            <input type="file" accept="image/*" id="fotoTicket" onchange="previsualizarFoto(this, 'previewTicket')">
                                <button type="button" class="btn btn-secondary" style="margin-top: 10px;" onclick="document.getElementById('fotoTicketCam').click()">Tomar foto</button>
                                <input type="file" accept="image/*" capture="environment" id="fotoTicketCam" class="hidden" onchange="onSeleccionFoto(this, 'fotoTicket', 'previewTicket')">
                                <img id="previewTicket" class="photo-preview hidden">
                        </div>
                        <div class="form-group">
                            <label>Foto del Odómetro *</label>
                            <input type="file" accept="image/*" id="fotoOdometro" onchange="previsualizarFoto(this, 'previewOdometro')">
                                <button type="button" class="btn btn-secondary" style="margin-top: 10px;" onclick="document.getElementById('fotoOdometroCam').click()">Tomar foto</button>
                                <input type="file" accept="image/*" capture="environment" id="fotoOdometroCam" class="hidden" onchange="onSeleccionFoto(this, 'fotoOdometro', 'previewOdometro')">
                                <img id="previewOdometro" class="photo-preview hidden">
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h3 class="section-title">Detalles adicionales</h3>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Gasolinera</label>
                            <input type="text" id="gasolinera" placeholder="Nombre de la gasolinera">
                        </div>
                        <div class="form-group span-2">
                            <label>Observaciones</label>
                            <textarea id="observaciones" rows="3"></textarea>
                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" onclick="guardarCarga()">Guardar Carga</button>
                <button type="button" class="btn btn-secondary" onclick="volverMenu()">Cancelar</button>
            </form>
        </div>

        <!-- FORMULARIO ALTA DE UNIDAD -->
        <div class="card hidden" id="formUnidadCard">
            <h2>Registrar Nueva Unidad</h2>
            <form id="formUnidad" onsubmit="return false;">
                <div class="form-group">
                    <label>Código QR *</label>
                    <input type="text" id="qrCodeUnidad" required>
                </div>

                <div class="form-group">
                    <label>Número de Unidad *</label>
                    <input type="text" id="numeroUnidadNueva" required placeholder="Ej: 001, 002, 003">
                </div>

                <div class="form-group">
                    <label>Ruta *</label>
                    <input type="text" id="rutaNueva" required placeholder="Ej: Los Mochis - Culiacán">
                </div>

                <div class="form-group">
                    <label>Vendedor Asignado *</label>
                    <input type="text" id="vendedorNuevo" required placeholder="Nombre del vendedor">
                </div>

                <div class="form-group">
                    <label>Placas</label>
                    <input type="text" id="placasNueva" placeholder="Ej: ABC-123-D">
                </div>

                <div class="form-group">
                    <label>Marca</label>
                    <input type="text" id="marcaNueva" placeholder="Ej: Freightliner">
                </div>

                <div class="form-group">
                    <label>Modelo</label>
                    <input type="text" id="modeloNuevo" placeholder="Ej: Cascadia 2020">
                </div>

                <div class="form-group">
                    <label>Capacidad del Tanque (litros)</label>
                    <input type="number" step="0.01" id="capacidadTanqueNueva" placeholder="Ej: 400">
                </div>

                <button type="submit" class="btn btn-success" onclick="guardarUnidad()">
                    Guardar Unidad
                </button>
                <button type="button" class="btn btn-secondary" onclick="volverMenu()">
                    Cancelar
                </button>
            </form>
        </div>

        <!-- LISTA DE UNIDADES -->
        <div class="card hidden" id="listaUnidadesCard">
            <h2 id="listaUnidadesTitle">Unidades Registradas</h2>
            <p id="listaUnidadesResumen" style="color: #6b7280; margin: 6px 0 14px;"></p>
            <div id="unidadesList" style="max-height: 400px; overflow-y: auto;"></div>
            <button class="btn btn-secondary" onclick="volverMenu()">Volver</button>
        </div>

        <div class="loading hidden" id="loadingIndicator">
            <div class="spinner"></div>
            <p style="margin-top: 10px;">Procesando...</p>
        </div>
    </div>

    <script>
        const USER_ROLE = (document.body.dataset.role || 'usuario').toLowerCase();
        const OMITIR_FOTOS = USER_ROLE === 'supervisor';

        let modoActual = null; // 'carga' o 'alta'
        let unidadActual = null;
        let isOnline = navigator.onLine;
        let ubicacion = null;

        function aplicarReglasPorRol() {
            if (!OMITIR_FOTOS) return;
            const section = document.getElementById('soportesVisualesSection');
            if (section) section.classList.add('hidden');
            const ticket = document.getElementById('fotoTicket');
            const odometro = document.getElementById('fotoOdometro');
            const ticketCam = document.getElementById('fotoTicketCam');
            const odometroCam = document.getElementById('fotoOdometroCam');
            if (ticket) ticket.value = '';
            if (odometro) odometro.value = '';
            if (ticketCam) ticketCam.value = '';
            if (odometroCam) odometroCam.value = '';
        }

        function getLocalDateTimeString(d = new Date()) {
            const pad = (n) => String(n).padStart(2, '0');
            return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
        }

        function openDieselDB() {
            return new Promise((resolve, reject) => {
                const request = indexedDB.open('DieselDB', 1);
                request.onupgradeneeded = () => {
                    const db = request.result;
                    if (!db.objectStoreNames.contains('cargas_pendientes')) {
                        db.createObjectStore('cargas_pendientes', { keyPath: 'id', autoIncrement: true });
                    }
                };
                request.onerror = () => reject(request.error);
                request.onsuccess = () => resolve(request.result);
            });
        }

        function serializeFormData(formData) {
            const entries = [];
            for (const [key, value] of formData.entries()) {
                if (value instanceof Blob) {
                    entries.push([key, {
                        __file: true,
                        name: value.name || 'archivo',
                        type: value.type || 'application/octet-stream',
                        blob: value
                    }]);
                } else {
                    entries.push([key, value]);
                }
            }
            return entries;
        }

        async function enqueueCarga(formData) {
            const db = await openDieselDB();
            const tx = db.transaction('cargas_pendientes', 'readwrite');
            const store = tx.objectStore('cargas_pendientes');
            await store.add({
                created_at: Date.now(),
                data: serializeFormData(formData)
            });
            await new Promise((resolve, reject) => {
                tx.oncomplete = resolve;
                tx.onerror = () => reject(tx.error);
                tx.onabort = () => reject(tx.error);
            });

            if ('serviceWorker' in navigator) {
                const reg = await navigator.serviceWorker.ready;
                if ('sync' in reg) {
                    try { await reg.sync.register('sync-cargas'); } catch (_) { /* noop */ }
                }
            }
        }

        async function trySyncFromPage() {
            if (!navigator.onLine) return;
            const db = await openDieselDB();
            const tx = db.transaction('cargas_pendientes', 'readonly');
            const store = tx.objectStore('cargas_pendientes');
            const cargas = await store.getAll();

            for (const carga of cargas) {
                const fd = new FormData();
                for (const [key, value] of (carga.data || [])) {
                    if (value && typeof value === 'object' && value.__file && value.blob) {
                        fd.append(key, value.blob, value.name || 'archivo');
                    } else {
                        fd.append(key, value);
                    }
                }

                try {
                    const response = await fetch('api/guardar_carga.php', { method: 'POST', body: fd });
                    let ok = response.ok;
                    try {
                        const json = await response.clone().json();
                        ok = ok && !!json.success;
                    } catch (_) {}

                    if (ok) {
                        const txDelete = db.transaction('cargas_pendientes', 'readwrite');
                        await txDelete.objectStore('cargas_pendientes').delete(carga.id);
                    }
                } catch (_) {
                    return;
                }
            }
        }

        // Inicializar
        window.addEventListener('load', () => {
            aplicarReglasPorRol();
            updateOnlineStatus();
            getLocation();
            verificarSesionActiva();
            
            if ('serviceWorker' in navigator) {
                navigator.serviceWorker.register('sw.js', { updateViaCache: 'none' })
                    .then((registration) => {
                        // Forzar chequeo de actualización al cargar
                        try { registration.update(); } catch (_) {}

                        // Si llega una nueva versión, activarla de inmediato
                        registration.addEventListener('updatefound', () => {
                            const newWorker = registration.installing;
                            if (!newWorker) return;

                            newWorker.addEventListener('statechange', () => {
                                if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
                                    newWorker.postMessage({ type: 'SKIP_WAITING' });
                                }
                            });
                        });

                        // Recargar una sola vez cuando el SW nuevo tome control
                        let refreshing = false;
                        navigator.serviceWorker.addEventListener('controllerchange', () => {
                            if (refreshing) return;
                            refreshing = true;
                            window.location.reload();
                        });
                    })
                    .catch((err) => console.warn('SW register failed:', err));
            }
        });

        window.addEventListener('online', updateOnlineStatus);
        window.addEventListener('offline', updateOnlineStatus);

        window.addEventListener('online', () => {
            // Fallback si no hay Background Sync
            trySyncFromPage();
        });

        // Verificar sesión cada 5 minutos
        setInterval(verificarSesionActiva, 300000);

        async function verificarSesionActiva() {
            try {
                const response = await fetch('verificar_sesion.php');
                const data = await response.json();
                
                if (!data.autenticado) {
                    alert('Tu sesión ha expirado. Serás redirigido al login.');
                    window.location.href = 'login.php';
                }
            } catch (error) {
                console.error('Error verificando sesión:', error);
            }
        }

        function cerrarSesion() {
            if (confirm('¿Deseas cerrar sesión?')) {
                window.location.href = 'logout.php';
            }
        }

        function updateOnlineStatus() {
            isOnline = navigator.onLine;
            const indicator = document.getElementById('statusIndicator');
            const text = document.getElementById('statusText');
            
            if (isOnline) {
                indicator.className = 'status-indicator status-online';
                text.textContent = 'Conectado';
            } else {
                indicator.className = 'status-indicator status-offline';
                text.textContent = 'Modo Offline';
            }
        }

        function getLocation() {
            if (navigator.geolocation) {
                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        ubicacion = {
                            lat: position.coords.latitude,
                            lng: position.coords.longitude
                        };
                    },
                    (error) => console.log('Error obteniendo ubicación:', error)
                );
            }
        }

        // ===== MENÚ PRINCIPAL =====
        function iniciarRegistroCarga() {
            modoActual = 'carga';
            ocultarTodo();
            document.getElementById('scannerTitle').textContent = 'Ingresar unidad';
            document.getElementById('scannerDesc').textContent = 'Ingresa el número de ruta, unidad o código QR a cargar';
            document.getElementById('scannerCard').classList.remove('hidden');
            setTimeout(() => document.getElementById('qrManual')?.focus(), 0);
        }

        function iniciarAltaUnidad() {
            modoActual = 'alta';
            ocultarTodo();
            document.getElementById('scannerTitle').textContent = 'Alta de unidad';
            document.getElementById('scannerDesc').textContent = 'Ingresa el código de la nueva unidad';
            document.getElementById('scannerCard').classList.remove('hidden');
            setTimeout(() => document.getElementById('qrManual')?.focus(), 0);
        }

        function verTodasUnidades() {
            cargarListaUnidades();
        }

        function verUnidadesHoy() {
            cargarListaUnidadesHoy();
        }

        // ===== LECTOR QR (DESHABILITADO) =====
        function detenerScanner() {
            // Ya no se usa cámara/lector QR. Se deja como no-op por compatibilidad.
        }

        function procesarQRManual() {
            const qr = normalizarQr(document.getElementById('qrManual').value);
            if (!qr) {
                mostrarAlerta('Ingresa la ruta, unidad o código', 'warning');
                return;
            }
            detenerScanner();
            procesarQR(qr);
        }

        function normalizarQr(valor) {
            if (valor === null || valor === undefined) return '';
            // Evita errores por caracteres invisibles (CR/LF/TAB) que llegan del lector QR
            return String(valor)
                .replace(/[\u0000-\u001F\u007F]/g, '')
                .trim();
        }

        async function procesarQR(qrCode) {
            mostrarLoading(true);

            if (modoActual === 'carga') {
                // Buscar unidad existente
                try {
                    const response = await fetch('api/buscar_unidad.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ qr_code: qrCode })
                    });

                    const data = await response.json();
                    
                    if (data.success) {
                        unidadActual = data.unidad;
                        mostrarInfoUnidad(data.unidad, data.ultimas_cargas);
                    } else {
                        mostrarAlerta('Unidad no encontrada. ¿Deseas darla de alta?', 'warning');
                        setTimeout(() => {
                            if (confirm('¿Registrar esta unidad como nueva?')) {
                                modoActual = 'alta';
                                mostrarFormularioUnidad(qrCode);
                            } else {
                                volverMenu();
                            }
                        }, 100);
                    }
                } catch (error) {
                    // En modo avión: permitir capturar la carga y resolver unidad al sincronizar.
                    if (!navigator.onLine) {
                        unidadActual = {
                            id: 0,
                            qr_code: qrCode,
                            numero_unidad: '',
                            ruta: '',
                            vendedor: ''
                        };
                        mostrarAlerta('Sin conexión: puedes capturar la carga y se sincroniza después.', 'warning');
                        ocultarTodo();
                        document.getElementById('formCargaCard').classList.remove('hidden');
                        // Pre-llenar lo que se pueda
                        document.getElementById('rutaInfo').value = '';
                        document.getElementById('numeroUnidadReal').value = '';
                    } else {
                        mostrarAlerta('Error al buscar unidad', 'warning');
                    }
                }
            } else if (modoActual === 'alta') {
                // Verificar si ya existe
                try {
                    const response = await fetch('api/verificar_qr.php', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ qr_code: qrCode })
                    });
                    
                    const data = await response.json();
                    
                    if (data.existe) {
                        mostrarAlerta('Este QR ya está registrado', 'warning');
                        setTimeout(() => volverMenu(), 2000);
                    } else {
                        mostrarFormularioUnidad(qrCode);
                    }
                } catch (error) {
                    mostrarAlerta('Error al verificar QR', 'warning');
                }
            }

            mostrarLoading(false);
        }

        // ===== CARGA DE COMBUSTIBLE =====
        function mostrarInfoUnidad(unidad, cargas) {
            document.getElementById('formCarga').reset();
            resetMediaPreviews();

            document.getElementById('numeroUnidad').textContent = unidad.numero_unidad;
            document.getElementById('rutaUnidad').textContent = unidad.ruta;
            document.getElementById('vendedorUnidad').textContent = unidad.vendedor;

            actualizarKPIs(cargas);
            renderHistorialCargas(cargas);

            ocultarTodo();
            document.getElementById('infoUnidadCard').classList.remove('hidden');
        }

        function continuarCarga() {
            ocultarTodo();
            document.getElementById('formCargaCard').classList.remove('hidden');
            
            // Pre-llenar información de ruta/unidad
            if (unidadActual) {
                document.getElementById('rutaInfo').value = unidadActual.ruta || '';
                document.getElementById('numeroUnidadReal').value = unidadActual.numero_unidad || '';
            }
        }

        let calcMode = 'total'; // 'total' o 'precio'

        function setCalcMode(mode) {
            if (mode === 'total' || mode === 'precio') {
                calcMode = mode;
            }
        }

        function recalcularImportes() {
            const totalEl = document.getElementById('totalPagado');
            const litrosEl = document.getElementById('litros');
            const precioEl = document.getElementById('precioLitro');

            const litros = parseFloat(litrosEl.value);
            const total = parseFloat(totalEl.value);
            const precio = parseFloat(precioEl.value);

            if (!Number.isFinite(litros) || litros <= 0) {
                return;
            }

            if (calcMode === 'total') {
                // Total + Litros => Precio
                if (Number.isFinite(total) && total >= 0) {
                    precioEl.value = (total / litros).toFixed(2);
                }
            } else {
                // Precio + Litros => Total
                if (Number.isFinite(precio) && precio >= 0) {
                    totalEl.value = (precio * litros).toFixed(2);
                }
            }
        }

        function actualizarKPIs(cargas) {
            const litrosEl = document.getElementById('kpiLitros');
            const totalEl = document.getElementById('kpiTotalPagado');
            const rendimientoEl = document.getElementById('kpiRendimiento');
            const diasEl = document.getElementById('kpiDias');
            const diasDetalleEl = document.getElementById('kpiDiasDetalle');

            if (!cargas || cargas.length === 0) {
                litrosEl.textContent = '--';
                totalEl.textContent = 'Sin registros';
                rendimientoEl.textContent = '--';
                diasEl.textContent = '--';
                diasDetalleEl.textContent = 'Sin registros';
                return;
            }

            const ultima = cargas[0];
            const litros = parseFloat(ultima.litros_cargados);
            litrosEl.textContent = Number.isFinite(litros) ? `${litros.toFixed(2)} L` : '--';
            totalEl.textContent = ultima.total_pagado ? formatearMoneda(ultima.total_pagado) : 'Sin registros';

            const rendimientos = cargas
                .map(c => parseFloat(c.rendimiento))
                .filter(valor => Number.isFinite(valor) && valor > 0);

            if (rendimientos.length) {
                const promedio = rendimientos.reduce((sum, val) => sum + val, 0) / rendimientos.length;
                rendimientoEl.textContent = `${promedio.toFixed(2)} km/L`;
            } else {
                rendimientoEl.textContent = '--';
            }

            if (ultima.fecha_carga) {
                const dias = calcularDiasDesde(ultima.fecha_carga);
                diasEl.textContent = `${dias} día${dias !== 1 ? 's' : ''}`;
                diasDetalleEl.textContent = `Última carga: ${formatearFecha(ultima.fecha_carga)}`;
            } else {
                diasEl.textContent = '--';
                diasDetalleEl.textContent = 'Sin registros';
            }
        }

        function renderHistorialCargas(cargas) {
            const historial = document.getElementById('historialCargas');
            historial.innerHTML = '';

            if (!cargas || cargas.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'historial-empty';
                empty.textContent = 'No hay cargas previas';
                historial.appendChild(empty);
                return;
            }

            cargas.forEach(carga => {
                const card = document.createElement('div');
                card.className = 'historial-card';

                const litros = parseFloat(carga.litros_cargados);
                const titulo = document.createElement('strong');
                titulo.textContent = Number.isFinite(litros) ? `${litros.toFixed(2)} L` : 'Carga registrada';
                card.appendChild(titulo);

                const meta = document.createElement('div');
                meta.className = 'historial-meta';

                meta.appendChild(crearMetaSpan(formatearFecha(carga.fecha_carga)));
                const kilometraje = formatearEntero(carga.kilometraje_actual);
                meta.appendChild(crearMetaSpan(kilometraje !== '--' ? `${kilometraje} km` : 'Kilometraje n/d'));

                const rendimiento = parseFloat(carga.rendimiento);
                meta.appendChild(crearMetaSpan(Number.isFinite(rendimiento) ? `${rendimiento.toFixed(2)} km/L` : 'Rendimiento n/d'));

                if (carga.total_pagado) {
                    meta.appendChild(crearMetaSpan(formatearMoneda(carga.total_pagado)));
                }

                if (carga.gasolinera) {
                    const gasolineraNombre = String(carga.gasolinera).trim();
                    if (gasolineraNombre) {
                        meta.appendChild(crearMetaSpan(gasolineraNombre));
                    }
                }

                card.appendChild(meta);
                historial.appendChild(card);
            });
        }

        function crearMetaSpan(texto) {
            const span = document.createElement('span');
            span.textContent = texto;
            return span;
        }

        function formatearMoneda(valor) {
            const numero = parseFloat(valor);
            if (!Number.isFinite(numero)) {
                return '$0.00';
            }
            return numero.toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
        }

        function formatearEntero(valor) {
            const numero = parseInt(valor, 10);
            if (!Number.isFinite(numero)) {
                return '--';
            }
            return numero.toLocaleString('es-MX');
        }

        function formatearFecha(valor) {
            const fecha = new Date(valor);
            if (Number.isNaN(fecha.getTime())) {
                return '--';
            }
            return fecha.toLocaleDateString('es-MX', { year: 'numeric', month: 'short', day: 'numeric' });
        }

        function calcularDiasDesde(valor) {
            const fecha = new Date(valor);
            if (Number.isNaN(fecha.getTime())) {
                return 0;
            }
            const hoy = new Date();
            const diff = hoy.getTime() - fecha.getTime();
            return Math.max(0, Math.floor(diff / (1000 * 60 * 60 * 24)));
        }

        function previsualizarFoto(input, previewId) {
            const preview = document.getElementById(previewId);
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                reader.onload = (e) => {
                    preview.src = e.target.result;
                    preview.alt = previewId === 'previewTicket' ? 'Foto del ticket de carga' : 'Foto del odómetro';
                    preview.classList.remove('hidden');
                };
                reader.readAsDataURL(input.files[0]);
            }
        }

            function onSeleccionFoto(input, otherInputId, previewId) {
                const other = document.getElementById(otherInputId);
                if (other) other.value = '';
                previsualizarFoto(input, previewId);
            }

            function obtenerArchivoFoto(ticket = true) {
                const inputGaleria = document.getElementById(ticket ? 'fotoTicket' : 'fotoOdometro');
                const inputCamara = document.getElementById(ticket ? 'fotoTicketCam' : 'fotoOdometroCam');
                return (inputGaleria && inputGaleria.files && inputGaleria.files[0]) || (inputCamara && inputCamara.files && inputCamara.files[0]) || null;
            }

        async function guardarCarga() {
            if (!validarFormularioCarga()) return;

            // En offline, puede no existir unidad_id todavía.
            const unidadIdVal = unidadActual && unidadActual.id ? Number(unidadActual.id) : 0;
            if (!unidadActual || (!unidadIdVal && navigator.onLine)) {
                mostrarAlerta('No hay unidad seleccionada. Vuelve a escanear.', 'warning');
                return;
            }

            mostrarLoading(true);

            const formData = new FormData();
            formData.append('unidad_id', String(unidadIdVal || 0));
            if (!unidadIdVal && unidadActual && unidadActual.qr_code) {
                formData.append('qr_code', String(unidadActual.qr_code));
            }
            formData.append('numero_unidad_real', document.getElementById('numeroUnidadReal').value.trim());
            
            // Si es supervisor/admin y especificó fecha personalizada
            const fechaPersonalizada = document.getElementById('fechaCargaPersonalizada');
            if (fechaPersonalizada && fechaPersonalizada.value) {
                formData.append('fecha_captura_personalizada', fechaPersonalizada.value);
            } else {
                formData.append('fecha_captura_dispositivo', getLocalDateTimeString());
            }
            
            formData.append('litros', document.getElementById('litros').value);
            formData.append('precio_litro', document.getElementById('precioLitro').value);
            formData.append('total_pagado', document.getElementById('totalPagado').value);
            formData.append('tipo_combustible', document.getElementById('tipoCombustible').value);
            formData.append('kilometraje', document.getElementById('kilometraje').value);
            formData.append('gasolinera', document.getElementById('gasolinera').value);
            formData.append('observaciones', document.getElementById('observaciones').value);
            
            // Comprimir fotos antes de enviar (excepto supervisor)
            if (!OMITIR_FOTOS) {
                 const archivoTicket = obtenerArchivoFoto(true);
                 const archivoOdometro = obtenerArchivoFoto(false);
                 const fotoTicketComprimida = await comprimirImagen(archivoTicket);
                 const fotoOdometroComprimida = await comprimirImagen(archivoOdometro);
                
                formData.append('foto_ticket', fotoTicketComprimida);
                formData.append('foto_odometro', fotoOdometroComprimida);
            }
            
            if (ubicacion) {
                formData.append('latitud', ubicacion.lat);
                formData.append('longitud', ubicacion.lng);
            }

            try {
                const response = await fetch('api/guardar_carga.php', {
                    method: 'POST',
                    body: formData
                });

                let data = null;
                try {
                    data = await response.json();
                } catch (e) {
                    const texto = await response.text();
                    throw new Error('Respuesta inválida del servidor al guardar carga: ' + (texto ? texto.slice(0, 250) : 'sin contenido'));
                }
                
                if (data.success) {
                    mostrarAlerta('Carga registrada exitosamente', 'success');
                    resetMediaPreviews();
                    setTimeout(() => volverMenu(), 2000);
                } else {
                    mostrarAlerta(data.message || 'Error al guardar', 'warning');
                }
            } catch (error) {
                const mensajeError = String(error?.message || error || '');
                const esFallaRed = !navigator.onLine || mensajeError.toLowerCase().includes('failed to fetch');

                if (esFallaRed) {
                    try {
                        if (typeof formData.has === 'function' && formData.has('carga_offline')) {
                            formData.set('carga_offline', '1');
                        } else {
                            formData.append('carga_offline', '1');
                        }
                        await enqueueCarga(formData);
                        mostrarAlerta('Sin conexión. Carga guardada para sincronizar.', 'warning');
                        resetMediaPreviews();
                        setTimeout(() => volverMenu(), 2000);
                    } catch (_) {
                        mostrarAlerta('Error al guardar offline. Intenta de nuevo.', 'warning');
                    }
                } else {
                    mostrarAlerta('Error del servidor al guardar. Intenta de nuevo.', 'warning');
                    console.error(error);
                }
            }

            mostrarLoading(false);
        }

        // Función para comprimir imágenes del lado del cliente
        async function comprimirImagen(file, maxWidth = 800, maxHeight = 1200, quality = 0.7) {
            return new Promise((resolve) => {
                const reader = new FileReader();
                
                reader.onload = (e) => {
                    const img = new Image();
                    
                    img.onload = () => {
                        const canvas = document.createElement('canvas');
                        let width = img.width;
                        let height = img.height;
                        
                        // Calcular nuevas dimensiones manteniendo aspecto
                        if (width > height) {
                            if (width > maxWidth) {
                                height = (height * maxWidth) / width;
                                width = maxWidth;
                            }
                        } else {
                            if (height > maxHeight) {
                                width = (width * maxHeight) / height;
                                height = maxHeight;
                            }
                        }
                        
                        canvas.width = width;
                        canvas.height = height;
                        
                        const ctx = canvas.getContext('2d');
                        
                        // Dibujar imagen redimensionada
                        ctx.drawImage(img, 0, 0, width, height);
                        
                        // Convertir a blob con compresión
                        canvas.toBlob((blob) => {
                            // Crear nuevo archivo con el blob comprimido
                            const compressedFile = new File([blob], file.name, {
                                type: 'image/jpeg',
                                lastModified: Date.now()
                            });
                            resolve(compressedFile);
                        }, 'image/jpeg', quality);
                    };
                    
                    img.src = e.target.result;
                };
                
                reader.readAsDataURL(file);
            });
        }

        function validarFormularioCarga() {
            if (!document.getElementById('numeroUnidadReal').value.trim()) {
                mostrarAlerta('Ingresa el número de unidad que está cargando', 'warning');
                return false;
            }
            if (!document.getElementById('totalPagado').value) {
                if (!document.getElementById('precioLitro').value) {
                    mostrarAlerta('Ingresa el total pagado o el precio por litro', 'warning');
                    return false;
                }
            }
            if (!document.getElementById('litros').value) {
                mostrarAlerta('Ingresa los litros cargados', 'warning');
                return false;
            }

            // Asegurar que ambos queden calculados antes de enviar
            recalcularImportes();
            if (!document.getElementById('precioLitro').value || !document.getElementById('totalPagado').value) {
                mostrarAlerta('Revisa litros/precio/total: falta un valor', 'warning');
                return false;
            }
            if (!OMITIR_FOTOS && !obtenerArchivoFoto(true)) {
                mostrarAlerta('Selecciona o toma la foto del ticket', 'warning');
                return false;
            }
            if (!document.getElementById('kilometraje').value) {
                mostrarAlerta('Ingresa el kilometraje', 'warning');
                return false;
            }
            if (!OMITIR_FOTOS && !obtenerArchivoFoto(false)) {
                mostrarAlerta('Selecciona o toma la foto del odómetro', 'warning');
                return false;
            }
            return true;
        }

        // ===== ALTA DE UNIDAD =====
        function mostrarFormularioUnidad(qrCode) {
            ocultarTodo();
            document.getElementById('qrCodeUnidad').value = normalizarQr(qrCode);
            document.getElementById('qrCodeUnidad').readOnly = false;
            document.getElementById('formUnidadCard').classList.remove('hidden');
        }

        async function guardarUnidad() {
            if (!validarFormularioUnidad()) return;

            mostrarLoading(true);

            const datos = {
                qr_code: normalizarQr(document.getElementById('qrCodeUnidad').value),
                numero_unidad: document.getElementById('numeroUnidadNueva').value,
                ruta: document.getElementById('rutaNueva').value,
                vendedor: document.getElementById('vendedorNuevo').value,
                placas: document.getElementById('placasNueva').value,
                marca: document.getElementById('marcaNueva').value,
                modelo: document.getElementById('modeloNuevo').value,
                capacidad_tanque: document.getElementById('capacidadTanqueNueva').value
            };

            try {
                const response = await fetch('api/registrar_unidad.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(datos)
                });

                const data = await response.json();
                
                if (data.success) {
                    mostrarAlerta('Unidad registrada exitosamente', 'success');
                    document.getElementById('formUnidad').reset();
                    setTimeout(() => volverMenu(), 2000);
                } else {
                    mostrarAlerta(data.message || 'Error al guardar unidad', 'warning');
                }
            } catch (error) {
                mostrarAlerta('Error al procesar el registro', 'warning');
                console.error(error);
            }

            mostrarLoading(false);
        }

        function validarFormularioUnidad() {
            if (!document.getElementById('qrCodeUnidad').value) {
                mostrarAlerta('El código QR es requerido', 'warning');
                return false;
            }
            if (!document.getElementById('numeroUnidadNueva').value) {
                mostrarAlerta('El número de unidad es requerido', 'warning');
                return false;
            }
            if (!document.getElementById('rutaNueva').value) {
                mostrarAlerta('La ruta es requerida', 'warning');
                return false;
            }
            if (!document.getElementById('vendedorNuevo').value) {
                mostrarAlerta('El vendedor es requerido', 'warning');
                return false;
            }
            return true;
        }

        // ===== LISTA DE UNIDADES =====
        async function cargarListaUnidades() {
            mostrarLoading(true);
            ocultarTodo();

            const titleEl = document.getElementById('listaUnidadesTitle');
            if (titleEl) titleEl.textContent = 'Unidades Registradas';
            const resumenEl = document.getElementById('listaUnidadesResumen');
            if (resumenEl) resumenEl.textContent = '';

            try {
                const response = await fetch('api/listar_unidades.php?_t=' + Date.now(), { cache: 'no-store' });
                const data = await response.json();

                if (data.success && data.unidades) {
                    const lista = document.getElementById('unidadesList');
                    lista.innerHTML = '';

                    if (data.unidades.length === 0) {
                        lista.innerHTML = '<p style="color: #6b7280; text-align: center; padding: 20px;">No hay unidades registradas</p>';
                    } else {
                        data.unidades.forEach(unidad => {
                            const div = document.createElement('div');
                            div.className = 'unidad-item';
                            const estado = unidad.activo == 1 ? 'activo' : 'inactivo';
                            div.innerHTML = `
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <div>
                                        <strong style="font-size: 18px;">Unidad ${unidad.numero_unidad}</strong>
                                        <span class="badge ${estado === 'activo' ? 'badge-active' : 'badge-inactive'}">
                                            ${estado}
                                        </span>
                                        <br>
                                        <span style="color: #6b7280;">Ruta: ${unidad.ruta}</span><br>
                                        <span style="color: #6b7280;">Vendedor: ${unidad.vendedor}</span>
                                    </div>
                                    <div style="text-align: right; color: #6b7280;">
                                        ${unidad.placas ? '<div>🚗 ' + unidad.placas + '</div>' : ''}
                                        ${unidad.marca ? '<div>' + unidad.marca + '</div>' : ''}
                                        ${unidad.total_cargas ? '<div style="margin-top: 5px; font-size: 12px;">📊 ' + unidad.total_cargas + ' cargas</div>' : ''}
                                    </div>
                                </div>
                            `;
                            lista.appendChild(div);
                        });
                    }

                    document.getElementById('listaUnidadesCard').classList.remove('hidden');
                } else {
                    mostrarAlerta('No se pudieron cargar las unidades', 'warning');
                    volverMenu();
                }
            } catch (error) {
                mostrarAlerta('Error al cargar unidades', 'warning');
                console.error(error);
                volverMenu();
            }

            mostrarLoading(false);
        }

        // ===== CONTROL DE CARGAS (HOY) =====
        async function cargarListaUnidadesHoy() {
            mostrarLoading(true);
            ocultarTodo();

            const titleEl = document.getElementById('listaUnidadesTitle');
            if (titleEl) titleEl.textContent = 'Control de Unidades (Hoy)';

            try {
                const response = await fetch('api/resumen_unidades_hoy.php?_t=' + Date.now(), { cache: 'no-store' });
                const data = await response.json();

                if (!data.success || !data.unidades) {
                    mostrarAlerta(data.message || 'No se pudo cargar el control de hoy', 'warning');
                    volverMenu();
                    return;
                }

                const resumenEl = document.getElementById('listaUnidadesResumen');
                if (resumenEl && data.totales) {
                    const t = data.totales;
                    const litrosTotal = (t.litros_hoy_total ?? 0);
                    resumenEl.textContent = `Fecha: ${data.fecha} • Cargadas: ${t.cargadas_hoy}/${t.unidades} • Pendientes: ${t.pendientes_hoy} • Litros: ${litrosTotal}`;
                }

                const lista = document.getElementById('unidadesList');
                lista.innerHTML = '';

                if (data.unidades.length === 0) {
                    lista.innerHTML = '<p style="color: #6b7280; text-align: center; padding: 20px;">No hay unidades registradas</p>';
                } else {
                    data.unidades.forEach(unidad => {
                        const div = document.createElement('div');
                        div.className = 'unidad-item';

                        const cargasHoy = parseInt(unidad.cargas_hoy || 0, 10);
                        const litrosHoy = parseFloat(unidad.litros_hoy || 0);
                        const hoyBadgeClass = cargasHoy > 0 ? 'badge-active' : 'badge-inactive';
                        const hoyBadgeText = cargasHoy > 0 ? 'cargada hoy' : 'sin carga hoy';

                        div.innerHTML = `
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <div>
                                    <strong style="font-size: 18px;">Unidad ${unidad.numero_unidad}</strong>
                                    <span class="badge ${hoyBadgeClass}">${hoyBadgeText}</span>
                                    <br>
                                    <span style="color: #6b7280;">Ruta: ${unidad.ruta}</span><br>
                                    <span style="color: #6b7280;">Vendedor: ${unidad.vendedor}</span><br>
                                    <span style="color: #6b7280; font-size: 13px;">Hoy: ${cargasHoy} carga(s) • ${litrosHoy.toFixed(2)} L</span>
                                </div>
                                <div style="text-align: right; color: #6b7280;">
                                    ${unidad.placas ? '<div>🚗 ' + unidad.placas + '</div>' : ''}
                                    ${unidad.marca ? '<div>' + unidad.marca + '</div>' : ''}
                                </div>
                            </div>
                        `;
                        lista.appendChild(div);
                    });
                }

                document.getElementById('listaUnidadesCard').classList.remove('hidden');
            } catch (error) {
                mostrarAlerta('Error al cargar control de hoy', 'warning');
                console.error(error);
                volverMenu();
            } finally {
                mostrarLoading(false);
            }
        }

        function resetMediaPreviews() {
            const ticketInput = document.getElementById('fotoTicket');
            const odometroInput = document.getElementById('fotoOdometro');
            const ticketCamInput = document.getElementById('fotoTicketCam');
            const odometroCamInput = document.getElementById('fotoOdometroCam');

            if (ticketInput) ticketInput.value = '';
            if (odometroInput) odometroInput.value = '';
            if (ticketCamInput) ticketCamInput.value = '';
            if (odometroCamInput) odometroCamInput.value = '';

            ['previewTicket', 'previewOdometro'].forEach(id => {
                const img = document.getElementById(id);
                if (!img) return;
                img.src = '';
                if (!img.classList.contains('hidden')) {
                    img.classList.add('hidden');
                }
            });
        }

        // ===== UTILIDADES =====
        function ocultarTodo() {
            document.getElementById('menuPrincipal').classList.add('hidden');
            document.getElementById('scannerCard').classList.add('hidden');
            document.getElementById('infoUnidadCard').classList.add('hidden');
            document.getElementById('formCargaCard').classList.add('hidden');
            document.getElementById('formUnidadCard').classList.add('hidden');
            document.getElementById('listaUnidadesCard').classList.add('hidden');
            detenerScanner();
        }

        function volverMenu() {
            ocultarTodo();
            document.getElementById('menuPrincipal').classList.remove('hidden');
            document.getElementById('formCarga').reset();
            document.getElementById('formUnidad').reset();
            document.getElementById('qrManual').value = '';
            resetMediaPreviews();
            unidadActual = null;
            modoActual = null;
        }

        function mostrarAlerta(mensaje, tipo) {
            const container = document.getElementById('alertContainer');
            const alert = document.createElement('div');
            alert.className = `alert alert-${tipo}`;
            alert.textContent = mensaje;
            container.innerHTML = '';
            container.appendChild(alert);

            setTimeout(() => {
                alert.remove();
            }, 5000);
        }

        function mostrarLoading(mostrar) {
            const loading = document.getElementById('loadingIndicator');
            if (mostrar) {
                loading.classList.remove('hidden');
            } else {
                loading.classList.add('hidden');
            }
        }
    </script>
</body>
</html>
