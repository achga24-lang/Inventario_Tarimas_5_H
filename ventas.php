
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

function escapar($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES, "UTF-8");
}

$consultaUsuario = $conexion->prepare(
    "SELECT id_usuario, usuario, rol, activo
     FROM usuarios WHERE id_usuario = ?"
);

$consultaUsuario->execute([$_SESSION["id_usuario"]]);
$usuario = $consultaUsuario->fetch(PDO::FETCH_ASSOC);

if (
    !$usuario ||
    (int)$usuario["activo"] !== 1 ||
    !in_array($usuario["rol"], ["Administrador", "Coadministrador"], true)
) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit;
}

$_SESSION["usuario"] = $usuario["usuario"];
$_SESSION["rol"] = $usuario["rol"];

if (empty($_SESSION["csrf_venta"])) {
    $_SESSION["csrf_venta"] = bin2hex(random_bytes(32));
}

$mensaje = $_SESSION["mensaje_venta"] ?? "";
unset($_SESSION["mensaje_venta"]);

$error = "";
$idSeleccionado = "";
$cantidadIngresada = "";
$clienteIngresado = "";
$telefonoIngresado = "";
$direccionIngresada = "";
$referenciasIngresadas = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    try {

        foreach ([
            "id_tarima", "cantidad", "cliente_texto",
            "telefono", "direccion_entrega", "referencias",
            "csrf", "confirmar"
        ] as $campo) {
            if (isset($_POST[$campo]) && !is_string($_POST[$campo])) {
                throw new Exception("Solicitud incorrecta.");
            }
        }

        $idSeleccionado = $_POST["id_tarima"] ?? "";
        $cantidadIngresada = trim($_POST["cantidad"] ?? "");
        $clienteIngresado = trim($_POST["cliente_texto"] ?? "");
        $telefonoIngresado = trim($_POST["telefono"] ?? "");
        $direccionIngresada = trim($_POST["direccion_entrega"] ?? "");
        $referenciasIngresadas = trim($_POST["referencias"] ?? "");

        if (!hash_equals(
            $_SESSION["csrf_venta"],
            $_POST["csrf"] ?? ""
        )) {
            throw new Exception("Solicitud no válida. Actualiza la página.");
        }

        if (($_POST["confirmar"] ?? "") !== "1") {
            throw new Exception("Debes confirmar la venta.");
        }

        $id_tarima = filter_var(
            $idSeleccionado,
            FILTER_VALIDATE_INT
        );

        if (!$id_tarima || $id_tarima <= 0) {
            throw new Exception("Debes seleccionar una tarima.");
        }

        if (
            !preg_match('/^[0-9]+$/D', $cantidadIngresada) ||
            (float)$cantidadIngresada < 1 ||
            (float)$cantidadIngresada > 2147483647
        ) {
            throw new Exception(
                "La cantidad debe ser un número entero mayor que cero."
            );
        }

        $cantidad = (int)$cantidadIngresada;

        if (
            $clienteIngresado === "" ||
            mb_strlen($clienteIngresado, "UTF-8") > 120 ||
            !preg_match("/^[\p{L}\p{M}\p{N} .,&'()\-]+$/u", $clienteIngresado) ||
            !preg_match('/\p{L}/u', $clienteIngresado)
        ) {
            throw new Exception("Ingresa un nombre de cliente válido.");
        }

        if (!preg_match('/^[0-9]{10}$/D', $telefonoIngresado)) {
            throw new Exception(
                "El teléfono debe contener exactamente 10 dígitos."
            );
        }

        if (
            $direccionIngresada === "" ||
            mb_strlen($direccionIngresada, "UTF-8") > 255 ||
            !preg_match('/\p{L}/u', $direccionIngresada)
        ) {
            throw new Exception(
                "Ingresa una dirección de entrega válida de máximo 255 caracteres."
            );
        }

        if (mb_strlen($referenciasIngresadas, "UTF-8") > 255) {
            throw new Exception(
                "Las referencias no pueden superar 255 caracteres."
            );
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
            throw new Exception(
                "La tarima seleccionada no existe o está inactiva."
            );
        }

        $consultaAltas = $conexion->prepare(
            "SELECT COALESCE(SUM(cantidad), 0)
             FROM altas WHERE id_tarima = ?"
        );

        $consultaAltas->execute([$id_tarima]);
        $totalAltas = (int)$consultaAltas->fetchColumn();

        $consultaVentas = $conexion->prepare(
            "SELECT COALESCE(SUM(cantidad), 0)
             FROM ventas WHERE id_tarima = ?"
        );

        $consultaVentas->execute([$id_tarima]);
        $totalVentas = (int)$consultaVentas->fetchColumn();

        $existencias =
            (int)$tarima["inventario_inicial"]
            + $totalAltas
            - $totalVentas;

        if ($cantidad > $existencias) {
            throw new Exception(
                "No hay suficientes existencias. Disponibles: "
                . $existencias
            );
        }

        $precio = $tarima["precio"];

        if ((float)$precio <= 0) {
            throw new Exception("La tarima no tiene un precio válido.");
        }

        $existenciasRestantes = $existencias - $cantidad;

        $insertar = $conexion->prepare(
            "INSERT INTO ventas (
                id_tarima,
                id_usuario,
                cantidad,
                precio_unitario,
                cliente_texto,
                telefono,
                direccion_entrega,
                referencias,
                fecha
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())"
        );

        $insertar->execute([
            $id_tarima,
            $usuario["id_usuario"],
            $cantidad,
            $precio,
            $clienteIngresado,
            $telefonoIngresado,
            $direccionIngresada,
            $referenciasIngresadas !== ""
                ? $referenciasIngresadas
                : null
        ]);

        $estado = $existenciasRestantes > 0
            ? "Disponible"
            : "No disponible";

        $actualizar = $conexion->prepare(
            "UPDATE tarimas
             SET estado_disponibilidad = ?
             WHERE id_tarima = ?"
        );

        $actualizar->execute([$estado, $id_tarima]);

        $conexion->commit();

        $_SESSION["mensaje_venta"] =
            "Venta registrada correctamente. Tarima: "
            . $tarima["codigo"]
            . ". Piezas vendidas: "
            . $cantidad
            . ". Existencias restantes: "
            . $existenciasRestantes
            . ".";

        unset($_SESSION["csrf_venta"]);

        header("Location: ventas.php");
        exit;

    } catch (PDOException $e) {

        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }

        error_log($e->getMessage());

        $error = "No fue posible registrar la venta. Inténtalo nuevamente.";

    } catch (Exception $e) {

        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }

        $error = $e->getMessage();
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

