<?php
require_once "permitidos.php";
require_once "conexion.php";
require_once "validacionUsuario.php";
require_once "gestionFotos.php";

// Comprobar que se accede mediante POST.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: signUp.php");
    exit();
}

function e($valor): string
{
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

$errores = [];
$registroCorrecto = false;
$username = '';
$email = '';
$sexoCodigo = null;
$fechaNacimiento = '';
$ciudad = '';
$nombrePaisMostrar = 'No especificado';
$fotoSubida = false;
$rutaFotoBD = null;
$rutaFotoAbsNueva = null;

// Detectar si se superó post_max_size (cuando PHP descarta $_POST y $_FILES)
if (
    empty($_POST) &&
    empty($_FILES) &&
    isset($_SERVER['CONTENT_LENGTH']) &&
    (int)$_SERVER['CONTENT_LENGTH'] > 0
) {
    $errores[] = "El tamaño total de los datos enviados (incluida la fotografía) supera el límite permitido por el servidor.";
} else {
    // =====================================================
    // RECIBIR LOS DATOS DEL FORMULARIO
    // =====================================================
    $username = trim((string)($_POST["username"] ?? ""));
    $password = (string)($_POST["password"] ?? "");
    $repeatPassword = (string)($_POST["repeatPassword"] ?? "");
    $email = trim((string)($_POST["email"] ?? ""));
    $sexoRaw = trim((string)($_POST["sexo"] ?? ""));
    $fechaNacimiento = trim((string)($_POST["fechaNacimiento"] ?? ""));
    $ciudad = trim((string)($_POST["ciudad"] ?? ""));
    $pais = trim((string)($_POST["pais"] ?? ""));

    // =====================================================
    // VALIDAR LOS DATOS (reutilizando validacionUsuario.php)
    // =====================================================

    // Nombre de usuario.
    if ($username === "") {
        $errores[] = "El nombre de usuario es obligatorio.";
    } else if (strlen($username) < 3 || strlen($username) > 15) {
        $errores[] = "El nombre de usuario debe tener entre 3 y 15 caracteres.";
    } else if (!preg_match('/^[A-Za-z][A-Za-z0-9]{2,14}$/', $username)) {
        $errores[] = "El nombre de usuario debe comenzar por una letra inglesa y solo puede contener letras inglesas y números.";
    }

    // Contraseña.
    if ($password === "") {
        $errores[] = "La contraseña es obligatoria.";
    } else {
        $errores = array_merge($errores, validarFormatoContrasena($password));
    }

    // Repetir contraseña.
    if ($repeatPassword === "") {
        $errores[] = "Debe repetir la contraseña.";
    } else if ($password !== "" && $password !== $repeatPassword) {
        $errores[] = "Las contraseñas no coinciden.";
    }

    // Email.
    $errorEmail = validarEmailEstandar($email);
    if ($errorEmail !== null) {
        $errores[] = $errorEmail;
    }

    // Sexo (acepta tanto 'Hombre'/'Mujer'/'Otro' de formUsuario.php como códigos 0/1/2).
    $sexoCodigo = normalizarSexo($sexoRaw);
    if ($sexoCodigo === null) {
        $errores[] = "Debes seleccionar un valor válido para el campo Sexo.";
    }

    // Fecha de nacimiento.
    $errorFecha = validarFechaNacimientoMayorEdad($fechaNacimiento);
    if ($errorFecha !== null) {
        $errores[] = $errorFecha;
    }

    // Ciudad (opcional, máx. 150 caracteres según BD).
    if ($ciudad !== "" && mb_strlen($ciudad, 'UTF-8') > 150) {
        $errores[] = "La ciudad no puede superar los 150 caracteres.";
    }

    // País.
    $idPais = false;
    if ($pais === "") {
        $errores[] = "El país es obligatorio.";
    } else {
        $idPais = filter_var($pais, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1]
        ]);
        if ($idPais === false) {
            $errores[] = "El país seleccionado no es válido.";
        }
    }

    // =====================================================
    // VALIDAR EN BD, SUBIR FOTO E INSERTAR USUARIO
    // =====================================================
    if (empty($errores)) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $conn = null;
        $archivoMovidoSinInsertar = false;

        try {
            $conn = OpenConnection();

            // Comprobar si el nombre de usuario ya existe.
            $consulta = $conn->prepare("SELECT IdUsuario FROM Usuarios WHERE NomUsuario = ?");
            $consulta->bind_param("s", $username);
            $consulta->execute();
            $consulta->store_result();
            if ($consulta->num_rows > 0) {
                $errores[] = "El nombre de usuario ya está registrado.";
            }
            $consulta->close();

            // Comprobar si el email ya existe.
            if (empty($errores)) {
                $consulta = $conn->prepare("SELECT IdUsuario FROM Usuarios WHERE Email = ?");
                $consulta->bind_param("s", $email);
                $consulta->execute();
                $consulta->store_result();
                if ($consulta->num_rows > 0) {
                    $errores[] = "El email ya está registrado.";
                }
                $consulta->close();
            }

            // Comprobar que el país seleccionado existe y recuperar su nombre.
            if (empty($errores)) {
                $idPaisInt = (int)$idPais;
                $consulta = $conn->prepare("SELECT NomPais FROM Paises WHERE IdPais = ?");
                $consulta->bind_param("i", $idPaisInt);
                $consulta->execute();
                $resPais = $consulta->get_result();
                $filaPais = $resPais->fetch_assoc();
                $resPais->close();
                $consulta->close();

                if (!$filaPais) {
                    $errores[] = "El país seleccionado no existe.";
                } else {
                    $nombrePaisMostrar = (string)$filaPais['NomPais'];
                }
            }

            // Subir la fotografía de perfil al directorio común uploads/perfiles/ si se ha seleccionado una.
            if (empty($errores)) {
                $resultadoFoto = subirFotoPerfil($_FILES["fotoFile"] ?? null);
                if (!$resultadoFoto['ok']) {
                    $errores[] = $resultadoFoto['error'];
                } else {
                    $fotoSubida = $resultadoFoto['subida'];
                    $rutaFotoBD = $resultadoFoto['ruta'];
                    $rutaFotoAbsNueva = $resultadoFoto['rutaAbs'];
                    $archivoMovidoSinInsertar = $fotoSubida;
                }
            }

            // Insertar el usuario en la base de datos.
            if (empty($errores)) {
                $claveCifrada = password_hash($password, PASSWORD_DEFAULT);
                $ciudadFinal = ($ciudad === "") ? null : $ciudad;
                $idPaisInt = (int)$idPais;

                $sql = "INSERT INTO Usuarios
                        (NomUsuario, Clave, Email, Sexo, FNacimiento, Ciudad, Pais, Foto)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

                $insertar = $conn->prepare($sql);
                $insertar->bind_param(
                    "sssissis",
                    $username,
                    $claveCifrada,
                    $email,
                    $sexoCodigo,
                    $fechaNacimiento,
                    $ciudadFinal,
                    $idPaisInt,
                    $rutaFotoBD
                );
                $insertar->execute();

                if ($insertar->affected_rows > 0) {
                    $archivoMovidoSinInsertar = false;
                    $registroCorrecto = true;
                } else {
                    $errores[] = "No se pudo guardar el usuario en la base de datos.";
                }

                $insertar->close();
            }
        } catch (mysqli_sql_exception $e) {
            error_log("Error al registrar usuario: " . $e->getMessage());
            $errores[] = "Ha ocurrido un error al guardar el usuario en la base de datos.";
        } finally {
            // Si se movió el fichero pero falló la inserción en BD, eliminarlo para evitar huérfanos.
            if ($archivoMovidoSinInsertar && $rutaFotoAbsNueva !== null && is_file($rutaFotoAbsNueva)) {
                if (!unlink($rutaFotoAbsNueva)) {
                    error_log("No se pudo limpiar la foto de perfil huérfana: " . basename($rutaFotoAbsNueva));
                }
            }

            if ($conn instanceof mysqli) {
                $conn->close();
            }
        }
    }
}

