<?php 
// 1. Gestión de sesión y seguridad
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}

include 'db.php'; 

// --- 2. CONFIGURACIÓN DE SEGURIDAD AES ---
$clave_secreta = "Proyecto_Universidad_Seguro_2026"; 
$metodo_encriptacion = "AES-256-CBC";
$iv = substr(hash('sha256', "Vector_Inicializacion_Secreto"), 0, 16);

function desencriptarAES($texto_encriptado, $metodo_encriptacion, $clave_secreta, $iv) {
    return openssl_decrypt(trim($texto_encriptado), $metodo_encriptacion, $clave_secreta, 0, $iv);
}

function encriptarAES($texto_plano, $metodo_encriptacion, $clave_secreta, $iv) {
    return openssl_encrypt(trim($texto_plano), $metodo_encriptacion, $clave_secreta, 0, $iv);
}

// --- 3. PROCESAMIENTO DE FILTROS Y PAGINACIÓN ---
try {
    // Captura de filtros desde la URL (si existen)
    $filtroFecha = isset($_GET['fecha']) ? $_GET['fecha'] : '';
    $filtroHora = isset($_GET['hora']) ? $_GET['hora'] : '';
    $filtroCamara = isset($_GET['camara']) ? trim($_GET['camara']) : '';
    $filtroTipo = isset($_GET['tipo']) ? $_GET['tipo'] : '';

    // Configuración de paginación
    $registros_por_pagina = 100;
    $pagina_actual = isset($_GET['pagina']) ? (int)$_GET['pagina'] : 1;
    if ($pagina_actual < 1) $pagina_actual = 1;
    $offset = ($pagina_actual - 1) * $registros_por_pagina;

    // Construcción de la consulta WHERE dinámica
    $condiciones = ["1=1"];
    $parametros = [];

    // Lógica para aplicar los filtros a la base de datos
    if ($filtroFecha !== '') {
        $condiciones[] = "r.fecha = :fecha";
        $parametros[':fecha'] = $filtroFecha;
    }
    if ($filtroHora !== '') {
        $condiciones[] = "r.hora LIKE :hora";
        $parametros[':hora'] = $filtroHora . '%';
    }
    if ($filtroCamara !== '') {
        // Busca tanto el texto plano (por si se subió por Python) como encriptado
        $camara_encriptada = encriptarAES($filtroCamara, $metodo_encriptacion, $clave_secreta, $iv);
        $condiciones[] = "(r.id_deteccion_software LIKE :camara OR r.id_deteccion_software = :camara_enc)";
        $parametros[':camara'] = '%' . $filtroCamara . '%';
        $parametros[':camara_enc'] = $camara_encriptada;
    }
    if ($filtroTipo !== '') {
        $tipoAjustado = str_replace(' ', '_', $filtroTipo);
        $condiciones[] = "(t.nombre_tipo = :tipo OR t.nombre_tipo = :tipoAjustado)";
        $parametros[':tipo'] = $filtroTipo;
        $parametros[':tipoAjustado'] = $tipoAjustado;
    }

    $whereSQL = "WHERE " . implode(" AND ", $condiciones);

    // Contar total de registros filtrados (para calcular el total de páginas)
    $sql_total = "SELECT COUNT(*) FROM registros_deteccion r INNER JOIN tipos_entidad t ON r.id_tipo = t.id_tipo $whereSQL";
    $stmt_total = $pdo->prepare($sql_total);
    foreach ($parametros as $key => $val) {
        $stmt_total->bindValue($key, $val);
    }
    $stmt_total->execute();
    $total_registros = $stmt_total->fetchColumn();
    $total_paginas = ceil($total_registros / $registros_por_pagina);

    // Consulta final que extrae SÓLO los registros solicitados
    $sql = "SELECT r.id_registro, r.fecha, r.hora, r.id_deteccion_software, r.cantidad, t.nombre_tipo 
            FROM registros_deteccion r
            INNER JOIN tipos_entidad t ON r.id_tipo = t.id_tipo
            $whereSQL
            ORDER BY r.id_registro DESC
            LIMIT :limit OFFSET :offset";

    $query = $pdo->prepare($sql);
    foreach ($parametros as $key => $val) {
        $query->bindValue($key, $val);
    }
    $query->bindValue(':limit', $registros_por_pagina, PDO::PARAM_INT);
    $query->bindValue(':offset', $offset, PDO::PARAM_INT);
    $query->execute();
    $detecciones = $query->fetchAll();

    // Función para mantener los filtros activos en los botones de "Siguiente" o "Anterior"
    function urlConFiltros($n_pagina) {
        $params = $_GET;
        $params['pagina'] = $n_pagina;
        return "?" . http_build_query($params);
    }

} catch (Exception $e) {
    die("Error en el sistema: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Detecciones - Cámara IA</title>
    <link rel="icon" href="IMG/detecciones.jpg" type="image/jpg">
    <link rel="stylesheet" href="css/estilos.css?v=<?php echo time(); ?>">
</head>
<body>

<header>
    <div class="logo-text">Vigilancia IA</div>
    <nav style="display: flex; align-items: center; gap: 20px;">
        <span style="color: white;">Bienvenido, <strong><?php echo htmlspecialchars($_SESSION['nombre'] ?? 'Usuario'); ?></strong></span>
        
        <?php if (isset($_SESSION['rol']) && $_SESSION['rol'] === 'Administrador'): ?>
            <a href="agregarUsuarios.php" class="btn-nav">Agregar Usuarios</a>
        <?php endif; ?>

        <a href="patrones_ia.php" class="btn-nav">Patrones IA</a>
        <a href="graficos.php" class="btn-nav">Gráficas</a>
        <a href="detecciones.php" class="btn-nav" style="border-bottom: 2px solid white;">Ver tabla</a>
        <a href="index.php" class="btn-nav">Cerrar Sesión</a>
    </nav>
</header>

<main class="container-detecciones">
    <h2>Historial de Detecciones</h2>

    <section class="filter-panel">
        <form id="formFiltros" class="filter-grid" method="GET" action="detecciones.php">
            <div class="filter-group">
                <label>Fecha</label>
                <input type="date" name="fecha" value="<?php echo htmlspecialchars($filtroFecha); ?>" onchange="this.form.submit()">
            </div>
            <div class="filter-group">
                <label>Hora</label>
                <input type="time" name="hora" value="<?php echo htmlspecialchars($filtroHora); ?>" onchange="this.form.submit()">
            </div>
            <div class="filter-group">
                <label>Cámara (ID)</label>
                <input type="text" name="camara" placeholder="Ej: RPi_Vigilante" value="<?php echo htmlspecialchars($filtroCamara); ?>" onchange="this.form.submit()">
            </div>
            <div class="filter-group">
                <label>Tipo</label>
                <select name="tipo" onchange="this.form.submit()">
                    <option value="" <?php echo ($filtroTipo === '') ? 'selected' : ''; ?>>Todos</option>
                    <option value="persona" <?php echo ($filtroTipo === 'persona') ? 'selected' : ''; ?>>Persona</option>
                    <option value="gato" <?php echo ($filtroTipo === 'gato') ? 'selected' : ''; ?>>Gato</option>
                    <option value="perro" <?php echo ($filtroTipo === 'perro') ? 'selected' : ''; ?>>Perro</option>
                    <option value="carro" <?php echo ($filtroTipo === 'carro') ? 'selected' : ''; ?>>Carro</option>
                    <option value="pajaro" <?php echo ($filtroTipo === 'pajaro') ? 'selected' : ''; ?>>Pajaro</option>
                    <option value="Zona Despejada" <?php echo ($filtroTipo === 'Zona Despejada') ? 'selected' : ''; ?>>Zona Despejada</option>
                    <option value="arma_blanca" <?php echo ($filtroTipo === 'arma_blanca') ? 'selected' : ''; ?>>Arma blanca</option>
                </select>
            </div>
            <div class="filter-group">
                <a href="detecciones.php" class="btn-filtros" style="text-decoration:none; display:inline-block; text-align:center; padding-top: 8px;">Limpiar Filtros</a>
            </div>
        </form>
    </section>

    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Fecha</th>
                    <th>Hora</th>
                    <th>Cámara</th>
                    <th>Detección</th>
                    <th>Cantidad</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($detecciones): ?>
                    <?php foreach ($detecciones as $fila): ?>
                    <?php 
                        $camara_real = desencriptarAES($fila['id_deteccion_software'], $metodo_encriptacion, $clave_secreta, $iv);
                        if ($camara_real === false || $camara_real == "") { 
                            $camara_real = $fila['id_deteccion_software']; 
                        }
                    ?>
                    <tr class="user-row">
                        <td><?php echo $fila['id_registro']; ?></td>
                        <td><?php echo date("d/m/Y", strtotime($fila['fecha'])); ?></td>
                        <td><?php echo $fila['hora']; ?></td>
                        <td><strong><?php echo htmlspecialchars($camara_real); ?></strong></td>
                        <td>
                            <span class="badge-tipo" style="background-color: <?php echo ($fila['nombre_tipo'] == 'arma_blanca') ? '#d9534f' : '#6f42c1'; ?>;">
                                <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $fila['nombre_tipo']))); ?>
                            </span>
                        </td>
                        <td><?php echo $fila['cantidad']; ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" style="text-align:center; padding: 30px;">No se encontraron registros que coincidan con la búsqueda.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if ($total_paginas > 1): ?>
        <div class="pagination-container" style="display: flex; justify-content: center; align-items: center; padding: 20px; margin-top: 15px; background: white; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); flex-wrap: wrap; gap: 10px;">
            
            <?php if ($pagina_actual > 1): ?>
                <a href="<?php echo urlConFiltros(1); ?>" style="padding: 8px 12px; background: #6c757d; color: white; text-decoration: none; border-radius: 4px; font-size: 14px;">&laquo; Primera</a>
                <a href="<?php echo urlConFiltros($pagina_actual - 1); ?>" style="padding: 8px 12px; background: #2c3e50; color: white; text-decoration: none; border-radius: 4px; font-size: 14px;">&lsaquo; Anterior</a>
            <?php endif; ?>

            <span style="padding: 8px 15px; font-weight: bold; color: #333; font-size: 14px; border: 1px solid #ddd; border-radius: 4px;">
                Página <?php echo $pagina_actual; ?> de <?php echo $total_paginas; ?> (<?php echo $total_registros; ?> resultados)
            </span>

            <?php if ($pagina_actual < $total_paginas): ?>
                <a href="<?php echo urlConFiltros($pagina_actual + 1); ?>" style="padding: 8px 12px; background: #2c3e50; color: white; text-decoration: none; border-radius: 4px; font-size: 14px;">Siguiente &rsaquo;</a>
                <a href="<?php echo urlConFiltros($total_paginas); ?>" style="padding: 8px 12px; background: #6c757d; color: white; text-decoration: none; border-radius: 4px; font-size: 14px;">Última &raquo;</a>
            <?php endif; ?>
            
        </div>
    <?php endif; ?>

</main>
</body>
</html>