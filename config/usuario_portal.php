<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';
$usuario = requerirRol(['Normal'], 'No tienes permiso para consultar este espacio.', true);
if (!isset($usuario['correo'])) {
    responderJson(['ok' => false, 'mensaje' => 'No tienes permiso para consultar este espacio.'], 403);
}
validarMetodoYCsrf(['GET', 'POST']);

function beneficiosPorPlan(string $nombrePlan, ?string $beneficiosPersonalizados = null): array
{
    if (is_string($beneficiosPersonalizados) && trim($beneficiosPersonalizados) !== '') {
        $lineas = preg_split('/[\r\n,;]+/', $beneficiosPersonalizados);
        $limpios = array_values(array_filter(array_map('trim', $lineas ?: [])));
        if (count($limpios) > 0) {
            return $limpios;
        }
    }

    $nombre = mb_strtolower($nombrePlan, 'UTF-8');
    if (str_contains($nombre, 'anual')) {
        return [
            'Acceso ilimitado a zona de pesas y cardio',
            'Clases grupales incluidas (spinning, funcional, yoga)',
            'Uso de regaderas, vestidores y casilleros',
            'Evaluación física trimestral y 2 pases de invitado al mes',
        ];
    }
    if (str_contains($nombre, 'trimestral')) {
        return [
            'Acceso ilimitado a zona de pesas y cardio',
            'Clases grupales incluidas (funcional y spinning)',
            'Uso de regaderas y vestidores',
            '1 evaluación física de seguimiento',
        ];
    }
    if (str_contains($nombre, 'semanal') || str_contains($nombre, 'visita')) {
        return [
            'Acceso completo a zona de pesas y cardio',
            'Uso de regaderas y vestidores',
        ];
    }

    return [
        'Acceso completo a zona de pesas y cardio',
        'Clases grupales en horario regular',
        'Uso de regaderas y vestidores',
    ];
}

function obtenerClientePorCorreo(PDO $pdo, string $correo): ?array
{
    $tieneCorreoRec = $pdo->query("SHOW COLUMNS FROM perfilCliente LIKE 'correoRecuperacion'")->fetchColumn() !== false;
    $colRec = $tieneCorreoRec ? ', p.correoRecuperacion' : ', NULL AS correoRecuperacion';

    $stmt = $pdo->prepare(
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
            {$colRec}
         FROM cliente AS c
         LEFT JOIN perfilCliente AS p ON p.cliente_idcliente = c.idcliente
         WHERE c.correo = :correo
         LIMIT 1"
    );
    $stmt->execute(['correo' => $correo]);
    $fila = $stmt->fetch();

    return $fila !== false ? $fila : null;
}

