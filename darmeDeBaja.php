<?php
require_once "permitidos.php";
require_once "conexion.php";
require_once "validacionUsuario.php";

protegerRuta();

function e($valor): string
{
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$errores = [];
$borradoRealizado = false;
$nombreUsuarioEliminado = '';
$usuarioBD = null;
$anunciosUsuario = [];
$totalAnuncios = 0;
$totalFotos = 0;
$totalMensajes = 0;
$totalSolicitudes = 0;

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = null;
$stmt = null;

try {
    $conn = OpenConnection();
    $idUsuarioActual = obtenerIdUsuarioSesion($conn);

    if ($idUsuarioActual <= 0) {
        $errores[] = "No se ha podido identificar tu cuenta de usuario.";
    } else {
        // Recuperar datos del usuario
        $stmt = $conn->prepare(
            "SELECT IdUsuario, NomUsuario, Clave, Email, FRegistro
             FROM Usuarios
             WHERE IdUsuario = ?"
        );
        $stmt->bind_param("i", $idUsuarioActual);
        $stmt->execute();
        $resUsu = $stmt->get_result();
        $usuarioBD = $resUsu->fetch_assoc();
        $resUsu->close();
        $stmt->close();
        $stmt = null;

        if (!$usuarioBD) {
            $errores[] = "El usuario no existe en la base de datos.";
        } else {
            // Obtener listado de anuncios con el número de fotos de cada anuncio
            $sqlAnuncios = "SELECT
                                A.IdAnuncio,
                                A.Titulo,
                                A.FPrincipal,
                                COUNT(F.IdFoto) AS NumFotosAdicionales
                            FROM Anuncios A
                            LEFT JOIN Fotos F ON F.Anuncio = A.IdAnuncio
                            WHERE A.Usuario = ?
                            GROUP BY A.IdAnuncio, A.Titulo, A.FPrincipal
                            ORDER BY A.FRegistro DESC";

            $stmt = $conn->prepare($sqlAnuncios);
            $stmt->bind_param("i", $idUsuarioActual);
            $stmt->execute();
            $resAn = $stmt->get_result();

            while ($fila = $resAn->fetch_assoc()) {
                $tienePrincipal = !empty($fila['FPrincipal']);
                $numFotosAnuncio = (int)$fila['NumFotosAdicionales'] + ($tienePrincipal ? 1 : 0);
                $anunciosUsuario[] = [
                    'IdAnuncio' => (int)$fila['IdAnuncio'],
                    'Titulo'    => (string)$fila['Titulo'],
                    'NumFotos'  => $numFotosAnuncio
                ];
                $totalFotos += $numFotosAnuncio;
            }
            $totalAnuncios = count($anunciosUsuario);
            $resAn->close();
            $stmt->close();
            $stmt = null;

            // Contar mensajes asociados (enviados, recibidos o de sus anuncios) y solicitudes
            $stmt = $conn->prepare(
                "SELECT COUNT(*) AS Total
                 FROM Mensajes M
                 LEFT JOIN Anuncios A ON M.Anuncio = A.IdAnuncio
                 WHERE M.UsuOrigen = ? OR M.UsuDestino = ? OR A.Usuario = ?"
            );
            $stmt->bind_param("iii", $idUsuarioActual, $idUsuarioActual, $idUsuarioActual);
            $stmt->execute();
            $resMsg = $stmt->get_result();
            if ($filaMsg = $resMsg->fetch_assoc()) {
                $totalMensajes = (int)$filaMsg['Total'];
            }
            $resMsg->close();
            $stmt->close();
            $stmt = null;

            $stmt = $conn->prepare(
                "SELECT COUNT(*) AS Total
                 FROM Solicitudes S
                 INNER JOIN Anuncios A ON S.Anuncio = A.IdAnuncio
                 WHERE A.Usuario = ?"
            );
            $stmt->bind_param("i", $idUsuarioActual);
            $stmt->execute();
            $resSol = $stmt->get_result();
            if ($filaSol = $resSol->fetch_assoc()) {
                $totalSolicitudes = (int)$filaSol['Total'];
            }
            $resSol->close();
            $stmt->close();
            $stmt = null;

            // Procesar confirmación de baja (POST)
            if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["confirmar_baja"])) {
                $contrasenaActual = (string)($_POST["currentPassword"] ?? "");

                if ($contrasenaActual === "") {
                    $errores[] = "Debes introducir tu contraseña actual para confirmar la baja.";
                } elseif (!verificarContrasenaActual($contrasenaActual, (string)$usuarioBD["Clave"])) {
                    $errores[] = "La contraseña actual introducida es incorrecta.";
                } else {
                    // Borrado en cascada
                    $stmt = $conn->prepare("DELETE FROM Usuarios WHERE IdUsuario = ?");
                    $stmt->bind_param("i", $idUsuarioActual);
                    $stmt->execute();
                    $filasEliminadas = $stmt->affected_rows;
                    $stmt->close();
                    $stmt = null;

                    if ($filasEliminadas > 0) {
                        $nombreUsuarioEliminado = (string)$usuarioBD['NomUsuario'];
                        $borradoRealizado = true;

                        // Cerrar completamente la sesión y eliminar cookies del usuario eliminado
                        $_SESSION = [];
                        if (isset($_COOKIE[session_name()])) {
                            setcookie(session_name(), '', time() - 42000, '/', '', false, true);
                        }
                        session_destroy();

                        setcookie('recordar_token', '', time() - 3600, '/', '', false, true);
                        setcookie('recordar_visita', '', time() - 3600, '/', '', false, true);
                        setcookie('recordar_expira', '', time() - 3600, '/', '', false, true);
                        setcookie('ultimos_anuncios', '', time() - 3600, '/', '', false, true);
                    } else {
                        $errores[] = "No se ha podido eliminar el usuario de la base de datos.";
                    }
                }
            }
        }
    }
} catch (mysqli_sql_exception $e) {
    error_log("Error en darmeDeBaja.php: " . $e->getMessage());
    $errores[] = "Se ha producido un error al procesar la solicitud de baja.";
} finally {
    if ($stmt instanceof mysqli_stmt) {
        $stmt->close();
    }
    if ($conn instanceof mysqli) {
        $conn->close();
    }
}

