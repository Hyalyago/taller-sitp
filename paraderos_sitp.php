<?php
/**
 * ==========================================================================
 * CONSUMO DE API REST PÚBLICA DESDE PHP
 * ==========================================================================
 *
 * Programa: Análisis y Desarrollo de Software (ADSO)
 * Archivo: paraderos_sitp.php
 *
 * Descripción:
 * Aplicación web que permite seleccionar una localidad de Bogotá y consultar
 * los paraderos reales del SITP que se encuentran dentro de ella.
 *
 * APIs utilizadas:
 *
 * 1. Localidades de Bogotá:
 * https://serviciosgis.catastrobogota.gov.co/arcgis/rest/services/
 * ordenamientoterritorial/localidad/MapServer/0/query
 *
 * 2. Paraderos SITP:
 * https://serviciosgis.catastrobogota.gov.co/arcgis/rest/services/
 * movilidad/transportepublico/MapServer/5/query
 *
 * La capa de paraderos no contiene directamente el nombre de la localidad.
 * Por ello, primero obtenemos la geometría de la localidad y posteriormente
 * realizamos una consulta espacial sobre la capa de paraderos.
 */


// ==========================================================================
// 1. CONFIGURACIÓN DE LOS SERVICIOS REST
// ==========================================================================

$urlLocalidades =
    'https://serviciosgis.catastrobogota.gov.co/arcgis/rest/services/' .
    'ordenamientoterritorial/localidad/MapServer/0/query';

$urlParaderos =
    'https://serviciosgis.catastrobogota.gov.co/arcgis/rest/services/' .
    'movilidad/transportepublico/MapServer/5/query';


// ==========================================================================
// 2. LISTA DE LOCALIDADES DE BOGOTÁ
// ==========================================================================

$localidadesBogota = [
    "USAQUEN",
    "CHAPINERO",
    "SANTA FE",
    "SAN CRISTOBAL",
    "USME",
    "TUNJUELITO",
    "BOSA",
    "KENNEDY",
    "FONTIBON",
    "ENGATIVA",
    "SUBA",
    "BARRIOS UNIDOS",
    "TEUSAQUILLO",
    "LOS MARTIRES",
    "ANTONIO NARIÑO",
    "PUENTE ARANDA",
    "LA CANDELARIA",
    "RAFAEL URIBE URIBE",
    "CIUDAD BOLIVAR",
    "SUMAPAZ"
];


// ==========================================================================
// 3. VARIABLES DE CONTROL
// ==========================================================================

$localidadSeleccionada = '';
$paraderos = [];
$errorMsg = '';
$infoMsg = '';


// ==========================================================================
// 4. FUNCIÓN PARA CONSUMIR LA API
// ==========================================================================
//
// Se utiliza file_get_contents(), tal como solicita el ejercicio.
//
// La función admite peticiones GET y POST. Para las consultas espaciales
// utilizaremos POST porque la geometría de una localidad puede ser grande
// y no conviene introducirla completa en la URL.
//

function consultarAPI(
    $url,
    $metodo = 'GET',
    $datos = []
) {
    $metodo = strtoupper($metodo);

    $opciones = [
        'http' => [
            'method' => $metodo,
            'timeout' => 30,
            'ignore_errors' => true,
            'header' =>
                "User-Agent: ADSO-PHP-SITP\r\n" .
                "Accept: application/json\r\n"
        ]
    ];

    // Si la petición es POST, enviamos los parámetros en el cuerpo.
    if ($metodo === 'POST') {

        $opciones['http']['header'] .=
            "Content-Type: application/x-www-form-urlencoded\r\n";

        $opciones['http']['content'] =
            http_build_query($datos);
    }

    $contexto = stream_context_create($opciones);

    // Llamada al servicio REST.
    $respuesta = file_get_contents(
        $url,
        false,
        $contexto
    );

    if ($respuesta === false || trim($respuesta) === '') {
        return false;
    }

    return $respuesta;
}


// ==========================================================================
// 5. RECEPCIÓN Y VALIDACIÓN DEL FORMULARIO
// ==========================================================================

