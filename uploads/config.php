<?php
// config.php - Configuración de la base de datos y constantes

// Configuración de base de datos
define('DB_HOST', 'srv1442.hstgr.io');
define('DB_NAME', 'u752784733_diesel');
define('DB_USER', 'u752784733_diesel');
define('DB_PASS', 'Atomsk757!');
define('DB_CHARSET', 'utf8mb4');

// Configuración de directorios
define('UPLOAD_DIR', __DIR__ . '/uploads/');
define('UPLOAD_TICKETS', UPLOAD_DIR . 'tickets/');
define('UPLOAD_ODOMETROS', UPLOAD_DIR . 'odometros/');
define('UPLOAD_FIRMAS', UPLOAD_DIR . 'firmas/');

// Crear directorios si no existen
if (!file_exists(UPLOAD_TICKETS)) mkdir(UPLOAD_TICKETS, 0777, true);
if (!file_exists(UPLOAD_ODOMETROS)) mkdir(UPLOAD_ODOMETROS, 0777, true);
if (!file_exists(UPLOAD_FIRMAS)) mkdir(UPLOAD_FIRMAS, 0777, true);

// Configuración de compresión de imágenes
define('IMAGE_QUALITY', 60); // Calidad JPEG (0-100) - Balance entre calidad y peso
define('MAX_IMAGE_WIDTH', 800); // Ancho máximo en píxeles - Suficiente para evidencias
define('MAX_IMAGE_HEIGHT', 1200); // Alto máximo para fotos verticales

// Configuración de alertas
define('RENDIMIENTO_MINIMO', 4.0); // km/litro
define('DIAS_MAXIMOS_SIN_CARGA', 7);
define('GEOFENCE_RADIUS', 500); // metros

// Configuración de zona horaria
date_default_timezone_set('America/Mazatlan'); // Zona horaria de Sinaloa

// Configuración de sesión
session_start();

// Conexión a base de datos
function getConnection() {
    static $conn = null;
    
    if ($conn === null) {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            $conn = new PDO($dsn, DB_USER, DB_PASS, $options);
            
            // Configurar zona horaria de MySQL para esta sesión
            $conn->exec("SET time_zone = '-07:00'"); // Zona horaria de Sinaloa (UTC-7)
        } catch (PDOException $e) {
            error_log("Error de conexión: " . $e->getMessage());
            die(json_encode(['success' => false, 'message' => 'Error de conexión a la base de datos']));
        }
    }
    
    return $conn;
}

// Función para responder con JSON
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Función para comprimir imágenes con optimización agresiva
function compressImage($source, $destination, $quality = IMAGE_QUALITY) {
    $info = getimagesize($source);
    
    if ($info['mime'] == 'image/jpeg') {
        $image = imagecreatefromjpeg($source);
    } elseif ($info['mime'] == 'image/png') {
        $image = imagecreatefrompng($source);
    } elseif ($info['mime'] == 'image/webp') {
        $image = imagecreatefromwebp($source);
    } else {
        return false;
    }
    
    // Dimensiones originales
    $width = imagesx($image);
    $height = imagesy($image);
    
    // Calcular nuevas dimensiones manteniendo aspecto
    $needsResize = false;
    $newWidth = $width;
    $newHeight = $height;
    
    if ($width > MAX_IMAGE_WIDTH || $height > MAX_IMAGE_HEIGHT) {
        $needsResize = true;
        $aspectRatio = $width / $height;
        
        if ($width > $height) {
            // Imagen horizontal
            $newWidth = min($width, MAX_IMAGE_WIDTH);
            $newHeight = $newWidth / $aspectRatio;
        } else {
            // Imagen vertical
            $newHeight = min($height, MAX_IMAGE_HEIGHT);
            $newWidth = $newHeight * $aspectRatio;
        }
    }
    
    // Redimensionar si es necesario
    if ($needsResize) {
        $resized = imagecreatetruecolor($newWidth, $newHeight);
        
        // Preservar transparencia para PNG
        imagealphablending($resized, false);
        imagesavealpha($resized, true);
        
        // Usar mejor algoritmo de resampling
        imagecopyresampled($resized, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        imagedestroy($image);
        $image = $resized;
    }
    
    // Guardar imagen comprimida en JPEG
    $success = imagejpeg($image, $destination, $quality);
    imagedestroy($image);
    
    // Aplicar optimización adicional si el archivo sigue siendo grande
    if ($success && filesize($destination) > 500000) { // Si es mayor a 500KB
        $image = imagecreatefromjpeg($destination);
        imagejpeg($image, $destination, max(50, $quality - 15)); // Reducir calidad aún más
        imagedestroy($image);
    }
    
    return $success;
}

function generateUploadName($prefix, $extension) {
    try {
        $unique = bin2hex(random_bytes(4));
    } catch (Exception $e) {
        $unique = uniqid();
    }
    return sprintf('%s_%s.%s', $prefix, $unique, $extension);
}

// Función para guardar firma base64
function saveSignature($base64Data, $filename) {
    $data = str_replace('data:image/png;base64,', '', $base64Data);
    $data = str_replace(' ', '+', $data);
    $decoded = base64_decode($data);
    
    if ($decoded === false) {
        return false;
    }
    
    $filepath = UPLOAD_FIRMAS . $filename;
    return file_put_contents($filepath, $decoded) !== false;
}

// Función para calcular distancia entre dos puntos GPS (en metros)
function calcularDistancia($lat1, $lon1, $lat2, $lon2) {
    $earthRadius = 6371000; // Radio de la Tierra en metros
    
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    
    $a = sin($dLat/2) * sin($dLat/2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon/2) * sin($dLon/2);
    
    $c = 2 * atan2(sqrt($a), sqrt(1-$a));
    
    return $earthRadius * $c;
}

// Función para verificar autenticación
function verificarAutenticacion() {
    if (!isset($_SESSION['usuario_id'])) {
        jsonResponse(['success' => false, 'message' => 'No autenticado'], 401);
    }
}

// Headers CORS (si es necesario)
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}
?>