$tarimas = $conexion->query($sqlTarimas)
    ->fetchAll(PDO::FETCH_ASSOC);

$sqlHistorial = "
    SELECT
        v.id_venta,
        t.codigo,
        t.tipo,
        v.cantidad,
        v.precio_unitario,
        v.cantidad * v.precio_unitario AS importe,
        v.cliente_texto,
        v.telefono,
        v.direccion_entrega,
        v.referencias,
        v.fecha,
        u.usuario

    FROM ventas v

    INNER JOIN tarimas t
        ON v.id_tarima = t.id_tarima

    INNER JOIN usuarios u
        ON v.id_usuario = u.id_usuario

    ORDER BY v.fecha DESC, v.id_venta DESC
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
    margin-bottom: 5px;
}

.usuario {
    font-weight: bold;
    color: #212428 !important;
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
    min-height: 80px;
}

input:focus,
select:focus,
textarea:focus {
    outline: 2px solid #2D7C31;
    outline-offset: 1px;
}

input[readonly] {
    background: #F1F4F8;
    color: #596B82;
}

.ayuda {
    color: #596B82;
    font-size: 12px;
}

.error-campo {
    color: #B42318;
    font-size: 12px;
    min-height: 14px;
}

.invalido {
    border-color: #B42318;
}

.contador {
    font-size: 12px;
    color: #596B82;
    text-align: right;
}

.subtitulo {
    grid-column: 1 / -1;
    color: #2D7C31;
    font-size: 17px;
    padding-bottom: 12px;
    border-bottom: 1px solid #DCE3EC;
}

.resumen {
    grid-column: 1 / -1;
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    background: #EAF2EA;
    border-radius: 9px;
    padding: 20px;
    gap: 15px;
}

.indicador {
    text-align: center;
    overflow-wrap: anywhere;
}

.indicador span {
    display: block;
    color: #596B82;
    font-size: 12px;
    margin-bottom: 10px;
}

