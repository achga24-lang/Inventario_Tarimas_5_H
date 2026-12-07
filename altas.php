
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

$error = "";
$mensaje = "";

if (isset($_SESSION["mensaje_alta"])) {
    $mensaje = $_SESSION["mensaje_alta"];
    unset($_SESSION["mensaje_alta"]);
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $id_tarima = filter_input(INPUT_POST, "id_tarima", FILTER_VALIDATE_INT);
    $cantidad = filter_input(INPUT_POST, "cantidad", FILTER_VALIDATE_INT);
    $observaciones = trim($_POST["observaciones"] ?? "");

    if (!$id_tarima || $id_tarima <= 0 ||
        $cantidad === false || $cantidad === null || $cantidad <= 0) {

        $error = "Selecciona una tarima e ingresa una cantidad válida.";

    } else {

        try {
            $conexion->beginTransaction();

            $buscar = $conexion->prepare(
                "SELECT id_tarima FROM tarimas
                 WHERE id_tarima = ? AND activo = 1
                 FOR UPDATE"
            );
            $buscar->execute([$id_tarima]);

            if (!$buscar->fetch()) {
                throw new Exception("La tarima seleccionada no existe o está inactiva.");
            }

            $sql = "INSERT INTO altas
                    (id_tarima, id_usuario, cantidad, fecha, observaciones)
                    VALUES (?, ?, ?, NOW(), ?)";

            $consulta = $conexion->prepare($sql);

            $consulta->execute([
                $id_tarima,
                $_SESSION["id_usuario"],
                $cantidad,
                $observaciones
            ]);

            $conexion->commit();

            $_SESSION["mensaje_alta"] = "Entrada de tarimas registrada correctamente.";

            header("Location: altas.php");
            exit;

        } catch (Exception $e) {

            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }

            $error = "No se pudo registrar el alta: " . $e->getMessage();

        } catch (PDOException $e) {

            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }

            $error = "Error de base de datos: " . $e->getMessage();
        }
    }
}

$consultaTarimas = $conexion->query(
    "SELECT id_tarima, codigo, tipo
     FROM tarimas
     WHERE activo = 1
     ORDER BY tipo"
);

$tarimas = $consultaTarimas->fetchAll(PDO::FETCH_ASSOC);

$sqlHistorial = "SELECT a.id_alta, a.cantidad, a.fecha,
                        a.observaciones, t.codigo, t.tipo,
                        u.usuario
                 FROM altas a
                 INNER JOIN tarimas t ON a.id_tarima = t.id_tarima
                 INNER JOIN usuarios u ON a.id_usuario = u.id_usuario
                 ORDER BY a.fecha DESC";

$historial = $conexion->query($sqlHistorial)->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Registrar entrada | Sistema OP</title>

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

input, select, textarea {
    width: 100%;
    padding: 13px;
    border: 1px solid #C9D3E0;
    border-radius: 7px;
    background: #FFFFFF;
    font-size: 14px;
    color: #212428;
}

textarea {
    resize: vertical;
    min-height: 95px;
}

input:focus, select:focus, textarea:focus {
    outline: 3px solid #0A56CF;
    outline-offset: 2px;
}

.automatico {
    background: #F0F4F9;
    color: #596B82;
}

.boton {
    grid-column: 1 / -1;
    background: #B45309;
    color: #FFFFFF;
    border: none;
    border-radius: 7px;
    padding: 15px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
}

.boton:hover {
    background: #92400E;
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
    min-width: 750px;
}

thead {
    background: #EAF0FA;
}

th {
    color: #24446F;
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
        <a href="altas.php" class="activo">Altas</a>
        <a href="ventas.php">Ventas</a>
        <a href="#" aria-disabled="true">Clientes (V2)</a>
        <a href="#" aria-disabled="true">Reportes (V2)</a>
        <a href="cerrar_sesion.php" class="salir">Cerrar sesión</a>
    </nav>
</header>

<main class="contenedor">

    <section class="encabezado">
        <h1>Registrar entrada de tarimas</h1>
        <p>Registro de tarimas nuevas fabricadas que ingresan al inventario.</p>
    </section>

    <section class="panel">

        <h2>Registrar entrada de tarimas</h2>

        <?php if ($error): ?>
            <div class="mensaje error">
                ⚠ <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <?php if ($mensaje): ?>
            <div class="mensaje exito">
                ✓ <?php echo htmlspecialchars($mensaje); ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="formulario">

            <div class="campo">
                <label for="id_tarima">Seleccionar tipo de tarima</label>

                <select name="id_tarima" id="id_tarima" required>
                    <option value="">Selecciona una tarima</option>

                    <?php foreach ($tarimas as $tarima): ?>
                        <option value="<?= (int)$tarima["id_tarima"] ?>">
                            <?= htmlspecialchars($tarima["codigo"] . " - " . $tarima["tipo"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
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
                <label>Fecha</label>
                <input
                    type="text"
                    class="automatico"
                    value="Se registra automáticamente al guardar"
                    readonly
                >
            </div>

            <div class="campo">
                <label>Usuario de sesión</label>
                <input
                    type="text"
                    class="automatico"
                    value="<?= htmlspecialchars($_SESSION["usuario"]) ?>"
                    readonly
                >
            </div>

            <div class="campo completo">
                <label for="observaciones">Observaciones (opcional)</label>
                <textarea
                    name="observaciones"
                    id="observaciones"
                    placeholder="Escribe alguna observación..."
                ></textarea>
            </div>

            <button type="submit" class="boton">
                GUARDAR ENTRADA
            </button>

        </form>

    </section>

    <section class="panel">

        <h2>Historial de entradas</h2>

        <div class="tabla-contenedor">

            <table>
                <thead>
                    <tr>
                        <th>ID Alta</th>
                        <th>Código</th>
                        <th>Tipo de tarima</th>
                        <th>Cantidad</th>
                        <th>Fecha</th>
                        <th>Usuario</th>
                        <th>Observaciones</th>
                    </tr>
                </thead>

                <tbody>

                <?php foreach ($historial as $alta): ?>
                    <tr>
                        <td><?= htmlspecialchars($alta["id_alta"]) ?></td>
                        <td><?= htmlspecialchars($alta["codigo"]) ?></td>
                        <td><?= htmlspecialchars($alta["tipo"]) ?></td>
                        <td><?= htmlspecialchars($alta["cantidad"]) ?></td>
                        <td><?= htmlspecialchars($alta["fecha"]) ?></td>
                        <td><?= htmlspecialchars($alta["usuario"]) ?></td>
                        <td><?= htmlspecialchars($alta["observaciones"] ?? "") ?></td>
                    </tr>
                <?php endforeach; ?>

                <?php if (count($historial) === 0): ?>
                    <tr>
                        <td colspan="7">Todavía no hay entradas registradas.</td>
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
