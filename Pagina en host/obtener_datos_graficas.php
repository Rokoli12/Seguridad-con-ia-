<?php
include 'db.php';
header('Content-Type: application/json');

$fechaInicio = !empty($_GET['inicio']) ? $_GET['inicio'] : null;
$fechaFin = !empty($_GET['fin']) ? $_GET['fin'] : null;
$camara = !empty($_GET['camara']) ? $_GET['camara'] : null;

try {
    $condiciones = " WHERE 1=1 ";
    $params = [];

    if ($fechaInicio && $fechaFin) {
        $condiciones .= " AND fecha BETWEEN :inicio AND :fin ";
        $params['inicio'] = $fechaInicio;
        $params['fin'] = $fechaFin;
    }
    if ($camara) {
        $condiciones .= " AND id_deteccion_software LIKE :camara ";
        $params['camara'] = "%$camara%";
    }

    // El CASE asegura que "Zona Despejada" cuente como 1 por registro, aunque cantidad sea 0
    $sqlTipos = "SELECT t.nombre_tipo, 
                 COALESCE(SUM(CASE WHEN t.nombre_tipo = 'Zona Despejada' THEN 1 ELSE r.cantidad END), 0) as total 
                 FROM tipos_entidad t
                 LEFT JOIN (SELECT * FROM registros_deteccion $condiciones) r ON t.id_tipo = r.id_tipo
                 GROUP BY t.nombre_tipo";
    
    $stmtTipos = $pdo->prepare($sqlTipos);
    $stmtTipos->execute($params);
    $datosTipos = $stmtTipos->fetchAll(PDO::FETCH_ASSOC);

    // Frecuencia por hora (aplicando la misma lógica de conteo)
    $sqlHoras = "SELECT HOUR(hora) as hora, 
                 SUM(CASE WHEN id_tipo = 7 THEN 1 ELSE cantidad END) as total 
                 FROM registros_deteccion $condiciones
                 GROUP BY HOUR(hora) ORDER BY HOUR(hora) ASC";
    
    $stmtHoras = $pdo->prepare($sqlHoras);
    $stmtHoras->execute($params);
    $datosHoras = $stmtHoras->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode(['tipos' => $datosTipos, 'horas' => $datosHoras]);

} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}