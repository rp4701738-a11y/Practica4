<?php
/**
 * Módulo independiente de filtrado y validación de datos de anuncios y fotografías.
 * Reutilizable en "Respuesta Modificar anuncio", "Respuesta Crear anuncio" y
 * "Respuesta Añadir foto a anuncio".
 */

/**
 * Carga las tablas maestras necesarias para crear o modificar un anuncio.
 */
function obtenerCatalogosAnuncio(mysqli $conn): array
{
    $tiposAnuncios = [];
    $resTA = $conn->query("SELECT IdTAnuncio, NomTAnuncio FROM TiposAnuncios ORDER BY NomTAnuncio ASC");
    while ($fila = $resTA->fetch_assoc()) {
        $tiposAnuncios[] = $fila;
    }
    $resTA->close();

    $tiposViviendas = [];
    $resTV = $conn->query("SELECT IdTVivienda, NomTVivienda FROM TiposViviendas ORDER BY NomTVivienda ASC");
    while ($fila = $resTV->fetch_assoc()) {
        $tiposViviendas[] = $fila;
    }
    $resTV->close();

    $paises = [];
    $resP = $conn->query("SELECT IdPais, NomPais FROM Paises ORDER BY NomPais ASC");
    while ($fila = $resP->fetch_assoc()) {
        $paises[] = $fila;
    }
    $resP->close();

    return [
        'tiposAnuncios'  => $tiposAnuncios,
        'tiposViviendas' => $tiposViviendas,
        'paises'         => $paises
    ];
}

/**
 * Comprueba mediante PCRE si un texto alternativo comienza por una expresión redundante
 * como "foto", "imagen", "texto", etc.
 */
function esTextoAlternativoRedundante(string $alternativo): bool
{
    return preg_match(
        '/^(foto|fotograf[ií]a|imagen|im[aá]gen|texto|gr[aá]fico|dibujo|ilustraci[oó]n)\b/iu',
        trim($alternativo)
    ) === 1;
}

/**
 * Valida un texto alternativo (obligatorio, longitud mínima 10, máxima 255, no redundante).
 */
function validarTextoAlternativo(string $alternativo, string $nombreCampo = 'El texto alternativo'): array
{
    $errores = [];
    $limpio = trim($alternativo);

    if ($limpio === '') {
        $errores[] = "$nombreCampo es obligatorio y no puede estar vacío.";
    } else {
        $longitud = mb_strlen($limpio, 'UTF-8');
        if ($longitud < 10) {
            $errores[] = "$nombreCampo debe tener una longitud mínima de 10 caracteres.";
        }
        if ($longitud > 255) {
            $errores[] = "$nombreCampo no puede superar los 255 caracteres.";
        }
        if (esTextoAlternativoRedundante($limpio)) {
            $errores[] = "$nombreCampo no debe empezar por palabras redundantes como 'foto', 'imagen' o 'texto'.";
        }
    }

    return $errores;
}

/**
 * Valida y filtra un número decimal opcional (permite punto o coma decimal).
 */
function validarDecimalOpcional(string $valor, float $min, float $max, string $etiqueta, array &$errores): ?float
{
    $v = trim($valor);
    if ($v === '') {
        return null;
    }

    // Permitir coma decimal convirtiéndola a punto tras verificar formato numérico básico
    $normalizado = str_replace(',', '.', $v);
    if (!preg_match('/^-?\d+(\.\d+)?$/', $normalizado)) {
        $errores[] = "$etiqueta debe ser un valor numérico válido.";
        return null;
    }

    $numero = filter_var($normalizado, FILTER_VALIDATE_FLOAT);
    if ($numero === false || !is_finite((float)$numero)) {
        $errores[] = "$etiqueta debe ser un número real válido.";
        return null;
    }

    $numero = (float)$numero;
    if ($numero < $min || $numero > $max) {
        $errores[] = "$etiqueta debe estar comprendido entre $min y $max.";
        return null;
    }

    return round($numero, 2);
}

/**
 * Valida y filtra un número entero opcional en un rango con filter_var().
 */
function validarEnteroOpcional(string $valor, int $min, int $max, string $etiqueta, array &$errores): ?int
{
    $v = trim($valor);
    if ($v === '') {
        return null;
    }

    $numero = filter_var($v, FILTER_VALIDATE_INT, [
        'options' => [
            'min_range' => $min,
            'max_range' => $max
        ]
    ]);

    if ($numero === false) {
        $errores[] = "$etiqueta debe ser un número entero entre $min y $max.";
        return null;
    }

    return (int)$numero;
}

/**
 * Valida todos los datos del formulario de creación o modificación de anuncio.
 */
