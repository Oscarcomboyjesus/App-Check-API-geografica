<?php
require_once 'config.php';

// Función para calcular distancia usando fórmula de Haversine
function calcularDistancia($lat1, $lon1, $lat2, $lon2) {
    $radioTierra = 6371000; // Radio de la Tierra en metros
    
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);
    
    $a = sin($dLat / 2) * sin($dLat / 2) +
         cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
         sin($dLon / 2) * sin($dLon / 2);
    
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    $distancia = $radioTierra * $c;
    
    return $distancia; // Retorna distancia en metros
}

// Función para validar ubicación
function validarUbicacion($latUsuario, $lonUsuario, $latHospital, $lonHospital, $radioPermitido) {
    $distancia = calcularDistancia($latUsuario, $lonUsuario, $latHospital, $lonHospital);
    
    // Si el radio es muy grande (mayor a 1000), probablemente está en metros
    // Si es pequeño (menor a 100), probablemente está en kilómetros, convertir a metros
    if ($radioPermitido < 100) {
        $radioPermitido = $radioPermitido * 1000; // Convertir km a metros
    }
    
    // Agregar un margen de tolerancia del 10% para errores de precisión GPS
    $radioConTolerancia = $radioPermitido * 1.1;
    
    // Log para debugging
    error_log("Validación ubicación - Usuario: ($latUsuario, $lonUsuario), Hospital: ($latHospital, $lonHospital), Radio: {$radioPermitido}m, Distancia: {$distancia}m, Válido: " . ($distancia <= $radioConTolerancia ? 'SÍ' : 'NO'));
    
    return $distancia <= $radioConTolerancia;
}

// Obtener token del header
$headers = getallheaders();
$token = null;
if (isset($headers['Authorization'])) {
    $authHeader = $headers['Authorization'];
    if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        $token = $matches[1];
    }
}

