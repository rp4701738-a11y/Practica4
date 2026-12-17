
<?php
require_once "permitidos.php";
require_once "conexion.php";

// Comprobar que se accede mediante POST.
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: signUp.php");
    exit();
}

// =====================================================
// RECIBIR LOS DATOS DEL FORMULARIO
// =====================================================

$username = trim($_POST["username"] ?? "");
$password = $_POST["password"] ?? "";
$repeatPassword = $_POST["repeatPassword"] ?? "";
$email = trim($_POST["email"] ?? "");
$sexo = trim($_POST["sexo"] ?? "");
$fechaNacimiento = trim($_POST["fechaNacimiento"] ?? "");
$ciudad = trim($_POST["ciudad"] ?? "");
$pais = trim($_POST["pais"] ?? "");

$archivoFoto = $_FILES["fotoFile"] ?? null;

$errores = [];
$foto = null;
$rutaArchivoGuardado = null;

// =====================================================
// VALIDAR LOS DATOS
// =====================================================

// Nombre de usuario.
if ($username === "") {
    $errores[] = "El nombre de usuario es obligatorio.";
} else if (!preg_match('/^[A-Za-z0-9]+$/', $username)) {
    $errores[] = "El nombre de usuario solo puede contener letras inglesas y números.";
} else if (strlen($username) < 3 || strlen($username) > 15) {
    $errores[] = "El nombre de usuario debe tener entre 3 y 15 caracteres.";
} else if (!preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $username)) {
    $errores[] = "El nombre de usuario debe comenzar por una letra inglesa y solo puede contener letras inglesas y números.";
}

// Contraseña.
if ($password === "") {
    $errores[] = "La contraseña es obligatoria.";
} else if (strlen($password) < 6 || strlen($password) > 15) {
    $errores[] = "La contraseña debe tener entre 6 y 15 caracteres.";
} else if (!preg_match('/^[A-Za-z0-9_-]+$/', $password)) {
    $errores[] = "La contraseña solo puede contener letras inglesas, números, guiones y guiones bajos.";
} else if (!preg_match('/[A-Z]/', $password)) {
    $errores[] = "La contraseña debe contener al menos una letra mayúscula.";
} else if (!preg_match('/[a-z]/', $password)) {
    $errores[] = "La contraseña debe contener al menos una letra minúscula.";
} else if (!preg_match('/[0-9]/', $password)) {
    $errores[] = "La contraseña debe contener al menos un número.";
}

// Repetir contraseña.
if ($repeatPassword === "") {
    $errores[] = "Debe repetir la contraseña.";
}

if (
    $password !== "" &&
    $repeatPassword !== "" &&
    $password !== $repeatPassword
) {
    $errores[] = "Las contraseñas no coinciden.";
}

// Email.
if ($email === "") {
    $errores[] = "El email es obligatorio.";
} else if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errores[] = "El formato del email no es válido.";
}

// Sexo.
if ($sexo === "") {
    $errores[] = "El sexo es obligatorio.";
} else if (!in_array($sexo, ["0", "1", "2"], true)) {
    $errores[] = "El sexo seleccionado no es válido.";
}

// Fecha de nacimiento.
if ($fechaNacimiento === "") {
    $errores[] = "La fecha de nacimiento es obligatoria.";
} else {
    $fecha = DateTime::createFromFormat('Y-m-d', $fechaNacimiento);
    $hoy = new DateTime();

    if (!$fecha || $fecha->format('Y-m-d') !== $fechaNacimiento) {
        $errores[] = "La fecha de nacimiento no es válida.";
    } else if ($fecha > $hoy) {
        $errores[] = "La fecha de nacimiento no puede ser futura.";
    } else if ($fecha->diff($hoy)->y < 18) {
        $errores[] = "Debes tener al menos 18 años para registrarte.";
    }
}

// País.
if ($pais === "") {
    $errores[] = "El país es obligatorio.";
}

