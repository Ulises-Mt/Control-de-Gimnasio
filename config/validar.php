<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    responderJson(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
}

$correoIngresado = $_POST['correo'] ?? '';
$password = $_POST['password'] ?? '';

if (!is_string($correoIngresado) || !is_string($password)) {
    responderJson(['ok' => false, 'mensaje' => 'Ingresa un correo y una contraseña válidos.'], 400);
}

$correo = filter_var(trim($correoIngresado), FILTER_VALIDATE_EMAIL);

if ($correo === false || strlen($correo) > 100 || $password === '' || strlen($password) > 4096) {
    responderJson(['ok' => false, 'mensaje' => 'Ingresa un correo y una contraseña válidos.'], 400);
}

try {
    require_once __DIR__ . '/conexion.php';

    $consulta = $pdo->prepare(
        'SELECT u.idusuario, u.nombre, u.correo, u.password, r.nombreRol
         FROM usuario AS u
         INNER JOIN roles AS r ON r.idrole = u.roles_idrole
         WHERE u.correo = :correo
         LIMIT 1'
    );
    $consulta->execute(['correo' => $correo]);
    $usuario = $consulta->fetch();

    $passwordValida = false;
    $hashAntiguo = false;

    if ($usuario && is_string($usuario['password'])) {
        // Soporta migración transparente desde contraseñas legadas en SHA-256
        $hashAntiguo = preg_match('/\A[a-f0-9]{64}\z/i', $usuario['password']) === 1;
        $passwordValida = $hashAntiguo
            ? hash_equals(strtolower($usuario['password']), hash('sha256', $password))
            : password_verify($password, $usuario['password']);
    }

    if (!$passwordValida) {
        responderJson(['ok' => false, 'mensaje' => 'Correo o contraseña incorrectos.'], 401);
    }

    $rutaPanel = rutaPanelPorRol($usuario['nombreRol']);

    if ($rutaPanel === null) {
        responderJson(['ok' => false, 'mensaje' => 'El rol de esta cuenta no tiene un menú asignado.'], 403);
    }

    if ($hashAntiguo || password_needs_rehash($usuario['password'], PASSWORD_DEFAULT)) {
        $nuevoHash = password_hash($password, PASSWORD_DEFAULT);
        $actualizar = $pdo->prepare('UPDATE usuario SET password = :password WHERE idusuario = :idusuario');
        $actualizar->execute([
            'password' => $nuevoHash,
            'idusuario' => $usuario['idusuario'],
        ]);
    }

    iniciarSesionSegura();
    session_regenerate_id(true);
    $_SESSION['usuario'] = [
        'id' => (int) $usuario['idusuario'],
        'nombre' => $usuario['nombre'],
        'correo' => $usuario['correo'],
        'rol' => $usuario['nombreRol'],
    ];

    responderJson([
        'ok' => true,
        'mensaje' => 'Inicio de sesión correcto.',
        'redirect' => $rutaPanel,
        'usuario' => [
            'nombre' => $usuario['nombre'],
            'rol' => $usuario['nombreRol'],
        ],
    ]);
} catch (PDOException $error) {
    error_log('Error de autenticación con la base de datos: ' . $error->getMessage());
    responderJson(['ok' => false, 'mensaje' => 'No se pudo conectar con la base de datos. Verifica su configuración.'], 500);
}
