
<?php
session_start();

if (!isset($_SESSION["id_usuario"])) {
    header("Location: login.php");
    exit;
}

require_once "conexion.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: tarimas.php");
    exit;
}

$id = filter_input(INPUT_POST, "id_tarima", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: tarimas.php");
    exit;
}

try {
    $sql = "UPDATE tarimas
            SET activo = 0
            WHERE id_tarima = ? AND activo = 1";

    $consulta = $conexion->prepare($sql);
    $consulta->execute([$id]);

    header("Location: tarimas.php");
    exit;

} catch (PDOException $e) {
    die("No se pudo eliminar la tarima. Verifica si tiene movimientos relacionados.");
}
?>