// Comprobar errores de subida.
if (
    $archivoFoto !== null &&
    $archivoFoto["error"] !== UPLOAD_ERR_NO_FILE &&
    $archivoFoto["error"] !== UPLOAD_ERR_OK
) {
    $errores[] = "Se ha producido un error al subir la fotografía.";
}

// =====================================================
// INSERTAR EL USUARIO EN LA BASE DE DATOS
// =====================================================

$conn = null;

if (empty($errores)) {
    try {
        // Abrir conexión.
        $conn = OpenConnection();

        // -------------------------------------------------
        // Comprobar que el nombre de usuario no existe.
        // -------------------------------------------------

        $sql = "SELECT IdUsuario FROM Usuarios WHERE NomUsuario = ?";

        $consulta = $conn->prepare($sql);
        $consulta->bind_param("s", $username);
        $consulta->execute();
        $consulta->store_result();

        if ($consulta->num_rows > 0) {
            $errores[] = "El nombre de usuario ya está registrado.";
        }

        $consulta->close();

        // -------------------------------------------------
        // Comprobar que el email no existe.
        // -------------------------------------------------

        if (empty($errores)) {
            $sql = "SELECT IdUsuario FROM Usuarios WHERE Email = ?";

            $consulta = $conn->prepare($sql);
            $consulta->bind_param("s", $email);
            $consulta->execute();
            $consulta->store_result();

            if ($consulta->num_rows > 0) {
                $errores[] = "El email ya está registrado.";
            }

            $consulta->close();
        }

        // -------------------------------------------------
        // Comprobar que el país existe.
        // -------------------------------------------------

        if (empty($errores)) {
            $idPais = filter_var($pais, FILTER_VALIDATE_INT);

            if ($idPais === false || $idPais <= 0) {
                $errores[] = "El país seleccionado no es válido.";
            } else {
                $sql = "SELECT IdPais FROM Paises WHERE IdPais = ?";

                $consulta = $conn->prepare($sql);
                $consulta->bind_param("i", $idPais);
                $consulta->execute();
                $consulta->store_result();

                if ($consulta->num_rows === 0) {
                    $errores[] = "El país seleccionado no existe.";
                }

                $consulta->close();
            }
        }

        // -------------------------------------------------
        // Guardar la fotografía.
        // -------------------------------------------------

        if (
            empty($errores) &&
            $archivoFoto !== null &&
            $archivoFoto["error"] === UPLOAD_ERR_OK
        ) {
            // Tamaño máximo: 5 MB.
            if ($archivoFoto["size"] > 5 * 1024 * 1024) {
                $errores[] = "La fotografía no puede superar los 5 MB.";
            } else {
                // Comprobar el tipo real del archivo.
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $tipo = $finfo->file($archivoFoto["tmp_name"]);

                $extensiones = [
                    "image/jpeg" => "jpg",
                    "image/png"  => "png",
                    "image/webp" => "webp"
                ];

                if (!isset($extensiones[$tipo])) {
                    $errores[] = "La fotografía debe ser JPG, PNG o WEBP.";
                } else {
                    // Carpeta de destino.
                    $carpeta = __DIR__ . "/uploads/anuncios/";

                    if (
                        !is_dir($carpeta) &&
                        !mkdir($carpeta, 0755, true)
                    ) {
                        $errores[] = "No se ha podido crear la carpeta de fotografías.";
                    } else if (!is_writable($carpeta)) {
                        $errores[] = "La carpeta de fotografías no tiene permisos de escritura.";
                    } else {
                        // Nombre único para evitar sobrescribir imágenes.
                        $nombreArchivo = bin2hex(random_bytes(16))
                            . "." . $extensiones[$tipo];

                        $destino = $carpeta . $nombreArchivo;

                        if (
                            move_uploaded_file(
                                $archivoFoto["tmp_name"],
                                $destino
                            )
                        ) {
                            $foto = "uploads/anuncios/" . $nombreArchivo;
                            $rutaArchivoGuardado = $destino;
                        } else {
                            $errores[] = "No se ha podido guardar la fotografía.";
                        }
                    }
                }
            }
        }

        // -------------------------------------------------
        // Insertar el usuario.
        // -------------------------------------------------

        if (empty($errores)) {
            // Encriptar contraseña.
            $claveCifrada = password_hash(
                $password,
                PASSWORD_DEFAULT
            );

            $sexo = (int)$sexo;

            $sql = "INSERT INTO Usuarios
                    (NomUsuario, Clave, Email, Sexo, FNacimiento,
                     Ciudad, Pais, Foto)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

            $insertar = $conn->prepare($sql);

            $insertar->bind_param(
                "sssissis",
                $username,
                $claveCifrada,
                $email,
                $sexo,
                $fechaNacimiento,
                $ciudad,
                $idPais,
                $foto
            );

            $insertar->execute();
            $insertar->close();
        }

    } catch (Throwable $e) {
        error_log("Error al registrar usuario: " . $e->getMessage());

        $errores[] = "Ha ocurrido un error al guardar el usuario.";

        // Si falló el registro, borrar la foto que se había subido.
        if (
            $rutaArchivoGuardado !== null &&
            file_exists($rutaArchivoGuardado)
        ) {
            unlink($rutaArchivoGuardado);
        }

    } finally {
        if ($conn instanceof mysqli) {
            $conn->close();
        }
    }
}

