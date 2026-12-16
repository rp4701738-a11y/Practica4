
<?php
require_once "permitidos.php";
require_once "conexion.php";
require_once "validacionUsuario.php";
require_once "validacionAnuncio.php";

protegerRuta();

function e($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Solo se permiten solicitudes POST.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    session_write_close();
    header("Location: anadirFoto.php");
    exit();
}

$errores = [];
$insercionCorrecta = false;

$tituloAnuncio = '';
$idFotoInsertada = 0;
$rutaBD = '';
$rutaDestino = null;
$archivoMovido = false;

$anuncioId = filter_input(
    INPUT_POST,
    'anuncio',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$titulo = trim((string)($_POST['titulo'] ?? ''));

$alternativo = trim(
    (string)($_POST['alternativo'] ?? '')
);

// 1. Validar token CSRF.
if (
    empty($_SESSION['csrf_token']) ||
    empty($_POST['csrf_token']) ||
    !hash_equals(
        $_SESSION['csrf_token'],
        $_POST['csrf_token']
    )
) {
    $errores[] = "La solicitud no es válida. Recarga el formulario e inténtalo de nuevo.";
}

// 2. Validar anuncio.
if ($anuncioId === false || $anuncioId === null) {
    $errores[] = "Debes seleccionar un anuncio válido.";
} else {
    $anuncioId = (int)$anuncioId;
}

// 3. Validar título.
if ($titulo === '') {
    $errores[] = "El título de la fotografía es obligatorio y no puede estar vacío.";
} elseif (mb_strlen($titulo, 'UTF-8') > 255) {
    $errores[] = "El título de la fotografía no puede superar los 255 caracteres.";
}

// 4. Validar texto alternativo.
// Se conserva la función de validación que ya utilizabas.
$errores = array_merge(
    $errores,
    validarTextoAlternativo(
        $alternativo,
        'El texto alternativo de la fotografía'
    )
);

// 5. Validar archivo recibido.
$archivo = $_FILES['foto'] ?? null;

$extensionesPermitidas = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp'
];

$mime = '';

if ($archivo === null) {

    $errores[] = "Debes seleccionar una fotografía.";

} elseif (!isset($archivo['error'])) {

    $errores[] = "No se ha podido recibir correctamente la fotografía.";

} elseif ($archivo['error'] !== UPLOAD_ERR_OK) {

    switch ($archivo['error']) {

        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            $errores[] = "La fotografía supera el tamaño máximo permitido de 5 MB.";
            break;

        case UPLOAD_ERR_PARTIAL:
            $errores[] = "La fotografía se ha subido parcialmente. Inténtalo de nuevo.";
            break;

        case UPLOAD_ERR_NO_FILE:
            $errores[] = "Debes seleccionar una fotografía.";
            break;

        case UPLOAD_ERR_NO_TMP_DIR:
            $errores[] = "No existe el directorio temporal para subir fotografías.";
            break;

        case UPLOAD_ERR_CANT_WRITE:
            $errores[] = "No se ha podido escribir el archivo en el servidor.";
            break;

        default:
            $errores[] = "Se ha producido un error durante la subida de la fotografía.";
            break;
    }

} else {

    // Comprobar que realmente es un archivo subido mediante HTTP.
    if (!is_uploaded_file($archivo['tmp_name'])) {

        $errores[] = "El archivo recibido no es una subida válida.";

    } else {

        // Comprobar tamaño.
        if (
            $archivo['size'] <= 0 ||
            $archivo['size'] > 5 * 1024 * 1024
        ) {
            $errores[] = "La fotografía debe ocupar como máximo 5 MB.";
        }

        // Comprobar el tipo MIME real del archivo.
        if (class_exists('finfo')) {

            $finfo = new finfo(FILEINFO_MIME_TYPE);

            $mime = $finfo->file($archivo['tmp_name']);

        }

        if (!isset($extensionesPermitidas[$mime])) {

            $errores[] = "Formato de imagen no permitido. Utiliza JPG, PNG o WEBP.";

        }

        // Comprobar que el contenido es realmente una imagen.
        $informacionImagen = @getimagesize(
            $archivo['tmp_name']
        );

        if ($informacionImagen === false) {

            $errores[] = "El archivo seleccionado no contiene una imagen válida.";

        } elseif (
            !isset($informacionImagen['mime']) ||
            $informacionImagen['mime'] !== $mime
        ) {

            $errores[] = "El contenido de la imagen no coincide con su tipo MIME.";

        }

    }
}

