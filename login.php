<?php
// login.php
session_start();

// Si ya está logueado, redirigir
if (isset($_SESSION['usuario_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once 'config.php';
    
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if ($username && $password) {
        $conn = getConnection();
        
        try {
            $stmt = $conn->prepare("
                SELECT id, username, password, nombre_completo, rol 
                FROM usuarios 
                WHERE username = :username AND activo = 1
            ");
            
            $stmt->execute(['username' => $username]);
            $usuario = $stmt->fetch();
            
            if ($usuario && password_verify($password, $usuario['password'])) {
                // Login exitoso
                $_SESSION['usuario_id'] = $usuario['id'];
                $_SESSION['username'] = $usuario['username'];
                $_SESSION['nombre_completo'] = $usuario['nombre_completo'];
                $_SESSION['rol'] = $usuario['rol'];
                
                // Actualizar último acceso
                $conn->prepare("UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = :id")
                     ->execute(['id' => $usuario['id']]);
                
                header('Location: index.php');
                exit;
            } else {
                $error = 'Usuario o contraseña incorrectos';
            }
        } catch (PDOException $e) {
            error_log("Error en login: " . $e->getMessage());
            $error = 'Error en el sistema. Intenta más tarde.';
        }
    } else {
        $error = 'Por favor completa todos los campos';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0, user-scalable=yes">
    <title>Login - Control de Diesel</title>
    <link rel="icon" href="logo.png" type="image/png">
    <link rel="apple-touch-icon" href="logo.png">
    <style>
        :root {
            --primary: #2563eb;
            --primary-dark: #1d4ed8;
            --primary-light: #60a5fa;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, #2563eb 0%, #1e3a8a 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
            position: relative;
            overflow: hidden;
        }

        body::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 70%);
            animation: rotate 30s linear infinite;
        }

        @keyframes rotate {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
        
        .login-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.35);
            padding: 32px 24px;
            width: 100%;
            max-width: 420px;
            position: relative;
            z-index: 1;
            animation: slideUp 0.5s ease;
        }

        @media (min-width: 480px) {
            .login-container {
                padding: 48px 40px;
                border-radius: 24px;
            }
        }

        @keyframes slideUp {
            from { opacity: 0; transform: translateY(30px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .logo {
            text-align: center;
            margin-bottom: 28px;
        }

        .logo-icon {
            width: 68px;
            height: 68px;
            background: white;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 14px;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.15);
            padding: 8px; 
            border: 3px solid var(--primary); 
        }

        @media (min-width: 480px) {
            .logo {
                margin-bottom: 36px;
            }

            .logo-icon {
                width: 80px;
                height: 80px;
                border-radius: 18px;
                margin-bottom: 16px;
            }
        }

        .logo-icon img {
            width: 100%;
            height: 100%;
            object-fit: contain;
        }
        
        .logo h1 {
            color: #111827;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 4px;
            letter-spacing: -0.5px;
        }

        @media (min-width: 480px) {
            .logo h1 {
                font-size: 28px;
                margin-bottom: 6px;
            }
        }
        
        .logo p {
            color: #6b7280;
            font-size: 13px;
            font-weight: 500;
        }

        @media (min-width: 480px) {
            .logo p {
                font-size: 14px;
            }
        }
        
        .form-group {
            margin-bottom: 24px;
        }
        
        label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #374151;
            font-size: 14px;
        }
        
        input {
            width: 100%;
            padding: 13px 14px;
            border: 2px solid #e5e7eb;
            border-radius: 10px;
            font-size: 16px;
            transition: all 0.2s ease;
            font-family: inherit;
        }

        @media (min-width: 480px) {
            input {
                padding: 14px 16px;
                border-radius: 12px;
                font-size: 15px;
            }
        }
        
        input:focus {
            outline: none;
            border-color: var(--primary); 
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.15);
        }
        
        .btn {
            width: 100%;
            padding: 15px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 16px;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); 
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
            margin-top: 8px;
            min-height: 48px;
        }

        @media (min-width: 480px) {
            .btn {
                padding: 16px;
                border-radius: 12px;
            }
        }
        
        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(37, 99, 235, 0.4);
        }

        .btn:active {
            transform: translateY(0);
        }
        
        .error {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            padding: 14px 16px;
            border-radius: 12px; 
            margin-bottom: 24px;
            border-left: 4px solid #dc2626;
            font-weight: 500;
            animation: shake 0.5s;
        }

        @keyframes shake {
            0%, 100% { transform: translateX(0); }
            25% { transform: translateX(-10px); }
            75% { transform: translateX(10px); }
        }
        
        .footer {
            text-align: center;
            margin-top: 24px;
            color: #6b7280;
            font-size: 13px;
            font-weight: 500;
        }

        .footer-outside {
            position: absolute;
            bottom: 24px;
            left: 0;
            right: 0;
            text-align: center;
            color: rgba(255,255,255,0.9);
            font-size: 13px;
            font-weight: 500;
            z-index: 1;
        }

        /* ========================================
           MINIMAL OVERRIDES 2026-04-20
        ======================================== */
        body {
            background: #f9fafb;
        }

        body::before {
            content: none;
        }

        .login-container {
            border-radius: 16px;
            border: 1px solid #e5e7eb;
            box-shadow: 0 1px 2px rgba(0,0,0,0.08);
            animation: none;
        }

        .logo-icon {
            box-shadow: none;
            border-width: 2px;
        }

        input {
            border-width: 1px;
        }

        .btn {
            background: var(--primary);
            box-shadow: none;
        }

        .btn:hover {
            transform: none;
            box-shadow: none;
            background: var(--primary-dark);
        }

        .error {
            background: #fee2e2;
            animation: none;
        }

        .footer-outside {
            color: #6b7280;
        }
    </style>
    <link rel="stylesheet" href="assets/unified-theme.css?v=20260425">
</head>
<body>
    <div class="login-container">
        <div class="logo">
            <div class="logo-icon">
                <img src="logo.png" alt="Logo">
            </div>
            <h1>Control de Diesel</h1>
            <p>Sistema de Gestión de Combustible</p>
        </div>
        
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="form-group">
                <label>👤 Usuario</label>
                <input type="text" name="username" required autofocus placeholder="Ingresa tu usuario">
            </div>
            
            <div class="form-group">
                <label>🔒 Contraseña</label>
                <input type="password" name="password" required placeholder="Ingresa tu contraseña">
            </div>
            
            <button type="submit" class="btn">Iniciar Sesión →</button>
        </form>
        
        <div class="footer">
            <p>¿Problemas para acceder? Contacta al administrador</p>
        </div>
    </div>
    
    <div class="footer-outside">
        © <?= date('Y') ?> Control de Diesel - Todos los derechos reservados
    </div>
</body>
</html>