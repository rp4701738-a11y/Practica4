
<?php
require_once "conexion.php";
require_once "permitidos.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function e($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$idRaw = $_GET["id"] ?? null;

$id = filter_var(
    $idRaw,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$anuncio = null;
$fotos = [];
$error = '';

if ($id === false || $id === null) {
    $error = "ID de anuncio no válido.";
} else {
    $conn = null;
    $stmt = null;
    $stmtFotos = null;

    try {
        $conn = OpenConnection();

        // Obtener información pública del anuncio.
        $sql = "SELECT
                    A.IdAnuncio,
                    A.Titulo,
                    A.FPrincipal,
                    A.Alternativo,
                    A.Precio,
                    A.Ciudad,
                    P.NomPais AS Pais
                FROM Anuncios A
                LEFT JOIN Paises P
                    ON A.Pais = P.IdPais
                WHERE A.IdAnuncio = ?";

        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);
        $stmt->execute();

        $resultado = $stmt->get_result();
        $anuncio = $resultado->fetch_assoc();

        $resultado->close();
        $stmt->close();
        $stmt = null;

        if (!$anuncio) {
            $error = "El anuncio no existe.";
        } else {
            // Obtener fotografías adicionales.
            $sqlFotos = "SELECT
                            IdFoto,
                            Titulo,
                            Foto,
                            Alternativo
                         FROM Fotos
                         WHERE Anuncio = ?
                         ORDER BY IdFoto ASC";

            $stmtFotos = $conn->prepare($sqlFotos);
            $stmtFotos->bind_param("i", $id);
            $stmtFotos->execute();

            $resultadoFotos = $stmtFotos->get_result();

            while ($foto = $resultadoFotos->fetch_assoc()) {
                $fotos[] = $foto;
            }

            $resultadoFotos->close();
        }

    } catch (mysqli_sql_exception $e) {
        error_log("Error en verFotos.php: " . $e->getMessage());
        $error = "Se ha producido un error al consultar las fotografías.";

    } finally {
        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }

        if ($stmtFotos instanceof mysqli_stmt) {
            $stmtFotos->close();
        }

        if ($conn instanceof mysqli) {
            $conn->close();
        }
    }
}

$totalFotos = count($fotos);

if ($anuncio && !empty($anuncio["FPrincipal"])) {
    $totalFotos++;
}
?>

<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Fotografías del anuncio</title>

    <link rel="stylesheet" href="style/partePrivada.css">
    <link rel="stylesheet" href="style/barraNav.css">

    <style>
        .galeria {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 20px;
            margin: 20px 0;
        }

        .foto {
            width: 250px;
            text-align: center;
        }

        .foto img {
            width: 100%;
            height: 200px;
            object-fit: cover;
            border-radius: 8px;
        }
    </style>
</head>

<body>

    <!-- Navegación pública -->
    <nav>

        <ul>

            <li>
                <a href="index2.php" id="rgr">
                    <span>Menú principal</span>
                </a>
            </li>

            <li>
                <a href="partePrivada.php" id="rgr">
                    <span>Perfil (<?= e(obtenerSaludo()) ?>)</span>
                </a>
            </li>

            <li>
                <a href="anadirFoto.php?salir=1" id="lgn">
                    <span>Salir</span>
                </a>
            </li>

        </ul>

    </nav>

    <?php if (!empty($error)): ?>

        <h1>Fotografías del anuncio</h1>

        <p><?= e($error) ?></p>

        <p>
            <a href="index.php">Volver al menú principal</a>
        </p>

    <?php elseif ($anuncio): ?>

        <h1>
            <?= e($anuncio["Titulo"]) ?>
        </h1>

        <h2>Información del anuncio</h2>

        <p>
            <strong>Ciudad:</strong>
            <?= e($anuncio["Ciudad"] ?? "") ?>
        </p>

        <p>
            <strong>País:</strong>
            <?= e($anuncio["Pais"] ?? "") ?>
        </p>

        <p>
            <strong>Precio:</strong>
            <?= e($anuncio["Precio"] ?? "") ?> €
        </p>

        <hr>

        <h2>Fotografías del anuncio</h2>

        <p>
            <strong>
                Número total de fotografías: <?= $totalFotos ?>
            </strong>
        </p>

        <div class="galeria">

            <!-- Fotografía principal -->
            <?php if (!empty($anuncio["FPrincipal"])): ?>

                <div class="foto">

                    <img
                        src="<?= e($anuncio["FPrincipal"]) ?>"
                        alt="<?= e($anuncio["Alternativo"] ?? "Fotografía principal") ?>">

                    <p>
                        <strong>Fotografía principal</strong>
                    </p>

                </div>

            <?php endif; ?>

            <!-- Fotografías adicionales -->
            <?php foreach ($fotos as $foto): ?>

                <div class="foto">

                    <img
                        src="<?= e($foto["Foto"]) ?>"
                        alt="<?= e($foto["Alternativo"] ?? "") ?>">

                    <p>
                        <?= e($foto["Titulo"] ?? "") ?>
                    </p>

                </div>

            <?php endforeach; ?>

            <?php if ($totalFotos === 0): ?>

                <p>Este anuncio no tiene fotografías.</p>

            <?php endif; ?>

        </div>

        <p>
            <a href="verAnuncio.php?id=<?= (int)$anuncio["IdAnuncio"] ?>">
                Volver al anuncio
            </a>
        </p>

    <?php endif; ?>

</body>
</html>
