
<?php

require_once "permitidos.php";
require_once "conexion.php";

protegerRuta();

$usuarioActual = $_SESSION["idUsuario"] ?? null;

// Comprobar que el usuario está identificado.
if ($usuarioActual === null ||
    !filter_var($usuarioActual, FILTER_VALIDATE_INT)) {
    die("Error: usuario no identificado.");
}

// Comprobar que los datos llegan mediante POST.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    die("Acceso no permitido.");
}

// Recoger los datos del formulario.
$nombre = trim($_POST["nombre"] ?? "");
$email = trim($_POST["email"] ?? "");
$telefono = trim($_POST["telefono"] ?? "");

$resumen = trim($_POST["textarea1"] ?? "");

$calle = trim($_POST["calle"] ?? "");
$numero = trim($_POST["numero"] ?? "");
$piso = trim($_POST["piso"] ?? "");
$puerta = trim($_POST["puerta"] ?? "");
$codigoPostal = trim($_POST["codigo_postal"] ?? "");
$localidad = trim($_POST["localidad"] ?? "");
$provincia = trim($_POST["provincia"] ?? "");
$pais = trim($_POST["pais"] ?? "");

$colorPortada = $_POST["color_portada"] ?? "#000000";

$copias = filter_var(
    $_POST["copias"] ?? null,
    FILTER_VALIDATE_INT
);

$paginas = filter_var(
    $_POST["paginas"] ?? null,
    FILTER_VALIDATE_INT
);

$resolucion = filter_var(
    $_POST["resolucion"] ?? null,
    FILTER_VALIDATE_INT
);

$anuncio = filter_var(
    $_POST["anuncio"] ?? null,
    FILTER_VALIDATE_INT
);

$fecha = $_POST["fecha"] ?? "";

$tipoImpresion = $_POST["color"] ?? "";

$precioAnuncio = isset($_POST["precio_anuncio"]) ? 1 : 0;

// Validar los datos principales.
if (
    $nombre === "" ||
    !filter_var($email, FILTER_VALIDATE_EMAIL) ||
    strlen($email) > 254 ||
    strlen($nombre) > 200 ||
    strlen($telefono) > 20 ||
    strlen($resumen) > 4000 ||
    $calle === "" ||
    $numero === "" ||
    $piso === "" ||
    $puerta === "" ||
    $codigoPostal === "" ||
    $localidad === "" ||
    $provincia === "" ||
    $pais === ""
) {
    die("Error: comprueba los datos introducidos.");
}

// Validar cantidades.
if (
    $copias === false || $copias < 1 || $copias > 99 ||
    $paginas === false || $paginas < 1 || $paginas > 17 ||
    $resolucion === false ||
    $resolucion < 150 ||
    $resolucion > 900 ||
    $resolucion % 150 !== 0 ||
    $anuncio === false || $anuncio <= 0
) {
    die("Error: los valores numéricos no son válidos.");
}

// Validar el tipo de impresión.
if (
    $tipoImpresion !== "A color" &&
    $tipoImpresion !== "Blanco y negro"
) {
    die("Error: selecciona un tipo de impresión válido.");
}

// Validar el color de portada.
if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $colorPortada)) {
    die("Error: el color de portada no es válido.");
}

// Validar la fecha.
if ($fecha !== "") {

    $fechaObjeto = DateTime::createFromFormat('!Y-m-d', $fecha);

    if (
        !$fechaObjeto ||
        $fechaObjeto->format('Y-m-d') !== $fecha
    ) {
        die("Error: la fecha no es válida.");
    }

} else {
    $fecha = null;
}

// Crear la dirección completa.
$direccion = $calle . ", número " . $numero .
             ", piso " . $piso .
             ", puerta " . $puerta .
             ", " . $codigoPostal .
             ", " . $localidad .
             ", " . $provincia .
             ", " . $pais;

// Obtener la conexión.
$conn = OpenConnection();

// Comprobar que el anuncio pertenece al usuario conectado.
$sqlComprobar = "SELECT IdAnuncio
                 FROM Anuncios
                 WHERE IdAnuncio = ?
                 AND Usuario = ?";

$stmtComprobar = mysqli_prepare($conn, $sqlComprobar);

if (!$stmtComprobar) {
    die("Error al preparar la comprobación.");
}

mysqli_stmt_bind_param(
    $stmtComprobar,
    "ii",
    $anuncio,
    $usuarioActual
);

mysqli_stmt_execute($stmtComprobar);

$resultado = mysqli_stmt_get_result($stmtComprobar);

if (mysqli_num_rows($resultado) === 0) {

    mysqli_stmt_close($stmtComprobar);
    mysqli_close($conn);

    die("Error: el anuncio seleccionado no pertenece a tu usuario.");
}

mysqli_stmt_close($stmtComprobar);

// ============================================
// CALCULAR EL COSTE DEL FOLLETO
// ============================================

// Cada página tiene 3 fotografías.
$fotos = $paginas * 3;

// Precio de las fotografías.
$costeFotos = $fotos * 0.04;

