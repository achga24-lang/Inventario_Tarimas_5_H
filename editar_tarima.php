
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

$error = "";
$mensaje = "";

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    die("No se indicó una tarima válida.");
}

$consulta = $conexion->prepare(
    "SELECT * FROM tarimas WHERE id_tarima = ?"
);
$consulta->execute([$id]);

$tarima = $consulta->fetch(PDO::FETCH_ASSOC);

if (!$tarima) {
    die("La tarima no existe.");
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $tipo = trim($_POST["tipo"] ?? "");
    $descripcion = trim($_POST["descripcion"] ?? "");

    $inventario = filter_var(
        $_POST["inventario_inicial"] ?? "",
        FILTER_VALIDATE_INT
    );

    $precio = filter_var(
        $_POST["precio"] ?? "",
        FILTER_VALIDATE_FLOAT
    );

    $estado = $_POST["estado_disponibilidad"] ?? "";

    if (
        $tipo === "" ||
        $inventario === false ||
        $inventario < 0 ||
        $precio === false ||
        $precio < 0 ||
        !in_array($estado, ["Disponible", "No disponible"], true)
    ) {
        $error = "Verifica los datos ingresados.";
    } else {

        try {
            $sql = "UPDATE tarimas
                    SET tipo = ?,
                        descripcion = ?,
                        inventario_inicial = ?,
                        precio = ?,
                        estado_disponibilidad = ?
                    WHERE id_tarima = ?";

            $actualizar = $conexion->prepare($sql);

            $actualizar->execute([
                $tipo,
                $descripcion,
                $inventario,
                $precio,
                $estado,
                $id
            ]);

            header("Location: tarimas.php");
            exit;

        } catch (PDOException $e) {
            $error = "No se pudieron actualizar los datos: " .
                     $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Editar tarima | Sistema OP</title>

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
    max-width: 850px;
    margin: 40px auto;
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
    padding: 30px;
}

.codigo {
    background: #EAF0FA;
    color: #24446F;
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 25px;
    font-size: 14px;
}

.formulario {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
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
    outline: 3px solid #0A56CF;
    outline-offset: 2px;
}

.botones {
    grid-column: 1 / -1;
    display: flex;
    gap: 12px;
    margin-top: 8px;
}

.guardar {
    flex: 1;
    background: #0A56CF;
    color: #FFFFFF;
    border: none;
    border-radius: 7px;
    padding: 15px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
}

.guardar:hover {
    background: #0846A8;
}

.cancelar {
    flex: 1;
    text-align: center;
    text-decoration: none;
    background: #E9EEF5;
    color: #34445A;
    border-radius: 7px;
    padding: 15px;
    font-size: 14px;
    font-weight: bold;
}

.cancelar:hover {
    background: #DCE3EC;
}

.error {
    background: #FDECEC;
    color: #B42318;
    border: 1px solid #F3B6B2;
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-size: 14px;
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

    .panel {
        padding: 20px;
    }

    .formulario {
        grid-template-columns: 1fr;
    }

    .campo.completo,
    .botones {
        grid-column: auto;
    }

    .botones {
        flex-direction: column;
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
        <h1>Editar tarima</h1>
        <p>Modifica la información de la tarima seleccionada.</p>
    </section>

    <section class="panel">

        <div class="codigo">
            <strong>Código de tarima:</strong>
            <?= htmlspecialchars($tarima["codigo"]) ?>
        </div>

        <?php if ($error): ?>
            <div class="error">
                ⚠ <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="formulario">

            <div class="campo completo">
                <label for="tipo">Tipo o medida</label>
                <input
                    type="text"
                    name="tipo"
                    id="tipo"
                    value="<?= htmlspecialchars($tarima["tipo"]) ?>"
                    required
                >
            </div>

            <div class="campo completo">
                <label for="descripcion">Descripción</label>
                <input
                    type="text"
                    name="descripcion"
                    id="descripcion"
                    value="<?= htmlspecialchars($tarima["descripcion"] ?? "") ?>"
                >
            </div>

            <div class="campo">
                <label for="inventario_inicial">Inventario inicial</label>
                <input
                    type="number"
                    name="inventario_inicial"
                    id="inventario_inicial"
                    min="0"
                    value="<?= htmlspecialchars($tarima["inventario_inicial"]) ?>"
                    required
                >
            </div>

            <div class="campo">
                <label for="precio">Precio por pieza</label>
                <input
                    type="number"
                    name="precio"
                    id="precio"
                    min="0"
                    step="0.01"
                    value="<?= htmlspecialchars($tarima["precio"]) ?>"
                    required
                >
            </div>

            <div class="campo completo">
                <label for="estado_disponibilidad">Estado</label>

                <select name="estado_disponibilidad" id="estado_disponibilidad" required>

                    <option value="Disponible"
                        <?= $tarima["estado_disponibilidad"] === "Disponible" ? "selected" : "" ?>>
                        Disponible
                    </option>

                    <option value="No disponible"
                        <?= $tarima["estado_disponibilidad"] === "No disponible" ? "selected" : "" ?>>
                        No disponible
                    </option>

                </select>
            </div>

            <div class="botones">
                <button type="submit" class="guardar">
                    GUARDAR CAMBIOS
                </button>

                <a href="tarimas.php" class="cancelar">
                    CANCELAR
                </a>
            </div>

        </form>

    </section>

</main>

</body>
</html>
