<?php
declare(strict_types=1);

/**
 * dashboard/includes/dashboard_navbar.php
 * Top navbar unificado — Control de Diesel
 * Reemplaza al sidebar lateral con un menu superior agrupado por área.
 *
 * Requiere desde dashboard_init.php:
 *   $dashboard_user_name, $dashboard_user_rol, $dashboard_nav_active
 */

if (!isset($dashboard_nav_active)) {
    $dashboard_nav_active = '';
}

$rolN       = function_exists('dashboard_rol_norm') ? dashboard_rol_norm($dashboard_user_rol) : strtolower((string)$dashboard_user_rol);
$canImport  = function_exists('dashboard_can_manage_imports') ? dashboard_can_manage_imports($dashboard_user_rol) : in_array($rolN, ['admin', 'supervisor'], true);
$nav        = (string) $dashboard_nav_active;

// Mapeo de navegación → grupo activo
$groupMap = [
    'faltantes'     => 'operacion',
    'evidencias'    => 'operacion',
    'dashboard'     => 'analisis',
    'estado_diario' => 'analisis',
    'presupuestos'  => 'analisis',
    'taller'        => 'analisis',
    'unidades'      => 'catalogo',
    'archivos'      => 'catalogo',
    'correcciones'  => 'mantenimiento',
    'importar'      => 'mantenimiento',
];
$activeGroup = $groupMap[$nav] ?? '';

