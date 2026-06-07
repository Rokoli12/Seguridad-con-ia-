<?php 
// 1. Iniciamos sesión y validamos acceso
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes Gráficos - Cámara IA</title>
    <link rel="icon" href="IMG/grafico.png" type="image/png">
    <link rel="stylesheet" href="css/estilos.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>

    <header>
        <div class="logo-text">Vigilancia IA - Reportes</div>
        <nav style="display: flex; align-items: center; gap: 20px;">
            <span style="color: white;">Bienvenido, <strong><?php echo htmlspecialchars($_SESSION['nombre']); ?></strong></span>
            
            <?php if ($_SESSION['rol'] === 'Administrador'): ?>
                <a href="agregarUsuarios.php" class="btn-nav">Agregar Usuarios</a>
            <?php endif; ?>

            <a href="patrones_ia.php" class="btn-nav">Patrones IA</a>
            <a href="graficos.php" class="btn-nav" style="border-bottom: 2px solid white;">Gráficas</a>
            <a href="detecciones.php" class="btn-nav">Ver tabla</a>
            <a href="index.php" class="btn-nav">Cerrar Sesion</a>
        </nav>
    </header>

    <main class="container-detecciones">
        <h2>Análisis Visual de Detecciones</h2>

        <section class="filter-panel">
            <form id="formFiltrosGraficos" class="filter-grid">
                <div class="filter-group">
                    <label>Desde</label>
                    <input type="date" id="fechaInicio">
                </div>
                <div class="filter-group">
                    <label>Hasta</label>
                    <input type="date" id="fechaFin">
                </div>
                <div class="filter-group">
                    <label>Cámara</label>
                    <input type="text" id="filtroCamara" placeholder="Nombre de cámara">
                </div>
                <div class="filter-group">
                    <button type="button" class="btn-actualizar" style="padding: 8px;">Actualizar Gráficos</button>
                </div>
            </form>
        </section>

        <div class="charts-grid">
            <div class="chart-card">
                <h3>Distribución por Tipo de Objeto</h3>
                <div class="chart-container">
                    <canvas id="chartTipos"></canvas>
                </div>
            </div>

            <div class="chart-card">
                <h3>Frecuencia de Detecciones</h3>
                <div class="chart-container">
                    <canvas id="chartHoras"></canvas>
                </div>
            </div>
        </div>
    </main>

    <script src="js/reportes.js?v=<?php echo time(); ?>"></script>
</body>
</html>