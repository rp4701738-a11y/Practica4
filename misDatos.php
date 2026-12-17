<?php
require_once "permitidos.php";
require_once "conexion.php";
require_once "selectPaises.php";
require_once "validacionUsuario.php";
require_once "gestionFotos.php";

protegerRuta();

$paises = [];
$datosFormulario = [
    'username'        => '',
    'email'           => '',
    'sexo'            => '',
    'fechaNacimiento' => '',
    'ciudad'          => '',
    'pais'            => '',
    'fotoActual'      => ''
];
$errorBD = "";

$mapaSexo = obtenerMapaSexo();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = null;
$stmt = null;

try {
    $conn = OpenConnection();
    $paises = obtenerPaises($conn);

    $idUsuarioActual = obtenerIdUsuarioSesion($conn);
    if ($idUsuarioActual <= 0) {
        $errorBD = "No se ha podido identificar al usuario actual.";
    } else {
        $stmt = $conn->prepare(
            "SELECT IdUsuario, NomUsuario, Email, Sexo, FNacimiento, Ciudad, Pais, Foto
             FROM Usuarios
             WHERE IdUsuario = ?"
        );
        $stmt->bind_param("i", $idUsuarioActual);
        $stmt->execute();
        $res = $stmt->get_result();

        if ($usuario = $res->fetch_assoc()) {
            $datosFormulario['username']        = (string)$usuario['NomUsuario'];
            $datosFormulario['email']           = (string)$usuario['Email'];
            $datosFormulario['sexo']            = ($usuario['Sexo'] !== null && isset($mapaSexo[(int)$usuario['Sexo']]))
                ? $mapaSexo[(int)$usuario['Sexo']]
                : '';
            $datosFormulario['fechaNacimiento'] = (string)($usuario['FNacimiento'] ?? '');
            $datosFormulario['ciudad']          = (string)($usuario['Ciudad'] ?? '');
            $datosFormulario['pais']            = (string)($usuario['Pais'] ?? '');
            $datosFormulario['fotoActual']      = (string)($usuario['Foto'] ?? '');
        } else {
            $errorBD = "No se han encontrado los datos del usuario actual.";
        }
        $res->close();
    }
} catch (mysqli_sql_exception $e) {
    error_log("Error en misDatos.php: " . $e->getMessage());
    $errorBD = "Error al recuperar tus datos desde la base de datos.";
} finally {
    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
    if ($conn instanceof mysqli) {
        $conn->close();
    }
}

$tieneFotoPersonalizada = tieneFotoPerfilPersonalizada($datosFormulario['fotoActual']);
$rutaFotoMostrar = obtenerRutaFotoPerfilMostrar($datosFormulario['fotoActual']);

$actionFormulario = "respuestaMisDatos.php";
$textoBoton = "Guardar cambios";
$modoFormulario = "modificar";

session_write_close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mis datos</title>
    <link rel="stylesheet" href="style/signUp.css">
    <link rel="stylesheet" href="style/barraNav.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .error-msg { color: red; font-size: 0.9em; display: none; margin-left: 10px; }
        .input-error { border: 2px solid red; background-color: #ffe6e6; }
        #signIn {
            position: static;
            left: auto;
            bottom: auto;
            transform: none;
            margin: 30px auto;
            width: min(92%, 720px);
            padding: 20px;
            box-sizing: border-box;
        }
        #signIn input[type="text"],
        #signIn input[type="password"],
        #signIn select {
            max-width: 100%;
        }
        @media all and (width < 1078px) {
            #signIn {
                transform: none;
                left: auto;
            }
        }
        .preview-perfil {
            width: 130px;
            height: 130px;
            object-fit: cover;
            border-radius: 50%;
            border: 2px solid #4b5563;
            margin-top: 6px;
        }
    </style>
</head>
<body>
    <h3 id="url-impresion">URL: https://buscasa.gt.tc/misDatos.php</h3>
    <nav>
        <ul>
            <li><a href="index2.php" id="rgr"><span>Menú principal</span></a></li>
            <li><a href="busqueda.php" id="rgr"><span><i class="fa-solid fa-magnifying-glass"></i> Búsqueda</span></a></li>
            <li><a href="partePrivada.php" id="rgr"><span>Perfil (<?= obtenerSaludo() ?>)</span></a></li>
            <li><a href="misDatos.php?salir=1" id="lgn"><span>Salir</span></a></li>
        </ul>
    </nav>

    <?php mostrarBarraEstilos(); ?>

    <input type="checkbox" id="print-toggle" style="display: none;">
    <label for="print-toggle" style="display: block; margin-bottom: 10px; color: black; cursor: pointer; clear: both;">
        <u>Cambiar vista normal/impresión</u>
    </label>

    <section id="signIn">
        <h1>Mis datos:</h1>

        <?php if ($errorBD !== ""): ?>
            <p style="color: red; font-weight: bold;"><?= htmlspecialchars($errorBD, ENT_QUOTES, 'UTF-8') ?></p>
        <?php else: ?>
            <p>
                <strong><?= $tieneFotoPersonalizada ? 'Foto de perfil actual:' : 'Foto de perfil (icono por defecto):' ?></strong><br>
                <img class="preview-perfil"
                     src="<?= htmlspecialchars($rutaFotoMostrar, ENT_QUOTES, 'UTF-8') ?>"
                     alt="<?= $tieneFotoPersonalizada ? 'Foto de perfil de ' . htmlspecialchars($datosFormulario['username'], ENT_QUOTES, 'UTF-8') : 'Icono de usuario por defecto' ?>">
            </p>

            <?php include "formUsuario.php"; ?>
        <?php endif; ?>

        <p><a href="partePrivada.php">Volver a mi perfil</a></p>
    </section>

    <footer>
        <br><br>
        <hr size="1px" align="center" color="black">
        <p>&copy; 2026. Aviso de copyright: Contenido de uso libre.</p>
    </footer>
</body>
</html>