// Helpers
if (!function_exists('dn_active_class')) {
    function dn_active_class(string $key, string $current): string {
        return $key === $current ? ' active' : '';
    }
}
$initial = strtoupper(mb_substr(trim((string)$dashboard_user_name), 0, 1, 'UTF-8'));
if ($initial === '') { $initial = '·'; }
?>
<nav class="topbar" id="dashboardTopbar" aria-label="Navegación principal">
    <a href="index.php" class="topbar-brand" aria-label="Inicio">
        <img src="../logo.png" alt="" class="topbar-logo" width="36" height="36" decoding="async">
        <span class="topbar-brand-text">
            <strong>Control de Diesel</strong>
            <small>Panel operativo</small>
        </span>
    </a>

    <button type="button" class="topbar-mobile-toggle" id="topbarMobileToggle" aria-label="Abrir menú" aria-expanded="false" aria-controls="topbarNav">
        <span class="topbar-mobile-icon" aria-hidden="true">☰</span>
    </button>

    <ul class="topbar-nav" id="topbarNav" role="menubar">
        <!-- Grupo 1: Análisis (Dashboard, Estado×día, Presupuestos, Taller·Gastos) -->
        <li class="topbar-group<?= $activeGroup === 'analisis' ? ' active' : '' ?>" data-group="analisis">
            <button type="button" class="topbar-group-btn" aria-haspopup="true" aria-expanded="false">
                <span class="topbar-group-icon" aria-hidden="true">📊</span>
                <span class="topbar-group-label">Análisis</span>
                <span class="topbar-chevron" aria-hidden="true">▾</span>
            </button>
            <div class="topbar-dropdown" role="menu">
                <a href="index.php" class="topbar-dropdown-item<?= dn_active_class('dashboard', $nav) ?>" role="menuitem">
                    <span class="topbar-item-icon">📊</span>
                    <span class="topbar-item-texts">
                        <strong>Dashboard</strong>
                        <small>Vista general de indicadores</small>
                    </span>
                </a>
                <a href="estado_diario.php" class="topbar-dropdown-item<?= dn_active_class('estado_diario', $nav) ?>" role="menuitem">
                    <span class="topbar-item-icon">🗓️</span>
                    <span class="topbar-item-texts">
                        <strong>Estado de ruta × día</strong>
                        <small>Calendario consolidado vs presupuesto</small>
                    </span>
                </a>
                <a href="presupuestos.php" class="topbar-dropdown-item<?= dn_active_class('presupuestos', $nav) ?>" role="menuitem">
                    <span class="topbar-item-icon">🧾</span>
                    <span class="topbar-item-texts">
                        <strong>Presupuestos</strong>
                        <small>Litros por ruta / día vs real</small>
                    </span>
                </a>
                <a href="taller_gastos.php" class="topbar-dropdown-item<?= dn_active_class('taller', $nav) ?>" role="menuitem">
                    <span class="topbar-item-icon">🧰</span>
                    <span class="topbar-item-texts">
                        <strong>Taller · Gastos</strong>
                        <small>Gastos de mantenimiento por CEDIS</small>
                    </span>
                </a>
            </div>
        </li>

        <!-- Grupo 2: Operación (Faltantes, Evidencias) -->
        <li class="topbar-group<?= $activeGroup === 'operacion' ? ' active' : '' ?>" data-group="operacion">
            <button type="button" class="topbar-group-btn" aria-haspopup="true" aria-expanded="false">
                <span class="topbar-group-icon" aria-hidden="true">🗓️</span>
                <span class="topbar-group-label">Operación</span>
                <span class="topbar-chevron" aria-hidden="true">▾</span>
            </button>
            <div class="topbar-dropdown" role="menu">
                <a href="faltantes.php" class="topbar-dropdown-item<?= dn_active_class('faltantes', $nav) ?>" role="menuitem">
                    <span class="topbar-item-icon">🧯</span>
                    <span class="topbar-item-texts">
                        <strong>Faltantes</strong>
                        <small>Excedentes de combustible por captura</small>
                    </span>
                </a>
                <a href="evidencias.php" class="topbar-dropdown-item<?= dn_active_class('evidencias', $nav) ?>" role="menuitem">
                    <span class="topbar-item-icon">📸</span>
                    <span class="topbar-item-texts">
                        <strong>Evidencias</strong>
                        <small>Fotografías y soporte por carga</small>
                    </span>
                </a>
            </div>
        </li>

        <!-- Grupo 3: Catálogo (Unidades) -->
        <li class="topbar-group<?= $activeGroup === 'catalogo' ? ' active' : '' ?>" data-group="catalogo">
            <button type="button" class="topbar-group-btn" aria-haspopup="true" aria-expanded="false">
                <span class="topbar-group-icon" aria-hidden="true">🚛</span>
                <span class="topbar-group-label">Catálogo</span>
                <span class="topbar-chevron" aria-hidden="true">▾</span>
            </button>
            <div class="topbar-dropdown" role="menu">
                <a href="unidades.php" class="topbar-dropdown-item<?= dn_active_class('unidades', $nav) ?>" role="menuitem">
                    <span class="topbar-item-icon">🚛</span>
                    <span class="topbar-item-texts">
                        <strong>Unidades</strong>
                        <small>Vehículos y asignaciones</small>
                    </span>
                </a>
                <a href="archivos.php" class="topbar-dropdown-item<?= dn_active_class('archivos', $nav) ?>" role="menuitem">
                    <span class="topbar-item-icon">📁</span>
                    <span class="topbar-item-texts">
                        <strong>Documentos</strong>
                        <small>Pólizas, Tags y Expedientes</small>
                    </span>
                </a>
            </div>
        </li>

        <!-- Grupo 4: Mantenimiento (Correcciones km, Importar Excel) -->
        <li class="topbar-group<?= $activeGroup === 'mantenimiento' ? ' active' : '' ?>" data-group="mantenimiento">
            <button type="button" class="topbar-group-btn" aria-haspopup="true" aria-expanded="false">
                <span class="topbar-group-icon" aria-hidden="true">🛠️</span>
                <span class="topbar-group-label">Mantenimiento</span>
                <span class="topbar-chevron" aria-hidden="true">▾</span>
            </button>
            <div class="topbar-dropdown" role="menu">
                <a href="correcciones_km.php" class="topbar-dropdown-item<?= dn_active_class('correcciones', $nav) ?>" role="menuitem">
                    <span class="topbar-item-icon">🛠️</span>
                    <span class="topbar-item-texts">
                        <strong>Correcciones km</strong>
                        <small>Ajustes de odometría</small>
                    </span>
                </a>
                <?php if ($canImport): ?>
                <a href="importar_gasolinera.php" class="topbar-dropdown-item<?= dn_active_class('importar', $nav) ?>" role="menuitem">
                    <span class="topbar-item-icon">📥</span>
                    <span class="topbar-item-texts">
                        <strong>Importar Excel</strong>
                        <small>Carga masiva desde gasolinera</small>
                    </span>
                </a>
                <?php endif; ?>
            </div>
        </li>
    </ul>

    <!-- Botón / menú de usuario -->
    <div class="topbar-user" id="topbarUser">
        <button type="button" class="topbar-user-btn" aria-haspopup="true" aria-expanded="false">
            <span class="topbar-user-avatar" aria-hidden="true"><?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="topbar-user-info">
                <strong><?= htmlspecialchars((string)$dashboard_user_name, ENT_QUOTES, 'UTF-8') ?></strong>
                <small><?= htmlspecialchars((string)$dashboard_user_rol, ENT_QUOTES, 'UTF-8') ?></small>
            </span>
            <span class="topbar-chevron" aria-hidden="true">▾</span>
        </button>
        <div class="topbar-dropdown topbar-dropdown--right" role="menu">
            <a href="../index.php" class="topbar-dropdown-item" role="menuitem">
                <span class="topbar-item-icon">📱</span>
                <span class="topbar-item-texts">
                    <strong>App captura</strong>
                    <small>Versión móvil para choferes</small>
                </span>
            </a>
            <hr class="topbar-dropdown-sep">
            <a href="../logout.php" class="topbar-dropdown-item topbar-dropdown-item--danger" role="menuitem">
                <span class="topbar-item-icon">🚪</span>
                <span class="topbar-item-texts">
                    <strong>Cerrar sesión</strong>
                </span>
            </a>
        </div>
    </div>
