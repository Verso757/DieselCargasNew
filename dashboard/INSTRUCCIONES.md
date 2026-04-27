# 🎨 Restructuración Visual v3 — Top Navbar + Identidad Roja Unificada

Este paquete migra el panel de **sidebar lateral → top navbar agrupado**, manteniendo toda la identidad visual roja de `taller_gastos.php` y aplicándola a las páginas ya rediseñadas.

---

## 📦 Estructura del paquete

```
output/
├── INSTRUCCIONES.md
├── estado_diario.php             ← Reemplaza
├── presupuestos.php              ← Reemplaza
├── taller_gastos.php             ← Reemplaza
├── assets/
│   ├── dashboard-theme.css       ← NUEVO/Reemplaza (tema base + navbar CSS)
│   └── estado-diario.css         ← Reemplaza
└── includes/
    ├── dashboard_head.php        ← Reemplaza (carga dashboard-theme.css)
    ├── dashboard_shell_top.php   ← Reemplaza (incluye el navbar)
    ├── dashboard_main_open.php   ← Reemplaza (sin botón hamburguesa legacy)
    └── dashboard_navbar.php      ← NUEVO (top navbar + JS dropdowns)
```

> ⚠️ **El archivo `dashboard_sidebar.php` ya NO se utiliza.** Puedes:
> - Dejarlo en tu repo (no se renderiza, está oculto por CSS), o
> - Borrarlo y quitar cualquier `require_once .../dashboard_sidebar.php` de las páginas que aún lo carguen (en este paquete `estado_diario.php`, `presupuestos.php` y `taller_gastos.php` ya **no** lo incluyen).

---

## 🚀 Pasos de instalación

1. Sube **TODOS** los archivos respetando la estructura de carpetas (`assets/`, `includes/`, raíz `dashboard/`).
2. Limpia caché del navegador (`Ctrl + F5`).
3. Listo — el navbar aparece automáticamente en cada página que use `dashboard_shell_top.php`.

### Eliminar incluyes obsoletos en otras páginas

Si tienes más páginas que aún usan `dashboard_sidebar.php` (ejemplo: `unidades.php`, `faltantes.php`, etc.), abre cada una y **borra estas líneas** si las tiene:

```php
require_once __DIR__ . '/includes/dashboard_sidebar.php';
// o
include 'includes/dashboard_sidebar.php';
```

No es obligatorio (el sidebar está oculto por CSS), pero es recomendable.

---

## 🎯 Lo que obtienes

### Top navbar
- Sticky en la parte superior (h=58px).
- Logo + "Control de Diesel · Panel operativo" a la izquierda.
- 4 dropdowns agrupados:
  - 🗓️ **Operación** → Estado de ruta × día, Faltantes, Evidencias
  - 📊 **Análisis** → Dashboard, Presupuestos
  - 🚛 **Catálogo** → Unidades, Importar Excel (solo admin/supervisor)
  - 🧰 **Mantenimiento** → Correcciones km, Taller · Gastos
- Indicador rojo con underline en el grupo activo.
- Avatar circular rojo + dropdown de usuario a la derecha (App captura, Cerrar sesión).
- En móvil (<860px): hamburger ☰ que despliega el menú vertical completo.
- Cierra al hacer click fuera o presionar `Escape`.

### Resto del tema
- Identidad roja unificada (`#da1929`) en todas las páginas.
- Pérdida siempre rojo, A favor siempre verde (estado_diario corregido).
- KPIs y filtros más compactos.
- Modales y tablas con la misma identidad visual de taller_gastos.

---

## 🔧 Solución a tus problemas reportados

| Problema | Solución aplicada |
|---|---|
| `taller_gastos.php` no muestra sidebar | Ya no usa sidebar — el navbar viene de `dashboard_shell_top.php` que SÍ incluye el archivo. Además, ahora `taller_gastos.php` usa `dashboard_main_open.php` para envolver el contenido con `<main class="main-content">`. |
| Sidebar fea | Reemplazada por top navbar profesional. |
| Filtros y KPIs ocupan demasiado espacio | Compactados (~30% menos altura). |
| Pérdida en azul/naranja | Forzado a rojo siempre (vía `!important` en `.delta-positive`). |

---

## 🎨 Tokens del tema (en `dashboard-theme.css`)

```css
--accent: #da1929;   --accent-dark: #b01420;   --accent-light: #fef2f2;
--success: #059669;  --warning: #ca8a04;       --danger: #dc2626;
--radius-md: 10px;   --radius-lg: 14px;
```

Usa estos tokens al rediseñar las páginas restantes (cargas, unidades, faltantes, etc.) para mantener coherencia.

---

## 📝 Próximas páginas recomendadas

Cuando quieras seguir, mándame:
1. `dashboard/index.php` (Dashboard principal)
2. `dashboard/unidades.php`
3. `dashboard/faltantes.php`
4. `dashboard/evidencias.php`
5. `dashboard/correcciones_km.php`
6. `dashboard/importar_gasolinera.php`
7. `login.php`

Las paso por la misma plantilla y quedan idénticas en estilo. 🚀
