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
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]
    );
    
    $result = [
        'success' => true,
        'steps' => []
    ];
    
    // Simular el proceso completo de checkin
    // Paso 1: Obtener un token de prueba
    $result['steps'][] = ['step' => 1, 'action' => 'Obtener token de prueba'];
    $stmt = $pdo->query("SELECT id, email, token FROM hospital_users WHERE token IS NOT NULL AND token != '' LIMIT 1");
    $testUser = $stmt->fetch();
    
    if (!$testUser) {
        $result['success'] = false;
        $result['message'] = 'No hay usuarios con token. Por favor, inicia sesión primero.';
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    $testToken = $testUser['token'];
    $result['steps'][] = ['step' => 1, 'result' => 'OK', 'user_id' => $testUser['id'], 'token_preview' => substr($testToken, 0, 20) . '...'];
    
    // Paso 2: Verificar estructura de hospital_users
    $result['steps'][] = ['step' => 2, 'action' => 'Verificar estructura de hospital_users'];
    $stmt = $pdo->query("SHOW COLUMNS FROM hospital_users");
    $userColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $result['steps'][] = ['step' => 2, 'columns' => $userColumns];
    
    // Paso 3: Intentar buscar usuario con token (simulando checkin.php)
    $result['steps'][] = ['step' => 3, 'action' => 'Buscar usuario con token'];
    
    $userQuery = "SELECT id, employee_id, name, last_name, email, role FROM hospital_users WHERE token = ?";
    $hasIsActive = in_array('is_active', $userColumns);
    $hasActivo = in_array('activo', $userColumns);
    
    if ($hasIsActive) {
        $userQuery .= " AND is_active = 1";
        $result['steps'][] = ['step' => 3, 'note' => 'Agregando condición is_active = 1'];
    } elseif ($hasActivo) {
        $userQuery .= " AND activo = 1";
        $result['steps'][] = ['step' => 3, 'note' => 'Agregando condición activo = 1'];
    }
    
    $result['steps'][] = ['step' => 3, 'query' => $userQuery];
    
    try {
        $stmt = $pdo->prepare($userQuery);
        $stmt->execute([$testToken]);
        $user = $stmt->fetch();
        
        if ($user) {
            $result['steps'][] = ['step' => 3, 'result' => 'OK', 'user_found' => $user];
        } else {
            $result['steps'][] = ['step' => 3, 'result' => 'Usuario no encontrado con condición activo'];
            
            // Intentar sin condición
            $stmt = $pdo->prepare("SELECT id, employee_id, name, last_name, email, role FROM hospital_users WHERE token = ?");
            $stmt->execute([$testToken]);
            $user = $stmt->fetch();
            
            if ($user) {
                $result['steps'][] = ['step' => 3, 'result' => 'Usuario encontrado sin condición activo', 'user_found' => $user];
            } else {
                $result['success'] = false;
                $result['message'] = 'Usuario no encontrado con el token';
                echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
    } catch (PDOException $e) {
        $result['success'] = false;
        $result['steps'][] = ['step' => 3, 'error' => $e->getMessage(), 'error_code' => $e->getCode(), 'error_info' => $e->errorInfo];
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    // Paso 4: Verificar estructura de hospital_attendance
    $result['steps'][] = ['step' => 4, 'action' => 'Verificar estructura de hospital_attendance'];
    $stmt = $pdo->query("SHOW COLUMNS FROM hospital_attendance");
    $attendanceColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $result['steps'][] = ['step' => 4, 'columns' => $attendanceColumns];
    
    // Paso 5: Intentar INSERT de prueba
    $result['steps'][] = ['step' => 5, 'action' => 'Intentar INSERT de prueba'];
    $userId = (int)$user['id'];
    $sql = "INSERT INTO `hospital_attendance` (`user_id`, `check_type`, `latitude`, `longitude`, `timestamp`, `is_valid`) VALUES (?, ?, ?, ?, ?, ?)";
    $values = [$userId, 'IN', 19.3600, -99.3500, date('Y-m-d H:i:s'), 1];
    
    $result['steps'][] = ['step' => 5, 'sql' => $sql, 'values' => $values];
    
    try {
        $stmt = $pdo->prepare($sql);
        $result_exec = $stmt->execute($values);
        
        if ($result_exec) {
            $insertId = $pdo->lastInsertId();
            $result['steps'][] = ['step' => 5, 'result' => 'SUCCESS', 'insert_id' => $insertId];
            
            // Eliminar registro de prueba
            $pdo->exec("DELETE FROM hospital_attendance WHERE id = $insertId");
            $result['steps'][] = ['step' => 5, 'cleanup' => 'Registro de prueba eliminado'];
        } else {
            $result['success'] = false;
            $result['steps'][] = ['step' => 5, 'result' => 'FAILED', 'reason' => 'execute() retornó false'];
        }
    } catch (PDOException $e) {
        $result['success'] = false;
        $result['steps'][] = [
            'step' => 5,
            'result' => 'ERROR',
            'error_message' => $e->getMessage(),
            'error_code' => $e->getCode(),
            'error_info' => $e->errorInfo
        ];
    }
    
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Error de conexión: ' . $e->getMessage(),
        'error_code' => $e->getCode(),
        'error_info' => $e->errorInfo
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}


