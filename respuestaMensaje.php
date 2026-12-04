
<?php
require_once "permitidos.php";
require_once "conexion.php";

protegerRuta();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// Comprobar que existen datos pendientes
if (!isset($_SESSION["pregunta_pendiente"])) {
    header("Location: pregunta.php");
    exit;
}

// Recuperar datos
$pregunta = $_SESSION["pregunta_pendiente"];

$textoPregunta = trim((string)($pregunta["texto"] ?? ""));
$idTipo = filter_var(
    $pregunta["id_tipo"] ?? null,
    FILTER_VALIDATE_INT
);
$idAnuncio = filter_var(
    $pregunta["id_anuncio"] ?? null,
    FILTER_VALIDATE_INT
);

$usuario = $_SESSION["usuario"] ?? "";

$mensajeCorrecto = false;
$error = "";

$conn = null;
$stmt = null;

try {

    // Validar los datos recuperados de la sesión
    if (
        $textoPregunta === "" ||
        mb_strlen($textoPregunta, "UTF-8") > 4000 ||
        $idTipo === false || $idTipo <= 0 ||
        $idAnuncio === false || $idAnuncio <= 0
    ) {
        throw new Exception("Los datos del mensaje no son válidos.");
    }

    $conn = OpenConnection();

    // Comprobar que el tipo de mensaje existe
    $sqlTipo = "SELECT IdTMensaje
                FROM TiposMensajes
                WHERE IdTMensaje = ?";

    $stmt = $conn->prepare($sqlTipo);
    $stmt->bind_param("i", $idTipo);
    $stmt->execute();

    $resultado = $stmt->get_result();
    $tipoExiste = $resultado->fetch_assoc();

    $stmt->close();
$stmt = null;

    if (!$tipoExiste) {
        throw new Exception("El tipo de mensaje no existe.");
    }

    // Obtener el ID del usuario que envía el mensaje
    $sqlOrigen = "SELECT IdUsuario
                  FROM Usuarios
                  WHERE NomUsuario = ?";

    $stmt = $conn->prepare($sqlOrigen);
    $stmt->bind_param("s", $usuario);
    $stmt->execute();

    $resultado = $stmt->get_result();
    $origen = $resultado->fetch_assoc();

    $stmt->close();
$stmt = null;

    if (!$origen) {
        throw new Exception("No se ha encontrado el usuario que envía el mensaje.");
    }

    $idOrigen = (int)$origen["IdUsuario"];

    // Obtener el ID del propietario del anuncio
    $sqlDestino = "SELECT Usuario
                   FROM Anuncios
                   WHERE IdAnuncio = ?";

    $stmt = $conn->prepare($sqlDestino);
    $stmt->bind_param("i", $idAnuncio);
    $stmt->execute();

    $resultado = $stmt->get_result();
    $destino = $resultado->fetch_assoc();

    $stmt->close();
$stmt = null;

    if (!$destino) {
        throw new Exception("No se ha encontrado el anuncio.");
    }

    // La columna Anuncios.Usuario ya contiene el IdUsuario
    $idDestino = (int)$destino["Usuario"];

    // Evitar enviarse un mensaje a uno mismo
    if ($idOrigen === $idDestino) {
        throw new Exception("No puedes enviarte un mensaje a ti mismo.");
    }

    // Insertar el mensaje
    $sqlInsert = "INSERT INTO Mensajes
                  (TMensaje, Texto, Anuncio, UsuOrigen, UsuDestino)
                  VALUES (?, ?, ?, ?, ?)";

    $stmt = $conn->prepare($sqlInsert);

    $stmt->bind_param(
        "isiii",
        $idTipo,
        $textoPregunta,
        $idAnuncio,
        $idOrigen,
        $idDestino
    );

    $stmt->execute();

    // Eliminar los datos temporales tras insertar correctamente
    unset($_SESSION["pregunta_pendiente"]);

    $mensajeCorrecto = true;

} catch (Throwable $e) {

    error_log("Error al enviar mensaje: " . $e->getMessage());

    $mensajeCorrecto = false;
    $error = $e->getMessage();
} finally {

    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }

    if ($conn instanceof mysqli) {
        $conn->close();
    }
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resultado del mensaje</title>
</head>

<body>

<?php if ($mensajeCorrecto): ?>

    <h2>Mensaje enviado correctamente</h2>

    <p>
        <strong>Usuario:</strong>
        <?= htmlspecialchars((string)$usuario, ENT_QUOTES, "UTF-8") ?>
    </p>

    <p>
        <strong>Tipo:</strong>
        <?= htmlspecialchars((string)($pregunta["tipo"] ?? ""), ENT_QUOTES, "UTF-8") ?>
    </p>

    <p>
        <strong>Mensaje:</strong>
        <?= nl2br(htmlspecialchars($textoPregunta, ENT_QUOTES, "UTF-8")) ?>
    </p>

<?php else: ?>

    <h2>Error al enviar el mensaje</h2>
    <p><?= htmlspecialchars($error, ENT_QUOTES, "UTF-8") ?></p>

<?php endif; ?>

    <p>
        <a href="index2.php">Volver al inicio</a>
    </p>

</body>
</html>
