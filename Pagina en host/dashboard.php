<?php
// Conexión a la base de datos de Hostinger
$conn = new mysqli("localhost", "u540136447_admin_user", "EquipoAlpha12q", "u540136447_usuarios_db");

if ($conn->connect_error) {
    die("Error de conexión: " . $conn->connect_error);
}

// --- 1. CONFIGURACIÓN Y FUNCIÓN AES (AÑADIDO) ---
$clave_secreta = "Proyecto_Universidad_Seguro_2026"; 
$metodo_encriptacion = "AES-256-CBC";
$iv = substr(hash('sha256', "Vector_Inicializacion_Secreto"), 0, 16);

function desencriptarAES($texto_encriptado, $metodo, $clave, $iv) {
    return openssl_decrypt($texto_encriptado, $metodo, $clave, 0, $iv);
}
// ------------------------------------------------

// Consulta para obtener los registros
$result = $conn->query("SELECT r.id_deteccion_software, t.nombre_tipo, r.cantidad, r.fecha, r.hora 
                        FROM registros_deteccion r 
                        JOIN tipos_entidad t ON r.id_tipo = t.id_tipo 
                        ORDER BY r.fecha DESC, r.hora DESC");
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Vigilancia - Cámara IA</title>
    <style>
        body { font-family: Arial, sans-serif; padding: 20px; background-color: #f4f4f9; }
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; }
        .btn-logout { padding: 8px 15px; background-color: #d9534f; color: white; text-decoration: none; border-radius: 4px; }
        table { width: 100%; border-collapse: collapse; background: white; box-shadow: 0 1px 3px rgba(0,0,0,0.2); }
        th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
        th { background-color: #333; color: white; }
    </style>
</head>
<body>
    <div class="header">
        <h2>Registros de Detección de la Raspberry Pi</h2>
        <a href="index.php" class="btn-logout">Cerrar Sesión</a>
    </div>
    
    <table>
        <tr>
            <th>Cámara</th>
            <th>Tipo de Entidad</th>
            <th>Cantidad</th>
            <th>Fecha</th>
            <th>Hora</th>
        </tr>
        <?php while($row = $result->fetch_assoc()): 
            
            // --- 2. DESENCRIPTAMOS EL ID DE LA CÁMARA (AÑADIDO) ---
            $id_desencriptado = desencriptarAES($row['id_deteccion_software'], $metodo_encriptacion, $clave_secreta, $iv);
            
            // Medida de seguridad: Si el dato en la base de datos NO está encriptado 
            // (por ejemplo, tus pruebas viejas), mostramos el texto original para que no salga en blanco.
            if ($id_desencriptado === false) {
                $id_desencriptado = $row['id_deteccion_software'];
            }
            // ------------------------------------------------------
        ?>
        <tr>
            <td><?= htmlspecialchars($id_desencriptado) ?></td>
            <td><?= htmlspecialchars(ucfirst($row['nombre_tipo'])) ?></td>
            <td><?= htmlspecialchars($row['cantidad']) ?></td>
            <td><?= htmlspecialchars($row['fecha']) ?></td>
            <td><?= htmlspecialchars($row['hora']) ?></td>
        </tr>
        <?php endwhile; ?>
    </table>
</body>
</html>