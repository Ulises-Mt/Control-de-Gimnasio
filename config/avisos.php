<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';
requerirRol(['Administrador'], 'No tienes permiso para gestionar avisos.');
validarMetodoYCsrf(['GET', 'POST']);

try {
    require_once __DIR__ . '/conexion.php';

    $tieneTabla = $pdo->query("SHOW TABLES LIKE 'anuncios_gimnasio'")->fetchColumn() !== false;
    if (!$tieneTabla) {
        responderJson([
            'ok' => false,
            'mensaje' => 'La tabla de avisos aún no existe. Ejecuta database/migracion_portal_usuario.sql y vuelve a intentarlo.',
        ], 503);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $avisos = $pdo->query(
            'SELECT idanuncio, titulo, mensaje, tipo, activo, fechaPublicacion
             FROM anuncios_gimnasio
             ORDER BY fechaPublicacion DESC, idanuncio DESC
             LIMIT 100'
        )->fetchAll();

        responderJson(['ok' => true, 'avisos' => $avisos]);
    }

    $accion = $_POST['accion'] ?? '';
    if (!is_string($accion)) {
        responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
    }

    if (in_array($accion, ['crearAviso', 'editarAviso'], true)) {
        $titulo = trim((string) ($_POST['titulo'] ?? ''));
        $mensaje = trim((string) ($_POST['mensaje'] ?? ''));
        $tipo = (string) ($_POST['tipo'] ?? 'info');
        $tiposPermitidos = ['info', 'alerta', 'urgente'];

        if ($titulo === '' || mb_strlen($titulo, 'UTF-8') > 120) {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa un título de hasta 120 caracteres.'], 400);
        }
        if ($mensaje === '' || mb_strlen($mensaje, 'UTF-8') > 2000) {
            responderJson(['ok' => false, 'mensaje' => 'Ingresa un mensaje de hasta 2000 caracteres.'], 400);
        }
        if (!in_array($tipo, $tiposPermitidos, true)) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un tipo de aviso válido.'], 400);
        }

        if ($accion === 'crearAviso') {
            $pdo->prepare(
                'INSERT INTO anuncios_gimnasio (titulo, mensaje, tipo, activo)
                 VALUES (:titulo, :mensaje, :tipo, 1)'
            )->execute([
                'titulo' => $titulo,
                'mensaje' => $mensaje,
                'tipo' => $tipo,
            ]);
            responderJson(['ok' => true, 'mensaje' => 'Aviso publicado correctamente. Ya es visible para los socios.']);
        }

        $idAnuncio = filter_var($_POST['idanuncio'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idAnuncio === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un aviso válido para editar.'], 400);
        }

        $stmt = $pdo->prepare(
            'UPDATE anuncios_gimnasio SET titulo = :titulo, mensaje = :mensaje, tipo = :tipo WHERE idanuncio = :id'
        );
        $stmt->execute([
            'titulo' => $titulo,
            'mensaje' => $mensaje,
            'tipo' => $tipo,
            'id' => $idAnuncio,
        ]);

        responderJson(['ok' => true, 'mensaje' => 'Aviso actualizado correctamente.']);
    }

    if ($accion === 'cambiarEstadoAviso') {
        $idAnuncio = filter_var($_POST['idanuncio'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $activo = $_POST['activo'] ?? null;
        if ($idAnuncio === false || !in_array($activo, ['0', '1'], true)) {
            responderJson(['ok' => false, 'mensaje' => 'Parámetros no válidos para cambiar el estado del aviso.'], 400);
        }

        $stmt = $pdo->prepare('UPDATE anuncios_gimnasio SET activo = :activo WHERE idanuncio = :id');
        $stmt->execute(['activo' => (int) $activo, 'id' => $idAnuncio]);

        responderJson([
            'ok' => true,
            'mensaje' => $activo === '1' ? 'Aviso activado y visible para los socios.' : 'Aviso ocultado del panel de socios.',
        ]);
    }

    if ($accion === 'eliminarAviso') {
        $idAnuncio = filter_var($_POST['idanuncio'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($idAnuncio === false) {
            responderJson(['ok' => false, 'mensaje' => 'Selecciona un aviso válido para eliminar.'], 400);
        }

        $stmt = $pdo->prepare('DELETE FROM anuncios_gimnasio WHERE idanuncio = :id');
        $stmt->execute(['id' => $idAnuncio]);
        if ($stmt->rowCount() === 0) {
            responderJson(['ok' => false, 'mensaje' => 'No se encontró el aviso seleccionado.'], 404);
        }

        responderJson(['ok' => true, 'mensaje' => 'Aviso eliminado correctamente.']);
    }

    responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
} catch (PDOException $error) {
    error_log('Error al gestionar avisos: ' . $error->getMessage());
    responderJson(['ok' => false, 'mensaje' => 'No se pudo completar la operación con la base de datos.'], 500);
}