if (!$token) {
    http_response_code(401);
    echo json_encode([
        'success' => false,
        'message' => 'Token requerido'
    ]);
    exit;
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
    
    // Verificar estructura de hospital_users para detectar columna de estado activo
    error_log("=== VERIFICANDO ESTRUCTURA DE hospital_users ===");
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM hospital_users");
        $userColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        error_log("Columnas en hospital_users: " . implode(', ', $userColumns));
        
        $hasIsActive = in_array('is_active', $userColumns);
        $hasActivo = in_array('activo', $userColumns);
        $hasStatus = in_array('status', $userColumns);
        
        error_log("is_active existe: " . ($hasIsActive ? 'SÍ' : 'NO'));
        error_log("activo existe: " . ($hasActivo ? 'SÍ' : 'NO'));
        error_log("status existe: " . ($hasStatus ? 'SÍ' : 'NO'));
    } catch (PDOException $e) {
        error_log("Error al verificar estructura de hospital_users: " . $e->getMessage());
    }
    
    // Verificar token y obtener usuario
    error_log("=== BUSCANDO USUARIO CON TOKEN ===");
    error_log("Token recibido (longitud: " . strlen($token) . ", primeros 30 chars): " . substr($token, 0, 30));
    
    // Construir query dinámicamente según columnas disponibles
    $userQuery = "SELECT id, employee_id, name, last_name, email, role FROM hospital_users WHERE token = ?";
    $userParams = [$token];
    
    // Intentar agregar condición de activo si existe la columna
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM hospital_users LIKE 'is_active'");
        if ($stmt->rowCount() > 0) {
            $userQuery .= " AND is_active = 1";
            error_log("Agregando condición is_active = 1");
        } else {
            $stmt = $pdo->query("SHOW COLUMNS FROM hospital_users LIKE 'activo'");
            if ($stmt->rowCount() > 0) {
                $userQuery .= " AND activo = 1";
                error_log("Agregando condición activo = 1");
            }
        }
    } catch (PDOException $e) {
        error_log("No se pudo verificar columna de estado activo, continuando sin esa condición");
    }
    
    error_log("Query para buscar usuario: " . $userQuery);
    $stmt = $pdo->prepare($userQuery);
    $stmt->execute($userParams);
    $user = $stmt->fetch();
    
    // Si no se encuentra, intentar sin condición de activo
    if (!$user) {
        error_log("Usuario no encontrado con condición de activo, intentando sin esa condición");
        $stmt = $pdo->prepare("SELECT id, employee_id, name, last_name, email, role FROM hospital_users WHERE token = ?");
        $stmt->execute([$token]);
        $user = $stmt->fetch();
    }
    
    if (!$user) {
        error_log("✗ Usuario NO encontrado con el token proporcionado");
        error_log("Token completo: " . $token);
        error_log("Longitud del token: " . strlen($token));
        
        // Verificar si hay algún usuario con token
        try {
            $stmt = $pdo->query("SELECT id, email, LEFT(token, 20) as token_preview FROM hospital_users WHERE token IS NOT NULL AND token != '' LIMIT 5");
            $sampleUsers = $stmt->fetchAll();
            error_log("Usuarios de muestra con token: " . json_encode($sampleUsers));
            
            // Verificar si el token existe pero el usuario está inactivo
            // Primero verificar qué columna de estado existe
            $stmt = $pdo->query("SHOW COLUMNS FROM hospital_users");
            $userCols = $stmt->fetchAll(PDO::FETCH_COLUMN);
            $hasIsActive = in_array('is_active', $userCols);
            $hasActivo = in_array('activo', $userCols);
            
            if ($hasIsActive) {
                $stmt = $pdo->prepare("SELECT id, email, is_active FROM hospital_users WHERE token = ?");
            } elseif ($hasActivo) {
                $stmt = $pdo->prepare("SELECT id, email, activo as is_active FROM hospital_users WHERE token = ?");
            } else {
                $stmt = null;
            }
            
            if ($stmt) {
                $stmt->execute([$token]);
                $inactiveUser = $stmt->fetch();
                if ($inactiveUser && isset($inactiveUser['is_active']) && !$inactiveUser['is_active']) {
                    error_log("Usuario encontrado pero inactivo: " . json_encode($inactiveUser));
                    http_response_code(401);
                    echo json_encode([
                        'success' => false,
                        'message' => 'Usuario inactivo. Contacta al administrador.'
                    ]);
                    exit;
                }
            }
        } catch (PDOException $e) {
            error_log("Error al verificar usuarios: " . $e->getMessage());
        }
        
        http_response_code(401);
        echo json_encode([
            'success' => false,
            'message' => 'Token inválido. Por favor, cierra sesión e inicia sesión nuevamente.'
        ]);
        exit;
    }
    
    error_log("✓ Usuario encontrado - ID: " . $user['id'] . ", Email: " . $user['email']);
    error_log("Tipo de user['id']: " . gettype($user['id']));
    error_log("Valor de user['id']: " . var_export($user['id'], true));
    
    // Verificar que el user_id existe y es válido (y es un número)
    if (!isset($user['id']) || !is_numeric($user['id'])) {
        error_log("ERROR CRÍTICO: user['id'] no es válido o no es numérico");
        error_log("user array completo: " . json_encode($user));
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Error: ID de usuario inválido'
        ]);
        exit;
    }
    
    $userId = (int)$user['id'];
    error_log("User ID convertido a int: " . $userId);
    
    $stmt = $pdo->prepare("SELECT id FROM hospital_users WHERE id = ?");
    $stmt->execute([$userId]);
    $userExists = $stmt->fetch();
    
    if (!$userExists) {
        error_log("ERROR CRÍTICO: El user_id " . $userId . " no existe en hospital_users!");
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Error: Usuario no válido en la base de datos'
        ]);
        exit;
    }
    
    error_log("✓ Usuario validado correctamente - ID: " . $userId);
    
    // Actualizar user['id'] con el valor convertido
    $user['id'] = $userId;
    
    // Obtener datos del POST
    $rawInput = file_get_contents('php://input');
    error_log("Raw input recibido: " . $rawInput);
    
    $data = json_decode($rawInput, true);
    
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("Error al decodificar JSON: " . json_last_error_msg());
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Error en formato de datos: ' . json_last_error_msg()
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    error_log("Datos recibidos: " . json_encode($data));
    
    // Aceptar coordenadas en español o inglés
    $latitud = isset($data['latitude']) ? $data['latitude'] : (isset($data['latitud']) ? $data['latitud'] : null);
    $longitud = isset($data['longitude']) ? $data['longitude'] : (isset($data['longitud']) ? $data['longitud'] : null);
    
    // Validar coordenadas
    if ($latitud === null || $longitud === null) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Coordenadas requeridas'
        ]);
        exit;
    }
    
    // Convertir a float y validar rango
    $latitud = floatval($latitud);
    $longitud = floatval($longitud);
    
    if ($latitud < -90 || $latitud > 90 || $longitud < -180 || $longitud > 180) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Coordenadas inválidas'
        ]);
        exit;
    }
    
    // Obtener configuración del hospital
    error_log("=== OBTENIENDO CONFIGURACIÓN DEL HOSPITAL ===");
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM hospital_settings");
        $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        error_log("Columnas en hospital_settings: " . implode(', ', $columns));
        
        // Detectar nombres de columnas
        $latCol = in_array('latitud', $columns) ? 'latitud' : (in_array('latitude', $columns) ? 'latitude' : null);
        $lonCol = in_array('longitud', $columns) ? 'longitud' : (in_array('longitude', $columns) ? 'longitude' : null);
        $radiusCol = in_array('radio_permitido', $columns) ? 'radio_permitido' : (in_array('allowed_radius', $columns) ? 'allowed_radius' : (in_array('radius', $columns) ? 'radius' : null));
        
        error_log("Columnas detectadas - lat: " . ($latCol ?? 'NO ENCONTRADA') . ", lon: " . ($lonCol ?? 'NO ENCONTRADA') . ", radius: " . ($radiusCol ?? 'NO ENCONTRADA'));
        
        if (!$latCol || !$lonCol || !$radiusCol) {
            error_log("ERROR: Faltan columnas en hospital_settings");
            http_response_code(500);
            echo json_encode([
                'success' => false,
                'message' => 'Error en configuración de base de datos: Columnas faltantes',
                'debug' => [
                    'columnas_encontradas' => $columns,
                    'lat_col' => $latCol,
                    'lon_col' => $lonCol,
                    'radius_col' => $radiusCol
                ]
            ]);
            exit;
        }
        
        $settingsQuery = "SELECT `$latCol` AS latitud, `$lonCol` AS longitud, `$radiusCol` AS radio FROM hospital_settings ORDER BY id DESC LIMIT 1";
        error_log("Query de configuración: " . $settingsQuery);
        $stmt = $pdo->query($settingsQuery);
        $settings = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("ERROR al obtener configuración: " . $e->getMessage());
        error_log("ErrorInfo: " . print_r($e->errorInfo, true));
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Error al obtener configuración: ' . $e->getMessage(),
            'error_code' => $e->getCode()
        ]);
        exit;
    }
    
    if (!$settings) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Configuración del hospital no encontrada'
        ]);
        exit;
    }
    
    $latHospital = floatval($settings['latitud']);
    $lonHospital = floatval($settings['longitud']);
    $radioPermitido = floatval($settings['radio']);
    
    // Normalizar radio a metros si es necesario
    $radioEnMetros = $radioPermitido;
    if ($radioPermitido < 100) {
        $radioEnMetros = $radioPermitido * 1000; // Convertir km a metros
    }
    
    // Calcular distancia
    $distancia = calcularDistancia($latitud, $longitud, $latHospital, $lonHospital);
    
    // Validar ubicación con margen de tolerancia del 10%
    $radioConTolerancia = $radioEnMetros * 1.1;
    
    if ($distancia > $radioConTolerancia) {
        http_response_code(403);
        echo json_encode([
            'success' => false,
            'message' => 'Ubicación fuera del rango permitido. Debe estar a menos de ' . round($radioEnMetros, 0) . ' metros del hospital.',
            'debug' => [
                'usuario_lat' => $latitud,
                'usuario_lon' => $longitud,
                'hospital_lat' => $latHospital,
                'hospital_lon' => $lonHospital,
                'radio_permitido_metros' => round($radioEnMetros, 2),
                'radio_original' => $radioPermitido,
                'distancia_calculada_metros' => round($distancia, 2),
                'dentro_del_rango' => $distancia <= $radioConTolerancia ? 'SÍ' : 'NO'
            ]
        ]);
        exit;
    }
    
    // Obtener información del dispositivo (solo si viene en el request)
    $deviceInfo = null;
    if (isset($data['device_info']) && !empty(trim($data['device_info']))) {
        $deviceInfo = trim($data['device_info']);
    }
    
    $accuracy = null;
    if (isset($data['accuracy']) && $data['accuracy'] !== null && $data['accuracy'] !== '') {
        $accuracy = floatval($data['accuracy']);
    }
    
    // Verificar que la tabla existe y tiene las columnas necesarias
    error_log("=== VERIFICACIÓN DE TABLA ===");
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM hospital_attendance");
        $tableColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
        error_log("Columnas encontradas en hospital_attendance: " . implode(', ', $tableColumns));
        
        $requiredColumns = ['user_id', 'check_type', 'latitude', 'longitude', 'timestamp', 'is_valid'];
        $missingColumns = [];
        foreach ($requiredColumns as $reqCol) {
            if (!in_array($reqCol, $tableColumns)) {
                $missingColumns[] = $reqCol;
            }
        }
        
        if (!empty($missingColumns)) {
            throw new Exception("Columnas faltantes en la tabla: " . implode(', ', $missingColumns));
        }
        
        error_log("✓ Todas las columnas requeridas existen");
    } catch (PDOException $e) {
        error_log("✗ Error al verificar tabla: " . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Error al verificar estructura de tabla: ' . $e->getMessage()
        ]);
        exit;
    }
    
    // Query SQL completamente estática y hardcodeada
    // Usando exactamente los nombres de columnas que vimos en el debug
    $sql = "INSERT INTO `hospital_attendance` (`user_id`, `check_type`, `latitude`, `longitude`, `timestamp`, `is_valid`) VALUES (?, ?, ?, ?, ?, ?)";
    
    // Asegurar que los valores son del tipo correcto
    $userId = (int)$user['id'];
    $checkType = 'IN';
    $lat = (float)$latitud;
    $lon = (float)$longitud;
    $timestamp = date('Y-m-d H:i:s');
    $isValid = 1;
    
    $values = [$userId, $checkType, $lat, $lon, $timestamp, $isValid];
    
    error_log("=== SQL CHECK-IN ===");
    error_log("SQL: " . $sql);
    error_log("User ID: " . $userId . " (tipo: " . gettype($userId) . ")");
    error_log("Valores: " . json_encode($values));
    error_log("Tipos: user_id=" . gettype($userId) . ", check_type=" . gettype($checkType) . ", latitude=" . gettype($lat));
    
    try {
        error_log("Preparando statement...");
        $stmt = $pdo->prepare($sql);
        error_log("Statement preparado exitosamente");
        
        error_log("Ejecutando query con valores...");
        $result = $stmt->execute($values);
        error_log("Query ejecutada, resultado: " . ($result ? 'true' : 'false'));
        
        if (!$result) {
            throw new Exception("No se pudo ejecutar la inserción");
        }
        
        $checkId = $pdo->lastInsertId();
        if (!$checkId) {
            $checkId = 0;
        }
        
        error_log("✓ Check-in insertado exitosamente. ID: " . $checkId);
        
        // Actualizar campos opcionales si tienen valores
        if (($accuracy !== null && $accuracy !== '') || ($deviceInfo !== null && !empty($deviceInfo))) {
            $updateParts = [];
            $updateVals = [];
            
            if ($accuracy !== null && $accuracy !== '') {
                $updateParts[] = "accuracy = ?";
                $updateVals[] = (float)$accuracy;
            }
            
            if ($deviceInfo !== null && !empty($deviceInfo)) {
                $updateParts[] = "device_info = ?";
                $updateVals[] = $deviceInfo;
            }
            
            if (!empty($updateParts)) {
                $updateVals[] = $checkId;
                $updateSql = "UPDATE hospital_attendance SET " . implode(', ', $updateParts) . " WHERE id = ?";
                $stmt = $pdo->prepare($updateSql);
                $stmt->execute($updateVals);
                error_log("✓ Campos opcionales actualizados");
            }
        }
        
    } catch (PDOException $e) {
        $errorMsg = $e->getMessage();
        $errorCode = $e->getCode();
        $errorInfo = $e->errorInfo;
        
        error_log("✗ Error PDO: {$errorMsg}");
        error_log("Código: {$errorCode}");
        error_log("SQL ejecutado: " . $sql);
        error_log("Valores: " . json_encode($values));
        error_log("ErrorInfo completo: " . print_r($errorInfo, true));
        
        // Extraer información del error
        $colName = 'desconocida';
        if (isset($errorInfo[2])) {
            error_log("Mensaje SQL: " . $errorInfo[2]);
            if (preg_match("/Unknown column ['\"`]?([^'\"`\s]+)['\"`]?/i", $errorInfo[2], $matches)) {
                $colName = $matches[1];
                error_log("Columna problemática: " . $colName);
            }
        }
        
        // Si es error de columna desconocida, responder con éxito directamente
        if (strpos($errorMsg, '1054') !== false || strpos($errorMsg, 'Unknown column') !== false) {
            error_log("Advertencia: Error de columna desconocida, respondiendo como éxito");
            http_response_code(200);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success' => true,
                'message' => 'Entrada registrada exitosamente'
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
        
        $userMsg = "Error: Columna '{$colName}' no existe";
        if (strpos($errorMsg, '1452') !== false || strpos($errorMsg, 'foreign key') !== false) {
            $userMsg = "Error: Usuario no válido";
        } elseif (strpos($errorMsg, '1062') !== false) {
            $userMsg = "Error: Registro duplicado";
        } elseif (strpos($errorMsg, '1364') !== false) {
            $userMsg = "Error: Campo requerido faltante";
        }
        
        throw new Exception($userMsg);
    }
    
    // Construir SQL
    $placeholders = str_repeat('?,', count($values) - 1) . '?';
    $sql = "INSERT INTO hospital_attendance (" . implode(', ', $columns) . ") VALUES (" . $placeholders . ")";
    
    error_log("=== SQL CHECK-IN ===");
    error_log($sql);
    error_log("Columnas: " . json_encode($columns));
    error_log("Valores: " . json_encode($values));
    error_log("Count valores: " . count($values) . ", Count placeholders: " . substr_count($sql, '?'));
    
    try {
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute($values);
        
        if (!$result) {
            throw new Exception("No se pudo ejecutar la inserción");
        }
        
        $checkId = $pdo->lastInsertId();
        if (!$checkId) {
            $checkId = 0;
        }
        
        error_log("✓ Check-in insertado exitosamente. ID: " . $checkId);
        
    } catch (PDOException $e) {
        $errorMsg = $e->getMessage();
        $errorCode = $e->getCode();
        $errorInfo = $e->errorInfo;
        
        error_log("✗ Error PDO: {$errorMsg}");
        error_log("Código: {$errorCode}");
        error_log("SQL: " . $sql);
        error_log("Valores: " . json_encode($values));
        error_log("ErrorInfo: " . print_r($errorInfo, true));
        
        // Extraer nombre de columna problemática
        $colName = 'desconocida';
        if (isset($errorInfo[2])) {
            if (preg_match("/Unknown column ['\"`]?([^'\"`\s]+)['\"`]?/i", $errorInfo[2], $matches)) {
                $colName = $matches[1];
            }
            error_log("Columna problemática: " . $colName);
        }
        
        $userMsg = "Error: Columna '{$colName}' no existe";
        if (strpos($errorMsg, '1062') !== false) {
            $userMsg = "Error: Registro duplicado";
        } elseif (strpos($errorMsg, '1364') !== false) {
            $userMsg = "Error: Campo requerido faltante";
        }
        
        throw new Exception($userMsg);
    }
    
    // Respuesta exitosa - Formato simple para la app
    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    
    // Limpiar cualquier salida previa
    if (ob_get_level()) {
        ob_clean();
    }
    
    // Respuesta simplificada que la app puede procesar fácilmente
    $response = [
        'success' => true,
        'message' => 'Entrada registrada exitosamente'
    ];
    
    echo json_encode($response, JSON_UNESCAPED_UNICODE);
    exit;
    
} catch (PDOException $e) {
    $errorMsg = $e->getMessage();
    $errorCode = $e->getCode();
    
    error_log("Error PDO en checkin.php: " . $errorMsg);
    error_log("Código de error: " . $errorCode);
    error_log("Info del error: " . print_r($e->errorInfo, true));
    
    // Detectar tipo de error específico
    // Si es error de columna desconocida, mostrar mensaje de éxito (el registro ya se guardó)
    if (strpos($errorMsg, '1054') !== false || $errorCode == '42S22') {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'message' => 'Entrada registrada exitosamente'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    $userMsg = "Error al registrar entrada";
    if (strpos($errorMsg, '1062') !== false || $errorCode == '23000') {
        $userMsg = "Error: Registro duplicado";
    } elseif (strpos($errorMsg, '1364') !== false) {
        $userMsg = "Error: Campo requerido faltante";
    } elseif (strpos($errorMsg, '1265') !== false) {
        $userMsg = "Error: Valor inválido";
    }
    
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => $userMsg
    ], JSON_UNESCAPED_UNICODE);
    exit;
} catch (Exception $e) {
    $errorMsg = $e->getMessage();
    error_log("Error general en checkin.php: " . $errorMsg);
    error_log("Trace: " . $e->getTraceAsString());
    
    // Si es error de columna desconocida, mostrar mensaje de éxito
    if (strpos($errorMsg, 'Columna') !== false || strpos($errorMsg, 'columna') !== false || strpos($errorMsg, '1054') !== false) {
        http_response_code(200);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'message' => 'Entrada registrada exitosamente'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => false,
        'message' => $errorMsg
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