</nav>

<script>
(function() {
    const topbar = document.getElementById('dashboardTopbar');
    if (!topbar) return;

    const groups       = topbar.querySelectorAll('.topbar-group');
    const userMenu     = document.getElementById('topbarUser');
    const mobileToggle = document.getElementById('topbarMobileToggle');
    const navList      = document.getElementById('topbarNav');

    function closeAll(except) {
        groups.forEach(g => { if (g !== except) g.classList.remove('open'); });
        if (userMenu && userMenu !== except) userMenu.classList.remove('open');
    }

    groups.forEach(group => {
        const btn = group.querySelector('.topbar-group-btn');
        if (!btn) return;
        btn.addEventListener('click', e => {
            e.stopPropagation();
            const wasOpen = group.classList.contains('open');
            closeAll();
            if (!wasOpen) {
                group.classList.add('open');
                btn.setAttribute('aria-expanded', 'true');
            } else {
                btn.setAttribute('aria-expanded', 'false');
            }
        });
    });

    if (userMenu) {
        const userBtn = userMenu.querySelector('.topbar-user-btn');
        userBtn?.addEventListener('click', e => {
            e.stopPropagation();
            const wasOpen = userMenu.classList.contains('open');
            closeAll();
            if (!wasOpen) {
                userMenu.classList.add('open');
                userBtn.setAttribute('aria-expanded', 'true');
            } else {
                userBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    if (mobileToggle && navList) {
        mobileToggle.addEventListener('click', e => {
            e.stopPropagation();
            const isOpen = navList.classList.toggle('open');
            mobileToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            mobileToggle.classList.toggle('open', isOpen);
        });
    }

    // Cerrar al hacer click fuera
    document.addEventListener('click', e => {
        if (!topbar.contains(e.target)) {
            closeAll();
            navList?.classList.remove('open');
            mobileToggle?.classList.remove('open');
            mobileToggle?.setAttribute('aria-expanded', 'false');
        }
    });

    // Cerrar con Escape
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            closeAll();
            navList?.classList.remove('open');
            mobileToggle?.classList.remove('open');
            mobileToggle?.setAttribute('aria-expanded', 'false');
        }
    });

    // Stub para compatibilidad con dashboard_main_open (toggleSidebar)
    if (typeof window.toggleSidebar !== 'function') {
        window.toggleSidebar = function() {
            if (mobileToggle) mobileToggle.click();
        };
    }
})();
</script>
