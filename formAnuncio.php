<?php
/**
 * Formulario reutilizable para crear y modificar anuncios.
 * Sin validaciones HTML5 (novalidate) para comprobar correctamente las validaciones PHP en el servidor.
 */
$actionEsc = htmlspecialchars((string)$actionFormulario, ENT_QUOTES, 'UTF-8');
$botonEsc = htmlspecialchars((string)$textoBoton, ENT_QUOTES, 'UTF-8');

$valTAnuncio   = (string)($datosAnuncio['tipoAnuncio'] ?? '');
$valTVivienda  = (string)($datosAnuncio['tipoVivienda'] ?? '');
$valTitulo     = htmlspecialchars((string)($datosAnuncio['titulo'] ?? ''), ENT_QUOTES, 'UTF-8');
$valPrecio     = htmlspecialchars((string)($datosAnuncio['precio'] ?? ''), ENT_QUOTES, 'UTF-8');
$valTexto      = htmlspecialchars((string)($datosAnuncio['texto'] ?? ''), ENT_QUOTES, 'UTF-8');
$valCiudad     = htmlspecialchars((string)($datosAnuncio['ciudad'] ?? ''), ENT_QUOTES, 'UTF-8');
$valPais       = (string)($datosAnuncio['pais'] ?? '');
$valSuperficie = htmlspecialchars((string)($datosAnuncio['superficie'] ?? ''), ENT_QUOTES, 'UTF-8');
$valNHab       = htmlspecialchars((string)($datosAnuncio['nHabitaciones'] ?? ''), ENT_QUOTES, 'UTF-8');
$valNBanyos    = htmlspecialchars((string)($datosAnuncio['nBanyos'] ?? ''), ENT_QUOTES, 'UTF-8');
$valPlanta     = htmlspecialchars((string)($datosAnuncio['planta'] ?? ''), ENT_QUOTES, 'UTF-8');
$valAnyo       = htmlspecialchars((string)($datosAnuncio['anyo'] ?? ''), ENT_QUOTES, 'UTF-8');
$valAlt        = htmlspecialchars((string)($datosAnuncio['alternativo'] ?? ''), ENT_QUOTES, 'UTF-8');
?>

<form action="<?= $actionEsc ?>" method="POST" novalidate>
    <?php if (!empty($idAnuncioOculto)): ?>
        <input type="hidden" name="idAnuncio" value="<?= (int)$idAnuncioOculto ?>">
    <?php endif; ?>

    <label for="tipoAnuncio">
        Tipo de anuncio:
        <select id="tipoAnuncio" name="tipoAnuncio">
            <option value="">-- Selecciona un tipo de anuncio --</option>
            <?php foreach ($tiposAnuncios as $ta): ?>
                <option value="<?= (int)$ta['IdTAnuncio'] ?>" <?= ($valTAnuncio !== '' && (int)$valTAnuncio === (int)$ta['IdTAnuncio']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string)$ta['NomTAnuncio'], ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <br><br>

    <label for="tipoVivienda">
        Tipo de vivienda:
        <select id="tipoVivienda" name="tipoVivienda">
            <option value="">-- Selecciona un tipo de vivienda --</option>
            <?php foreach ($tiposViviendas as $tv): ?>
                <option value="<?= (int)$tv['IdTVivienda'] ?>" <?= ($valTVivienda !== '' && (int)$valTVivienda === (int)$tv['IdTVivienda']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string)$tv['NomTVivienda'], ENT_QUOTES, 'UTF-8') ?>
                </option>
            <?php endforeach; ?>
        </select>
    </label>
    <br><br>

    <label for="titulo">
        Título:
        <input type="text" id="titulo" name="titulo" value="<?= $valTitulo ?>" size="50">
    </label>
    <br><br>

    <label for="precio">
        Precio (€):
        <input type="text" id="precio" name="precio" value="<?= $valPrecio ?>" placeholder="Ej: 120000.00">
    </label>
    <br><br>

    <label for="texto">
        Texto descriptivo:<br>
        <textarea id="texto" name="texto" rows="5" cols="55"><?= $valTexto ?></textarea>
    </label>
    <br><br>

    <label for="ciudad">
        Ciudad:
        <input type="text" id="ciudad" name="ciudad" value="<?= $valCiudad ?>">
    </label>
    <br><br>

    <label for="pais">
        País:
        <?php renderSelectPaises($paises, $valPais, '-- Selecciona un país --', 'pais', 'pais'); ?>
    </label>
    <br><br>

    <label for="superficie">
        Superficie (m²):
        <input type="text" id="superficie" name="superficie" value="<?= $valSuperficie ?>" placeholder="Ej: 85.50">
    </label>
    <br><br>

    <label for="nHabitaciones">
        Número de habitaciones:
        <input type="text" id="nHabitaciones" name="nHabitaciones" value="<?= $valNHab ?>">
    </label>
    <br><br>

    <label for="nBanyos">
        Número de baños:
        <input type="text" id="nBanyos" name="nBanyos" value="<?= $valNBanyos ?>">
    </label>
    <br><br>

    <label for="planta">
        Planta:
        <input type="text" id="planta" name="planta" value="<?= $valPlanta ?>">
    </label>
    <br><br>

    <label for="anyo">
        Año de construcción:
        <input type="text" id="anyo" name="anyo" value="<?= $valAnyo ?>" placeholder="Ej: 2015">
    </label>
    <br><br>

    <label for="alternativo">
        Texto alternativo de la foto principal (mín. 10 caracteres, sin empezar por "foto" o "imagen"):
        <input type="text" id="alternativo" name="alternativo" value="<?= $valAlt ?>" size="55">
    </label>
    <br><br>

    <button type="submit"><?= $botonEsc ?></button>
</form>
