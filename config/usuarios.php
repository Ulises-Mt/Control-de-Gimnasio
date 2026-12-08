<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';
$usuario = requerirRol(['Administrador'], 'No tienes permiso para gestionar usuarios.');
validarMetodoYCsrf(['GET', 'POST']);

try {
    require_once __DIR__ . '/conexion.php';

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $listaUsuarios = $pdo->query(
            "SELECT u.idusuario, u.nombre, u.correo, r.nombreRol, r.idrole
             FROM usuario AS u
             INNER JOIN roles AS r ON r.idrole = u.roles_idrole
             ORDER BY u.idusuario ASC"
        )->fetchAll();

        $roles = $pdo->query(
            "SELECT idrole, nombreRol FROM roles ORDER BY idrole ASC"
        )->fetchAll();

        responderJson([
            'ok' => true,
            'usuarios' => $listaUsuarios,
            'roles' => $roles,
        ]);
    }

    $accion = $_POST['accion'] ?? '';
    if (!is_string($accion)) {
        responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
    }

    if ($accion === 'crearUsuario') {
        $nombre = trim($_POST['nombre'] ?? '');
        $correo = trim($_POST['correo'] ?? '');
        $password = $_POST['password'] ?? '';
        $idRol = $_POST['idrole'] ?? null;
        $idRol = is_string($idRol)
            ? filter_var($idRol, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 100) {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa un nombre de hasta 100 caracteres.'], 400);
        }
        if ($correo === '' || filter_var($correo, FILTER_VALIDATE_EMAIL) === false || strlen($correo) > 100) {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa un correo electrónico válido.'], 400);
        }
        if (!is_string($password) || strlen($password) < 8 || strlen($password) > 4096) {
            responderJson(['ok' => false, 'mensaje' => 'La contraseña debe tener entre 8 y 4096 caracteres.'], 400);
        }
        if ($idRol === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un rol válido.'], 400);
        }

        $rolExiste = $pdo->prepare('SELECT 1 FROM roles WHERE idrole = :id');
        $rolExiste->execute(['id' => $idRol]);
        if (!$rolExiste->fetchColumn()) {
            responderJson(['ok' => false, 'mensaje' => 'El rol seleccionado no existe.'], 404);
        }

        $correoDuplicado = $pdo->prepare('SELECT 1 FROM usuario WHERE correo = :correo LIMIT 1');
        $correoDuplicado->execute(['correo' => $correo]);
        if ($correoDuplicado->fetchColumn()) {
            responderJson(['ok' => false, 'mensaje' => 'Ya existe un usuario con ese correo.'], 409);
        }

        $insertar = $pdo->prepare(
            'INSERT INTO usuario (nombre, correo, password, roles_idrole)
             VALUES (:nombre, :correo, :password, :idrole)'
        );
        $insertar->execute([
            'nombre' => $nombre,
            'correo' => $correo,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'idrole' => $idRol,
        ]);

        responderJson(['ok' => true, 'mensaje' => 'Usuario creado correctamente.']);
    }

    if ($accion === 'editarUsuario') {
        $idUsuario = $_POST['idusuario'] ?? null;
        $idUsuario = is_string($idUsuario)
            ? filter_var($idUsuario, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if ($idUsuario === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un usuario válido.'], 400);
        }

        $nombre = trim($_POST['nombre'] ?? '');
        $correo = trim($_POST['correo'] ?? '');
        $password = $_POST['password'] ?? '';
        $idRol = $_POST['idrole'] ?? null;
        $idRol = is_string($idRol)
            ? filter_var($idRol, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 100) {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa un nombre de hasta 100 caracteres.'], 400);
        }
        if ($correo === '' || filter_var($correo, FILTER_VALIDATE_EMAIL) === false || strlen($correo) > 100) {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa un correo electrónico válido.'], 400);
        }
        if ($idRol === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un rol válido.'], 400);
        }
        if ($password !== '' && (strlen($password) < 8 || strlen($password) > 4096)) {
            responderJson(['ok' => false, 'mensaje' => 'La contraseña debe tener entre 8 y 4096 caracteres.'], 400);
        }

        $existeUsuario = $pdo->prepare('SELECT 1 FROM usuario WHERE idusuario = :id');
        $existeUsuario->execute(['id' => $idUsuario]);
        if (!$existeUsuario->fetchColumn()) {
            responderJson(['ok' => false, 'mensaje' => 'No se encontró el usuario seleccionado.'], 404);
        }

        $correoDuplicado = $pdo->prepare('SELECT 1 FROM usuario WHERE correo = :correo AND idusuario <> :idusuario LIMIT 1');
        $correoDuplicado->execute(['correo' => $correo, 'idusuario' => $idUsuario]);
        if ($correoDuplicado->fetchColumn()) {
            responderJson(['ok' => false, 'mensaje' => 'Ya existe otro usuario con ese correo.'], 409);
        }

        $sql = 'UPDATE usuario SET nombre = :nombre, correo = :correo, roles_idrole = :idrole';
        $params = [
            'nombre' => $nombre,
            'correo' => $correo,
            'idrole' => $idRol,
            'idusuario' => $idUsuario,
        ];
        if ($password !== '') {
            $sql .= ', password = :password';
            $params['password'] = password_hash($password, PASSWORD_DEFAULT);
        }
        $sql .= ' WHERE idusuario = :idusuario';
        $pdo->prepare($sql)->execute($params);

        responderJson(['ok' => true, 'mensaje' => 'Usuario actualizado correctamente.']);
    }

    if ($accion === 'eliminarUsuario') {
        $idUsuario = $_POST['idusuario'] ?? null;
        $idUsuario = is_string($idUsuario)
            ? filter_var($idUsuario, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if ($idUsuario === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un usuario válido.'], 400);
        }

        // Impide que el administrador elimine su propia cuenta activa
        if ($idUsuario === (int) $usuario['id']) {
            responderJson(['ok' => false, 'mensaje' => 'No puedes eliminar tu propia cuenta.'], 409);
        }

        $eliminar = $pdo->prepare('DELETE FROM usuario WHERE idusuario = :id');
        $eliminar->execute(['id' => $idUsuario]);

        if ($eliminar->rowCount() === 0) {
            responderJson(['ok' => false, 'mensaje' => 'No se encontró el usuario seleccionado.'], 404);
        }

        responderJson(['ok' => true, 'mensaje' => 'Usuario eliminado correctamente.']);
    }

    responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
} catch (PDOException $error) {
    error_log('Error al gestionar usuarios: ' . $error->getMessage());
    if ($error->getCode() === '23000') {
        responderJson(['ok' => false, 'mensaje' => 'No se puede eliminar el usuario porque tiene registros asociados (como pagos). Puedes editar su cuenta en lugar de eliminarla.'], 409);
    }
    responderJson(['ok' => false, 'mensaje' => 'No se pudo completar la operación. Verifica la conexión con la base de datos.'], 500);
}
