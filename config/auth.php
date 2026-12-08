<?php

function iniciarSesionSegura(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}

function rutaPanelPorRol(string $rol): ?string
{
    return match ($rol) {
        'Administrador' => 'pages/admin/index.html',
        'Normal' => 'pages/usuario/index.html',
        default => null,
    };
}

function responderJson(array $datos, int $codigo = 200): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

function requerirRol(array $rolesPermitidos, string $mensajeError, bool $requerirIdValido = false): array
{
    iniciarSesionSegura();
    $usuario = $_SESSION['usuario'] ?? null;

    if (
        !is_array($usuario)
        || !in_array($usuario['rol'] ?? null, $rolesPermitidos, true)
        || (
            $requerirIdValido
            && (
                !isset($usuario['id'])
                || filter_var($usuario['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
            )
        )
    ) {
        responderJson(['ok' => false, 'mensaje' => $mensajeError], 403);
    }

    return $usuario;
}

function validarMetodoYCsrf(array $metodosPermitidos = ['GET', 'POST']): void
{
    $metodo = $_SERVER['REQUEST_METHOD'] ?? '';

    if (!in_array($metodo, $metodosPermitidos, true)) {
        header('Allow: ' . implode(', ', $metodosPermitidos));
        responderJson(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
    }

    if ($metodo === 'POST') {
        $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        $sessionToken = $_SESSION['csrf_token'] ?? '';

        if (!is_string($csrfToken) || !is_string($sessionToken) || !hash_equals($sessionToken, $csrfToken)) {
            responderJson(['ok' => false, 'mensaje' => 'La sesión del formulario venció. Recarga la página e inténtalo de nuevo.'], 403);
        }
    }
}

function guardarFotoSocioArchivo(string $mensajeErrorGuardar = 'No se pudo guardar la foto del socio.'): ?string
{
    if (!isset($_FILES['foto']) || $_FILES['foto']['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $archivo = $_FILES['foto'];

    if ($archivo['error'] !== UPLOAD_ERR_OK || $archivo['size'] > 2 * 1024 * 1024) {
        responderJson(['ok' => false, 'mensaje' => 'La foto no se pudo cargar o supera el límite de 2 MB.'], 400);
    }

    $informacion = @getimagesize($archivo['tmp_name']);
    $tipo = $informacion['mime'] ?? '';
    $extensiones = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    if (!isset($extensiones[$tipo])) {
        responderJson(['ok' => false, 'mensaje' => 'La foto debe estar en formato JPG, PNG o WebP.'], 400);
    }

    $directorio = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'socios';

    if (!is_dir($directorio) && !mkdir($directorio, 0750, true) && !is_dir($directorio)) {
        responderJson(['ok' => false, 'mensaje' => 'No se pudo preparar el almacenamiento de fotos.'], 500);
    }

    $nombre = bin2hex(random_bytes(16)) . '.' . $extensiones[$tipo];
    $destino = $directorio . DIRECTORY_SEPARATOR . $nombre;

    if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
        responderJson(['ok' => false, 'mensaje' => $mensajeErrorGuardar], 500);
    }

    return 'uploads/socios/' . $nombre;
}

function eliminarFotoSocioArchivo(?string $ruta): void
{
    // Valida el patrón exacto generado antes de eliminar el archivo en disco
    if ($ruta === null || !preg_match('/\Auploads\/socios\/[a-f0-9]{32}\.(jpg|png|webp)\z/', $ruta)) {
        return;
    }

    $archivo = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $ruta);

    if (is_file($archivo)) {
        unlink($archivo);
    }
}
