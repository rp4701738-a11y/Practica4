<?php
/**
 * Módulo independiente de filtrado y validación de datos de usuario.
 * Combina expresiones regulares PCRE, funciones de filtrado de PHP (filter_var)
 * y validación programada propia.
 * Reutilizable en "Respuesta Mis datos" y "Respuesta Página registro nuevo usuario".
 */

function obtenerMapaSexo(): array
{
    return [
        0 => 'Hombre',
        1 => 'Mujer',
        2 => 'Otro'
    ];
}

function normalizarSexo(string $valor): ?int
{
    $v = trim($valor);
    if ($v === '') {
        return null;
    }

    if ($v === '0' || strcasecmp($v, 'Hombre') === 0) {
        return 0;
    }
    if ($v === '1' || strcasecmp($v, 'Mujer') === 0) {
        return 1;
    }
    if ($v === '2' || strcasecmp($v, 'Otro') === 0) {
        return 2;
    }

    return null;
}

function obtenerEtiquetaSexo(?int $codigo): string
{
    $mapa = obtenerMapaSexo();
    if ($codigo !== null && isset($mapa[$codigo])) {
        return $mapa[$codigo];
    }
    return 'No especificado';
}

/**
 * Valida la dirección de email combinando filter_var() y validación programada
 * según las reglas del estándar especificadas en el enunciado.
 */
function validarEmailEstandar(string $email): ?string
{
    if ($email === '') {
        return "La dirección de email es obligatoria.";
    }

    if (strlen($email) > 254) {
        return "La dirección de email no puede superar los 254 caracteres.";
    }

    $partes = explode('@', $email);
    if (count($partes) !== 2) {
        return "El formato del email debe ser parte-local@dominio.";
    }

    [$parteLocal, $dominio] = $partes;

    $lenLocal = strlen($parteLocal);
    $lenDominio = strlen($dominio);

    if ($lenLocal < 1 || $lenLocal > 64) {
        return "La parte local del email debe tener entre 1 y 64 caracteres.";
    }

    if ($lenDominio < 1 || $lenDominio > 255) {
        return "El dominio del email debe tener entre 1 y 255 caracteres.";
    }

    // Reglas de parte-local: caracteres permitidos, sin punto al inicio/final ni dos puntos seguidos
    if ($parteLocal[0] === '.' || $parteLocal[$lenLocal - 1] === '.' || strpos($parteLocal, '..') !== false) {
        return "La parte local del email no puede comenzar ni terminar con punto ni contener puntos consecutivos.";
    }

    if (!preg_match('/^[A-Za-z0-9!#$%&\'*+\-\/=?^_`{|}~.]+$/', $parteLocal)) {
        return "La parte local del email contiene caracteres no permitidos.";
    }

    // Reglas de dominio: secuencia de subdominios separados por punto
    $subdominios = explode('.', $dominio);
    foreach ($subdominios as $sub) {
        $lenSub = strlen($sub);
        if ($lenSub < 1 || $lenSub > 63) {
            return "Cada subdominio del email debe tener entre 1 y 63 caracteres.";
        }
        if ($sub[0] === '-' || $sub[$lenSub - 1] === '-') {
            return "Los subdominios del email no pueden comenzar ni terminar con guion.";
        }
        if (!preg_match('/^[A-Za-z0-9-]+$/', $sub)) {
            return "Los subdominios del email solo pueden contener letras inglesas, dígitos y guiones.";
        }
    }

    // Comprobación adicional mediante función de filtrado nativa de PHP
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        return "El formato de la dirección de email no es válido.";
    }

    return null;
}

/**
 * Validación programada de fecha de nacimiento (válida y al menos 18 años cumplidos hoy).
 */
