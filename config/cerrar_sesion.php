<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responderJson(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
}

iniciarSesionSegura();

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $parametrosCookie = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $parametrosCookie['path'],
            'domain' => $parametrosCookie['domain'],
            'secure' => $parametrosCookie['secure'],
            'httponly' => $parametrosCookie['httponly'],
            'samesite' => $parametrosCookie['samesite'] ?? 'Lax',
        ]
    );
}

session_destroy();
responderJson(['ok' => true]);
