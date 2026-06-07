<?php
$host = "localhost";
$user = "u540136447_admin_user";
$pass = "EquipoAlpha12q"; 
$db = "u540136447_usuarios_db";

// --- CONFIGURACIÓN AES-256-CBC ---
$clave_secreta = "Proyecto_Universidad_Seguro_2026"; 
$metodo_encriptacion = "AES-256-CBC";
$iv = substr(hash('sha256', "Vector_Inicializacion_Secreto"), 0, 16);

function encriptarAES($texto_encriptado, $metodo, $clave, $iv) {
    return openssl_encrypt($texto_encriptado, $metodo, $clave, 0, $iv);
}
// ---------------------------------

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) die("Error de conexión");

$data = json_decode(file_get_contents("php://input"), true);

if(!empty($data)) {
    $stmt = $conn->prepare("INSERT INTO registros_deteccion (id_deteccion_software, id_tipo, cantidad, fecha, hora) VALUES (?, ?, ?, ?, ?)");
    
    foreach($data as $row) {
        // ENCRIPTAMOS EL IDENTIFICADOR ANTES DE GUARDARLO
        $id_encriptado = encriptarAES($row['id_deteccion_software'], $metodo_encriptacion, $clave_secreta, $iv);
        
        $stmt->bind_param("siiss", $id_encriptado, $row['id_tipo'], $row['cantidad'], $row['fecha'], $row['hora']);
        $stmt->execute();
    }
    echo json_encode(["status" => "success", "mensaje" => "Datos encriptados y guardados"]);
} else {
    echo json_encode(["status" => "error", "mensaje" => "No se recibieron datos"]);
}
$conn->close();
?>