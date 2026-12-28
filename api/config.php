<?php

declare(strict_types=1);

$configuredSecret = trim((string) getenv('ESERBISYO_API_SECRET'));
$secretFile = __DIR__ . '/.api_secret.php';

if ($configuredSecret !== '') {
    define('ESERBISYO_API_SECRET', $configuredSecret);
} else {
    $secret = null;
    if (is_file($secretFile)) {
        $secretValue = include $secretFile;
        if (is_string($secretValue) && strlen($secretValue) >= 32) {
            $secret = $secretValue;
        }
    }

    if ($secret === null) {
        $secret = bin2hex(random_bytes(32));
        $written = file_put_contents(
            $secretFile,
            "<?php\nreturn " . var_export($secret, true) . ";\n",
            LOCK_EX
        );
        if ($written === false) {
            throw new RuntimeException('Unable to initialize the API authentication secret.');
        }
        @chmod($secretFile, 0600);
    }

    define('ESERBISYO_API_SECRET', $secret);
}
