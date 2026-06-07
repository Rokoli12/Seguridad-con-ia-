<?php
include 'db.php';
session_start();

// Solo el administrador puede eliminar
if (!isset($_SESSION['user_id']) || $_SESSION['rol'] !== 'Administrador') {
    echo json_encode(["status" => "error", "message" => "Acceso no autorizado"]);
    exit();
}

if (isset($_POST['id'])) {
    $id = $_POST['id'];

    try {
        // Preparamos la sentencia para evitar inyecciones SQL
        $stmt = $pdo->prepare("DELETE FROM usuarios_catalogo WHERE id = :id");
        $result = $stmt->execute(['id' => $id]);

        if ($result) {
            echo json_encode(["status" => "success", "message" => "Usuario eliminado"]);
        } else {
            echo json_encode(["status" => "error", "message" => "No se pudo eliminar el registro"]);
        }
    } catch (PDOException $e) {
        echo json_encode(["status" => "error", "message" => $e->getMessage()]);
    }
} else {
    echo json_encode(["status" => "error", "message" => "ID no recibido"]);
}
?>