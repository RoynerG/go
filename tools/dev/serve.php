<?php

// Levanta el panel en local contra .env.dev (base portales_go_dev) y,
// opcionalmente, el simulador del plugin de WordPress en el puerto 8098.
//   php tools/dev/serve.php           -> panel en http://127.0.0.1:8099
//   php tools/dev/serve.php wp-mock   -> simulador WordPress en http://127.0.0.1:8098

declare(strict_types=1);

putenv('PORTALES_ENV_FILE=.env.dev');
$root = dirname(__DIR__, 2);
$php = escapeshellarg(PHP_BINARY);

if (($argv[1] ?? '') === 'wp-mock') {
    passthru($php . ' -S 127.0.0.1:8098 ' . escapeshellarg($root . '/tools/dev/wp-mock.php'));
    exit;
}

passthru($php . ' -S 127.0.0.1:8099 -t ' . escapeshellarg($root . '/public'));