try {
    require_once __DIR__ . '/conexion.php';

    $idUsuario = (int) $usuario['id'];
    $stmtUser = $pdo->prepare('SELECT idusuario, nombre, correo, password FROM usuario WHERE idusuario = :id LIMIT 1');
    $stmtUser->execute(['id' => $idUsuario]);
    $cuentaUsuario = $stmtUser->fetch();

    if ($cuentaUsuario === false) {
        responderJson(['ok' => false, 'mensaje' => 'No se encontró tu cuenta de usuario.'], 404);
    }

    $cliente = obtenerClientePorCorreo($pdo, (string) $cuentaUsuario['correo']);

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $planesTieneBeneficios = $pdo->query("SHOW COLUMNS FROM planesMembresia LIKE 'beneficios'")->fetchColumn() !== false;
        $colBenef = $planesTieneBeneficios ? ', beneficios' : '';
        $planesRaw = $pdo->query(
            "SELECT idplan, nombreplan, costo, duracionDias{$colBenef}
             FROM planesMembresia
             ORDER BY duracionDias ASC, costo ASC, idplan ASC"
        )->fetchAll();

        $planes = array_map(
            static fn (array $plan): array => [
                'idplan' => (int) $plan['idplan'],
                'nombreplan' => $plan['nombreplan'] ?: 'Plan sin nombre',
                'costo' => (float) $plan['costo'],
                'duracionDias' => (int) $plan['duracionDias'],
                'beneficios' => beneficiosPorPlan((string) ($plan['nombreplan'] ?? ''), $plan['beneficios'] ?? null),
            ],
            $planesRaw
        );

        $anuncios = [];
        $tieneAnuncios = $pdo->query("SHOW TABLES LIKE 'anuncios_gimnasio'")->fetchColumn() !== false;
        if ($tieneAnuncios) {
            $anuncios = $pdo->query(
                'SELECT idanuncio, titulo, mensaje, tipo, fechaPublicacion
                 FROM anuncios_gimnasio
                 WHERE activo = 1
                 ORDER BY fechaPublicacion DESC, idanuncio DESC
                 LIMIT 5'
            )->fetchAll();
        }
        if (count($anuncios) === 0) {
            $anuncios = [
                [
                    'idanuncio' => 0,
                    'titulo' => 'Horario regular del gimnasio',
                    'mensaje' => 'Lunes a viernes de 6:00 a 22:00 h · Sábados y domingos de 7:00 a 16:00 h.',
                    'tipo' => 'info',
                    'fechaPublicacion' => date('Y-m-d H:i:s'),
                ],
                [
                    'idanuncio' => 0,
                    'titulo' => 'Recordatorio de acceso',
                    'mensaje' => 'Presenta tu código QR o matrícula numérica en recepción para agilizar tu entrada.',
                    'tipo' => 'aviso',
                    'fechaPublicacion' => date('Y-m-d H:i:s'),
                ],
            ];
        }

        if ($cliente === null) {
            responderJson([
                'ok' => true,
                'clienteVinculado' => false,
                'usuario' => [
                    'id' => (int) $cuentaUsuario['idusuario'],
                    'nombre' => $cuentaUsuario['nombre'],
                    'correo' => $cuentaUsuario['correo'],
                ],
                'cliente' => null,
                'codigoAcceso' => [
                    'matricula' => sprintf('USR-%05d', $idUsuario),
                    'qrPayload' => sprintf('USR-%05d|%s', $idUsuario, date('Y-m-d')),
                ],
                'membresiaActual' => null,
                'avisos' => $anuncios,
                'planes' => $planes,
                'pagos' => [],
                'solicitudes' => [],
                'asistencias' => [],
                'estadisticasAsistencia' => [
                    'asistenciasMesActual' => 0,
                    'diasDistintosMes' => 0,
                    'asistenciasTotales' => 0,
                    'ultimaVisita' => null,
                ],
            ]);
        }

        $idCliente = (int) $cliente['idcliente'];
        $matricula = sprintf('GYM-%05d', $idCliente);

        // Prioriza la membresía activa vigente o, en su defecto, la más reciente
        $stmtMem = $pdo->prepare(
            "SELECT
                m.idmembresia,
                m.fechaInicio,
                m.fechaVencimiento,
                m.estadoMembresia,
                p.idplan,
                p.nombreplan,
                p.costo,
                p.duracionDias"
            . ($planesTieneBeneficios ? ', p.beneficios' : '')
            . ",
                DATEDIFF(m.fechaVencimiento, CURDATE()) AS diasRestantes
             FROM membresia AS m
             INNER JOIN planesMembresia AS p ON p.idplan = m.planesMembresia_idplan
             WHERE m.cliente_idcliente = :idcliente
             ORDER BY
                (m.estadoMembresia = 'Activa' AND m.fechaVencimiento >= CURDATE()) DESC,
                m.fechaVencimiento DESC,
                m.idmembresia DESC
             LIMIT 1"
        );
        $stmtMem->execute(['idcliente' => $idCliente]);
        $memRaw = $stmtMem->fetch();

        $membresiaActual = null;
        $avisosMembresia = [];

        if ($memRaw !== false) {
            $diasRestantes = (int) $memRaw['diasRestantes'];
            $esActiva = $memRaw['estadoMembresia'] === 'Activa' && $diasRestantes >= 0;
            $diasMostrar = $esActiva ? $diasRestantes : 0;

            $membresiaActual = [
                'idmembresia' => (int) $memRaw['idmembresia'],
                'idplan' => (int) $memRaw['idplan'],
                'nombreplan' => $memRaw['nombreplan'] ?: 'Plan asignado',
                'costo' => (float) $memRaw['costo'],
                'duracionDias' => (int) $memRaw['duracionDias'],
                'fechaInicio' => $memRaw['fechaInicio'],
                'fechaVencimiento' => $memRaw['fechaVencimiento'],
                'estadoMembresia' => $esActiva ? 'Activa' : ($memRaw['estadoMembresia'] === 'Cancelada' ? 'Cancelada' : 'Vencida'),
                'diasRestantes' => $diasMostrar,
                'vigente' => $esActiva,
                'beneficios' => beneficiosPorPlan((string) ($memRaw['nombreplan'] ?? ''), $memRaw['beneficios'] ?? null),
            ];

            if ($esActiva && $diasRestantes === 0) {
                $avisosMembresia[] = [
                    'titulo' => 'Tu membresía vence hoy',
                    'mensaje' => 'Renueva tu plan hoy para mantener tu acceso sin interrupciones.',
                    'tipo' => 'urgente',
                ];
            } elseif ($esActiva && $diasRestantes <= 5) {
                $avisosMembresia[] = [
                    'titulo' => "Tu plan vence en {$diasRestantes} " . ($diasRestantes === 1 ? 'día' : 'días'),
                    'mensaje' => 'Puedes renovar en línea desde la sección Mi Membresía y Pagos.',
                    'tipo' => 'alerta',
                ];
            } elseif (!$esActiva) {
                $avisosMembresia[] = [
                    'titulo' => 'Tu membresía no está vigente',
                    'mensaje' => 'Renueva o elige un nuevo plan para habilitar nuevamente tu acceso en recepción.',
                    'tipo' => 'urgente',
                ];
            }
        } else {
            $avisosMembresia[] = [
                'titulo' => 'Aún no tienes una membresía activa',
                'mensaje' => 'Explora los planes disponibles en Mi Membresía y Pagos para activar tu acceso.',
                'tipo' => 'alerta',
            ];
        }

        $avisos = array_merge($avisosMembresia, $anuncios);

        $pagoTieneSocio = $pdo->query("SHOW COLUMNS FROM pagos LIKE 'cliente_idcliente'")->fetchColumn() !== false;
        $pagoTieneRef = $pdo->query("SHOW COLUMNS FROM pagos LIKE 'referencia'")->fetchColumn() !== false;
        $pagos = [];
        if ($pagoTieneSocio) {
            $colRef = $pagoTieneRef ? ', p.referencia' : ', NULL AS referencia';
            $stmtPagos = $pdo->prepare(
                "SELECT p.idpagos, p.montoPagado, p.fechaPago, p.metodoPago{$colRef}
                 FROM pagos AS p
                 WHERE p.cliente_idcliente = :idcliente
                 ORDER BY p.fechaPago DESC, p.idpagos DESC
                 LIMIT 200"
            );
            $stmtPagos->execute(['idcliente' => $idCliente]);
            $pagos = $stmtPagos->fetchAll();
        }

        $solicitudes = [];
        $tieneSolicitudes = $pdo->query("SHOW TABLES LIKE 'solicitudes_membresia'")->fetchColumn() !== false;
        if ($tieneSolicitudes) {
            $stmtSol = $pdo->prepare(
                'SELECT s.idsolicitud, s.tipoSolicitud, s.estado, s.comentario, s.fechaSolicitud, pm.nombreplan
                 FROM solicitudes_membresia AS s
                 INNER JOIN planesMembresia AS pm ON pm.idplan = s.planesMembresia_idplan
                 WHERE s.cliente_idcliente = :idcliente
                 ORDER BY s.fechaSolicitud DESC, s.idsolicitud DESC
                 LIMIT 20'
            );
            $stmtSol->execute(['idcliente' => $idCliente]);
            $solicitudes = $stmtSol->fetchAll();
        }

        $stmtAsist = $pdo->prepare(
            'SELECT idasistencia, fechaHoraEntrada
             FROM asistencia
             WHERE cliente_idcliente = :idcliente
             ORDER BY fechaHoraEntrada DESC, idasistencia DESC
             LIMIT 300'
        );
        $stmtAsist->execute(['idcliente' => $idCliente]);
        $asistencias = $stmtAsist->fetchAll();

        $stmtStats = $pdo->prepare(
            'SELECT
                SUM(CASE WHEN MONTH(fechaHoraEntrada) = MONTH(CURDATE()) AND YEAR(fechaHoraEntrada) = YEAR(CURDATE()) THEN 1 ELSE 0 END) AS entradas_mes,
                COUNT(DISTINCT CASE WHEN MONTH(fechaHoraEntrada) = MONTH(CURDATE()) AND YEAR(fechaHoraEntrada) = YEAR(CURDATE()) THEN DATE(fechaHoraEntrada) END) AS dias_distintos_mes,
                COUNT(*) AS total_entradas,
                MAX(fechaHoraEntrada) AS ultima_visita
             FROM asistencia
             WHERE cliente_idcliente = :idcliente'
        );
        $stmtStats->execute(['idcliente' => $idCliente]);
        $stats = $stmtStats->fetch();

        // Código diario determinista derivado del usuario y la matrícula para el QR
        $tokenAcceso = strtoupper(substr(hash_hmac('sha256', $matricula . '|' . date('Y-m-d'), (string) $cuentaUsuario['idusuario'] . '_gym_qr'), 0, 8));

        responderJson([
            'ok' => true,
            'clienteVinculado' => true,
            'usuario' => [
                'id' => (int) $cuentaUsuario['idusuario'],
                'nombre' => $cuentaUsuario['nombre'],
                'correo' => $cuentaUsuario['correo'],
            ],
            'cliente' => [
                'idcliente' => $idCliente,
                'nombre' => $cliente['nombre'],
                'apellidos' => $cliente['apellidos'],
                'nombreCompleto' => trim(($cliente['nombre'] ?? '') . ' ' . ($cliente['apellidos'] ?? '')),
                'telefono' => $cliente['telefono'],
                'correo' => $cliente['correo'],
                'fechaRegistro' => $cliente['fechaRegistro'],
                'estado' => $cliente['estado'],
                'matricula' => $matricula,
                'tieneFoto' => $cliente['foto'] !== null,
                'contactoEmergencia' => $cliente['contactoEmergencia'],
                'telefonoEmergencia' => $cliente['telefonoEmergencia'],
                'relacionEmergencia' => $cliente['relacionEmergencia'],
                'correoRecuperacion' => $cliente['correoRecuperacion'],
            ],
            'codigoAcceso' => [
                'matricula' => $matricula,
                'codigoDinamico' => $tokenAcceso,
                'qrPayload' => "{$matricula}|{$tokenAcceso}|" . date('Y-m-d'),
            ],
            'membresiaActual' => $membresiaActual,
            'avisos' => $avisos,
            'planes' => $planes,
            'pagos' => $pagos,
            'solicitudes' => $solicitudes,
            'asistencias' => $asistencias,
            'estadisticasAsistencia' => [
                'asistenciasMesActual' => (int) ($stats['entradas_mes'] ?? 0),
                'diasDistintosMes' => (int) ($stats['dias_distintos_mes'] ?? 0),
                'asistenciasTotales' => (int) ($stats['total_entradas'] ?? 0),
                'ultimaVisita' => $stats['ultima_visita'] ?? null,
            ],
        ]);
    }

    $accion = $_POST['accion'] ?? '';
    if (!is_string($accion)) {
        responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
    }

    if ($accion === 'actualizarPerfil') {
        if ($cliente === null) {
            responderJson(['ok' => false, 'mensaje' => 'Tu usuario no tiene un perfil de socio vinculado. Solicita en recepción que vinculen tu correo.'], 400);
        }

        $telefono = trim((string) ($_POST['telefono'] ?? ''));
        $contacto = trim((string) ($_POST['contactoEmergencia'] ?? ''));
        $telEmergencia = trim((string) ($_POST['telefonoEmergencia'] ?? ''));
        $relacion = trim((string) ($_POST['relacionEmergencia'] ?? ''));

        if (mb_strlen($telefono, 'UTF-8') > 45 || mb_strlen($contacto, 'UTF-8') > 100 || mb_strlen($telEmergencia, 'UTF-8') > 45 || mb_strlen($relacion, 'UTF-8') > 45) {
            responderJson(['ok' => false, 'mensaje' => 'Uno o más campos exceden la longitud máxima permitida.'], 400);
        }

        $fotoNueva = guardarFotoSocioArchivo('No se pudo guardar la foto de perfil.');
        $fotoAnterior = $cliente['foto'] ?? null;
        $fotoFinal = $fotoNueva ?? ($fotoAnterior ?: null);

        $pdo->beginTransaction();
        $pdo->prepare('UPDATE cliente SET telefono = :tel WHERE idcliente = :id')
            ->execute([
                'tel' => $telefono === '' ? null : $telefono,
                'id' => (int) $cliente['idcliente'],
            ]);

        $pdo->prepare(
            'INSERT INTO perfilCliente
                (cliente_idcliente, foto, contactoEmergencia, telefonoEmergencia, relacionEmergencia)
             VALUES
                (:id, :foto, :contacto, :tel, :relacion)
             ON DUPLICATE KEY UPDATE
                foto = VALUES(foto),
                contactoEmergencia = VALUES(contactoEmergencia),
                telefonoEmergencia = VALUES(telefonoEmergencia),
                relacionEmergencia = VALUES(relacionEmergencia)'
        )->execute([
            'id' => (int) $cliente['idcliente'],
            'foto' => $fotoFinal,
            'contacto' => $contacto === '' ? null : $contacto,
            'tel' => $telEmergencia === '' ? null : $telEmergencia,
            'relacion' => $relacion === '' ? null : $relacion,
        ]);
        $pdo->commit();

        if ($fotoNueva !== null && is_string($fotoAnterior)) {
            eliminarFotoSocioArchivo($fotoAnterior);
        }

        responderJson(['ok' => true, 'mensaje' => 'Tu perfil se actualizó correctamente.']);
    }

    if ($accion === 'actualizarSeguridad') {
        $passwordActual = (string) ($_POST['passwordActual'] ?? '');
        $passwordNueva = (string) ($_POST['passwordNueva'] ?? '');
        $passwordConfirm = (string) ($_POST['passwordConfirmar'] ?? '');
        $correoRecuperacion = trim((string) ($_POST['correoRecuperacion'] ?? ''));
        $correoPrincipal = trim((string) ($_POST['correoPrincipal'] ?? (string) $cuentaUsuario['correo']));

        if ($passwordActual === '') {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa tu contraseña actual para confirmar los cambios.'], 400);
        }

        $hashActual = (string) $cuentaUsuario['password'];
        $hashAntiguo = preg_match('/\A[a-f0-9]{64}\z/i', $hashActual) === 1;
        $valida = $hashAntiguo
            ? hash_equals(strtolower($hashActual), hash('sha256', $passwordActual))
            : password_verify($passwordActual, $hashActual);

        if (!$valida) {
            responderJson(['ok' => false, 'mensaje' => 'La contraseña actual es incorrecta.'], 401);
        }

        if ($correoPrincipal === '' || filter_var($correoPrincipal, FILTER_VALIDATE_EMAIL) === false || strlen($correoPrincipal) > 45) {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa un correo electrónico válido (máximo 45 caracteres).'], 400);
        }

        if ($correoRecuperacion !== '' && (filter_var($correoRecuperacion, FILTER_VALIDATE_EMAIL) === false || strlen($correoRecuperacion) > 100)) {
            responderJson(['ok' => false, 'mensaje' => 'El correo de recuperación no es válido.'], 400);
        }

        if ($passwordNueva !== '') {
            if (strlen($passwordNueva) < 8 || strlen($passwordNueva) > 4096) {
                responderJson(['ok' => false, 'mensaje' => 'La nueva contraseña debe tener entre 8 y 4096 caracteres.'], 400);
            }
            if ($passwordNueva !== $passwordConfirm) {
                responderJson(['ok' => false, 'mensaje' => 'La nueva contraseña y su confirmación no coinciden.'], 400);
            }
        }

        $duplicado = $pdo->prepare('SELECT 1 FROM usuario WHERE correo = :correo AND idusuario <> :id LIMIT 1');
        $duplicado->execute(['correo' => $correoPrincipal, 'id' => $idUsuario]);
        if ($duplicado->fetchColumn()) {
            responderJson(['ok' => false, 'mensaje' => 'Ese correo electrónico ya pertenece a otra cuenta.'], 409);
        }

        $pdo->beginTransaction();

        $sqlUser = 'UPDATE usuario SET correo = :correo';
        $paramsUser = ['correo' => $correoPrincipal, 'id' => $idUsuario];
        if ($passwordNueva !== '') {
            $sqlUser .= ', password = :password';
            $paramsUser['password'] = password_hash($passwordNueva, PASSWORD_DEFAULT);
        }
        $sqlUser .= ' WHERE idusuario = :id';
        $pdo->prepare($sqlUser)->execute($paramsUser);

        if ($cliente !== null) {
            $pdo->prepare('UPDATE cliente SET correo = :correo WHERE idcliente = :id')
                ->execute(['correo' => $correoPrincipal, 'id' => (int) $cliente['idcliente']]);

            $tieneCorreoRec = $pdo->query("SHOW COLUMNS FROM perfilCliente LIKE 'correoRecuperacion'")->fetchColumn() !== false;
            if ($tieneCorreoRec) {
                $pdo->prepare(
                    'INSERT INTO perfilCliente (cliente_idcliente, correoRecuperacion)
                     VALUES (:id, :rec)
                     ON DUPLICATE KEY UPDATE correoRecuperacion = VALUES(correoRecuperacion)'
                )->execute([
                    'id' => (int) $cliente['idcliente'],
                    'rec' => $correoRecuperacion === '' ? null : $correoRecuperacion,
                ]);
            }
        }

        $pdo->commit();
        $_SESSION['usuario']['correo'] = $correoPrincipal;

        responderJson(['ok' => true, 'mensaje' => 'Configuración de seguridad actualizada correctamente.']);
    }

    if ($accion === 'renovarMembresia') {
        if ($cliente === null) {
            responderJson(['ok' => false, 'mensaje' => 'Tu cuenta no está vinculada a un registro de socio.'], 400);
        }

        $idPlan = filter_var($_POST['idplan'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $metodoPago = (string) ($_POST['metodoPago'] ?? 'Tarjeta');
        $metodosPermitidos = ['Tarjeta', 'Transferencia'];

        if ($idPlan === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un plan válido.'], 400);
        }
        if (!in_array($metodoPago, $metodosPermitidos, true)) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un método de pago en línea válido.'], 400);
        }

        $stmtPlan = $pdo->prepare('SELECT idplan, nombreplan, costo, duracionDias FROM planesMembresia WHERE idplan = :id');
        $stmtPlan->execute(['id' => $idPlan]);
        $plan = $stmtPlan->fetch();
        if ($plan === false) {
            responderJson(['ok' => false, 'mensaje' => 'El plan seleccionado no existe.'], 404);
        }

        $idCliente = (int) $cliente['idcliente'];
        $pagoTieneSocio = $pdo->query("SHOW COLUMNS FROM pagos LIKE 'cliente_idcliente'")->fetchColumn() !== false;
        $pagoTieneRef = $pdo->query("SHOW COLUMNS FROM pagos LIKE 'referencia'")->fetchColumn() !== false;

        $pdo->beginTransaction();

        // Si hay membresía activa, encadena la renovación al día siguiente del vencimiento
        $stmtActiva = $pdo->prepare(
            "SELECT idmembresia, fechaVencimiento
             FROM membresia
             WHERE cliente_idcliente = :idcliente
               AND estadoMembresia = 'Activa'
               AND fechaVencimiento >= CURDATE()
             ORDER BY fechaVencimiento DESC
             LIMIT 1
             FOR UPDATE"
        );
        $stmtActiva->execute(['idcliente' => $idCliente]);
        $memActiva = $stmtActiva->fetch();

        $fechaInicio = date('Y-m-d');
        if ($memActiva !== false) {
            $fechaInicio = date('Y-m-d', strtotime($memActiva['fechaVencimiento'] . ' +1 day'));
        }

        $stmtInsertMem = $pdo->prepare(
            'INSERT INTO membresia (fechaInicio, cliente_idcliente, planesMembresia_idplan)
             VALUES (:inicio, :idcliente, :idplan)'
        );
        $stmtInsertMem->execute([
            'inicio' => $fechaInicio,
            'idcliente' => $idCliente,
            'idplan' => $idPlan,
        ]);

        $pdo->prepare("UPDATE cliente SET estado = 'Activo' WHERE idcliente = :id")
            ->execute(['id' => $idCliente]);

        $referencia = 'WEB-' . strtoupper(bin2hex(random_bytes(4)));
        if ($pagoTieneSocio && $pagoTieneRef) {
            $pdo->prepare(
                'INSERT INTO pagos (montoPagado, fechaPago, metodoPago, referencia, usuario_idusuario, cliente_idcliente)
                 VALUES (:monto, CURDATE(), :metodo, :ref, :idusuario, :idcliente)'
            )->execute([
                'monto' => (float) $plan['costo'],
                'metodo' => $metodoPago,
                'ref' => $referencia,
                'idusuario' => $idUsuario,
                'idcliente' => $idCliente,
            ]);
        } elseif ($pagoTieneSocio) {
            $pdo->prepare(
                'INSERT INTO pagos (montoPagado, fechaPago, metodoPago, usuario_idusuario, cliente_idcliente)
                 VALUES (:monto, CURDATE(), :metodo, :idusuario, :idcliente)'
            )->execute([
                'monto' => (float) $plan['costo'],
                'metodo' => $metodoPago,
                'idusuario' => $idUsuario,
                'idcliente' => $idCliente,
            ]);
        }

        $pdo->commit();

        responderJson([
            'ok' => true,
            'mensaje' => "Renovación registrada con éxito ({$plan['nombreplan']}). Ya puedes descargar tu comprobante en PDF.",
        ]);
    }

    if ($accion === 'solicitarCambioPlan') {
        if ($cliente === null) {
            responderJson(['ok' => false, 'mensaje' => 'Tu cuenta no está vinculada a un registro de socio.'], 400);
        }

        $idPlan = filter_var($_POST['idplan'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $comentario = trim((string) ($_POST['comentario'] ?? ''));
        if ($idPlan === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un plan válido.'], 400);
        }
        if (mb_strlen($comentario, 'UTF-8') > 255) {
            responderJson(['ok' => false, 'mensaje' => 'El comentario no puede superar los 255 caracteres.'], 400);
        }

        $stmtPlan = $pdo->prepare('SELECT nombreplan FROM planesMembresia WHERE idplan = :id');
        $stmtPlan->execute(['id' => $idPlan]);
        $nombrePlan = $stmtPlan->fetchColumn();
        if ($nombrePlan === false) {
            responderJson(['ok' => false, 'mensaje' => 'El plan seleccionado no existe.'], 404);
        }

        $tieneSolicitudes = $pdo->query("SHOW TABLES LIKE 'solicitudes_membresia'")->fetchColumn() !== false;
        if (!$tieneSolicitudes) {
            responderJson([
                'ok' => false,
                'mensaje' => 'La base aún no tiene la tabla de solicitudes. Ejecuta database/migracion_portal_usuario.sql y vuelve a intentarlo.',
            ], 503);
        }

        $stmtSol = $pdo->prepare(
            'INSERT INTO solicitudes_membresia (cliente_idcliente, planesMembresia_idplan, tipoSolicitud, comentario, estado)
             VALUES (:idcliente, :idplan, :tipo, :comentario, :estado)'
        );
        $stmtSol->execute([
            'idcliente' => (int) $cliente['idcliente'],
            'idplan' => $idPlan,
            'tipo' => 'Cambio de plan',
            'comentario' => $comentario === '' ? null : $comentario,
            'estado' => 'Pendiente',
        ]);

        responderJson([
            'ok' => true,
            'mensaje' => "Solicitud de cambio al plan \"{$nombrePlan}\" enviada. El equipo de recepción la revisará a la brevedad.",
        ]);
    }

    responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
} catch (PDOException $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (isset($fotoNueva) && $fotoNueva !== null) {
        eliminarFotoSocioArchivo($fotoNueva);
    }
    error_log('Error en portal de usuario: ' . $error->getMessage());
    responderJson(['ok' => false, 'mensaje' => 'No se pudo completar la operación. Verifica la conexión con la base de datos.'], 500);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (isset($fotoNueva) && $fotoNueva !== null) {
        eliminarFotoSocioArchivo($fotoNueva);
    }
    error_log('Error inesperado en portal de usuario: ' . $error->getMessage());
    responderJson(['ok' => false, 'mensaje' => 'Ocurrió un error inesperado al procesar tu solicitud.'], 500);
}
