<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';
validarMetodoYCsrf(['GET']);
$usuario = requerirRol(['Normal', 'Administrador'], 'No tienes permiso para consultar este comprobante.');

$idPago = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($idPago === false || $idPago === null) {
    responderJson(['ok' => false, 'mensaje' => 'Folio de pago no válido.'], 400);
}

try {
    require_once __DIR__ . '/conexion.php';

    $pagoTieneSocio = $pdo->query("SHOW COLUMNS FROM pagos LIKE 'cliente_idcliente'")->fetchColumn() !== false;
    if (!$pagoTieneSocio) {
        responderJson(['ok' => false, 'mensaje' => 'Comprobante no disponible.'], 404);
    }

    $pagoTieneRef = $pdo->query("SHOW COLUMNS FROM pagos LIKE 'referencia'")->fetchColumn() !== false;
    $colRef = $pagoTieneRef ? ', p.referencia' : ', NULL AS referencia';

    $stmt = $pdo->prepare(
        "SELECT
            p.idpagos,
            p.montoPagado,
            p.fechaPago,
            p.metodoPago
            {$colRef},
            p.cliente_idcliente,
            c.correo AS correoCliente,
            COALESCE(NULLIF(TRIM(CONCAT_WS(' ', c.nombre, c.apellidos)), ''), 'Socio') AS socio,
            u.nombre AS registradoPor
         FROM pagos AS p
         LEFT JOIN cliente AS c ON c.idcliente = p.cliente_idcliente
         INNER JOIN usuario AS u ON u.idusuario = p.usuario_idusuario
         WHERE p.idpagos = :id
         LIMIT 1"
    );
    $stmt->execute(['id' => $idPago]);
    $pago = $stmt->fetch();

    if ($pago === false) {
        responderJson(['ok' => false, 'mensaje' => 'No se encontró el pago solicitado.'], 404);
    }

    if (($usuario['rol'] ?? null) === 'Normal') {
        $correoSesion = mb_strtolower((string) ($usuario['correo'] ?? ''), 'UTF-8');
        $correoPago = mb_strtolower((string) ($pago['correoCliente'] ?? ''), 'UTF-8');
        if ($correoSesion === '' || $correoSesion !== $correoPago) {
            responderJson(['ok' => false, 'mensaje' => 'No tienes permiso para consultar este comprobante.'], 403);
        }
    }

    responderJson([
        'ok' => true,
        'comprobante' => [
            'idpagos' => (int) $pago['idpagos'],
            'folio' => '#' . str_pad((string) $pago['idpagos'], 6, '0', STR_PAD_LEFT),
            'montoPagado' => (float) $pago['montoPagado'],
            'fechaPago' => $pago['fechaPago'],
            'metodoPago' => $pago['metodoPago'] ?: '—',
            'referencia' => $pago['referencia'] ?: 'N/A',
            'socio' => $pago['socio'],
            'matricula' => $pago['cliente_idcliente']
                ? sprintf('GYM-%05d', (int) $pago['cliente_idcliente'])
                : 'N/A',
            'registradoPor' => $pago['registradoPor'],
        ],
    ]);
} catch (PDOException $error) {
    error_log('Error al consultar comprobante: ' . $error->getMessage());
    responderJson(['ok' => false, 'mensaje' => 'No se pudo consultar el comprobante en la base de datos.'], 500);
}
