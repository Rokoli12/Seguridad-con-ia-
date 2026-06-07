<?php 
// 1. Gestión de sesión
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

// --- 3. PROCESAMIENTO DE FILTROS ---
try {
    $filtroFecha = isset($_GET['fecha']) ? $_GET['fecha'] : '';
    $filtroHora = isset($_GET['hora']) ? $_GET['hora'] : '';
    $filtroCamara = isset($_GET['camara']) ? trim($_GET['camara']) : '';
    $filtroTipo = isset($_GET['tipo']) ? $_GET['tipo'] : '';

    $condiciones = ["1=1"];
    $parametros = [];

    if ($filtroFecha !== '') {
        $condiciones[] = "r.fecha = :fecha";
        $parametros[':fecha'] = $filtroFecha;
    }
    if ($filtroHora !== '') {
        $condiciones[] = "r.hora LIKE :hora";
        $parametros[':hora'] = $filtroHora . '%';
    }
    if ($filtroCamara !== '') {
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

    // Consulta para agrupar detecciones que ocurrieron al mismo tiempo (Transacciones)
    $sql = "SELECT r.fecha, r.hora, r.id_deteccion_software, GROUP_CONCAT(t.nombre_tipo SEPARATOR ',') as objetos 
            FROM registros_deteccion r
            INNER JOIN tipos_entidad t ON r.id_tipo = t.id_tipo
            $whereSQL
            GROUP BY r.fecha, r.hora, r.id_deteccion_software";

    $query = $pdo->prepare($sql);
    foreach ($parametros as $key => $val) {
        $query->bindValue($key, $val);
    }
    $query->execute();
    $filas = $query->fetchAll(PDO::FETCH_ASSOC);

    // --- 4. ALGORITMO APRIORI (PHP) ---
    $min_support = 0.01;
    $min_confidence = 0.30;
    
    $transacciones = [];
    $conteo_items = [];

    foreach ($filas as $fila) {
        $hora_parts = explode(':', $fila['hora']);
        $hora_num = (int)$hora_parts[0];
        
        if ($hora_num >= 0 && $hora_num < 6) $periodo = "Madrugada";
        elseif ($hora_num >= 6 && $hora_num < 12) $periodo = "Mañana";
        elseif ($hora_num >= 12 && $hora_num < 18) $periodo = "Tarde";
        else $periodo = "Noche";
        
        $items = [$periodo];
        $objetos = explode(',', strtolower($fila['objetos']));
        
        foreach ($objetos as $obj) {
            $obj = trim($obj);
            if ($obj == 'persona') $items[] = "Persona";
            elseif ($obj == 'carro') $items[] = "Vehículo";
            elseif (in_array($obj, ['gato', 'perro', 'pajaro'])) $items[] = "Animal";
            elseif ($obj == 'arma_blanca') $items[] = "Arma";
        }
        
        $items = array_values(array_unique($items));
        $transacciones[] = $items;
        
        foreach ($items as $item) {
            if (!isset($conteo_items[$item])) $conteo_items[$item] = 0;
            $conteo_items[$item]++;
        }
    }

    $total_trx = count($transacciones);
    $reglas = [];

    if ($total_trx > 0) {
        $items_frecuentes = [];
        foreach ($conteo_items as $item => $count) {
            if (($count / $total_trx) >= $min_support) {
                $items_frecuentes[$item] = $count;
            }
        }

        $conteo_pares = [];
        foreach ($transacciones as $trx) {
            $trx_freq = [];
            foreach ($trx as $item) {
                if (isset($items_frecuentes[$item])) $trx_freq[] = $item;
            }
            
            for ($i = 0; $i < count($trx_freq); $i++) {
                for ($j = $i + 1; $j < count($trx_freq); $j++) {
                    $pair = [$trx_freq[$i], $trx_freq[$j]];
                    sort($pair); // Para usarlo como llave string
                    $key = implode("|", $pair);
                    if (!isset($conteo_pares[$key])) $conteo_pares[$key] = 0;
                    $conteo_pares[$key]++;
                }
            }
        }

        foreach ($conteo_pares as $key => $conteo_par) {
            $soporte_par = $conteo_par / $total_trx;
            if ($soporte_par >= $min_support) {
                $pair = explode("|", $key);
                $item_A = $pair[0];
                $item_B = $pair[1];
                
                // A -> B
                $conf_A_B = $conteo_par / $conteo_items[$item_A];
                if ($conf_A_B >= $min_confidence) {
                    $reglas[] = [
                        'ant' => $item_A, 'cons' => $item_B,
                        'soporte' => $soporte_par, 'confianza' => $conf_A_B
                    ];
                }
                
                // B -> A
                $conf_B_A = $conteo_par / $conteo_items[$item_B];
                if ($conf_B_A >= $min_confidence) {
                    $reglas[] = [
                        'ant' => $item_B, 'cons' => $item_A,
                        'soporte' => $soporte_par, 'confianza' => $conf_B_A
                    ];
                }
            }
        }
        
        usort($reglas, function($a, $b) {
            return $b['confianza'] <=> $a['confianza'];
        });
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
    <title>Patrones IA - Cámara IA</title>
    <link rel="icon" href="IMG/detecciones.jpg" type="image/jpg">
    <link rel="stylesheet" href="css/estilos.css?v=<?php echo time(); ?>">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        .dashboard-ia { max-width: 1000px; margin: 20px auto; }
        .card-patron {
            background: #fff; border-radius: 8px; padding: 20px; margin-bottom: 20px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1); border-left: 5px solid #2c3e50;
        }
        .card-patron h3 { margin-top: 0; color: #2c3e50; font-size: 1.2rem; }
        .progress-container {
            width: 100%; background-color: #e0e0e0; border-radius: 50px; margin: 15px 0;
            overflow: hidden; display: flex; align-items: center;
        }
        .progress-bar {
            height: 20px; border-radius: 50px; text-align: right; transition: width 1.5s ease-in-out;
            width: 0%;
        }
        .progress-label {
            font-weight: bold; font-size: 1.2rem; min-width: 60px; text-align: right; margin-left: 10px;
        }
        .color-high { background-color: #00cc66; }
        .color-med { background-color: #ffcc00; }
        .color-low { background-color: #ff4d4d; }
        
        .text-high { color: #00b359; }
        .text-med { color: #e6b800; }
        .text-low { color: #ff3333; }
        
        .meta-data { font-size: 0.9rem; color: #777; font-style: italic; }
        .empty-state { text-align: center; padding: 50px; background: #fff; border-radius: 8px; color: #555; }
    </style>
</head>
<body>

<header>
    <div class="logo-text">Vigilancia IA</div>
    <nav style="display: flex; align-items: center; gap: 20px;">
        <span style="color: white;">Bienvenido, <strong><?php echo htmlspecialchars($_SESSION['nombre'] ?? 'Usuario'); ?></strong></span>
        <?php if (isset($_SESSION['rol']) && $_SESSION['rol'] === 'Administrador'): ?>
            <a href="agregarUsuarios.php" class="btn-nav">Agregar Usuarios</a>
        <?php endif; ?>
        <a href="patrones_ia.php" class="btn-nav" style="border-bottom: 2px solid white;">Patrones IA</a>
        <a href="graficos.php" class="btn-nav">Gráficas</a>
        <a href="detecciones.php" class="btn-nav">Ver tabla</a>
        <a href="index.php" class="btn-nav">Cerrar Sesión</a>
    </nav>
</header>

<main class="container-detecciones">
    <h2>Dashboard Analítico: Patrones Ocultos</h2>
    <p style="text-align: center; color: #555; margin-bottom: 20px;">Descubre relaciones automáticas encontradas por la Inteligencia Artificial usando Algoritmo Apriori.</p>

    <!-- EL MISMO PANEL DE FILTROS DE DETECCIONES -->
    <section class="filter-panel">
        <form id="formFiltros" class="filter-grid" method="GET" action="patrones_ia.php">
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
                <a href="patrones_ia.php" class="btn-filtros" style="text-decoration:none; display:inline-block; text-align:center; padding-top: 8px;">Limpiar Filtros</a>
            </div>
        </form>
    </section>

    <div class="dashboard-ia">
        <?php if (count($reglas) > 0): ?>
            
            <!-- SECCIÓN DE GRÁFICOS INTERACTIVOS (NUEVO) -->
            <div class="charts-grid" style="margin-bottom: 30px;">
                <div class="chart-card" style="background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1);">
                    <h3 style="text-align: center; color: #2c3e50; margin-top:0;">Fuerza de los Patrones (Top 10)</h3>
                    <div class="chart-container" style="position: relative; height:300px; width:100%">
                        <canvas id="chartReglas"></canvas>
                    </div>
                </div>

                <div class="chart-card" style="background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1);">
                    <h3 style="text-align: center; color: #2c3e50; margin-top:0;">Predicciones Comunes (Consecuentes)</h3>
                    <div class="chart-container" style="position: relative; height:300px; width:100%; display: flex; justify-content: center;">
                        <canvas id="chartConsecuentes"></canvas>
                    </div>
                </div>
            </div>

            <!-- LISTA DE TARJETAS DETALLADAS -->
            <h3 style="color: #2c3e50; border-bottom: 2px solid #ddd; padding-bottom: 10px; margin-bottom: 20px;">Detalle de Reglas Predictivas</h3>

            <?php foreach ($reglas as $index => $regla): ?>
                <?php 
                    $prob = $regla['confianza'] * 100;
                    $clase_color_barra = $prob < 50 ? 'color-low' : ($prob < 80 ? 'color-med' : 'color-high');
                    $clase_color_texto = $prob < 50 ? 'text-low' : ($prob < 80 ? 'text-med' : 'text-high');
                ?>
                <div class="card-patron">
                    <h3>Cuando detectamos: <strong>[<?php echo strtoupper($regla['ant']); ?>]</strong> ➜ También aparece: <strong>[<?php echo strtoupper($regla['cons']); ?>]</strong></h3>
                    
                    <div style="display: flex; align-items: center;">
                        <div class="progress-container">
                            <!-- Al inicio width es 0, y por JS se llenará al cargar para dar el efecto de animación -->
                            <div class="progress-bar <?php echo $clase_color_barra; ?>" data-width="<?php echo $prob; ?>%"></div>
                        </div>
                        <div class="progress-label <?php echo $clase_color_texto; ?>"><?php echo number_format($prob, 1); ?>%</div>
                    </div>

                    <div class="meta-data">Probabilidad estadística basada en el <?php echo number_format($regla['soporte'] * 100, 1); ?>% de las detecciones históricas filtradas.</div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-state">
                <h3>No hay suficientes datos</h3>
                <p>La IA no pudo encontrar patrones predictivos con los filtros actuales.<br>Intenta buscar en rangos de fecha más amplios o limpia los filtros.</p>
            </div>
        <?php endif; ?>
    </div>
</main>

<script>
    // 1. Inyectamos los datos generados por PHP a un formato JSON en Javascript
    const reglasData = <?php echo json_encode($reglas); ?>;

    if (reglasData && reglasData.length > 0) {
        // --- PREPARAR DATOS PARA EL GRÁFICO DE BARRAS (Fuerza de Patrones) ---
        // Tomamos máximo las 10 mejores reglas para no saturar la gráfica
        const topReglas = reglasData.slice(0, 10);
        const labelsReglas = topReglas.map(r => `${r.ant} ➜ ${r.cons}`);
        const dataConfianza = topReglas.map(r => (r.confianza * 100).toFixed(1));

        // Colores dinámicos basados en la confianza
        const bgColors = dataConfianza.map(val => {
            if (val < 50) return 'rgba(255, 77, 77, 0.7)'; // Rojo
            if (val < 80) return 'rgba(255, 204, 0, 0.7)'; // Amarillo
            return 'rgba(0, 204, 102, 0.7)'; // Verde
        });
        const borderColors = bgColors.map(color => color.replace('0.7', '1'));

        const ctxReglas = document.getElementById('chartReglas').getContext('2d');
        new Chart(ctxReglas, {
            type: 'bar',
            data: {
                labels: labelsReglas,
                datasets: [{
                    label: 'Probabilidad (%)',
                    data: dataConfianza,
                    backgroundColor: bgColors,
                    borderColor: borderColors,
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: {
                    y: { beginAtZero: true, max: 100, title: { display: true, text: 'Confianza %' } },
                    x: { ticks: { autoSkip: false, maxRotation: 45, minRotation: 45 } }
                },
                plugins: { legend: { display: false } }
            }
        });

        // --- PREPARAR DATOS PARA EL GRÁFICO DE DONA (Consecuentes más comunes) ---
        const consecuentesCount = {};
        reglasData.forEach(r => {
            consecuentesCount[r.cons] = (consecuentesCount[r.cons] || 0) + 1;
        });

        const labelsCons = Object.keys(consecuentesCount);
        const dataCons = Object.values(consecuentesCount);

        const ctxCons = document.getElementById('chartConsecuentes').getContext('2d');
        new Chart(ctxCons, {
            type: 'doughnut',
            data: {
                labels: labelsCons,
                datasets: [{
                    data: dataCons,
                    backgroundColor: [
                        '#ff6384', '#36a2eb', '#cc65fe', '#ffce56', '#4bc0c0', '#9966ff'
                    ],
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'right' },
                    tooltip: {
                        callbacks: {
                            label: function(context) {
                                let label = context.label || '';
                                if (label) label += ': ';
                                label += context.parsed + ' patrones convergen aquí';
                                return label;
                            }
                        }
                    }
                }
            }
        });
    }

    // 2. Script para animar las barras de las tarjetas HTML al cargar la página
    document.addEventListener("DOMContentLoaded", function() {
        const bars = document.querySelectorAll('.progress-bar');
        bars.forEach((bar, index) => {
            setTimeout(() => {
                bar.style.width = bar.getAttribute('data-width');
            }, 100 * index + 100); // Efecto cascada
        });
    });
</script>

</body>
</html>
