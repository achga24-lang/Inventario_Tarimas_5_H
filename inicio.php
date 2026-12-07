
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

$usuario = $_SESSION["usuario"];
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
    gap: 25px;
    align-items: center;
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

.tarjetas {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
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

    .tarjetas {
        grid-template-columns: 1fr;
    }

    .contenedor {
        padding: 0 15px;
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
        <a href="#" aria-disabled="true">Clientes (V2)</a>
        <a href="#" aria-disabled="true">Reportes (V2)</a>
        <a class="salir" href="cerrar_sesion.php">Cerrar sesión</a>
    </nav>
</header>

<main class="contenedor">

    <section class="encabezado">
        <h1>Menú principal / Inicio</h1>
        <p>Resumen de acceso a las funciones principales de inventario.</p>
    </section>

    <section class="bienvenida">
        <h2>Bienvenido al Sistema OP, <?php echo htmlspecialchars($usuario); ?></h2>
        <p>
            Accede a las funciones de inventario para consultar existencias
            y registrar movimientos.
        </p>
    </section>

    <section class="tarjetas">

        <article class="tarjeta azul">
            <h3>Tarimas / Existencias</h3>
            <p>Consulta las existencias disponibles por tipo de tarima.</p>
            <a href="tarimas.php">Consultar existencias</a>
        </article>

        <article class="tarjeta naranja">
            <h3>Registrar Alta</h3>
            <p>Registra las entradas de tarimas fabricadas al inventario.</p>
            <a href="altas.php">Registrar entrada</a>
        </article>

        <article class="tarjeta verde">
            <h3>Registrar Venta</h3>
            <p>Registra las salidas de tarimas por ventas.</p>
            <a href="ventas.php">Registrar venta</a>
        </article>

    </section>

    <section class="modulos-v2">
        <strong>V2: Clientes y Reportes</strong>
        <p>Estos módulos estarán disponibles en una siguiente versión.</p>
    </section>

</main>

</body>
</html>
