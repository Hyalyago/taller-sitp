<?php
/**
 * ==========================================================================
 * INTEGRACIÓN DE MÓDULOS: FRONTEND PHP + BACKEND PYTHON
 * ==========================================================================
 *
 * Programa: Análisis y Desarrollo de Software (ADSO)
 * Archivo: paraderos_sitp.php
 *
 * Descripción:
 * Módulo web en PHP que solicita datos al microservicio en Python (api.py)
 * para consultar los paraderos reales del SITP de Bogotá y renderizarlos
 * en una tabla HTML.
 */

// 1. LISTA DE LOCALIDADES DE BOGOTÁ
$localidadesBogota = [
    "USAQUEN", "CHAPINERO", "SANTA FE", "SAN CRISTOBAL", "USME",
    "TUNJUELITO", "BOSA", "KENNEDY", "FONTIBON", "ENGATIVA",
    "SUBA", "BARRIOS UNIDOS", "TEUSAQUILLO", "LOS MARTIRES",
    "ANTONIO NARIÑO", "PUENTE ARANDA", "LA CANDELARIA", "RAFAEL URIBE URIBE",
    "CIUDAD BOLIVAR", "SUMAPAZ"
];

// 2. VARIABLES DE CONTROL
$localidadSeleccionada = '';
$paraderos = [];
$errorMsg = '';
$infoMsg = '';

// 3. RECEPCIÓN Y CONSULTA AL MÓDULO PYTHON
if (isset($_GET['localidad'])) {

    $localidadSeleccionada = trim(filter_input(INPUT_GET, 'localidad', FILTER_SANITIZE_SPECIAL_CHARS));
    $localidadNormalizada = strtoupper($localidadSeleccionada);

    if (empty($localidadSeleccionada) || !in_array($localidadNormalizada, $localidadesBogota, true)) {
        $errorMsg = "Por favor, seleccione una localidad válida de Bogotá.";
    } else {
        // URL del microservicio Python ejecutándose localmente
        $urlPython = "http://127.0.0.1:5000/api/paraderos?localidad=" . urlencode($localidadNormalizada);

        $opciones = [
            'http' => [
                'method' => 'GET',
                'timeout' => 45,
                'header' => "User-Agent: ADSO-PHP-Frontend\r\nAccept: application/json\r\n"
            ]
        ];

        $contexto = stream_context_create($opciones);
        $respuestaRaw = @file_get_contents($urlPython, false, $contexto);

        if ($respuestaRaw === false) {
            $errorMsg = "No se pudo establecer conexión con el microservicio en Python (api.py). Asegúrese de tener 'python api.py' ejecutándose en la terminal.";
        } else {
            $datosJSON = json_decode($respuestaRaw, true);

            if ($datosJSON === null || json_last_error() !== JSON_ERROR_NONE) {
                $errorMsg = "La respuesta devuelta por el microservicio en Python no contiene un formato JSON válido.";
            } elseif (isset($datosJSON['error'])) {
                $errorMsg = $datosJSON['error'];
            } else {
                $paraderos = $datosJSON['paraderos'] ?? [];

                if (count($paraderos) > 0) {
                    $infoMsg = "Módulos integrados exitosamente: Python procesó " . count($paraderos) . " paraderos SITP para la localidad de " . htmlspecialchars($localidadNormalizada) . ".";
                } else {
                    $errorMsg = "No se encontraron paraderos SITP dentro de la localidad seleccionada.";
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Consulta de Paraderos SITP - Módulos Integrados (PHP + Python)</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 0; padding: 20px; background-color: #f0f4f8; color: #333; }
        .container { max-width: 1100px; margin: 0 auto; }
        .card { background-color: white; padding: 25px; border-radius: 8px; box-shadow: 0 4px 6px rgba(0,0,0,0.05); margin-bottom: 20px; }
        h1 { color: #003366; margin-top: 0; font-size: 24px; }
        p { color: #555; font-size: 14px; }
        form { display: flex; gap: 10px; margin-top: 15px; flex-wrap: wrap; }
        select { flex: 1; min-width: 250px; padding: 10px; border: 1px solid #ccc; border-radius: 4px; font-size: 15px; }
        button { padding: 10px 20px; background-color: #0056b3; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 15px; font-weight: bold; }
        button:hover { background-color: #003d80; }
        .alert { padding: 12px 16px; border-radius: 4px; margin-bottom: 20px; font-size: 14px; }
        .alert-danger { background-color: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-info { background-color: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; background-color: white; border-radius: 8px; overflow: hidden; margin-top: 10px; }
        th, td { padding: 12px 15px; text-align: left; border-bottom: 1px solid #e9ecef; font-size: 14px; }
        th { background-color: #003366; color: white; font-weight: 600; }
        tr:hover { background-color: #f8f9fa; }
        .badge { background-color: #e2e8f0; padding: 3px 8px; border-radius: 4px; font-family: monospace; font-size: 12px; }
    </style>
</head>
<body>

<div class="container">

    <div class="card">
        <h1>Consulta de Paraderos SITP - Integración PHP + Python</h1>
        <p>Seleccione una localidad. La solicitud será procesada por el microservicio backend en <strong>Python</strong> y renderizada por el frontend en <strong>PHP</strong>.</p>

        <form method="GET" action="paraderos_sitp.php">
            <select name="localidad" id="localidad" required>
                <option value="">-- Seleccione una localidad --</option>
                <?php foreach ($localidadesBogota as $loc): ?>
                    <option value="<?= htmlspecialchars($loc) ?>" <?= ($localidadNormalizada ?? '') === $loc ? 'selected' : '' ?>>
                        <?= htmlspecialchars($loc) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit">Buscar Vía Python</button>
        </form>
    </div>

    <?php if (!empty($errorMsg)): ?>
        <div class="alert alert-danger">
            ⚠️ <strong>Atención:</strong> <?= $errorMsg ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($infoMsg)): ?>
        <div class="alert alert-info">
            ℹ️ <?= $infoMsg ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($paraderos)): ?>
        <div class="card">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Código</th>
                            <th>Nombre del Paradero</th>
                            <th>Dirección</th>
                            <th>Longitud</th>
                            <th>Latitud</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($paraderos as $indice => $paradero): ?>
                            <tr>
                                <td><?= $indice + 1 ?></td>
                                <td><span class="badge"><?= htmlspecialchars($paradero['codigo']) ?></span></td>
                                <td><strong><?= htmlspecialchars($paradero['nombre']) ?></strong></td>
                                <td><?= htmlspecialchars($paradero['direccion']) ?></td>
                                <td><?= htmlspecialchars((string)$paradero['longitud']) ?></td>
                                <td><?= htmlspecialchars((string)$paradero['latitud']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

</div>

</body>
</html>