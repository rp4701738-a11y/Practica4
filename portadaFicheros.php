<?php
/**
 * Funciones para leer, validar y mostrar en la página principal:
 * 1) "Anuncio del día" (fichero de texto con formato propio de bloques, no CSV ni JSON)
 * 2) "Consejo de compra/venta" (fichero JSON)
 */

require_once "conexion.php";

const RUTA_ANUNCIOS_ESCOGIDOS = __DIR__ . '/datos/anuncios_escogidos.txt';
const RUTA_CONSEJOS_JSON = __DIR__ . '/datos/consejos.json';

function ePortada($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Lee y valida el fichero de texto con formato propio [ANUNCIO]...[/ANUNCIO].
 * Comprueba existencia y permisos de lectura antes de abrirlo (sin ocultar errores con @).
 *
 * @return array<int, array{id:int, experto:string, comentario:string}>
 */
function leerAnunciosEscogidos(string $rutaFichero = RUTA_ANUNCIOS_ESCOGIDOS): array
{
    if (!is_file($rutaFichero) || !is_readable($rutaFichero)) {
        error_log("El fichero de anuncios escogidos no existe o no es legible: " . basename($rutaFichero));
        return [];
    }

    $lineas = file($rutaFichero, FILE_IGNORE_NEW_LINES);
    if ($lineas === false) {
        error_log("No se pudo leer el fichero de anuncios escogidos.");
        return [];
    }

    $anuncios = [];
    $dentroBloque = false;
    $bloqueActual = [];

    foreach ($lineas as $lineaRaw) {
        $linea = trim((string)$lineaRaw);

        // Ignorar líneas vacías y comentarios fuera de bloque
        if ($linea === '' || (!$dentroBloque && $linea[0] === '#')) {
            continue;
        }

        if ($linea === '[ANUNCIO]') {
            $dentroBloque = true;
            $bloqueActual = [];
            continue;
        }

        if ($linea === '[/ANUNCIO]') {
            if ($dentroBloque) {
                $idRaw = $bloqueActual['ID'] ?? '';
                $idValido = filter_var($idRaw, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1]
                ]);
                $experto = trim((string)($bloqueActual['EXPERTO'] ?? ''));
                $comentario = trim((string)($bloqueActual['COMENTARIO'] ?? ''));

                if ($idValido !== false && $experto !== '' && $comentario !== '') {
                    $anuncios[] = [
                        'id'         => (int)$idValido,
                        'experto'    => $experto,
                        'comentario' => $comentario
                    ];
                }
            }
            $dentroBloque = false;
            $bloqueActual = [];
            continue;
        }

        if ($dentroBloque && strpos($linea, ':') !== false) {
            [$clave, $valor] = explode(':', $linea, 2);
            $claveNorm = strtoupper(trim($clave));
            if (in_array($claveNorm, ['ID', 'EXPERTO', 'COMENTARIO'], true)) {
                $bloqueActual[$claveNorm] = trim($valor);
            }
        }
    }

    return $anuncios;
}

/**
 * Elige aleatoriamente un anuncio escogido existente en la base de datos.
 * Estrategia 3 del apartado 3.1: si el IdAnuncio elegido no existe en BD, descarta
 * esa entrada y prueba otra aleatoria sin repetir hasta encontrar uno válido o agotar
 * todos los candidatos (garantizando siempre la terminación).
 *
 * @return array<string, mixed>|null
 */
