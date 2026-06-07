<?php
include 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Recibimos los datos enviados por el FormData de JavaScript
    $id = isset($_POST['id']) ? $_POST['id'] : null;
    $nuevoEstado = isset($_POST['estado']) ? $_POST['estado'] : null;

    if ($id !== null && $nuevoEstado !== null) {
        try {
            // Preparamos la consulta para actualizar el estado
            $sql = "UPDATE usuarios_catalogo SET estado = ? WHERE id = ?";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$nuevoEstado, $id]);
            
            // Enviamos respuesta de éxito al navegador.
            echo json_encode(["status" => "success", "message" => "Estado actualizado"]);
        } catch (PDOException $e) {
            echo json_encode(["status" => "error", "message" => "Error en la BD: " . $e->getMessage()]);
        }
    } else {
        echo json_encode(["status" => "error", "message" => "Datos incompletos"]);
    }
}
?>