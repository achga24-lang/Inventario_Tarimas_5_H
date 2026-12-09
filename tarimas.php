
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

// Validar permisos del usuario
$validar = $conexion->prepare(
    "SELECT usuario, rol, activo
     FROM usuarios
     WHERE id_usuario = ?"
);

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

$error = "";
$tarimas = [];

// Consultar inventario activo
$sql = "
    SELECT
        t.id_tarima,
        t.codigo,
        t.tipo,
        t.inventario_inicial,
        t.precio,
        t.estado_disponibilidad,

        COALESCE(a.total_altas, 0) AS total_altas,

        COALESCE(v.total_ventas, 0) AS total_ventas,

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

try {

    $consulta = $conexion->query($sql);
    $tarimas = $consulta->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {

    error_log($e->getMessage());

    $error = "No se pudo consultar el inventario. Inténtalo nuevamente.";
}

// Calcular indicadores
$totalTipos = count($tarimas);
$totalExistencias = 0;
$totalDisponibles = 0;
$totalAgotadas = 0;

foreach ($tarimas as $tarima) {

    $existencias = (int)$tarima["existencias"];

    $totalExistencias += $existencias;

    if ($existencias > 0) {
        $totalDisponibles++;
    } else {
        $totalAgotadas++;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Tarimas / Existencias | Sistema OP</title>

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

.usuario {
    margin-top: 10px;
    color: #24446F;
    font-size: 13px;
}

.indicadores {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    margin-bottom: 25px;
}

.indicador {
    background: #FFFFFF;
    border: 1px solid #DCE3EC;
    border-radius: 10px;
    padding: 20px;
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
    min-height: 420px;
}

.barra-acciones {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 15px;
    margin-bottom: 20px;
}

.busqueda {
    flex: 1;
    max-width: 430px;
}

.busqueda label {
    display: block;
    font-size: 14px;
    font-weight: bold;
    margin-bottom: 9px;
}

.campo-busqueda {
    display: flex;
    gap: 8px;
}

.busqueda input {
    width: 100%;
    min-width: 0;
    padding: 12px;
    border: 1px solid #C9D3E0;
    border-radius: 7px;
    font-size: 14px;
}

input:focus {
    outline: 2px solid #0A56CF;
    outline-offset: 2px;
}

.limpiar {
    background: #E9EEF5;
    color: #34445A;
    border: none;
    border-radius: 7px;
    padding: 10px;
    font-size: 12px;
    font-weight: bold;
    cursor: pointer;
}

.limpiar:hover {
    background: #DCE3EC;
}

.grupo-botones {
    display: flex;
    gap: 12px;
    flex-wrap: wrap;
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

.boton-naranja {
    background: #B45309;
}

.boton-naranja:hover {
    background: #92400E;
}

.resultados {
    color: #596B82;
    font-size: 13px;
    margin-bottom: 15px;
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

.acciones {
    white-space: nowrap;
}

.acciones a {
    color: #0A56CF;
    text-decoration: none;
    font-weight: bold;
    font-size: 13px;
}

.acciones a:hover {
    text-decoration: underline;
}

.acciones a.eliminar {
    color: #B42318;
}

.separador {
    color: #C9D3E0;
    margin: 0 5px;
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
    margin-top: 25px;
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

@media (max-width: 850px) {

    header {
        padding: 18px;
        flex-direction: column;
        align-items: flex-start;
        gap: 16px;
    }

    nav {
        flex-wrap: wrap;
        gap: 15px;
    }

    .contenedor {
        padding: 0 15px;
    }

    .indicadores {
        grid-template-columns: repeat(2, 1fr);
    }

    .barra-acciones {
        flex-direction: column;
        align-items: stretch;
    }

    .busqueda {
        max-width: none;
    }

    .grupo-botones {
        flex-direction: column;
    }

    .boton {
        width: 100%;
    }

    .panel {
        padding: 15px;
    }
}

@media (max-width: 400px) {

    .indicadores {
        grid-template-columns: 1fr;
    }

}

</style>
</head>

<body>

<header>

    <div class="logo">Sistema OP</div>

    <nav>

        <a href="inicio.php">Inicio</a>

        <a href="tarimas.php" class="activo">
            Tarimas
        </a>

        <a href="altas.php">Altas</a>

        <a href="ventas.php">Ventas</a>

        <a href="reportes.php">Reportes</a>

        <a href="cerrar_sesion.php" class="salir">
            Cerrar sesión
        </a>

    </nav>

</header>

<main class="contenedor">

    <section class="encabezado">

        <h1>Tarimas / Existencias</h1>

        <p>
            Consulta y administra las existencias
            por tipo de tarima.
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

    <?php if (!$error): ?>

        <section class="indicadores"
                 aria-label="Resumen del inventario">

            <div class="indicador">

                <span>Tarimas registradas activas</span>

                <strong>
                    <?= escapar($totalTipos) ?>
                </strong>

            </div>

            <div class="indicador">

                <span>Total de piezas en existencia</span>

                <strong>
                    <?= escapar($totalExistencias) ?>
                </strong>

            </div>

            <div class="indicador">

                <span>Registros disponibles</span>

                <strong class="verde">
                    <?= escapar($totalDisponibles) ?>
                </strong>

            </div>

            <div class="indicador">

                <span>Registros sin existencias</span>

                <strong class="rojo">
                    <?= escapar($totalAgotadas) ?>
                </strong>

            </div>

        </section>

    <?php endif; ?>

    <section class="panel">

        <?php if ($error): ?>

            <div class="error" role="alert">
                <?= escapar($error) ?>
            </div>

        <?php endif; ?>

        <div class="barra-acciones">

            <div class="busqueda">

                <label for="buscar">
                    Buscar tarima o código
                </label>

                <div class="campo-busqueda">

                    <input type="search"
                           id="buscar"
                           maxlength="50"
                           autocomplete="off"
                           placeholder="Buscar por código o tipo...">

                    <button type="button"
                            id="limpiar"
                            class="limpiar">

                        Limpiar

                    </button>

                </div>

            </div>

            <div class="grupo-botones">

                <a href="agregar_tarima.php"
                   class="boton boton-azul">

                    + NUEVA TARIMA

                </a>

                <a href="altas.php"
                   class="boton boton-naranja">

                    + REGISTRAR ENTRADA

                </a>

            </div>

        </div>

        <?php if (!$error): ?>

            <p class="resultados"
               id="contadorResultados"
               aria-live="polite">

                Mostrando <?= escapar($totalTipos) ?>
                de <?= escapar($totalTipos) ?> registros.

            </p>

        <?php endif; ?>

        <div class="tabla-contenedor">

            <table id="tablaTarimas">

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
                        <th scope="col">Acciones</th>

                    </tr>

                </thead>

                <tbody>

                <?php foreach ($tarimas as $tarima): ?>

                    <tr class="fila-tarima">

                        <td class="codigo-tarima">

                            <?= escapar($tarima["codigo"]) ?>

                        </td>

                        <td class="tipo-tarima">

                            <?= escapar($tarima["tipo"]) ?>

                        </td>

                        <td>

                            <?= escapar(
                                $tarima["inventario_inicial"]
                            ) ?>

                        </td>

                        <td>

                            <?= escapar(
                                $tarima["total_altas"]
                            ) ?>

                        </td>

                        <td>

                            <?= escapar(
                                $tarima["total_ventas"]
                            ) ?>

                        </td>

                        <td>

                            <strong>

                                <?= escapar(
                                    $tarima["existencias"]
                                ) ?>

                            </strong>

                        </td>

                        <td>

                            $<?= number_format(
                                (float)$tarima["precio"],
                                2
                            ) ?>

                        </td>

                        <td>

                            <?php if (
                                (int)$tarima["existencias"] > 0
                            ): ?>

                                <span class="estado">
                                    Disponible
                                </span>

                            <?php elseif (
                                (int)$tarima["existencias"] < 0
                            ): ?>

                                <span class="estado estado-no">
                                    Revisar inventario
                                </span>

                            <?php else: ?>

                                <span class="estado estado-no">
                                    Sin existencias
                                </span>

                            <?php endif; ?>

                        </td>

                        <td class="acciones">

                            <a href="editar_tarima.php?id=<?= (int)$tarima["id_tarima"] ?>">

                                Editar

                            </a>

                            <span class="separador">|</span>

                            <a class="eliminar"
                               href="eliminar_tarima.php?id=<?= (int)$tarima["id_tarima"] ?>">

                                Eliminar

                            </a>

                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (!$error): ?>

                    <tr id="sinResultados"
                        <?= $totalTipos > 0 ? "hidden" : "" ?>>

                        <td colspan="9"
                            class="sin-resultados">

                            <?= $totalTipos === 0
                                ? "No hay tarimas activas registradas."
                                : "No se encontraron tarimas que coincidan con la búsqueda."
                            ?>

                        </td>

                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <p class="nota">

            La existencia se calcula:
            inventario inicial + entradas − salidas.

            <br>

            Solo se muestran los registros activos.
            Las tarimas eliminadas conservan su historial
            en la base de datos.

        </p>

    </section>

</main>

<script>

const buscar = document.getElementById("buscar");

const limpiar = document.getElementById("limpiar");

const filas = document.querySelectorAll(
    "#tablaTarimas .fila-tarima"
);

const sinResultados =
    document.getElementById("sinResultados");

const contador =
    document.getElementById("contadorResultados");

function normalizar(texto) {

    return texto
        .toLowerCase()
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .trim();
}

function buscarTarima() {

    const filtro = normalizar(buscar.value);

    let encontrados = 0;

    filas.forEach(function(fila) {

        const codigo = normalizar(
            fila.querySelector(".codigo-tarima").textContent
        );

        const tipo = normalizar(
            fila.querySelector(".tipo-tarima").textContent
        );

        const coincide =
            codigo.includes(filtro) ||
            tipo.includes(filtro);

        fila.hidden = !coincide;

        if (coincide) {
            encontrados++;
        }
    });

    if (sinResultados) {

        sinResultados.hidden = encontrados !== 0;

    }

    if (contador) {

        contador.textContent =
            "Mostrando " + encontrados +
            " de " + filas.length +
            " registros.";
    }
}

buscar.addEventListener("input", buscarTarima);

limpiar.addEventListener("click", function() {

    buscar.value = "";

    buscarTarima();

    buscar.focus();
});

buscarTarima();

</script>

</body>
</html>