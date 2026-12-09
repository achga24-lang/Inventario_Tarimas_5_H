
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

// Verificar permisos del usuario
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

function escapar($valor) {
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES,
        "UTF-8"
    );
}

function campoPost($nombre) {
    $valor = $_POST[$nombre] ?? "";
    return is_string($valor) ? trim($valor) : "";
}

// Protección del formulario
if (empty($_SESSION["csrf_editar_tarima"])) {
    $_SESSION["csrf_editar_tarima"] =
        bin2hex(random_bytes(32));
}

// Validar identificador
$id = filter_input(
    INPUT_GET,
    "id",
    FILTER_VALIDATE_INT
);

if (!$id || $id <= 0) {
    header("Location: tarimas.php");
    exit;
}

// Obtener información y movimientos
$consulta = $conexion->prepare(
    "SELECT t.*,

        COALESCE(
            (SELECT SUM(a.cantidad)
             FROM altas a
             WHERE a.id_tarima = t.id_tarima),
            0
        ) AS total_altas,

        COALESCE(
            (SELECT SUM(v.cantidad)
             FROM ventas v
             WHERE v.id_tarima = t.id_tarima),
            0
        ) AS total_ventas

     FROM tarimas t
     WHERE t.id_tarima = ?
     AND t.activo = 1"
);

$consulta->execute([$id]);
$tarima = $consulta->fetch(PDO::FETCH_ASSOC);

if (!$tarima) {
    header("Location: tarimas.php");
    exit;
}

$tipo = $tarima["tipo"];
$descripcion = $tarima["descripcion"] ?? "";
$inventarioTexto = (string)$tarima["inventario_inicial"];
$precioTexto = (string)$tarima["precio"];

$totalAltas = (int)$tarima["total_altas"];
$totalVentas = (int)$tarima["total_ventas"];

$existencias = (int)$tarima["inventario_inicial"]
    + $totalAltas
    - $totalVentas;

if (
    isset($_SESSION["mensaje_editar_tarima"]) &&
    $_SESSION["mensaje_editar_tarima"]["id"] === $id
) {
    $mensaje = $_SESSION["mensaje_editar_tarima"]["texto"];
    unset($_SESSION["mensaje_editar_tarima"]);
}

