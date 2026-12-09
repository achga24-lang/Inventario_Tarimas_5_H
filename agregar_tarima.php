
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

// Validar usuario y rol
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

$codigo = "";
$tipo = "";
$descripcion = "";
$inventarioTexto = "";
$precioTexto = "";

if (empty($_SESSION["csrf_tarima"])) {
    $_SESSION["csrf_tarima"] = bin2hex(random_bytes(32));
}

if (isset($_SESSION["mensaje_tarima"])) {
    $mensaje = $_SESSION["mensaje_tarima"];
    unset($_SESSION["mensaje_tarima"]);
}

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

// Validaciones del servidor
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $codigo = strtoupper(campoPost("codigo"));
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
        $_SESSION["csrf_tarima"],
        campoPost("csrf")
    )) {

        $error = "Solicitud inválida. Actualiza la página.";

    } elseif ($codigo === "") {

        $error = "El código de la tarima es obligatorio.";

    } elseif (!preg_match('/^[A-Z0-9-]{1,20}$/', $codigo)) {

        $error = "El código debe contener máximo 20 caracteres: letras, números y guiones.";

    } elseif ($tipo === "") {

        $error = "El tipo o medida es obligatorio.";

    } elseif (mb_strlen($tipo, "UTF-8") > 30) {

        $error = "El tipo no debe superar los 30 caracteres.";

    } elseif (mb_strlen($descripcion, "UTF-8") > 150) {

        $error = "La descripción no debe superar los 150 caracteres.";

    } elseif ($inventario === false) {

        $error = "El inventario debe ser un número entero entre 0 y 2147483647.";

    } elseif (
        $precio === false ||
        $precio <= 0 ||
        $precio > 99999999.99 ||
        !preg_match('/^\d{1,8}(\.\d{1,2})?$/', $precioTexto)
    ) {

        $error = "El precio debe ser mayor que cero, con máximo dos decimales y no superar $99,999,999.99.";

    } else {

        try {

            // Comprobar códigos duplicados
            $verificar = $conexion->prepare(
                "SELECT id_tarima
                 FROM tarimas
                 WHERE codigo = ?"
            );

            $verificar->execute([$codigo]);

            if ($verificar->fetch()) {

                $error = "Ese código ya está registrado. Ingresa uno diferente.";

            } else {

                $estado = $inventario > 0
                    ? "Disponible"
                    : "No disponible";

                $sql = "INSERT INTO tarimas
                    (codigo, tipo, descripcion,
                     inventario_inicial, precio,
                     estado_disponibilidad, activo)
                    VALUES (?, ?, ?, ?, ?, ?, 1)";

                $consulta = $conexion->prepare($sql);

                $consulta->execute([
                    $codigo,
                    $tipo,
                    $descripcion === "" ? null : $descripcion,
                    $inventario,
                    $precioTexto,
                    $estado
                ]);

                $_SESSION["mensaje_tarima"] =
                    "Tarima registrada correctamente.";

                header("Location: agregar_tarima.php");
                exit;
            }

        } catch (PDOException $e) {

            error_log($e->getMessage());

            if ($e->getCode() === "23000") {

                $error = "No se pudo registrar. Revisa que los datos no estén duplicados.";

            } else {

                $error = "No se pudo registrar la tarima. Verifica los datos e inténtalo nuevamente.";

            }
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

<title>Nueva tarima | Sistema OP</title>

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
    gap: 23px;
    flex-wrap: wrap;
}

nav a {
    color: #596B82;
    text-decoration: none;
    font-size: 14px;
}

nav a:hover {
    color: #0A56CF;
}

nav .salir {
    color: #B42318;
    font-weight: bold;
}

.contenedor {
    max-width: 800px;
    margin: 35px auto;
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
}

.panel {
    background: #FFFFFF;
    border: 1px solid #DCE3EC;
    border-radius: 12px;
    padding: 30px;
}

.campo {
    margin-bottom: 20px;
}

label {
    display: block;
    font-size: 14px;
    font-weight: bold;
    margin-bottom: 8px;
}

input,
textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #C9D3E0;
    border-radius: 7px;
    font-size: 15px;
    background: #FFFFFF;
}

