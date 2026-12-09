
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

// Validar usuario y permisos
$validar = $conexion->prepare(
    "SELECT id_usuario, usuario, rol, activo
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
$mensaje = "";
$id_tarima = 0;
$cantidadTexto = "";
$observaciones = "";

// Token de seguridad
if (empty($_SESSION["csrf_alta"])) {
    $_SESSION["csrf_alta"] =
        bin2hex(random_bytes(32));
}

// Recuperar mensaje de éxito
if (isset($_SESSION["mensaje_alta"])) {
    $mensaje = $_SESSION["mensaje_alta"];
    unset($_SESSION["mensaje_alta"]);
}

// Registrar entrada
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $token = $_POST["csrf"] ?? "";

    $id_tarima = filter_input(
        INPUT_POST,
        "id_tarima",
        FILTER_VALIDATE_INT
    );

    $cantidadTexto = is_string(
        $_POST["cantidad"] ?? null
    ) ? trim($_POST["cantidad"]) : "";

    $cantidad = filter_var(
        $cantidadTexto,
        FILTER_VALIDATE_INT,
        [
            "options" => [
                "min_range" => 1,
                "max_range" => 2147483647
            ]
        ]
    );

    $observaciones = is_string(
        $_POST["observaciones"] ?? null
    ) ? trim($_POST["observaciones"]) : "";

    if (
        !is_string($token) ||
        !hash_equals($_SESSION["csrf_alta"], $token)
    ) {

        $error = "Solicitud inválida. Actualiza la página.";

    } elseif (($_POST["confirmar"] ?? "") !== "1") {

        $error = "Debes confirmar el registro de la entrada.";

    } elseif (!$id_tarima || $id_tarima <= 0) {

        $error = "Selecciona una tarima válida.";

    } elseif (
        $cantidad === false ||
        !preg_match('/^[0-9]+$/D', $cantidadTexto)
    ) {

        $error = "La cantidad debe ser un número entero entre 1 y 2147483647.";

    } elseif (
        mb_strlen($observaciones, "UTF-8") > 255
    ) {

        $error = "Las observaciones no pueden superar los 255 caracteres.";

    } else {

        try {

            $conexion->beginTransaction();

            // Bloquear registro durante la operación
            $buscar = $conexion->prepare(
                "SELECT id_tarima, codigo, inventario_inicial
                 FROM tarimas
                 WHERE id_tarima = ?
                 AND activo = 1
                 FOR UPDATE"
            );

            $buscar->execute([$id_tarima]);

            $tarimaActual =
                $buscar->fetch(PDO::FETCH_ASSOC);

            if (!$tarimaActual) {
                throw new DomainException(
                    "La tarima no existe o está inactiva."
                );
            }

            // Consultar entradas acumuladas
            $entradas = $conexion->prepare(
                "SELECT COALESCE(SUM(cantidad), 0)
                 FROM altas
                 WHERE id_tarima = ?"
            );

            $entradas->execute([$id_tarima]);

            $totalEntradas =
                (int)$entradas->fetchColumn();

            // Consultar ventas acumuladas
            $ventas = $conexion->prepare(
                "SELECT COALESCE(SUM(cantidad), 0)
                 FROM ventas
                 WHERE id_tarima = ?"
            );

            $ventas->execute([$id_tarima]);

            $totalVentas =
                (int)$ventas->fetchColumn();

            $existenciasActuales =
                (int)$tarimaActual["inventario_inicial"]
                + $totalEntradas
                - $totalVentas;

            $existenciasNuevas =
                $existenciasActuales + $cantidad;

            if ($existenciasNuevas > 2147483647) {

                throw new DomainException(
                    "La entrada supera el límite de existencias permitido."
                );
            }

            // Registrar movimiento
            $sql = "INSERT INTO altas
                    (
                        id_tarima,
                        id_usuario,
                        cantidad,
                        fecha,
                        observaciones
                    )
                    VALUES (?, ?, ?, NOW(), ?)";

            $consulta = $conexion->prepare($sql);

            $consulta->execute([
                $id_tarima,
                $usuario["id_usuario"],
                $cantidad,
                $observaciones === ""
                    ? null
                    : $observaciones
            ]);

            // Actualizar disponibilidad
            $estado = $existenciasNuevas > 0
                ? "Disponible"
                : "No disponible";

            $actualizar = $conexion->prepare(
                "UPDATE tarimas
                 SET estado_disponibilidad = ?
                 WHERE id_tarima = ?"
            );

            $actualizar->execute([
                $estado,
                $id_tarima
            ]);

            $conexion->commit();

            $_SESSION["mensaje_alta"] =
                "Entrada registrada correctamente. "
                . "Tarima: " . $tarimaActual["codigo"]
                . ". Piezas ingresadas: " . $cantidad
                . ". Existencias actuales: "
                . $existenciasNuevas . ".";

            unset($_SESSION["csrf_alta"]);

            header("Location: altas.php");
            exit;

        } catch (DomainException $e) {

            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }

            $error = $e->getMessage();

        } catch (Throwable $e) {

            if ($conexion->inTransaction()) {
                $conexion->rollBack();
            }

            error_log($e->getMessage());

            $error = "No se pudo registrar la entrada. Inténtalo nuevamente.";
        }
    }
}

