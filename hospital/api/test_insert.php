<?php
/**
 * Script de prueba para identificar qué columna está causando el problema
 */

require_once 'config.php';

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
    
    // Obtener columnas
    $stmt = $pdo->query("SHOW COLUMNS FROM hospital_attendance");
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Obtener un user_id válido de la tabla hospital_users
    $stmt = $pdo->query("SELECT id FROM hospital_users LIMIT 1");
    $validUser = $stmt->fetch();
    
    if (!$validUser) {
        echo json_encode([
            'success' => false,
            'error' => 'No hay usuarios en la tabla hospital_users para probar'
        ], JSON_PRETTY_PRINT);
        exit;
    }
    
    $testUserId = $validUser['id'];
    
    // Probar query mínima
    $testQueries = [];
    
    // Query 1: Solo columnas básicas
    try {
        $sql1 = "INSERT INTO hospital_attendance (user_id, check_type, latitude, longitude, timestamp) VALUES (?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql1);
        $stmt->execute([$testUserId, 'IN', 19.35621080, -99.36167510, date('Y-m-d H:i:s')]);
        $insertId = $pdo->lastInsertId();
        $testQueries[] = ['query' => $sql1, 'status' => 'OK', 'id' => $insertId];
        
        // Eliminar el registro de prueba
        $pdo->exec("DELETE FROM hospital_attendance WHERE id = " . $insertId);
    } catch (Exception $e) {
        $testQueries[] = ['query' => $sql1, 'status' => 'ERROR', 'message' => $e->getMessage()];
    }
    
    // Query 2: Con is_valid
    try {
        $sql2 = "INSERT INTO hospital_attendance (user_id, check_type, latitude, longitude, timestamp, is_valid) VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $pdo->prepare($sql2);
        $stmt->execute([$testUserId, 'IN', 19.35621080, -99.36167510, date('Y-m-d H:i:s'), 1]);
        $insertId = $pdo->lastInsertId();
        $testQueries[] = ['query' => $sql2, 'status' => 'OK', 'id' => $insertId];
        
        // Eliminar el registro de prueba
        $pdo->exec("DELETE FROM hospital_attendance WHERE id = " . $insertId);
    } catch (Exception $e) {
        $testQueries[] = ['query' => $sql2, 'status' => 'ERROR', 'message' => $e->getMessage()];
    }
    
    echo json_encode([
        'success' => true,
        'columns' => array_column($columns, 'Field'),
        'test_user_id' => $testUserId,
        'test_queries' => $testQueries
    ], JSON_PRETTY_PRINT);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_PRETTY_PRINT);
}
?>

