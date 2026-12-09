
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

// Validar permisos
$validar = $conexion->prepare("
    SELECT usuario, rol, activo
    FROM usuarios
    WHERE id_usuario = ?
");

$validar->execute([$_SESSION["id_usuario"]]);
$usuario = $validar->fetch(PDO::FETCH_ASSOC);

if (
    !$usuario ||
    (int)$usuario["activo"] !== 1 ||
    !in_array(
        $usuario["rol"],
        ["Administrador", "Coadministrador"],
        true
    )
) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit;
}

function escapar($valor) {
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES,
        "UTF-8"
    );
}

function fechaValida($fecha) {
    $objeto = DateTime::createFromFormat("!Y-m-d", $fecha);

    return $objeto &&
           $objeto->format("Y-m-d") === $fecha;
}

$errorFecha = "";
$errorConsulta = "";

$desde = $_GET["desde"] ?? "";
$hasta = $_GET["hasta"] ?? "";

if (!is_string($desde) || !is_string($hasta)) {
    $desde = "";
    $hasta = "";
    $errorFecha = "Los filtros de fecha no son válidos.";
}

if ($errorFecha === "") {

    if (
        ($desde !== "" && !fechaValida($desde)) ||
        ($hasta !== "" && !fechaValida($hasta))
    ) {
        $errorFecha = "Introduce fechas válidas.";

    } elseif (
        $desde !== "" &&
        $hasta !== "" &&
        $desde > $hasta
    ) {
        $errorFecha =
            "La fecha inicial no puede ser mayor que la fecha final.";
    }
}

$tarimas = [];
$ventas = [];
$clientesFrecuentes = [];

$totalTarimas = 0;
$totalActivas = 0;
$totalExistencias = 0;
$disponibles = 0;
$noDisponibles = 0;

$totalEntradas = 0;
$totalSalidas = 0;
$totalVentas = 0;
$importeVentas = 0;

$totalClientesFrecuentes = 0;
$totalComprasFrecuentes = 0;
$totalPiezasFrecuentes = 0;
$importeClientesFrecuentes = 0;