// Consultar tarimas activas y existencias
$sqlTarimas = "
    SELECT
        t.id_tarima,
        t.codigo,
        t.tipo,

        t.inventario_inicial
        + COALESCE(a.total_altas, 0)
        - COALESCE(v.total_ventas, 0)
        AS existencias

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

    ORDER BY t.tipo
";

$tarimas = $conexion->query($sqlTarimas)
    ->fetchAll(PDO::FETCH_ASSOC);

// Consultar historial
$sqlHistorial = "
    SELECT
        a.id_alta,
        a.cantidad,
        a.fecha,
        a.observaciones,
        t.codigo,
        t.tipo,
        u.usuario

    FROM altas a

    INNER JOIN tarimas t
        ON a.id_tarima = t.id_tarima

    INNER JOIN usuarios u
        ON a.id_usuario = u.id_usuario

    ORDER BY a.fecha DESC, a.id_alta DESC
";

$historial = $conexion->query($sqlHistorial)
    ->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="es">
<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1.0">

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
    line-height: 1.6;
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

.completo {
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

input:focus,
select:focus,
textarea:focus {
    outline: 2px solid #0A56CF;
    outline-offset: 2px;
}

.automatico {
    background: #F0F4F9;
    color: #596B82;
}

.ayuda {
    font-size: 12px;
    color: #596B82;
    line-height: 1.5;
}

.contador {
    text-align: right;
    color: #596B82;
    font-size: 12px;
}

.resumen {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    background: #F0F4F9;
    border: 1px solid #DCE3EC;
    padding: 20px;
    border-radius: 8px;
}

.resumen div {
    text-align: center;
}

.resumen span {
    display: block;
    color: #596B82;
    font-size: 13px;
    margin-bottom: 10px;
}

.resumen strong {
    color: #0A56CF;
    font-size: 25px;
    overflow-wrap: anywhere;
}

.botones {
    display: flex;
    gap: 12px;
}

.boton {
    flex: 1;
    background: #B45309;
    color: #FFFFFF;
    border: none;
    border-radius: 7px;
    padding: 15px;
    font-size: 14px;
    font-weight: bold;
    cursor: pointer;
    text-align: center;
    text-decoration: none;
}

.boton:hover {
    background: #92400E;
}

.boton:disabled {
    opacity: 0.5;
    cursor: not-allowed;
}

.cancelar {
    background: #E9EEF5;
    color: #34445A;
}

.cancelar:hover {
    background: #DCE3EC;
}

.mensaje {
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
    font-size: 14px;
    line-height: 1.6;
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

.error-campo {
    color: #B42318;
    font-size: 13px;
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
    overflow-wrap: anywhere;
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

dialog {
    position: fixed;
    inset: 0;
    margin: auto;
    width: 90%;
    max-width: 480px;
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
    color: #B45309;
    font-size: 22px;
    margin-bottom: 15px;
}

dialog p {
    color: #596B82;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 15px;
}

dialog .botones {
    margin-top: 20px;
}

@media (max-width: 800px) {

    header {
        padding: 18px;
        flex-direction: column;
        align-items: flex-start;
    }

    nav {
        gap: 14px;
    }

    .contenedor {
        padding: 0 15px;
    }

    .formulario {
        grid-template-columns: 1fr;
    }

    .completo {
        grid-column: auto;
    }

    .panel {
        padding: 18px;
    }

    .botones {
        flex-direction: column;
    }
}

@media (max-width: 450px) {

    .resumen {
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

        <a href="tarimas.php">Tarimas</a>

        <a href="altas.php" class="activo">Altas</a>

        <a href="ventas.php">Ventas</a>

        <a href="reportes.php">Reportes</a>

        <a href="cerrar_sesion.php" class="salir">
            Cerrar sesión
        </a>

    </nav>

</header>

<main class="contenedor">

    <section class="encabezado">

        <h1>Registrar entrada de tarimas</h1>

        <p>
            Registro de tarimas nuevas fabricadas
            que ingresan al inventario.
        </p>

        <p>
            Usuario:
            <strong><?= escapar($usuario["usuario"]) ?></strong>
            |
            Rol:
            <strong><?= escapar($usuario["rol"]) ?></strong>
        </p>

    </section>

    <section class="panel">

        <h2>Registrar entrada de tarimas</h2>

        <?php if ($error): ?>

            <div class="mensaje error" role="alert">
                <?= escapar($error) ?>
            </div>

        <?php endif; ?>

        <?php if ($mensaje): ?>

            <div class="mensaje exito" role="status">
                <?= escapar($mensaje) ?>
            </div>

        <?php endif; ?>

        <?php if (count($tarimas) === 0): ?>

            <div class="mensaje error">
                No hay tarimas activas disponibles.
                Registra una tarima antes de continuar.
            </div>

        <?php endif; ?>

        <form method="POST"
              id="formularioAlta"
              class="formulario"
              novalidate>

            <input type="hidden"
                   name="csrf"
                   value="<?= escapar($_SESSION["csrf_alta"]) ?>">

            <input type="hidden"
                   name="confirmar"
                   id="confirmar"
                   value="0">

            <div class="campo">

                <label for="id_tarima">
                    Seleccionar tipo de tarima *
                </label>

                <select name="id_tarima"
                        id="id_tarima"
                        required>

                    <option value="">
                        Selecciona una tarima
                    </option>

                    <?php foreach ($tarimas as $tarima): ?>

                        <option
                            value="<?= (int)$tarima["id_tarima"] ?>"
                            data-existencias="<?= escapar($tarima["existencias"]) ?>"
                            <?= (int)$id_tarima === (int)$tarima["id_tarima"]
                                ? "selected"
                                : "" ?>>

                            <?= escapar(
                                $tarima["codigo"]
                                . " - "
                                . $tarima["tipo"]
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <span class="error-campo"
                      id="errorTarima"
                      aria-live="polite"></span>

            </div>

            <div class="campo">

                <label for="cantidad">
                    Cantidad *
                </label>

                <input type="text"
                       inputmode="numeric"
                       name="cantidad"
                       id="cantidad"
                       maxlength="10"
                       value="<?= escapar($cantidadTexto) ?>"
                       placeholder="Ingresa la cantidad"
                       autocomplete="off"
                       required>

                <span class="ayuda">
                    Solo números enteros mayores que cero.
                </span>

                <span class="error-campo"
                      id="errorCantidad"
                      aria-live="polite"></span>

            </div>

            <div class="resumen completo">

                <div>
                    <span>Existencias actuales</span>
                    <strong id="existenciasActuales">—</strong>
                </div>

                <div>
                    <span>Piezas por ingresar</span>
                    <strong id="piezasEntrada">0</strong>
                </div>

                <div>
                    <span>Existencias estimadas</span>
                    <strong id="existenciasNuevas">—</strong>
                </div>

            </div>

            <div class="campo">

                <label for="fecha">Fecha</label>

                <input type="text"
                       id="fecha"
                       class="automatico"
                       value="Se registra automáticamente al guardar"
                       readonly>

            </div>

            <div class="campo">

                <label for="usuarioSesion">
                    Usuario de sesión
                </label>

                <input type="text"
                       id="usuarioSesion"
                       class="automatico"
                       value="<?= escapar($usuario["usuario"]) ?>"
                       readonly>

            </div>

            <div class="campo completo">

                <label for="observaciones">
                    Observaciones (opcional)
                </label>

                <textarea
                    name="observaciones"
                    id="observaciones"
                    maxlength="255"
                    placeholder="Escribe alguna observación..."><?= escapar($observaciones) ?></textarea>

                <span class="contador"
                      id="contadorObservaciones">
                    0/255
                </span>

            </div>

            <div class="botones completo">

                <button type="submit"
                        class="boton"
                        id="guardar"
                        <?= count($tarimas) === 0
                            ? "disabled"
                            : "" ?>>

                    GUARDAR ENTRADA

                </button>

                <a href="tarimas.php"
                   class="boton cancelar">

                    CANCELAR / VOLVER

                </a>

            </div>

        </form>

    </section>

    <section class="panel">

        <h2>Historial de entradas</h2>

        <p class="ayuda" style="margin-bottom: 15px;">

            Total de movimientos registrados:
            <?= count($historial) ?>

        </p>

        <div class="tabla-contenedor">

            <table>

                <thead>

                    <tr>
                        <th scope="col">ID Alta</th>
                        <th scope="col">Código</th>
                        <th scope="col">Tipo de tarima</th>
                        <th scope="col">Cantidad</th>
                        <th scope="col">Fecha</th>
                        <th scope="col">Usuario</th>
                        <th scope="col">Observaciones</th>
                    </tr>

                </thead>

                <tbody>

                <?php foreach ($historial as $alta): ?>

                    <tr>

                        <td>
                            <?= escapar($alta["id_alta"]) ?>
                        </td>

                        <td>
                            <?= escapar($alta["codigo"]) ?>
                        </td>

                        <td>
                            <?= escapar($alta["tipo"]) ?>
                        </td>

                        <td>
                            <?= escapar($alta["cantidad"]) ?>
                        </td>

                        <td>
                            <?= escapar($alta["fecha"]) ?>
                        </td>

                        <td>
                            <?= escapar($alta["usuario"]) ?>
                        </td>

                        <td>
                            <?= escapar(
                                $alta["observaciones"]
                                ?: "Sin observaciones"
                            ) ?>
                        </td>

                    </tr>

                <?php endforeach; ?>

                <?php if (count($historial) === 0): ?>

                    <tr>
                        <td colspan="7">
                            Todavía no hay entradas registradas.
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <a href="inicio.php" class="volver">
        ← Volver al menú principal
    </a>

</main>

<dialog id="ventanaConfirmacion"
        aria-labelledby="tituloConfirmacion">

    <h2 id="tituloConfirmacion">
        Confirmar entrada
    </h2>

    <p>
        ¿Estás seguro de que deseas registrar
        esta entrada de tarimas?
    </p>

    <p id="detalleConfirmacion"></p>

    <div class="botones">

        <button type="button"
                class="boton cancelar"
                id="cancelarConfirmacion">

            CANCELAR

        </button>

        <button type="button"
                class="boton"
                id="aceptarConfirmacion">

            CONFIRMAR

        </button>

    </div>

</dialog>

<script>

const formulario =
    document.getElementById("formularioAlta");

const tarima =
    document.getElementById("id_tarima");

const cantidad =
    document.getElementById("cantidad");

const observaciones =
    document.getElementById("observaciones");

const errorTarima =
    document.getElementById("errorTarima");

const errorCantidad =
    document.getElementById("errorCantidad");

const ventana =
    document.getElementById("ventanaConfirmacion");

const limite = 2147483647;

function obtenerExistencias() {

    if (tarima.value === "") {
        return null;
    }

    return Number(
        tarima.options[tarima.selectedIndex]
            .dataset.existencias
    );
}

function cantidadValida() {

    const valor = Number(cantidad.value);

    return /^[0-9]+$/.test(cantidad.value)
        && Number.isInteger(valor)
        && valor >= 1
        && valor <= limite;
}

function actualizarResumen() {

    const actuales = obtenerExistencias();

    const entrada = cantidadValida()
        ? Number(cantidad.value)
        : 0;

    document.getElementById(
        "existenciasActuales"
    ).textContent = actuales === null
        ? "—"
        : actuales;

    document.getElementById(
        "piezasEntrada"
    ).textContent = entrada;

    document.getElementById(
        "existenciasNuevas"
    ).textContent = actuales === null
        ? "—"
        : actuales + entrada;
}

function actualizarContador() {

    document.getElementById(
        "contadorObservaciones"
    ).textContent =
        observaciones.value.length + "/255";
}

cantidad.addEventListener("input", function() {

    errorCantidad.textContent = "";

    if (cantidad.value !== "" && !cantidadValida()) {

        errorCantidad.textContent =
            "Ingresa únicamente números enteros entre 1 y 2147483647.";
    }

    actualizarResumen();
});

tarima.addEventListener("change", function() {

    errorTarima.textContent = "";

    actualizarResumen();
});

observaciones.addEventListener(
    "input",
    actualizarContador
);

function validarFormulario() {

    errorTarima.textContent = "";
    errorCantidad.textContent = "";

    let valido = true;

    if (tarima.value === "") {

        errorTarima.textContent =
            "Debes seleccionar una tarima.";

        valido = false;
    }

    if (!cantidadValida()) {

        errorCantidad.textContent =
            "La cantidad debe ser un número entero mayor que cero y no superar 2147483647.";

        valido = false;

    } else if (
        obtenerExistencias() !== null &&
        obtenerExistencias() + Number(cantidad.value)
        > limite
    ) {

        errorCantidad.textContent =
            "La entrada supera el límite de existencias permitido.";

        valido = false;
    }

    return valido;
}

formulario.addEventListener("submit", function(evento) {

    evento.preventDefault();

    if (!validarFormulario()) {
        return;
    }

    const nombreTarima =
        tarima.options[tarima.selectedIndex].textContent.trim();

    document.getElementById(
        "detalleConfirmacion"
    ).textContent =
        "Tarima: " + nombreTarima
        + " | Cantidad: " + cantidad.value
        + " | Existencias estimadas: "
        + (obtenerExistencias() + Number(cantidad.value));

    ventana.showModal();
});

document.getElementById(
    "cancelarConfirmacion"
).addEventListener("click", function() {

    ventana.close();
});

document.getElementById(
    "aceptarConfirmacion"
).addEventListener("click", function() {

    if (!validarFormulario()) {

        ventana.close();
        return;
    }

    document.getElementById(
        "confirmar"
    ).value = "1";

    this.disabled = true;

    document.getElementById(
        "guardar"
    ).disabled = true;

    formulario.submit();
});

actualizarResumen();
actualizarContador();

</script>

</body>
</html>