function validarFechaNacimientoMayorEdad(string $fechaNacimiento): ?string
{
    if ($fechaNacimiento === '') {
        return "La fecha de nacimiento es obligatoria.";
    }

    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $fechaNacimiento, $coincidencias)) {
        return "La fecha de nacimiento debe tener el formato AAAA-MM-DD.";
    }

    $anyo = (int)$coincidencias[1];
    $mes  = (int)$coincidencias[2];
    $dia  = (int)$coincidencias[3];

    if (!checkdate($mes, $dia, $anyo)) {
        return "La fecha de nacimiento no es una fecha válida del calendario.";
    }

    $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $fechaNacimiento);
    $hoy   = new DateTimeImmutable('today');

    if (!$fecha || $fecha->format('Y-m-d') !== $fechaNacimiento) {
        return "La fecha de nacimiento no es válida.";
    }

    if ($fecha > $hoy) {
        return "La fecha de nacimiento no puede ser posterior a la fecha actual.";
    }

    $fechaMayoriaEdad = $fecha->modify('+18 years');
    if ($fechaMayoriaEdad > $hoy) {
        return "Debes tener al menos 18 años recién cumplidos en el día de hoy.";
    }

    return null;
}

/**
 * Valida la contraseña con expresiones regulares PCRE.
 */
function validarFormatoContrasena(string $password): array
{
    $errores = [];

    if (strlen($password) < 6 || strlen($password) > 15) {
        $errores[] = "La contraseña debe tener una longitud mínima de 6 caracteres y máxima de 15.";
    }
    if (!preg_match('/^[A-Za-z0-9_-]+$/', $password)) {
        $errores[] = "La contraseña solo puede contener letras del alfabeto inglés, números, guion (-) y guion bajo (_).";
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errores[] = "La contraseña debe contener al menos una letra mayúscula.";
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errores[] = "La contraseña debe contener al menos una letra minúscula.";
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errores[] = "La contraseña debe contener al menos un número.";
    }

    return $errores;
}

/**
 * Valida todos los datos del formulario de usuario.
 *
 * @param array  $datos           Normalmente $_POST
 * @param array  $idsPaisesValidos Array de enteros con los IdPais existentes en BD
 * @param string $modo            'registro' o 'modificar'
 * @return array ['errores' => string[], 'limpios' => array]
 */