.indicador strong {
    color: #2D7C31;
    font-size: 23px;
}

.acciones {
    grid-column: 1 / -1;
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 15px;
}

.boton {
    background: #2D7C31;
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
    background: #24652A;
}

.boton:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

.secundario {
    background: #E8EDF3;
    color: #35465B;
}

.secundario:hover {
    background: #DCE3EC;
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
    min-width: 1050px;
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
    overflow-wrap: anywhere;
}

tbody tr:hover {
    background: #F8F9FB;
}

.total-registros {
    color: #596B82;
    font-size: 13px;
    margin-bottom: 18px;
}

.ver-entrega {
    color: #0A56CF;
    background: none;
    border: none;
    cursor: pointer;
    font-size: 13px;
    font-weight: bold;
    text-decoration: underline;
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

.modal {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.55);
    align-items: center;
    justify-content: center;
    padding: 20px;
    z-index: 1000;
}

.modal.visible {
    display: flex;
}

.modal-contenido {
    background: #FFFFFF;
    border-radius: 12px;
    padding: 28px;
    width: 100%;
    max-width: 600px;
    max-height: 90vh;
    overflow-y: auto;
    box-shadow: 0 8px 30px rgba(0,0,0,0.2);
}

.modal-contenido h2 {
    color: #2D7C31;
    margin-bottom: 18px;
}

.modal-contenido p {
    color: #596B82;
    font-size: 14px;
    line-height: 1.7;
    margin-bottom: 15px;
}

.detalles {
    background: #EAF2EA;
    border-radius: 8px;
    padding: 15px;
    margin-bottom: 20px;
    font-size: 14px;
    line-height: 1.8;
    white-space: pre-line;
    overflow-wrap: anywhere;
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

    .resumen {
        grid-template-columns: 1fr 1fr;
    }

    .panel {
        padding: 18px;
    }
}

