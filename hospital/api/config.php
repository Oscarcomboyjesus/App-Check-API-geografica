<?php
// Configurar zona horaria de México
date_default_timezone_set('America/Mexico_City');

// Configuración de base de datos
define('DB_HOST', 'localhost');
define('DB_NAME', 'despacho_fo2');
define('DB_USER', 'despacho_fo2');
define('DB_PASS', 'Hospital2024!Secure');

// Configuración de JWT
define('JWT_SECRET', 'your-secret-key-change-this-in-production');
define('JWT_ALGORITHM', 'HS256');

// Headers CORS
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

// Manejar preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}
?>