$rutaFotoMostrar = obtenerRutaFotoPerfilMostrar($rutaFotoBD);
session_write_close();
?>
<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Respuesta Registro</title>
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
            width: 140px;
            height: 140px;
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
            <li><a href="index.php" id="rgr"><span>Menú principal</span></a></li>
            <li><a href="busqueda.php" id="rgr"><span><i class="fa-solid fa-magnifying-glass"></i> Búsqueda</span></a></li>
            <li><a href="signIn.php" id="lgn"><span>Iniciar sesión</span></a></li>
        </ul>
    </nav>

    <?php mostrarBarraEstilos(); ?>

    <section id="respuesta">

        <h1>Resultado del Registro:</h1>

        <?php if (!empty($errores)): ?>

            <div style="border: 2px solid red; padding: 15px; background-color: #ffe6e6; margin-bottom: 15px; color: #000;">

                <h3 style="color: red; margin-top: 0;">
                    Se han encontrado errores durante el registro:
                </h3>

                <ul style="display: block; background: transparent; list-style: disc; padding-left: 20px; margin: 0;">
                    <?php foreach ($errores as $error): ?>
                        <li style="color: red; margin-bottom: 8px;">
                            <?= e($error) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>

                <p>
                    <a href="signUp.php">Volver al formulario de registro</a>
                </p>

            </div>

        <?php elseif ($registroCorrecto): ?>

            <div class="exito-container"
                 style="border: 2px solid green; padding: 15px; background-color: #e6ffe6; color: #000;">

                <h3 style="color: green; margin-top: 0;">¡El usuario se ha registrado correctamente!</h3>

                <p>
                    <strong><?= $fotoSubida ? 'Fotografía de perfil subida:' : 'Fotografía de perfil (icono por defecto):' ?></strong>
                </p>
                <img
                    class="preview-perfil"
                    src="<?= e($rutaFotoMostrar) ?>"
                    alt="<?= $fotoSubida ? 'Fotografía de perfil de ' . e($username) : 'Icono de usuario por defecto' ?>"
                >
                <?php if ($fotoSubida): ?>
                    <p><a href="<?= e($rutaFotoMostrar) ?>" target="_blank" rel="noopener">Ver fotografía a tamaño completo</a></p>
                <?php else: ?>
                    <p><em>No subiste ninguna fotografía, por lo que se mostrará el icono de usuario por defecto.</em></p>
                <?php endif; ?>

                <ul style="display: block; background: transparent; list-style: disc; padding-left: 20px;">
                    <li><strong>Nombre de usuario:</strong> <?= e($username) ?></li>
                    <li><strong>Email:</strong> <?= e($email) ?></li>
                    <li><strong>Sexo:</strong> <?= e(obtenerEtiquetaSexo($sexoCodigo)) ?></li>
                    <li><strong>Fecha de nacimiento:</strong> <?= e($fechaNacimiento) ?></li>
                    <li><strong>Ciudad:</strong> <?= e($ciudad !== '' ? $ciudad : 'No especificada') ?></li>
                    <li><strong>País:</strong> <?= e($nombrePaisMostrar) ?></li>
                </ul>

                <p>
                    <strong>Los datos se han guardado en la base de datos.</strong>
                </p>

                <p>
                    <a href="signIn.php">Iniciar sesión</a> |
                    <a href="index.php">Ir a la página principal</a>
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