@media (max-width: 450px) {

    .acciones {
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
        <a href="altas.php">Altas</a>
        <a href="ventas.php" class="activo">Ventas</a>
        <a href="reportes.php">Reportes</a>
        <a href="cerrar_sesion.php" class="salir">
            Cerrar sesión
        </a>
    </nav>

</header>

<main class="contenedor">

    <section class="encabezado">

        <h1>Registro de ventas</h1>

        <p>
            Registra las salidas de tarimas y los datos
            necesarios para su entrega.
        </p>

        <p class="usuario">
            Usuario: <?= escapar($usuario["usuario"]) ?>
            | Rol: <?= escapar($usuario["rol"]) ?>
        </p>

    </section>

    <section class="panel">

        <h2>Registrar nueva venta</h2>

        <?php if ($mensaje !== ""): ?>

            <div class="mensaje exito" role="status">
                <?= escapar($mensaje) ?>
            </div>

        <?php endif; ?>

        <?php if ($error !== ""): ?>

            <div class="mensaje error" role="alert">
                <?= escapar($error) ?>
            </div>

        <?php endif; ?>

        <form method="POST"
              action="ventas.php"
              class="formulario"
              id="formVenta"
              novalidate>

            <input type="hidden"
                   name="csrf"
                   value="<?= escapar($_SESSION["csrf_venta"]) ?>">

            <input type="hidden"
                   name="confirmar"
                   id="confirmar"
                   value="0">

            <h3 class="subtitulo">Datos de la venta</h3>

            <div class="campo completo">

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
                            data-existencias="<?= (int)$tarima["existencias"] ?>"
                            data-precio="<?= escapar($tarima["precio"]) ?>"
                            data-codigo="<?= escapar($tarima["codigo"]) ?>"

                            <?= (int)$tarima["existencias"] <= 0
                                ? "disabled" : "" ?>

                            <?= (string)$idSeleccionado ===
                                (string)$tarima["id_tarima"] &&
                                (int)$tarima["existencias"] > 0
                                ? "selected" : "" ?>
                        >

                            <?= escapar(
                                $tarima["codigo"]
                                . " - "
                                . $tarima["tipo"]
                                . " | Disponibles: "
                                . $tarima["existencias"]
                                . " | Precio: $"
                                . number_format($tarima["precio"], 2)
                            ) ?>

                        </option>

                    <?php endforeach; ?>

                </select>

                <span class="ayuda">
                    Selecciona una tarima con existencias disponibles.
                </span>

                <span class="error-campo"
                      id="errorTarima"
                      aria-live="polite"></span>

            </div>

            <div class="campo completo">

                <label for="cantidad">Cantidad *</label>

                <input type="text"
                       inputmode="numeric"
                       name="cantidad"
                       id="cantidad"
                       maxlength="10"
                       placeholder="Ingresa la cantidad"
                       value="<?= escapar($cantidadIngresada) ?>"
                       required>

                <span class="ayuda">
                    Solo números enteros mayores que cero.
                </span>

                <span class="error-campo"
                      id="errorCantidad"
                      aria-live="polite"></span>

            </div>

            <div class="resumen">

                <div class="indicador">
                    <span>Existencias actuales</span>
                    <strong id="existencias">—</strong>
                </div>

                <div class="indicador">
                    <span>Precio unitario</span>
                    <strong id="precio">$0.00</strong>
                </div>

                <div class="indicador">
                    <span>Importe total</span>
                    <strong id="importe">$0.00</strong>
                </div>

                <div class="indicador">
                    <span>Existencias restantes</span>
                    <strong id="restantes">—</strong>
                </div>

            </div>

            <h3 class="subtitulo">
                Datos del cliente y entrega
            </h3>

            <div class="campo">

                <label for="cliente_texto">
                    Nombre del cliente *
                </label>

                <input type="text"
                       name="cliente_texto"
                       id="cliente_texto"
                       maxlength="120"
                       placeholder="Nombre del cliente o empresa"
                       value="<?= escapar($clienteIngresado) ?>"
                       required>

                <span class="contador" id="contadorCliente">
                    0/120
                </span>

                <span class="error-campo"
                      id="errorCliente"
                      aria-live="polite"></span>

            </div>

            <div class="campo">

                <label for="telefono">
                    Número telefónico *
                </label>

                <input type="tel"
                       inputmode="numeric"
                       name="telefono"
                       id="telefono"
                       maxlength="10"
                       placeholder="Número de 10 dígitos"
                       value="<?= escapar($telefonoIngresado) ?>"
                       required>

                <span class="contador" id="contadorTelefono">
                    0/10
                </span>

                <span class="ayuda">
                    Únicamente 10 dígitos, sin espacios ni guiones.
                </span>

                <span class="error-campo"
                      id="errorTelefono"
                      aria-live="polite"></span>

            </div>

            <div class="campo completo">

                <label for="direccion_entrega">
                    Dirección de entrega *
                </label>

                <textarea
                    name="direccion_entrega"
                    id="direccion_entrega"
                    maxlength="255"
                    placeholder="Calle, número, colonia, municipio, estado y código postal."
                    required><?= escapar($direccionIngresada) ?></textarea>

                <span class="contador" id="contadorDireccion">
                    0/255
                </span>

                <span class="error-campo"
                      id="errorDireccion"
                      aria-live="polite"></span>

            </div>

            <div class="campo completo">

                <label for="referencias">
                    Referencias del domicilio (opcional)
                </label>

                <textarea
                    name="referencias"
                    id="referencias"
                    maxlength="255"
                    placeholder="Escribe referencias para facilitar la entrega."
                ><?= escapar($referenciasIngresadas) ?></textarea>

                <span class="contador" id="contadorReferencias">
                    0/255
                </span>

                <span class="error-campo"
                      id="errorReferencias"
                      aria-live="polite"></span>

            </div>

            <div class="campo">

                <label>Fecha</label>

                <input type="text"
                       value="Se registra automáticamente al guardar"
                       readonly>

            </div>

            <div class="campo">

                <label>Usuario de sesión</label>

                <input type="text"
                       value="<?= escapar($usuario["usuario"]) ?>"
                       readonly>

            </div>

            <div class="acciones">

                <button type="submit"
                        class="boton"
                        id="guardar">
                    REGISTRAR VENTA
                </button>

                <a href="tarimas.php"
                   class="boton secundario">
                    CANCELAR / VOLVER
                </a>

            </div>

        </form>

    </section>

    <section class="panel">

        <h2>Historial de ventas</h2>

        <p class="total-registros">
            Total de movimientos registrados:
            <?= count($historial) ?>
        </p>

        <div class="tabla-contenedor">

            <table>

                <thead>
                    <tr>
                        <th>ID Venta</th>
                        <th>Tarima</th>
                        <th>Cantidad</th>
                        <th>Precio unitario</th>
                        <th>Importe total</th>
                        <th>Cliente</th>
                        <th>Entrega</th>
                        <th>Usuario</th>
                        <th>Fecha</th>
                    </tr>
                </thead>

                <tbody>

                    <?php foreach ($historial as $venta): ?>

                        <tr>

                            <td>
                                <?= escapar($venta["id_venta"]) ?>
                            </td>

                            <td>
                                <?= escapar(
                                    $venta["codigo"]
                                    . " - "
                                    . $venta["tipo"]
                                ) ?>
                            </td>

                            <td>
                                <?= escapar($venta["cantidad"]) ?>
                            </td>

                            <td>
                                $<?= number_format(
                                    $venta["precio_unitario"], 2
                                ) ?>
                            </td>

                            <td>
                                $<?= number_format(
                                    $venta["importe"], 2
                                ) ?>
                            </td>

                            <td>
                                <?= escapar($venta["cliente_texto"]) ?>
                            </td>

                            <td>

                                <?php if (
                                    !empty($venta["telefono"]) ||
                                    !empty($venta["direccion_entrega"])
                                ): ?>

                                    <button
                                        type="button"
                                        class="ver-entrega"
                                        data-cliente="<?= escapar($venta["cliente_texto"]) ?>"
                                        data-telefono="<?= escapar($venta["telefono"]) ?>"
                                        data-direccion="<?= escapar($venta["direccion_entrega"]) ?>"
                                        data-referencias="<?= escapar($venta["referencias"]) ?>"
                                    >
                                        Ver entrega
                                    </button>

                                <?php else: ?>

                                    Sin datos registrados

                                <?php endif; ?>

                            </td>

                            <td>
                                <?= escapar($venta["usuario"]) ?>
                            </td>

                            <td>
                                <?= escapar($venta["fecha"]) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (count($historial) === 0): ?>

                        <tr>
                            <td colspan="9">
                                Todavía no hay ventas registradas.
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

<!-- Confirmación de venta -->

<div class="modal"
     id="modal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tituloModal">

    <div class="modal-contenido">

        <h2 id="tituloModal">Confirmar venta</h2>

        <p>
            Verifica los datos de la venta y de la entrega
            antes de confirmar el registro.
        </p>

        <div class="detalles" id="detallesVenta"></div>

        <div class="acciones">

            <button type="button"
                    class="boton secundario"
                    id="cancelarModal">
                CANCELAR
            </button>

            <button type="button"
                    class="boton"
                    id="confirmarModal">
                CONFIRMAR
            </button>

        </div>

    </div>

</div>

<!-- Consulta de datos de entrega -->

<div class="modal"
     id="modalEntrega"
     role="dialog"
     aria-modal="true"
     aria-labelledby="tituloEntrega">

    <div class="modal-contenido">

        <h2 id="tituloEntrega">Datos de entrega</h2>

        <div class="detalles" id="detallesEntrega"></div>

        <button type="button"
                class="boton secundario"
                id="cerrarEntrega">
            CERRAR
        </button>

    </div>

</div>

<script>

const formulario = document.getElementById("formVenta");
const tarima = document.getElementById("id_tarima");
const cantidad = document.getElementById("cantidad");
const cliente = document.getElementById("cliente_texto");
const telefono = document.getElementById("telefono");
const direccion = document.getElementById("direccion_entrega");
const referencias = document.getElementById("referencias");

const modal = document.getElementById("modal");
const modalEntrega = document.getElementById("modalEntrega");

const guardar = document.getElementById("guardar");
const cancelarModal = document.getElementById("cancelarModal");
const confirmarModal = document.getElementById("confirmarModal");
const cerrarEntrega = document.getElementById("cerrarEntrega");

let botonEntregaAnterior = null;

function moneda(valor) {

    return new Intl.NumberFormat("es-MX", {
        style: "currency",
        currency: "MXN"
    }).format(valor);
}

function mostrarError(campo, idError, mensaje) {

    document.getElementById(idError).textContent = mensaje;

    campo.classList.toggle(
        "invalido",
        mensaje !== ""
    );

    campo.setAttribute(
        "aria-invalid",
        mensaje !== "" ? "true" : "false"
    );
}

function obtenerDatos() {

    const opcion = tarima.options[tarima.selectedIndex];

    return {
        existencias: Number(opcion.dataset.existencias || 0),
        precio: Number(opcion.dataset.precio || 0),
        codigo: opcion.dataset.codigo || ""
    };
}

function cantidadValida() {

    const valor = cantidad.value.trim();

    return /^[0-9]+$/.test(valor)
        && Number.isInteger(Number(valor))
        && Number(valor) > 0
        && Number(valor) <= 2147483647;
}

function validarTarima() {

    let mensaje = "";

    if (!tarima.value) {
        mensaje = "Debes seleccionar una tarima.";
    } else if (obtenerDatos().existencias <= 0) {
        mensaje = "La tarima no tiene existencias.";
    }

    mostrarError(tarima, "errorTarima", mensaje);

    return mensaje === "";
}

function validarCantidad() {

    let mensaje = "";

    if (!cantidadValida()) {

        mensaje =
            "Ingresa únicamente números enteros mayores que cero y no superiores a 2147483647.";

    } else if (
        tarima.value &&
        Number(cantidad.value) > obtenerDatos().existencias
    ) {

        mensaje =
            "No hay suficientes existencias. Disponibles: "
            + obtenerDatos().existencias;
    }

    mostrarError(cantidad, "errorCantidad", mensaje);

    return mensaje === "";
}

function validarCliente() {

    const valor = cliente.value.trim();

    let mensaje = "";

    if (valor === "") {

        mensaje = "Debes ingresar el nombre del cliente.";

    } else if ([...valor].length > 120) {

        mensaje = "El nombre no puede superar 120 caracteres.";

    } else if (
        !/^[\p{L}\p{M}\p{N} .,&'()\-]+$/u.test(valor)
        || !/\p{L}/u.test(valor)
    ) {

        mensaje = "Ingresa un nombre de cliente válido.";
    }

    mostrarError(cliente, "errorCliente", mensaje);

    return mensaje === "";
}

function validarTelefono() {

    let mensaje = "";

    if (!/^[0-9]{10}$/.test(telefono.value)) {

        mensaje =
            "El teléfono debe contener exactamente 10 dígitos.";
    }

    mostrarError(telefono, "errorTelefono", mensaje);

    return mensaje === "";
}

function validarDireccion() {

    const valor = direccion.value.trim();

    let mensaje = "";

    if (valor === "") {

        mensaje = "Debes ingresar la dirección de entrega.";

    } else if ([...valor].length > 255) {

        mensaje = "La dirección no puede superar 255 caracteres.";

    } else if (!/\p{L}/u.test(valor)) {

        mensaje = "Ingresa una dirección válida.";
    }

    mostrarError(direccion, "errorDireccion", mensaje);

    return mensaje === "";
}

function validarReferencias() {

    let mensaje = "";

    if ([...referencias.value].length > 255) {

        mensaje =
            "Las referencias no pueden superar 255 caracteres.";
    }

    mostrarError(
        referencias,
        "errorReferencias",
        mensaje
    );

    return mensaje === "";
}

function actualizarResumen() {

    const datos = obtenerDatos();

    const piezas = cantidadValida()
        ? Number(cantidad.value)
        : 0;

    const seleccionada = tarima.value !== "";

    const excede =
        seleccionada && piezas > datos.existencias;

    document.getElementById("existencias").textContent =
        seleccionada ? datos.existencias : "—";

    document.getElementById("precio").textContent =
        moneda(datos.precio);

    document.getElementById("importe").textContent =
        seleccionada && !excede
        ? moneda(datos.precio * piezas)
        : moneda(0);

    const restantes = document.getElementById("restantes");

    restantes.textContent = seleccionada
        ? (excede
            ? "Insuficientes"
            : datos.existencias - piezas)
        : "—";

    restantes.style.color = excede
        ? "#B42318"
        : "#2D7C31";
}

function actualizarContadores() {

    document.getElementById("contadorCliente").textContent =
        [...cliente.value].length + "/120";

    document.getElementById("contadorTelefono").textContent =
        telefono.value.length + "/10";

    document.getElementById("contadorDireccion").textContent =
        [...direccion.value].length + "/255";

    document.getElementById("contadorReferencias").textContent =
        [...referencias.value].length + "/255";
}

tarima.addEventListener("change", function() {

    validarTarima();

    if (cantidad.value !== "") {
        validarCantidad();
    }

    actualizarResumen();
});

cantidad.addEventListener("input", function() {

    validarCantidad();
    actualizarResumen();
});

cliente.addEventListener("input", function() {

    actualizarContadores();
    validarCliente();
});

telefono.addEventListener("input", function() {

    const original = telefono.value;

    telefono.value = original
        .replace(/[^0-9]/g, "")
        .slice(0, 10);

    actualizarContadores();

    if (original !== telefono.value) {

        mostrarError(
            telefono,
            "errorTelefono",
            "Solo se permiten números."
        );

    } else {

        validarTelefono();
    }
});

direccion.addEventListener("input", function() {

    actualizarContadores();
    validarDireccion();
});

referencias.addEventListener("input", function() {

    actualizarContadores();
    validarReferencias();
});

formulario.addEventListener("submit", function(evento) {

    evento.preventDefault();

    const validaciones = [
        [validarTarima(), tarima],
        [validarCantidad(), cantidad],
        [validarCliente(), cliente],
        [validarTelefono(), telefono],
        [validarDireccion(), direccion],
        [validarReferencias(), referencias]
    ];

    const incorrecto = validaciones.find(
        elemento => !elemento[0]
    );

    if (incorrecto) {
        incorrecto[1].focus();
        return;
    }

    const datos = obtenerDatos();
    const piezas = Number(cantidad.value);

    document.getElementById("detallesVenta").textContent =

        "Tarima: " + datos.codigo + "\n" +
        "Cantidad: " + piezas + " piezas\n" +
        "Precio unitario: " + moneda(datos.precio) + "\n" +
        "Importe total: " + moneda(datos.precio * piezas) + "\n" +
        "Existencias restantes: " +
        (datos.existencias - piezas) + "\n\n" +

        "Cliente: " + cliente.value.trim() + "\n" +
        "Teléfono: " + telefono.value + "\n" +
        "Dirección: " + direccion.value.trim() + "\n" +
        "Referencias: " +
        (referencias.value.trim() || "Sin referencias");

    modal.classList.add("visible");

    cancelarModal.focus();
});

function cerrarConfirmacion() {

    modal.classList.remove("visible");

    document.getElementById("confirmar").value = "0";

    guardar.focus();
}

cancelarModal.addEventListener(
    "click",
    cerrarConfirmacion
);

confirmarModal.addEventListener("click", function() {

    document.getElementById("confirmar").value = "1";

    confirmarModal.disabled = true;
    cancelarModal.disabled = true;
    guardar.disabled = true;

    formulario.submit();
});

// Mostrar datos de entrega del historial

document.querySelectorAll(".ver-entrega")
    .forEach(function(boton) {

        boton.addEventListener("click", function() {

            botonEntregaAnterior = boton;

            document.getElementById("detallesEntrega").textContent =

                "Cliente: " + boton.dataset.cliente + "\n\n" +
                "Teléfono: " +
                (boton.dataset.telefono || "Sin registrar") + "\n\n" +

                "Dirección de entrega: " +
                (boton.dataset.direccion || "Sin registrar") + "\n\n" +

                "Referencias: " +
                (boton.dataset.referencias || "Sin referencias");

            modalEntrega.classList.add("visible");

            cerrarEntrega.focus();
        });
    });

function ocultarEntrega() {

    modalEntrega.classList.remove("visible");

    if (botonEntregaAnterior) {
        botonEntregaAnterior.focus();
    }
}

cerrarEntrega.addEventListener(
    "click",
    ocultarEntrega
);

document.addEventListener("keydown", function(evento) {

    if (modal.classList.contains("visible")) {

        if (evento.key === "Escape") {
            cerrarConfirmacion();
        }

        if (evento.key === "Tab") {

            evento.preventDefault();

            if (document.activeElement === cancelarModal) {
                confirmarModal.focus();
            } else {
                cancelarModal.focus();
            }
        }

    } else if (modalEntrega.classList.contains("visible")) {

        if (evento.key === "Escape") {
            ocultarEntrega();
        }

        if (evento.key === "Tab") {
            evento.preventDefault();
            cerrarEntrega.focus();
        }
    }
});

actualizarResumen();
actualizarContadores();

</script>

</body>
</html>

