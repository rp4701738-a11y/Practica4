<?php
require_once "permitidos.php";
require_once "conexion.php";
require_once "selectPaises.php";
require_once "validacionUsuario.php";
require_once "gestionFotos.php";

protegerRuta();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    session_write_close();
    header("Location: misDatos.php");
    exit();
}

function e($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$errores = [];
$actualizacionCorrecta = false;
$datosActualizados = [];
$passwordModificada = false;
$nombrePaisMostrar = 'No especificado';
$estadoFotoMensaje = 'Sin cambios';
$rutaFotoFinal = null;
$rutaFotoAbsNueva = null;
$archivoNuevoSinGuardar = false;

// Detectar si se superó post_max_size (cuando PHP descarta $_POST y $_FILES)
if (
    empty($_POST) &&
    empty($_FILES) &&
    isset($_SERVER['CONTENT_LENGTH']) &&
    (int)$_SERVER['CONTENT_LENGTH'] > 0
) {
    $errores[] = "El tamaño total de los datos enviados (incluida la fotografía) supera el límite permitido por el servidor.";
} else {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = null;
    $stmt = null;

    try {
        $conn = OpenConnection();

        $idUsuarioActual = obtenerIdUsuarioSesion($conn);
        if ($idUsuarioActual <= 0) {
            $errores[] = "No se ha podido identificar tu cuenta de usuario.";
        } else {
            // Obtener países válidos para validar IdPais y mostrar el nombre luego
            $paises = obtenerPaises($conn);
            $idsPaisesValidos = [];
            $mapaPaises = [];
            foreach ($paises as $p) {
                $idP = (int)$p['IdPais'];
                $idsPaisesValidos[] = $idP;
                $mapaPaises[$idP] = (string)$p['NomPais'];
            }

            // Obtener registro actual del usuario (incluida la fotografía actual)
            $stmt = $conn->prepare(
                "SELECT IdUsuario, NomUsuario, Clave, Email, Sexo, FNacimiento, Ciudad, Pais, Foto
                 FROM Usuarios
                 WHERE IdUsuario = ?"
            );
            $stmt->bind_param("i", $idUsuarioActual);
            $stmt->execute();
            $res = $stmt->get_result();
            $usuarioBD = $res->fetch_assoc();
            $res->close();
            $stmt->close();
            $stmt = null;

            if (!$usuarioBD) {
                $errores[] = "No se ha encontrado el usuario en la base de datos.";
            } else {
                $fotoAnteriorBD = ($usuarioBD['Foto'] !== null && trim((string)$usuarioBD['Foto']) !== '')
                    ? trim((string)$usuarioBD['Foto'])
                    : null;

                // Validar datos recibidos usando el módulo compartido
                $validacion = validarDatosUsuario($_POST, $idsPaisesValidos, 'modificar');
                $errores = $validacion['errores'];
                $limpios = $validacion['limpios'];

                // Comprobar contraseña actual como medida de seguridad
                if ($limpios['currentPassword'] !== '') {
                    if (!verificarContrasenaActual($limpios['currentPassword'], (string)$usuarioBD['Clave'])) {
                        $errores[] = "La contraseña actual introducida es incorrecta.";
                    }
                }

                // Comprobar si el nuevo nombre de usuario ya está en uso por otro usuario
                if ($limpios['username'] !== '' && strcasecmp($limpios['username'], (string)$usuarioBD['NomUsuario']) !== 0) {
                    $stmt = $conn->prepare(
                        "SELECT IdUsuario FROM Usuarios WHERE NomUsuario = ? AND IdUsuario <> ?"
                    );
                    $stmt->bind_param("si", $limpios['username'], $idUsuarioActual);
                    $stmt->execute();
                    $resDup = $stmt->get_result();
                    if ($resDup->num_rows > 0) {
                        $errores[] = "El nombre de usuario elegido ya está siendo utilizado por otra cuenta.";
                    }
                    $resDup->close();
                    $stmt->close();
                    $stmt = null;
                }

                // Comprobar conflicto entre marcar eliminar foto y subir una nueva a la vez
                $archivoFoto = $_FILES['fotoFile'] ?? null;
                $quiereSubirNueva = hayArchivoSubido($archivoFoto);
                $quiereEliminar = isset($_POST['eliminarFoto']) && $_POST['eliminarFoto'] === '1';

                if ($quiereSubirNueva && $quiereEliminar) {
                    $errores[] = "No puedes marcar 'Eliminar foto de perfil' y subir una nueva fotografía al mismo tiempo. Elige solo una opción.";
                }

                // Determinar acción sobre la fotografía de perfil solo si los demás datos son válidos
                $rutaFotoFinal = $fotoAnteriorBD;
                $borrarFotoAnterior = false;

                if (empty($errores)) {
                    if ($quiereSubirNueva) {
                        $resultadoFoto = subirFotoPerfil($archivoFoto);
                        if (!$resultadoFoto['ok']) {
                            $errores[] = $resultadoFoto['error'];
                        } else {
                            $rutaFotoFinal = $resultadoFoto['ruta'];
                            $rutaFotoAbsNueva = $resultadoFoto['rutaAbs'];
                            $archivoNuevoSinGuardar = true;
                            $borrarFotoAnterior = ($fotoAnteriorBD !== null);
                            $estadoFotoMensaje = 'Actualizada correctamente con la nueva fotografía.';
                        }
                    } elseif ($quiereEliminar) {
                        $rutaFotoFinal = null;
                        $borrarFotoAnterior = ($fotoAnteriorBD !== null);
                        $estadoFotoMensaje = 'Eliminada correctamente (ahora se muestra el icono por defecto).';
                    } else {
                        $estadoFotoMensaje = 'Sin cambios (se conserva la fotografía actual).';
                    }
                }

                // Si no hay errores, ejecutar UPDATE con sentencia preparada
                if (empty($errores)) {
                    if ($limpios['password'] !== '') {
                        $claveFinal = password_hash($limpios['password'], PASSWORD_DEFAULT);
                        $passwordModificada = true;
                    } else {
                        $claveFinal = (string)$usuarioBD['Clave'];
                        $passwordModificada = false;
                    }

                    $sqlUpdate = "UPDATE Usuarios
                                  SET NomUsuario = ?,
                                      Clave = ?,
                                      Email = ?,
                                      Sexo = ?,
                                      FNacimiento = ?,
                                      Ciudad = ?,
                                      Pais = ?,
                                      Foto = ?
                                  WHERE IdUsuario = ?";

                    $stmt = $conn->prepare($sqlUpdate);
                    $stmt->bind_param(
                        "sssissisi",
                        $limpios['username'],
                        $claveFinal,
                        $limpios['email'],
                        $limpios['sexo'],
                        $limpios['fechaNacimiento'],
                        $limpios['ciudad'],
                        $limpios['pais'],
                        $rutaFotoFinal,
                        $idUsuarioActual
                    );
                    $stmt->execute();
                    $stmt->close();
                    $stmt = null;

                    // El UPDATE tuvo éxito: la nueva foto ya está registrada en BD
                    $archivoNuevoSinGuardar = false;

                    // Borrar físicamente la foto anterior si fue sustituida o eliminada
                    if ($borrarFotoAnterior && $fotoAnteriorBD !== null && $fotoAnteriorBD !== $rutaFotoFinal) {
                        eliminarFotoPerfilFisica($fotoAnteriorBD, $conn);
                    }

                    // Actualizar variables de sesión
                    $_SESSION["usuario"] = $limpios['username'];
                    $_SESSION["nombre"] = $limpios['username'];
                    $_SESSION["idUsuario"] = $idUsuarioActual;
                    $_SESSION["foto"] = $rutaFotoFinal;

                    // Nota sobre la cookie "Recuérdame": no se modifica la cookie, de modo que si el
                    // usuario cambió sus credenciales y accede más adelante, se le solicitarán las nuevas.

                    if ($limpios['pais'] !== null && isset($mapaPaises[$limpios['pais']])) {
                        $nombrePaisMostrar = $mapaPaises[$limpios['pais']];
                    }

                    $datosActualizados = $limpios;
                    $actualizacionCorrecta = true;
                }
            }
        }
    } catch (mysqli_sql_exception $e) {
        error_log("Error en respuestaMisDatos.php: " . $e->getMessage());
        $errores[] = "Se ha producido un error al actualizar los datos en la base de datos.";
    } finally {
        // Si se subió una nueva foto pero falló el UPDATE, borrarla para no dejar archivos huérfanos
        if ($archivoNuevoSinGuardar && $rutaFotoAbsNueva !== null && is_file($rutaFotoAbsNueva)) {
            if (!unlink($rutaFotoAbsNueva)) {
                error_log("No se pudo limpiar la nueva foto de perfil huérfana: " . basename($rutaFotoAbsNueva));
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

$rutaFotoMostrar = obtenerRutaFotoPerfilMostrar($rutaFotoFinal);
session_write_close();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Respuesta Mis datos</title>
    <link rel="stylesheet" href="style/signUp.css">
    <link rel="stylesheet" href="style/barraNav.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        #respuesta {
            position: static;
            left: auto;
            bottom: auto;
            margin: 40px auto;
            width: min(90%, 700px);
            box-sizing: border-box;
        }
        .preview-perfil {
            width: 130px;
            height: 130px;
            object-fit: cover;
            border-radius: 50%;
            border: 2px solid #4b5563;
            display: block;
            margin: 10px 0;
        }
    </style>
</head>
<body>
    <nav>
        <ul>
            <li><a href="index2.php" id="rgr"><span>Menú principal</span></a></li>
            <li><a href="busqueda.php" id="rgr"><span><i class="fa-solid fa-magnifying-glass"></i> Búsqueda</span></a></li>
            <li><a href="partePrivada.php" id="rgr"><span>Perfil (<?= obtenerSaludo() ?>)</span></a></li>
            <li><a href="partePrivada.php?salir=1" id="lgn"><span>Salir</span></a></li>
        </ul>
    </nav>

    <?php mostrarBarraEstilos(); ?>

    <section id="respuesta">
        <h1>Respuesta "Mis datos"</h1>

        <?php if (!empty($errores)): ?>
            <div style="border: 2px solid red; padding: 15px; background-color: #ffe6e6; margin-bottom: 15px; color: #000;">
                <h2 style="color: red; margin-top: 0;">No se han podido modificar tus datos</h2>
                <ul style="display: block; background: transparent; list-style: disc; padding-left: 20px;">
                    <?php foreach ($errores as $err): ?>
                        <li style="color: red; margin-bottom: 6px;"><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
                <p><a href="misDatos.php">Volver al formulario "Mis datos"</a></p>
            </div>
        <?php elseif ($actualizacionCorrecta): ?>
            <div style="border: 2px solid green; padding: 15px; background-color: #e6ffe6; margin-bottom: 15px; color: #000;">
                <h2 style="color: green; margin-top: 0;">Modificación realizada, tus datos son:</h2>

                <img
                    class="preview-perfil"
                    src="<?= e($rutaFotoMostrar) ?>"
                    alt="<?= $rutaFotoFinal !== null ? 'Foto de perfil de ' . e($datosActualizados['username']) : 'Icono de usuario por defecto' ?>"
                >

                <ul style="display: block; background: transparent; list-style: disc; padding-left: 20px; color: #000;">
                    <li><strong>Nombre de usuario:</strong> <?= e($datosActualizados['username']) ?></li>
                    <li><strong>Contraseña:</strong> <?= $passwordModificada ? 'Actualizada correctamente' : 'Sin cambios (se mantiene la contraseña actual)' ?></li>
                    <li><strong>Email:</strong> <?= e($datosActualizados['email']) ?></li>
                    <li><strong>Sexo:</strong> <?= e(obtenerEtiquetaSexo($datosActualizados['sexo'])) ?></li>
                    <li><strong>Fecha de nacimiento:</strong> <?= e($datosActualizados['fechaNacimiento']) ?></li>
                    <li><strong>Ciudad:</strong> <?= e($datosActualizados['ciudad'] ?? 'No especificada') ?></li>
                    <li><strong>País:</strong> <?= e($nombrePaisMostrar) ?></li>
                    <li><strong>Foto de perfil:</strong> <?= e($estadoFotoMensaje) ?></li>
                </ul>
                <p>
                    <a href="misDatos.php">Volver a Mis datos</a> |
                    <a href="partePrivada.php">Ir a mi perfil</a>
                </p>
            </div>
        <?php endif; ?>
    </section>

    <footer>
        <br><br>
        <hr size="1px" align="center" color="black">
        <p>&copy; 2026. Aviso de copyright: Contenido de uso libre.</p>
    </footer>
</body>
</html>
