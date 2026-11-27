<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

require __DIR__ . '/Database.php';
require __DIR__ . '/Rules.php';
require __DIR__ . '/SchoolModel.php';

if ($argc !== 3 || stream_isatty(STDIN)) {
    fwrite(STDERR, "Uso: suministrá la contraseña por entrada estándar y pasá usuario y nombre.\n");
    exit(1);
}

try {
    $password = rtrim(fgets(STDIN, 512) ?: '', "\r\n");
    (new SchoolModel(Database::open()))->createAccount(
        Rules::username($argv[1]),
        Rules::text($argv[2], 'el nombre del administrador'),
        Rules::password($password),
        'admin'
    );
    echo "Cuenta de administración creada.\n";
} catch (DomainException $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} catch (Throwable $error) {
    fwrite(STDERR, "No se pudo crear la cuenta de administración.\n");
    exit(1);
}
