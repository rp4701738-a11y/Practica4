
<?php
require_once "permitidos.php";
require_once "conexion.php";

protegerRuta();

$id = $_GET["id"] ?? $_GET["Id"] ?? null;

// Validar identificador
if (
    $id === null ||
    filter_var($id, FILTER_VALIDATE_INT) === false ||
    (int)$id <= 0
) {
    die("<p>ID de fotografía no válido.</p>");
}

$id = (int)$id;

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (isset($_POST["confirmar"])) {

        $conn = OpenConnection();

        $sql = "DELETE FROM Fotos WHERE IdFoto = ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            echo "<p>Fotografía eliminada correctamente.</p>";
        } else {
            echo "<p>No se ha encontrado la fotografía.</p>";
        }

        $stmt->close();
        $conn->close();

        echo '<a href="javascript:history.back()">Volver</a>';
        exit;
    }

    if (isset($_POST["cancelar"])) {
        header("Location: javascript:history.back()");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Eliminar fotografía</title>
</head>

<body>

    <h2>¿Estás seguro de que quieres eliminar esta fotografía?</h2>

    <form action="" method="POST">

        <button type="submit" name="confirmar">
            Sí, eliminar
        </button>

        <button type="button" onclick="history.back()">
            No, volver
        </button>

    </form>

</body>
</html>
