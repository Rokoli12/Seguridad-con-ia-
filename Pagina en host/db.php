
<?php
$host = "localhost";
$dbname = "u540136447_usuarios_db"; 
$user = "u540136447_admin_user";  
$pass = "EquipoAlpha12q";     
//Conexion de Bases de Datos en PHPMyadmin del Hosting
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Error de conexión: " . $e->getMessage());
}
?>