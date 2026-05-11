<?php
require_once __DIR__ . '/../config.php';
try {
    $c = getConnection();
    $t = 'taller_gastos';
    $r = $c->query("SHOW TABLE STATUS WHERE Name='" . $t . "'")->fetch(PDO::FETCH_ASSOC);
    echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