function validarDatosUsuario(array $datos, array $idsPaisesValidos, string $modo = 'registro'): array
{
    $errores = [];

    $username        = trim((string)($datos['username'] ?? ''));
    $password        = (string)($datos['password'] ?? '');
    $repeatPassword  = (string)($datos['repeatPassword'] ?? '');
    $currentPassword = (string)($datos['currentPassword'] ?? '');
    $email           = trim((string)($datos['email'] ?? ''));
    $sexoRaw         = trim((string)($datos['sexo'] ?? ''));
    $fechaNacimiento = trim((string)($datos['fechaNacimiento'] ?? ''));
    $ciudad          = trim((string)($datos['ciudad'] ?? ''));
    $paisRaw         = trim((string)($datos['pais'] ?? ''));

    // 1. Nombre de usuario (PCRE)
    if ($username === '') {
        $errores[] = "El nombre de usuario es obligatorio.";
    } else {
        if (strlen($username) < 3 || strlen($username) > 15) {
            $errores[] = "El nombre de usuario debe tener entre 3 y 15 caracteres.";
        }
        if (!preg_match('/^[A-Za-z][A-Za-z0-9]{2,14}$/', $username)) {
            $errores[] = "El nombre de usuario solo puede contener letras del alfabeto inglés y números, y no puede comenzar por un número.";
        }
    }

    // 2. Contraseña y repetir contraseña
    if ($modo === 'registro') {
        if ($password === '') {
            $errores[] = "La contraseña es obligatoria.";
        } else {
            $errores = array_merge($errores, validarFormatoContrasena($password));
        }

        if ($repeatPassword === '') {
            $errores[] = "Debes repetir la contraseña.";
        } elseif ($password !== $repeatPassword) {
            $errores[] = "Las contraseñas no coinciden.";
        }
    } else {
        // En 'Mis datos', los campos de nueva contraseña solo se validan si el usuario escribe algo en ellos
        if ($password !== '' || $repeatPassword !== '') {
            if ($password === '') {
                $errores[] = "Si deseas cambiar la contraseña, debes rellenar el campo Nueva contraseña.";
            } else {
                $errores = array_merge($errores, validarFormatoContrasena($password));
            }

            if ($repeatPassword === '') {
                $errores[] = "Debes repetir la nueva contraseña.";
            } elseif ($password !== $repeatPassword) {
                $errores[] = "La nueva contraseña y su repetición no coinciden.";
            }
        }

        // En 'Mis datos', la contraseña actual es obligatoria para confirmar cualquier modificación
        if ($currentPassword === '') {
            $errores[] = "Debes introducir tu contraseña actual para confirmar la modificación de tus datos.";
        }
    }

    // 3. Email (validación programada + filter_var)
    $errorEmail = validarEmailEstandar($email);
    if ($errorEmail !== null) {
        $errores[] = $errorEmail;
    }

    // 4. Sexo (obligatorio elegir valor)
    $sexoCodigo = normalizarSexo($sexoRaw);
    if ($sexoCodigo === null) {
        $errores[] = "Debes seleccionar un valor válido para el campo Sexo.";
    }

    // 5. Fecha de nacimiento (válida y >= 18 años)
    $errorFecha = validarFechaNacimientoMayorEdad($fechaNacimiento);
    if ($errorFecha !== null) {
        $errores[] = $errorFecha;
    }

    // 6. Ciudad (opcional, máx. 150 caracteres según BD)
    if ($ciudad !== '' && mb_strlen($ciudad, 'UTF-8') > 150) {
        $errores[] = "La ciudad no puede superar los 150 caracteres.";
    }
    $ciudadFinal = ($ciudad === '') ? null : $ciudad;

    // 7. País (opcional; si se elige, validar entero con filter_var y existencia en BD)
    $paisFinal = null;
    if ($paisRaw !== '') {
        $idPais = filter_var($paisRaw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1]
        ]);
        if ($idPais === false || !in_array((int)$idPais, $idsPaisesValidos, true)) {
            $errores[] = "El país seleccionado no es válido.";
        } else {
            $paisFinal = (int)$idPais;
        }
    }

    return [
        'errores' => $errores,
        'limpios' => [
            'username'        => $username,
            'password'        => $password,
            'currentPassword' => $currentPassword,
            'email'           => $email,
            'sexo'            => $sexoCodigo,
            'fechaNacimiento' => $fechaNacimiento,
            'ciudad'          => $ciudadFinal,
            'pais'            => $paisFinal
        ]
    ];
}

/**
 * Obtiene el IdUsuario del usuario autenticado en sesión de forma segura.
 */
function obtenerIdUsuarioSesion(mysqli $conn): int
{
    if (isset($_SESSION['idUsuario'])) {
        $id = filter_var($_SESSION['idUsuario'], FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1]
        ]);
        if ($id !== false) {
            return (int)$id;
        }
    }

    if (!empty($_SESSION['usuario'])) {
        $stmt = $conn->prepare("SELECT IdUsuario FROM Usuarios WHERE NomUsuario = ?");
        if ($stmt) {
            $nomUsu = (string)$_SESSION['usuario'];
            $stmt->bind_param("s", $nomUsu);
            $stmt->execute();
            $stmt->bind_result($idEncontrado);
            if ($stmt->fetch()) {
                $stmt->close();
                $_SESSION['idUsuario'] = (int)$idEncontrado;
                return (int)$idEncontrado;
            }
            $stmt->close();
        }
    }

    return 0;
}

/**
 * Comprueba la contraseña actual frente a la almacenada en BD
 * (soporta hashes password_hash() y claves antiguas en texto plano de los datos de prueba).
 */
function verificarContrasenaActual(string $contrasenaIntroducida, string $claveGuardada): bool
{
    if ($contrasenaIntroducida === '' || $claveGuardada === '') {
        return false;
    }

    if (password_verify($contrasenaIntroducida, $claveGuardada)) {
        return true;
    }

    return hash_equals($claveGuardada, $contrasenaIntroducida);
}
?>