if (!$borradoRealizado) {
    session_write_close();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Darme de baja</title>
    <link rel="stylesheet" href="style/partePrivada.css">
    <link rel="stylesheet" href="style/barraNav.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <nav>
        <ul>
            <?php if ($borradoRealizado): ?>
                <li><a href="index.php" id="rgr"><span>Página principal</span></a></li>
            <?php else: ?>
                <li><a href="index2.php" id="rgr"><span>Menú principal</span></a></li>
                <li><a href="partePrivada.php" id="rgr"><span>Perfil (<?= obtenerSaludo() ?>)</span></a></li>
                <li><a href="partePrivada.php?salir=1" id="lgn"><span>Salir</span></a></li>
            <?php endif; ?>
        </ul>
    </nav>

    <?php if (!$borradoRealizado) { mostrarBarraEstilos(); } ?>

    <main style="max-width: 800px; margin: 20px auto; padding: 15px;">
        <?php if ($borradoRealizado): ?>
            <h1>Borrado realizado</h1>
            <div style="border: 2px solid green; padding: 15px; background-color: #e6ffe6; color: #000;">
                <p><strong>Tu cuenta (<?= e($nombreUsuarioEliminado) ?>) ha sido dada de baja definitivamente.</strong></p>
                <p>Se han eliminado de la base de datos tu usuario y todos los datos asociados (<?= (int)$totalAnuncios ?> anuncio(s), <?= (int)$totalFotos ?> fotografía(s), <?= (int)$totalMensajes ?> mensaje(s) y <?= (int)$totalSolicitudes ?> solicitud(es) de folleto).</p>
                <p><a href="index.php">Volver a la página principal</a></p>
            </div>
        <?php else: ?>
            <h1>Darme de baja</h1>

            <?php if (!empty($errores)): ?>
                <div style="border: 2px solid red; padding: 12px; background-color: #ffe6e6; margin-bottom: 15px;">
                    <ul style="display: block; background: transparent; list-style: disc; padding-left: 20px;">
                        <?php foreach ($errores as $err): ?>
                            <li style="color: red;"><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($usuarioBD): ?>
                <div style="border: 2px solid #cc6600; padding: 15px; background-color: #fff6e6; color: #000; margin-bottom: 20px;">
                    <h2 style="margin-top: 0; color: #b30000;">¿Estás seguro de que deseas eliminar tu cuenta?</h2>
                    <p>Esta operación es <strong>permanente y no se puede deshacer</strong>. Se eliminarán tu cuenta de usuario (<strong><?= e($usuarioBD['NomUsuario']) ?></strong>) y todos los datos asociados en la base de datos.</p>

                    <h3>Resumen de la información almacenada</h3>
                    <p><strong>Número total de anuncios:</strong> <?= (int)$totalAnuncios ?></p>
                    <p><strong>Número total de fotos:</strong> <?= (int)$totalFotos ?></p>
                    <p><strong>Mensajes asociados (enviados/recibidos):</strong> <?= (int)$totalMensajes ?></p>
                    <p><strong>Solicitudes de folleto asociadas:</strong> <?= (int)$totalSolicitudes ?></p>

                    <?php if ($totalAnuncios > 0): ?>
                        <h4>Listado de tus anuncios</h4>
                        <table border="1" cellpadding="8" cellspacing="0" style="width: 100%; border-collapse: collapse; background: #fff;">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Título del anuncio</th>
                                    <th>Número de fotos</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($anunciosUsuario as $an): ?>
                                    <tr>
                                        <td><?= (int)$an['IdAnuncio'] ?></td>
                                        <td><?= e($an['Titulo']) ?></td>
                                        <td><?= (int)$an['NumFotos'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <p><em>Actualmente no tienes anuncios publicados.</em></p>
                    <?php endif; ?>
                </div>

                <form action="darmeDeBaja.php" method="POST" novalidate>
                    <p>
                        <label for="currentPassword">
                            <strong>Introduce tu contraseña actual para confirmar la baja:</strong><br>
                            <input type="password" id="currentPassword" name="currentPassword" value="">
                        </label>
                    </p>
                    <p>
                        <button type="submit" name="confirmar_baja" value="1" style="background-color: #b30000; color: #fff; padding: 10px 16px; border: none; cursor: pointer;">
                            Confirmar baja definitiva
                        </button>
                        &nbsp;
                        <a href="partePrivada.php">Cancelar y volver a mi perfil</a>
                    </p>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <footer>
        <br><br>
        <hr size="1px" align="center" color="black">
        <p>&copy; 2026. Aviso de copyright: Contenido de uso libre.</p>
    </footer>
</body>
</html>
