
<?php

require_once "permitidos.php";
protegerRuta();

// ==================================================
// CONEXIÓN
// ==================================================

function OpenConnection()
{
    $conn = new mysqli("localhost", "wwwdata", "abc", "pibd");

    if ($conn->connect_error) {
        throw new Exception("Error de conexión con la base de datos.");
    }

    $conn->set_charset("utf8mb4");

    return $conn;
}

// ==================================================
// GUARDAR UNA IMAGEN EN EL SERVIDOR
// ==================================================

function guardarImagen($archivo, $directorio, &$archivosGuardados)
{
    if (!isset($archivo["tmp_name"]) ||
        $archivo["error"] !== UPLOAD_ERR_OK) {

        throw new Exception("Error al recibir una fotografía.");
    }

    if ($archivo["size"] > 5 * 1024 * 1024) {
        throw new Exception("Una fotografía supera los 5 MB.");
    }

    if (!is_uploaded_file($archivo["tmp_name"])) {
        throw new Exception("El archivo recibido no es válido.");
    }

    $mime = mime_content_type($archivo["tmp_name"]);

    $extensiones = [
        "image/jpeg" => "jpg",
        "image/png"  => "png",
        "image/webp" => "webp",
        "image/gif"  => "gif"
    ];

    if (!isset($extensiones[$mime])) {
        throw new Exception("Formato de imagen no permitido.");
    }

    if (getimagesize($archivo["tmp_name"]) === false) {
        throw new Exception("El archivo no es una imagen válida.");
    }

    $nombreArchivo = bin2hex(random_bytes(16))
                   . "."
                   . $extensiones[$mime];

    $rutaCompleta = $directorio . $nombreArchivo;

    if (!move_uploaded_file(
        $archivo["tmp_name"],
        $rutaCompleta
    )) {
        throw new Exception("No se pudo guardar una fotografía.");
    }

    $archivosGuardados[] = $rutaCompleta;

    return "uploads/anuncios/" . $nombreArchivo;
}

// ==================================================
// VARIABLES
// ==================================================

$conn = null;
$transaccionIniciada = false;
$archivosGuardados = [];

$mensaje = "";
$error = "";

$idAnuncio = 0;
$idUsuario = 0;

// ==================================================
// PROCESAR SOLICITUD
// ==================================================

