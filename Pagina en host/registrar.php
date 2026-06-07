<?php
include 'db.php';

// Recibimos los datos del FormData de JS
$email    = $_POST['email'] ?? '';
$password = $_POST['password'] ?? ''; // Hash SHA-256 enviado desde JS
$nombre   = $_POST['nombre'] ?? '';
$rol      = $_POST['rol'] ?? '';

if (!empty($email) && !empty($password)) {
    try {
        // 1. VALIDACIÓN: Revisar si el email ya existe
        $checkEmail = $pdo->prepare("SELECT COUNT(*) FROM usuarios_catalogo WHERE email = ?");
        $checkEmail->execute([$email]);
        
        if ($checkEmail->fetchColumn() > 0) {
            // Si el conteo es mayor a 0, el correo ya está en la base de datos
            echo json_encode(["status" => "error", "message" => "¡Error! El correo '$email' ya está registrado."]);
        } else {
            // 2. REGISTRO: Si no existe, procedemos a insertar
            $stmt = $pdo->prepare("INSERT INTO usuarios_catalogo (email, password_hash, nombre, rol, estado) VALUES (?, ?, ?, ?, 1)");
            $stmt->execute([$email, $password, $nombre, $rol]);
            
            echo json_encode(["status" => "success", "message" => "Usuario registrado con éxito."]);
        }
    } catch (PDOException $e) {
        echo json_encode(["status" => "error", "message" => "Error en la base de datos: " . $e->getMessage()]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "Faltan datos obligatorios."]);
}
?>