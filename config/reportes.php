<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';
validarMetodoYCsrf(['GET']);
requerirRol(['Administrador'], 'No tienes permiso para ver reportes.');

try {
    require_once __DIR__ . '/conexion.php';

    $estadoMembresias = $pdo->query(
        "SELECT
            SUM(CASE WHEN m.estadoMembresia = 'Activa' AND m.fechaVencimiento >= CURDATE() THEN 1 ELSE 0 END) AS activas,
            SUM(CASE WHEN m.estadoMembresia = 'Activa' AND m.fechaVencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS proximas_vencer,
            SUM(CASE WHEN m.estadoMembresia = 'Vencida' OR (m.estadoMembresia = 'Activa' AND m.fechaVencimiento < CURDATE()) THEN 1 ELSE 0 END) AS vencidas,
            SUM(CASE WHEN m.estadoMembresia = 'Cancelada' THEN 1 ELSE 0 END) AS canceladas,
            COUNT(*) AS total
         FROM membresia AS m"
    )->fetch();

    $fechaInicio = $_GET['asist_desde'] ?? null;
    $fechaFin = $_GET['asist_hasta'] ?? null;
    $idClienteAsist = $_GET['asist_cliente'] ?? null;

    $sqlAsist = "SELECT
            a.idasistencia,
            a.fechaHoraEntrada,
            COALESCE(NULLIF(TRIM(CONCAT_WS(' ', c.nombre, c.apellidos)), ''), 'Socio sin nombre') AS socio,
            c.idcliente
         FROM asistencia AS a
         INNER JOIN cliente AS c ON c.idcliente = a.cliente_idcliente
         WHERE 1=1";
    $paramsAsist = [];

    if ($fechaInicio && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio)) {
        $sqlAsist .= " AND a.fechaHoraEntrada >= :fecha_inicio";
        $paramsAsist['fecha_inicio'] = $fechaInicio . ' 00:00:00';
    }
    if ($fechaFin && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFin)) {
        $sqlAsist .= " AND a.fechaHoraEntrada <= :fecha_fin";
        $paramsAsist['fecha_fin'] = $fechaFin . ' 23:59:59';
    }
    if ($idClienteAsist && filter_var($idClienteAsist, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
        $sqlAsist .= " AND a.cliente_idcliente = :idcliente";
        $paramsAsist['idcliente'] = (int) $idClienteAsist;
    }

    $sqlAsist .= " ORDER BY a.fechaHoraEntrada DESC LIMIT 500";
    $stmtAsist = $pdo->prepare($sqlAsist);
    $stmtAsist->execute($paramsAsist);
    $asistencias = $stmtAsist->fetchAll();

    $pagoDesde = $_GET['pago_desde'] ?? null;
    $pagoHasta = $_GET['pago_hasta'] ?? null;
    $idClientePago = $_GET['pago_cliente'] ?? null;

    // Mantiene compatibilidad si la tabla pagos aún no tiene columnas migradas
    $pagoTieneSocio = $pdo->query(
        "SHOW COLUMNS FROM pagos LIKE 'cliente_idcliente'"
    )->fetchColumn() !== false;

    $pagoTieneRef = $pdo->query(
        "SHOW COLUMNS FROM pagos LIKE 'referencia'"
    )->fetchColumn() !== false;

    $refCol = $pagoTieneRef ? ", p.referencia" : ", NULL AS referencia";

    if ($pagoTieneSocio) {
        $sqlPago = "SELECT
                p.idpagos, p.montoPagado, p.fechaPago, p.metodoPago{$refCol},
                p.cliente_idcliente AS idcliente,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', c.nombre, c.apellidos)), ''), 'Sin socio asociado') AS socio,
                u.nombre AS registradoPor
             FROM pagos AS p
             LEFT JOIN cliente AS c ON c.idcliente = p.cliente_idcliente
             INNER JOIN usuario AS u ON u.idusuario = p.usuario_idusuario
             WHERE 1=1";
    } else {
        $sqlPago = "SELECT
                p.idpagos, p.montoPagado, p.fechaPago, p.metodoPago{$refCol},
                NULL AS idcliente,
                'Sin socio asociado' AS socio,
                u.nombre AS registradoPor
             FROM pagos AS p
             INNER JOIN usuario AS u ON u.idusuario = p.usuario_idusuario
             WHERE 1=1";
    }

    $paramsPago = [];
    if ($pagoDesde && preg_match('/^\d{4}-\d{2}-\d{2}$/', $pagoDesde)) {
        $sqlPago .= " AND p.fechaPago >= :fecha_inicio";
        $paramsPago['fecha_inicio'] = $pagoDesde;
    }
    if ($pagoHasta && preg_match('/^\d{4}-\d{2}-\d{2}$/', $pagoHasta)) {
        $sqlPago .= " AND p.fechaPago <= :fecha_fin";
        $paramsPago['fecha_fin'] = $pagoHasta;
    }
    if ($pagoTieneSocio && $idClientePago && filter_var($idClientePago, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
        $sqlPago .= " AND p.cliente_idcliente = :idcliente";
        $paramsPago['idcliente'] = (int) $idClientePago;
    }

    $sqlPago .= " ORDER BY p.fechaPago DESC, p.idpagos DESC LIMIT 500";
    $stmtPago = $pdo->prepare($sqlPago);
    $stmtPago->execute($paramsPago);
    $pagos = $stmtPago->fetchAll();

    $clientes = $pdo->query(
        "SELECT idcliente, nombre, apellidos FROM cliente ORDER BY nombre ASC, apellidos ASC"
    )->fetchAll();

    responderJson([
        'ok' => true,
        'estadoMembresias' => [
            'activas' => (int) ($estadoMembresias['activas'] ?? 0),
            'proximasVencer' => (int) ($estadoMembresias['proximas_vencer'] ?? 0),
            'vencidas' => (int) ($estadoMembresias['vencidas'] ?? 0),
            'canceladas' => (int) ($estadoMembresias['canceladas'] ?? 0),
            'total' => (int) ($estadoMembresias['total'] ?? 0),
        ],
        'asistencias' => $asistencias,
        'pagos' => $pagos,
        'clientes' => $clientes,
        'limite' => 500,
    ]);
} catch (PDOException $error) {
    error_log('Error al generar reportes: ' . $error->getMessage());
    responderJson(['ok' => false, 'mensaje' => 'No se pudieron generar los reportes. Verifica la conexión con la base de datos.'], 500);
}
