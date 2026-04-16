<?php
/**
 * API: Login
 * Método: POST
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once 'config.php';

// Función helper para respuestas JSON
function jsonResponse($success, $message, $data = null, $code = 200) {
    http_response_code($code);
    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Método no permitido. Use POST.', null, 405);
}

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
    
    $email = isset($data['email']) ? trim($data['email']) : '';
    $password = isset($data['password']) ? $data['password'] : '';
    
    if (empty($email) || empty($password)) {
        jsonResponse(false, 'Email y contraseña requeridos', null, 400);
    }
    
    // Verificar estructura de la tabla para construir query dinámica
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
    
    // Detectar columna de estado activo
    $activeColumn = null;
    $activeCondition = '';
    if (in_array('is_active', $tableColumns)) {
        $activeColumn = 'is_active';
        $activeCondition = ' AND is_active = 1';
    } elseif (in_array('activo', $tableColumns)) {
        $activeColumn = 'activo';
        $activeCondition = ' AND activo = 1';
    } elseif (in_array('status', $tableColumns)) {
        $activeColumn = 'status';
        $activeCondition = " AND status = 'active'";
    }
    
    // Construir SELECT
    $selectColumns = ['id', 'employee_id', 'name', 'last_name', 'email', $passwordColumn, 'role'];
    if ($activeColumn) {
        $selectColumns[] = $activeColumn;
    }
    
    $sql = "SELECT " . implode(', ', $selectColumns) . " FROM hospital_users WHERE email = ?" . $activeCondition;
    
    // Buscar usuario
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$email]);
    $user = $stmt->fetch();
    
    if (!$user) {
        jsonResponse(false, 'Usuario no encontrado o inactivo', null, 404);
    }
    
    // Verificar password
    $storedPassword = $user[$passwordColumn];
    if (!password_verify($password, $storedPassword)) {
        jsonResponse(false, 'Contraseña incorrecta', null, 401);
    }
    
    // Generar token único
    $token = bin2hex(random_bytes(32));
    
    // Actualizar token en la base de datos
    // Verificar si existe columna token
    if (in_array('token', $tableColumns)) {
        $updateStmt = $pdo->prepare("UPDATE hospital_users SET token = ? WHERE id = ?");
        $updateStmt->execute([$token, $user['id']]);
    }
    
    // Retornar datos en formato que espera la app Android
    // Incluir tanto formato en español como en inglés para compatibilidad
    $userData = [
        'id' => (int)$user['id'],
        'employee_id' => $user['employee_id'],
        'numero_empleado' => $user['employee_id'],
        'name' => $user['name'],
        'nombre' => $user['name'],
        'last_name' => $user['last_name'],
        'apellidos' => $user['last_name'],
        'email' => $user['email'],
        'role' => $user['role']
    ];
    
    // Retornar en formato compatible con la app Android
    http_response_code(200);
    echo json_encode([
        'success' => true,
        'message' => 'Login exitoso',
        'token' => $token,
        'user' => $userData,
        'data' => [
            'token' => $token,
            'user' => $userData
        ]
    ], JSON_UNESCAPED_UNICODE);
    exit;
    
} catch(PDOException $e) {
    error_log("Error PDO en login: " . $e->getMessage());
    error_log("Código de error: " . $e->getCode());
    jsonResponse(false, 'Error al iniciar sesión. Por favor, intente más tarde.', null, 500);
} catch(Exception $e) {
    error_log("Error general en login: " . $e->getMessage());
    jsonResponse(false, 'Error: ' . $e->getMessage(), null, 500);
}
?>