// 6. Conectar con la base de datos e insertar.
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

            // Comprobar que el anuncio existe
            // y pertenece al usuario conectado.
            $stmt = $conn->prepare(
                "SELECT IdAnuncio, Titulo
                 FROM Anuncios
                 WHERE IdAnuncio = ?
                   AND Usuario = ?"
            );

            $stmt->bind_param(
                "ii",
                $anuncioId,
                $idUsuarioActual
            );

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

                // 7. Crear directorio de almacenamiento.
                $directorioUploads = __DIR__ . '/uploads/anuncios';

                if (
                    !is_dir($directorioUploads) &&
                    !mkdir($directorioUploads, 0755, true) &&
                    !is_dir($directorioUploads)
                ) {

                    throw new RuntimeException(
                        "No se ha podido crear el directorio de fotografías."
                    );

                }

                if (!is_writable($directorioUploads)) {

                    throw new RuntimeException(
                        "El directorio de fotografías no tiene permisos de escritura."
                    );

                }

                // 8. Obtener extensión según el MIME real.
                $extension = $extensionesPermitidas[$mime];

                // 9. Generar un nombre aleatorio único.
                // 48 caracteres hexadecimales = 192 bits aleatorios.
                do {

                    $nombreArchivo = bin2hex(random_bytes(24))
                                   . '.'
                                   . $extension;

                    $rutaDestino = $directorioUploads
                                 . DIRECTORY_SEPARATOR
                                 . $nombreArchivo;

                } while (file_exists($rutaDestino));

                // 10. Mover el archivo al directorio definitivo.
                if (
                    !move_uploaded_file(
                        $archivo['tmp_name'],
                        $rutaDestino
                    )
                ) {

                    throw new RuntimeException(
                        "No se ha podido guardar la fotografía en el servidor."
                    );

                }

                $archivoMovido = true;

                // 11. Preparar la ruta relativa para MySQL.
                $rutaBD = 'uploads/anuncios/' . $nombreArchivo;

                // 12. Insertar los datos en la tabla Fotos.
                $stmt = $conn->prepare(
                    "INSERT INTO Fotos
                        (Titulo, Foto, Alternativo, Anuncio)
                     VALUES (?, ?, ?, ?)"
                );

                $stmt->bind_param(
                    "sssi",
                    $titulo,
                    $rutaBD,
                    $alternativo,
                    $anuncioId
                );

                $stmt->execute();

                if ($stmt->affected_rows > 0) {

                    $idFotoInsertada = (int)$conn->insert_id;

                    $insercionCorrecta = true;

                    // El archivo ya está registrado en la base de datos.
                    $archivoMovido = false;

                    // Renovar token CSRF.
                    $_SESSION['csrf_token'] = bin2hex(
                        random_bytes(32)
                    );

                } else {

                    $errores[] = "No se pudo insertar la fotografía en la base de datos.";

                }

                $stmt->close();
                $stmt = null;

            }
        }

    } catch (RuntimeException $e) {

        $errores[] = $e->getMessage();

    } catch (mysqli_sql_exception $e) {

        error_log(
            "Error en respuestaAnadirFoto.php: "
            . $e->getMessage()
        );

        $errores[] = "Se ha producido un error al guardar la fotografía en la base de datos.";

    } catch (Throwable $e) {

        error_log(
            "Error inesperado en respuestaAnadirFoto.php: "
            . $e->getMessage()
        );

        $errores[] = "Se ha producido un error inesperado al procesar la fotografía.";

    } finally {

        // Si el archivo se ha movido pero ha fallado la inserción,
        // eliminarlo para evitar archivos huérfanos.
        if (
            $archivoMovido &&
            $rutaDestino !== null &&
            is_file($rutaDestino)
        ) {

            if (!unlink($rutaDestino)) {

                error_log(
                    "No se pudo eliminar el archivo: "
                    . basename($rutaDestino)
                );

            }

        }

        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }

        if ($conn instanceof mysqli) {
            $conn->close();
        }

    }

}

