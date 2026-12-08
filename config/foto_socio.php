<?php

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/auth.php';
iniciarSesionSegura();

$usuario = $_SESSION['usuario'] ?? null;

if (!is_array($usuario) || !in_array($usuario['rol'] ?? null, ['Administrador', 'Normal'], true)) {
    http_response_code(403);
    exit;
}

$idSocio = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$esMio = isset($_GET['mio']) && $_GET['mio'] === '1';

if (($usuario['rol'] ?? null) === 'Administrador') {
    if ($idSocio === false || $idSocio === null) {
        http_response_code(400);
        exit;
    }
}

try {
    require_once __DIR__ . '/conexion.php';

    // Un socio solo puede consultar su propia foto; el admin puede consultar cualquier ID
    if (($usuario['rol'] ?? null) === 'Normal') {
        $stmtCliente = $pdo->prepare('SELECT idcliente FROM cliente WHERE correo = :correo LIMIT 1');
        $stmtCliente->execute(['correo' => $usuario['correo'] ?? '']);
        $idPropio = $stmtCliente->fetchColumn();

        if ($idPropio === false || (!$esMio && (int) $idPropio !== (int) $idSocio)) {
            http_response_code(403);
            exit;
        }
        $idSocio = (int) $idPropio;
    }

    $consulta = $pdo->prepare('SELECT foto FROM perfilCliente WHERE cliente_idcliente = :id');
    $consulta->execute(['id' => $idSocio]);
    $foto = $consulta->fetchColumn();

    if (!is_string($foto) || !preg_match('/\Auploads\/socios\/[a-f0-9]{32}\.(jpg|png|webp)\z/', $foto)) {
        http_response_code(404);
        exit;
    }

    $ruta = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $foto);
    if (!is_file($ruta) || !is_readable($ruta)) {
        http_response_code(404);
        exit;
    }

    $tipoPorExtension = [
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];
    $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
    header('Content-Type: ' . $tipoPorExtension[$extension]);
    header('Content-Length: ' . (string) filesize($ruta));
    readfile($ruta);
} catch (PDOException $error) {
    error_log('Error al consultar la foto de un socio: ' . $error->getMessage());
    http_response_code(500);
}
