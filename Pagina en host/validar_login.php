<?php
// Incluimos la conexión a la base de datos
include 'db.php';

// Iniciamos la sesión antes de cualquier salida de texto
session_start();

// Establecemos el encabezado para responder en formato JSON (ideal para AJAX/Fetch)
header('Content-Type: application/json');

// Obtenemos los datos del formulario (usando el operador de fusión de nulidad para evitar errores)
$username = $_POST['username'] ?? '';
$password_input = $_POST['password'] ?? '';

if (!empty($username) && !empty($password_input)) {
    try {
        // Consultamos el usuario en la tabla usuarios_catalogo
        // Filtramos por estado = 1 para asegurar que el usuario esté activo
        $stmt = $pdo->prepare("SELECT id, nombre, password_hash, rol FROM usuarios_catalogo WHERE nombre = ? AND estado = 1 LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Verificamos si el usuario existe y si la contraseña coincide
        // Nota: Se asume que la contraseña ya viene hasheada desde el cliente o se compara directamente
        if ($user && $password_input === $user['password_hash']) {
            
            // --- VARIABLES DE SESIÓN ---
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['nombre']  = $user['nombre']; // Ahora guardamos el nombre real
            $_SESSION['rol']     = $user['rol'];    // Guardamos el rol (Administrador/Visitante)
            
            // Respuesta de éxito
            echo json_encode([
                "status" => "success", 
                "role"   => $user['rol'],
                "nombre" => $user['nombre']
            ]);
            
        } else {
            // Respuesta si las credenciales fallan
            echo json_encode([
                "status"  => "error", 
                "message" => "Usuario o contraseña incorrectos."
            ]);
        }
    } catch (PDOException $e) {
        // Respuesta en caso de error técnico en la base de datos
        echo json_encode([
            "status"  => "error", 
            "message" => "Error en el servidor de base de datos."
        ]);
    }
} else {
    // Respuesta si los campos llegan vacíos
    echo json_encode([
        "status"  => "error", 
        "message" => "Por favor, completa todos los campos."
    ]);
}
?>