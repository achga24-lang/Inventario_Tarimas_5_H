
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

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

$consulta = $conexion->query($sql);
$tarimas = $consulta->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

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
    padding: 0 5%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid #E5E9F0;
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
    align-items: end;
    gap: 15px;
    margin-bottom: 25px;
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

.busqueda input {
    width: 100%;
    padding: 12px;
    border: 1px solid #C9D3E0;
    border-radius: 7px;
    font-size: 14px;
}

input:focus {
    outline: 3px solid #0A56CF;
    outline-offset: 2px;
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

.acciones a.eliminar {
    color: #B42318;
}

.nota {
    color: #596B82;
    font-size: 13px;
    margin-top: 25px;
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

    .barra-acciones {
        flex-direction: column;
        align-items: stretch;
    }

    .busqueda {
        max-width: none;
    }

    .boton {
        width: 100%;
    }

    .panel {
        padding: 15px;
    }
}
</style>
</head>

<body>

<header>
    <div class="logo">Sistema OP</div>

    <nav>
        <a href="inicio.php">Inicio</a>
        <a href="tarimas.php" class="activo">Tarimas</a>
        <a href="altas.php">Altas</a>
        <a href="ventas.php">Ventas</a>
        <a href="#" aria-disabled="true">Clientes (V2)</a>
        <a href="#" aria-disabled="true">Reportes (V2)</a>
        <a href="cerrar_sesion.php" class="salir">Cerrar sesión</a>
    </nav>
</header>

<main class="contenedor">

    <section class="encabezado">
        <h1>Tarimas / Existencias</h1>
        <p>Consulta de existencias por tipo de tarima.</p>
    </section>

    <section class="panel">

        <div class="barra-acciones">

            <div class="busqueda">
                <label for="buscar">Buscar tarima o código</label>
                <input
                    type="text"
                    id="buscar"
                    placeholder="Buscar por código o tipo..."
                    onkeyup="buscarTarima()"
                >
            </div>

            <a href="altas.php" class="boton boton-naranja">
                + REGISTRAR ENTRADA
            </a>

        </div>

        <div class="tabla-contenedor">

            <table id="tablaTarimas">

                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Tipo de tarima</th>
                        <th>Inv. inicial</th>
                        <th>Entradas</th>
                        <th>Salidas</th>
                        <th>Existencia</th>
                        <th>Precio</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($tarimas as $tarima): ?>

                    <tr>
                        <td>
                            <?php echo htmlspecialchars($tarima["codigo"]); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($tarima["tipo"]); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($tarima["inventario_inicial"]); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($tarima["total_altas"]); ?>
                        </td>

                        <td>
                            <?php echo htmlspecialchars($tarima["total_ventas"]); ?>
                        </td>

                        <td>
                            <strong>
                                <?php echo htmlspecialchars($tarima["existencias"]); ?>
                            </strong>
                        </td>

                        <td>
                            $<?php echo number_format((float)$tarima["precio"], 2); ?>
                        </td>

                        <td>
                            <?php if ((int)$tarima["existencias"] > 0): ?>
                                <span class="estado">Disponible</span>
                            <?php else: ?>
                                <span class="estado estado-no">Sin existencias</span>
                            <?php endif; ?>
                        </td>

                        <td class="acciones">
                            <a href="editar_tarima.php?id=<?php echo (int)$tarima["id_tarima"]; ?>">
                                Editar
                            </a>

                            |

                            <a
                                class="eliminar"
                                href="eliminar_tarima.php?id=<?php echo (int)$tarima["id_tarima"]; ?>"
                            >
                                Eliminar
                            </a>
                        </td>
                    </tr>

                <?php endforeach; ?>

                <?php if (count($tarimas) === 0): ?>
                    <tr>
                        <td colspan="9">No hay tarimas registradas.</td>
                    </tr>
                <?php endif; ?>

                </tbody>
            </table>

        </div>

        <p class="nota">
            La existencia se calcula: inventario inicial + entradas − salidas.
        </p>

    </section>

</main>

<script>
function buscarTarima() {
    const filtro = document.getElementById("buscar").value.toLowerCase();
    const filas = document.querySelectorAll("#tablaTarimas tbody tr");

    filas.forEach(function(fila) {
        fila.style.display = fila.textContent.toLowerCase().includes(filtro)
            ? ""
            : "none";
    });
}
</script>

</body>
</html>
