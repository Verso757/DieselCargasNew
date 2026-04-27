<?php
// diagnostico_bd.php - Diagnóstico detallado de conexión
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h1>🔍 Diagnóstico de Conexión a Base de Datos</h1>";
echo "<hr>";

// Configuración
$host = 'srv1442.hstgr.io';
$dbname = 'u752784733_diesel';
$user = 'u752784733_diesel';
$pass = 'Atomsk757!';

echo "<h2>1. Configuración Actual</h2>";
echo "<ul>";
echo "<li><strong>Host:</strong> $host</li>";
echo "<li><strong>Base de Datos:</strong> $dbname</li>";
echo "<li><strong>Usuario:</strong> $user</li>";
echo "<li><strong>Contraseña:</strong> " . str_repeat('*', strlen($pass)) . "</li>";
echo "</ul>";

echo "<h2>2. Prueba de Resolución DNS</h2>";
$ip = gethostbyname($host);
if ($ip === $host) {
    echo "❌ <strong style='color:red;'>No se pudo resolver el host</strong><br>";
    echo "El servidor DNS no puede encontrar: $host<br>";
} else {
    echo "✅ <strong style='color:green;'>Host resuelto a IP:</strong> $ip<br>";
}

echo "<h2>3. Extensiones PHP Necesarias</h2>";
echo "<ul>";
echo "<li>PDO: " . (extension_loaded('pdo') ? "✅ Instalado" : "❌ No instalado") . "</li>";
echo "<li>PDO MySQL: " . (extension_loaded('pdo_mysql') ? "✅ Instalado" : "❌ No instalado") . "</li>";
echo "<li>MySQLi: " . (extension_loaded('mysqli') ? "✅ Instalado" : "❌ No instalado") . "</li>";
echo "</ul>";

echo "<h2>4. Intentando Conexión con PDO</h2>";
try {
    $dsn = "mysql:host=$host;dbname=$dbname;charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5, // Timeout de 5 segundos
    ];
    
    echo "<p>⏳ Conectando...</p>";
    $conn = new PDO($dsn, $user, $pass, $options);
    
    echo "<p>✅ <strong style='color:green;'>CONEXIÓN EXITOSA</strong></p>";
    
    // Probar una consulta
    echo "<h2>5. Información del Servidor MySQL</h2>";
    $stmt = $conn->query("SELECT VERSION() as version");
    $version = $stmt->fetch();
    echo "<p><strong>Versión MySQL:</strong> " . $version['version'] . "</p>";
    
    // Listar tablas
    echo "<h2>6. Tablas en la Base de Datos</h2>";
    $stmt = $conn->query("SHOW TABLES");
    $tablas = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    if (count($tablas) > 0) {
        echo "<ul>";
        foreach ($tablas as $tabla) {
            echo "<li>📋 $tabla</li>";
        }
        echo "</ul>";
    } else {
        echo "<p>⚠️ <strong style='color:orange;'>No hay tablas en la base de datos</strong></p>";
    }
    
    // Verificar tablas necesarias
    echo "<h2>7. Verificación de Tablas Requeridas</h2>";
    $tablasRequeridas = ['usuarios', 'unidades', 'cargas_combustible'];
    echo "<ul>";
    foreach ($tablasRequeridas as $tabla) {
        $existe = in_array($tabla, $tablas);
        $icono = $existe ? "✅" : "❌";
        $color = $existe ? "green" : "red";
        echo "<li>$icono <strong style='color:$color;'>$tabla</strong>";
        
        if ($existe) {
            // Contar registros
            $stmt = $conn->query("SELECT COUNT(*) as total FROM $tabla");
            $count = $stmt->fetch();
            echo " - " . $count['total'] . " registros";
        }
        echo "</li>";
    }
    echo "</ul>";
    
} catch (PDOException $e) {
    echo "<p>❌ <strong style='color:red;'>ERROR DE CONEXIÓN</strong></p>";
    echo "<div style='background:#ffe6e6; padding:15px; border-left:4px solid red;'>";
    echo "<strong>Código de Error:</strong> " . $e->getCode() . "<br>";
    echo "<strong>Mensaje:</strong> " . $e->getMessage() . "<br>";
    echo "</div>";
    
    echo "<h2>💡 Posibles Soluciones:</h2>";
    echo "<ol>";
    
    $errorMsg = $e->getMessage();
    
    if (strpos($errorMsg, 'Access denied') !== false) {
        echo "<li><strong>Usuario o contraseña incorrectos</strong><br>
              Verifica tus credenciales en el panel de hosting</li>";
    }
    
    if (strpos($errorMsg, 'Unknown database') !== false) {
        echo "<li><strong>La base de datos no existe</strong><br>
              Crea la base de datos en tu panel de hosting</li>";
    }
    
    if (strpos($errorMsg, 'Connection refused') !== false || strpos($errorMsg, 'timed out') !== false) {
        echo "<li><strong>No se puede conectar al servidor</strong><br>
              - Verifica que el host sea correcto<br>
              - Verifica que tu IP esté autorizada en el servidor<br>
              - Verifica el firewall</li>";
    }
    
    if (strpos($errorMsg, "Can't connect") !== false) {
        echo "<li><strong>Servidor MySQL inaccesible</strong><br>
              - Verifica que el servidor esté en línea<br>
              - Si estás en localhost, usa '127.0.0.1' en lugar de 'localhost'</li>";
    }
    
    echo "<li><strong>Si estás en desarrollo local:</strong><br>
          Usa una conexión local o prueba desde el servidor real</li>";
    echo "<li><strong>Contacta a tu proveedor de hosting</strong><br>
          Pregunta por las credenciales correctas y si hay restricciones de IP</li>";
    echo "</ol>";
}

echo "<hr>";
echo "<h2>8. Información del Sistema</h2>";
echo "<ul>";
echo "<li><strong>PHP Version:</strong> " . phpversion() . "</li>";
echo "<li><strong>Sistema Operativo:</strong> " . PHP_OS . "</li>";
echo "<li><strong>Servidor:</strong> " . ($_SERVER['SERVER_SOFTWARE'] ?? 'N/A') . "</li>";
echo "</ul>";

echo "<hr>";
echo "<p><em>Generado: " . date('Y-m-d H:i:s') . "</em></p>";
?>