// Procesar actualización
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $tipo = campoPost("tipo");
    $descripcion = campoPost("descripcion");
    $inventarioTexto = campoPost("inventario_inicial");
    $precioTexto = campoPost("precio");

    $inventario = filter_var(
        $inventarioTexto,
        FILTER_VALIDATE_INT,
        [
            "options" => [
                "min_range" => 0,
                "max_range" => 2147483647
            ]
        ]
    );

    $precio = filter_var(
        $precioTexto,
        FILTER_VALIDATE_FLOAT
    );

    if (!hash_equals(
        $_SESSION["csrf_editar_tarima"],
        campoPost("csrf")
    )) {

        $error = "Solicitud inválida. Actualiza la página.";

    } elseif ($tipo === "") {

        $error = "El tipo o medida es obligatorio.";

    } elseif (mb_strlen($tipo, "UTF-8") > 30) {

        $error = "El tipo no debe superar los 30 caracteres.";

    } elseif (mb_strlen($descripcion, "UTF-8") > 150) {

        $error = "La descripción no debe superar los 150 caracteres.";

    } elseif ($inventario === false) {

        $error = "El inventario debe ser un número entero mayor o igual a cero.";

    } elseif (
        $precio === false ||
        $precio <= 0 ||
        $precio > 99999999.99 ||
        !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $precioTexto)
    ) {

        $error = "El precio debe ser mayor que cero y tener máximo dos decimales.";

    } else {

        try {

            $conexion->beginTransaction();

            // Bloquear el registro durante la actualización
            $bloqueo = $conexion->prepare(
                "SELECT id_tarima
                 FROM tarimas
                 WHERE id_tarima = ?
                 AND activo = 1
                 FOR UPDATE"
            );

            $bloqueo->execute([$id]);

            if (!$bloqueo->fetch()) {
                throw new RuntimeException(
                    "La tarima ya no está disponible para edición."
                );
            }

            // Consultar movimientos actuales
            $movimientos = $conexion->prepare(
                "SELECT

                    COALESCE(
                        (SELECT SUM(cantidad)
                         FROM altas
                         WHERE id_tarima = ?),
                        0
                    ) AS entradas,

                    COALESCE(
                        (SELECT SUM(cantidad)
                         FROM ventas
                         WHERE id_tarima = ?),
                        0
                    ) AS salidas"
            );

            $movimientos->execute([$id, $id]);

            $datos = $movimientos->fetch(PDO::FETCH_ASSOC);

            $nuevasExistencias =
                $inventario
                + (int)$datos["entradas"]
                - (int)$datos["salidas"];

            if ($nuevasExistencias < 0) {

                $conexion->rollBack();

                $error = "No puedes modificar el inventario inicial porque las existencias quedarían negativas.";

            } else {

                $estado = $nuevasExistencias > 0
                    ? "Disponible"
                    : "No disponible";

                $sql = "UPDATE tarimas
                        SET tipo = ?,
                            descripcion = ?,
                            inventario_inicial = ?,
                            precio = ?,
                            estado_disponibilidad = ?
                        WHERE id_tarima = ?
                        AND activo = 1";

                $actualizar = $conexion->prepare($sql);

                $actualizar->execute([
                    $tipo,
                    $descripcion === "" ? null : $descripcion,
                    $inventario,
                    $precioTexto,
                    $estado,
                    $id
                ]);

                $conexion->commit();

                $_SESSION["mensaje_editar_tarima"] = [
                    "id" => $id,
                    "texto" => "Tarima actualizada correctamente."
                ];

                header(
                    "Location: editar_tarima.php?id=" . $id
                );
                exit;
            }

        } catch (Throwable $e) {

            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }

            error_log($e->getMessage());

            $error = "No se pudieron actualizar los datos. Inténtalo nuevamente.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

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
    padding: 18px 5%;
    display: flex;
    justify-content: space-between;
    align-items: center;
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
    gap: 22px;
    flex-wrap: wrap;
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
    line-height: 1.6;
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

input,
textarea {
    width: 100%;
    padding: 13px;
    border: 1px solid #C9D3E0;
    border-radius: 7px;
    background: #FFFFFF;
    font-size: 14px;
    color: #212428;
}

input:focus,
textarea:focus {
    outline: 2px solid #0A56CF;
    outline-offset: 2px;
}

textarea {
    min-height: 85px;
    resize: vertical;
}

input[readonly] {
    background: #EAF0FA;
    color: #24446F;
}

.ayuda {
    color: #596B82;
    font-size: 12px;
    line-height: 1.5;
}

.contador {
    color: #596B82;
    font-size: 12px;
    text-align: right;
}

.obligatorio {
    color: #B42318;
}

.error-campo {
    color: #B42318;
    font-size: 12px;
}

.resumen {
    grid-column: 1 / -1;
    background: #F8F9FB;
    border: 1px solid #DCE3EC;
    padding: 15px;
    border-radius: 7px;
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
}

.dato {
    text-align: center;
}

.dato span {
    display: block;
    color: #596B82;
    font-size: 12px;
    margin-bottom: 7px;
}

.dato strong {
    color: #0A56CF;
    font-size: 22px;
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
    border: none;
    border-radius: 7px;
    padding: 15px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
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

.exito {
    background: #E8F4E8;
    color: #24652A;
    border: 1px solid #B8DDB9;
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-size: 14px;
}

/* Ventana de confirmación */

dialog {
    position: fixed;
    inset: 0;
    margin: auto;
    width: 90%;
    max-width: 450px;
    padding: 28px;
    background: #FFFFFF;
    border: 1px solid #DCE3EC;
    border-radius: 12px;
    color: #212428;
}

dialog::backdrop {
    background: rgba(0, 0, 0, 0.45);
}

dialog h2 {
    font-size: 22px;
    margin-bottom: 15px;
}

dialog p {
    color: #596B82;
    font-size: 14px;
    line-height: 1.6;
    margin-bottom: 25px;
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
    .botones,
    .resumen {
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
        <a href="cerrar_sesion.php" class="salir">
            Cerrar sesión
        </a>
    </nav>

</header>

<main class="contenedor">

    <section class="encabezado">

        <h1>Editar tarima</h1>

        <p>
            Modifica la información de la tarima seleccionada.
        </p>

    </section>

    <section class="panel">

        <div class="codigo">

            <strong>Código de tarima:</strong>

            <?= escapar($tarima["codigo"]) ?>

            <p class="ayuda">
                El código es único y no puede modificarse.
            </p>

        </div>

        <?php if ($error): ?>

            <div class="error" role="alert">
                <?= escapar($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($mensaje): ?>

            <div class="exito" role="status">
                <?= escapar($mensaje) ?>
            </div>

        <?php endif; ?>

        <form method="POST"
              class="formulario"
              id="formEditar">

            <input type="hidden"
                   name="csrf"
                   value="<?= escapar($_SESSION["csrf_editar_tarima"]) ?>">

            <div class="campo completo">

                <label for="tipo">
                    Tipo o medida
                    <span class="obligatorio">*</span>
                </label>

                <input type="text"
                       name="tipo"
                       id="tipo"
                       maxlength="30"
                       value="<?= escapar($tipo) ?>"
                       required>

                <span class="contador"
                      id="contadorTipo">0/30</span>

            </div>

            <div class="campo completo">

                <label for="descripcion">
                    Descripción
                </label>

                <textarea name="descripcion"
                          id="descripcion"
                          maxlength="150"><?= escapar($descripcion) ?></textarea>

                <span class="contador"
                      id="contadorDescripcion">0/150</span>

            </div>

            <div class="campo">

                <label for="inventario_inicial">
                    Inventario inicial
                    <span class="obligatorio">*</span>
                </label>

                <input type="number"
                       name="inventario_inicial"
                       id="inventario_inicial"
                       min="0"
                       max="2147483647"
                       step="1"
                       value="<?= escapar($inventarioTexto) ?>"
                       required>

                <span class="ayuda">
                    Solo números enteros no negativos.
                    Utiliza Altas y Ventas para registrar
                    movimientos del inventario.
                </span>

                <span class="error-campo"
                      id="errorInventario"
                      aria-live="polite"></span>

            </div>

            <div class="campo">

                <label for="precio">
                    Precio por pieza (MXN)
                    <span class="obligatorio">*</span>
                </label>

                <input type="number"
                       name="precio"
                       id="precio"
                       min="0.01"
                       max="99999999.99"
                       step="0.01"
                       value="<?= escapar($precioTexto) ?>"
                       required>

                <span class="ayuda">
                    Mayor que cero y máximo dos decimales.
                </span>

                <span class="error-campo"
                      id="errorPrecio"
                      aria-live="polite"></span>

            </div>

            <div class="resumen">

                <div class="dato">
                    <span>Entradas</span>
                    <strong><?= escapar($totalAltas) ?></strong>
                </div>

                <div class="dato">
                    <span>Ventas</span>
                    <strong><?= escapar($totalVentas) ?></strong>
                </div>

                <div class="dato">
                    <span>Existencias estimadas</span>
                    <strong id="existencias">
                        <?= escapar($existencias) ?>
                    </strong>
                </div>

            </div>

            <div class="campo completo">

                <label for="estado">
                    Estado de disponibilidad
                </label>

                <input type="text"
                       id="estado"
                       value="<?= $existencias > 0 ? "Disponible" : "No disponible" ?>"
                       readonly>

                <span class="ayuda">
                    El estado se calcula automáticamente
                    según las existencias.
                </span>

            </div>

            <div class="botones">

                <button type="submit" class="guardar">
                    GUARDAR CAMBIOS
                </button>

                <a href="tarimas.php" class="cancelar">
                    CANCELAR / VOLVER
                </a>

            </div>

        </form>

    </section>

</main>

<dialog id="confirmacion"
        aria-labelledby="tituloConfirmacion">

    <h2 id="tituloConfirmacion">
        Confirmar cambios
    </h2>

    <p>
        ¿Estás seguro de que deseas guardar los cambios
        realizados en esta tarima?
    </p>

    <div class="botones">

        <button type="button"
                class="cancelar"
                id="noConfirmar">
            CANCELAR
        </button>

        <button type="button"
                class="guardar"
                id="siConfirmar">
            CONFIRMAR
        </button>

    </div>

</dialog>

<script>

const formulario = document.getElementById("formEditar");
const tipo = document.getElementById("tipo");
const descripcion = document.getElementById("descripcion");
const inventario = document.getElementById("inventario_inicial");
const precio = document.getElementById("precio");

const confirmacion = document.getElementById("confirmacion");

const entradas = <?= json_encode($totalAltas) ?>;
const ventas = <?= json_encode($totalVentas) ?>;

let confirmado = false;

function actualizarContadores() {

    document.getElementById("contadorTipo").textContent =
        tipo.value.length + "/30";

    document.getElementById("contadorDescripcion").textContent =
        descripcion.value.length + "/150";
}

function validarInventario() {

    const valor = inventario.value;
    let error = "";

    const existencias = document.getElementById("existencias");
    const estado = document.getElementById("estado");

    if (inventario.validity.badInput) {

        error = "Ingresa un número entero válido.";

    } else if (valor !== "") {

        if (
            !/^\d+$/.test(valor) ||
            Number(valor) > 2147483647
        ) {

            error = "Ingresa un número entero no negativo.";

        } else if (
            Number(valor) + entradas - ventas < 0
        ) {

            error = "Las existencias no pueden quedar negativas.";
        }
    }

    if (valor === "" || error !== "") {

        existencias.textContent = "—";
        estado.value = "Sin calcular";

    } else {

        const cantidad = Number(valor) + entradas - ventas;

        existencias.textContent = cantidad;

        estado.value = cantidad > 0
            ? "Disponible"
            : "No disponible";
    }

    inventario.setCustomValidity(error);

    document.getElementById("errorInventario").textContent =
        error;
}

function validarPrecio() {

    const valor = precio.value;
    let error = "";

    if (precio.validity.badInput) {

        error = "Ingresa un precio válido.";

    } else if (valor !== "") {

        if (
            !/^\d{1,8}(\.\d{1,2})?$/.test(valor) ||
            Number(valor) <= 0 ||
            Number(valor) > 99999999.99
        ) {

            error = "Ingresa un precio positivo con máximo dos decimales.";
        }
    }

    precio.setCustomValidity(error);

    document.getElementById("errorPrecio").textContent =
        error;
}

tipo.addEventListener("input", function() {

    tipo.setCustomValidity(
        tipo.value.trim() === ""
            ? "El tipo o medida es obligatorio."
            : ""
    );

    actualizarContadores();
});

descripcion.addEventListener(
    "input",
    actualizarContadores
);

inventario.addEventListener(
    "input",
    validarInventario
);

precio.addEventListener(
    "input",
    validarPrecio
);

formulario.addEventListener("submit", function(evento) {

    tipo.setCustomValidity(
        tipo.value.trim() === ""
            ? "El tipo o medida es obligatorio."
            : ""
    );

    validarInventario();
    validarPrecio();

    if (!formulario.checkValidity()) {

        evento.preventDefault();
        confirmado = false;
        formulario.reportValidity();
        return;
    }

    if (!confirmado) {

        evento.preventDefault();
        confirmacion.showModal();
    }
});

document.getElementById("noConfirmar")
    .addEventListener("click", function() {

        confirmado = false;
        confirmacion.close();
    });

document.getElementById("siConfirmar")
    .addEventListener("click", function() {

        confirmado = true;
        confirmacion.close();
        formulario.requestSubmit();
        confirmado = false;
    });

actualizarContadores();
validarInventario();
validarPrecio();

</script>

</body>
</html>
