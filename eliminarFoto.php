
<?php
require_once "permitidos.php";
require_once "conexion.php";

protegerRuta();

$id = $_GET["id"] ?? $_POST["id"] ?? null;
$tipo = $_GET["tipo"] ?? $_POST["tipo"] ?? null;

// Validar identificador
if (
    $id === null ||
    filter_var($id, FILTER_VALIDATE_INT) === false ||
    (int)$id <= 0
) {
    die("<p>ID no válido.</p>");
}

$id = (int)$id;

// Validar tipo de fotografía
if (!in_array($tipo, ["principal", "secundaria"], true)) {
    die("<p>Tipo de fotografía no válido.</p>");
}

$conn = OpenConnection();
$usuario = $_SESSION["usuario"];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (isset($_POST["confirmar"])) {

        // Obtener fotografía y comprobar propietario
        if ($tipo === "principal") {

            $sql = "SELECT A.FPrincipal AS Foto, A.IdAnuncio
                    FROM Anuncios A
                    INNER JOIN Usuarios U ON A.Usuario = U.IdUsuario
                    WHERE A.IdAnuncio = ?
                    AND U.NomUsuario = ?";

        } else {

            $sql = "SELECT F.Foto, F.Anuncio AS IdAnuncio
                    FROM Fotos F
                    INNER JOIN Anuncios A ON F.Anuncio = A.IdAnuncio
                    INNER JOIN Usuarios U ON A.Usuario = U.IdUsuario
                    WHERE F.IdFoto = ?
                    AND U.NomUsuario = ?";
        }

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("is", $id, $usuario);
        $stmt->execute();

        $resultado = $stmt->get_result();

        if ($resultado->num_rows === 0) {
            die("<p>Fotografía no encontrada o sin permisos.</p>");
        }

        $foto = $resultado->fetch_assoc();
        $rutaFoto = $foto["Foto"];
        $idAnuncio = (int)$foto["IdAnuncio"];

        $stmt->close();

        // Eliminar solamente la fotografía
        
// Eliminar solamente la fotografía
if ($tipo === "principal") {

    $sql = "UPDATE Anuncios
            SET FPrincipal = NULL
            WHERE IdAnuncio = ?";

} else {

    $sql = "DELETE FROM Fotos
            WHERE IdFoto = ?";
}

$stmtEliminar = $conn->prepare($sql);
$stmtEliminar->bind_param("i", $id);
$stmtEliminar->execute();

if ($stmtEliminar->affected_rows > 0) {

    echo "<p>Fotografía eliminada de la base de datos.</p>";

    $stmtEliminar->close();

    // Comprobar si el archivo sigue utilizándose
    $sql = "SELECT
                (SELECT COUNT(*) FROM Anuncios
                 WHERE FPrincipal = ?)
                +
                (SELECT COUNT(*) FROM Fotos
                 WHERE Foto = ?)
                +
                (SELECT COUNT(*) FROM Usuarios
                 WHERE Foto = ?) AS Total";

    $stmtComprobar = $conn->prepare($sql);
    $stmtComprobar->bind_param(
        "sss",
        $rutaFoto,
        $rutaFoto,
        $rutaFoto
    );
    $stmtComprobar->execute();

    $resultado = $stmtComprobar->get_result();
    $referencias = $resultado->fetch_assoc();

    $stmtComprobar->close();

    // Eliminar físicamente el archivo si no está compartido
    if ($referencias["Total"] == 0 && !empty($rutaFoto)) {

        $directorio = realpath(__DIR__ . "/uploads");
        $rutaFisica = realpath(__DIR__ . "/" . $rutaFoto);

        if (
            $directorio !== false &&
            $rutaFisica !== false &&
            is_file($rutaFisica) &&
            strpos(
                $rutaFisica,
                $directorio . DIRECTORY_SEPARATOR
            ) === 0
        ) {

            if (unlink($rutaFisica)) {
                echo "<p>Fotografía eliminada del servidor correctamente.</p>";
            } else {
                echo "<p>No se pudo eliminar la fotografía del servidor.</p>";
            }

        } else {
            echo "<p>No se encontró el archivo o su ruta no es válida.</p>";
        }

    } else {
        echo "<p>El archivo sigue siendo utilizado por otros registros y se conserva.</p>";
    }

} else {

    echo "<p>No se ha podido eliminar la fotografía.</p>";
    $stmtEliminar->close();
}

$conn->close();

echo '<p><a href="verFotosPrivado.php?id=' . $idAnuncio . '">Volver a las fotografías</a></p>';
exit;

    }

    if (isset($_POST["cancelar"])) {
        header("Location: verFotosPrivado.php?id=" . $id);
        exit;
    }
}

$conn->close();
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

    <form method="POST">

        <input type="hidden" name="id" value="<?= $id ?>">
        <input type="hidden" name="tipo"
               value="<?= htmlspecialchars($tipo, ENT_QUOTES, 'UTF-8') ?>">

        <button type="submit" name="confirmar">
            Sí, eliminar
        </button>

        <button type="submit" name="cancelar">
            No, volver
        </button>

    </form>

</body>
</html>
