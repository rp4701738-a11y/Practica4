<?php
require_once "permitidos.php";
require_once "conexion.php";
require_once "validacionUsuario.php";

protegerRuta();

function e($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$anuncioPreseleccionado = $_GET['anuncio'] ?? $_GET['id'] ?? '';
$anuncioPreseleccionadoId = filter_var($anuncioPreseleccionado, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1]
]);
$anuncioPreseleccionadoId = ($anuncioPreseleccionadoId === false) ? 0 : (int)$anuncioPreseleccionadoId;

$anunciosUsuario = [];
$errorBD = '';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = null;
$stmt = null;

try {
    $conn = OpenConnection();
    $idUsuarioActual = obtenerIdUsuarioSesion($conn);

    if ($idUsuarioActual <= 0) {
        $errorBD = "No se ha podido identificar al usuario conectado.";
    } else {
        $stmt = $conn->prepare(
            "SELECT IdAnuncio, Titulo
             FROM Anuncios
             WHERE Usuario = ?
             ORDER BY FRegistro DESC"
        );
        $stmt->bind_param("i", $idUsuarioActual);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($fila = $res->fetch_assoc()) {
            $anunciosUsuario[] = $fila;
        }
        $res->close();
        $stmt->close();
        $stmt = null;
    }
} catch (mysqli_sql_exception $e) {
    error_log("Error en anadirFoto.php: " . $e->getMessage());
    $errorBD = "Error al cargar tus anuncios desde la base de datos.";
} finally {
    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
    if ($conn instanceof mysqli) {
        $conn->close();
    }
}

// Listar imágenes disponibles en el servidor
$imagenesServidor = [];
foreach (['imagenes', 'uploads/anuncios'] as $carpeta) {
    $rutaCarpeta = __DIR__ . '/' . $carpeta;
    if (is_dir($rutaCarpeta)) {
        foreach (scandir($rutaCarpeta) as $archivo) {
            if (preg_match('/\.(jpe?g|png|gif|webp)$/i', $archivo)) {
                $imagenesServidor[] = $carpeta . '/' . $archivo;
            }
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
    <title>Añadir foto a anuncio</title>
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
            <li><a href="anadirFoto.php?salir=1" id="lgn"><span>Salir</span></a></li>
        </ul>
    </nav>

    <?php mostrarBarraEstilos(); ?>

    <main style="max-width: 750px; margin: 20px auto; padding: 15px;">
        <h1>Añadir foto a anuncio</h1>

        <?php if ($errorBD !== ''): ?>
            <p style="color: red; font-weight: bold;"><?= e($errorBD) ?></p>
        <?php elseif (empty($anunciosUsuario)): ?>
            <p>Todavía no tienes ningún anuncio publicado al que añadir fotografías.</p>
            <p><a href="crearAnuncio.php">Crear mi primer anuncio</a></p>
        <?php else: ?>
            <form action="respuestaAnadirFoto.php" method="POST" novalidate>
                <label for="anuncio">
                    Anuncio al que añadir la foto:
                    <select id="anuncio" name="anuncio">
                        <option value="">-- Selecciona un anuncio --</option>
                        <?php foreach ($anunciosUsuario as $an): ?>
                            <option value="<?= (int)$an['IdAnuncio'] ?>" <?= ($anuncioPreseleccionadoId === (int)$an['IdAnuncio']) ? 'selected' : '' ?>>
                                <?= (int)$an['IdAnuncio'] ?> - <?= e($an['Titulo']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <br><br>

                <label for="titulo">
                    Título de la foto:
                    <input type="text" id="titulo" name="titulo" size="50" value="">
                </label>
                <br><br>

                <label for="alternativo">
                    Texto alternativo (mínimo 10 caracteres, sin empezar por "foto", "imagen" o "texto"):<br>
                    <input type="text" id="alternativo" name="alternativo" size="60" value="">
                </label>
                <br><br>

                <label for="foto">
                    Fichero de la foto en el servidor (subido manualmente, ej. imagenes/casa1.jpeg):<br>
                    <input type="text" id="foto" name="foto" list="fotosDisponibles" size="50" placeholder="imagenes/casa1.jpeg" value="">
                </label>
                <datalist id="fotosDisponibles">
                    <?php foreach ($imagenesServidor as $imgRuta): ?>
                        <option value="<?= e($imgRuta) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
                <br><br>

                <button type="submit">Añadir foto</button>
                &nbsp;
                <a href="misAnuncios.php">Cancelar</a>
            </form>
        <?php endif; ?>
    </main>

    <footer>
        <br><br>
        <hr size="1px" align="center" color="black">
        <p>&copy; 2026. Aviso de copyright: Contenido de uso libre.</p>
    </footer>
</body>
</html>
