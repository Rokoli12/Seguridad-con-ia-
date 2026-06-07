<?php
include 'db.php';
header('Content-Type: application/json');

// Recibimos los datos del FormData enviado por el JS
$email    = $_POST['email'] ?? '';
$username = $_POST['username'] ?? '';
$password = $_POST['password'] ?? ''; // Ya viene en SHA-256 desde el JS
$role     = $_POST['role'] ?? 'Visitante';

if (!$email || !$username || !$password) {
    echo json_encode(["status" => "error", "message" => "Todos los campos son obligatorios."]);
    exit;
}

try {
    // 1. Verificar si el correo o el usuario ya existen
    $check = $pdo->prepare("SELECT id FROM usuarios_catalogo WHERE email = ? OR nombre = ?");
    $check->execute([$email, $username]);
    
    if ($check->rowCount() > 0) {
        echo json_encode(["status" => "error", "message" => "El correo o usuario ya está registrado."]);
    } else {
        // 2. Insertar el nuevo usuario
        // Nota: 'estado' = 1 significa ACTIVO
        $sql = "INSERT INTO usuarios_catalogo (email, nombre, password_hash, rol, estado, ultima_conexion) 
                VALUES (?, ?, ?, ?, 1, NOW())";
        $stmt = $pdo->prepare($sql);
        
        if ($stmt->execute([$email, $username, $password, $role])) {
            echo json_encode(["status" => "success", "message" => "¡Registro exitoso! Ya puedes iniciar sesión."]);
        } else {
            echo json_encode(["status" => "error", "message" => "No se pudo completar el registro."]);
        }
    }
} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => "Error de base de datos: " . $e->getMessage()]);
}
?>