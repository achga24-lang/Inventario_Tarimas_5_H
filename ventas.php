
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

$mensaje = $_SESSION["mensaje_venta"] ?? "";
unset($_SESSION["mensaje_venta"]);

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $id_tarima = (int)($_POST["id_tarima"] ?? 0);
    $cantidad = (int)($_POST["cantidad"] ?? 0);
    $cliente = trim($_POST["cliente_texto"] ?? "");

    try {
        if ($id_tarima <= 0 || $cantidad <= 0 || $cliente === "") {
            throw new Exception("Completa todos los campos correctamente.");
        }

        $conexion->beginTransaction();

        $consulta = $conexion->prepare(
            "SELECT id_tarima, codigo, tipo, precio, inventario_inicial
             FROM tarimas
             WHERE id_tarima = ? AND activo = 1
             FOR UPDATE"
        );

        $consulta->execute([$id_tarima]);
        $tarima = $consulta->fetch(PDO::FETCH_ASSOC);

        if (!$tarima) {
            throw new Exception("La tarima seleccionada no existe.");
        }

        $consultaAltas = $conexion->prepare(
            "SELECT COALESCE(SUM(cantidad), 0)
             FROM altas
             WHERE id_tarima = ?"
        );

        $consultaAltas->execute([$id_tarima]);
        $totalAltas = (int)$consultaAltas->fetchColumn();

        $consultaVentas = $conexion->prepare(
            "SELECT COALESCE(SUM(cantidad), 0)
             FROM ventas
             WHERE id_tarima = ?"
        );

        $consultaVentas->execute([$id_tarima]);
        $totalVentas = (int)$consultaVentas->fetchColumn();

        $existencias = (int)$tarima["inventario_inicial"]
                     + $totalAltas
                     - $totalVentas;

        if ($cantidad > $existencias) {
            throw new Exception(
                "No hay suficientes existencias. Disponibles: " . $existencias
            );
        }

        $precio = (float)$tarima["precio"];

        $insertar = $conexion->prepare(
            "INSERT INTO ventas
            (id_tarima, id_usuario, cantidad, precio_unitario, cliente_texto, fecha)
            VALUES (?, ?, ?, ?, ?, NOW())"
        );

        $insertar->execute([
            $id_tarima,
            $_SESSION["id_usuario"],
            $cantidad,
            $precio,
            $cliente
        ]);

        $conexion->commit();

        $_SESSION["mensaje_venta"] = "Venta registrada correctamente.";
        header("Location: ventas.php");
        exit;

    } catch (PDOException $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        $mensaje = "Error de base de datos: " . $e->getMessage();

    } catch (Exception $e) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        $mensaje = $e->getMessage();
    }
}

$sqlTarimas = "
    SELECT
        t.id_tarima,
        t.codigo,
        t.tipo,
        t.precio,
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
    ORDER BY t.id_tarima
";

$tarimas = $conexion->query($sqlTarimas)->fetchAll(PDO::FETCH_ASSOC);

$sqlHistorial = "
    SELECT
        v.id_venta,
        t.codigo,
        t.tipo,
        v.cantidad,
        v.precio_unitario,
        v.cliente_texto,
        v.fecha,
        u.usuario
    FROM ventas v
    INNER JOIN tarimas t ON v.id_tarima = t.id_tarima
    INNER JOIN usuarios u ON v.id_usuario = u.id_usuario
    ORDER BY v.id_venta DESC
";

$historial = $conexion->query($sqlHistorial)->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ventas | Sistema OP</title>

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
    justify-content: space-between;
    align-items: center;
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
    gap: 22px;
}

nav a {
    text-decoration: none;
    color: #596B82;
    font-size: 14px;
}

nav a:hover {
    color: #0A56CF;
}

nav a.activo {
    color: #2D7C31;
    font-weight: bold;
}

nav .salir {
    color: #B42318;
    font-weight: bold;
}

.contenedor {
    max-width: 1200px;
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
    border-radius: 12px;
    padding: 28px;
    margin-bottom: 28px;
}

.panel h2 {
    font-size: 21px;
    margin-bottom: 25px;
}

.formulario {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 22px;
}

.campo {
    display: flex;
    flex-direction: column;
    gap: 9px;
}

.campo.completo {
    grid-column: 1 / -1;
}

label {
    font-size: 14px;
    font-weight: bold;
}

input, select {
    width: 100%;
    padding: 13px;
    border: 1px solid #C9D3E0;
    border-radius: 7px;
    background: #FFFFFF;
    font-size: 14px;
    color: #212428;
}

input:focus, select:focus {
    outline: 3px solid #2D7C31;
    outline-offset: 2px;
}

.ayuda {
    color: #596B82;
    font-size: 12px;
}

.boton {
    grid-column: 1 / -1;
    background: #2D7C31;
    color: #FFFFFF;
    border: none;
    border-radius: 7px;
    padding: 15px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
}

.boton:hover {
    background: #24652A;
}

