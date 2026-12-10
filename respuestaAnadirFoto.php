<?php
require_once "permitidos.php";
require_once "conexion.php";
require_once "validacionUsuario.php";
require_once "validacionAnuncio.php";

protegerRuta();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    session_write_close();
    header("Location: anadirFoto.php");
    exit();
}

function e($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$errores = [];
$insercionCorrecta = false;
$tituloAnuncio = '';
$idFotoInsertada = 0;

$anuncioId = filter_input(INPUT_POST, 'anuncio', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1]
]);
$titulo      = trim((string)($_POST['titulo'] ?? ''));
$alternativo = trim((string)($_POST['alternativo'] ?? ''));
$foto        = trim((string)($_POST['foto'] ?? ''));

// 1. Validar anuncio
if ($anuncioId === false || $anuncioId === null) {
    $errores[] = "Debes seleccionar un anuncio válido.";
}

// 2. Validar título (obligatorio)
if ($titulo === '') {
    $errores[] = "El título de la fotografía es obligatorio y no puede estar vacío.";
} elseif (mb_strlen($titulo, 'UTF-8') > 255) {
    $errores[] = "El título de la fotografía no puede superar los 255 caracteres.";
}

// 3. Validar texto alternativo (obligatorio, >= 10 caracteres, sin texto redundante, sin autogenerar)
$errores = array_merge($errores, validarTextoAlternativo($alternativo, 'El texto alternativo de la fotografía'));

// 4. Validar ruta del fichero de la foto (subido manualmente al servidor en esta práctica)
if ($foto === '') {
    $errores[] = "Debes indicar el nombre o ruta del fichero de la fotografía en el servidor (por ejemplo: imagenes/casa1.jpeg).";
} elseif (mb_strlen($foto, 'UTF-8') > 255) {
    $errores[] = "La ruta del fichero de la fotografía no puede superar los 255 caracteres.";
} elseif (
    strpos($foto, '..') !== false ||
    !preg_match('/^[A-Za-z0-9_\-\/]+\.(jpe?g|png|gif|webp)$/i', $foto)
) {
    $errores[] = "La ruta de la fotografía no tiene un formato válido (debe ser una ruta relativa como imagenes/casa1.jpeg con extensión jpg, jpeg, png, gif o webp).";
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = null;
$stmt = null;

if (empty($errores)) {
    try {
        $conn = OpenConnection();
        $idUsuarioActual = obtenerIdUsuarioSesion($conn);

        if ($idUsuarioActual <= 0) {
            $errores[] = "No se ha podido identificar al usuario conectado.";
        } else {
            // Comprobar que el anuncio existe y pertenece al usuario conectado
            $stmt = $conn->prepare(
                "SELECT IdAnuncio, Titulo
                 FROM Anuncios
                 WHERE IdAnuncio = ? AND Usuario = ?"
            );
            $stmt->bind_param("ii", $anuncioId, $idUsuarioActual);
            $stmt->execute();
            $resAn = $stmt->get_result();
            $filaAn = $resAn->fetch_assoc();
            $resAn->close();
            $stmt->close();
            $stmt = null;

            if (!$filaAn) {
                $errores[] = "El anuncio seleccionado no existe o no pertenece a tu cuenta.";
            } else {
                $tituloAnuncio = (string)$filaAn['Titulo'];

                // Insertar la foto mediante sentencia preparada
                $stmt = $conn->prepare(
                    "INSERT INTO Fotos (Titulo, Foto, Alternativo, Anuncio)
                     VALUES (?, ?, ?, ?)"
                );
                $stmt->bind_param("sssi", $titulo, $foto, $alternativo, $anuncioId);
                $stmt->execute();

                if ($stmt->affected_rows > 0) {
                    $idFotoInsertada = (int)$conn->insert_id;
                    $insercionCorrecta = true;
                } else {
                    $errores[] = "No se pudo insertar la fotografía en la base de datos.";
                }

                $stmt->close();
                $stmt = null;
            }
        }
    } catch (mysqli_sql_exception $e) {
        error_log("Error en respuestaAnadirFoto.php: " . $e->getMessage());
        $errores[] = "Se ha producido un error al guardar la fotografía en la base de datos.";
    } finally {
        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
        if ($conn instanceof mysqli) {
            $conn->close();
        }
    }
}

session_write_close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Respuesta Añadir foto a anuncio</title>
    <link rel="stylesheet" href="style/partePrivada.css">
    <link rel="stylesheet" href="style/barraNav.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <nav>
        <ul>
            <li><a href="index2.php" id="rgr"><span>Menú principal</span></a></li>
            <li><a href="misAnuncios.php" id="rgr"><span>Mis anuncios</span></a></li>
            <li><a href="partePrivada.php" id="rgr"><span>Perfil (<?= obtenerSaludo() ?>)</span></a></li>
            <li><a href="partePrivada.php?salir=1" id="lgn"><span>Salir</span></a></li>
        </ul>
    </nav>

    <?php mostrarBarraEstilos(); ?>

    <main style="max-width: 750px; margin: 20px auto; padding: 15px;">
        <h1>Respuesta "Añadir foto a anuncio"</h1>

        <?php if (!empty($errores)): ?>
            <div style="border: 2px solid red; padding: 15px; background-color: #ffe6e6; color: #000;">
                <h2 style="color: red; margin-top: 0;">No se ha podido añadir la fotografía</h2>
                <ul style="display: block; background: transparent; list-style: disc; padding-left: 20px;">
                    <?php foreach ($errores as $err): ?>
                        <li style="color: red; margin-bottom: 6px;"><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
                <p>
                    <a href="anadirFoto.php<?= $anuncioId ? '?anuncio=' . (int)$anuncioId : '' ?>">Volver al formulario "Añadir foto a anuncio"</a>
                </p>
            </div>
        <?php elseif ($insercionCorrecta): ?>
            <div style="border: 2px solid green; padding: 15px; background-color: #e6ffe6; color: #000;">
                <h2 style="color: green; margin-top: 0;">Inserción realizada, la nueva foto es:</h2>
                <p><strong>ID de foto:</strong> <?= (int)$idFotoInsertada ?></p>
                <p><strong>Anuncio:</strong> <?= e($tituloAnuncio) ?></p>
                <p><strong>Título:</strong> <?= e($titulo) ?></p>
                <p><strong>Texto alternativo:</strong> <?= e($alternativo) ?></p>
                <p><strong>Fichero:</strong> <?= e($foto) ?></p>
                <p>
                    <img src="<?= e($foto) ?>"
                         alt="<?= e($alternativo) ?>"
                         width="250" style="border-radius: 6px; border: 1px solid #ccc;">
                </p>
                <p>
                    <a href="anadirFoto.php?anuncio=<?= (int)$anuncioId ?>">Añadir otra foto a este anuncio</a> |
                    <a href="verFotosPrivado.php?id=<?= (int)$anuncioId ?>">Ver todas las fotos del anuncio</a> |
                    <a href="verAnuncio.php?id=<?= (int)$anuncioId ?>">Ver anuncio</a> |
                    <a href="misAnuncios.php">Mis anuncios</a>
                </p>
            </div>
        <?php endif; ?>
    </main>

    <footer>
        <br><br>
        <hr size="1px" align="center" color="black">
        <p>&copy; 2026. Aviso de copyright: Contenido de uso libre.</p>
    </footer>
</body>
</html>
