<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';
requerirRol(['Administrador'], 'No tienes permiso para gestionar socios.');
validarMetodoYCsrf(['GET', 'POST']);

function textoSocio(string $campo, int $maximo, bool $requerido = false): ?string
{
    $entrada = $_POST[$campo] ?? '';

    if (!is_string($entrada)) {
        responderJson(['ok' => false, 'mensaje' => 'Los datos enviados no tienen un formato válido.'], 400);
    }

    $valor = trim($entrada);

    if ($requerido && $valor === '') {
        responderJson(['ok' => false, 'mensaje' => 'Completa los campos obligatorios del socio.'], 400);
    }
    if (mb_strlen($valor, 'UTF-8') > $maximo) {
        responderJson(['ok' => false, 'mensaje' => "El campo {$campo} excede el máximo permitido de {$maximo} caracteres."], 400);
    }

    return $valor === '' ? null : $valor;
}

try {
    require_once __DIR__ . '/conexion.php';

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $socios = $pdo->query(
            "SELECT
                c.idcliente,
                c.nombre,
                c.apellidos,
                c.telefono,
                c.correo,
                c.fechaRegistro,
                c.estado,
                p.foto,
                p.contactoEmergencia,
                p.telefonoEmergencia,
                p.relacionEmergencia,
                p.pesoKg,
                p.alturaCm,
                p.padecimientos
            FROM cliente AS c
            LEFT JOIN perfilCliente AS p ON p.cliente_idcliente = c.idcliente
            ORDER BY c.idcliente DESC"
        )->fetchAll();
        $socios = array_map(
            static function (array $socio): array {
                $socio['foto'] = $socio['foto'] !== null;
                return $socio;
            },
            $socios
        );

        responderJson(['ok' => true, 'socios' => $socios]);
    }

    $accion = $_POST['accion'] ?? '';
    $idEntrada = $_POST['idcliente'] ?? null;
    $idSocio = is_string($idEntrada)
        ? filter_var($idEntrada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;

    if (!is_string($accion)) {
        responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
    }

    if (in_array($accion, ['baja', 'reactivar'], true)) {
        if ($idSocio === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un socio válido.'], 400);
        }

        $estado = $accion === 'baja' ? 'Inactivo' : 'Activo';
        $actualizar = $pdo->prepare('UPDATE cliente SET estado = :estado WHERE idcliente = :id');
        $actualizar->execute(['estado' => $estado, 'id' => $idSocio]);

        if ($actualizar->rowCount() === 0) {
            $existe = $pdo->prepare('SELECT 1 FROM cliente WHERE idcliente = :id');
            $existe->execute(['id' => $idSocio]);
            if (!$existe->fetchColumn()) {
                responderJson(['ok' => false, 'mensaje' => 'No se encontró el socio seleccionado.'], 404);
            }
        }

        responderJson(['ok' => true, 'mensaje' => $estado === 'Activo' ? 'Socio reactivado.' : 'Socio dado de baja.']);
    }

    if (!in_array($accion, ['crear', 'actualizar'], true)) {
        responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
    }
    if ($accion === 'actualizar' && $idSocio === false) {
        responderJson(['ok' => false, 'mensaje' => 'Selecciona un socio válido para editar.'], 400);
    }

    $nombre = textoSocio('nombre', 45, true);
    $apellidos = textoSocio('apellidos', 100, true);
    $telefono = textoSocio('telefono', 45);
    $correo = textoSocio('correo', 45);
    $contactoEmergencia = textoSocio('contactoEmergencia', 100);
    $telefonoEmergencia = textoSocio('telefonoEmergencia', 45);
    $relacionEmergencia = textoSocio('relacionEmergencia', 45);
    $padecimientos = textoSocio('padecimientos', 3000);
    $password = $_POST['password'] ?? '';

    if ($correo !== null && filter_var($correo, FILTER_VALIDATE_EMAIL) === false) {
        responderJson(['ok' => false, 'mensaje' => 'Ingresa un correo electrónico válido.'], 400);
    }
    if (!is_string($password)) {
        responderJson(['ok' => false, 'mensaje' => 'La contraseña no tiene un formato válido.'], 400);
    }
    if ($accion === 'crear' && ($correo === null || $password === '')) {
        responderJson(['ok' => false, 'mensaje' => 'El correo y la contraseña son obligatorios para crear la cuenta de acceso.'], 400);
    }
    if ($password !== '' && (strlen($password) < 8 || strlen($password) > 4096)) {
        responderJson(['ok' => false, 'mensaje' => 'La contraseña debe tener entre 8 y 4096 caracteres.'], 400);
    }

    $peso = $_POST['pesoKg'] ?? '';
    $altura = $_POST['alturaCm'] ?? '';
    foreach (['pesoKg' => [$peso, 1, 500], 'alturaCm' => [$altura, 30, 250]] as $campo => [$valor, $minimo, $maximo]) {
        if ($valor !== '' && (!is_numeric($valor) || (float) $valor < $minimo || (float) $valor > $maximo)) {
            responderJson(['ok' => false, 'mensaje' => "El campo {$campo} está fuera del rango permitido."], 400);
        }
    }

    $fotoNueva = guardarFotoSocioArchivo();
    $fotoAnterior = null;
    $pdo->beginTransaction();

    if ($accion === 'crear') {
        $insertar = $pdo->prepare(
            'INSERT INTO cliente (nombre, apellidos, telefono, correo, estado)
             VALUES (:nombre, :apellidos, :telefono, :correo, "Activo")'
        );
        $insertar->execute([
            'nombre' => $nombre,
            'apellidos' => $apellidos,
            'telefono' => $telefono,
            'correo' => $correo,
        ]);
        $idSocio = (int) $pdo->lastInsertId();
        $correoActual = null;
        $usuarioNormal = null;
    } else {
        $consultaSocio = $pdo->prepare(
            'SELECT c.correo AS correo_actual, p.foto
             FROM cliente AS c
             LEFT JOIN perfilCliente AS p ON p.cliente_idcliente = c.idcliente
             WHERE c.idcliente = :id'
        );
        $consultaSocio->execute(['id' => $idSocio]);
        $socioActual = $consultaSocio->fetch();

        if ($socioActual === false) {
            $pdo->rollBack();
            eliminarFotoSocioArchivo($fotoNueva);
            responderJson(['ok' => false, 'mensaje' => 'No se encontró el socio seleccionado.'], 404);
        }
        $correoActual = $socioActual['correo_actual'];
        $fotoAnterior = $socioActual['foto'];

        $usuarioNormal = null;
        if ($correoActual !== null) {
            $buscarUsuario = $pdo->prepare(
                "SELECT u.idusuario
                 FROM usuario AS u
                 INNER JOIN roles AS r ON r.idrole = u.roles_idrole
                 WHERE u.correo = :correo AND r.nombreRol = 'Normal'"
            );
            $buscarUsuario->execute(['correo' => $correoActual]);
            $usuariosEncontrados = $buscarUsuario->fetchAll(PDO::FETCH_COLUMN);
            if (count($usuariosEncontrados) > 1) {
                $pdo->rollBack();
                eliminarFotoSocioArchivo($fotoNueva);
                responderJson(['ok' => false, 'mensaje' => 'Hay más de una cuenta normal con el correo actual. Revisa los usuarios duplicados antes de editar.'], 409);
            }
            $usuarioNormal = $usuariosEncontrados[0] ?? null;
        }

        $actualizar = $pdo->prepare(
            'UPDATE cliente
             SET nombre = :nombre, apellidos = :apellidos, telefono = :telefono, correo = :correo
             WHERE idcliente = :id'
        );
        $actualizar->execute([
            'nombre' => $nombre,
            'apellidos' => $apellidos,
            'telefono' => $telefono,
            'correo' => $correo,
            'id' => $idSocio,
        ]);
    }

    if ($usuarioNormal !== null && $correo === null) {
        $pdo->rollBack();
        eliminarFotoSocioArchivo($fotoNueva);
        responderJson(['ok' => false, 'mensaje' => 'El correo no puede quedar vacío porque se usa para iniciar sesión.'], 400);
    }
    if ($usuarioNormal === null && $password !== '' && $correo === null) {
        $pdo->rollBack();
        eliminarFotoSocioArchivo($fotoNueva);
        responderJson(['ok' => false, 'mensaje' => 'Ingresa un correo para crear la cuenta de acceso.'], 400);
    }

    if ($correo !== null) {
        $consultaCorreo = $pdo->prepare(
            'SELECT idusuario FROM usuario WHERE correo = :correo'
            . ($usuarioNormal !== null ? ' AND idusuario <> :idusuario' : '')
            . ' LIMIT 1'
        );
        $parametrosCorreo = ['correo' => $correo];
        if ($usuarioNormal !== null) {
            $parametrosCorreo['idusuario'] = $usuarioNormal;
        }
        $consultaCorreo->execute($parametrosCorreo);

        if ($consultaCorreo->fetchColumn() !== false) {
            $pdo->rollBack();
            eliminarFotoSocioArchivo($fotoNueva);
            responderJson(['ok' => false, 'mensaje' => 'Ese correo ya está asociado a otra cuenta. Usa un correo diferente.'], 409);
        }
    }

    if ($accion === 'crear' || ($usuarioNormal === null && $password !== '')) {
        $consultaRol = $pdo->prepare("SELECT idrole FROM roles WHERE nombreRol = 'Normal' LIMIT 1");
        $consultaRol->execute();
        $idRolNormal = $consultaRol->fetchColumn();

        if ($idRolNormal === false) {
            $pdo->rollBack();
            eliminarFotoSocioArchivo($fotoNueva);
            responderJson(['ok' => false, 'mensaje' => 'No está configurado el rol Normal en la base de datos.'], 500);
        }

        $insertarUsuario = $pdo->prepare(
            'INSERT INTO usuario (nombre, correo, password, roles_idrole)
             VALUES (:nombre, :correo, :password, :rol)'
        );
        $insertarUsuario->execute([
            'nombre' => mb_substr(trim($nombre . ' ' . $apellidos), 0, 100, 'UTF-8'),
            'correo' => $correo,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'rol' => $idRolNormal,
        ]);
    } elseif ($usuarioNormal !== null) {
        $sqlUsuario = 'UPDATE usuario SET nombre = :nombre, correo = :correo';
        $parametrosUsuario = [
            'nombre' => mb_substr(trim($nombre . ' ' . $apellidos), 0, 100, 'UTF-8'),
            'correo' => $correo,
            'idusuario' => $usuarioNormal,
        ];
        if ($password !== '') {
            $sqlUsuario .= ', password = :password';
            $parametrosUsuario['password'] = password_hash($password, PASSWORD_DEFAULT);
        }
        $sqlUsuario .= ' WHERE idusuario = :idusuario';
        $pdo->prepare($sqlUsuario)->execute($parametrosUsuario);
    }

    $foto = $fotoNueva ?? ($fotoAnterior ?: null);
    $perfil = $pdo->prepare(
        'INSERT INTO perfilCliente
            (cliente_idcliente, foto, contactoEmergencia, telefonoEmergencia, relacionEmergencia, pesoKg, alturaCm, padecimientos)
         VALUES
            (:id, :foto, :contacto, :telefono, :relacion, :peso, :altura, :padecimientos)
         ON DUPLICATE KEY UPDATE
            foto = VALUES(foto),
            contactoEmergencia = VALUES(contactoEmergencia),
            telefonoEmergencia = VALUES(telefonoEmergencia),
            relacionEmergencia = VALUES(relacionEmergencia),
            pesoKg = VALUES(pesoKg),
            alturaCm = VALUES(alturaCm),
            padecimientos = VALUES(padecimientos)'
    );
    $perfil->execute([
        'id' => $idSocio,
        'foto' => $foto,
        'contacto' => $contactoEmergencia,
        'telefono' => $telefonoEmergencia,
        'relacion' => $relacionEmergencia,
        'peso' => $peso === '' ? null : $peso,
        'altura' => $altura === '' ? null : $altura,
        'padecimientos' => $padecimientos,
    ]);

    $pdo->commit();
    if ($fotoNueva !== null && is_string($fotoAnterior)) {
        eliminarFotoSocioArchivo($fotoAnterior);
    }

    $mensaje = $accion === 'crear'
        ? 'Socio registrado correctamente. Ya puede iniciar sesión con su correo y contraseña.'
        : 'Datos del socio actualizados.';
    responderJson(['ok' => true, 'mensaje' => $mensaje]);
} catch (PDOException $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (isset($fotoNueva) && $fotoNueva !== null) {
        eliminarFotoSocioArchivo($fotoNueva);
    }
    error_log('Error al gestionar socios: ' . $error->getMessage());
    responderJson(['ok' => false, 'mensaje' => 'No se pudo guardar la información. Verifica que hayas aplicado la migración de gestión de socios y que la base de datos esté disponible.'], 500);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (isset($fotoNueva) && $fotoNueva !== null) {
        eliminarFotoSocioArchivo($fotoNueva);
    }
    error_log('Error inesperado al gestionar socios: ' . $error->getMessage());
    responderJson(['ok' => false, 'mensaje' => 'Ocurrió un error inesperado al gestionar el socio.'], 500);
}
