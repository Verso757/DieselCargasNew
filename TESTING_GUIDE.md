# 🧪 GUÍA DE TESTING Y VALIDACIÓN

**Control de Diesel - PWA**  
**Fecha:** 2025-01-23

---

## 📌 INTRODUCTION

Este documento contiene una serie de pruebas manuales y automatizadas para validar que la PWA está funcionando correctamente después de las correcciones realizadas.

⭐ **Prioridad:** Los tests están ordenados por importancia.

---

## TEST 1: ✅ Modal de Presupuestos Abre

**Objetivo:** Verificar que el modal se abre correctamente al hacer click en una ruta

### Pasos Manuales:

1. **Navega a:** `dashboard/presupuestos.php`
2. **Selecciona:** Una semana en el date picker (arriba)
3. **Observa:** Que se carguen las tarjetas de rutas (en la matriz)
4. **Haz click:** En cualquier tarjeta de ruta (ej: "Ruta 101")
5. **Esperado:** 
   - ✅ Modal se abre con tabla de detalles
   - ✅ Título muestra "Ruta 101"
   - ✅ Tabla muestra: Día, Presupuesto, Real, Diferencia, Rendimiento
   - ✅ Botón ✕ en esquina superior derecha cierra the modal

### Pasos Automatizados (DevTools Console):

```javascript
// Copiar y pegar en la consola (F12 → Console):

// 1. Verificar que el elemento modal existe
const modal = document.getElementById('presDetalleModal');
console.log('✅ Modal elemento encontrado:', !!modal);

// 2. Verificar que las funciones existen
console.log('✅ abrirModalPresDetalle existe:', typeof window.abrirModalPresDetalle === 'function');
console.log('✅ cerrarModalPresDetalle existe:', typeof window.cerrarModalPresDetalle === 'function');

// 3. Verificar que datosComparativaCache tiene datos
console.log('✅ Cache tiene datos:', datosComparativaCache && datosComparativaCache.map && datosComparativaCache.map.size > 0);

// 4. Intentar abrir modal con primera ruta (si hay datos)
if (datosComparativaCache && datosComparativaCache.map.size > 0) {
    const primeraRuta = Array.from(datosComparativaCache.map.keys())[0];
    console.log('Abriendo modal para ruta:', primeraRuta);
    abrirModalPresDetalle(primeraRuta);
    console.log('✅ Modal debería estar visible ahora');
}

// 5. Cerrar modal
cerrarModalPresDetalle();
console.log('✅ Modal cerrado');
```

**Resultado Esperado:**
```
✅ Modal elemento encontrado: true
✅ abrirModalPresDetalle existe: true
✅ cerrarModalPresDetalle existe: true
✅ Cache tiene datos: true
Abriendo modal para ruta: 101
✅ Modal debería estar visible ahora
✅ Modal cerrado
```

---

## TEST 2: 🔍 CEDIS Filter Functionality

**Objetivo:** Verificar que el filtro de CEDIS funciona correctamente

### Pasos Manuales:

1. **Navega a:** `dashboard/presupuestos.php`
2. **Observa:** Selector de CEDIS (arriba del formulario)
3. **Selecciona:** "Mochis" (CEDIS 1)
4. **Observa:** Las rutas que se cargan deben ser SOLO de Mochis
5. **Selecciona:** "Guasave" (CEDIS 2)
6. **Observa:** Las rutas cambien a SOLO de Guasave
7. **Selecciona:** "Todos"
8. **Observa:** Se carguen rutas de TODOS los CEDIS

### Verificación en Network:

1. Abre DevTools (F12)
2. Ve a Network tab
3. Selecciona un CEDIS diferente
4. Busca request: `get_comparativa_presupuesto_ruta.php`
5. Checkea que el URL incluya: `cedis=1` (o 2 o 3)

**URL Esperado:**
```
api/get_comparativa_presupuesto_ruta.php?desde=2025-01-20&hasta=2025-01-26&tipo_unidad=todas&cedis=1&_t=1705939234000
```

---

## TEST 3: 📊 API Data Loading

**Objetivo:** Verificar que cada API endpoint retorna datos correctamente

### Script de Testing (DevTools Console):

