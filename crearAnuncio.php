
<?php

require_once "permitidos.php";
protegerRuta();

// ==========================================
// CONEXIÓN A LA BASE DE DATOS
// ==========================================

function OpenConnection()
{
    $conn = new mysqli("localhost", "wwwdata", "abc", "pibd");

    if ($conn->connect_error) {
        die("Error de conexión: " . $conn->connect_error);
    }

    $conn->set_charset("utf8mb4");

    return $conn;
}

$conn = OpenConnection();

// ==========================================
// IDENTIFICAR AL USUARIO CONECTADO
// ==========================================

$idUsuario = null;

if (isset($_SESSION["usuario"])) {

    $usuarioSesion = $_SESSION["usuario"];

    $stmtUsuario = $conn->prepare(
        "SELECT IdUsuario FROM Usuarios WHERE NomUsuario = ?"
    );

    $stmtUsuario->bind_param("s", $usuarioSesion);
    $stmtUsuario->execute();
    $stmtUsuario->bind_result($idEncontrado);

    if ($stmtUsuario->fetch()) {
        $idUsuario = (int)$idEncontrado;
    }

    $stmtUsuario->close();
}

// ==========================================
// VARIABLES DEL FORMULARIO
// ==========================================

$mensaje = "";

$tipoAnuncio = 0;
$tipoVivienda = 0;
$titulo = "";
$precio = "";
$descripcion = "";
$caracteristicas = "";
$ciudad = "";
$pais = 0;
$alternativo = "";

// ==========================================
// PROCESAR FORMULARIO
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Recuperar datos introducidos

    $tipoAnuncio = (int)($_POST["tipoAnuncio"] ?? 0);
    $tipoVivienda = (int)($_POST["tipoVivienda"] ?? 0);

    $titulo = trim($_POST["titulo"] ?? "");
    $precio = trim($_POST["precio"] ?? "");

    $descripcion = trim($_POST["descripcion"] ?? "");
    $caracteristicas = trim($_POST["caracteristicas"] ?? "");

    $ciudad = trim($_POST["ciudad"] ?? "");
    $pais = (int)($_POST["pais"] ?? 0);

    $alternativo = trim($_POST["alternativo"] ?? "");

    // ==========================================
    // VALIDACIONES
    // ==========================================

    if (!$idUsuario) {

        $mensaje = "No se ha podido identificar al usuario conectado.";

    } elseif (
        $tipoAnuncio <= 0 ||
        $tipoVivienda <= 0 ||
        $pais <= 0 ||
        $titulo === "" ||
        $alternativo === "" ||
        mb_strlen($alternativo) < 10
    ) {

        $mensaje = "Comprueba los campos obligatorios y el texto alternativo.";

    } elseif (
        $precio === "" ||
        !is_numeric($precio) ||
        !is_finite((float)$precio) ||
        (float)$precio < 0 ||
        (float)$precio > 9999999999.99
    ) {

        $mensaje = "Introduce un precio válido.";

    } else {

        $transaccionIniciada = false;

        try {

            // ==========================================
            // COMPROBAR REGISTROS RELACIONADOS
            // ==========================================

            $comprobar = $conn->prepare("
                SELECT
                    (SELECT COUNT(*) FROM TiposAnuncios WHERE IdTAnuncio = ?),
                    (SELECT COUNT(*) FROM TiposViviendas WHERE IdTVivienda = ?),
                    (SELECT COUNT(*) FROM Paises WHERE IdPais = ?),
                    (SELECT COUNT(*) FROM Usuarios WHERE IdUsuario = ?)
            ");

            $comprobar->bind_param(
                "iiii",
                $tipoAnuncio,
                $tipoVivienda,
                $pais,
                $idUsuario
            );

            $comprobar->execute();

            $comprobar->bind_result(
                $existeTipo,
                $existeVivienda,
                $existePais,
                $existeUsuario
            );

            $comprobar->fetch();
            $comprobar->close();

            if (
                !$existeTipo ||
                !$existeVivienda ||
                !$existePais ||
                !$existeUsuario
            ) {
                throw new Exception(
                    "Alguno de los datos seleccionados no existe."
                );
            }

            // ==========================================
            // PREPARAR TEXTO DEL ANUNCIO
            // ==========================================

            $texto = $descripcion;

            if ($caracteristicas !== "") {

                $texto .= "\n\nCaracterísticas: " . $caracteristicas;

            }

            // ==========================================
            // INICIAR TRANSACCIÓN
            // ==========================================

            $conn->begin_transaction();

            $transaccionIniciada = true;

            // ==========================================
            // INSERTAR ANUNCIO
            // ==========================================

            $sql = "
                INSERT INTO Anuncios
                (
                    TAnuncio,
                    TVivienda,
                    FPrincipal,
                    Alternativo,
                    Titulo,
                    Precio,
                    Texto,
                    Ciudad,
                    Pais,
                    Usuario
                )
                VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?)
            ";

            $stmt = $conn->prepare($sql);

            $precio = (float)$precio;

            $stmt->bind_param(
                "iissdssii",
                $tipoAnuncio,
                $tipoVivienda,
                $alternativo,
                $titulo,
                $precio,
                $texto,
                $ciudad,
                $pais,
                $idUsuario
            );

            if (!$stmt->execute()) {

                throw new Exception(
                    "No se pudo insertar el anuncio."
                );

            }

            // ==========================================
            // OBTENER IDENTIFICADOR DEL ANUNCIO
            // ==========================================

            $idAnuncio = $conn->insert_id;

            $stmt->close();

            // ==========================================
            // CONFIRMAR TRANSACCIÓN
            // ==========================================

            $conn->commit();

            $transaccionIniciada = false;

            // ==========================================
            // REDIRIGIR A LA SIGUIENTE PÁGINA
            // ==========================================

            header("Location: res.php?id=" . $idAnuncio);

            exit;

        } catch (Throwable $e) {

            if ($transaccionIniciada) {
                $conn->rollback();
            }

            $mensaje = "Error al publicar el anuncio: " . $e->getMessage();

        }
    }
}

