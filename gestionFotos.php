<?php
/**
 * Módulo común para la gestión segura del ciclo de vida de las fotografías de perfil:
 * subida con validación binaria (finfo/mime_content_type + getimagesize),
 * nombrado único sin colisiones en un directorio compartido (uploads/perfiles/),
 * borrado seguro con unlink() y visualización del icono por defecto cuando no hay foto.
 */

const DIR_FOTOS_PERFIL_REL = 'uploads/perfiles';
const DIR_FOTOS_PERFIL_ABS = __DIR__ . '/uploads/perfiles';
const ICONO_USUARIO_DEFECTO = 'imagenes/usuario_default.png';
const MAX_BYTES_FOTO_PERFIL = 5 * 1024 * 1024; // 5 MB

const MIMES_FOTO_PERFIL = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif'
];

/**
 * Traduce las constantes UPLOAD_ERR_* de PHP a mensajes comprensibles para el usuario.
 */
function obtenerMensajeErrorSubida(int $codigoError): string
{
    $mensajes = [
        UPLOAD_ERR_OK         => 'No hay error, el fichero se subió con éxito.',
        UPLOAD_ERR_INI_SIZE   => 'La fotografía supera el tamaño máximo permitido por la configuración del servidor.',
        UPLOAD_ERR_FORM_SIZE  => 'La fotografía supera el tamaño máximo especificado en el formulario.',
        UPLOAD_ERR_PARTIAL    => 'La fotografía se subió solo parcialmente. Inténtalo de nuevo.',
        UPLOAD_ERR_NO_FILE    => 'No se ha seleccionado ninguna fotografía.',
        UPLOAD_ERR_NO_TMP_DIR => 'No existe un directorio temporal en el servidor para almacenar la subida.',
        UPLOAD_ERR_CANT_WRITE => 'No se pudo escribir la fotografía en el disco del servidor.',
        UPLOAD_ERR_EXTENSION  => 'Una extensión de PHP detuvo la subida de la fotografía.'
    ];

    return $mensajes[$codigoError] ?? 'Se ha producido un error desconocido al subir la fotografía.';
}

/**
 * Comprueba si en $_FILES se ha seleccionado realmente un archivo (distinto de UPLOAD_ERR_NO_FILE).
 */
function hayArchivoSubido(?array $archivo): bool
{
    return $archivo !== null
        && isset($archivo['error'])
        && $archivo['error'] !== UPLOAD_ERR_NO_FILE;
}

/**
 * Valida y guarda de forma segura una fotografía de perfil en uploads/perfiles/
 * con un nombre único aleatorio que evita colisiones entre usuarios.
 *
 * @return array{ok:bool, subida:bool, ruta:?string, rutaAbs:?string, error:?string}
 */
function subirFotoPerfil(?array $archivo): array
{
    // La foto de perfil es opcional: si no se envía fichero, no hay error.
    if (!hayArchivoSubido($archivo)) {
        return [
            'ok'      => true,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => null
        ];
    }

    if (!isset($archivo['error'], $archivo['tmp_name'], $archivo['size'])) {
        return [
            'ok'      => false,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => 'Los datos de la fotografía subida no son válidos.'
        ];
    }

    $codigoError = (int)$archivo['error'];
    if ($codigoError !== UPLOAD_ERR_OK) {
        return [
            'ok'      => false,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => obtenerMensajeErrorSubida($codigoError)
        ];
    }

    $tmpName = (string)$archivo['tmp_name'];
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        return [
            'ok'      => false,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => 'El archivo recibido no proviene de una subida HTTP válida.'
        ];
    }

    $tamanyo = (int)$archivo['size'];
    if ($tamanyo <= 0 || $tamanyo > MAX_BYTES_FOTO_PERFIL) {
        return [
            'ok'      => false,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => 'La fotografía de perfil debe tener un tamaño mayor que 0 bytes y como máximo 5 MB.'
        ];
    }

    // Inspección binaria del tipo MIME real (sin confiar en $_FILES['...']['type'] ni en la extensión original)
    $mime = '';
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $detectado = $finfo->file($tmpName);
        if (is_string($detectado)) {
            $mime = $detectado;
        }
    } elseif (function_exists('mime_content_type')) {
        $detectado = mime_content_type($tmpName);
        if (is_string($detectado)) {
            $mime = $detectado;
        }
    }

    if (!isset(MIMES_FOTO_PERFIL[$mime])) {
        return [
            'ok'      => false,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => 'Formato de imagen no permitido para la foto de perfil. Usa JPG, PNG, WEBP o GIF.'
        ];
    }

    // Verificación adicional de que el archivo binario corresponde a una imagen real
    $infoImagen = getimagesize($tmpName);
    if (
        $infoImagen === false ||
        !isset($infoImagen['mime']) ||
        $infoImagen['mime'] !== $mime
    ) {
        return [
            'ok'      => false,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => 'El contenido del fichero no corresponde a una imagen válida.'
        ];
    }

    // Asegurar que el directorio común uploads/perfiles/ existe y tiene permisos de escritura
    if (
        !is_dir(DIR_FOTOS_PERFIL_ABS) &&
        !mkdir(DIR_FOTOS_PERFIL_ABS, 0755, true) &&
        !is_dir(DIR_FOTOS_PERFIL_ABS)
    ) {
        return [
            'ok'      => false,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => 'No se pudo crear el directorio para las fotografías de perfil.'
        ];
    }

    if (!is_writable(DIR_FOTOS_PERFIL_ABS)) {
        return [
            'ok'      => false,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => 'El directorio de fotografías de perfil no tiene permisos de escritura.'
        ];
    }

    // Generación de nombre único criptográfico (192 bits + comprobación con file_exists) para evitar colisiones
    $extension = MIMES_FOTO_PERFIL[$mime];
    try {
        do {
            $nombreArchivo = 'perfil_' . bin2hex(random_bytes(24)) . '.' . $extension;
            $rutaDestino = DIR_FOTOS_PERFIL_ABS . DIRECTORY_SEPARATOR . $nombreArchivo;
        } while (file_exists($rutaDestino));
    } catch (Throwable $e) {
        error_log('Error al generar nombre único para foto de perfil: ' . $e->getMessage());
        return [
            'ok'      => false,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => 'No se pudo generar un nombre único para almacenar la fotografía.'
        ];
    }

    if (!move_uploaded_file($tmpName, $rutaDestino)) {
        return [
            'ok'      => false,
            'subida'  => false,
            'ruta'    => null,
            'rutaAbs' => null,
            'error'   => 'No se pudo guardar la fotografía de perfil en el servidor.'
        ];
    }

    return [
        'ok'      => true,
        'subida'  => true,
        'ruta'    => DIR_FOTOS_PERFIL_REL . '/' . $nombreArchivo,
        'rutaAbs' => $rutaDestino,
        'error'   => null
    ];
}