```javascript
// 1. TEST: get_comparativa_presupuesto_ruta.php
async function testComparativaPresupuesto() {
    const res = await fetch(`./api/get_comparativa_presupuesto_ruta.php?desde=2025-01-20&hasta=2025-01-26&cedis=0&_t=${Date.now()}`, {
        credentials: 'same-origin'
    });
    const data = await res.json();
    console.log('Comparativa Presupuesto:', data);
    return data.success ? '✅ OK' : '❌ ERROR: ' + data.message;
}

// 2. TEST: get_presupuestos_ruta_semanal.php
async function testPresupuestos() {
    const res = await fetch(`./api/get_presupuestos_ruta_semanal.php?cedis=0&_t=${Date.now()}`, {
        credentials: 'same-origin'
    });
    const data = await res.json();
    console.log('Presupuestos Ruta Semanal:', data);
    return data.success ? '✅ OK' : '❌ ERROR: ' + data.message;
}

// 3. TEST: get_unidades.php
async function testUnidades() {
    const res = await fetch(`./api/get_unidades.php?cedis=0&pagina=1&por_pagina=10&_t=${Date.now()}`, {
        credentials: 'same-origin'
    });
    const data = await res.json();
    console.log('Unidades:', data);
    return data.success ? '✅ OK' : '❌ ERROR: ' + data.message;
}

// 4. TEST: get_kpis.php
async function testKPIs() {
    const res = await fetch(`./api/get_kpis.php?cedis=0&_t=${Date.now()}`, {
        credentials: 'same-origin'
    });
    const data = await res.json();
    console.log('KPIs:', data);
    return data.success ? '✅ OK' : '❌ ERROR: ' + data.message;
}

// Ejecutar todos los tests
(async () => {
    console.log('=== EJECUTANDO TESTS DE APIS ===');
    console.log('1. Comparativa:', await testComparativaPresupuesto());
    console.log('2. Presupuestos:', await testPresupuestos());
    console.log('3. Unidades:', await testUnidades());
    console.log('4. KPIs:', await testKPIs());
    console.log('=== TESTS COMPLETADOS ===');
})();
```

---

## TEST 4: 💾 Database Connectivity

**Objetivo:** Verificar que la conexión a la BD es válida

### Script PHP (crea archivo `test_diagnostico.php`):

```php
<?php
// test_diagnostico.php
include 'config.php';

echo "<h2>🔧 Diagnóstico de Base de Datos</h2>";

try {
    $conn = getConnection();
    echo "✅ Conexión PDO exitosa<br>";
    
    // Test 1: presupuestos_ruta_semanal exists
    $stmt = $conn->query("SHOW TABLES LIKE 'presupuestos_ruta_semanal'");
    $exists = $stmt->fetchColumn();
    echo ($exists ? "✅" : "❌") . " Tabla presupuestos_ruta_semanal: " . ($exists ? "EXISTE" : "NO EXISTE") . "<br>";
    
    // Test 2: Count registros
    if ($exists) {
        $stmt = $conn->query("SELECT COUNT(*) FROM presupuestos_ruta_semanal");
        $count = $stmt->fetchColumn();
        echo "   → $count registros<br>";
    }
    
    // Test 3: Check other critical tables
    $tables = ['cargas_combustible', 'unidades_fisicas', 'unidad_operativa_historica', 'ruta_catalogo'];
    echo "<br>Tablas críticas:<br>";
    foreach ($tables as $table) {
        $stmt = $conn->query("SHOW TABLES LIKE '$table'");
        $exists = $stmt->fetchColumn();
        echo "   " . ($exists ? "✅" : "❌") . " $table<br>";
    }
    
    // Test 4: CEDIS catalog
    $stmt = $conn->query("SELECT DISTINCT cedis FROM ruta_catalogo WHERE activo = 1 LIMIT 10");
    $cedis_list = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "<br>CEDIS activos en catálogo: " . implode(", ", $cedis_list) . "<br>";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage();
}
```

**Para ejecutar:**
1. Copia el código en un archivo `test_diagnostico.php`
2. Coloca en la raíz del proyecto
3. Accede: `http://localhost/Diesel%20Cargas/test_diagnostico.php`

---

## TEST 5: 🌐 Service Worker Offline

**Objetivo:** Verificar que el Service Worker está registrado y funciona

### Pasos Manuales:

1. **Abre DevTools:** F12 → Network
2. **Ve a Application tab:**
   - Busca "Service Workers" en la izquierda
   - Debe mostrar: `sw.js` con estado "activated"
3. **Checkea Cache Storage:**
   - Abre "Cache Storage" en la izquierda
   - Debe haber entradas con names como: `v1`, `app-shell-v1`, etc.

### Script de Testing:

```javascript
// DevTools Console:
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistrations().then(registrations => {
        console.log(`✅ ${registrations.length} Service Worker(s) registrado(s)`);
        registrations.forEach(reg => {
            console.log('  Scope:', reg.scope);
            console.log('  Estado:', reg.active ? 'ACTIVE' : 'INACTIVE');
        });
    });
} else {
    console.log('❌ Service Workers no soportados');
}

// Test: Open caches
if ('caches' in window) {
    caches.keys().then(cacheNames => {
        console.log(`✅ ${cacheNames.length} cache(s) encontrado(s):`);
        cacheNames.forEach(name => console.log('  -', name));
    });
} else {
    console.log('❌ Cache API no disponible');
}
```

---

## TEST 6: 📱 Responsive Design

**Objetivo:** Verificar que la PWA se ajusta a diferentes tamaño de pantalla

### Pasos Manuales:

1. **Abre DevTools:** F12 → Device Toolbar (Ctrl+Shift+M)
2. **Prueba en diferentes dispositivos:**
   - iPhone 12 (390x844)
   - iPad (768x1024)
   - Laptop (1920x1080)