try {

    $conn = OpenConnection();

    // ----------------------------------------------
    // IDENTIFICAR USUARIO
    // ----------------------------------------------

    if (!isset($_SESSION["usuario"])) {
        throw new Exception("Debes iniciar sesión.");
    }

    $usuario = $_SESSION["usuario"];

    $stmt = $conn->prepare("
        SELECT IdUsuario
        FROM Usuarios
        WHERE NomUsuario = ?
    ");

    $stmt->bind_param("s", $usuario);
    $stmt->execute();
    $stmt->bind_result($idEncontrado);

    if ($stmt->fetch()) {
        $idUsuario = (int)$idEncontrado;
    }

    $stmt->close();

    if (!$idUsuario) {
        throw new Exception("No se ha podido identificar al usuario.");
    }

    // ----------------------------------------------
    // RECUPERAR ID DEL ANUNCIO
    // ----------------------------------------------

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $idAnuncio = filter_input(
            INPUT_POST,
            "idAnuncio",
            FILTER_VALIDATE_INT
        );
    } else {
        $idAnuncio = filter_input(
            INPUT_GET,
            "id",
            FILTER_VALIDATE_INT
        );
    }

    if (!$idAnuncio || $idAnuncio <= 0) {
        throw new Exception("Identificador de anuncio no válido.");
    }

    // ----------------------------------------------
    // COMPROBAR QUE EL ANUNCIO PERTENECE AL USUARIO
    // ----------------------------------------------

    $stmt = $conn->prepare("
        SELECT Titulo, Alternativo, Precio, Ciudad
        FROM Anuncios
        WHERE IdAnuncio = ? AND Usuario = ?
    ");

    $stmt->bind_param("ii", $idAnuncio, $idUsuario);
    $stmt->execute();

    $stmt->bind_result(
        $titulo,
        $alternativo,
        $precio,
        $ciudad
    );

    if (!$stmt->fetch()) {
        $stmt->close();

        throw new Exception(
            "El anuncio no existe o no te pertenece."
        );
    }

    $stmt->close();

    // ----------------------------------------------
    // SI SE HA ENVIADO EL FORMULARIO
    // ----------------------------------------------

    if ($_SERVER["REQUEST_METHOD"] === "POST") {

        // Comprobar fotografía principal
        if (
            !isset($_FILES["fotoPrincipal"]) ||
            $_FILES["fotoPrincipal"]["error"] !== UPLOAD_ERR_OK
        ) {
            throw new Exception(
                "Debes seleccionar una fotografía principal."
            );
        }

        // Recuperar datos de fotografías adicionales
        $tituloFotos = trim($_POST["tituloFotos"] ?? "");

        $alternativoFotos = trim(
            $_POST["alternativoFotos"] ?? ""
        );

        $fotosAdicionales = [];

        if (isset($_FILES["fotos"])) {

            foreach ($_FILES["fotos"]["name"] as $i => $nombre) {

                if (
                    $_FILES["fotos"]["error"][$i] === UPLOAD_ERR_NO_FILE
                ) {
                    continue;
                }

                $fotosAdicionales[] = [
                    "name" => $_FILES["fotos"]["name"][$i],
                    "type" => $_FILES["fotos"]["type"][$i],
                    "tmp_name" => $_FILES["fotos"]["tmp_name"][$i],
                    "error" => $_FILES["fotos"]["error"][$i],
                    "size" => $_FILES["fotos"]["size"][$i]
                ];
            }
        }

        if (count($fotosAdicionales) > 10) {
            throw new Exception(
                "Solo puedes subir 10 fotografías adicionales como máximo."
            );
        }

        if (
            count($fotosAdicionales) > 0 &&
            mb_strlen($alternativoFotos) < 10
        ) {
            throw new Exception(
                "El texto alternativo de las fotografías adicionales debe tener al menos 10 caracteres."
            );
        }

        // ------------------------------------------
        // CREAR DIRECTORIO
        // ------------------------------------------

        $directorio = __DIR__ . "/uploads/anuncios/";

        if (
            !is_dir($directorio) &&
            !mkdir($directorio, 0775, true)
        ) {
            throw new Exception(
                "No se pudo crear el directorio de fotografías."
            );
        }

        // ------------------------------------------
        // INICIAR TRANSACCIÓN
        // ------------------------------------------

        $conn->begin_transaction();

        $transaccionIniciada = true;

        // ------------------------------------------
        // GUARDAR FOTOGRAFÍA PRINCIPAL
        // ------------------------------------------

        $rutaPrincipal = guardarImagen(
            $_FILES["fotoPrincipal"],
            $directorio,
            $archivosGuardados
        );

        $stmt = $conn->prepare("
            UPDATE Anuncios
            SET FPrincipal = ?
            WHERE IdAnuncio = ? AND Usuario = ?
        ");

        $stmt->bind_param(
            "sii",
            $rutaPrincipal,
            $idAnuncio,
            $idUsuario
        );

        if (!$stmt->execute()) {
            throw new Exception(
                "No se pudo actualizar la fotografía principal."
            );
        }

        $stmt->close();

        // ------------------------------------------
        // GUARDAR FOTOGRAFÍAS ADICIONALES
        // EN LA TABLA FOTOS
        // ------------------------------------------

        if (count($fotosAdicionales) > 0) {

            $stmtFoto = $conn->prepare("
                INSERT INTO Fotos
                (
                    Titulo,
                    Foto,
                    Alternativo,
                    Anuncio
                )
                VALUES (?, ?, ?, ?)
            ");

            foreach ($fotosAdicionales as $foto) {

                $rutaFoto = guardarImagen(
                    $foto,
                    $directorio,
                    $archivosGuardados
                );

                $stmtFoto->bind_param(
                    "sssi",
                    $tituloFotos,
                    $rutaFoto,
                    $alternativoFotos,
                    $idAnuncio
                );

                if (!$stmtFoto->execute()) {
                    throw new Exception(
                        "No se pudo guardar una fotografía adicional."
                    );
                }
            }

            $stmtFoto->close();
        }

        // ------------------------------------------
        // CONFIRMAR TRANSACCIÓN
        // ------------------------------------------

        $conn->commit();

        $transaccionIniciada = false;

        $conn->close();

        // Evitar que se vuelva a enviar el formulario
        header(
            "Location: res.php?id=" . $idAnuncio . "&guardado=1"
        );

        exit;
    }

    // ----------------------------------------------
    // MENSAJE DE ÉXITO
    // ----------------------------------------------

    if (isset($_GET["guardado"])) {
        $mensaje = "Las fotografías se han guardado correctamente.";
    }

    $conn->close();

} catch (Throwable $e) {

    // Deshacer cambios en la base de datos
    if ($transaccionIniciada && $conn) {
        $conn->rollback();
    }

    // Eliminar archivos guardados si ha ocurrido un error
    foreach ($archivosGuardados as $archivo) {

        if (file_exists($archivo)) {
            unlink($archivo);
        }
    }

    if ($conn) {
        $conn->close();
    }

    $error = $e->getMessage();
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Añadir fotografías</title>

    <link rel="stylesheet" href="style/barraNav.css">

</head>

<body>

    <nav>
        <ul>
            <li>
                <a href="partePrivada.php">Perfil</a>
            </li>

            <li>
                <a href="partePrivada.php">Volver</a>
            </li>
        </ul>
    </nav>

    <?php mostrarBarraEstilos(); ?>

    <h2>Confirmar anuncio</h2>

    <?php if ($error !== "") { ?>

        <p style="color: red;">
            <?= htmlspecialchars($error) ?>
        </p>

    <?php } ?>

    <?php if ($mensaje !== "") { ?>

        <p style="color: green;">
            <?= htmlspecialchars($mensaje) ?>
        </p>

    <?php } ?>

    <?php if ($idAnuncio > 0 && $error === "") { ?>

        <h3>Datos del anuncio</h3>

        <p>
            <strong>Título:</strong>
            <?= htmlspecialchars($titulo) ?>
        </p>

        <p>
            <strong>Precio:</strong>
            <?= htmlspecialchars((string)$precio) ?> €
        </p>

        <p>
            <strong>Ciudad:</strong>
            <?= htmlspecialchars($ciudad ?? "") ?>
        </p>

        <h3>Fotografía principal</h3>

        <p>
            Selecciona la imagen que aparecerá como portada del anuncio.
        </p>

        <form
            action="res.php"
            method="POST"
            enctype="multipart/form-data"
        >

            <input
                type="hidden"
                name="idAnuncio"
                value="<?= (int)$idAnuncio ?>"
            >

            <label>
                Fotografía principal:

                <input
                    type="file"
                    name="fotoPrincipal"
                    accept="image/jpeg,image/png,image/webp,image/gif"
                    required
                >
            </label>

            <p>
                Texto alternativo:
                <?= htmlspecialchars($alternativo) ?>
            </p>

            <hr>

            <h3>Fotografías adicionales</h3>

            <label>
                Selecciona las fotografías adicionales:

                <input
                    type="file"
                    name="fotos[]"
                    accept="image/jpeg,image/png,image/webp,image/gif"
                    multiple
                >
            </label>

            <br><br>

            <label>
                Título de las fotografías adicionales:

                <input
                    type="text"
                    name="tituloFotos"
                    maxlength="255"
                >
            </label>

            <br><br>

            <label>
                Texto alternativo de las fotografías adicionales:

                <input
                    type="text"
                    name="alternativoFotos"
                    minlength="10"
                    maxlength="255"
                >
            </label>

            <p>
                El texto alternativo se aplicará a todas las fotografías adicionales.
            </p>

            <br>

            <button type="submit">
                Confirmar y guardar fotografías
            </button>

            <button
                type="button"
                onclick="window.location.href='partePrivada.php'"
            >
                Cancelar
            </button>

        </form>

    <?php } ?>

</body>
</html>