function validarDatosAnuncio(
    array $datos,
    array $idsTAnuncio,
    array $idsTVivienda,
    array $idsPaises
): array {
    $errores = [];

    $tipoAnuncioRaw  = trim((string)($datos['tipoAnuncio'] ?? ''));
    $tipoViviendaRaw = trim((string)($datos['tipoVivienda'] ?? ''));
    $titulo          = trim((string)($datos['titulo'] ?? ''));
    $texto           = trim((string)($datos['texto'] ?? $datos['descripcion'] ?? ''));
    $alternativo     = trim((string)($datos['alternativo'] ?? ''));
    $precioRaw       = trim((string)($datos['precio'] ?? ''));
    $ciudad          = trim((string)($datos['ciudad'] ?? ''));
    $paisRaw         = trim((string)($datos['pais'] ?? ''));
    $superficieRaw   = trim((string)($datos['superficie'] ?? ''));
    $nHabRaw         = trim((string)($datos['nHabitaciones'] ?? ''));
    $nBanyosRaw      = trim((string)($datos['nBanyos'] ?? ''));
    $plantaRaw       = trim((string)($datos['planta'] ?? ''));
    $anyoRaw         = trim((string)($datos['anyo'] ?? ''));

    // 1. Tipo de anuncio (obligatorio, entero válido y existente en BD)
    $tipoAnuncio = filter_var($tipoAnuncioRaw, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1]
    ]);
    if ($tipoAnuncio === false || !in_array((int)$tipoAnuncio, $idsTAnuncio, true)) {
        $errores[] = "Debes seleccionar un tipo de anuncio válido.";
        $tipoAnuncio = 0;
    } else {
        $tipoAnuncio = (int)$tipoAnuncio;
    }

    // 2. Tipo de vivienda (obligatorio, entero válido y existente en BD)
    $tipoVivienda = filter_var($tipoViviendaRaw, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1]
    ]);
    if ($tipoVivienda === false || !in_array((int)$tipoVivienda, $idsTVivienda, true)) {
        $errores[] = "Debes seleccionar un tipo de vivienda válido.";
        $tipoVivienda = 0;
    } else {
        $tipoVivienda = (int)$tipoVivienda;
    }

    // 3. Título (obligatorio, máx. 255)
    if ($titulo === '') {
        $errores[] = "El título del anuncio es obligatorio y no puede estar vacío.";
    } elseif (mb_strlen($titulo, 'UTF-8') > 255) {
        $errores[] = "El título del anuncio no puede superar los 255 caracteres.";
    }

    // 4. Texto / Descripción (obligatorio según el enunciado)
    if ($texto === '') {
        $errores[] = "El texto descriptivo del anuncio es obligatorio y no puede estar vacío.";
    } elseif (mb_strlen($texto, 'UTF-8') > 65000) {
        $errores[] = "El texto del anuncio es demasiado largo.";
    }

    // 5. Texto alternativo (obligatorio, >= 10 caracteres, no redundante)
    $errores = array_merge($errores, validarTextoAlternativo($alternativo, 'El texto alternativo del anuncio'));

    // 6. Precio (opcional, decimal >= 0 y <= 9999999999.99)
    $precio = validarDecimalOpcional($precioRaw, 0, 9999999999.99, 'El precio', $errores);

    // 7. Ciudad (opcional, máx. 150)
    if ($ciudad !== '' && mb_strlen($ciudad, 'UTF-8') > 150) {
        $errores[] = "La ciudad no puede superar los 150 caracteres.";
    }
    $ciudadFinal = ($ciudad === '') ? null : $ciudad;

    // 8. País (opcional, si se selecciona debe existir en BD)
    $paisFinal = null;
    if ($paisRaw !== '') {
        $paisId = filter_var($paisRaw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1]
        ]);
        if ($paisId === false || !in_array((int)$paisId, $idsPaises, true)) {
            $errores[] = "El país seleccionado no es válido.";
        } else {
            $paisFinal = (int)$paisId;
        }
    }

    // 9. Características numéricas opcionales (evitar que PHP o MySQL fallen con texto)
    $superficie    = validarDecimalOpcional($superficieRaw, 0, 99999999.99, 'La superficie', $errores);
    $nHabitaciones = validarEnteroOpcional($nHabRaw, 0, 100, 'El número de habitaciones', $errores);
    $nBanyos       = validarEnteroOpcional($nBanyosRaw, 0, 100, 'El número de baños', $errores);
    $planta        = validarEnteroOpcional($plantaRaw, -10, 200, 'La planta', $errores);

    $anyoMax = (int)date('Y') + 5;
    $anyo = null;
    if ($anyoRaw !== '') {
        if (!preg_match('/^\d{4}$/', $anyoRaw)) {
            $errores[] = "El año de construcción debe ser un número de 4 dígitos.";
        } else {
            $anyo = validarEnteroOpcional($anyoRaw, 1800, $anyoMax, 'El año de construcción', $errores);
        }
    }

    return [
        'errores' => $errores,
        'limpios' => [
            'tipoAnuncio'   => $tipoAnuncio,
            'tipoVivienda'  => $tipoVivienda,
            'titulo'        => $titulo,
            'texto'         => $texto,
            'alternativo'   => $alternativo,
            'precio'        => $precio,
            'ciudad'        => $ciudadFinal,
            'pais'          => $paisFinal,
            'superficie'    => $superficie,
            'nHabitaciones' => $nHabitaciones,
            'nBanyos'       => $nBanyos,
            'planta'        => $planta,
            'anyo'          => $anyo
        ]
    ];
}
?>