3. **Verifica:**
   - ✅ Sidebar se desliza en móvil
   - ✅ Tablas se hacen responsivas en móvil (scroll horizontal)
   - ✅ Modales se adaptan al tamaño
   - ✅ Botones son clickeables (min 44x44px)

---

## TEST 7: 🔐 Authentication

**Objetivo:** Verificar que la autenticación de sesión func

iona

### Pasos Manuales:

1. **Logout:** Haz logout desde la PWA
2. **Intenta acceder directamente:** `dashboard/presupuestos.php`
3. **Esperado:** Redirect a `login.php`
4. **Login nuevamente:** Con tus credenciales
5. **Accede a un módulo:**
6. **Abre DevTools → Network**
7. **Haz una acción (ej: seleccionar CEDIS)**
8. **Busca requests a API**
9. **Verifica:** Status 200 OK (no 401 Unauthorized)

---

## TEST 8: 📊 Data Aggregation

**Objetivo:** Verificar que los cálculos en presupuestos son correctos

### Ejemplo de Validación:

Si tienes presupuestos definidos:
- Lunes: 50L
- Martes: 50L
- ... (6 días)
- Total presupuesto semana: 300L

Y cargaste:
- Lunes: 45L
- Martes: 55L
- Total real: 100L (si solo 2 días)

**Esperado en modal:**
- Presupuesto: 100L (50 + 50)
- Real: 100L (45 + 55)
- Diferencia: 0L (neutral)

### Script para verificar:

```javascript
// DevTools Console:
// Después de abrir modal con abrirModalPresDetalle('101')

const table = document.querySelector('[role="table"]') || document.querySelector('.data-table');
if (table) {
    const rows = table.querySelectorAll('tbody tr');
    console.log('Filas en tabla:', rows.length);
    rows.forEach((row, i) => {
        const cells = row.querySelectorAll('td');
        console.log(`Día ${i}: Presu=${cells[1]?.textContent} Real=${cells[2]?.textContent} Diff=${cells[3]?.textContent}`);
    });
}
```

---

## TEST 9: 🖼️ Image Upload & Compression

**Objetivo:** Verificar que las imágenes se comprimen correctamente

### Pasos Manuales:

1. **Ve a un módulo con upload** (ej: Faltantes → Registrar Carga)
2. **Sube una foto** (ticket, odómetro, firma)
3. **Abre DevTools → Network**
4. **Busca request:** `guardar_carga.php`
5. **Checkea el payload:**
   - Las imágenes deben ser JPEG, no PNG
   - Tamaño debe ser < 100KB cada una
6. **Verifica en BD:**
   - Las rutas se guardan en `uploads/tickets/`, `uploads/odometros/`, `uploads/firmas/`

---

## 🐛 TROUBLESHOOTING

### Problema: Modal no abre

**Posibles causas:**
1. ❌ ID sigue siendo `presDetalleModa897n` → Verificar presupuestos.php línea 148
2. ❌ datosComparativaCache es null → Revisar que get_comparativa_presupuesto_ruta.php retorna datos
3. ❌ JavaScript errors en consola → Abrir DevTools y buscar errores rojos

**Solución:**
```javascript
// En DevTools Console:
console.log('Modal element:', document.getElementById('presDetalleModal'));
console.log('Cache data:', datosComparativaCache);
console.log('Function exists:', typeof abrirModalPresDetalle);
```

### Problema: CEDIS filter no visible

**Soluciones:**
1. Verificar que elemento `<select id="cedisFilter">` existe en HTML
2. Asegurarse que getCedisParam() se llama en cada fetch

### Problema: APIs retornan 403/401

**Causas:**
1. Sesión expirada → Haz logout y login nuevamente
2. Usuario no tiene permisos → Verifica rol en BD

**Comando BD:**
```sql
SELECT user_id, rol FROM usuarios WHERE user_id = YOUR_USER_ID;
```

### Problema: Base de datos no conecta

**Verificar:**
1. Host: srv1442.hstgr.io
2. Database: u752784733_diesel
3. Credenciales en config.php sean correctas
4. Timezone: America/Mazatlan

---

## 📋 CHECKLIST DE TESTS

Marcar conforme vayas completando:

- [ ] TEST 1: Modal opens correctly
- [ ] TEST 2: CEDIS filter works
- [ ] TEST 3: All APIs return 200 OK
- [ ] TEST 4: Database connected
- [ ] TEST 5: Service Worker active
- [ ] TEST 6: Responsive on mobile/tablet
- [ ] TEST 7: Authentication works
- [ ] TEST 8: Calculations correct
- [ ] TEST 9: Image upload working

**Si todos están ✅:** La PWA está OPERACIONAL

---

## 🎯 CONCLUSIÓN

Una vez que todos estos tests pasen, puedes confiar en que:

✅ Presupuestos module fully functional  
✅ CEDIS filtering working correctly  
✅ APIs returning data  
✅ Database connected  
✅ Offline mode available  
✅ Responsive design working  

**¡La PWA está lista para uso en producción!**

---

**Última actualización:** 2025-01-23  
**Versión:** 1.0