// Precio de la impresión.
if ($tipoImpresion === "A color") {
    $costeImpresion = 0.20;
    $iColor = 1;
} else {
    $costeImpresion = 0.10;
    $iColor = 0;
}

// Precio de las páginas.
$costePaginas = $paginas * 0.20;

// Precio de la resolución.
// Se aplican 0,02 € por cada tramo de 150 DPI.
$costeResolucion = ($resolucion / 150) * 0.02;

// Calcular el coste total teniendo en cuenta las copias.
$costeUnitario = $costeFotos +
                 $costeImpresion +
                 $costePaginas +
                 $costeResolucion;

$costeTotal = round($costeUnitario * $copias, 2);

// ============================================
// INSERTAR LA SOLICITUD EN LA BASE DE DATOS
// ============================================

$sql = "INSERT INTO Solicitudes
        (
            Anuncio,
            Texto,
            Nombre,
            Email,
            Direccion,
            Telefono,
            Color,
            Copias,
            Resolucion,
            Fecha,
            IColor,
            IPrecio,
            Coste
        )
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt = mysqli_prepare($conn, $sql);

if (!$stmt) {
    die("Error al preparar la inserción: " . mysqli_error($conn));
}

mysqli_stmt_bind_param(
    $stmt,
    "issssssiisiid",
    $anuncio,
    $resumen,
    $nombre,
    $email,
    $direccion,
    $telefono,
    $colorPortada,
    $copias,
    $resolucion,
    $fecha,
    $iColor,
    $precioAnuncio,
    $costeTotal
);

// Ejecutar la inserción.
if (mysqli_stmt_execute($stmt)) {

    $idSolicitud = mysqli_insert_id($conn);

    mysqli_stmt_close($stmt);
    mysqli_close($conn);

} else {

    $error = mysqli_stmt_error($stmt);

    mysqli_stmt_close($stmt);
    mysqli_close($conn);

    die("Error al registrar la solicitud: " . htmlspecialchars($error));
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Resultado de la solicitud</title>

    <link rel="stylesheet" href="style/barraNav.css">
    <link rel="stylesheet" href="style/titulos.css">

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
                <a href="busqueda.php" id="rgr">
                    <span>Búsqueda</span>
                </a>
            </li>

            <li>
                <a href="partePrivada.php" id="rgr">
                    <span>Perfil</span>
                </a>
            </li>

            <li>
                <a href="pedirfolleto.php?salir=1" id="lgn">
                    <span>Salir</span>
                </a>
            </li>

        </ul>
    </nav>

    <h2>Solicitud de folleto registrada</h2>

    <hr>

    <h3>¡Tu solicitud se ha enviado correctamente!</h3>

    <p>
        Número de solicitud:
        <strong><?= (int)$idSolicitud ?></strong>
    </p>

    <h3>Resumen del pedido</h3>

    <table border="1" cellpadding="8">

        <tr>
            <td>Nombre</td>
            <td><?= htmlspecialchars($nombre) ?></td>
        </tr>

        <tr>
            <td>Email</td>
            <td><?= htmlspecialchars($email) ?></td>
        </tr>

        <tr>
            <td>Número de páginas</td>
            <td><?= (int)$paginas ?></td>
        </tr>

        <tr>
            <td>Número de fotografías</td>
            <td><?= (int)$fotos ?></td>
        </tr>

        <tr>
            <td>Número de copias</td>
            <td><?= (int)$copias ?></td>
        </tr>

        <tr>
            <td>Tipo de impresión</td>
            <td><?= htmlspecialchars($tipoImpresion) ?></td>
        </tr>

        <tr>
            <td>Resolución</td>
            <td><?= (int)$resolucion ?> DPI</td>
        </tr>

        <tr>
            <td>Coste de las fotografías</td>
            <td><?= number_format($costeFotos, 2, ',', '.') ?> €</td>
        </tr>

        <tr>
            <td>Coste de impresión</td>
            <td><?= number_format($costeImpresion, 2, ',', '.') ?> €</td>
        </tr>

        <tr>
            <td>Coste de las páginas</td>
            <td><?= number_format($costePaginas, 2, ',', '.') ?> €</td>
        </tr>

        <tr>
            <td>Coste de resolución</td>
            <td><?= number_format($costeResolucion, 2, ',', '.') ?> €</td>
        </tr>

        <tr>
            <td>Precio por folleto</td>
            <td>
                <?= number_format($costeUnitario, 2, ',', '.') ?> €
            </td>
        </tr>

        <tr>
            <td><strong>Coste total</strong></td>
            <td>
                <strong>
                    <?= number_format($costeTotal, 2, ',', '.') ?> €
                </strong>
            </td>
        </tr>

    </table>

    <br>

    <a href="pedirfolleto.php">
        Volver a solicitar otro folleto
    </a>

    <br><br>

    <a href="partePrivada.php">
        Volver al perfil
    </a>

    <footer>

        <br><br>

        <hr>

        <p>
            &copy; 2026. Aviso de copyright: Contenido de uso libre.
        </p>

    </footer>

</body>
</html>
