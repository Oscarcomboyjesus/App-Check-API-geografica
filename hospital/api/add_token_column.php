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
        'success' => false,
        'message' => '',
        'steps' => []
    ];
    
    // Paso 1: Verificar si la columna token existe
    $result['steps'][] = ['step' => 1, 'action' => 'Verificar si columna token existe'];
    $stmt = $pdo->query("SHOW COLUMNS FROM hospital_users LIKE 'token'");
    $tokenColumn = $stmt->fetch();
    
    if ($tokenColumn) {
        $result['steps'][] = ['step' => 1, 'result' => 'La columna token ya existe'];
        $result['success'] = true;
        $result['message'] = 'La columna token ya existe en la tabla hospital_users';
    } else {
        $result['steps'][] = ['step' => 1, 'result' => 'La columna token NO existe, procediendo a crearla'];
        
        // Paso 2: Agregar la columna token
        $result['steps'][] = ['step' => 2, 'action' => 'Agregar columna token'];
        try {
            // Agregar columna token como VARCHAR(255) NULL después de password_hash
            $sql = "ALTER TABLE hospital_users ADD COLUMN token VARCHAR(255) NULL AFTER password_hash";
            $pdo->exec($sql);
            
            $result['steps'][] = ['step' => 2, 'result' => 'Columna token agregada exitosamente'];
            $result['success'] = true;
            $result['message'] = 'Columna token agregada exitosamente a hospital_users';
            
            // Paso 3: Verificar que se creó correctamente
            $result['steps'][] = ['step' => 3, 'action' => 'Verificar columna creada'];
            $stmt = $pdo->query("SHOW COLUMNS FROM hospital_users LIKE 'token'");
            $newTokenColumn = $stmt->fetch();
            if ($newTokenColumn) {
                $result['steps'][] = [
                    'step' => 3, 
                    'result' => 'Verificación exitosa',
                    'column_info' => $newTokenColumn
                ];
            } else {
                $result['steps'][] = ['step' => 3, 'result' => 'Advertencia: No se pudo verificar la columna'];
            }
            
        } catch (PDOException $e) {
            $result['steps'][] = [
                'step' => 2, 
                'result' => 'Error',
                'error' => $e->getMessage(),
                'error_code' => $e->getCode()
            ];
            $result['message'] = 'Error al agregar columna token: ' . $e->getMessage();
        }
    }
    
    echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    
} catch (PDOException $e) {
    echo json_encode([
        'success' => false,
        'error' => 'Error de conexión: ' . $e->getMessage(),
        'error_code' => $e->getCode()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
}


