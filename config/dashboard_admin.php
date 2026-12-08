<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';
validarMetodoYCsrf(['GET']);
requerirRol(['Administrador'], 'No tienes permiso para consultar estos indicadores.');

try {
    require_once __DIR__ . '/conexion.php';

    $metricas = $pdo->query(
        "SELECT
            (
                SELECT COUNT(*)
                FROM membresia
                WHERE estadoMembresia = 'Activa'
                  AND fechaInicio <= CURDATE()
                  AND fechaVencimiento >= CURDATE()
            ) AS membresias_activas,
            (
                SELECT COUNT(*)
                FROM membresia AS m
                INNER JOIN cliente AS c ON c.idcliente = m.cliente_idcliente
                WHERE m.estadoMembresia = 'Activa'
                  AND c.estado = 'Activo'
                  AND m.fechaVencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)
            ) AS membresias_proximas,
            (
                SELECT COUNT(*)
                FROM membresia
                WHERE estadoMembresia = 'Vencida'
                   OR (estadoMembresia = 'Activa' AND fechaVencimiento < CURDATE())
            ) AS membresias_vencidas,
            (
                SELECT COUNT(*)
                FROM asistencia
                WHERE fechaHoraEntrada >= CURDATE()
                  AND fechaHoraEntrada < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
            ) AS accesos_hoy"
    )->fetch();

    $consultaAlertas = $pdo->query(
        "SELECT
            m.idmembresia,
            COALESCE(NULLIF(TRIM(CONCAT_WS(' ', c.nombre, c.apellidos)), ''), 'Socio sin nombre') AS socio,
            m.fechaVencimiento AS fecha_vencimiento,
            DATEDIFF(m.fechaVencimiento, CURDATE()) AS dias_restantes
        FROM membresia AS m
        INNER JOIN cliente AS c ON c.idcliente = m.cliente_idcliente
        WHERE m.estadoMembresia = 'Activa'
          AND c.estado = 'Activo'
          AND m.fechaVencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)
        ORDER BY m.fechaVencimiento ASC, c.nombre ASC, c.apellidos ASC
        LIMIT 10"
    );

    $alertas = array_map(
        static fn (array $alerta): array => [
            'socio' => $alerta['socio'],
            'fechaVencimiento' => $alerta['fecha_vencimiento'],
            'diasRestantes' => (int) $alerta['dias_restantes'],
        ],
        $consultaAlertas->fetchAll()
    );

    $totalAlertas = (int) $pdo->query(
        "SELECT COUNT(*)
        FROM membresia AS m
        INNER JOIN cliente AS c ON c.idcliente = m.cliente_idcliente
        WHERE m.estadoMembresia = 'Activa'
          AND c.estado = 'Activo'
          AND m.fechaVencimiento BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)"
    )->fetchColumn();

    $consultaCheckIns = $pdo->query(
        "SELECT
            COALESCE(NULLIF(TRIM(CONCAT_WS(' ', c.nombre, c.apellidos)), ''), 'Socio sin nombre') AS socio,
            a.fechaHoraEntrada AS fecha_hora_entrada
        FROM asistencia AS a
        INNER JOIN cliente AS c ON c.idcliente = a.cliente_idcliente
        WHERE a.fechaHoraEntrada >= CURDATE()
          AND a.fechaHoraEntrada < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
        ORDER BY a.fechaHoraEntrada DESC, a.idasistencia DESC
        LIMIT 10"
    );

    $checkInsHoy = array_map(
        static fn (array $checkIn): array => [
            'socio' => $checkIn['socio'],
            'hora' => $checkIn['fecha_hora_entrada'],
        ],
        $consultaCheckIns->fetchAll()
    );

    responderJson([
        'ok' => true,
        'metricas' => [
            'membresiasActivas' => (int) $metricas['membresias_activas'],
            'membresiasProximas' => (int) $metricas['membresias_proximas'],
            'membresiasVencidas' => (int) $metricas['membresias_vencidas'],
            'accesosHoy' => (int) $metricas['accesos_hoy'],
        ],
        'alertas' => [
            'total' => $totalAlertas,
            'membresias' => $alertas,
            'limite' => 10,
        ],
        'checkInsHoy' => [
            'registros' => $checkInsHoy,
            'limite' => 10,
        ],
    ]);
} catch (PDOException $error) {
    error_log('Error al consultar indicadores del panel: ' . $error->getMessage());
    responderJson(['ok' => false, 'mensaje' => 'No se pudieron cargar los indicadores del panel. Verifica la conexión con la base de datos.'], 500);
}