// Cerrar la sesión antes de presentar el resultado.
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

    <style>

        main {
            max-width: 750px;
            margin: 20px auto;
            padding: 15px;
        }

        .correcto {
            border: 2px solid green;
            padding: 15px;
            background-color: #e6ffe6;
            color: #000;
        }

        .incorrecto {
            border: 2px solid red;
            padding: 15px;
            background-color: #ffe6e6;
            color: #000;
        }

        .fotoResultado {
            max-width: 250px;
            max-height: 250px;
            object-fit: contain;
            border-radius: 6px;
            border: 1px solid #ccc;
        }

    </style>

</head>

<body>

    <nav>

        <ul>

            <li>
                <a href="index2.php" id="rgr">
                    <span>Menú principal</span>
                </a>
            </li>

            <li>
                <a href="misAnuncios.php" id="rgr">
                    <span>Mis anuncios</span>
                </a>
            </li>

            <li>
                <a href="partePrivada.php" id="rgr">
                    <span>Perfil</span>
                </a>
            </li>

            <li>
                <a href="partePrivada.php?salir=1" id="lgn">
                    <span>Salir</span>
                </a>
            </li>

        </ul>

    </nav>

    <?php mostrarBarraEstilos(); ?>

    <main>

        <h1>Respuesta "Añadir foto a anuncio"</h1>

        <?php if (!empty($errores)): ?>

            <div class="incorrecto">

                <h2 style="color: red; margin-top: 0;">
                    No se ha podido añadir la fotografía
                </h2>

                <ul style="list-style: disc; padding-left: 20px;">

                    <?php foreach ($errores as $err): ?>

                        <li>
                            <?= e($err) ?>
                        </li>

                    <?php endforeach; ?>

                </ul>

                <p>

                    <a href="anadirFoto.php<?= $anuncioId ? '?anuncio=' . (int)$anuncioId : '' ?>">
                        Volver al formulario "Añadir foto a anuncio"
                    </a>

                </p>

            </div>

        <?php elseif ($insercionCorrecta): ?>

            <div class="correcto">

                <h2 style="color: green; margin-top: 0;">
                    Inserción realizada correctamente
                </h2>

                <p>
                    <strong>ID de foto:</strong>
                    <?= (int)$idFotoInsertada ?>
                </p>

                <p>
                    <strong>Anuncio:</strong>
                    <?= e($tituloAnuncio) ?>
                </p>

                <p>
                    <strong>Título:</strong>
                    <?= e($titulo) ?>
                </p>

                <p>
                    <strong>Texto alternativo:</strong>
                    <?= e($alternativo) ?>
                </p>

                <p>
                    <strong>Fichero guardado:</strong>
                    <?= e($rutaBD) ?>
                </p>

                <p>

                    <img
                        src="<?= e($rutaBD) ?>"
                        alt="<?= e($alternativo) ?>"
                        class="fotoResultado">

                </p>

                <p>

                    <a href="anadirFoto.php?anuncio=<?= (int)$anuncioId ?>">
                        Añadir otra foto a este anuncio
                    </a>

                    |

                    <a href="verFotosPrivado.php?id=<?= (int)$anuncioId ?>">
                        Ver todas las fotos del anuncio
                    </a>

                    |

                    <a href="verAnuncio.php?id=<?= (int)$anuncioId ?>">
                        Ver anuncio
                    </a>

                    |

                    <a href="misAnuncios.php">
                        Mis anuncios
                    </a>

                </p>

            </div>

        <?php endif; ?>

    </main>

    <footer>

        <br><br>

        <hr size="1px" align="center" color="black">

        <p>
            &copy; 2026. Aviso de copyright: Contenido de uso libre.
        </p>

    </footer>

</body>
</html>
