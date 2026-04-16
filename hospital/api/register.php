<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
        
        $data = json_decode(file_get_contents('php://input'), true);
        
        $employee_id = $data['employee_id'] ?? '';
        $name = $data['name'] ?? '';
        $last_name = $data['last_name'] ?? '';
        $email = $data['email'] ?? '';
        $password = $data['password'] ?? '';
        $role = $data['role'] ?? 'employee';
        
        // Validaciones
        if (empty($employee_id) || empty($name) || empty($last_name) || empty($email) || empty($password)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Todos los campos son obligatorios'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Email inválido'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // Verificar estructura de la tabla
        $stmt = $pdo->query("SHOW COLUMNS FROM hospital_users");
        $tableInfo = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $tableColumns = array_column($tableInfo, 'Field');
        
        // Detectar nombre de columna de password
        $passwordColumn = 'password';
        if (in_array('password_hash', $tableColumns)) {
            $passwordColumn = 'password_hash';
        } elseif (in_array('password', $tableColumns)) {
            $passwordColumn = 'password';
        }
        
        // Verificar si email ya existe
        $stmt = $pdo->prepare("SELECT id FROM hospital_users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->rowCount() > 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'El email ya está registrado'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // Verificar si employee_id ya existe
        $stmt = $pdo->prepare("SELECT id FROM hospital_users WHERE employee_id = ?");
        $stmt->execute([$employee_id]);
        if ($stmt->rowCount() > 0) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'El número de empleado ya está registrado'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        // Hash password
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        
        // Construir query dinámicamente según las columnas disponibles
        $columns = ['employee_id', 'name', 'last_name', 'email', $passwordColumn];
        $values = [$employee_id, $name, $last_name, $email, $password_hash];
        $placeholders = ['?', '?', '?', '?', '?'];
        
        // Agregar role si existe la columna
        if (in_array('role', $tableColumns)) {
            $columns[] = 'role';
            $values[] = $role;
            $placeholders[] = '?';
        }
        
        // Agregar is_active si existe
        if (in_array('is_active', $tableColumns)) {
            $columns[] = 'is_active';
            $values[] = 1;
            $placeholders[] = '?';
        } elseif (in_array('activo', $tableColumns)) {
            $columns[] = 'activo';
            $values[] = 1;
            $placeholders[] = '?';
        }
        
        // Agregar created_at si existe
        if (in_array('created_at', $tableColumns)) {
            $columns[] = 'created_at';
            $values[] = date('Y-m-d H:i:s');
            $placeholders[] = '?';
        }
        
        $sql = "INSERT INTO hospital_users (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $placeholders) . ")";
        
        // Insertar usuario
        $stmt = $pdo->prepare($sql);
        $stmt->execute($values);
        
        $userId = $pdo->lastInsertId();
        
        http_response_code(200);
        echo json_encode([
            'success' => true,
            'message' => 'Usuario registrado exitosamente',
            'user_id' => (int)$userId
        ], JSON_UNESCAPED_UNICODE);
        
    } catch(PDOException $e) {
        error_log("Error PDO en register.php: " . $e->getMessage());
        http_response_code(500);
        
        // Limpiar mensaje de error
        $errorMsg = $e->getMessage();
        if (strpos($errorMsg, 'SQLSTATE') !== false) {
            $parts = explode(':', $errorMsg, 3);
            if (count($parts) >= 3) {
                $errorMsg = trim($parts[2]);
            }
        }
        
        // Detectar errores comunes
        if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
            if (strpos($e->getMessage(), 'email') !== false) {
                $errorMsg = 'El email ya está registrado';
            } elseif (strpos($e->getMessage(), 'employee_id') !== false) {
                $errorMsg = 'El número de empleado ya está registrado';
            }
        }
        
        echo json_encode(['success' => false, 'message' => 'Error al registrar: ' . $errorMsg], JSON_UNESCAPED_UNICODE);
    } catch(Exception $e) {
        error_log("Error general en register.php: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Método no permitido'], JSON_UNESCAPED_UNICODE);
}
?>
