<?php

if ($argc < 3) {
    fwrite(STDERR, "Usage: php sqlite-maintenance.php integrity <database> | snapshot <source> <destination>\n");
    exit(2);
}

$operation = $argv[1];

try {
    if ($operation === 'integrity' && $argc === 3) {
        $database = new PDO('sqlite:'.$argv[2]);
        $result = $database->query('PRAGMA integrity_check')->fetchColumn();

        if ($result !== 'ok') {
            fwrite(STDERR, (string) $result."\n");
            exit(1);
        }

        fwrite(STDOUT, "ok\n");
        exit(0);
    }

    if ($operation === 'snapshot' && $argc === 4) {
        if (file_exists($argv[3])) {
            throw new RuntimeException('Refusing to overwrite an existing SQLite snapshot.');
        }

        $database = new PDO('sqlite:'.$argv[2]);
        $database->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $database->exec('VACUUM INTO '.$database->quote($argv[3]));

        fwrite(STDOUT, "snapshot created\n");
        exit(0);
    }

    fwrite(STDERR, "Invalid SQLite maintenance operation or arguments.\n");
    exit(2);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}
