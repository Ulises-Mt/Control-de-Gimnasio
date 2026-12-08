<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';
$usuario = requerirRol(['Administrador'], 'No tienes permiso para gestionar membresías.', true);
validarMetodoYCsrf(['GET', 'POST']);

function enteroMembresia(string $campo, int $minimo = 1): int|false
{
    $valor = $_POST[$campo] ?? null;
    if (!is_string($valor)) {
        return false;
    }

    return filter_var($valor, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimo]]);
}

try {
    require_once __DIR__ . '/conexion.php';

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $pagoTieneSocio = $pdo->query(
            "SHOW COLUMNS FROM pagos LIKE 'cliente_idcliente'"
        )->fetchColumn() !== false;

        $planes = $pdo->query(
            'SELECT idplan, nombreplan, costo, duracionDias
             FROM planesMembresia
             ORDER BY nombreplan ASC, idplan ASC'
        )->fetchAll();

        $socios = $pdo->query(
            "SELECT idcliente, nombre, apellidos
             FROM cliente
             ORDER BY estado = 'Activo' DESC, nombre ASC, apellidos ASC"
        )->fetchAll();

        $membresias = $pdo->query(
            "SELECT
                m.idmembresia,
                m.fechaInicio,
                m.fechaVencimiento,
                m.estadoMembresia,
                c.idcliente,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', c.nombre, c.apellidos)), ''), 'Socio sin nombre') AS socio,
                p.nombreplan AS plan
             FROM membresia AS m
             INNER JOIN cliente AS c ON c.idcliente = m.cliente_idcliente
             INNER JOIN planesMembresia AS p ON p.idplan = m.planesMembresia_idplan
             ORDER BY m.idmembresia DESC
             LIMIT 200"
        )->fetchAll();

        $consultaPagos = $pagoTieneSocio
            ? "SELECT
                    p.idpagos,
                    p.montoPagado,
                    p.fechaPago,
                    p.metodoPago,
                    p.cliente_idcliente AS idcliente,
                    COALESCE(NULLIF(TRIM(CONCAT_WS(' ', c.nombre, c.apellidos)), ''), 'Sin socio asociado') AS socio,
                    u.nombre AS registradoPor
               FROM pagos AS p
               LEFT JOIN cliente AS c ON c.idcliente = p.cliente_idcliente
               INNER JOIN usuario AS u ON u.idusuario = p.usuario_idusuario
               ORDER BY p.fechaPago DESC, p.idpagos DESC
               LIMIT 200"
            : "SELECT
                    p.idpagos,
                    p.montoPagado,
                    p.fechaPago,
                    p.metodoPago,
                    NULL AS idcliente,
                    'Sin socio asociado' AS socio,
                    u.nombre AS registradoPor
               FROM pagos AS p
               INNER JOIN usuario AS u ON u.idusuario = p.usuario_idusuario
               ORDER BY p.fechaPago DESC, p.idpagos DESC
               LIMIT 200";
        $pagos = $pdo->query($consultaPagos)->fetchAll();

        responderJson([
            'ok' => true,
            'planes' => $planes,
            'socios' => $socios,
            'membresias' => $membresias,
            'pagos' => $pagos,
            'limiteHistorial' => 200,
            'pagosVinculadosASocio' => $pagoTieneSocio,
        ]);
    }

    $accion = $_POST['accion'] ?? '';
    if (!is_string($accion)) {
        responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
    }

    if (in_array($accion, ['crearPlan', 'editarPlan'], true)) {
        $nombre = $_POST['nombreplan'] ?? '';
        $costo = $_POST['costo'] ?? '';
        $duracion = enteroMembresia('duracionDias');
        $idPlan = $accion === 'editarPlan' ? enteroMembresia('idplan') : null;

        if ($accion === 'editarPlan' && $idPlan === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un tipo de membresía válido para editar.'], 400);
        }
        if (!is_string($nombre) || trim($nombre) === '' || mb_strlen(trim($nombre), 'UTF-8') > 45) {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa un nombre de plan de hasta 45 caracteres.'], 400);
        }
        if (!is_string($costo) || !is_numeric($costo) || (float) $costo <= 0 || (float) $costo > 99999999) {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa un costo mayor que cero y dentro del límite permitido.'], 400);
        }
        if ($duracion === false || $duracion > 3650) {
            responderJson(['ok' => false, 'mensaje' => 'La duración debe ser de 1 a 3650 días.'], 400);
        }

        if ($accion === 'crearPlan') {
            $guardarPlan = $pdo->prepare(
                'INSERT INTO planesMembresia (nombreplan, costo, duracionDias)
                 VALUES (:nombre, :costo, :duracion)'
            );
        } else {
            $guardarPlan = $pdo->prepare(
                'UPDATE planesMembresia
                 SET nombreplan = :nombre, costo = :costo, duracionDias = :duracion
                 WHERE idplan = :id'
            );
        }
        $parametrosPlan = [
            'nombre' => trim($nombre),
            'costo' => (float) $costo,
            'duracion' => $duracion,
        ];
        if ($accion === 'editarPlan') {
            $parametrosPlan['id'] = $idPlan;
        }
        $guardarPlan->execute($parametrosPlan);

        if ($accion === 'editarPlan' && $guardarPlan->rowCount() === 0) {
            $existe = $pdo->prepare('SELECT 1 FROM planesMembresia WHERE idplan = :id');
            $existe->execute(['id' => $idPlan]);
            if (!$existe->fetchColumn()) {
                responderJson(['ok' => false, 'mensaje' => 'No se encontró el tipo de membresía seleccionado.'], 404);
            }
        }

        responderJson([
            'ok' => true,
            'mensaje' => $accion === 'editarPlan'
                ? 'Tipo de membresía actualizado.'
                : 'Tipo de membresía agregado.',
        ]);
    }

    if ($accion === 'eliminarPlan') {
        $idPlan = enteroMembresia('idplan');
        if ($idPlan === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un tipo de membresía válido.'], 400);
        }

        $usos = $pdo->prepare(
            'SELECT COUNT(*) FROM membresia WHERE planesMembresia_idplan = :id'
        );
        $usos->execute(['id' => $idPlan]);
        if ((int) $usos->fetchColumn() > 0) {
            responderJson([
                'ok' => false,
                'mensaje' => 'No se puede eliminar este tipo porque ya está asociado a membresías. Puedes editarlo para futuras asignaciones; el historial se conserva.',
            ], 409);
        }

        $eliminarPlan = $pdo->prepare('DELETE FROM planesMembresia WHERE idplan = :id');
        $eliminarPlan->execute(['id' => $idPlan]);
        if ($eliminarPlan->rowCount() === 0) {
            responderJson(['ok' => false, 'mensaje' => 'No se encontró el tipo de membresía seleccionado.'], 404);
        }

        responderJson(['ok' => true, 'mensaje' => 'Tipo de membresía eliminado.']);
    }

    if ($accion === 'crearMembresia') {
        $idSocio = enteroMembresia('idcliente');
        $idPlan = enteroMembresia('idplan');
        $metodo = $_POST['metodoPago'] ?? 'Efectivo';
        $metodosPermitidos = ['Efectivo', 'Tarjeta', 'Transferencia', 'Otro'];

        if ($idSocio === false || $idPlan === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un socio y un tipo de membresía válidos.'], 400);
        }
        if (!is_string($metodo) || !in_array($metodo, $metodosPermitidos, true)) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un método de pago válido.'], 400);
        }

        $pagoTieneSocio = $pdo->query(
            "SHOW COLUMNS FROM pagos LIKE 'cliente_idcliente'"
        )->fetchColumn() !== false;
        $pagoTieneRef = $pdo->query(
            "SHOW COLUMNS FROM pagos LIKE 'referencia'"
        )->fetchColumn() !== false;

        $pdo->beginTransaction();
        $consultaSocio = $pdo->prepare('SELECT idcliente FROM cliente WHERE idcliente = :id FOR UPDATE');
        $consultaSocio->execute(['id' => $idSocio]);
        if (!$consultaSocio->fetchColumn()) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'mensaje' => 'No se encontró el socio seleccionado.'], 404);
        }

        $consultaPlan = $pdo->prepare('SELECT idplan, nombreplan, costo FROM planesMembresia WHERE idplan = :id');
        $consultaPlan->execute(['id' => $idPlan]);
        $plan = $consultaPlan->fetch();
        if ($plan === false) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'mensaje' => 'No se encontró el tipo de membresía seleccionado.'], 404);
        }

        $consultaActiva = $pdo->prepare(
            "SELECT 1
             FROM membresia
             WHERE cliente_idcliente = :idcliente
               AND estadoMembresia = 'Activa'
               AND fechaVencimiento >= CURDATE()
             LIMIT 1"
        );
        $consultaActiva->execute(['idcliente' => $idSocio]);
        if ($consultaActiva->fetchColumn()) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'mensaje' => 'El socio ya tiene una membresía vigente.'], 409);
        }

        $insertarMembresia = $pdo->prepare(
            'INSERT INTO membresia (cliente_idcliente, planesMembresia_idplan)
             VALUES (:idcliente, :idplan)'
        );
        $insertarMembresia->execute(['idcliente' => $idSocio, 'idplan' => $idPlan]);
        $idMembresia = (int) $pdo->lastInsertId();

        $pdo->prepare("UPDATE cliente SET estado = 'Activo' WHERE idcliente = :id")
            ->execute(['id' => $idSocio]);

        $costoPlan = (float) ($plan['costo'] ?? 0);
        if ($costoPlan > 0) {
            if ($pagoTieneSocio && $pagoTieneRef) {
                $pdo->prepare(
                    'INSERT INTO pagos (montoPagado, fechaPago, metodoPago, referencia, usuario_idusuario, cliente_idcliente)
                     VALUES (:monto, CURDATE(), :metodo, :referencia, :idusuario, :idcliente)'
                )->execute([
                    'monto' => $costoPlan,
                    'metodo' => $metodo,
                    'referencia' => 'MEM-' . $idMembresia,
                    'idusuario' => (int) ($usuario['id'] ?? 0),
                    'idcliente' => $idSocio,
                ]);
            } elseif ($pagoTieneSocio) {
                $pdo->prepare(
                    'INSERT INTO pagos (montoPagado, fechaPago, metodoPago, usuario_idusuario, cliente_idcliente)
                     VALUES (:monto, CURDATE(), :metodo, :idusuario, :idcliente)'
                )->execute([
                    'monto' => $costoPlan,
                    'metodo' => $metodo,
                    'idusuario' => (int) ($usuario['id'] ?? 0),
                    'idcliente' => $idSocio,
                ]);
            } else {
                $pdo->prepare(
                    'INSERT INTO pagos (montoPagado, fechaPago, metodoPago, usuario_idusuario)
                     VALUES (:monto, CURDATE(), :metodo, :idusuario)'
                )->execute([
                    'monto' => $costoPlan,
                    'metodo' => $metodo,
                    'idusuario' => (int) ($usuario['id'] ?? 0),
                ]);
            }
        }

        $pdo->commit();

        responderJson(['ok' => true, 'mensaje' => 'Membresía asignada y pago registrado correctamente.']);
    }

    if ($accion === 'cancelarMembresia') {
        $idMembresia = enteroMembresia('idmembresia');
        if ($idMembresia === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona una membresía válida.'], 400);
        }

        $cancelar = $pdo->prepare(
            "UPDATE membresia
             SET estadoMembresia = 'Cancelada'
             WHERE idmembresia = :id AND estadoMembresia = 'Activa'"
        );
        $cancelar->execute(['id' => $idMembresia]);

        if ($cancelar->rowCount() === 0) {
            $existe = $pdo->prepare('SELECT estadoMembresia FROM membresia WHERE idmembresia = :id');
            $existe->execute(['id' => $idMembresia]);
            $estado = $existe->fetchColumn();
            if ($estado === false) {
                responderJson(['ok' => false, 'mensaje' => 'No se encontró la membresía seleccionada.'], 404);
            }
            responderJson(['ok' => false, 'mensaje' => 'La membresía ya no está activa.'], 409);
        }

        responderJson(['ok' => true, 'mensaje' => 'Membresía cancelada; el historial se conservó.']);
    }

    if ($accion === 'registrarPago') {
        $pagoTieneSocio = $pdo->query(
            "SHOW COLUMNS FROM pagos LIKE 'cliente_idcliente'"
        )->fetchColumn() !== false;
        if (!$pagoTieneSocio) {
            responderJson([
                'ok' => false,
                'mensaje' => 'La base aún no relaciona los pagos con los socios. Ejecuta database/actualizar_pagos_socio.sql y vuelve a intentarlo.',
            ], 503);
        }

        $idSocio = enteroMembresia('idcliente');
        $monto = $_POST['monto'] ?? '';
        $metodo = $_POST['metodoPago'] ?? '';
        $metodosPermitidos = ['Efectivo', 'Tarjeta', 'Transferencia', 'Otro'];

        if ($idSocio === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un socio válido para registrar el pago.'], 400);
        }
        if (!is_string($monto) || !is_numeric($monto) || (float) $monto <= 0 || (float) $monto > 99999999) {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa un monto mayor que cero y dentro del límite permitido.'], 400);
        }
        if (!is_string($metodo) || !in_array($metodo, $metodosPermitidos, true)) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un método de pago válido.'], 400);
        }

        $consultaSocio = $pdo->prepare('SELECT 1 FROM cliente WHERE idcliente = :id');
        $consultaSocio->execute(['id' => $idSocio]);
        if (!$consultaSocio->fetchColumn()) {
            responderJson(['ok' => false, 'mensaje' => 'No se encontró el socio seleccionado.'], 404);
        }

        $insertarPago = $pdo->prepare(
            'INSERT INTO pagos (montoPagado, fechaPago, metodoPago, usuario_idusuario, cliente_idcliente)
             VALUES (:monto, CURDATE(), :metodo, :idusuario, :idcliente)'
        );
        $insertarPago->execute([
            'monto' => (float) $monto,
            'metodo' => $metodo,
            'idusuario' => (int) ($usuario['id'] ?? 0),
            'idcliente' => $idSocio,
        ]);

        responderJson(['ok' => true, 'mensaje' => 'Pago registrado en el historial del socio.']);
    }

    responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
} catch (PDOException $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Error al gestionar membresías: ' . $error->getMessage());
    if (($accion ?? null) === 'eliminarPlan' && $error->getCode() === '23000') {
        responderJson([
            'ok' => false,
            'mensaje' => 'No se puede eliminar este tipo porque ya está asociado a membresías. El historial se conservó.',
        ], 409);
    }
    responderJson(['ok' => false, 'mensaje' => 'No se pudo completar la operación. Verifica la conexión y la estructura de la base de datos.'], 500);
}
