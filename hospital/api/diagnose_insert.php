<?php
header('Content-Type: application/json; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

require_once 'config.php';

try {
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
        ]
    );
    
    $results = [
        'success' => true,
        'steps' => []
    ];
    
    // Paso 1: Verificar estructura de la tabla
    $results['steps'][] = ['step' => 1, 'action' => 'Verificar estructura de tabla'];
    $stmt = $pdo->query("SHOW COLUMNS FROM hospital_attendance");
    $columns = $stmt->fetchAll();
    $results['steps'][] = ['step' => 1, 'result' => 'OK', 'columns' => $columns];
    
    // Extraer nombres de columnas
    $columnNames = array_column($columns, 'Field');
    $results['steps'][] = ['step' => 1, 'column_names' => $columnNames];
    
    // Paso 2: Verificar que existe un usuario válido
    $results['steps'][] = ['step' => 2, 'action' => 'Verificar usuarios disponibles'];
    $stmt = $pdo->query("SELECT id, employee_id, name, last_name, email FROM hospital_users LIMIT 5");
    $users = $stmt->fetchAll();
    $results['steps'][] = ['step' => 2, 'result' => 'OK', 'users' => $users];
    
    if (empty($users)) {
        throw new Exception("No hay usuarios en la base de datos");
    }
    
    $testUserId = (int)$users[0]['id'];
    $results['steps'][] = ['step' => 2, 'test_user_id' => $testUserId];
    
    // Paso 3: Intentar INSERT con cada columna individualmente
    $results['steps'][] = ['step' => 3, 'action' => 'Probar INSERT con columnas individuales'];
    
    // Columnas obligatorias según la estructura
    $testValues = [
        'user_id' => $testUserId,
        'check_type' => 'IN',
        'latitude' => 19.3600,
        'longitude' => -99.3500,
        'timestamp' => date('Y-m-d H:i:s'),
        'is_valid' => 1
    ];
    
    // Construir query paso a paso
    $sqlParts = [];
    $valueParts = [];
    $params = [];
    
    foreach ($testValues as $col => $val) {
        if (in_array($col, $columnNames)) {
            $sqlParts[] = "`{$col}`";
            $valueParts[] = "?";
            $params[] = $val;
            $results['steps'][] = [
                'step' => 3,
                'adding_column' => $col,
                'column_exists' => true,
                'value' => $val
            ];
        } else {
            $results['steps'][] = [
                'step' => 3,
                'adding_column' => $col,
                'column_exists' => false,
                'error' => "Columna '{$col}' NO EXISTE en la tabla"
            ];
        }
    }
    
    if (empty($sqlParts)) {
        throw new Exception("No se encontraron columnas válidas para insertar");
    }
    
    $sql = "INSERT INTO hospital_attendance (" . implode(', ', $sqlParts) . ") VALUES (" . implode(', ', $valueParts) . ")";
    $results['steps'][] = ['step' => 3, 'final_sql' => $sql];
    $results['steps'][] = ['step' => 3, 'final_params' => $params];
    
    // Paso 4: Ejecutar el INSERT
    $results['steps'][] = ['step' => 4, 'action' => 'Ejecutar INSERT'];
    try {
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute($params);
        
        if ($result) {
            $insertId = $pdo->lastInsertId();
            $results['steps'][] = ['step' => 4, 'result' => 'SUCCESS', 'insert_id' => $insertId];
            
            // Eliminar el registro de prueba
            $pdo->exec("DELETE FROM hospital_attendance WHERE id = {$insertId}");
            $results['steps'][] = ['step' => 4, 'cleanup' => 'Registro de prueba eliminado'];
        } else {
            $results['steps'][] = ['step' => 4, 'result' => 'FAILED', 'reason' => 'execute() retornó false'];
        }
    } catch (PDOException $e) {
        $errorInfo = $e->errorInfo;
        $results['steps'][] = [
            'step' => 4,
            'result' => 'ERROR',
            'error_code' => $e->getCode(),
            'error_message' => $e->getMessage(),
            'error_info' => $errorInfo,
            'sql_state' => $errorInfo[0] ?? null,
            'driver_code' => $errorInfo[1] ?? null,
            'driver_message' => $errorInfo[2] ?? null
        ];
        
        // Intentar identificar la columna problemática
        if (isset($errorInfo[2])) {
            if (preg_match("/Unknown column ['\"`]?([^'\"`\s]+)['\"`]?/i", $errorInfo[2], $matches)) {
                $results['steps'][] = [
                    'step' => 4,
                    'problematic_column' => $matches[1],
                    'note' => 'Esta es la columna que está causando el error'
                ];
            }
        }
    }
    
    // Paso 5: Verificar si hay triggers o restricciones
    $results['steps'][] = ['step' => 5, 'action' => 'Verificar triggers y restricciones'];
    try {
        $stmt = $pdo->query("SHOW TRIGGERS LIKE 'hospital_attendance'");
        $triggers = $stmt->fetchAll();
        $results['steps'][] = ['step' => 5, 'triggers' => $triggers];
    } catch (PDOException $e) {
        $results['steps'][] = ['step' => 5, 'triggers' => 'No se pudieron obtener triggers'];
    }
    
    echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage(),
        'trace' => $e->getTraceAsString()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}