// =====================================================
// FUNCIÓN PARA PROTEGER LOS DATOS MOSTRADOS
// =====================================================

function e($valor) {
    return htmlspecialchars(
        (string)$valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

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
</head>

<body>

    <?php mostrarBarraEstilos(); ?>

    <section id="respuesta">

        <h1>Resultado del Registro:</h1>

        <?php if (!empty($errores)): ?>

            <div style="border: 2px solid red; padding: 15px; background-color: #ffe6e6; margin-bottom: 15px;">

                <h3 style="color: red;">
                    Se han encontrado errores durante el registro:
                </h3>

                <ul style="list-style: none; padding: 0; margin: 0;">

                    <?php foreach ($errores as $error): ?>

                        <li style="color: red; margin-bottom: 12px;">
                            <?= e($error) ?>
                        </li>

                    <?php endforeach; ?>

                </ul>

                <p>
                    <a href="signUp.php">
                        Volver al formulario de registro
                    </a>
                </p>

            </div>

        <?php else: ?>

            <div class="exito-container"
                 style="border: 2px solid green; padding: 15px; background-color: #e6ffe6;">

                <h3>¡El usuario se ha registrado correctamente!</h3>

                <ul>
                    <li>
                        <strong>Nombre de usuario:</strong>
                        <?= e($username) ?>
                    </li>

                    <li>
                        <strong>Email:</strong>
                        <?= e($email) ?>
                    </li>

                    <li>
                        <strong>Sexo:</strong>
                        <?= e($sexo) ?>
                    </li>

                    <li>
                        <strong>Fecha de nacimiento:</strong>
                        <?= e($fechaNacimiento) ?>
                    </li>

                    <li>
                        <strong>Ciudad:</strong>
                        <?= e($ciudad) ?>
                    </li>

                    <li>
                        <strong>País:</strong>
                        <?= e($pais) ?>
                    </li>

                    <li>
                        <strong>Fotografía:</strong>
                        <?php if ($foto !== null): ?>
                            <a href="<?= e($foto) ?>" target="_blank">
                                Ver fotografía
                            </a>
                        <?php else: ?>
                            No se ha seleccionado fotografía.
                        <?php endif; ?>
                    </li>
                </ul>

                <p>
                    <strong>
                        Los datos se han guardado en la base de datos.
                    </strong>
                </p>

                <p>
                    <a href="index.php">
                        Ir a la página principal
                    </a>
                </p>

            </div>

        <?php endif; ?>

    </section>

</body>
</html>
