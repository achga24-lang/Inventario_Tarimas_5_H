<?php
session_start();
require_once "conexion.php";

$error = "";
$usuario = "";
$rol = "Administrador";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $usuario = is_string($_POST["usuario"] ?? null)
        ? $_POST["usuario"] : "";

    $contrasena = is_string($_POST["contrasena"] ?? null)
        ? $_POST["contrasena"] : "";

    $rol = is_string($_POST["rol"] ?? null)
        ? $_POST["rol"] : "";

    if (!in_array($rol, ["Administrador", "Coadministrador"], true)) {

        $error = "Selecciona un tipo de usuario válido.";

    } elseif ($usuario === "" || $contrasena === "") {

        $error = "Completa todos los campos.";

    } elseif (!preg_match('/\A[a-zA-ZáéíóúüñÁÉÍÓÚÜÑ]{3,5}\z/u', $usuario)) {

        $error = "El usuario debe contener de 3 a 5 letras.";

    } elseif (!preg_match('/\A[\p{L}\p{N}\p{P}\p{S}]{3,14}\z/u', $contrasena)) {

        $error = "La contraseña debe tener de 3 a 14 caracteres, sin espacios.";

    } else {

        try {

            $consulta = $conexion->prepare(
                "SELECT * FROM usuarios
                 WHERE usuario = ?
                 AND activo = 1
                 AND rol = ?"
            );

            $consulta->execute([$usuario, $rol]);

            $datos = $consulta->fetch(PDO::FETCH_ASSOC);

            if ($datos && password_verify($contrasena, $datos["contrasena"])) {

                session_regenerate_id(true);

                $_SESSION["id_usuario"] = $datos["id_usuario"];
                $_SESSION["usuario"] = $datos["usuario"];
                $_SESSION["rol"] = $datos["rol"];

                header("Location: inicio.php");
                exit;

            } else {

                $error = "Usuario, contraseña o tipo de usuario incorrectos.";

            }

        } catch (PDOException $e) {

            error_log($e->getMessage());
            $error = "No fue posible iniciar sesión.";

        }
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

header {
    background: #FFFFFF;
    min-height: 75px;
    padding: 18px 5%;
    display: flex;
    align-items: center;
    justify-content: space-between;
    border-bottom: 1px solid #E5E9F0;
}

.logo {
    color: #0A56CF;
    font-size: 25px;
    font-weight: bold;
}

.acceso {
    color: #596B82;
    font-size: 14px;
}

.contenedor {
    max-width: 1100px;
    margin: 30px auto;
    padding: 0 25px;
}

.titulo {
    margin-bottom: 25px;
}

.titulo h1 {
    font-size: 28px;
    margin-bottom: 8px;
}

.titulo p {
    color: #596B82;
    font-size: 14px;
}

.tarjeta {
    background: #FFFFFF;
    border: 1px solid #DCE3EC;
    border-radius: 15px;
    padding: 15px;
    display: grid;
    grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
    gap: 25px;
    box-shadow: 0 5px 20px rgba(0,0,0,0.05);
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
    margin-bottom: 15px;
}

.panel-azul h3 {
    font-size: 17px;
    font-weight: normal;
    line-height: 1.5;
}

.panel-azul p {
    font-size: 14px;
    line-height: 1.6;
    color: #E6EDF7;
}

.formulario {
    padding: 25px 35px;
}

.formulario h2 {
    font-size: 25px;
    margin-bottom: 10px;
}

.descripcion {
    color: #596B82;
    font-size: 14px;
    margin-bottom: 25px;
}

label {
    display: block;
    font-weight: bold;
    font-size: 14px;
    margin-bottom: 8px;
}

input, select {
    width: 100%;
    padding: 13px;
    border: 1px solid #C9D3E0;
    border-radius: 7px;
    font-size: 15px;
    background: #FFFFFF;
    color: #212428;
}

input:focus, select:focus,
button:focus-visible, a:focus-visible {
    outline: 3px solid #0A56CF;
    outline-offset: 2px;
}

.campo {
    margin-bottom: 15px;
}

.ayuda {
    color: #596B82;
    font-size: 12px;
    margin-top: 7px;
    display: flex;
    justify-content: space-between;
    gap: 10px;
}

.error-campo {
    color: #B42318;
    font-size: 13px;
    margin-top: 6px;
    min-height: 16px;
}

.campo-contrasena {
    position: relative;
}

.campo-contrasena input {
    padding-right: 90px;
}

.mostrar {
    position: absolute;
    right: 12px;
    top: 13px;
    border: none;
    background: transparent;
    color: #0A56CF;
    font-weight: bold;
    cursor: pointer;
}

.ingresar {
    width: 100%;
    padding: 14px;
    background: #0A56CF;
    color: #FFFFFF;
    border: none;
    border-radius: 7px;
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
}

.ingresar:hover {
    background: #0846A8;
}

.registrar {
    display: block;
    width: 100%;
    padding: 14px;
    margin-top: 12px;
    background: #FFFFFF;
    color: #0A56CF;
    border: 2px solid #0A56CF;
    border-radius: 7px;
    text-align: center;
    text-decoration: none;
    font-size: 15px;
    font-weight: bold;
    cursor: pointer;
}

.registrar:hover {
    background: #E6EDF7;
}

.salir {
    display: block;
    padding: 13px;
    margin-top: 12px;
    border: 1px solid #B42318;
    border-radius: 7px;
    color: #B42318;
    text-decoration: none;
    text-align: center;
    font-size: 15px;
    font-weight: bold;
}

.salir:hover {
    background: #FDECEC;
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

.aviso {
    text-align: center;
    color: #596B82;
    font-size: 12px;
    margin-top: 20px;
    line-height: 1.5;
}

footer {
    text-align: center;
    padding: 20px;
    color: #596B82;
    font-size: 13px;
}

@media (max-width: 750px) {

    .contenedor {
        margin: 20px auto;
        padding: 0 15px;
    }

    .tarjeta {
        grid-template-columns: 1fr;
    }

    .panel-azul {
        min-height: 180px;
    }

    .formulario {
        padding: 20px 15px;
    }
}

</style>
</head>

<body>

<header>
    <div class="logo">Sistema OP</div>
    <span class="acceso">Acceso privado</span>
</header>

<main class="contenedor">

    <div class="titulo">
        <h1>Inicio de sesión</h1>
        <p>Sistema de gestión y control de inventario.</p>
    </div>

    <section class="tarjeta">

        <div class="panel-azul">

            <div>
                <h2>Sistema OP</h2>
                <h3>Control de Inventario de Tarimas</h3>
            </div>

            <p>
                Acceso exclusivo para el administrador
                y los coadministradores autorizados.
            </p>

        </div>

        <div class="formulario">

            <h2>Bienvenido</h2>

            <p class="descripcion">
                Selecciona tu tipo de usuario e ingresa
                tus credenciales para acceder al inventario.
            </p>

            <?php if ($error !== ""): ?>

                <div class="mensaje-error" role="alert">
                    <?php echo htmlspecialchars($error); ?>
                </div>

            <?php endif; ?>

            <form method="POST" action="login.php"
                  id="formLogin" novalidate>

                <div class="campo">

                    <label for="rol">Tipo de usuario *</label>

                    <select id="rol" name="rol" required>

                        <option value="Administrador"
                            <?php if ($rol === "Administrador") echo "selected"; ?>>
                            Administrador
                        </option>

                        <option value="Coadministrador"
                            <?php if ($rol === "Coadministrador") echo "selected"; ?>>
                            Coadministrador
                        </option>

                    </select>

                    <div class="ayuda">
                        Selecciona el rol correspondiente a tu cuenta.
                    </div>

                </div>

                <div class="campo">

                    <label for="usuario">Usuario *</label>

                    <input
                        type="text"
                        id="usuario"
                        name="usuario"
                        placeholder="Ingresa tu usuario"
                        minlength="3"
                        maxlength="5"
                        autocomplete="username"
                        value="<?php echo htmlspecialchars($usuario); ?>"
                        required
                    >

                    <div class="ayuda">
                        <span>Solo letras. Mínimo 3 y máximo 5.</span>
                        <span id="contadorUsuario">0/5</span>
                    </div>

                    <div class="error-campo"
                         id="errorUsuario"
                         aria-live="polite">
                    </div>

                </div>

                <div class="campo">

                    <label for="contrasena">Contraseña *</label>

                    <div class="campo-contrasena">

                        <input
                            type="password"
                            id="contrasena"
                            name="contrasena"
                            placeholder="Ingresa tu contraseña"
                            minlength="3"
                            maxlength="14"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="mostrar"
                            id="botonMostrar"
                            aria-pressed="false"
                            onclick="mostrarContrasena()">
                            Mostrar
                        </button>

                    </div>

                    <div class="ayuda">
                        <span>Mínimo 3 y máximo 14 caracteres.</span>
                        <span id="contadorContrasena">0/14</span>
                    </div>

                    <div class="error-campo"
                         id="errorContrasena"
                         aria-live="polite">
                    </div>

                </div>

                <button type="submit" class="ingresar">
                    INICIAR SESIÓN
                </button>

            </form>

            <!-- REGISTRO DE COADMINISTRADORES -->

            <a href="registrar_usuario.php"
               class="registrar"
               id="botonRegistrar">
                REGISTRAR COADMINISTRADOR
            </a>

            <a href="about:blank" class="salir">
                SALIR
            </a>

            <p class="aviso">
                Acceso restringido a usuarios autorizados.
                <br>
                El registro requiere autorización del administrador.
            </p>

        </div>

    </section>

</main>

<footer>
    Sistema OP © 2026 | Inventario de Tarimas
</footer>

<script>

const usuario = document.getElementById("usuario");
const contrasena = document.getElementById("contrasena");
const rol = document.getElementById("rol");

const errorUsuario = document.getElementById("errorUsuario");
const errorContrasena = document.getElementById("errorContrasena");

const contadorUsuario = document.getElementById("contadorUsuario");
const contadorContrasena = document.getElementById("contadorContrasena");

contadorUsuario.textContent = usuario.value.length + "/5";

usuario.addEventListener("input", function() {

    let original = this.value;

    let limpio = original.replace(
        /[^a-zA-ZáéíóúüñÁÉÍÓÚÜÑ]/g, ""
    );

    this.value = limpio.slice(0, 5);

    if (original !== limpio) {

        errorUsuario.textContent =
            "Error: solamente se permiten letras.";

    } else if (this.value.length < 3) {

        errorUsuario.textContent =
            "Debes ingresar mínimo 3 letras.";

    } else {

        errorUsuario.textContent = "";

    }

    contadorUsuario.textContent =
        this.value.length + "/5";

});

contrasena.addEventListener("input", function() {

    let original = this.value;

    let limpio = original.replace(
        /[^\p{L}\p{N}\p{P}\p{S}]/gu, ""
    );

    this.value = Array.from(limpio)
        .slice(0, 14)
        .join("");

    let longitud = Array.from(this.value).length;

    if (original !== limpio) {

        errorContrasena.textContent =
            "No se permiten espacios ni caracteres inválidos.";

    } else if (longitud < 3) {

        errorContrasena.textContent =
            "Debes ingresar mínimo 3 caracteres.";

    } else {

        errorContrasena.textContent = "";

    }

    contadorContrasena.textContent =
        longitud + "/14";

});

rol.addEventListener("change", function() {

    usuario.value = "";
    contrasena.value = "";

    errorUsuario.textContent = "";
    errorContrasena.textContent = "";

    contadorUsuario.textContent = "0/5";
    contadorContrasena.textContent = "0/14";

    contrasena.type = "password";

    const boton = document.getElementById("botonMostrar");

    boton.textContent = "Mostrar";
    boton.setAttribute("aria-pressed", "false");

    usuario.focus();

});

document.getElementById("formLogin")
.addEventListener("submit", function(evento) {

    let valido = true;

    errorUsuario.textContent = "";
    errorContrasena.textContent = "";

    if (!/^[a-zA-ZáéíóúüñÁÉÍÓÚÜÑ]{3,5}$/.test(usuario.value)) {

        errorUsuario.textContent =
            "Ingresa un usuario de 3 a 5 letras.";

        valido = false;

    }

    if (!/^[\p{L}\p{N}\p{P}\p{S}]{3,14}$/u.test(contrasena.value)) {

        errorContrasena.textContent =
            "Ingresa una contraseña de 3 a 14 caracteres.";

        valido = false;

    }

    if (!valido) {
        evento.preventDefault();
    }

});

function mostrarContrasena() {

    const boton = document.getElementById("botonMostrar");

    if (contrasena.type === "password") {

        contrasena.type = "text";
        boton.textContent = "Ocultar";
        boton.setAttribute("aria-pressed", "true");

    } else {

        contrasena.type = "password";
        boton.textContent = "Mostrar";
        boton.setAttribute("aria-pressed", "false");

    }
}

</script>

</body>
</html>