input:focus,
textarea:focus {
    outline: 2px solid #0A56CF;
    outline-offset: 2px;
}

textarea {
    min-height: 100px;
    resize: vertical;
}

.ayuda {
    display: block;
    color: #596B82;
    font-size: 12px;
    margin-top: 7px;
}

.contador {
    display: block;
    text-align: right;
    font-size: 12px;
    color: #596B82;
    margin-top: 5px;
}

.error-campo {
    display: block;
    color: #B42318;
    font-size: 13px;
    margin-top: 6px;
}

.obligatorio {
    color: #B42318;
}

.alerta {
    padding: 15px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-size: 14px;
    line-height: 1.5;
}

.error {
    background: #FDECEC;
    color: #B42318;
    border: 1px solid #E8B4B4;
}

.exito {
    background: #E8F4E8;
    color: #24652A;
    border: 1px solid #B8DDB9;
}

.botones {
    display: flex;
    gap: 15px;
    margin-top: 25px;
}

.boton {
    flex: 1;
    padding: 13px 20px;
    border-radius: 7px;
    border: none;
    font-size: 14px;
    font-weight: bold;
    text-align: center;
    text-decoration: none;
    cursor: pointer;
}

.guardar {
    background: #0A56CF;
    color: #FFFFFF;
}

.guardar:hover {
    background: #0846A8;
}

.cancelar {
    background: #E5E9F0;
    color: #212428;
}

.cancelar:hover {
    background: #D1D9E5;
}

