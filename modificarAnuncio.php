<?php
require_once "permitidos.php";
require_once "conexion.php";
require_once "selectPaises.php";
require_once "validacionUsuario.php";
require_once "validacionAnuncio.php";

protegerRuta();

function e($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$error = "";
$datosAnuncio = [];
$tiposAnuncios = [];
$tiposViviendas = [];
$paises = [];
$fotoPrincipalActual = '';
$idAnuncioOculto = 0;

$idRaw = $_GET["id"] ?? $_GET["Id"] ?? null;
$idAnuncio = filter_var($idRaw, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1]
]);

if ($idAnuncio === false) {
    $error = "Identificador de anuncio no válido.";
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = null;
$stmt = null;

if ($error === "") {
    try {
        $conn = OpenConnection();
        $idUsuarioActual = obtenerIdUsuarioSesion($conn);

        if ($idUsuarioActual <= 0) {
            $error = "No se ha podido identificar al usuario conectado.";
        } else {
            $catalogos = obtenerCatalogosAnuncio($conn);
            $tiposAnuncios  = $catalogos['tiposAnuncios'];
            $tiposViviendas = $catalogos['tiposViviendas'];
            $paises         = $catalogos['paises'];

            $sql = "SELECT
                        IdAnuncio,
                        TAnuncio,
                        TVivienda,
                        FPrincipal,
                        Alternativo,
                        Titulo,
                        Precio,
                        Texto,
                        Ciudad,
                        Pais,
                        Superficie,
                        NHabitaciones,
                        NBanyos,
                        Planta,
                        Anyo
                    FROM Anuncios
                    WHERE IdAnuncio = ? AND Usuario = ?";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ii", $idAnuncio, $idUsuarioActual);
            $stmt->execute();
            $res = $stmt->get_result();

            if ($fila = $res->fetch_assoc()) {
                $idAnuncioOculto = (int)$fila['IdAnuncio'];
                $fotoPrincipalActual = (string)($fila['FPrincipal'] ?? '');
                $datosAnuncio = [
                    'tipoAnuncio'   => $fila['TAnuncio'],
                    'tipoVivienda'  => $fila['TVivienda'],
                    'titulo'        => $fila['Titulo'],
                    'precio'        => $fila['Precio'],
                    'texto'         => $fila['Texto'],
                    'ciudad'        => $fila['Ciudad'],
                    'pais'          => $fila['Pais'],
                    'superficie'    => $fila['Superficie'],
                    'nHabitaciones' => $fila['NHabitaciones'],
                    'nBanyos'       => $fila['NBanyos'],
                    'planta'        => $fila['Planta'],
                    'anyo'          => $fila['Anyo'],
                    'alternativo'   => $fila['Alternativo']
                ];
            } else {
                $error = "El anuncio no existe o no tienes permiso para modificarlo.";
            }

            $res->close();
            $stmt->close();
            $stmt = null;
        }
    } catch (mysqli_sql_exception $e) {
        error_log("Error en modificarAnuncio.php: " . $e->getMessage());
        $error = "Error al cargar los datos del anuncio.";
    } finally {
        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
        if ($conn instanceof mysqli) {
            $conn->close();
        }
    }
}

$actionFormulario = "respuestaModificarAnuncio.php";
$textoBoton = "Guardar cambios del anuncio";

session_write_close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modificar anuncio</title>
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

    <main style="max-width: 800px; margin: 20px auto; padding: 15px;">
        <h1>Modificar anuncio</h1>

        <?php if ($error !== ""): ?>
            <div style="border: 2px solid red; padding: 15px; background-color: #ffe6e6; color: #000;">
                <p style="color: red; font-weight: bold;"><?= e($error) ?></p>
                <p><a href="misAnuncios.php">Volver a Mis anuncios</a></p>
            </div>
        <?php else: ?>
            <?php if ($fotoPrincipalActual !== ''): ?>
                <p>
                    <strong>Fotografía principal actual:</strong><br>
                    <img src="<?= e($fotoPrincipalActual) ?>"
                         alt="<?= e($datosAnuncio['alternativo'] ?? '') ?>"
                         width="200" style="border-radius: 6px; margin-top: 6px;">
                </p>
            <?php endif; ?>

            <?php include "formAnuncio.php"; ?>

            <p style="margin-top: 15px;">
                <a href="verAnuncio.php?id=<?= (int)$idAnuncioOculto ?>">Cancelar y volver al anuncio</a> |
                <a href="misAnuncios.php">Volver a Mis anuncios</a>
            </p>
        <?php endif; ?>
    </main>

    <footer>
        <br><br>
        <hr size="1px" align="center" color="black">
        <p>&copy; 2026. Aviso de copyright: Contenido de uso libre.</p>
    </footer>
</body>
</html>
