<?php
// dashboard/unidades.php - Gestión de unidades
session_start();
// Headers no-cache
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Cache-Control: post-check=0, pre-check=0', false);
header('Pragma: no-cache');
header('Expires: 0');
// Verificar autenticación
if (!isset($_SESSION['usuario_id'])) {
    header('Location: ../login.php');
    exit;
}

$usuario_nombre = $_SESSION['nombre_completo'] ?? $_SESSION['username'] ?? 'Usuario';
$usuario_rol = $_SESSION['rol'] ?? 'usuario';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#111827">
    <title>Unidades - Control de Diesel</title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="apple-touch-icon" href="../logo.png">
    <link rel="stylesheet" href="assets/dashboard-modern.css?v=2026-01-28-ui3">
</head>
<body data-page="unidades">
    <div class="dashboard-layout">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="logo-section">
                <img src="../logo.png" alt="Logo" class="logo-img">
                <h2>Control de Diesel</h2>
            </div>
            
            <nav class="nav-menu">
                <a href="index.php" class="nav-item">
                    <span class="icon">📊</span>
                    <span>Dashboard</span>
                </a>
                <a href="estado_diario.php" class="nav-item">
                    <span class="icon">🗓️</span>
                    <span>Estado de ruta x Día</span>
                </a>
                <a href="evidencias.php" class="nav-item">
                    <span class="icon">📸</span>
                    <span>Evidencias</span>
                </a>
                <a href="importar_gasolinera.php" class="nav-item">
                    <span class="icon">📥</span>
                    <span>Importar Gasolinera</span>
                </a>
                <a href="unidades.php" class="nav-item active">
                    <span class="icon">🚛</span>
                    <span>Unidades</span>
                </a>
                <a href="presupuestos.php" class="nav-item">
                    <span class="icon">🧾</span>
                    <span>Presupuestos</span>
                </a>
                <a href="faltantes.php" class="nav-item">
                    <span class="icon">🧯</span>
                    <span>Faltantes</span>
                </a>
                <a href="correcciones_km.php" class="nav-item">
                    <span class="icon">🛠️</span>
                    <span>Correcciones</span>
                </a>
                <a href="../index.php" class="nav-item">
                    <span class="icon">📱</span>
                    <span>App Móvil</span>
                </a>
            </nav>
            
            <div class="user-section">
                <div class="user-info">
                    <span class="user-icon">👤</span>
                    <div>
                        <div class="user-name"><?= htmlspecialchars($usuario_nombre) ?></div>
                        <div class="user-role"><?= htmlspecialchars($usuario_rol) ?></div>
                    </div>
                </div>
                <a href="../logout.php" class="logout-btn">Cerrar Sesión</a>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <button class="menu-toggle" onclick="toggleSidebar()">☰</button>
            <header class="page-header">
                <div>
                    <h1>Gestión de Unidades</h1>
                    <p class="page-subtitle">Administración de vehículos y rutas</p>
                </div>
                <div class="header-actions">
                    <button class="btn-secondary" onclick="cargarUnidades()">🔄 Actualizar</button>
                    <button class="btn-primary" onclick="abrirModalNuevaUnidad()">➕ Nueva Unidad</button>
                </div>
            </header>

            <!-- Filtros -->
            <section class="filters-card">
                <div class="filter-group">
                    <label>Buscar</label>
                    <input type="text" id="searchUnidad" placeholder="Buscar por unidad, ruta, vendedor..." onkeyup="filtrarUnidades()">
                </div>
                <div class="filter-group">
                    <label>Estado</label>
                    <select id="estadoFiltro" onchange="filtrarUnidades()">
                        <option value="">Todos</option>
                        <option value="1" selected>Activas</option>
                        <option value="0">Inactivas</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Ruta</label>
                    <select id="rutaFiltro" onchange="filtrarUnidades()">
                        <option value="">Todas</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>CEDIS</label>
                    <select id="cedisFilter" onchange="cargarUnidades()">
                        <option value="0" selected>Todos</option>
                        <option value="1">Mochis</option>
                        <option value="2">Guasave</option>
                        <option value="3">Culiacán</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Tipo</label>
                    <select id="tipoFiltro" onchange="filtrarUnidades()">
                        <option value="">Todos</option>
                        <option value="venta">De venta</option>
                        <option value="utilitaria">Utilitarias</option>
                        <option value="transporte">De transporte</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label>Combustible</label>
                    <select id="combustibleFiltro" onchange="filtrarUnidades()">
                        <option value="">Todos</option>
                        <option value="Diesel">Diesel</option>
                        <option value="Gasolina">Gasolina</option>
                    </select>
                </div>
                <button class="btn-secondary" onclick="limpiarFiltros()">Limpiar</button>
            </section>

            <!-- Tabla de Unidades -->
            <section class="table-card">
                <div class="table-header">
                    <h3>🚛 Unidades Registradas</h3>
                    <span class="badge badge-info" id="unidadesCount">0</span>
                </div>
                <div class="table-container">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Unidad</th>
                                <th>Ruta</th>
                                <th>Vendedor</th>
                                <th>Tipo</th>
                                <th>Combustible</th>
                                <th>Placas</th>
                                <th>Marca/Modelo</th>
                                <th>Capacidad</th>
                                <th>Estado</th>
                                <th>QR Code</th>
                                <th>Acciones</th>
                            </tr>
                        </thead>
                        <tbody id="unidadesTable">
                            <tr>
                                <td colspan="11" class="loading-cell">
                                    <div class="spinner"></div>
                                    <span>Cargando unidades...</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- Paginación -->
            <div class="pagination" id="pagination"></div>
        </main>
    </div>

    <!-- Modal de Unidad -->
    <div class="modal-overlay" id="unidadModal">
        <div class="modal-content-form">
            <button class="modal-close" onclick="cerrarModalUnidad()">✕</button>
            
            <div class="modal-header">
                <h2 id="modalTitle">Editar Unidad</h2>
            </div>
            
            <div class="modal-body-form">
                <form id="unidadForm" onsubmit="guardarUnidad(event)">
                    <input type="hidden" id="unidadId">
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label for="qrCode">Código QR *</label>
                            <input type="text" id="qrCode" required placeholder="Ej: QR-001">
                        </div>
                        
                        <div class="form-group">
                            <label for="numeroUnidad">Número de Unidad *</label>
                            <input type="text" id="numeroUnidad" required placeholder="Ej: 512">
                        </div>
                        
                        <div class="form-group">
                            <label for="ruta">Ruta *</label>
                            <input type="text" id="ruta" required placeholder="Ej: 102">
                        </div>
                        
                        <div class="form-group">
                            <label for="vendedor">Vendedor/Chofer *</label>
                            <input type="text" id="vendedor" required placeholder="Nombre del vendedor">
                        </div>

                        <div class="form-group">
                            <label for="tipoUnidad">Tipo de Unidad *</label>
                            <select id="tipoUnidad" required>
                                <option value="venta">De venta</option>
                                <option value="utilitaria">Utilitaria (eventos, taller)</option>
                                <option value="transporte">De transporte</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="tipoCombustible">Tipo de Combustible *</label>
                            <select id="tipoCombustible" required>
                                <option value="Diesel">Diesel</option>
                                <option value="Gasolina">Gasolina</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label for="placas">Placas</label>
                            <input type="text" id="placas" placeholder="Ej: ABC-123-X">
                        </div>
                        
                        <div class="form-group">
                            <label for="marca">Marca</label>
                            <input type="text" id="marca" placeholder="Ej: Mercedes-Benz">
                        </div>
                        
                        <div class="form-group">
                            <label for="modelo">Modelo</label>
                            <input type="text" id="modelo" placeholder="Ej: Actros 2023">
                        </div>
                        
                        <div class="form-group">
                            <label for="capacidadTanque">Capacidad Tanque (L)</label>
                            <input type="number" id="capacidadTanque" step="0.01" placeholder="Ej: 300">
                        </div>
                        
                        <div class="form-group full-width">
                            <label class="checkbox-label">
                                <input type="checkbox" id="activo" checked>
                                <span>Unidad Activa</span>
                            </label>
                        </div>
                    </div>
                    
                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" onclick="cerrarModalUnidad()">Cancelar</button>
                        <button type="submit" class="btn-primary">Guardar Cambios</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="assets/dashboard.js?v=2026-01-30-dia-anterior"></script>
</body>
</html>