@media (max-width: 600px) {

    .panel {
        padding: 20px;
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
        <a href="tarimas.php">Tarimas</a>
        <a href="altas.php">Altas</a>
        <a href="ventas.php">Ventas</a>
        <a href="cerrar_sesion.php" class="salir">
            Cerrar sesión
        </a>
    </nav>

</header>

<main class="contenedor">

    <section class="encabezado">

        <h1>Registrar nueva tarima</h1>

        <p>
            Completa los datos para agregar una nueva
            tarima al inventario del Sistema OP.
        </p>

    </section>

    <section class="panel">

        <?php if ($error): ?>

            <div class="alerta error" role="alert">
                <?= escapar($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($mensaje): ?>

            <div class="alerta exito" role="status">
                <?= escapar($mensaje) ?>
            </div>

        <?php endif; ?>

        <form method="POST" id="formTarima">

            <input type="hidden"
                   name="csrf"
                   value="<?= escapar($_SESSION["csrf_tarima"]) ?>">

            <div class="campo">

                <label for="codigo">
                    Código de tarima
                    <span class="obligatorio">*</span>
                </label>

                <input type="text"
                       id="codigo"
                       name="codigo"
                       maxlength="20"
                       pattern="[A-Za-z0-9\-]+"
                       autocomplete="off"
                       placeholder="Ejemplo: TAR-060"
                       value="<?= escapar($codigo) ?>"
                       required>

                <span class="ayuda">
                    Letras, números y guiones.
                    El código debe ser único.
                </span>

                <span class="error-campo"
                      id="errorCodigo"
                      aria-live="polite"></span>

                <span class="contador"
                      id="contadorCodigo">0/20</span>

            </div>

            <div class="campo">

                <label for="tipo">
                    Tipo o medida
                    <span class="obligatorio">*</span>
                </label>

                <input type="text"
                       id="tipo"
                       name="tipo"
                       maxlength="30"
                       placeholder="Ejemplo: 60"
                       value="<?= escapar($tipo) ?>"
                       required>

                <span class="contador"
                      id="contadorTipo">0/30</span>

            </div>

            <div class="campo">

                <label for="descripcion">
                    Descripción
                </label>

                <textarea id="descripcion"
                          name="descripcion"
                          maxlength="150"
                          placeholder="Descripción de la tarima"><?= escapar($descripcion) ?></textarea>

                <span class="ayuda">
                    Campo opcional.
                </span>

                <span class="contador"
                      id="contadorDescripcion">0/150</span>

            </div>

            <div class="campo">

                <label for="inventario">
                    Inventario inicial
                    <span class="obligatorio">*</span>
                </label>

                <input type="number"
                       id="inventario"
                       name="inventario_inicial"
                       min="0"
                       max="2147483647"
                       step="1"
                       placeholder="Ejemplo: 100"
                       value="<?= escapar($inventarioTexto) ?>"
                       required>

                <span class="ayuda">
                    Solo números enteros mayores o iguales a cero.
                </span>

                <span class="error-campo"
                      id="errorInventario"
                      aria-live="polite"></span>

            </div>

            <div class="campo">

                <label for="precio">
                    Precio unitario (MXN)
                    <span class="obligatorio">*</span>
                </label>

                <input type="number"
                       id="precio"
                       name="precio"
                       min="0.01"
                       max="99999999.99"
                       step="0.01"
                       placeholder="Ejemplo: 250.00"
                       value="<?= escapar($precioTexto) ?>"
                       required>

                <span class="ayuda">
                    Mayor que cero y máximo dos decimales.
                </span>

                <span class="error-campo"
                      id="errorPrecio"
                      aria-live="polite"></span>

            </div>

            <p class="ayuda">
                Los campos marcados con * son obligatorios.
            </p>

            <div class="botones">

                <button type="submit"
                        class="boton guardar">
                    Guardar tarima
                </button>

                <a href="tarimas.php"
                   class="boton cancelar">
                    Cancelar / Volver
                </a>

            </div>

        </form>

    </section>

</main>

<script>

const codigo = document.getElementById("codigo");
const tipo = document.getElementById("tipo");
const descripcion = document.getElementById("descripcion");
const inventario = document.getElementById("inventario");
const precio = document.getElementById("precio");

function actualizarContadores() {

    document.getElementById("contadorCodigo").textContent =
        codigo.value.length + "/20";

    document.getElementById("contadorTipo").textContent =
        tipo.value.length + "/30";

    document.getElementById("contadorDescripcion").textContent =
        descripcion.value.length + "/150";
}

// Eliminar caracteres inválidos del código
codigo.addEventListener("input", function() {

    const original = this.value.toUpperCase();

    const limpio = original
        .replace(/[^A-Z0-9-]/g, "")
        .slice(0, 20);

    this.value = limpio;

    document.getElementById("errorCodigo").textContent =
        original !== limpio
            ? "Solo se permiten letras, números y guiones."
            : "";

    actualizarContadores();
});

tipo.addEventListener("input", actualizarContadores);
descripcion.addEventListener("input", actualizarContadores);

// Validar inventario inicial
function validarInventario() {

    const valor = inventario.value;
    let error = "";

    if (inventario.validity.badInput) {

        error = "Ingresa un número entero válido.";

    } else if (valor !== "") {

        if (
            !/^\d+$/.test(valor) ||
            Number(valor) > 2147483647
        ) {
            error = "Ingresa un número entero entre 0 y 2147483647.";
        }
    }

    inventario.setCustomValidity(error);

    document.getElementById("errorInventario").textContent =
        error;
}

// Validar precio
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
            error = "Ingresa un precio mayor que cero y con máximo dos decimales.";
        }
    }

    precio.setCustomValidity(error);

    document.getElementById("errorPrecio").textContent =
        error;
}

inventario.addEventListener("input", validarInventario);
precio.addEventListener("input", validarPrecio);

document.getElementById("formTarima")
    .addEventListener("submit", function(evento) {

        validarInventario();
        validarPrecio();

        tipo.setCustomValidity(
            tipo.value.trim() === ""
                ? "El tipo o medida es obligatorio."
                : ""
        );

        if (!this.checkValidity()) {
            evento.preventDefault();
            this.reportValidity();
        }
    });

tipo.addEventListener("input", function() {
    this.setCustomValidity("");
});

actualizarContadores();

</script>

</body>
</html>
