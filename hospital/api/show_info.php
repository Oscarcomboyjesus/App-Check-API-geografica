<?php
header('Content-Type: text/html; charset=utf-8');
error_reporting(E_ALL);
ini_set('display_errors', 1);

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
    
    echo "<h1>Información de la Base de Datos</h1>";
    echo "<style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        table { border-collapse: collapse; width: 100%; margin: 20px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #4CAF50; color: white; }
        tr:nth-child(even) { background-color: #f2f2f2; }
        .section { margin: 30px 0; padding: 15px; background-color: #f9f9f9; border-left: 4px solid #4CAF50; }
        .error { color: red; }
        .success { color: green; }
    </style>";
    
    // 1. Estructura de hospital_attendance
    echo "<div class='section'>";
    echo "<h2>1. Estructura de la tabla hospital_attendance</h2>";
    $stmt = $pdo->query("SHOW COLUMNS FROM hospital_attendance");
    $columns = $stmt->fetchAll();
    echo "<table>";
    echo "<tr><th>Campo</th><th>Tipo</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    foreach ($columns as $col) {
        echo "<tr>";
        echo "<td><strong>" . htmlspecialchars($col['Field']) . "</strong></td>";
        echo "<td>" . htmlspecialchars($col['Type']) . "</td>";
        echo "<td>" . htmlspecialchars($col['Null']) . "</td>";
        echo "<td>" . htmlspecialchars($col['Key']) . "</td>";
        echo "<td>" . htmlspecialchars($col['Default'] ?? 'NULL') . "</td>";
        echo "<td>" . htmlspecialchars($col['Extra']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "</div>";
    
    // 2. Estructura de hospital_users
    echo "<div class='section'>";
    echo "<h2>2. Estructura de la tabla hospital_users</h2>";
    $stmt = $pdo->query("SHOW COLUMNS FROM hospital_users");
    $columns = $stmt->fetchAll();
    echo "<table>";
    echo "<tr><th>Campo</th><th>Tipo</th><th>Null</th><th>Key</th><th>Default</th><th>Extra</th></tr>";
    foreach ($columns as $col) {
        echo "<tr>";
        echo "<td><strong>" . htmlspecialchars($col['Field']) . "</strong></td>";
        echo "<td>" . htmlspecialchars($col['Type']) . "</td>";
        echo "<td>" . htmlspecialchars($col['Null']) . "</td>";
        echo "<td>" . htmlspecialchars($col['Key']) . "</td>";
        echo "<td>" . htmlspecialchars($col['Default'] ?? 'NULL') . "</td>";
        echo "<td>" . htmlspecialchars($col['Extra']) . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    echo "</div>";
    
    // 3. Usuarios con sus tokens
    echo "<div class='section'>";
    echo "<h2>3. Usuarios y sus tokens</h2>";
    
    // Primero verificar qué columnas existen
    $stmt = $pdo->query("SHOW COLUMNS FROM hospital_users");
    $userColumns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $hasIsActive = in_array('is_active', $userColumns);
    $hasActivo = in_array('activo', $userColumns);
    $hasStatus = in_array('status', $userColumns);
    $hasToken = in_array('token', $userColumns);
    
    // Construir query dinámicamente
    $selectFields = "id, employee_id, name, last_name, email, role";
    
    if ($hasIsActive) {
        $selectFields .= ", is_active as estado";
    } elseif ($hasActivo) {
        $selectFields .= ", activo as estado";
    } elseif ($hasStatus) {
        $selectFields .= ", status as estado";
    } else {
        $selectFields .= ", 'N/A' as estado";
    }
    
    if ($hasToken) {
        $selectFields .= ", CASE 
                             WHEN token IS NOT NULL AND token != '' THEN CONCAT(LEFT(token, 20), '...') 
                             ELSE 'SIN TOKEN'
                         END as token_preview";
    } else {
        $selectFields .= ", 'NO HAY COLUMNA TOKEN' as token_preview";
    }
    
    $stmt = $pdo->query("SELECT $selectFields FROM hospital_users ORDER BY id");
    try {
        $users = $stmt->fetchAll();
        echo "<table>";
        echo "<tr><th>ID</th><th>Número Empleado</th><th>Nombre</th><th>Apellidos</th><th>Email</th><th>Rol</th><th>Estado</th><th>Token (preview)</th></tr>";
        foreach ($users as $user) {
            echo "<tr>";
            echo "<td><strong>" . htmlspecialchars($user['id']) . "</strong></td>";
            echo "<td>" . htmlspecialchars($user['employee_id']) . "</td>";
            echo "<td>" . htmlspecialchars($user['name']) . "</td>";
            echo "<td>" . htmlspecialchars($user['last_name']) . "</td>";
            echo "<td>" . htmlspecialchars($user['email']) . "</td>";
            echo "<td>" . htmlspecialchars($user['role'] ?? 'N/A') . "</td>";
            echo "<td>" . htmlspecialchars($user['estado'] ?? 'N/A') . "</td>";
            echo "<td>" . htmlspecialchars($user['token_preview'] ?? 'N/A') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    } catch (PDOException $e) {
        echo "<p class='error'>Error al obtener usuarios: " . htmlspecialchars($e->getMessage()) . "</p>";
        echo "<p>Intentando consulta alternativa...</p>";
        // Consulta alternativa sin las columnas problemáticas
        try {
            $stmt = $pdo->query("SELECT id, employee_id, name, last_name, email, role, is_active FROM hospital_users ORDER BY id");
            $users = $stmt->fetchAll();
            echo "<table>";
            echo "<tr><th>ID</th><th>Número Empleado</th><th>Nombre</th><th>Apellidos</th><th>Email</th><th>Rol</th><th>Estado (is_active)</th></tr>";
            foreach ($users as $user) {
                echo "<tr>";
                echo "<td><strong>" . htmlspecialchars($user['id']) . "</strong></td>";
                echo "<td>" . htmlspecialchars($user['employee_id']) . "</td>";
                echo "<td>" . htmlspecialchars($user['name']) . "</td>";
                echo "<td>" . htmlspecialchars($user['last_name']) . "</td>";
                echo "<td>" . htmlspecialchars($user['email']) . "</td>";
                echo "<td>" . htmlspecialchars($user['role'] ?? 'N/A') . "</td>";
                echo "<td>" . ($user['is_active'] ? 'Activo' : 'Inactivo') . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        } catch (PDOException $e2) {
            echo "<p class='error'>Error en consulta alternativa: " . htmlspecialchars($e2->getMessage()) . "</p>";
        }
    }
    echo "</div>";
    
    // 4. Últimos registros de attendance
    echo "<div class='section'>";
    echo "<h2>4. Últimos 10 registros de hospital_attendance</h2>";
    $stmt = $pdo->query("SELECT ha.id, ha.user_id, u.name, u.last_name, ha.check_type, 
                         ha.latitude, ha.longitude, ha.timestamp, ha.is_valid, ha.accuracy
                         FROM hospital_attendance ha
                         LEFT JOIN hospital_users u ON ha.user_id = u.id
                         ORDER BY ha.id DESC
                         LIMIT 10");
    $records = $stmt->fetchAll();
    if (empty($records)) {
        echo "<p class='error'>No hay registros en hospital_attendance</p>";
    } else {
        echo "<table>";
        echo "<tr><th>ID</th><th>User ID</th><th>Usuario</th><th>Tipo</th><th>Latitud</th><th>Longitud</th><th>Fecha/Hora</th><th>Válido</th><th>Precisión</th></tr>";
        foreach ($records as $record) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($record['id']) . "</td>";
            echo "<td><strong>" . htmlspecialchars($record['user_id']) . "</strong></td>";
            echo "<td>" . htmlspecialchars($record['name'] . ' ' . $record['last_name']) . "</td>";
            echo "<td>" . htmlspecialchars($record['check_type']) . "</td>";
            echo "<td>" . htmlspecialchars($record['latitude']) . "</td>";
            echo "<td>" . htmlspecialchars($record['longitude']) . "</td>";
            echo "<td>" . htmlspecialchars($record['timestamp']) . "</td>";
            echo "<td>" . ($record['is_valid'] ? 'Sí' : 'No') . "</td>";
            echo "<td>" . htmlspecialchars($record['accuracy'] ?? 'N/A') . "</td>";
            echo "</tr>";
        }
        echo "</table>";
    }
    echo "</div>";
    
    // 5. Verificar foreign keys
    echo "<div class='section'>";
    echo "<h2>5. Verificación de Foreign Keys</h2>";
    try {
        $stmt = $pdo->query("SELECT 
            CONSTRAINT_NAME, 
            TABLE_NAME, 
            COLUMN_NAME, 
            REFERENCED_TABLE_NAME, 
            REFERENCED_COLUMN_NAME
            FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'hospital_attendance'
            AND REFERENCED_TABLE_NAME IS NOT NULL");
        $fks = $stmt->fetchAll();
        if (empty($fks)) {
            echo "<p>No se encontraron foreign keys definidas en hospital_attendance</p>";
        } else {
            echo "<table>";
            echo "<tr><th>Constraint</th><th>Tabla</th><th>Columna</th><th>Tabla Referenciada</th><th>Columna Referenciada</th></tr>";
            foreach ($fks as $fk) {
                echo "<tr>";
                echo "<td>" . htmlspecialchars($fk['CONSTRAINT_NAME']) . "</td>";
                echo "<td>" . htmlspecialchars($fk['TABLE_NAME']) . "</td>";
                echo "<td>" . htmlspecialchars($fk['COLUMN_NAME']) . "</td>";
                echo "<td>" . htmlspecialchars($fk['REFERENCED_TABLE_NAME']) . "</td>";
                echo "<td>" . htmlspecialchars($fk['REFERENCED_COLUMN_NAME']) . "</td>";
                echo "</tr>";
            }
            echo "</table>";
        }
    } catch (PDOException $e) {
        echo "<p class='error'>Error al verificar foreign keys: " . htmlspecialchars($e->getMessage()) . "</p>";
    }
    echo "</div>";
    
    // 6. Test de INSERT directo
    echo "<div class='section'>";
    echo "<h2>6. Test de INSERT (simulado)</h2>";
    try {
        // Obtener un usuario válido
        $stmt = $pdo->query("SELECT id FROM hospital_users LIMIT 1");
        $testUser = $stmt->fetch();
        
        if ($testUser) {
            $testUserId = $testUser['id'];
            echo "<p>Intentando INSERT con user_id = <strong>$testUserId</strong></p>";
            
            $testSql = "INSERT INTO hospital_attendance (user_id, check_type, latitude, longitude, timestamp, is_valid) VALUES (?, ?, ?, ?, ?, ?)";
            $testValues = [$testUserId, 'IN', 19.3600, -99.3500, date('Y-m-d H:i:s'), 1];
            
            echo "<p><strong>SQL:</strong> " . htmlspecialchars($testSql) . "</p>";
            echo "<p><strong>Valores:</strong> " . htmlspecialchars(json_encode($testValues, JSON_UNESCAPED_UNICODE)) . "</p>";
            
            $stmt = $pdo->prepare($testSql);
            $result = $stmt->execute($testValues);
            
            if ($result) {
                $insertId = $pdo->lastInsertId();
                echo "<p class='success'>✓ INSERT exitoso! ID insertado: <strong>$insertId</strong></p>";
                
                // Eliminar el registro de prueba
                $pdo->exec("DELETE FROM hospital_attendance WHERE id = $insertId");
                echo "<p>Registro de prueba eliminado.</p>";
            } else {
                echo "<p class='error'>✗ INSERT falló (execute retornó false)</p>";
            }
        } else {
            echo "<p class='error'>No hay usuarios en la base de datos para probar</p>";
        }
    } catch (PDOException $e) {
        echo "<p class='error'>✗ Error en INSERT de prueba:</p>";
        echo "<pre>" . htmlspecialchars($e->getMessage()) . "\n";
        if (isset($e->errorInfo)) {
            echo "Error Info: " . print_r($e->errorInfo, true) . "</pre>";
        }
    }
    echo "</div>";
    
    echo "<hr>";
    echo "<p><small>Generado el " . date('Y-m-d H:i:s') . "</small></p>";
    
} catch (PDOException $e) {
    echo "<h1 class='error'>Error de conexión</h1>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
} catch (Exception $e) {
    echo "<h1 class='error'>Error</h1>";
    echo "<p>" . htmlspecialchars($e->getMessage()) . "</p>";
}

