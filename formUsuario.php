<?php
$actionEsc = htmlspecialchars((string)$actionFormulario, ENT_QUOTES, 'UTF-8');
$botonEsc = htmlspecialchars((string)$textoBoton, ENT_QUOTES, 'UTF-8');
?>
<style>
        .asterisco {
            color: red;
            font-weight: bold;
        }
    </style>
<form id="signupForm"
      action="<?= $actionEsc ?>"
      method="POST"
      enctype="multipart/form-data"
      novalidate>

    <label>
        Nombre de usuario:
        <input type="text" id="username" name="username">
    </label>
    <span id="err-username" class="error-msg"></span>
    <span class="asterisco">*</span>
    <br><br>

    <label>
        Contraseña:
        <input type="password" id="password" name="password">
    </label>
    <span id="err-password" class="error-msg"></span>
    <span class="asterisco">*</span>
    <br><br>

    <label>
        Repita la contraseña:
        <input type="password" id="repeatPassword" name="repeatPassword">
    </label>
    <span id="err-repeatPassword" class="error-msg"></span>
    <span class="asterisco">*</span>
    <br><br>

    <label>
        Email:
        <input type="text" id="email" name="email">
    </label>
    <span id="err-email" class="error-msg"></span>
    <span class="asterisco">*</span>
    <br><br>

    <label>
        Sexo:
        <input type="text" id="sexo" name="sexo">
    </label>
    <span id="err-sexo" class="error-msg"></span>

    <br><br>

    <label>
        Fecha de nacimiento:
        <input type="text" id="fechaNacimiento" name="fechaNacimiento">
    </label>
    <span id="err-fechaNacimiento" class="error-msg"></span>
    <span class="asterisco">*</span>
    <br><br>

    <label>
        Ciudad de residencia:
        <input type="text" id="ciudad" name="ciudad">
    </label>

    <br><br>

    <label>
        País de residencia:
        <?php
        renderSelectPaises(
            $paises,
            '',
            '-- Selecciona un país --',
            'pais',
            'pais'
        );
        ?>
        <span class="asterisco">*</span>
    </label>

    <br><br>

    <label id="foto">
        Foto:
        <input type="file" id="fotoFile" name="fotoFile">
    </label>

    <br><br>

    <input type="submit" value="<?= $botonEsc ?>">

</form>