if (isset($_GET['localidad'])) {

    // Obtenemos el dato enviado por el usuario.
    $localidadSeleccionada = trim(
        filter_input(
            INPUT_GET,
            'localidad',
            FILTER_SANITIZE_SPECIAL_CHARS
        )
    );

    $localidadNormalizada =
        strtoupper($localidadSeleccionada);


    // ----------------------------------------------------------------------
    // Validación básica de la localidad
    // ----------------------------------------------------------------------

    if (
        empty($localidadSeleccionada) ||
        !in_array(
            $localidadNormalizada,
            $localidadesBogota,
            true
        )
    ) {

        $errorMsg =
            "Por favor, seleccione una localidad válida " .
            "de Bogotá.";

    } else {


        // ==================================================================
        // 6. CONSULTA DE LA LOCALIDAD
        // ==================================================================
        //
        // La capa oficial de localidades utiliza LOCNOMBRE como nombre
        // de la localidad. Solicitamos también su geometría.
        // ==================================================================

        $parametrosLocalidad = [
            'where' =>
                "LOCNOMBRE='" .
                str_replace(
                    "'",
                    "''",
                    $localidadNormalizada
                ) .
                "'",

            'outFields' =>
                'LOCNOMBRE,LOCCODIGO',

            'returnGeometry' =>
                'true',

            'outSR' =>
                '4326',

            'f' =>
                'geojson'
        ];


        $urlConsultaLocalidad =
            $urlLocalidades .
            '?' .
            http_build_query(
                $parametrosLocalidad
            );


        // Consumo de la API mediante file_get_contents().
        $respuestaLocalidad =
            consultarAPI(
                $urlConsultaLocalidad
            );


        if ($respuestaLocalidad === false) {

            $errorMsg =
                "No fue posible consultar el servicio " .
                "geográfico de localidades de Bogotá. " .
                "Intente nuevamente.";

        } else {


            // ==============================================================
            // 7. DECODIFICACIÓN DEL GEOJSON DE LOCALIDADES
            // ==============================================================

            $datosLocalidad =
                json_decode(
                    $respuestaLocalidad,
                    true
                );


            if (
                $datosLocalidad === null ||
                json_last_error() !== JSON_ERROR_NONE
            ) {

                $errorMsg =
                    "La respuesta del servicio de localidades " .
                    "no contiene un formato JSON válido.";

            } elseif (
                isset($datosLocalidad['error'])
            ) {

                $errorMsg =
                    "El servicio de localidades devolvió un error.";

            } elseif (
                empty($datosLocalidad['features'])
            ) {

                $errorMsg =
                    "No se encontró la localidad seleccionada " .
                    "en el servicio geográfico.";

            } else {


                // ==========================================================
                // 8. OBTENER LA GEOMETRÍA DE LA LOCALIDAD
                // ==========================================================

                $geometriaLocalidad =
                    $datosLocalidad['features'][0]['geometry']
                    ?? null;


                if (
                    empty($geometriaLocalidad) ||
                    empty($geometriaLocalidad['coordinates'])
                ) {

                    $errorMsg =
                        "La API no proporcionó la geometría " .
                        "de la localidad seleccionada.";

                } else {


                    // ======================================================
                    // 9. CONVERSIÓN DE GEOJSON A GEOMETRÍA ARC GIS
                    // ======================================================
                    //
                    // GeoJSON utiliza:
                    //
                    // Polygon     -> coordinates
                    // MultiPolygon -> coordinates
                    //
                    // Para una consulta espacial de ArcGIS necesitamos
                    // enviar los anillos en la propiedad "rings".
                    // ======================================================

                    $rings = [];


                    if (
                        $geometriaLocalidad['type'] === 'Polygon'
                    ) {

                        $rings =
                            $geometriaLocalidad['coordinates'];

                    } elseif (
                        $geometriaLocalidad['type'] === 'MultiPolygon'
                    ) {

                        foreach (
                            $geometriaLocalidad['coordinates']
                            as $poligono
                        ) {

                            foreach (
                                $poligono
                                as $anillo
                            ) {

                                $rings[] = $anillo;
                            }
                        }
                    }


                    if (empty($rings)) {

                        $errorMsg =
                            "No fue posible interpretar la geometría " .
                            "de la localidad.";

                    } else {


                        // ==================================================
                        // 10. PREPARAR LA CONSULTA ESPACIAL
                        // ==================================================
                        //
                        // La capa de paraderos SITP no contiene el campo
                        // de localidad. Por eso se utiliza la geometría
                        // de la localidad como filtro espacial.
                        // ==================================================

                        $geometriaArcGIS =
                            json_encode([
                                'rings' => $rings,
                                'spatialReference' => [
                                    'wkid' => 4326
                                ]
                            ]);


                        $parametrosParaderos = [

                            'where' =>
                                '1=1',

                            'geometry' =>
                                $geometriaArcGIS,

                            'geometryType' =>
                                'esriGeometryPolygon',

                            'inSR' =>
                                '4326',

                            'spatialRel' =>
                                'esriSpatialRelIntersects',

                            'outFields' =>
                                'PSICENEFA,PSINOMBRE,PSIDIRECCI',

                            'returnGeometry' =>
                                'true',

                            'outSR' =>
                                '4326',

                            'returnM' =>
                                'false',

                            'returnZ' =>
                                'false',

                            'resultRecordCount' =>
                                '2000',

                            'f' =>
                                'geojson'
                        ];


                        // ==================================================
                        // 11. CONSUMO DE LA API DE PARADEROS
                        // ==================================================

                        /*
                         * Utilizamos POST para evitar una URL excesivamente
                         * larga debido a la geometría de la localidad.
                         */
                        $respuestaParaderos =
                            consultarAPI(
                                $urlParaderos,
                                'POST',
                                $parametrosParaderos
                            );


                        if ($respuestaParaderos === false) {

                            $errorMsg =
                                "No fue posible consultar el servicio " .
                                "geográfico de paraderos SITP.";

                        } else {


                            // ==================================================
                            // 12. DECODIFICACIÓN DEL GEOJSON DE PARADEROS
                            // ==================================================

                            $datosParaderos =
                                json_decode(
                                    $respuestaParaderos,
                                    true
                                );


                            if (
                                $datosParaderos === null ||
                                json_last_error() !== JSON_ERROR_NONE
                            ) {

                                $errorMsg =
                                    "La respuesta del servicio SITP " .
                                    "no contiene un formato GeoJSON válido.";

                            } elseif (
                                isset($datosParaderos['error'])
                            ) {

                                $errorMsg =
                                    "El servicio SITP devolvió un error " .
                                    "al realizar la consulta.";

                            } else {


                                // ==============================================
                                // 13. RECORRIDO DE LOS RESULTADOS CON foreach
                                // ==============================================

                                if (
                                    !empty(
                                        $datosParaderos['features']
                                    )
                                ) {

                                    foreach (
                                        $datosParaderos['features']
                                        as $elemento
                                    ) {

                                        $propiedades =
                                            $elemento['properties']
                                            ?? [];

                                        $geometria =
                                            $elemento['geometry']
                                            ?? [];

                                        $coordenadas =
                                            $geometria['coordinates']
                                            ?? [];


                                        /*
                                         * Los campos reales de la API son:
                                         *
                                         * PSICENEFA  = código del paradero
                                         * PSINOMBRE  = nombre del paradero
                                         * PSIDIRECCI = dirección
                                         *
                                         * GeoJSON entrega las coordenadas como:
                                         * [longitud, latitud]
                                         */

                                        if (
                                            isset($coordenadas[0]) &&
                                            isset($coordenadas[1])
                                        ) {

                                            $paraderos[] = [

                                                'codigo' =>
                                                    $propiedades[
                                                        'PSICENEFA'
                                                    ]
                                                    ?? 'No disponible',

                                                'nombre' =>
                                                    $propiedades[
                                                        'PSINOMBRE'
                                                    ]
                                                    ?? 'Sin nombre',

                                                'direccion' =>
                                                    $propiedades[
                                                        'PSIDIRECCI'
                                                    ]
                                                    ?? 'Sin dirección',

                                                'longitud' =>
                                                    $coordenadas[0],

                                                'latitud' =>
                                                    $coordenadas[1]
                                            ];
                                        }
                                    }
                                }


                                // ==============================================
                                // 14. MENSAJE FINAL
                                // ==============================================

                                if (
                                    count($paraderos) > 0
                                ) {

                                    $infoMsg =
                                        "Se encontraron " .
                                        count($paraderos) .
                                        " paraderos SITP en la localidad de " .
                                        htmlspecialchars(
                                            $localidadSeleccionada
                                        ) .
                                        ".";

                                } else {

                                    $errorMsg =
                                        "No se encontraron paraderos SITP " .
                                        "dentro de la localidad seleccionada.";
                                }
                            }
                        }
                    }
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

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>
        Consulta de Paraderos SITP - Bogotá D.C.
    </title>


    <style>

        body {
            font-family: Arial, sans-serif;
            margin: 0;
            padding: 20px;
            background-color: #f0f4f8;
            color: #333;
        }


        .container {
            max-width: 1100px;
            margin: 0 auto;
        }


        .card {
            background-color: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow:
                0 4px 6px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }


        h1 {
            color: #003366;
            margin-top: 0;
            font-size: 24px;
        }


        p {
            color: #555;
            font-size: 14px;
        }


        form {
            display: flex;
            gap: 10px;
            margin-top: 15px;
            flex-wrap: wrap;
        }


        select {
            flex: 1;
            min-width: 250px;
            padding: 10px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 15px;
        }


        button {
            padding: 10px 20px;
            background-color: #0056b3;
            color: white;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 15px;
            font-weight: bold;
        }


        button:hover {
            background-color: #003d80;
        }


        .alert {
            padding: 12px 16px;
            border-radius: 4px;
            margin-bottom: 20px;
            font-size: 14px;
        }


        .alert-danger {
            background-color: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }


        .alert-info {
            background-color: #d1ecf1;
            color: #0c5460;
            border: 1px solid #bee5eb;
        }


        .table-responsive {
            overflow-x: auto;
        }


        table {
            width: 100%;
            border-collapse: collapse;
            background-color: white;
            border-radius: 8px;
            overflow: hidden;
            margin-top: 10px;
        }


        th,
        td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e9ecef;
            font-size: 14px;
        }


        th {
            background-color: #003366;
            color: white;
            font-weight: 600;
        }


        tr:hover {
            background-color: #f8f9fa;
        }


        .badge {
            background-color: #e2e8f0;
            padding: 3px 8px;
            border-radius: 4px;
            font-family: monospace;
            font-size: 12px;
        }

    </style>

</head>


<body>

<div class="container">


    <!-- ==============================================================
         FORMULARIO HTML
         ============================================================== -->

    <div class="card">

        <h1>
            Consulta de Paraderos SITP - Bogotá D.C.
        </h1>


        <p>
            Seleccione una localidad para consultar los paraderos
            reales del SITP publicados en los Datos Abiertos de Bogotá.
        </p>


        <form
            method="GET"
            action="paraderos_sitp.php"
        >

            <select
                name="localidad"
                id="localidad"
                required
            >

                <option value="">
                    -- Seleccione una localidad --
                </option>


                <?php foreach (
                    $localidadesBogota as $loc
                ): ?>

                    <option
                        value="<?= htmlspecialchars($loc) ?>"
                        <?= (
                            $localidadNormalizada ??
                            ''
                        ) === $loc
                            ? 'selected'
                            : '' ?>
                    >
                        <?= htmlspecialchars($loc) ?>
                    </option>

                <?php endforeach; ?>

            </select>


            <button type="submit">
                Buscar Paraderos
            </button>

        </form>

    </div>


    <!-- ==============================================================
         MENSAJE DE ERROR
         ============================================================== -->

    <?php if (!empty($errorMsg)): ?>

        <div class="alert alert-danger">

            ⚠️
            <strong>Atención:</strong>

            <?= $errorMsg ?>

        </div>

    <?php endif; ?>


    <!-- ==============================================================
         MENSAJE INFORMATIVO
         ============================================================== -->

    <?php if (!empty($infoMsg)): ?>

        <div class="alert alert-info">

            ℹ️
            <?= $infoMsg ?>

        </div>

    <?php endif; ?>


    <!-- ==============================================================
         TABLA DE RESULTADOS
         ============================================================== -->

    <?php if (!empty($paraderos)): ?>

        <div class="card">

            <div class="table-responsive">

                <table>

                    <thead>

                        <tr>

                            <th>#</th>

                            <th>
                                Código
                            </th>

                            <th>
                                Nombre del Paradero
                            </th>

                            <th>
                                Dirección
                            </th>

                            <th>
                                Longitud
                            </th>

                            <th>
                                Latitud
                            </th>

                        </tr>

                    </thead>


                    <tbody>

                        <?php foreach (
                            $paraderos
                            as $indice => $paradero
                        ): ?>

                            <tr>

                                <td>
                                    <?= $indice + 1 ?>
                                </td>


                                <td>

                                    <span class="badge">

                                        <?= htmlspecialchars(
                                            $paradero['codigo']
                                        ) ?>

                                    </span>

                                </td>


                                <td>

                                    <strong>

                                        <?= htmlspecialchars(
                                            $paradero['nombre']
                                        ) ?>

                                    </strong>

                                </td>


                                <td>

                                    <?= htmlspecialchars(
                                        $paradero['direccion']
                                    ) ?>

                                </td>


                                <td>

                                    <?= htmlspecialchars(
                                        (string)
                                        $paradero['longitud']
                                    ) ?>

                                </td>


                                <td>

                                    <?= htmlspecialchars(
                                        (string)
                                        $paradero['latitud']
                                    ) ?>

                                </td>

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
```
