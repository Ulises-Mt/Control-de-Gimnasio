<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';
requerirRol(['Administrador'], 'No tienes permiso para gestionar accesos.');
validarMetodoYCsrf(['GET', 'POST']);

try {
    require_once __DIR__ . '/conexion.php';

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $socios = $pdo->query(
            "SELECT idcliente, nombre, apellidos
             FROM cliente
             WHERE estado = 'Activo'
             ORDER BY nombre ASC, apellidos ASC"
        )->fetchAll();

        $asistencias = $pdo->query(
            "SELECT
                a.idasistencia,
                a.fechaHoraEntrada,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', c.nombre, c.apellidos)), ''), 'Socio sin nombre') AS socio,
                c.idcliente
             FROM asistencia AS a
             INNER JOIN cliente AS c ON c.idcliente = a.cliente_idcliente
             ORDER BY a.fechaHoraEntrada DESC
             LIMIT 500"
        )->fetchAll();

        responderJson([
            'ok' => true,
            'socios' => $socios,
            'asistencias' => $asistencias,
            'limite' => 500,
        ]);
    }

    $accion = $_POST['accion'] ?? '';

    if ($accion === 'registrarEntrada') {
        $idSocio = $_POST['idcliente'] ?? null;
        $idSocio = is_string($idSocio)
            ? filter_var($idSocio, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;

        if ($idSocio === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un socio válido.'], 400);
        }

        $consultaSocio = $pdo->prepare('SELECT 1 FROM cliente WHERE idcliente = :id');
        $consultaSocio->execute(['id' => $idSocio]);
        if (!$consultaSocio->fetchColumn()) {
            responderJson(['ok' => false, 'mensaje' => 'No se encontró el socio seleccionado.'], 404);
        }

        try {
            $insertar = $pdo->prepare(
                'INSERT INTO asistencia (cliente_idcliente) VALUES (:idcliente)'
            );
            $insertar->execute(['idcliente' => $idSocio]);
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'membresía activa vigente')) {
                responderJson(['ok' => false, 'mensaje' => 'El socio no tiene una membresía activa vigente. No se puede registrar la entrada.'], 409);
            }
            throw $e;
        }

        responderJson(['ok' => true, 'mensaje' => 'Entrada registrada correctamente.']);
    }

    responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
} catch (PDOException $error) {
    error_log('Error al gestionar accesos: ' . $error->getMessage());
    responderJson(['ok' => false, 'mensaje' => 'No se pudo completar la operación. Verifica la conexión con la base de datos.'], 500);
}