/**
 * Elimina físicamente una fotografía de perfil únicamente si reside dentro de uploads/perfiles/
 * y no está referenciada por ningún otro usuario ni anuncio en la base de datos.
 * Nunca elimina el icono por defecto ni imágenes compartidas de imagenes/.
 */
function eliminarFotoPerfilFisica(?string $rutaBD, ?mysqli $conn = null): bool
{
    if ($rutaBD === null || trim($rutaBD) === '') {
        return false;
    }

    $rutaLimpia = ltrim(str_replace('\\', '/', trim($rutaBD)), '/');

    // Proteger el icono por defecto y cualquier archivo fuera de uploads/perfiles/
    if (
        $rutaLimpia === ICONO_USUARIO_DEFECTO ||
        strpos($rutaLimpia, DIR_FOTOS_PERFIL_REL . '/') !== 0 ||
        strpos($rutaLimpia, '..') !== false
    ) {
        return false;
    }

    // Si se proporciona conexión, comprobar que ningún otro registro sigue usando este fichero
    if ($conn instanceof mysqli) {
        $sql = "SELECT
                    (SELECT COUNT(*) FROM Usuarios WHERE Foto = ?) +
                    (SELECT COUNT(*) FROM Anuncios WHERE FPrincipal = ?) +
                    (SELECT COUNT(*) FROM Fotos WHERE Foto = ?) AS Total";
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param('sss', $rutaLimpia, $rutaLimpia, $rutaLimpia);
            $stmt->execute();
            $res = $stmt->get_result();
            $fila = $res->fetch_assoc();
            $res->close();
            $stmt->close();

            if ($fila && (int)$fila['Total'] > 0) {
                return false;
            }
        }
    }

    $dirBaseReal = realpath(DIR_FOTOS_PERFIL_ABS);
    $rutaFisicaReal = realpath(__DIR__ . '/' . $rutaLimpia);

    if (
        $dirBaseReal === false ||
        $rutaFisicaReal === false ||
        !is_file($rutaFisicaReal) ||
        strpos($rutaFisicaReal, $dirBaseReal . DIRECTORY_SEPARATOR) !== 0
    ) {
        return false;
    }

    if (!unlink($rutaFisicaReal)) {
        error_log('No se pudo eliminar la fotografía de perfil: ' . basename($rutaFisicaReal));
        return false;
    }

    return true;
}

/**
 * Indica si el usuario tiene una fotografía personalizada existente en el servidor.
 */
function tieneFotoPerfilPersonalizada(?string $rutaBD): bool
{
    if ($rutaBD === null || trim($rutaBD) === '') {
        return false;
    }

    $rutaLimpia = ltrim(str_replace('\\', '/', trim($rutaBD)), '/');
    if (strpos($rutaLimpia, '..') !== false || $rutaLimpia === ICONO_USUARIO_DEFECTO) {
        return false;
    }

    return is_file(__DIR__ . '/' . $rutaLimpia);
}

/**
 * Devuelve la ruta de imagen que se debe mostrar para un usuario:
 * su fotografía de perfil si existe, o el icono de usuario por defecto en caso contrario.
 */
function obtenerRutaFotoPerfilMostrar(?string $rutaBD): string
{
    if ($rutaBD !== null && trim($rutaBD) !== '') {
        $rutaLimpia = ltrim(str_replace('\\', '/', trim($rutaBD)), '/');
        if (strpos($rutaLimpia, '..') === false && is_file(__DIR__ . '/' . $rutaLimpia)) {
            return $rutaLimpia;
        }
    }

    return ICONO_USUARIO_DEFECTO;
}
