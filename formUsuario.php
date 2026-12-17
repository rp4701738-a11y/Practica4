<?php
$actionEsc = htmlspecialchars((string)$actionFormulario, ENT_QUOTES, 'UTF-8');
$botonEsc = htmlspecialchars((string)$textoBoton, ENT_QUOTES, 'UTF-8');
$esModificar = (isset($modoFormulario) && $modoFormulario === 'modificar');
$mostrarEliminarFoto = $esModificar && !empty($tieneFotoPersonalizada);

$valUsername = htmlspecialchars((string)($datosFormulario['username'] ?? ''), ENT_QUOTES, 'UTF-8');
$valEmail = htmlspecialchars((string)($datosFormulario['email'] ?? ''), ENT_QUOTES, 'UTF-8');
$valSexo = (string)($datosFormulario['sexo'] ?? '');
$valFecha = htmlspecialchars((string)($datosFormulario['fechaNacimiento'] ?? ''), ENT_QUOTES, 'UTF-8');
$valCiudad = htmlspecialchars((string)($datosFormulario['ciudad'] ?? ''), ENT_QUOTES, 'UTF-8');
$valPais = (string)($datosFormulario['pais'] ?? '');
?>
<style>
    .asterisco {
        color: red;
        font-weight: bold;
    }
    .ayuda-foto {
        display: block;
        font-size: 0.85em;
        margin-top: 4px;
    }
</style>
<form id="signupForm"
      action="<?= $actionEsc ?>"
      method="POST"
      enctype="multipart/form-data"
      novalidate>

    <label for="username">
        Nombre de usuario:
        <input type="text" id="username" name="username" value="<?= $valUsername ?>">
    </label>
    <span id="err-username" class="error-msg"></span>
    <span class="asterisco">*</span>
    <br><br>

    <label for="password">
        <?= $esModificar ? 'Nueva contraseña (dejar vacío para no cambiar):' : 'Contraseña:' ?>
        <input type="password" id="password" name="password" value="">
    </label>
    <span id="err-password" class="error-msg"></span>
    <?php if (!$esModificar): ?><span class="asterisco">*</span><?php endif; ?>
    <br><br>

    <label for="repeatPassword">
        <?= $esModificar ? 'Repetir nueva contraseña:' : 'Repita la contraseña:' ?>
        <input type="password" id="repeatPassword" name="repeatPassword" value="">
    </label>
    <span id="err-repeatPassword" class="error-msg"></span>
    <?php if (!$esModificar): ?><span class="asterisco">*</span><?php endif; ?>
    <br><br>

    <label for="email">
        Email:
        <input type="text" id="email" name="email" value="<?= $valEmail ?>">
    </label>
    <span id="err-email" class="error-msg"></span>
    <span class="asterisco">*</span>
    <br><br>

    <label for="sexo">
        Sexo:
        <select id="sexo" name="sexo">
            <option value="">-- Selecciona una opción --</option>
            <option value="0" <?= ($valSexo === '0' || strcasecmp($valSexo, 'Hombre') === 0) ? 'selected' : '' ?>>Hombre</option>
            <option value="1" <?= ($valSexo === '1' || strcasecmp($valSexo, 'Mujer') === 0) ? 'selected' : '' ?>>Mujer</option>
            <option value="2" <?= ($valSexo === '2' || strcasecmp($valSexo, 'Otro') === 0) ? 'selected' : '' ?>>Otro</option>
        </select>
    </label>
    <span id="err-sexo" class="error-msg"></span>
    <span class="asterisco">*</span>
    <br><br>

    <label for="fechaNacimiento">
        Fecha de nacimiento (AAAA-MM-DD):
        <input type="text" id="fechaNacimiento" name="fechaNacimiento" placeholder="AAAA-MM-DD" value="<?= $valFecha ?>">
    </label>
    <span id="err-fechaNacimiento" class="error-msg"></span>
    <span class="asterisco">*</span>
    <br><br>

    <label for="ciudad">
        Ciudad de residencia:
        <input type="text" id="ciudad" name="ciudad" value="<?= $valCiudad ?>">
    </label>

    <br><br>

    <label for="pais">
        País de residencia:
        <?php
        renderSelectPaises(
            $paises,
            $valPais,
            '-- Selecciona un país --',
            'pais',
            'pais'
        );
        ?>
        <span class="asterisco">*</span>
    </label>

    <br><br>

    <label id="foto" for="fotoFile">
        <?= $esModificar ? 'Nueva foto de perfil (dejar vacío para conservar la actual):' : 'Foto de perfil (opcional):' ?>
        <input type="file" id="fotoFile" name="fotoFile">
        <span class="ayuda-foto">Formatos permitidos: JPG, PNG, WEBP y GIF. Tamaño máximo: 5 MB.</span>
    </label>

    <?php if ($mostrarEliminarFoto): ?>
        <br>
        <label for="eliminarFoto">
            <input type="checkbox" id="eliminarFoto" name="eliminarFoto" value="1">
            Eliminar mi foto de perfil actual (se mostrará el icono por defecto)
        </label>
    <?php endif; ?>

    <br><br>

    <?php if ($esModificar): ?>
        <hr>
        <label for="currentPassword">
            Contraseña actual (obligatoria para confirmar cambios):
            <input type="password" id="currentPassword" name="currentPassword" value="">
        </label>
        <span class="asterisco">*</span>
        <br><br>
    <?php endif; ?>

    <input type="submit" value="<?= $botonEsc ?>">

</form>
