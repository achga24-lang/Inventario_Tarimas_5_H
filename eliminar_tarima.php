

<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

// Verificar permisos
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

$error = "";
$mensaje = "";
$tarima = null;

function escapar($valor) {
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES,
        "UTF-8"
    );
}

// Generar token de seguridad
if (empty($_SESSION["csrf_eliminar_tarima"])) {
    $_SESSION["csrf_eliminar_tarima"] =
        bin2hex(random_bytes(32));
}

// Recuperar mensaje de éxito
if (isset($_SESSION["mensaje_eliminar_tarima"])) {
    $mensaje = $_SESSION["mensaje_eliminar_tarima"];
    unset($_SESSION["mensaje_eliminar_tarima"]);
}

// Obtener identificador
$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $id = filter_input(
        INPUT_POST,
        "id_tarima",
        FILTER_VALIDATE_INT
    );
}

if ($mensaje === "") {

    if (!$id || $id <= 0) {

        $error = "No se indicó una tarima válida.";

    } else {

        // Consultar tarima y movimientos
        $consulta = $conexion->prepare(
            "SELECT t.*,

                COALESCE(
                    (SELECT SUM(cantidad)
                     FROM altas
                     WHERE id_tarima = t.id_tarima),
                    0
                ) AS total_altas,

                COALESCE(
                    (SELECT SUM(cantidad)
                     FROM ventas
                     WHERE id_tarima = t.id_tarima),
                    0
                ) AS total_ventas

             FROM tarimas t
             WHERE t.id_tarima = ?
             AND t.activo = 1"
        );

        $consulta->execute([$id]);
        $tarima = $consulta->fetch(PDO::FETCH_ASSOC);

        if (!$tarima) {
            $error = "La tarima no existe o ya fue eliminada.";
        }
    }
}

// Procesar eliminación
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    $tarima &&
    $error === ""
) {

    $token = $_POST["csrf"] ?? "";
    $confirmar = $_POST["confirmar"] ?? "";

    if (
        !is_string($token) ||
        !hash_equals(
            $_SESSION["csrf_eliminar_tarima"],
            $token
        )
    ) {

        $error = "Solicitud inválida. Actualiza la página.";

    } elseif ($confirmar !== "1") {

        $error = "Debes confirmar la eliminación.";

    } else {

        try {

            // Eliminación lógica
            $sql = "UPDATE tarimas
                    SET activo = 0
                    WHERE id_tarima = ?
                    AND activo = 1";

            $eliminar = $conexion->prepare($sql);
            $eliminar->execute([$id]);

            if ($eliminar->rowCount() === 1) {

                $_SESSION["mensaje_eliminar_tarima"] =
                    "La tarima " .
                    $tarima["codigo"] .
                    " fue eliminada correctamente del inventario.";

                unset($_SESSION["csrf_eliminar_tarima"]);

                header("Location: eliminar_tarima.php");
                exit;

            } else {

                $error = "La tarima ya no está activa.";
            }

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $error = "No se pudo eliminar la tarima. Inténtalo nuevamente.";
        }
    }
}

$existencias = 0;

if ($tarima) {

    $existencias =
        (int)$tarima["inventario_inicial"]
        + (int)$tarima["total_altas"]
        - (int)$tarima["total_ventas"];
}
?>

<!DOCTYPE html>
<html lang="es">
<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

<title>Eliminar tarima | Sistema OP</title>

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
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid #E5E9F0;
    gap: 20px;
    flex-wrap: wrap;
}

.logo {
    color: #0A56CF;
    font-size: 25px;
    font-weight: bold;
}

nav {
    display: flex;
    gap: 22px;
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
    max-width: 800px;
    margin: 40px auto;
    padding: 0 20px;
}

.encabezado {
    margin-bottom: 25px;
}

.encabezado h1 {
    font-size: 29px;
    margin-bottom: 10px;
}

.encabezado p {
    color: #596B82;
    line-height: 1.6;
    font-size: 14px;
}

.panel {
    background: #FFFFFF;
    border: 1px solid #DCE3EC;
    border-radius: 12px;
    padding: 30px;
}

.advertencia {
    background: #FFF4E5;
    border: 1px solid #F0D1A0;
    color: #805000;
    border-radius: 7px;
    padding: 16px;
    margin-bottom: 25px;
    font-size: 14px;
    line-height: 1.7;
}

.datos {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 25px;
}

.dato {
    background: #F8F9FB;
    border: 1px solid #DCE3EC;
    border-radius: 7px;
    padding: 15px;
}

.dato span {
    display: block;
    color: #596B82;
    font-size: 13px;
    margin-bottom: 8px;
}

.dato strong {
    font-size: 17px;
    overflow-wrap: anywhere;
}

.completo {
    grid-column: 1 / -1;
}

.botones {
    display: flex;
    gap: 15px;
    margin-top: 25px;
}

.boton {
    flex: 1;
    padding: 15px;
    border: none;
    border-radius: 7px;
    font-size: 14px;
    font-weight: bold;
    text-decoration: none;
    text-align: center;
    cursor: pointer;
}

.eliminar {
    background: #B42318;
    color: #FFFFFF;
}

.eliminar:hover {
    background: #912018;
}

.cancelar {
    background: #E9EEF5;
    color: #34445A;
}

.cancelar:hover {
    background: #DCE3EC;
}

.volver {
    background: #0A56CF;
    color: #FFFFFF;
}

.volver:hover {
    background: #0846A8;
}