function obtenerAnuncioEscogidoAleatorio(string $rutaFichero = RUTA_ANUNCIOS_ESCOGIDOS): ?array
{
    $candidatos = leerAnunciosEscogidos($rutaFichero);
    if (empty($candidatos)) {
        return null;
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = null;
    $stmt = null;

    try {
        $conn = OpenConnection();
        $sql = "SELECT
                    A.IdAnuncio,
                    A.Titulo,
                    A.FPrincipal,
                    A.Alternativo,
                    A.Ciudad,
                    A.Precio,
                    P.NomPais AS Pais
                FROM Anuncios A
                LEFT JOIN Paises P ON A.Pais = P.IdPais
                WHERE A.IdAnuncio = ?";

        $stmt = $conn->prepare($sql);

        while (!empty($candidatos)) {
            $indice = random_int(0, count($candidatos) - 1);
            $elegido = $candidatos[$indice];
            // Retirar el candidato ya probado para evitar repeticiones y garantizar parada
            array_splice($candidatos, $indice, 1);

            $idBuscar = $elegido['id'];
            $stmt->bind_param('i', $idBuscar);
            $stmt->execute();
            $resultado = $stmt->get_result();
            $filaAnuncio = $resultado->fetch_assoc();
            $resultado->close();

            if ($filaAnuncio !== null) {
                return [
                    'IdAnuncio'   => (int)$filaAnuncio['IdAnuncio'],
                    'Titulo'      => (string)$filaAnuncio['Titulo'],
                    'FPrincipal'  => (string)($filaAnuncio['FPrincipal'] ?? ''),
                    'Alternativo' => (string)($filaAnuncio['Alternativo'] ?? $filaAnuncio['Titulo']),
                    'Ciudad'      => (string)($filaAnuncio['Ciudad'] ?? ''),
                    'Pais'        => (string)($filaAnuncio['Pais'] ?? ''),
                    'Precio'      => $filaAnuncio['Precio'],
                    'experto'     => $elegido['experto'],
                    'comentario'  => $elegido['comentario']
                ];
            }
        }
    } catch (Throwable $e) {
        error_log("Error al consultar anuncio escogido en BD: " . $e->getMessage());
        return null;
    } finally {
        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
        if ($conn instanceof mysqli) {
            $conn->close();
        }
    }

    return null;
}

/**
 * Lee, decodifica y valida el fichero JSON de consejos de compra/venta,
 * devolviendo un único consejo elegido de forma aleatoria.
 *
 * @return array{categoria:string, importancia:string, descripcion:string}|null
 */
function obtenerConsejoAleatorio(string $rutaFichero = RUTA_CONSEJOS_JSON): ?array
{
    if (!is_file($rutaFichero) || !is_readable($rutaFichero)) {
        error_log("El fichero JSON de consejos no existe o no es legible: " . basename($rutaFichero));
        return null;
    }

    $contenidoJson = file_get_contents($rutaFichero);
    if ($contenidoJson === false) {
        error_log("No se pudo leer el fichero JSON de consejos.");
        return null;
    }

    $datos = json_decode($contenidoJson, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        error_log("Error al decodificar JSON de consejos: " . json_last_error_msg());
        return null;
    }

    if (!is_array($datos)) {
        error_log("El fichero JSON de consejos no contiene un array válido.");
        return null;
    }

    $consejosValidos = [];
    foreach ($datos as $item) {
        if (!is_array($item)) {
            continue;
        }
        $categoria = isset($item['categoria']) && is_string($item['categoria']) ? trim($item['categoria']) : '';
        $importancia = isset($item['importancia']) && is_string($item['importancia']) ? trim($item['importancia']) : '';
        $descripcion = isset($item['descripcion']) && is_string($item['descripcion']) ? trim($item['descripcion']) : '';

        if ($categoria !== '' && $importancia !== '' && $descripcion !== '') {
            $consejosValidos[] = [
                'categoria'   => $categoria,
                'importancia' => $importancia,
                'descripcion' => $descripcion
            ];
        }
    }

    if (empty($consejosValidos)) {
        return null;
    }

    try {
        $indice = random_int(0, count($consejosValidos) - 1);
    } catch (Throwable $e) {
        $indice = array_rand($consejosValidos);
    }

    return $consejosValidos[$indice];
}

/**
 * Devuelve la clase CSS del distintivo según la importancia del consejo.
 */
function obtenerClaseImportancia(string $importancia): string
{
    $norm = mb_strtolower(trim($importancia), 'UTF-8');
    if ($norm === 'alta') {
        return 'badge-imp-alta';
    }
    if ($norm === 'media') {
        return 'badge-imp-media';
    }
    return 'badge-imp-baja';
}

/**
 * Imprime las dos secciones destacadas de la portada:
 * "Anuncio del día" y "Consejo de compra/venta".
 */
function mostrarSeccionDestacadosPortada(): void
{
    $anuncioDia = obtenerAnuncioEscogidoAleatorio();
    $consejo = obtenerConsejoAleatorio();
    ?>
    <div class="destacados-portada">
        <section class="tarjeta-destacada" aria-labelledby="titulo-anuncio-dia">
            <h2 id="titulo-anuncio-dia">Anuncio del día (selección de nuestros expertos)</h2>

            <?php if ($anuncioDia === null): ?>
                <p class="destacado-vacio">No existen anuncios escogidos por nuestros expertos disponibles en este momento.</p>
            <?php else: ?>
                <div class="anuncio-destacado-contenido">
                    <?php if ($anuncioDia['FPrincipal'] !== '' && strpos($anuncioDia['FPrincipal'], '..') === false && is_file(__DIR__ . '/' . ltrim($anuncioDia['FPrincipal'], '/'))): ?>
                        <a href="anuncio.php?id=<?= (int)$anuncioDia['IdAnuncio'] ?>">
                            <img
                                class="anuncio-destacado-img"
                                src="<?= ePortada($anuncioDia['FPrincipal']) ?>"
                                alt="<?= ePortada($anuncioDia['Alternativo']) ?>"
                            >
                        </a>
                    <?php endif; ?>

                    <div class="anuncio-destacado-info">
                        <p class="anuncio-destacado-titulo">
                            <a href="anuncio.php?id=<?= (int)$anuncioDia['IdAnuncio'] ?>">
                                <?= ePortada($anuncioDia['Titulo']) ?>
                            </a>
                        </p>
                        <p>
                            <strong>Ubicación:</strong>
                            <?= ePortada($anuncioDia['Ciudad'] !== '' ? $anuncioDia['Ciudad'] : 'No especificada') ?><?= $anuncioDia['Pais'] !== '' ? ', ' . ePortada($anuncioDia['Pais']) : '' ?>
                        </p>
                        <p class="anuncio-destacado-precio">
                            <strong>Precio:</strong>
                            <?= $anuncioDia['Precio'] !== null ? ePortada(number_format((float)$anuncioDia['Precio'], 2, ',', '.')) . ' €' : 'Consultar' ?>
                        </p>
                    </div>
                </div>

                <p class="anuncio-destacado-cita">
                    <strong><?= ePortada($anuncioDia['experto']) ?> opina:</strong>
                    "<?= ePortada($anuncioDia['comentario']) ?>"
                </p>
            <?php endif; ?>
        </section>

        <section class="tarjeta-destacada" aria-labelledby="titulo-consejo-dia">
            <h2 id="titulo-consejo-dia">Consejo de compra/venta</h2>

            <?php if ($consejo === null): ?>
                <p class="destacado-vacio">No hay consejos de compra/venta disponibles en este momento.</p>
            <?php else: ?>
                <div class="consejo-etiquetas">
                    <span class="badge badge-categoria">
                        Categoría: <?= ePortada($consejo['categoria']) ?>
                    </span>
                    <span class="badge <?= ePortada(obtenerClaseImportancia($consejo['importancia'])) ?>">
                        Importancia: <?= ePortada($consejo['importancia']) ?>
                    </span>
                </div>

                <p class="consejo-descripcion">
                    <?= ePortada($consejo['descripcion']) ?>
                </p>
            <?php endif; ?>
        </section>
    </div>
    <?php
}