// ==========================================
// CONSULTAS PARA LOS DESPLEGABLES
// ==========================================

$resultado = $conn->query(
    "SELECT * FROM Paises ORDER BY NomPais"
);

$resultado1 = $conn->query(
    "SELECT * FROM TiposViviendas ORDER BY NomTVivienda"
);

$resultado2 = $conn->query(
    "SELECT * FROM TiposAnuncios ORDER BY NomTAnuncio"
);

if (!$resultado || !$resultado1 || !$resultado2) {

    die("Error al cargar los datos: " . $conn->error);

}

?>

<!DOCTYPE html>
<html lang="es">
<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Crear anuncio</title>

    <link rel="stylesheet" href="style/barraNav.css">

</head>

<body>

    <!-- ======================================
         BARRA DE NAVEGACIÓN
    ======================================= -->

    <nav>

        <ul>

            <li>
                <a href="partePrivada.php" id="rgr">

                    <span>
                        Perfil (<?= htmlspecialchars(obtenerSaludo()) ?>)
                    </span>

                </a>
            </li>

            <li>
                <a href="crearAnuncio.php?salir=1" id="lgn">

                    <span>Salir</span>

                </a>
            </li>

        </ul>

    </nav>

    <?php mostrarBarraEstilos(); ?>

    <!-- ======================================
         FORMULARIO
    ======================================= -->

    <h2>Crear anuncio</h2>

    <?php if ($mensaje !== "") { ?>

        <p style="color: red;">

            <?= htmlspecialchars($mensaje) ?>

        </p>

    <?php } ?>

    <form action="crearAnuncio.php" method="POST">

        <!-- TIPO DE ANUNCIO -->

        <label>

            Tipo de anuncio:

            <select name="tipoAnuncio" required>

                <option value="">
                    Selecciona un tipo de anuncio
                </option>

                <?php while ($valores2 = $resultado2->fetch_assoc()) { ?>

                    <option
                        value="<?= (int)$valores2['IdTAnuncio'] ?>"
                        <?= $tipoAnuncio == $valores2['IdTAnuncio'] ? 'selected' : '' ?>
                    >

                        <?= htmlspecialchars($valores2['NomTAnuncio']) ?>

                    </option>

                <?php } ?>

            </select>
            <span class="asterisco">*</span>

        </label>

        <br><br>

        <!-- TIPO DE VIVIENDA -->

        <label>

            Tipo de vivienda:

            <select name="tipoVivienda" required>

                <option value="">
                    Selecciona un tipo de vivienda
                </option>

                <?php while ($valores1 = $resultado1->fetch_assoc()) { ?>

                    <option
                        value="<?= (int)$valores1['IdTVivienda'] ?>"
                        <?= $tipoVivienda == $valores1['IdTVivienda'] ? 'selected' : '' ?>
                    >

                        <?= htmlspecialchars($valores1['NomTVivienda']) ?>

                    </option>

                <?php } ?>

            </select>
            <span class="asterisco">*</span>
        </label>

        <br><br>

        <!-- TÍTULO -->

        <label>

            Título:

            <input
                type="text"
                name="titulo"
                maxlength="255"
                value="<?= htmlspecialchars($titulo) ?>"
                required
            >
            <span class="asterisco">*</span>
        </label>

        <br><br>

        <!-- PRECIO -->

        <label>

            Precio:

            <input
                type="number"
                name="precio"
                step="0.01"
                min="0"
                value="<?= htmlspecialchars((string)$precio) ?>"
                required
            >
            <span class="asterisco">*</span>
        </label>

        <br><br>

        <!-- DESCRIPCIÓN -->

        <label>

            Descripción:

            <textarea name="descripcion"><?= htmlspecialchars($descripcion) ?></textarea>

        </label>

        <br><br>

        <!-- CIUDAD -->

        <label>

            Ciudad:

            <input
                type="text"
                name="ciudad"
                maxlength="150"
                value="<?= htmlspecialchars($ciudad) ?>"
            >

        </label>

        <br><br>

        <!-- PAÍS -->

        <label>

            País:

            <select name="pais" required>

                <option value="">
                    Selecciona un país
                </option>

                <?php while ($valores = $resultado->fetch_assoc()) { ?>

                    <option
                        value="<?= (int)$valores['IdPais'] ?>"
                        <?= $pais == $valores['IdPais'] ? 'selected' : '' ?>
                    >

                        <?= htmlspecialchars($valores['NomPais']) ?>

                    </option>

                <?php } ?>

            </select>
            <span class="asterisco">*</span>
        </label>

        <br><br>

        <!-- CARACTERÍSTICAS -->

        <label>

            Características:

            <input
                type="text"
                name="caracteristicas"
                value="<?= htmlspecialchars($caracteristicas) ?>"
            >

        </label>

        <br><br>

        <!-- TEXTO ALTERNATIVO -->

        <label>

            Texto alternativo:

            <input
                type="text"
                name="alternativo"
                maxlength="255"
                minlength="10"
                value="<?= htmlspecialchars($alternativo) ?>"
                required
            >
            <span class="asterisco">*</span>
        </label>

        <br><br>

        <!-- PUBLICAR -->

        <button type="submit">

            Publicar anuncio

        </button>

    </form>

</body>

</html>

<?php

// ==========================================
// LIBERAR RECURSOS
// ==========================================

$resultado->free();
$resultado1->free();
$resultado2->free();

$conn->close();

?>
