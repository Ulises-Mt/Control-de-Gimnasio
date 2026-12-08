<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    responderJson(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
}

iniciarSesionSegura();

$usuario = $_SESSION['usuario'] ?? null;

if (
    !is_array($usuario)
    || !isset($usuario['id'], $usuario['nombre'], $usuario['correo'], $usuario['rol'])
    || rutaPanelPorRol($usuario['rol']) === null
) {
    responderJson(['ok' => false, 'mensaje' => 'Inicia sesión para continuar.'], 401);
}

$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

responderJson([
    'ok' => true,
    'csrfToken' => $_SESSION['csrf_token'],
    'usuario' => [
        'nombre' => $usuario['nombre'],
        'correo' => $usuario['correo'],
        'rol' => $usuario['rol'],
    ],
]);