.mensaje {
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-size: 14px;
}

.exito {
    background: #E8F4E8;
    color: #24652A;
    border: 1px solid #B9DDBA;
}

.error {
    background: #FDECEC;
    color: #B42318;
    border: 1px solid #F3B6B2;
}

.tabla-contenedor {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 850px;
}

thead {
    background: #EAF2EA;
}

th {
    color: #285D2B;
    text-align: left;
    padding: 15px 12px;
    font-size: 13px;
}

td {
    padding: 14px 12px;
    border-bottom: 1px solid #E5E9F0;
    font-size: 13px;
}

tbody tr:hover {
    background: #F8F9FB;
}

.volver {
    display: inline-block;
    color: #0A56CF;
    text-decoration: none;
    font-weight: bold;
    margin-top: 5px;
}

.volver:hover {
    text-decoration: underline;
}

@media (max-width: 800px) {
    header {
        padding: 18px;
        flex-direction: column;
        align-items: flex-start;
        gap: 15px;
    }

    nav {
        flex-wrap: wrap;
        gap: 14px;
    }

    .contenedor {
        padding: 0 15px;
    }

    .formulario {
        grid-template-columns: 1fr;
    }

    .campo.completo,
    .boton {
        grid-column: auto;
    }

    .panel {
        padding: 18px;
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
        <a href="ventas.php" class="activo">Ventas</a>
        <a href="#" aria-disabled="true">Clientes (V2)</a>
        <a href="#" aria-disabled="true">Reportes (V2)</a>
        <a href="cerrar_sesion.php" class="salir">Cerrar sesión</a>
    </nav>
</header>

<main class="contenedor">

    <section class="encabezado">
        <h1>Registro de ventas</h1>
        <p>Registra las salidas de tarimas y consulta el historial de ventas.</p>
    </section>

    <section class="panel">

        <h2>Registrar nueva venta</h2>

        <?php if ($mensaje !== ""): ?>
            <div class="mensaje <?= (
                strpos($mensaje, "correctamente") !== false
            ) ? "exito" : "error" ?>">
                <?= htmlspecialchars($mensaje) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="ventas.php" class="formulario">

            <div class="campo completo">
                <label for="id_tarima">Seleccionar tipo de tarima</label>

                <select name="id_tarima" id="id_tarima" required>
                    <option value="">Selecciona una tarima</option>

                    <?php foreach ($tarimas as $tarima): ?>
                        <option
                            value="<?= (int)$tarima["id_tarima"] ?>"
                            <?= (int)$tarima["existencias"] <= 0 ? "disabled" : "" ?>
                        >
                            <?= htmlspecialchars(
                                $tarima["tipo"] . " - " .
                                $tarima["codigo"] . " | Disponibles: " .
                                $tarima["existencias"] . " | Precio: $" .
                                number_format($tarima["precio"], 2)
                            ) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <span class="ayuda">
                    Selecciona la tarima que deseas registrar como vendida.
                </span>
            </div>

            <div class="campo">
                <label for="cantidad">Cantidad</label>
                <input
                    type="number"
                    name="cantidad"
                    id="cantidad"
                    min="1"
                    placeholder="Ingresa la cantidad"
                    required
                >
            </div>

            <div class="campo">
                <label for="cliente_texto">Nombre del cliente</label>
                <input
                    type="text"
                    name="cliente_texto"
                    id="cliente_texto"
                    maxlength="150"
                    placeholder="Nombre del cliente"
                    required
                >
            </div>

            <button type="submit" class="boton">
                CONFIRMAR VENTA
            </button>

        </form>

    </section>

    <section class="panel">

        <h2>Historial de ventas</h2>

        <div class="tabla-contenedor">

            <table>
                <thead>
                    <tr>
                        <th>ID Venta</th>
                        <th>Tarima</th>
                        <th>Cantidad</th>
                        <th>Precio unitario</th>
                        <th>Cliente</th>
                        <th>Usuario</th>
                        <th>Fecha</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($historial as $venta): ?>
                        <tr>
                            <td><?= htmlspecialchars($venta["id_venta"]) ?></td>
                            <td>
                                <?= htmlspecialchars(
                                    $venta["tipo"] . " - " . $venta["codigo"]
                                ) ?>
                            </td>
                            <td><?= htmlspecialchars($venta["cantidad"]) ?></td>
                            <td>$<?= number_format($venta["precio_unitario"], 2) ?></td>
                            <td><?= htmlspecialchars($venta["cliente_texto"]) ?></td>
                            <td><?= htmlspecialchars($venta["usuario"]) ?></td>
                            <td><?= htmlspecialchars($venta["fecha"]) ?></td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (count($historial) === 0): ?>
                        <tr>
                            <td colspan="7">Todavía no hay ventas registradas.</td>
                        </tr>
                    <?php endif; ?>

                </tbody>
            </table>

        </div>

    </section>

    <a href="inicio.php" class="volver">← Volver al menú principal</a>

</main>

</body>
</html>
