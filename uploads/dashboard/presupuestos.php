<?php
// dashboard/presupuestos.php - Presupuestos y comparativa por ruta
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
    <title>Presupuestos - Control de Diesel</title>
    <link rel="icon" href="../logo.png" type="image/png">
    <link rel="apple-touch-icon" href="../logo.png">
    <link rel="stylesheet" href="assets/dashboard-modern.css?v=2026-01-28-ui3">
</head>
<body data-page="presupuestos">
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
                <a href="unidades.php" class="nav-item">
                    <span class="icon">🚛</span>
                    <span>Unidades</span>
                </a>
                <a href="presupuestos.php" class="nav-item active">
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
                    <h1>Presupuestos</h1>
                    <p class="page-subtitle">Litros por ruta/día vs real</p>
                </div>
                <div class="header-actions">
                    <div class="tipo-unidad-filter" style="display:flex; align-items:center; gap: 8px;">
                        <label for="cedisFilter" style="margin:0;">CEDIS:</label>
                        <select id="cedisFilter" class="tipo-unidad-select" style="height: 40px;">
                            <option value="0" selected>Todos</option>
                            <option value="1">Mochis</option>
                            <option value="2">Guasave</option>
                            <option value="3">Culiacán</option>
                        </select>
                    </div>
                    <button class="btn-secondary" onclick="cargarDatos()">🔄 Actualizar</button>
                    <div class="date-filter">
                        <div class="range-control" style="display: flex; gap: 0.75rem; align-items: center;">
                            <button id="btnPresupuestoToggle" class="btn-secondary" type="button" title="Alta / Modificación de Presupuesto" style="padding: 0.5rem 0.6rem;" onclick="toggleFormularioPresupuesto()">🧾</button>
                            <button id="prevWeekBtn" class="btn-secondary" type="button" title="Semana anterior" style="padding: 0.5rem 0.75rem;" onclick="goPrevWeek()">◀</button>
                            <input id="weekPicker" class="range-input" type="week" value="">
                            <button id="nextWeekBtn" class="btn-secondary" type="button" title="Semana siguiente" style="padding: 0.5rem 0.75rem;" onclick="goNextWeek()">▶</button>
                            <span id="weekRangeLabel" style="color: var(--text-secondary); font-size: 0.85rem;"></span>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Alta / Modificación (oculto por defecto; se abre con el botón 🧾) -->
            <div id="formularioPresupuesto" class="table-card" style="display:none; margin-bottom: 12px;">
                <div class="table-header" style="padding: 10px 14px;">
                    <h3 style="font-size: 14px;">Alta / Modificación de Presupuesto</h3>
                </div>
                <div style="padding: 12px 14px;">
                    <div style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: flex-end; margin-bottom: 0.75rem;">
                        <div style="flex: 1; min-width: 240px;">
                            <label style="font-size: 12px; font-weight: 600; color: var(--text-secondary); display: block; margin-bottom: 6px;">Ruta</label>
                            <select id="presRutaSelect" class="range-input" style="width: 100%; font-size: 14px; height: 40px;">
                                <option value="">Cargando rutas...</option>
                            </select>
                        </div>
                        <div style="display: flex; gap: 0.5rem;">
                            <button class="btn-primary" type="button" onclick="guardarPresupuestoSemanaSeleccionada()" style="font-size: 13px; padding: 8px 10px;">Guardar</button>
                            <button class="btn-secondary" type="button" onclick="limpiarFormularioPresupuestoSemana()" style="font-size: 13px; padding: 8px 10px;">Limpiar</button>
                        </div>
                    </div>

                    <div style="display: grid; grid-template-columns: repeat(6, 1fr); gap: 0.5rem;">
                        <div>
                            <div style="font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-align: center;">Lun</div>
                            <input id="presLitros0" class="range-input" type="number" min="0" step="0.01" placeholder="L" style="text-align: center; font-size: 14px; width: 100%; height: 40px;">
                        </div>
                        <div>
                            <div style="font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-align: center;">Mar</div>
                            <input id="presLitros1" class="range-input" type="number" min="0" step="0.01" placeholder="L" style="text-align: center; font-size: 14px; width: 100%; height: 40px;">
                        </div>
                        <div>
                            <div style="font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-align: center;">Mié</div>
                            <input id="presLitros2" class="range-input" type="number" min="0" step="0.01" placeholder="L" style="text-align: center; font-size: 14px; width: 100%; height: 40px;">
                        </div>
                        <div>
                            <div style="font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-align: center;">Jue</div>
                            <input id="presLitros3" class="range-input" type="number" min="0" step="0.01" placeholder="L" style="text-align: center; font-size: 14px; width: 100%; height: 40px;">
                        </div>
                        <div>
                            <div style="font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-align: center;">Vie</div>
                            <input id="presLitros4" class="range-input" type="number" min="0" step="0.01" placeholder="L" style="text-align: center; font-size: 14px; width: 100%; height: 40px;">
                        </div>
                        <div>
                            <div style="font-size: 12px; font-weight: 600; color: var(--text-secondary); margin-bottom: 6px; text-align: center;">Sáb</div>
                            <input id="presLitros5" class="range-input" type="number" min="0" step="0.01" placeholder="L" style="text-align: center; font-size: 14px; width: 100%; height: 40px;">
                        </div>
                    </div>
                </div>
            </div>

            <section class="tables-section">
                <!-- KPIs de Presupuestos -->
                <div class="table-card" style="grid-column: 1 / -1;">
                    <div class="table-header" style="padding: 10px 14px;">
                        <h3>Indicadores</h3>
                    </div>
                    <div style="padding: 10px 14px;">
                        <div style="display: grid; grid-template-columns: repeat(4, minmax(160px, 1fr)); gap: 10px;">
                            <!-- Total Ahorrado -->
                            <div class="presupuesto-card" style="border-left: 4px solid #22c55e; padding: 10px;">
                                <div style="font-size: 12px; color: var(--text-secondary); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">Total Ahorrado</div>
                                <div style="font-size: 20px; font-weight: 700; color: #059669;" id="kpiTotalAhorro">--</div>
                                <div style="font-size: 12px; color: var(--text-tertiary); margin-top: 2px;" id="kpiTotalAhorroMXN">--</div>
                            </div>
                            <!-- Total Exceso -->
                            <div class="presupuesto-card" style="border-left: 4px solid #ef4444; padding: 10px;">
                                <div style="font-size: 12px; color: var(--text-secondary); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">Total Exceso</div>
                                <div style="font-size: 20px; font-weight: 700; color: #dc2626;" id="kpiTotalExceso">--</div>
                                <div style="font-size: 12px; color: var(--text-tertiary); margin-top: 2px;" id="kpiTotalExcesoMXN">--</div>
                            </div>
                            <!-- Balance Neto -->
                            <div class="presupuesto-card" style="border-left: 4px solid var(--accent); padding: 10px;">
                                <div style="font-size: 12px; color: var(--text-secondary); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">Balance Neto</div>
                                <div style="font-size: 20px; font-weight: 700; color: var(--accent);" id="kpiBalanceNeto">--</div>
                                <div style="font-size: 12px; color: var(--text-tertiary); margin-top: 2px;" id="kpiBalanceNetoMXN">--</div>
                            </div>
                            <!-- Eficiencia (antes cumplimiento) -->
                            <div class="presupuesto-card" style="border-left: 4px solid #ca8a04; padding: 10px;">
                                <div style="font-size: 12px; color: var(--text-secondary); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 6px;">Eficiencia</div>
                                <div style="font-size: 20px; font-weight: 700; color: #ca8a04;" id="kpiCumplimientoPromedio">--</div>
                                <div style="font-size: 12px; color: var(--text-tertiary); margin-top: 2px;" id="kpiEficienciaGlobal">--</div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-card" style="grid-column: 1 / -1;">
                    <div class="table-header">
                        <div>
                            <h3 style="font-size: 16px;">Comparativa por Ruta (Semanal)</h3>
                        </div>
                        <div style="display: flex; gap: 0.75rem; align-items: center;">
                            <span style="font-size: 14px; color: var(--text-secondary); font-weight: 500;">Ordenar:</span>
                            <button class="btn-secondary" onclick="ordenarComparativa('ruta')" id="btnOrdenRuta" style="padding: 8px 12px; font-size: 13px;">Ruta</button>
                            <button class="btn-secondary" onclick="ordenarComparativa('ahorro')" id="btnOrdenAhorro" style="padding: 8px 12px; font-size: 13px;">Ahorro</button>
                            <button class="btn-secondary" onclick="ordenarComparativa('exceso')" id="btnOrdenExceso" style="padding: 8px 12px; font-size: 13px;">Exceso</button>
                        </div>
                    </div>
                    <div id="comparativaMatrizBody" style="display: flex; flex-direction: column; max-height: calc(100vh - 260px); overflow-y: auto; padding: 10px;">
                        <div style="text-align: center; padding: 2rem; color: var(--text-tertiary); font-size: 16px;">
                            <div class="spinner"></div>
                            <span>Cargando comparativa...</span>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Modal detalle por ruta/día -->
            <div class="modal-overlay" id="presDetalleModal" style="display:none;">
                <div class="modal-content-form" style="max-width: 820px;">
                    <button class="modal-close" type="button" onclick="cerrarModalPresDetalle()">✕</button>
                    <div class="modal-header">
                        <h2 id="presDetalleTitulo">Detalle</h2>
                        <div id="presDetalleSubtitulo" class="modal-subtitle"></div>
                    </div>
                    <div class="modal-body-form" id="presDetalleBody"></div>
                    <div class="modal-actions-form" style="padding: 16px 24px; border-top: 1px solid var(--border-color); display:flex; justify-content:flex-end; gap: 10px;">
                        <button class="btn-secondary" type="button" onclick="cerrarModalPresDetalle()">Cerrar</button>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <script src="assets/dashboard.js?v=2026-01-30-dia-anterior"></script>
    <script>
        function toggleFormularioPresupuesto() {
            const formulario = document.getElementById('formularioPresupuesto');
            if (!formulario) return;
            const isOpen = formulario.style.display !== 'none' && formulario.style.display !== '';
            formulario.style.display = isOpen ? 'none' : 'block';
        }

        // Nota: cerrarModalPresDetalle está definido en dashboard.js para cierre consistente (✕, botón y click fuera)
    </script>
</body>
</html>
