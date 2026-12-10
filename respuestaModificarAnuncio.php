<?php
require_once "permitidos.php";
require_once "conexion.php";
require_once "validacionUsuario.php";
require_once "validacionAnuncio.php";

protegerRuta();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    session_write_close();
    header("Location: misAnuncios.php");
    exit();
}

function e($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$errores = [];
$actualizacionCorrecta = false;
$limpios = [];
$nombresCatalogo = [
    'tipoAnuncio'  => '',
    'tipoVivienda' => '',
    'pais'         => 'No especificado'
];

$idAnuncio = filter_input(INPUT_POST, 'idAnuncio', FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1]
]);

if ($idAnuncio === false || $idAnuncio === null) {
    $errores[] = "Identificador de anuncio no válido.";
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
            // Verificar que el anuncio existe y pertenece al usuario conectado
            $stmt = $conn->prepare("SELECT IdAnuncio FROM Anuncios WHERE IdAnuncio = ? AND Usuario = ?");
            $stmt->bind_param("ii", $idAnuncio, $idUsuarioActual);
            $stmt->execute();
            $resProp = $stmt->get_result();
            $existeAnuncio = ($resProp->num_rows > 0);
            $resProp->close();
            $stmt->close();
            $stmt = null;

            if (!$existeAnuncio) {
                $errores[] = "El anuncio no existe o no tienes permiso para modificarlo.";
            } else {
                // Cargar catálogos y construir listas de IDs válidos
                $catalogos = obtenerCatalogosAnuncio($conn);

                $idsTAnuncio = [];
                $mapaTAnuncio = [];
                foreach ($catalogos['tiposAnuncios'] as $ta) {
                    $idTA = (int)$ta['IdTAnuncio'];
                    $idsTAnuncio[] = $idTA;
                    $mapaTAnuncio[$idTA] = (string)$ta['NomTAnuncio'];
                }

                $idsTVivienda = [];
                $mapaTVivienda = [];
                foreach ($catalogos['tiposViviendas'] as $tv) {
                    $idTV = (int)$tv['IdTVivienda'];
                    $idsTVivienda[] = $idTV;
                    $mapaTVivienda[$idTV] = (string)$tv['NomTVivienda'];
                }

                $idsPaises = [];
                $mapaPaises = [];
                foreach ($catalogos['paises'] as $p) {
                    $idP = (int)$p['IdPais'];
                    $idsPaises[] = $idP;
                    $mapaPaises[$idP] = (string)$p['NomPais'];
                }

                // Validar y filtrar los datos del formulario
                $validacion = validarDatosAnuncio($_POST, $idsTAnuncio, $idsTVivienda, $idsPaises);
                $errores = $validacion['errores'];
                $limpios = $validacion['limpios'];

                if (empty($errores)) {
                    $sqlUpdate = "UPDATE Anuncios
                                  SET TAnuncio = ?,
                                      TVivienda = ?,
                                      Alternativo = ?,
                                      Titulo = ?,
                                      Precio = ?,
                                      Texto = ?,
                                      Ciudad = ?,
                                      Pais = ?,
                                      Superficie = ?,
                                      NHabitaciones = ?,
                                      NBanyos = ?,
                                      Planta = ?,
                                      Anyo = ?
                                  WHERE IdAnuncio = ? AND Usuario = ?";

                    $stmt = $conn->prepare($sqlUpdate);
                    $stmt->bind_param(
                        "iissdssidiiiiii",
                        $limpios['tipoAnuncio'],
                        $limpios['tipoVivienda'],
                        $limpios['alternativo'],
                        $limpios['titulo'],
                        $limpios['precio'],
                        $limpios['texto'],
                        $limpios['ciudad'],
                        $limpios['pais'],
                        $limpios['superficie'],
                        $limpios['nHabitaciones'],
                        $limpios['nBanyos'],
                        $limpios['planta'],
                        $limpios['anyo'],
                        $idAnuncio,
                        $idUsuarioActual
                    );
                    $stmt->execute();
                    $stmt->close();
                    $stmt = null;

                    $nombresCatalogo['tipoAnuncio'] = $mapaTAnuncio[$limpios['tipoAnuncio']] ?? '';
                    $nombresCatalogo['tipoVivienda'] = $mapaTVivienda[$limpios['tipoVivienda']] ?? '';
                    if ($limpios['pais'] !== null && isset($mapaPaises[$limpios['pais']])) {
                        $nombresCatalogo['pais'] = $mapaPaises[$limpios['pais']];
                    }

                    $actualizacionCorrecta = true;
                }
            }
        }
    } catch (mysqli_sql_exception $e) {
        error_log("Error en respuestaModificarAnuncio.php: " . $e->getMessage());
        $errores[] = "Se ha producido un error al actualizar el anuncio en la base de datos.";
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
    <title>Respuesta Modificar anuncio</title>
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
        <h1>Respuesta "Modificar anuncio"</h1>

        <?php if (!empty($errores)): ?>
            <div style="border: 2px solid red; padding: 15px; background-color: #ffe6e6; color: #000;">
                <h2 style="color: red; margin-top: 0;">No se ha podido modificar el anuncio</h2>
                <ul style="display: block; background: transparent; list-style: disc; padding-left: 20px;">
                    <?php foreach ($errores as $err): ?>
                        <li style="color: red; margin-bottom: 6px;"><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
                <p>
                    <?php if ($idAnuncio): ?>
                        <a href="modificarAnuncio.php?id=<?= (int)$idAnuncio ?>">Volver al formulario de modificación</a> |
                    <?php endif; ?>
                    <a href="misAnuncios.php">Volver a Mis anuncios</a>
                </p>
            </div>
        <?php elseif ($actualizacionCorrecta): ?>
            <div style="border: 2px solid green; padding: 15px; background-color: #e6ffe6; color: #000;">
                <h2 style="color: green; margin-top: 0;">Modificación realizada, tu anuncio es:</h2>
                <ul style="display: block; background: transparent; list-style: disc; padding-left: 20px;">
                    <li><strong>Título:</strong> <?= e($limpios['titulo']) ?></li>
                    <li><strong>Tipo de anuncio:</strong> <?= e($nombresCatalogo['tipoAnuncio']) ?></li>
                    <li><strong>Tipo de vivienda:</strong> <?= e($nombresCatalogo['tipoVivienda']) ?></li>
                    <li><strong>Precio:</strong> <?= $limpios['precio'] !== null ? e($limpios['precio']) . ' €' : 'No especificado' ?></li>
                    <li><strong>Texto:</strong> <?= nl2br(e($limpios['texto'])) ?></li>
                    <li><strong>Ciudad:</strong> <?= e($limpios['ciudad'] ?? 'No especificada') ?></li>
                    <li><strong>País:</strong> <?= e($nombresCatalogo['pais']) ?></li>
                    <li><strong>Superficie:</strong> <?= $limpios['superficie'] !== null ? e($limpios['superficie']) . ' m²' : 'No especificada' ?></li>
                    <li><strong>Habitaciones:</strong> <?= $limpios['nHabitaciones'] !== null ? (int)$limpios['nHabitaciones'] : 'No especificado' ?></li>
                    <li><strong>Baños:</strong> <?= $limpios['nBanyos'] !== null ? (int)$limpios['nBanyos'] : 'No especificado' ?></li>
                    <li><strong>Planta:</strong> <?= $limpios['planta'] !== null ? (int)$limpios['planta'] : 'No especificada' ?></li>
                    <li><strong>Año de construcción:</strong> <?= $limpios['anyo'] !== null ? (int)$limpios['anyo'] : 'No especificado' ?></li>
                    <li><strong>Texto alternativo:</strong> <?= e($limpios['alternativo']) ?></li>
                </ul>
                <p>
                    <a href="verAnuncio.php?id=<?= (int)$idAnuncio ?>">Ver anuncio</a> |
                    <a href="modificarAnuncio.php?id=<?= (int)$idAnuncio ?>">Seguir modificando</a> |
                    <a href="misAnuncios.php">Volver a Mis anuncios</a>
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
