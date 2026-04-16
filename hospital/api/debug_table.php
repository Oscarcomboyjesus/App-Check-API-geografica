<?php
/**
 * Endpoint de diagnóstico para ver la estructura de la tabla
 * Úsalo para ver qué columnas tiene realmente tu tabla hospital_attendance
 */

require_once 'config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    // Conectar a la base de datos
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
    
    // Obtener estructura de la tabla
    $stmt = $pdo->query("SHOW COLUMNS FROM hospital_attendance");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Obtener algunos registros de ejemplo
    $stmt = $pdo->query("SELECT * FROM hospital_attendance LIMIT 1");
    $example = $stmt->fetch();
    
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'table' => 'hospital_attendance',
        'columns' => $columns,
        'column_names' => array_column($columns, 'Field'),
        'example_record' => $example,
        'total_columns' => count($columns)
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'code' => $e->getCode()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}
?>


