
<?php
require_once "permitidos.php";
require_once "conexion.php";
require_once "validacionUsuario.php";

protegerRuta();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function e($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Variables
$errores = [];
$avisos = [];
$borradoRealizado = false;
$anuncio = null;
$tituloEliminado = '';

$conn = null;
$stmt = null;

// Generar token CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Recibir y validar identificador del anuncio
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Comprobar token CSRF
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        $errores[] = "Solicitud no válida. Inténtalo de nuevo.";
    }

    $idAnuncio = filter_input(
        INPUT_POST,
        "idAnuncio",
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

} else {

    $idRaw = $_GET["id"] ?? $_GET["Id"] ?? null;

    $idAnuncio = filter_var(
        $idRaw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );
}

if ($idAnuncio === false || $idAnuncio === null) {
    $errores[] = "Identificador de anuncio no válido.";
}

// Conexión y operaciones
if (empty($errores)) {

    try {

        $conn = OpenConnection();

        $idUsuarioActual = obtenerIdUsuarioSesion($conn);

        if ($idUsuarioActual <= 0) {

            $errores[] = "No se ha podido identificar al usuario conectado.";

        } else {

            // Comprobar que el anuncio pertenece al usuario
            $sql = "SELECT
                        A.IdAnuncio,
                        A.Titulo,
                        A.FPrincipal,
                        A.Alternativo,
                        A.Precio,
                        A.Ciudad,
                        TA.NomTAnuncio AS TipoAnuncio,
                        TV.NomTVivienda AS TipoVivienda,
                        P.NomPais AS Pais,

                        (SELECT COUNT(*)
                         FROM Fotos F
                         WHERE F.Anuncio = A.IdAnuncio)
                         AS NumFotosAdicionales,

                        (SELECT COUNT(*)
                         FROM Mensajes M
                         WHERE M.Anuncio = A.IdAnuncio)
                         AS NumMensajes,

                        (SELECT COUNT(*)
                         FROM Solicitudes S
                         WHERE S.Anuncio = A.IdAnuncio)
                         AS NumSolicitudes

                    FROM Anuncios A

                    INNER JOIN TiposAnuncios TA
                        ON A.TAnuncio = TA.IdTAnuncio

                    INNER JOIN TiposViviendas TV
                        ON A.TVivienda = TV.IdTVivienda

                    LEFT JOIN Paises P
                        ON A.Pais = P.IdPais

                    WHERE A.IdAnuncio = ?
                    AND A.Usuario = ?";

            $stmt = $conn->prepare($sql);

            $stmt->bind_param(
                "ii",
                $idAnuncio,
                $idUsuarioActual
            );

            $stmt->execute();

            $res = $stmt->get_result();

            $anuncio = $res->fetch_assoc();

            $res->close();
            $stmt->close();
            $stmt = null;

            if (!$anuncio) {

                $errores[] = "El anuncio no existe o no tienes permiso para eliminarlo.";

            } elseif (
                $_SERVER["REQUEST_METHOD"] === "POST" &&
                isset($_POST["confirmar_borrado"])
            ) {

                // ==========================================
                // 1. RECUPERAR TODAS LAS FOTOGRAFÍAS
                // ==========================================

                $rutasFotos = [];

                // Fotografía principal
                if (!empty($anuncio['FPrincipal'])) {
                    $rutasFotos[] = $anuncio['FPrincipal'];
                }

                // Fotografías secundarias
                $sqlFotos = "SELECT Foto
                             FROM Fotos
                             WHERE Anuncio = ?";

                $stmtFotos = $conn->prepare($sqlFotos);

                $stmtFotos->bind_param("i", $idAnuncio);

                $stmtFotos->execute();

                $resultadoFotos = $stmtFotos->get_result();

                while ($foto = $resultadoFotos->fetch_assoc()) {

                    if (!empty($foto['Foto'])) {
                        $rutasFotos[] = $foto['Foto'];
                    }
                }

                $resultadoFotos->close();
                $stmtFotos->close();

                // Eliminar rutas duplicadas
                $rutasFotos = array_unique($rutasFotos);


                // ==========================================
                // 2. ELIMINAR EL ANUNCIO DE MYSQL
                // ==========================================

                $conn->begin_transaction();

                try {

                    $sqlEliminar = "DELETE FROM Anuncios
                                    WHERE IdAnuncio = ?
                                    AND Usuario = ?";

                    $stmt = $conn->prepare($sqlEliminar);

                    $stmt->bind_param(
                        "ii",
                        $idAnuncio,
                        $idUsuarioActual
                    );

                    $stmt->execute();

                    $filasAfectadas = $stmt->affected_rows;

                    $stmt->close();
                    $stmt = null;

                    if ($filasAfectadas > 0) {

                        // Confirmar transacción
                        $conn->commit();

                        $tituloEliminado = (string)$anuncio["Titulo"];

                        $borradoRealizado = true;

                        // ==========================================
                        // 3. ELIMINAR FOTOGRAFÍAS FÍSICAS
                        // ==========================================

                        $directorioUploads = realpath(
                            __DIR__ . '/uploads'
                        );

                        if ($directorioUploads !== false) {

                            foreach ($rutasFotos as $rutaBD) {

                                // Normalizar separadores
                                $rutaBD = str_replace(
                                    '\\',
                                    '/',
                                    $rutaBD
                                );

                                // Solo permitir rutas dentro de uploads/
                                if (
                                    strpos($rutaBD, 'uploads/') !== 0
                                ) {
                                    continue;
                                }

                                // Comprobar si otro anuncio utiliza la foto
                                $sqlUso = "SELECT
                                    (
                                        SELECT COUNT(*)
                                        FROM Anuncios
                                        WHERE FPrincipal = ?
                                    )
                                    +
                                    (
                                        SELECT COUNT(*)
                                        FROM Fotos
                                        WHERE Foto = ?
                                    ) AS usos";

                                $stmtUso = $conn->prepare($sqlUso);

                                $stmtUso->bind_param(
                                    "ss",
                                    $rutaBD,
                                    $rutaBD
                                );

                                $stmtUso->execute();

                                $resultadoUso = $stmtUso->get_result();

                                $uso = $resultadoUso->fetch_assoc();

                                $resultadoUso->close();
                                $stmtUso->close();

                                // No borrar si otro anuncio utiliza la foto
                                if ((int)$uso['usos'] > 0) {
                                    continue;
                                }

                                // Obtener ruta física absoluta
                                $rutaFisica = realpath(
                                    __DIR__ . '/' . $rutaBD
                                );

                                // Comprobar que está dentro de uploads
                                if (
                                    $rutaFisica !== false &&
                                    strpos(
                                        $rutaFisica,
                                        $directorioUploads . DIRECTORY_SEPARATOR
                                    ) === 0 &&
                                    is_file($rutaFisica)
                                ) {

                                    // Eliminar fotografía física
                                    if (!unlink($rutaFisica)) {

                                        $avisos[] =
                                            "No se pudo eliminar la fotografía: "
                                            . basename($rutaBD);
                                    }
                                }
                            }

                        } else {

                            $avisos[] =
                                "No se ha encontrado la carpeta uploads.";
                        }

                    } else {

                        $conn->rollback();

                        $errores[] =
                            "No se ha podido eliminar el anuncio.";
                    }

                } catch (mysqli_sql_exception $e) {

                    $conn->rollback();

                    throw $e;
                }
            }
        }

    } catch (mysqli_sql_exception $e) {

        error_log(
            "Error en eliminarAnuncio.php: " . $e->getMessage()
        );

        $errores[] =
            "Se ha producido un error al acceder a la base de datos.";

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

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Eliminar anuncio</title>

    <link rel="stylesheet" href="style/partePrivada.css">

    <link rel="stylesheet" href="style/barraNav.css">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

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
                    <span>
                        Perfil (<?= e(obtenerSaludo()) ?>)
                    </span>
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


    <main style="max-width: 750px; margin: 20px auto; padding: 15px;">

        <?php if ($borradoRealizado): ?>

            <h1>Borrado realizado</h1>

            <div style="border: 2px solid green;
                        padding: 15px;
                        background-color: #e6ffe6;
                        color: #000;">

                <p>
                    <strong>
                        El anuncio "<?= e($tituloEliminado) ?>"
                        y todos sus datos asociados se han eliminado
                        correctamente de la base de datos.
                    </strong>
                </p>

                <p>
                    También se han eliminado los archivos físicos
                    de las fotografías que estaban en uploads y
                    que no utilizaban otros anuncios.
                </p>

                <?php if (!empty($avisos)): ?>

                    <div style="border: 2px solid orange;
                                padding: 10px;
                                margin: 10px 0;">

                        <strong>
                            Advertencias al eliminar fotografías:
                        </strong>

                        <ul>
                            <?php foreach ($avisos as $aviso): ?>

                                <li><?= e($aviso) ?></li>

                            <?php endforeach; ?>
                        </ul>

                    </div>

                <?php endif; ?>

                <p>
                    <a href="misAnuncios.php">
                        Volver a Mis anuncios
                    </a>

                    |

                    <a href="partePrivada.php">
                        Ir a mi perfil
                    </a>
                </p>

            </div>


        <?php elseif (!empty($errores)): ?>

            <h1>Eliminar anuncio</h1>

            <div style="border: 2px solid red;
                        padding: 15px;
                        background-color: #ffe6e6;
                        color: #000;">

                <ul style="display: block;
                           background: transparent;
                           list-style: disc;
                           padding-left: 20px;">

                    <?php foreach ($errores as $err): ?>

                        <li style="color: red;">
                            <?= e($err) ?>
                        </li>

                    <?php endforeach; ?>

                </ul>

                <p>
                    <a href="misAnuncios.php">
                        Volver a Mis anuncios
                    </a>
                </p>

            </div>


        <?php elseif ($anuncio): ?>

            <?php

            $totalFotosAnuncio =
                (int)$anuncio['NumFotosAdicionales']
                + (!empty($anuncio['FPrincipal']) ? 1 : 0);

            ?>

            <h1>Confirmar eliminación de anuncio</h1>

            <div style="border: 2px solid #cc6600;
                        padding: 15px;
                        background-color: #fff6e6;
                        color: #000;
                        margin-bottom: 20px;">

                <h2 style="margin-top: 0; color: #b30000;">

                    ¿Estás seguro de que quieres eliminar
                    este anuncio definitivamente?

                </h2>

                <p>
                    Esta acción no se puede deshacer y eliminará
                    también todas las fotografías, mensajes y
                    solicitudes asociadas a este anuncio.
                </p>

                <?php if (!empty($anuncio['FPrincipal'])): ?>

                    <p>

                        <img
                            src="<?= e($anuncio['FPrincipal']) ?>"
                            alt="<?= e($anuncio['Alternativo']) ?>"
                            width="200"
                            style="border-radius: 6px;">

                    </p>

                <?php endif; ?>


                <p>
                    <strong>Título:</strong>
                    <?= e($anuncio['Titulo']) ?>
                </p>

                <p>
                    <strong>Tipo de anuncio:</strong>
                    <?= e($anuncio['TipoAnuncio']) ?>
                </p>

                <p>
                    <strong>Tipo de vivienda:</strong>
                    <?= e($anuncio['TipoVivienda']) ?>
                </p>

                <p>
                    <strong>Precio:</strong>

                    <?= $anuncio['Precio'] !== null
                        ? e($anuncio['Precio']) . ' €'
                        : 'No especificado' ?>

                </p>

                <p>
                    <strong>Ubicación:</strong>

                    <?= e($anuncio['Ciudad'] ?? '') ?>

                    <?= !empty($anuncio['Pais'])
                        ? ' (' . e($anuncio['Pais']) . ')'
                        : '' ?>

                </p>

                <p>
                    <strong>Fotografías asociadas:</strong>
                    <?= (int)$totalFotosAnuncio ?>
                </p>

                <p>
                    <strong>Mensajes asociados:</strong>
                    <?= (int)$anuncio['NumMensajes'] ?>
                </p>

                <p>
                    <strong>Solicitudes asociadas:</strong>
                    <?= (int)$anuncio['NumSolicitudes'] ?>
                </p>

            </div>


            <form action="eliminarAnuncio.php" method="POST">

                <input
                    type="hidden"
                    name="idAnuncio"
                    value="<?= (int)$anuncio['IdAnuncio'] ?>">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>">

                <button
                    type="submit"
                    name="confirmar_borrado"
                    value="1"
                    style="background-color: #b30000;
                           color: #fff;
                           padding: 10px 16px;
                           border: none;
                           cursor: pointer;">

                    Sí, eliminar anuncio

                </button>

                &nbsp;

                <a href="verAnuncio.php?id=<?= (int)$anuncio['IdAnuncio'] ?>">

                    Cancelar y volver al anuncio

                </a>

            </form>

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
