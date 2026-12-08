<?php

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

require_once __DIR__ . '/auth.php';
requerirRol(['Administrador'], 'No tienes permiso para gestionar respaldos.');
validarMetodoYCsrf(['GET', 'POST']);

$dirBackup = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'backups';
if (!is_dir($dirBackup) && !mkdir($dirBackup, 0750, true) && !is_dir($dirBackup)) {
    responderJson(['ok' => false, 'mensaje' => 'No se pudo crear el directorio de respaldos.'], 500);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $archivos = glob($dirBackup . DIRECTORY_SEPARATOR . '*.sql');
    $respaldos = [];
    if (is_array($archivos)) {
        rsort($archivos);
        foreach ($archivos as $archivo) {
            $respaldos[] = [
                'nombre' => basename($archivo),
                'tamano' => filesize($archivo),
                'fecha' => date('Y-m-d H:i:s', filemtime($archivo)),
            ];
        }
    }

    responderJson(['ok' => true, 'respaldos' => $respaldos]);
}

$accion = $_POST['accion'] ?? '';

if ($accion === 'crearRespaldo') {
    $dbHost = getenv('DB_HOST') ?: 'localhost';
    $dbName = getenv('DB_NAME') ?: 'mydb';
    $dbUser = getenv('DB_USER') ?: 'root';
    $dbPassword = getenv('DB_PASSWORD') ?: '';

    $nombreArchivo = 'respaldo_' . date('Y-m-d_His') . '.sql';
    $rutaArchivo = $dirBackup . DIRECTORY_SEPARATOR . $nombreArchivo;

    $mysqldumpPaths = [
        'C:\\xampp\\mysql\\bin\\mysqldump.exe',
        '/usr/bin/mysqldump',
        '/usr/local/bin/mysqldump',
        'mysqldump',
    ];

    $mysqldump = 'mysqldump';
    foreach ($mysqldumpPaths as $path) {
        if (is_file($path)) {
            $mysqldump = $path;
            break;
        }
    }

    $comando = sprintf(
        '%s --host=%s --user=%s %s --routines --triggers --events --single-transaction %s > %s 2>&1',
        escapeshellarg($mysqldump),
        escapeshellarg($dbHost),
        escapeshellarg($dbUser),
        $dbPassword !== '' ? '--password=' . escapeshellarg($dbPassword) : '',
        escapeshellarg($dbName),
        escapeshellarg($rutaArchivo)
    );

    $salida = [];
    $codigoSalida = 0;
    exec($comando, $salida, $codigoSalida);

    if ($codigoSalida !== 0 || !is_file($rutaArchivo) || filesize($rutaArchivo) === 0) {
        if (is_file($rutaArchivo)) {
            unlink($rutaArchivo);
        }
        $detalle = implode("\n", $salida);
        error_log("Error al generar respaldo: código {$codigoSalida}, salida: {$detalle}");
        responderJson(['ok' => false, 'mensaje' => 'No se pudo generar el respaldo. Verifica que mysqldump esté disponible y que la base de datos sea accesible.'], 500);
    }

    responderJson([
        'ok' => true,
        'mensaje' => "Respaldo generado: {$nombreArchivo}",
        'archivo' => $nombreArchivo,
    ]);
}

if ($accion === 'restaurarRespaldo') {
    $nombreArchivo = $_POST['archivo'] ?? '';
    // Restringe el nombre del archivo para evitar traversal de directorios
    if (!is_string($nombreArchivo) || !preg_match('/\Arespaldo_\d{4}-\d{2}-\d{2}_\d{6}\.sql\z/', $nombreArchivo)) {
        responderJson(['ok' => false, 'mensaje' => 'Nombre de archivo no válido.'], 400);
    }

    $rutaArchivo = $dirBackup . DIRECTORY_SEPARATOR . $nombreArchivo;
    if (!is_file($rutaArchivo) || !is_readable($rutaArchivo)) {
        responderJson(['ok' => false, 'mensaje' => 'No se encontró el archivo de respaldo.'], 404);
    }

    $dbHost = getenv('DB_HOST') ?: 'localhost';
    $dbName = getenv('DB_NAME') ?: 'mydb';
    $dbUser = getenv('DB_USER') ?: 'root';
    $dbPassword = getenv('DB_PASSWORD') ?: '';

    $mysqlPaths = [
        'C:\\xampp\\mysql\\bin\\mysql.exe',
        '/usr/bin/mysql',
        '/usr/local/bin/mysql',
        'mysql',
    ];

    $mysqlBin = 'mysql';
    foreach ($mysqlPaths as $path) {
        if (is_file($path)) {
            $mysqlBin = $path;
            break;
        }
    }

    $comando = sprintf(
        '%s --host=%s --user=%s %s %s < %s 2>&1',
        escapeshellarg($mysqlBin),
        escapeshellarg($dbHost),
        escapeshellarg($dbUser),
        $dbPassword !== '' ? '--password=' . escapeshellarg($dbPassword) : '',
        escapeshellarg($dbName),
        escapeshellarg($rutaArchivo)
    );

    $salida = [];
    $codigoSalida = 0;
    exec($comando, $salida, $codigoSalida);

    if ($codigoSalida !== 0) {
        $detalle = implode("\n", $salida);
        error_log("Error al restaurar respaldo: código {$codigoSalida}, salida: {$detalle}");
        responderJson(['ok' => false, 'mensaje' => 'No se pudo restaurar el respaldo. Revisa los permisos de la base de datos.'], 500);
    }

    responderJson(['ok' => true, 'mensaje' => "Respaldo restaurado correctamente desde: {$nombreArchivo}"]);
}

responderJson(['ok' => false, 'mensaje' => 'La acción solicitada no es válida.'], 400);