try {

    // Consultar existencias actuales

    $sql = "
        SELECT
            t.id_tarima,
            t.codigo,
            t.tipo,
            t.precio,
            t.inventario_inicial,

            COALESCE(a.total_altas, 0) AS entradas,

            COALESCE(v.total_ventas, 0) AS salidas,

            t.inventario_inicial
                + COALESCE(a.total_altas, 0)
                - COALESCE(v.total_ventas, 0) AS existencias

        FROM tarimas t

        LEFT JOIN (
            SELECT id_tarima, SUM(cantidad) AS total_altas
            FROM altas
            GROUP BY id_tarima
        ) a ON t.id_tarima = a.id_tarima

        LEFT JOIN (
            SELECT id_tarima, SUM(cantidad) AS total_ventas
            FROM ventas
            GROUP BY id_tarima
        ) v ON t.id_tarima = v.id_tarima

        WHERE t.activo = 1

        ORDER BY t.id_tarima ASC
    ";

    $tarimas = $conexion->query($sql)
        ->fetchAll(PDO::FETCH_ASSOC);

    $totalTarimas = (int)$conexion->query("
        SELECT COUNT(*) FROM tarimas
    ")->fetchColumn();

    $totalActivas = count($tarimas);

    foreach ($tarimas as $tarima) {

        $existencias = (int)$tarima["existencias"];

        $totalExistencias += $existencias;

        if ($existencias > 0) {
            $disponibles++;
        } else {
            $noDisponibles++;
        }
    }

    // Consultar movimientos por fechas

    if ($errorFecha === "") {

        $condiciones = [];
        $parametros = [];

        if ($desde !== "") {
            $condiciones[] = "fecha >= ?";
            $parametros[] = $desde . " 00:00:00";
        }

        if ($hasta !== "") {
            $condiciones[] = "DATE(fecha) <= ?";
            $parametros[] = $hasta;
        }

        $filtro = "";

        if (count($condiciones) > 0) {
            $filtro = " WHERE " .
                implode(" AND ", $condiciones);
        }

        // Total de entradas

        $consulta = $conexion->prepare("
            SELECT COALESCE(SUM(cantidad), 0)
            FROM altas
            $filtro
        ");

        $consulta->execute($parametros);
        $totalEntradas = $consulta->fetchColumn();

        // Resumen de ventas

        $consulta = $conexion->prepare("
            SELECT
                COUNT(*) AS operaciones,
                COALESCE(SUM(cantidad), 0) AS piezas,
                COALESCE(
                    SUM(cantidad * precio_unitario), 0
                ) AS importe

            FROM ventas
            $filtro
        ");

        $consulta->execute($parametros);
        $resumen = $consulta->fetch(PDO::FETCH_ASSOC);

        $totalVentas = $resumen["operaciones"];
        $totalSalidas = $resumen["piezas"];
        $importeVentas = $resumen["importe"];

        // Reporte detallado de ventas

        $filtroVentas = str_replace(
            "fecha",
            "v.fecha",
            $filtro
        );

        $consulta = $conexion->prepare("
            SELECT
                v.id_venta,
                v.fecha,
                t.codigo,
                t.tipo,
                v.cliente_texto,
                v.cantidad,
                v.precio_unitario,
                v.cantidad * v.precio_unitario AS importe,
                u.usuario

            FROM ventas v

            INNER JOIN tarimas t
                ON v.id_tarima = t.id_tarima

            INNER JOIN usuarios u
                ON v.id_usuario = u.id_usuario

            $filtroVentas

            ORDER BY v.fecha DESC, v.id_venta DESC
        ");

        $consulta->execute($parametros);
        $ventas = $consulta->fetchAll(PDO::FETCH_ASSOC);

        // =====================================
        // REPORTE DE CLIENTES FRECUENTES
        // =====================================

        $condicionesClientes = [
            "telefono IS NOT NULL",
            "telefono REGEXP '^[0-9]{10}$'",
            "TRIM(cliente_texto) <> ''",
            "id_venta NOT IN (7, 8, 9, 10)"
        ];

        $parametrosClientes = [];

        if ($desde !== "") {

            $condicionesClientes[] = "fecha >= ?";
            $parametrosClientes[] = $desde . " 00:00:00";
        }

        if ($hasta !== "") {

            $condicionesClientes[] = "DATE(fecha) <= ?";
            $parametrosClientes[] = $hasta;
        }

        $filtroClientes = implode(
            " AND ",
            $condicionesClientes
        );

        // Obtener compras ordenadas de la más reciente
        // a la más antigua para cada cliente.

        $consultaClientes = $conexion->prepare("
            SELECT
                id_venta,
                cliente_texto,
                telefono,
                cantidad,
                cantidad * precio_unitario AS importe,
                fecha

            FROM ventas

            WHERE $filtroClientes

            ORDER BY fecha DESC, id_venta DESC
        ");

        $consultaClientes->execute($parametrosClientes);

        $comprasClientes = $consultaClientes
            ->fetchAll(PDO::FETCH_ASSOC);

        $clientesAgrupados = [];

        foreach ($comprasClientes as $compra) {

            $telefono = $compra["telefono"];

            if (!isset($clientesAgrupados[$telefono])) {

                $clientesAgrupados[$telefono] = [

                    "cliente" => $compra["cliente_texto"],
                    "telefono" => $telefono,
                    "compras" => 0,
                    "piezas" => 0,
                    "importe" => 0,
                    "ultima_compra" => $compra["fecha"]
                ];
            }

            $clientesAgrupados[$telefono]["compras"]++;

            $clientesAgrupados[$telefono]["piezas"] +=
                (int)$compra["cantidad"];

            $clientesAgrupados[$telefono]["importe"] +=
                (float)$compra["importe"];
        }

        // Considerar frecuentes a los clientes
        // que tengan dos compras o más.

        foreach ($clientesAgrupados as $cliente) {

            if ($cliente["compras"] >= 2) {

                $clientesFrecuentes[] = $cliente;

                $totalComprasFrecuentes +=
                    $cliente["compras"];

                $totalPiezasFrecuentes +=
                    $cliente["piezas"];

                $importeClientesFrecuentes +=
                    $cliente["importe"];
            }
        }

        // Ordenar por número de compras.
        // En caso de empate, por importe acumulado.

        usort(
            $clientesFrecuentes,
            function ($a, $b) {

                if ($a["compras"] !== $b["compras"]) {

                    return $b["compras"] <=> $a["compras"];
                }

                if ($a["importe"] !== $b["importe"]) {

                    return $b["importe"] <=> $a["importe"];
                }

                return strcmp(
                    $b["ultima_compra"],
                    $a["ultima_compra"]
                );
            }
        );

        $totalClientesFrecuentes =
            count($clientesFrecuentes);
    }

} catch (PDOException $e) {

    error_log($e->getMessage());

    $errorConsulta =
        "No se pudieron consultar los reportes. Inténtalo nuevamente.";
}
?>

<!DOCTYPE html>
<html lang="es">
<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Reportes | Sistema OP</title>

<style>

* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
    font-family: Arial, sans-serif;
}

body {
    background: #F8F9FB;
    color: #212428;
}

header {
    background: #FFFFFF;
    min-height: 75px;
    padding: 18px 5%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid #E5E9F0;
    gap: 20px;
}

.logo {
    color: #0A56CF;
    font-size: 25px;
    font-weight: bold;
}

nav {
    display: flex;
    align-items: center;
    gap: 23px;
    flex-wrap: wrap;
}

nav a {
    color: #596B82;
    text-decoration: none;
    font-size: 14px;
}

nav a:hover,
nav a.activo {
    color: #0A56CF;
    font-weight: bold;
}

nav .salir {
    color: #B42318;
    font-weight: bold;
}

.contenedor {
    max-width: 1250px;
    margin: 35px auto;
    padding: 0 25px;
}

.encabezado {
    margin-bottom: 25px;
}

.encabezado h1 {
    font-size: 29px;
    margin-bottom: 8px;
}

.encabezado p {
    color: #596B82;
    font-size: 14px;
    line-height: 1.6;
}

.encabezado .usuario {
    margin-top: 10px;
    color: #24446F;
    font-size: 13px;
}

.titulo-seccion {
    font-size: 20px;
    margin-bottom: 18px;
}

.indicadores {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.indicadores-inventario {
    grid-template-columns: repeat(5, 1fr);
}

.indicador {
    background: #FFFFFF;
    border: 1px solid #DCE3EC;
    border-radius: 10px;
    padding: 20px;
    min-width: 0;
}

.indicador span {
    display: block;
    color: #596B82;
    font-size: 13px;
    margin-bottom: 10px;
}

.indicador strong {
    color: #0A56CF;
    font-size: 28px;
    overflow-wrap: anywhere;
}

.indicador .verde {
    color: #24652A;
}

.indicador .rojo {
    color: #B42318;
}

.panel {
    background: #FFFFFF;
    border: 1px solid #DCE3EC;
    border-radius: 13px;
    padding: 25px;
    margin-bottom: 25px;
}

.panel h2 {
    font-size: 20px;
    margin-bottom: 15px;
}

.grupo-botones {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}

.boton {
    display: inline-block;
    padding: 12px 20px;
    border-radius: 7px;
    color: #FFFFFF;
    text-decoration: none;
    font-weight: bold;
    font-size: 13px;
    border: none;
    cursor: pointer;
    text-align: center;
}

.boton-azul {
    background: #0A56CF;
}

.boton-azul:hover {
    background: #0846A8;
}

.boton-verde {
    background: #2D7C31;
}

.boton-verde:hover {
    background: #24652A;
}

.boton-neutro {
    background: #E9EEF5;
    color: #34445A;
}

.boton-neutro:hover {
    background: #DCE3EC;
}

.filtros {
    display: flex;
    align-items: flex-end;
    flex-wrap: wrap;
    gap: 15px;
    margin-bottom: 18px;
}

.campo {
    display: flex;
    flex-direction: column;
    gap: 9px;
    flex: 1;
    max-width: 250px;
}

.campo label {
    font-size: 14px;
    font-weight: bold;
}

.campo input {
    width: 100%;
    padding: 12px;
    border: 1px solid #C9D3E0;
    border-radius: 7px;
    font-size: 14px;
    background: #FFFFFF;
    color: #212428;
}

input:focus,
button:focus-visible,
a:focus-visible {
    outline: 2px solid #0A56CF;
    outline-offset: 2px;
}

.tabla-contenedor {
    width: 100%;
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

thead {
    background: #EAF0FA;
}

th {
    color: #24446F;
    font-size: 13px;
    text-align: left;
    padding: 15px 12px;
}

td {
    padding: 15px 12px;
    border-bottom: 1px solid #E5E9F0;
    font-size: 14px;
}

tbody tr:hover {
    background: #F8F9FB;
}

tfoot {
    background: #EAF0FA;
    color: #24446F;
}

.estado {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    background: #E8F4E8;
    color: #24652A;
    font-size: 12px;
    font-weight: bold;
}

.estado-no {
    background: #FDECEC;
    color: #B42318;
}

.sin-resultados {
    text-align: center;
    color: #596B82;
    padding: 35px;
    font-size: 14px;
}

.nota {
    color: #596B82;
    font-size: 13px;
    margin-top: 15px;
    margin-bottom: 15px;
    line-height: 1.6;
}

.error {
    background: #FDECEC;
    color: #B42318;
    border: 1px solid #F3B6B2;
    padding: 15px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-size: 14px;
}

.posicion {
    display: inline-block;
    background: #EAF0FA;
    color: #0A56CF;
    font-weight: bold;
    border-radius: 7px;
    padding: 7px 11px;
}

.cliente-destacado {
    background: #E8F4E8;
    color: #24652A;
    padding: 15px;
    border: 1px solid #B9DDBA;
    border-radius: 8px;
    margin-bottom: 20px;
    font-size: 14px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

#clientes-frecuentes {
    scroll-margin-top: 20px;
}

[hidden] {
    display: none !important;
}

@media screen and (max-width: 850px) {

    header {
        padding: 18px;
        flex-direction: column;
        align-items: flex-start;
        gap: 16px;
    }

    nav {
        gap: 15px;
    }

    .contenedor {
        padding: 0 15px;
    }

    .indicadores,
    .indicadores-inventario {
        grid-template-columns: repeat(2, 1fr);
    }

    .grupo-botones,
    .filtros {
        flex-direction: column;
        align-items: stretch;
    }

    .campo {
        max-width: none;
    }

    .boton {
        width: 100%;
    }

    .panel {
        padding: 15px;
    }
}

@media screen and (max-width: 400px) {

    .indicadores,
    .indicadores-inventario {
        grid-template-columns: 1fr;
    }
}

@page {
    size: A4 landscape;
    margin: 12mm;
}

@media print {

    nav,
    .no-imprimir {
        display: none !important;
    }

    body {
        background: #FFFFFF;
        color: #212428;
    }

    header {
        min-height: auto;
        padding: 0 0 10px;
        background: #FFFFFF;
    }

    .contenedor {
        max-width: none;
        margin: 10px 0;
        padding: 0;
    }

    .encabezado {
        margin-bottom: 12px;
    }

    .encabezado h1 {
        font-size: 22px;
    }

    .titulo-seccion,
    .panel h2 {
        font-size: 16px;
        margin-bottom: 10px;
    }

    .indicadores {
        gap: 8px;
        margin-bottom: 12px;
    }

    .indicador {
        padding: 10px;
        break-inside: avoid;
    }

    .indicador strong {
        font-size: 20px;
    }

    .indicador span {
        font-size: 11px;
    }

    .panel {
        padding: 12px;
        margin-bottom: 12px;
    }

    .tabla-contenedor {
        overflow: visible;
    }

    table {
        min-width: 0;
        width: 100%;
    }

    th,
    td {
        padding: 7px 5px;
        font-size: 10px;
        overflow-wrap: anywhere;
    }

    .estado {
        font-size: 10px;
        padding: 4px 6px;
    }

    thead {
        display: table-header-group;
    }

    tfoot {
        display: table-row-group;
    }

    tr {
        break-inside: avoid;
    }

    h1,
    h2 {
        break-after: avoid;
    }

    .nota {
        font-size: 11px;
        margin: 8px 0;
    }

    .cliente-destacado {
        font-size: 11px;
        padding: 10px;
        break-inside: avoid;
    }

    .posicion {
        padding: 4px 6px;
    }
}

</style>

</head>

<body>

<header>

    <div class="logo">Sistema OP</div>

    <nav>

        <a href="inicio.php">Inicio</a>

        <a href="tarimas.php">Tarimas</a>

        <a href="altas.php">Altas</a>

        <a href="ventas.php">Ventas</a>

        <a href="reportes.php"
           class="activo"
           aria-current="page">
            Reportes
        </a>

        <a href="cerrar_sesion.php" class="salir">
            Cerrar sesión
        </a>

    </nav>

</header>

<main class="contenedor">

    <section class="encabezado">

        <h1>Reportes</h1>

        <p>
            Consulta las existencias actuales, los movimientos
            registrados y los clientes frecuentes del sistema.
        </p>

        <p class="usuario">

            Usuario:

            <strong>
                <?= escapar($usuario["usuario"]) ?>
            </strong>

            |

            Rol:

            <strong>
                <?= escapar($usuario["rol"]) ?>
            </strong>

        </p>

    </section>

    <div class="grupo-botones no-imprimir">

        <a href="inicio.php"
           class="boton boton-neutro">

            REGRESAR AL INICIO

        </a>

        <?php if (!$errorConsulta && !$errorFecha): ?>

            <a href="#clientes-frecuentes"
               class="boton boton-verde">

                CLIENTES FRECUENTES

            </a>

            <button type="button"
                    class="boton boton-azul"
                    onclick="window.print()">

                IMPRIMIR REPORTE

            </button>

        <?php endif; ?>

    </div>

    <?php if ($errorConsulta): ?>

        <div class="error" role="alert">

            <?= escapar($errorConsulta) ?>

        </div>

    <?php else: ?>

    <h2 class="titulo-seccion">

        Resumen del inventario actual

    </h2>

    <section class="indicadores indicadores-inventario"
             aria-label="Resumen del inventario">

        <div class="indicador">

            <span>Tarimas registradas</span>

            <strong><?= $totalTarimas ?></strong>

        </div>

        <div class="indicador">

            <span>Tarimas activas</span>

            <strong><?= $totalActivas ?></strong>

        </div>

        <div class="indicador">

            <span>Existencias totales</span>

            <strong>

                <?= number_format($totalExistencias) ?>

            </strong>

        </div>

        <div class="indicador">

            <span>Registros disponibles</span>

            <strong class="verde">

                <?= $disponibles ?>

            </strong>

        </div>

        <div class="indicador">

            <span>Registros sin existencias</span>

            <strong class="rojo">

                <?= $noDisponibles ?>

            </strong>

        </div>

    </section>

    <section class="panel">

        <h2>Reporte de existencias por tarima</h2>

        <p class="nota">

            Existencias = inventario inicial + entradas − salidas.
            Solo se muestran las tarimas activas.

        </p>

        <div class="tabla-contenedor">

            <table>

                <thead>

                    <tr>

                        <th scope="col">Código</th>
                        <th scope="col">Tipo de tarima</th>
                        <th scope="col">Inv. inicial</th>
                        <th scope="col">Entradas</th>
                        <th scope="col">Salidas</th>
                        <th scope="col">Existencia</th>
                        <th scope="col">Precio</th>
                        <th scope="col">Estado</th>

                    </tr>

                </thead>

                <tbody>

                <?php if (empty($tarimas)): ?>

                    <tr>

                        <td colspan="8"
                            class="sin-resultados">

                            No hay tarimas activas registradas.

                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($tarimas as $t): ?>

                        <tr>

                            <td><?= escapar($t["codigo"]) ?></td>

                            <td><?= escapar($t["tipo"]) ?></td>

                            <td>
                                <?= escapar($t["inventario_inicial"]) ?>
                            </td>

                            <td><?= escapar($t["entradas"]) ?></td>

                            <td><?= escapar($t["salidas"]) ?></td>

                            <td>

                                <strong>
                                    <?= escapar($t["existencias"]) ?>
                                </strong>

                            </td>

                            <td>

                                $<?= number_format(
                                    (float)$t["precio"], 2
                                ) ?>

                            </td>

                            <td>

                                <?php if ((int)$t["existencias"] > 0): ?>

                                    <span class="estado">

                                        Disponible

                                    </span>

                                <?php elseif ((int)$t["existencias"] < 0): ?>

                                    <span class="estado estado-no">

                                        Revisar inventario

                                    </span>

                                <?php else: ?>

                                    <span class="estado estado-no">

                                        Sin existencias

                                    </span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p class="nota">

            Las tarimas eliminadas conservan su historial
            en la base de datos.

        </p>

    </section>

    <section class="panel">

        <h2>Consulta de movimientos por fecha</h2>

        <form method="GET"
              action="reportes.php"
              id="formFiltros"
              class="filtros no-imprimir">

            <div class="campo">

                <label for="desde">Fecha inicial</label>

                <input type="date"
                       id="desde"
                       name="desde"
                       value="<?= escapar($desde) ?>">

            </div>

            <div class="campo">

                <label for="hasta">Fecha final</label>

                <input type="date"
                       id="hasta"
                       name="hasta"
                       value="<?= escapar($hasta) ?>">

            </div>

            <button type="submit"
                    class="boton boton-verde">

                CONSULTAR

            </button>

            <a href="reportes.php"
               class="boton boton-neutro">

                LIMPIAR FILTROS

            </a>

        </form>

        <div id="errorFecha"
             class="error"
             role="alert"
             hidden>

        </div>

        <?php if ($errorFecha): ?>

            <div class="error" role="alert">

                <?= escapar($errorFecha) ?>

            </div>

        <?php else: ?>

            <p class="nota">

                <strong>Periodo:</strong>

                <?= $desde !== ""
                    ? escapar($desde)
                    : "Desde el primer registro" ?>

                hasta

                <?= $hasta !== ""
                    ? escapar($hasta)
                    : "el último registro" ?>.

            </p>

            <p class="nota">

                El filtro afecta a los movimientos,
                ventas y clientes frecuentes.
                Las existencias siempre muestran
                el inventario actual.

            </p>

        <?php endif; ?>

    </section>

    <?php if (!$errorFecha): ?>

    <section class="indicadores"
             aria-label="Resumen de movimientos">

        <div class="indicador">

            <span>Piezas ingresadas</span>

            <strong>

                <?= number_format($totalEntradas) ?>

            </strong>

        </div>

        <div class="indicador">

            <span>Piezas vendidas</span>

            <strong>

                <?= number_format($totalSalidas) ?>

            </strong>

        </div>

        <div class="indicador">

            <span>Operaciones de venta</span>

            <strong>

                <?= number_format($totalVentas) ?>

            </strong>

        </div>

        <div class="indicador">

            <span>Importe total de ventas</span>

            <strong class="verde">

                $<?= number_format($importeVentas, 2) ?>

            </strong>

        </div>

    </section>

    <section class="panel">

        <h2>Reporte detallado de ventas</h2>

        <p class="nota">

            Mostrando <?= count($ventas) ?>
            operaciones de venta.

        </p>

        <div class="tabla-contenedor">

            <table>

                <thead>

                    <tr>

                        <th scope="col">ID</th>
                        <th scope="col">Fecha</th>
                        <th scope="col">Código</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Cliente</th>
                        <th scope="col">Cantidad</th>
                        <th scope="col">Precio unitario</th>
                        <th scope="col">Importe</th>
                        <th scope="col">Usuario</th>

                    </tr>

                </thead>

                <tbody>

                <?php if (empty($ventas)): ?>

                    <tr>

                        <td colspan="9"
                            class="sin-resultados">

                            No se encontraron ventas
                            en el periodo seleccionado.

                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($ventas as $v): ?>

                        <tr>

                            <td><?= escapar($v["id_venta"]) ?></td>

                            <td><?= escapar($v["fecha"]) ?></td>

                            <td><?= escapar($v["codigo"]) ?></td>

                            <td><?= escapar($v["tipo"]) ?></td>

                            <td><?= escapar($v["cliente_texto"]) ?></td>

                            <td><?= escapar($v["cantidad"]) ?></td>

                            <td>

                                $<?= number_format(
                                    (float)$v["precio_unitario"], 2
                                ) ?>

                            </td>

                            <td>

                                $<?= number_format(
                                    (float)$v["importe"], 2
                                ) ?>

                            </td>

                            <td><?= escapar($v["usuario"]) ?></td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

                <tfoot>

                    <tr>

                        <td colspan="7">

                            <strong>Total del periodo</strong>

                        </td>

                        <td>

                            <strong>

                                $<?= number_format($importeVentas, 2) ?>

                            </strong>

                        </td>

                        <td></td>

                    </tr>

                </tfoot>

            </table>

        </div>

    </section>

    <!-- APARTADO DE CLIENTES FRECUENTES -->

    <section id="clientes-frecuentes">

        <h2 class="titulo-seccion">

            Resumen de clientes frecuentes

        </h2>

        <div class="indicadores">

            <div class="indicador">

                <span>Clientes frecuentes</span>

                <strong>

                    <?= number_format($totalClientesFrecuentes) ?>

                </strong>

            </div>

            <div class="indicador">

                <span>Compras realizadas</span>

                <strong>

                    <?= number_format($totalComprasFrecuentes) ?>

                </strong>

            </div>

            <div class="indicador">

                <span>Tarimas adquiridas</span>

                <strong>

                    <?= number_format($totalPiezasFrecuentes) ?>

                </strong>

            </div>

            <div class="indicador">

                <span>Importe acumulado</span>

                <strong class="verde">

                    $<?= number_format(
                        $importeClientesFrecuentes, 2
                    ) ?>

                </strong>

            </div>

        </div>

        <section class="panel">

            <h2>Reporte de clientes frecuentes</h2>

            <p class="nota">

                Identifica a los clientes que han realizado
                dos compras o más durante el periodo seleccionado,
                utilizando su número telefónico para agrupar
                sus operaciones.

            </p>

            <?php if (!empty($clientesFrecuentes)): ?>

                <div class="cliente-destacado">

                    <strong>
                        Cliente con mayor frecuencia de compra:
                    </strong>

                    <?= escapar(
                        $clientesFrecuentes[0]["cliente"]
                    ) ?>

                    <br>

                    Compras realizadas:

                    <strong>

                        <?= number_format(
                            $clientesFrecuentes[0]["compras"]
                        ) ?>

                    </strong>

                    |

                    Importe acumulado:

                    <strong>

                        $<?= number_format(
                            $clientesFrecuentes[0]["importe"], 2
                        ) ?>

                    </strong>

                </div>

            <?php endif; ?>

            <div class="tabla-contenedor">

                <table>

                    <thead>

                        <tr>

                            <th scope="col">Posición</th>
                            <th scope="col">Cliente</th>
                            <th scope="col">Teléfono</th>
                            <th scope="col">Compras</th>
                            <th scope="col">Tarimas adquiridas</th>
                            <th scope="col">Importe acumulado</th>
                            <th scope="col">Última compra</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (empty($clientesFrecuentes)): ?>

                        <tr>

                            <td colspan="7"
                                class="sin-resultados">

                                Todavía no hay clientes frecuentes
                                en el periodo seleccionado.

                                <br><br>

                                Los clientes aparecerán automáticamente
                                cuando registren dos compras o más
                                con el mismo número telefónico válido.

                            </td>

                        </tr>

                    <?php else: ?>

                        <?php foreach (
                            $clientesFrecuentes as $indice => $cliente
                        ): ?>

                            <tr>

                                <td>

                                    <span class="posicion">

                                        <?= $indice + 1 ?>

                                    </span>

                                </td>

                                <td>

                                    <strong>

                                        <?= escapar($cliente["cliente"]) ?>

                                    </strong>

                                </td>

                                <td>

                                    <?= escapar($cliente["telefono"]) ?>

                                </td>

                                <td>

                                    <?= number_format(
                                        $cliente["compras"]
                                    ) ?>

                                </td>

                                <td>

                                    <?= number_format(
                                        $cliente["piezas"]
                                    ) ?>

                                </td>

                                <td>

                                    $<?= number_format(
                                        $cliente["importe"], 2
                                    ) ?>

                                </td>

                                <td>

                                    <?= escapar(
                                        $cliente["ultima_compra"]
                                    ) ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                    <tfoot>

                        <tr>

                            <td colspan="3">

                                <strong>Total de clientes frecuentes</strong>

                            </td>

                            <td>

                                <strong>

                                    <?= number_format(
                                        $totalComprasFrecuentes
                                    ) ?>

                                </strong>

                            </td>

                            <td>

                                <strong>

                                    <?= number_format(
                                        $totalPiezasFrecuentes
                                    ) ?>

                                </strong>

                            </td>

                            <td>

                                <strong>

                                    $<?= number_format(
                                        $importeClientesFrecuentes, 2
                                    ) ?>

                                </strong>

                            </td>

                            <td></td>

                        </tr>

                    </tfoot>

                </table>

            </div>

            <p class="nota">

                Este reporte permite reconocer la fidelidad
                de los clientes y apoyar al propietario
                en la toma de decisiones relacionadas con
                promociones, descuentos, reconocimientos
                u obsequios.

            </p>

            <p class="nota">

                Las ventas antiguas sin teléfono válido y las
                ventas de prueba con ID 7, 8, 9 y 10 no se consideran
                en este apartado. Sus registros se conservan
                en el historial general de ventas.

            </p>

            <p class="nota">

                Se utiliza el nombre registrado en la compra
                más reciente de cada número telefónico.
                Si diferentes clientes comparten un teléfono,
                sus compras se agruparán en un mismo registro.

            </p>

            <div class="grupo-botones no-imprimir">

                <a href="#"
                   class="boton boton-neutro">

                    VOLVER ARRIBA

                </a>

                <button type="button"
                        class="boton boton-azul"
                        onclick="window.print()">

                    IMPRIMIR REPORTE COMPLETO

                </button>

            </div>

        </section>

    </section>

    <?php endif; ?>

    <?php endif; ?>

</main>

<script>

const formulario = document.getElementById("formFiltros");
const desde = document.getElementById("desde");
const hasta = document.getElementById("hasta");
const errorFecha = document.getElementById("errorFecha");

if (formulario) {

    formulario.addEventListener("submit", function(evento) {

        errorFecha.hidden = true;

        if (
            desde.value !== "" &&
            hasta.value !== "" &&
            desde.value > hasta.value
        ) {

            evento.preventDefault();

            errorFecha.textContent =
                "La fecha inicial no puede ser mayor que la fecha final.";

            errorFecha.hidden = false;

            hasta.focus();
        }

    });

    [desde, hasta].forEach(function(campo) {

        campo.addEventListener("input", function() {

            errorFecha.hidden = true;

        });

    });

}

</script>

</body>
</html>