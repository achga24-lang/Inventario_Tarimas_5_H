
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

$consulta = $conexion->prepare(
    "SELECT usuario, rol, activo
     FROM usuarios
     WHERE id_usuario = ?"
);

$consulta->execute([$_SESSION["id_usuario"]]);
$datos = $consulta->fetch(PDO::FETCH_ASSOC);

if (
    !$datos ||
    (int)$datos["activo"] !== 1 ||
    !in_array(
        $datos["rol"],
        ["Administrador", "Coadministrador"],
        true
    )
) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit;
}

$usuario = $datos["usuario"];
$rol = $datos["rol"];

$_SESSION["usuario"] = $usuario;
$_SESSION["rol"] = $rol;
?>

<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Menú principal | Sistema OP</title>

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
    gap: 23px;
    align-items: center;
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
    max-width: 1200px;
    margin: 40px auto;
    padding: 0 25px;
}

.encabezado {
    margin-bottom: 30px;
}

.encabezado h1 {
    font-size: 29px;
    margin-bottom: 10px;
}

.encabezado p {
    color: #596B82;
    line-height: 1.6;
}

.bienvenida {
    background: #FFFFFF;
    border: 1px solid #DCE3EC;
    border-radius: 12px;
    padding: 25px;
    margin-bottom: 25px;
}

.bienvenida h2 {
    font-size: 21px;
    margin-bottom: 10px;
}

.bienvenida p {
    color: #596B82;
    line-height: 1.6;
}

.rol {
    display: inline-block;
    background: #E8F0FE;
    color: #0A56CF;
    border-radius: 6px;
    padding: 8px 13px;
    font-size: 14px;
    font-weight: bold;
    margin-bottom: 15px;
}

.tarjetas {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 22px;
}

.tarjeta {
    background: #FFFFFF;
    border: 1px solid #DCE3EC;
    border-radius: 12px;
    padding: 25px;
    display: flex;
    flex-direction: column;
    min-height: 230px;
}

.tarjeta h3 {
    font-size: 20px;
    margin-bottom: 13px;
}

.tarjeta p {
    color: #596B82;
    line-height: 1.5;
    margin-bottom: 25px;
    flex-grow: 1;
}

.tarjeta a {
    display: block;
    text-align: center;
    color: #FFFFFF;
    text-decoration: none;
    padding: 13px;
    border-radius: 7px;
    font-weight: bold;
}

.azul a {
    background: #0A56CF;
}

.azul a:hover {
    background: #0846A8;
}

.naranja a {
    background: #B45309;
}

.naranja a:hover {
    background: #92400E;
}

.verde a {
    background: #2D7C31;
}

.verde a:hover {
    background: #24652A;
}

nav a:focus-visible,
.tarjeta a:focus-visible {
    outline: 2px solid #0A56CF;
    outline-offset: 4px;
}

.modulos-v2 {
    background: #F0F4F9;
    border: 1px solid #DCE3EC;
    border-radius: 10px;
    padding: 20px;
    margin-top: 25px;
    color: #596B82;
}

.modulos-v2 strong {
    color: #212428;
}

.modulos-v2 p {
    margin-top: 8px;
    line-height: 1.6;
}

@media (max-width: 1050px) {
    .tarjetas {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 800px) {
    header {
        padding: 18px;
        align-items: flex-start;
        flex-direction: column;
        gap: 15px;
    }

    nav {
        flex-wrap: wrap;
        gap: 15px;
    }

    .contenedor {
        padding: 0 15px;
    }
}

@media (max-width: 550px) {
    .tarjetas {
        grid-template-columns: 1fr;
    }

    .tarjeta {
        min-height: 200px;
    }
}

</style>
</head>

<body>

<header>

    <div class="logo">Sistema OP</div>

    <nav aria-label="Navegación principal">

        <a href="inicio.php"
           class="activo"
           aria-current="page">
            Inicio
        </a>

        <a href="tarimas.php">Tarimas</a>

        <a href="altas.php">Altas</a>

        <a href="ventas.php">Ventas</a>

        <a href="reportes.php">Reportes</a>

        <a class="salir" href="cerrar_sesion.php">
            Cerrar sesión
        </a>

    </nav>

</header>

<main class="contenedor">

    <section class="encabezado">

        <h1>Menú principal / Inicio</h1>

        <p>
            Resumen de acceso a las funciones principales
            de inventario.
        </p>

    </section>

    <section class="bienvenida">

        <h2>
            Bienvenido al Sistema OP,
            <?= htmlspecialchars(
                $usuario,
                ENT_QUOTES,
                "UTF-8"
            ) ?>
        </h2>

        <div class="rol">

            Rol:
            <?= htmlspecialchars(
                $rol,
                ENT_QUOTES,
                "UTF-8"
            ) ?>

        </div>

        <p>
            Accede a las funciones de inventario para
            consultar existencias, registrar movimientos
            y generar reportes.
        </p>

    </section>

    <section class="tarjetas">

        <article class="tarjeta azul">

            <h3>Tarimas / Existencias</h3>

            <p>
                Consulta y administra las existencias
                disponibles por tipo de tarima.
            </p>

            <a href="tarimas.php">
                Consultar existencias
            </a>

        </article>

        <article class="tarjeta naranja">

            <h3>Registrar Alta</h3>

            <p>
                Registra las entradas de tarimas
                fabricadas al inventario.
            </p>

            <a href="altas.php">
                Registrar entrada
            </a>

        </article>

        <article class="tarjeta verde">

            <h3>Registrar Venta</h3>

            <p>
                Registra las salidas de tarimas por ventas
                y los datos de entrega del cliente.
            </p>

            <a href="ventas.php">
                Registrar venta
            </a>

        </article>

        <article class="tarjeta azul">

            <h3>Reportes</h3>

            <p>
                Consulta el inventario actual, los movimientos
                por fecha y los importes de ventas.
            </p>

            <a href="reportes.php">
                Consultar reportes
            </a>

        </article>

    </section>

    <section class="modulos-v2">

        <strong>V2: Clientes</strong>

        <p>
            En una siguiente versión se incorporará
            la administración de clientes y la consulta
            de clientes frecuentes.
        </p>

    </section>

</main>

</body>
</html>