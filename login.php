
<?php
session_start();
require_once "conexion.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $usuario = trim($_POST["usuario"] ?? "");
    $contrasena = $_POST["contrasena"] ?? "";

    $sql = "SELECT * FROM usuarios
            WHERE usuario = ? AND activo = 1";

    $consulta = $conexion->prepare($sql);
    $consulta->execute([$usuario]);
    $datos = $consulta->fetch(PDO::FETCH_ASSOC);

    if ($datos && password_verify($contrasena, $datos["contrasena"])) {
        session_regenerate_id(true);

        $_SESSION["id_usuario"] = $datos["id_usuario"];
        $_SESSION["usuario"] = $datos["usuario"];
        $_SESSION["rol"] = $datos["rol"];

        header("Location: inicio.php");
        exit;
    } else {
        $error = "Usuario o contraseña incorrectos.";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inicio de sesión | Sistema OP</title>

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
            min-height: 100vh;
        }

        .barra-superior {
            background: #FFFFFF;
            min-height: 75px;
            padding: 0 5%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #E5E9F0;
        }

        .marca {
            color: #0A56CF;
            font-size: 25px;
            font-weight: bold;
        }

        .menu {
            display: flex;
            align-items: center;
            gap: 30px;
        }

        .menu span {
            color: #596B82;
            font-size: 14px;
        }

        .menu .cerrar {
            color: #B42318;
            font-weight: bold;
        }

        .contenido {
            max-width: 1200px;
            margin: 35px auto;
            padding: 0 25px;
        }

        .titulo {
            margin-bottom: 22px;
        }

        .titulo h1 {
            font-size: 28px;
            margin-bottom: 5px;
        }

        .titulo p {
            color: #596B82;
            font-size: 14px;
        }

        .tarjeta-login {
            background: #FFFFFF;
            border: 1px solid #DCE3EC;
            border-radius: 15px;
            padding: 15px;
            display: grid;
            grid-template-columns: 32% 68%;
            gap: 25px;
            min-height: 390px;
            align-items: stretch;
        }

        .panel-azul {
            background: #1B447C;
            color: #FFFFFF;
            border-radius: 10px;
            padding: 35px 25px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .panel-azul h2 {
            font-size: 29px;
            margin-bottom: 12px;
        }

        .panel-azul h3 {
            font-size: 16px;
            font-weight: normal;
        }

        .panel-azul p {
            font-size: 13px;
            color: #E6EDF7;
        }

        .formulario {
            padding: 30px 35px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .formulario h2 {
            font-size: 25px;
            margin-bottom: 25px;
        }

        label {
            display: block;
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 8px;
        }

        input {
            width: 100%;
            padding: 13px;
            border: 1px solid #C9D3E0;
            border-radius: 7px;
            margin-bottom: 20px;
            font-size: 15px;
        }

        input:focus {
            outline: 3px solid #0A56CF;
            outline-offset: 2px;
        }

        button {
            width: 100%;
            padding: 14px;
            background: #0A56CF;
            color: #FFFFFF;
            border: none;
            border-radius: 7px;
            font-size: 15px;
            font-weight: bold;
            cursor: pointer;
            margin-top: 12px;
        }

        button:hover {
            background: #0846A8;
        }

        .mensaje-error {
            background: #FDECEC;
            color: #B42318;
            border: 1px solid #F3B6B2;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 18px;
            font-size: 14px;
        }

        @media (max-width: 750px) {
            .barra-superior {
                padding: 18px;
            }

            .menu {
                display: none;
            }

            .contenido {
                margin: 22px auto;
                padding: 0 15px;
            }

            .tarjeta-login {
                grid-template-columns: 1fr;
            }

            .panel-azul {
                min-height: 180px;
            }

            .formulario {
                padding: 25px 15px;
            }
        }
    </style>
</head>

<body>

<header class="barra-superior">
    <div class="marca">Sistema OP</div>

    <nav class="menu">
        <span>Inicio</span>
        <span>Tarimas</span>
        <span>Altas</span>
        <span>Ventas</span>
        <span>Clientes (V2)</span>
        <span>Reportes (V2)</span>
        <span class="cerrar">Cerrar sesión</span>
    </nav>
</header>

<main class="contenido">

    <div class="titulo">
        <h1>Inicio de sesión</h1>
        <p>Consulta de inventario</p>
    </div>

    <section class="tarjeta-login">

        <div class="panel-azul">
            <div>
                <h2>Sistema OP</h2>
                <h3>Control de Inventario de Tarimas</h3>
            </div>

            <p>Acceso privado para usuarios autorizados.</p>
        </div>

        <div class="formulario">

            <h2>Inicio de sesión</h2>

            <?php if ($error !== ""): ?>
                <div class="mensaje-error">
                    ⚠ <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php">

                <label for="usuario">Usuario</label>
                <input
                    type="text"
                    id="usuario"
                    name="usuario"
                    placeholder="Ingresa tu usuario"
                    required
                >

                <label for="contrasena">Contraseña</label>
                <input
                    type="password"
                    id="contrasena"
                    name="contrasena"
                    placeholder="Ingresa tu contraseña"
                    required
                >

                <button type="submit">INICIAR SESIÓN</button>

            </form>

        </div>

    </section>

</main>

</body>
</html>