.error {
    background: #FDECEC;
    border: 1px solid #F3B6B2;
    color: #B42318;
    padding: 15px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.exito {
    background: #E8F4E8;
    border: 1px solid #B8DDB9;
    color: #24652A;
    padding: 18px;
    border-radius: 7px;
    margin-bottom: 20px;
    line-height: 1.6;
}

dialog {
    position: fixed;
    inset: 0;
    margin: auto;
    width: 90%;
    max-width: 450px;
    padding: 28px;
    border: 1px solid #DCE3EC;
    border-radius: 12px;
    background: #FFFFFF;
    color: #212428;
}

dialog::backdrop {
    background: rgba(0, 0, 0, 0.45);
}

dialog h2 {
    color: #B42318;
    font-size: 22px;
    margin-bottom: 15px;
}

dialog p {
    color: #596B82;
    line-height: 1.6;
    font-size: 14px;
}

@media (max-width: 600px) {

    .panel {
        padding: 20px;
    }

    .datos {
        grid-template-columns: 1fr;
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

        <a href="tarimas.php" class="activo">
            Tarimas
        </a>

        <a href="altas.php">Altas</a>

        <a href="ventas.php">Ventas</a>

        <a href="cerrar_sesion.php" class="salir">
            Cerrar sesión
        </a>
    </nav>

</header>

<main class="contenedor">

    <section class="encabezado">

        <h1>Eliminar tarima</h1>

        <p>
            Verifica la información antes de retirar
            una tarima del inventario.
        </p>

    </section>

    <section class="panel">

        <?php if ($error): ?>

            <div class="error" role="alert">
                <?= escapar($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($mensaje): ?>

            <div class="exito" role="status">

                <strong>
                    Operación exitosa
                </strong>

                <p><?= escapar($mensaje) ?></p>

                <p>
                    El historial permanece almacenado
                    en la base de datos.
                </p>

            </div>

            <div class="botones">

                <a href="tarimas.php"
                   class="boton volver">
                    VOLVER AL INVENTARIO
                </a>

            </div>

        <?php elseif ($tarima): ?>

            <div class="advertencia">

                <strong>Atención:</strong>

                Esta acción retirará la tarima del
                inventario activo.

                Sus datos y movimientos históricos
                permanecerán almacenados.

                <?php if ($existencias > 0): ?>

                    <p>
                        Esta tarima todavía tiene
                        <?= escapar($existencias) ?>
                        piezas en existencias.
                    </p>

                <?php endif; ?>

            </div>

            <div class="datos">

                <div class="dato">

                    <span>Código de tarima</span>

                    <strong>
                        <?= escapar($tarima["codigo"]) ?>
                    </strong>

                </div>

                <div class="dato">

                    <span>Tipo o medida</span>

                    <strong>
                        <?= escapar($tarima["tipo"]) ?>
                    </strong>

                </div>

                <div class="dato completo">

                    <span>Descripción</span>

                    <strong>
                        <?= escapar(
                            $tarima["descripcion"]
                            ?: "Sin descripción"
                        ) ?>
                    </strong>

                </div>

                <div class="dato">

                    <span>Precio por pieza</span>

                    <strong>
                        $<?= number_format(
                            (float)$tarima["precio"],
                            2
                        ) ?>
                    </strong>

                </div>

                <div class="dato">

                    <span>Existencias actuales</span>

                    <strong>
                        <?= escapar($existencias) ?>
                    </strong>

                </div>

                <div class="dato">

                    <span>Total de entradas</span>

                    <strong>
                        <?= escapar($tarima["total_altas"]) ?>
                    </strong>

                </div>

                <div class="dato">

                    <span>Total de ventas</span>

                    <strong>
                        <?= escapar($tarima["total_ventas"]) ?>
                    </strong>

                </div>

            </div>

            <div class="botones">

                <button type="button"
                        class="boton eliminar"
                        id="abrirConfirmacion">

                    ELIMINAR TARIMA

                </button>

                <a href="tarimas.php"
                   class="boton cancelar">

                    CANCELAR / VOLVER

                </a>

            </div>

            <dialog id="confirmacion"
                    aria-labelledby="tituloConfirmacion">

                <h2 id="tituloConfirmacion">

                    Confirmar eliminación

                </h2>

                <p>
                    ¿Estás seguro de que deseas eliminar
                    la tarima
                    <strong>
                        <?= escapar($tarima["codigo"]) ?>
                    </strong>
                    del inventario activo?
                </p>

                <form method="POST"
                      action="eliminar_tarima.php">

                    <input type="hidden"
                           name="id_tarima"
                           value="<?= escapar($id) ?>">

                    <input type="hidden"
                           name="csrf"
                           value="<?= escapar(
                               $_SESSION["csrf_eliminar_tarima"]
                           ) ?>">

                    <input type="hidden"
                           name="confirmar"
                           value="1">

                    <div class="botones">

                        <button type="button"
                                class="boton cancelar"
                                id="cerrarConfirmacion">

                            CANCELAR

                        </button>

                        <button type="submit"
                                class="boton eliminar">

                            SÍ, ELIMINAR

                        </button>

                    </div>

                </form>

            </dialog>

        <?php else: ?>

            <div class="botones">

                <a href="tarimas.php"
                   class="boton volver">

                    VOLVER AL INVENTARIO

                </a>

            </div>

        <?php endif; ?>

    </section>

</main>

<script>

const ventana = document.getElementById("confirmacion");
const abrir = document.getElementById("abrirConfirmacion");
const cerrar = document.getElementById("cerrarConfirmacion");

if (ventana && abrir && cerrar) {

    abrir.addEventListener("click", function() {
        ventana.showModal();
    });

    cerrar.addEventListener("click", function() {
        ventana.close();
    });

}

</script>

</body>
</html>
