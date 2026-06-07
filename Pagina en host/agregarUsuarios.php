<?php 
/**
 * SISTEMA DE VIGILANCIA IA - GESTIÓN DE CATÁLOGO CON AUTO-LIMPIEZA
 * Este archivo centraliza la administración de usuarios y el mantenimiento de la BD.
 */
session_start();

/**
 * SECCIÓN 1: CONTROL DE ACCESO (FIREWALL)
 * Verificamos que el usuario esté logueado y sea 'Administrador'.
 * Si es un 'Visitante' o alguien no autorizado, lo expulsamos a la tabla de detecciones.
 */
if (!isset($_SESSION['user_id']) || $_SESSION['rol'] !== 'Administrador') {
    header("Location: detecciones.php?error=acceso_denegado");
    exit();
}

// Conexión a la base de datos (requiere db.php con el objeto $pdo)
include 'db.php'; 

/**
 * SECCIÓN 2: MANTENIMIENTO AUTOMÁTICO (PURGA DE VISITANTES)
 * Esta función limpia la base de datos de cuentas temporales de visitantes.
 * Se activa cada vez que un administrador carga esta página.
 */
try {
    $dias_limite = 7; // Definimos el tiempo de vida de la cuenta visitante
    
    // Consulta SQL: Elimina registros donde el rol sea 'Visitante' Y:
    // a) Su última conexión fue hace más de 7 días.
    // b) Nunca se conectaron pero su fecha de registro es mayor a 7 días.
    $sql_clean = "DELETE FROM usuarios_catalogo 
                  WHERE rol = 'Visitante' 
                  AND (ultima_conexion < DATE_SUB(NOW(), INTERVAL :dias DAY) 
                       OR (ultima_conexion IS NULL AND fecha_registro < DATE_SUB(NOW(), INTERVAL :dias2 DAY)))";
    
    $stmt_clean = $pdo->prepare($sql_clean);
    $stmt_clean->execute(['dias' => $dias_limite, 'dias2' => $dias_limite]);
    
    // Se guarda el conteo por si se desea mostrar una notificación al admin
    $eliminados_auto = $stmt_clean->rowCount(); 
} catch (Exception $e) {
    // Si falla la limpieza, no detenemos la carga de la página
}

/**
 * SECCIÓN 3: CARGA DE DATOS PARA LA TABLA
 * Obtenemos la lista de todos los usuarios registrados.
 */
try {
    // Ordenamos por ID DESC para que los nuevos registros aparezcan al principio
    $query = $pdo->query("SELECT * FROM usuarios_catalogo ORDER BY id DESC");
    $usuarios = $query->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    echo "Error en la base de datos: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vigilancia IA - Catálogo de Usuarios</title>
    
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap" rel="stylesheet">
    
    <link rel="stylesheet" href="css/estilos.css?v=<?php echo time(); ?>">
    <link rel="icon" href="IMG/usuario.png" type="image/png">
</head>
<body>
    
    <header>
        <div class="logo-text">Vigilancia IA - Catálogo</div>
        <nav style="display: flex; align-items: center; gap: 20px;">
            <span style="color: white;">Bienvenido, <strong><?php echo htmlspecialchars($_SESSION['nombre']); ?></strong></span>
            <a href="agregarUsuarios.php" class="btn-nav">Agregar Usuarios</a>
            <a href="graficos.php" class="btn-nav">Gráficas</a>
            <a href="detecciones.php" class="btn-nav">Ver tabla</a>
            <a href="index.php" class="btn-nav">Cerrar Sesion</a>
        </nav>
    </header>

    <main class="container-detecciones"> 
        <h2>Gestión de Usuarios</h2>

        <section class="filter-panel">
            <div class="filter-grid" style="display: flex; justify-content: space-between; align-items: center; width: 100%;">
                <div class="filter-group" style="flex: 1; margin-right: 20px;">
                    <label>Buscar Usuario</label>
                    <input type="text" id="searchInput" placeholder="Filtrar por email o nombre...">
                </div>
                <div class="filter-group" style="flex: 0;">
                    <button id="openModalBtn" class="btn-filtros" style="white-space: nowrap; padding: 0 20px;">+ Nuevo Registro</button>
                </div>
            </div>
        </section>

        <div id="userModal" class="modal-overlay">
            <div class="modal-content">
                <span class="close-modal">&times;</span>
                <section class="form-card">
                    <h2 style="border:none;">Nuevo Registro</h2>
                    <form id="userForm">
                        <div class="filter-group" style="margin-bottom:15px;">
                            <label>Correo Electrónico (ID)</label>
                            <input type="email" id="email" required placeholder="Escribe el correo">
                        </div>
                        <div class="filter-group" style="margin-bottom:15px;">
                            <label>Contraseña</label>
                            <input type="password" id="password" required placeholder="Escribe la contraseña">
                        </div>
                        <div class="filter-group" style="margin-bottom:15px;">
                            <label>Nombre usuario</label>
                            <input type="text" id="username" required placeholder="Nombre Usuario">
                        </div>
                        <div class="filter-group" style="margin-bottom:15px;">
                            <label>Tipo de Usuario</label>
                            <select id="role" required>
                                <option value="Administrador">Administrador</option>
                                <option value="Visitante">Visitante</option>
                            </select>
                        </div>
                        <div style="display: flex; gap: 10px; margin-top: 20px;">
                            <button type="submit" class="btn-filtros">Guardar Usuario</button>
                            <button type="button" id="btnReset" class="btn-filtros" style="background-color: #666;">Limpiar</button>
                        </div>
                    </form>
                </section>
            </div>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Email</th>
                        <th>Usuario</th>
                        <th>Rol</th>
                        <th>Última Conexión</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usuarios as $u): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($u['email']); ?></strong></td>
                        <td><?php echo htmlspecialchars($u['nombre']); ?></td>
                        <td><?php echo $u['rol']; ?></td>
                        <td><?php echo $u['ultima_conexion'] ?: '---'; ?></td>
                        <td>
                            <span class="badge-tipo" style="background-color: <?php echo $u['estado'] ? '#28a745' : '#dc3545'; ?>;">
                                <?php echo $u['estado'] ? 'ACTIVO' : 'INACTIVO'; ?>
                            </span>
                        </td>
                        <td style="display: flex; gap: 5px;">
                            <button class="btn-filtros" style="padding: 5px 10px; font-size: 0.8rem; background-color: <?php echo $u['estado'] ? '#dc3545' : '#28a745'; ?>;" 
                                    onclick="toggleEstado(<?php echo $u['id']; ?>, <?php echo $u['estado']; ?>)">
                                <?php echo $u['estado'] ? 'Desactivar' : 'Activar'; ?>
                            </button>
                            
                            <button class="btn-filtros" style="padding: 5px 10px; font-size: 0.8rem; background-color: #000;" 
                                    onclick="eliminarUsuario(<?php echo $u['id']; ?>, '<?php echo htmlspecialchars($u['nombre']); ?>')">
                                Eliminar
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>

    <script src="js/script.js?v=<?php echo time(); ?>"></script>
</body>
</html>