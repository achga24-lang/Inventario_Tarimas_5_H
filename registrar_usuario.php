
<?php
session_start();
require_once "conexion.php";

$error = "";
$mensaje = "";

if (empty($_SESSION["csrf_registro"])) {
    $_SESSION["csrf_registro"] = bin2hex(random_bytes(32));
}

function campo($nombre) {
    return is_string($_POST[$nombre] ?? null)
        ? $_POST[$nombre] : "";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $admin = campo("admin");
    $claveAdmin = campo("clave_admin");
    $nombre = trim(campo("nombre"));
    $usuario = campo("usuario");
    $contrasena = campo("contrasena");
    $confirmar = campo("confirmar");

    if (!hash_equals(
        $_SESSION["csrf_registro"],
        campo("csrf")
    )) {

        $error = "Solicitud inválida. Intenta nuevamente.";

    } elseif (
        $admin === "" ||
        $claveAdmin === "" ||
        $nombre === "" ||
        $usuario === "" ||
        $contrasena === "" ||
        $confirmar === ""
    ) {

        $error = "Completa todos los campos.";

    } elseif (!preg_match(
        '/\A[\p{L} ]{1,100}\z/u',
        $nombre
    )) {

        $error = "Ingresa un nombre válido.";

    } elseif (!preg_match(
        '/\A[a-zA-ZáéíóúüñÁÉÍÓÚÜÑ]{3,5}\z/u',
        $usuario
    )) {

        $error = "El usuario debe tener de 3 a 5 letras.";

    } elseif (!preg_match(
        '/\A[\p{L}\p{N}\p{P}\p{S}]{3,14}\z/u',
        $contrasena
    )) {

        $error = "La contraseña debe tener de 3 a 14 caracteres sin espacios.";

    } elseif ($contrasena !== $confirmar) {

        $error = "Las contraseñas no coinciden.";

    } else {

        try {

            // Verificar autorización del administrador.
            $consulta = $conexion->prepare(
                "SELECT contrasena FROM usuarios
                 WHERE usuario = ?
                 AND rol = 'Administrador'
                 AND activo = 1"
            );

            $consulta->execute([$admin]);

            $datosAdmin = $consulta->fetch(PDO::FETCH_ASSOC);

            if (!$datosAdmin || !password_verify(
                $claveAdmin,
                $datosAdmin["contrasena"]
            )) {

                $error = "Credenciales del administrador incorrectas.";

            } else {

                // Comprobar que el usuario no exista.
                $consulta = $conexion->prepare(
                    "SELECT id_usuario FROM usuarios
                     WHERE usuario = ?"
                );

                $consulta->execute([$usuario]);

                if ($consulta->fetch()) {

                    $error = "El nombre de usuario ya existe.";

                } else {

                    $hash = password_hash(
                        $contrasena,
                        PASSWORD_DEFAULT
                    );

                    // Registrar exclusivamente coadministradores.
                    $sql = "INSERT INTO usuarios
                            (nombre, usuario, contrasena, rol, activo)
                            VALUES (?, ?, ?, 'Coadministrador', 1)";

                    $registro = $conexion->prepare($sql);

                    $registro->execute([
                        $nombre,
                        $usuario,
                        $hash
                    ]);

                    $mensaje = "Coadministrador registrado correctamente.";

                    $_SESSION["csrf_registro"] =
                        bin2hex(random_bytes(32));
                }
            }

        } catch (PDOException $e) {

            error_log($e->getMessage());

            $error = "No fue posible registrar al coadministrador.";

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

<title>Registrar coadministrador | Sistema OP</title>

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
    padding: 22px 5%;
    border-bottom: 1px solid #E5E9F0;
    display: flex;
    justify-content: space-between;
    align-items: center;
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
    margin: 35px auto;
    padding: 0 20px;
}

.titulo {
    margin-bottom: 25px;
}

.titulo h1 {
    font-size: 28px;
    margin-bottom: 10px;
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
    grid-template-columns: 1fr 2fr;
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

.panel-azul p {
    font-size: 14px;
    line-height: 1.6;
    margin-top: 20px;
}

.formulario {
    padding: 25px;
}

.formulario h2 {
    font-size: 23px;
    margin-bottom: 15px;
}

.subtitulo {
    color: #1B447C;
    font-size: 17px;
    margin: 25px 0 18px;
    border-bottom: 1px solid #DCE3EC;
    padding-bottom: 10px;
}

.campo {
    margin-bottom: 18px;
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
    font-size: 15px;
}

input:focus {
    outline: 2px solid #0A56CF;
}

.ayuda {
    display: flex;
    justify-content: space-between;
    gap: 10px;
    color: #596B82;
    font-size: 12px;
    margin-top: 7px;
}

.error-campo {
    color: #B42318;
    font-size: 13px;
    margin-top: 6px;
    min-height: 16px;
}

.campo-clave {
    position: relative;
}

.campo-clave input {
    padding-right: 85px;
}

.mostrar {
    position: absolute;
    right: 12px;
    top: 13px;
    background: transparent;
    border: none;
    color: #0A56CF;
    font-weight: bold;
    cursor: pointer;
}

.registrar {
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

.registrar:hover {
    background: #0846A8;
}

.regresar {
    display: block;
    text-align: center;
    padding: 13px;
    margin-top: 12px;
    border: 1px solid #B42318;
    border-radius: 7px;
    color: #B42318;
    text-decoration: none;
    font-weight: bold;
}

.mensaje-error {
    background: #FDECEC;
    color: #B42318;
    border: 1px solid #F3B6B2;
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.mensaje-exito {
    background: #EAF6EC;
    color: #24652A;
    border: 1px solid #A7D7AC;
    padding: 14px;
    border-radius: 7px;
    margin-bottom: 20px;
}

.aviso {
    color: #596B82;
    font-size: 12px;
    text-align: center;
    margin-top: 20px;
}

footer {
    text-align: center;
    color: #596B82;
    font-size: 13px;
    padding: 25px;
}

@media (max-width: 750px) {

    .tarjeta {
        grid-template-columns: 1fr;
    }

    .formulario {
        padding: 15px;
    }

    .panel-azul {
        min-height: 180px;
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

        <h1>Registro de coadministrador</h1>

        <p>
            Administración de usuarios autorizados.
        </p>

    </div>

    <section class="tarjeta">

        <div class="panel-azul">

            <div>

                <h2>Sistema OP</h2>

                <h3>Control de Inventario de Tarimas</h3>

            </div>

            <p>
                Únicamente el administrador puede
                autorizar el registro de nuevos
                coadministradores.
            </p>

        </div>

        <div class="formulario">

            <h2>Registrar coadministrador</h2>

            <?php if ($error !== ""): ?>

                <div class="mensaje-error" role="alert">
                    <?= htmlspecialchars($error) ?>
                </div>

            <?php endif; ?>

            <?php if ($mensaje !== ""): ?>

                <div class="mensaje-exito" role="status">
                    <?= htmlspecialchars($mensaje) ?>
                </div>

            <?php endif; ?>

            <form method="POST"
                  action="registrar_usuario.php"
                  id="formRegistro"
                  novalidate>

                <input type="hidden"
                       name="csrf"
                       value="<?= htmlspecialchars($_SESSION["csrf_registro"]) ?>">

                <h3 class="subtitulo">
                    Autorización del administrador
                </h3>

                <div class="campo">

                    <label for="admin">
                        Usuario del administrador *
                    </label>

                    <input type="text"
                           id="admin"
                           name="admin"
                           minlength="3"
                           maxlength="5"
                           autocomplete="off"
                           placeholder="Usuario del administrador"
                           required>

                    <div class="ayuda">
                        <span>De 3 a 5 letras.</span>
                        <span id="contadorAdmin">0/5</span>
                    </div>

                    <div class="error-campo"
                         id="errorAdmin"></div>

                </div>

                <div class="campo">

                    <label for="clave_admin">
                        Contraseña del administrador *
                    </label>

                    <div class="campo-clave">

                        <input type="password"
                               id="clave_admin"
                               name="clave_admin"
                               minlength="3"
                               maxlength="14"
                               autocomplete="current-password"
                               placeholder="Contraseña del administrador"
                               required>

                        <button type="button"
                                class="mostrar"
                                onclick="mostrarClave('clave_admin', this)">
                            Mostrar
                        </button>

                    </div>

                    <div class="ayuda">
                        <span>De 3 a 14 caracteres.</span>
                        <span id="contadorAdminClave">0/14</span>
                    </div>

                    <div class="error-campo"
                         id="errorAdminClave"></div>

                </div>

                <h3 class="subtitulo">
                    Datos del nuevo coadministrador
                </h3>

                <div class="campo">

                    <label for="nombre">
                        Nombre completo *
                    </label>

                    <input type="text"
                           id="nombre"
                           name="nombre"
                           maxlength="100"
                           placeholder="Ingresa el nombre completo"
                           required>

                    <div class="error-campo"
                         id="errorNombre"></div>

                </div>

                <div class="campo">

                    <label for="usuario">
                        Nuevo usuario *
                    </label>

                    <input type="text"
                           id="usuario"
                           name="usuario"
                           minlength="3"
                           maxlength="5"
                           autocomplete="off"
                           placeholder="Ingresa el nuevo usuario"
                           required>

                    <div class="ayuda">
                        <span>Solo letras. Mínimo 3 y máximo 5.</span>
                        <span id="contadorUsuario">0/5</span>
                    </div>

                    <div class="error-campo"
                         id="errorUsuario"></div>

                </div>

                <div class="campo">

                    <label for="contrasena">
                        Nueva contraseña *
                    </label>

                    <div class="campo-clave">

                        <input type="password"
                               id="contrasena"
                               name="contrasena"
                               minlength="3"
                               maxlength="14"
                               autocomplete="new-password"
                               placeholder="Ingresa la nueva contraseña"
                               required>

                        <button type="button"
                                class="mostrar"
                                onclick="mostrarClave('contrasena', this)">
                            Mostrar
                        </button>

                    </div>

                    <div class="ayuda">
                        <span>Letras, números y signos. De 3 a 14.</span>
                        <span id="contadorClave">0/14</span>
                    </div>

                    <div class="error-campo"
                         id="errorClave"></div>

                </div>

                <div class="campo">

                    <label for="confirmar">
                        Confirmar contraseña *
                    </label>

                    <div class="campo-clave">

                        <input type="password"
                               id="confirmar"
                               name="confirmar"
                               minlength="3"
                               maxlength="14"
                               autocomplete="new-password"
                               placeholder="Repite la contraseña"
                               required>

                        <button type="button"
                                class="mostrar"
                                onclick="mostrarClave('confirmar', this)">
                            Mostrar
                        </button>

                    </div>

                    <div class="ayuda">
                        <span>Repite la nueva contraseña.</span>
                        <span id="contadorConfirmar">0/14</span>
                    </div>

                    <div class="error-campo"
                         id="errorConfirmar"></div>

                </div>

                <button type="submit" class="registrar">
                    REGISTRAR COADMINISTRADOR
                </button>

                <a href="login.php" class="regresar">
                    REGRESAR AL INICIO DE SESIÓN
                </a>

            </form>

            <p class="aviso">
                El nuevo usuario tendrá el rol de Coadministrador.
            </p>

        </div>

    </section>

</main>

<footer>
    Sistema OP © 2026 | Inventario de Tarimas
</footer>

<script>

function mostrarClave(id, boton) {

    const campo = document.getElementById(id);

    if (campo.type === "password") {

        campo.type = "text";
        boton.textContent = "Ocultar";

    } else {

        campo.type = "password";
        boton.textContent = "Mostrar";

    }
}

function validarCampo(id, errorId, contadorId, maximo, tipo) {

    const campo = document.getElementById(id);
    const error = document.getElementById(errorId);
    const contador = document.getElementById(contadorId);

    campo.addEventListener("input", function() {

        const original = this.value;

        let limpio;

        if (tipo === "usuario") {

            limpio = original.replace(
                /[^a-zA-ZáéíóúüñÁÉÍÓÚÜÑ]/g, ""
            );

        } else {

            limpio = original.replace(
                /[^\p{L}\p{N}\p{P}\p{S}]/gu, ""
            );

        }

        this.value = Array.from(limpio)
            .slice(0, maximo)
            .join("");

        const longitud = Array.from(this.value).length;

        contador.textContent = longitud + "/" + maximo;

        if (original !== limpio) {

            error.textContent = tipo === "usuario"
                ? "Error: solamente se permiten letras."
                : "No se permiten espacios ni caracteres inválidos.";

        } else if (longitud < 3) {

            error.textContent =
                "Debes ingresar mínimo 3 caracteres.";

        } else {

            error.textContent = "";

        }

    });
}

validarCampo(
    "admin", "errorAdmin", "contadorAdmin", 5, "usuario"
);

validarCampo(
    "clave_admin", "errorAdminClave",
    "contadorAdminClave", 14, "clave"
);

validarCampo(
    "usuario", "errorUsuario",
    "contadorUsuario", 5, "usuario"
);

validarCampo(
    "contrasena", "errorClave",
    "contadorClave", 14, "clave"
);

validarCampo(
    "confirmar", "errorConfirmar",
    "contadorConfirmar", 14, "clave"
);

document.getElementById("nombre")
.addEventListener("input", function() {

    const original = this.value;

    this.value = original.replace(/[^\p{L} ]/gu, "");

    document.getElementById("errorNombre").textContent =
        original !== this.value
        ? "Solo se permiten letras y espacios."
        : "";

});

document.getElementById("formRegistro")
.addEventListener("submit", function(evento) {

    let valido = true;

    const reglas = [

        ["admin", "errorAdmin",
        /^[a-zA-ZáéíóúüñÁÉÍÓÚÜÑ]{3,5}$/],

        ["usuario", "errorUsuario",
        /^[a-zA-ZáéíóúüñÁÉÍÓÚÜÑ]{3,5}$/],

        ["clave_admin", "errorAdminClave",
        /^[\p{L}\p{N}\p{P}\p{S}]{3,14}$/u],

        ["contrasena", "errorClave",
        /^[\p{L}\p{N}\p{P}\p{S}]{3,14}$/u],

        ["confirmar", "errorConfirmar",
        /^[\p{L}\p{N}\p{P}\p{S}]{3,14}$/u]

    ];

    reglas.forEach(function(regla) {

        const campo = document.getElementById(regla[0]);
        const error = document.getElementById(regla[1]);

        if (!regla[2].test(campo.value)) {

            error.textContent =
                "Completa el campo correctamente.";

            valido = false;

        } else {

            error.textContent = "";

        }

    });

    const nombre = document.getElementById("nombre").value.trim();

    if (!/^[\p{L} ]{1,100}$/u.test(nombre)) {

        document.getElementById("errorNombre").textContent =
            "Ingresa un nombre válido.";

        valido = false;

    }

    const clave = document.getElementById("contrasena").value;
    const confirmar = document.getElementById("confirmar").value;

    if (clave !== confirmar) {

        document.getElementById("errorConfirmar").textContent =
            "Las contraseñas no coinciden.";

        valido = false;

    }

    if (!valido) {

        evento.preventDefault();

    }

});

</script>

</body>
</html>
