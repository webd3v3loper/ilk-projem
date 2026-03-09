<?php
/**
 * .env dosyasını yükler; getenv() ile erişilir.
 * .env yoksa veya satır boş/yorum ise atlanır. Değerler tırnak içinde olabilir.
 */
$envFile = dirname(__DIR__) . '/.env';
if (!is_file($envFile)) {
    return;
}
$lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if (!$lines) {
    return;
}
foreach ($lines as $line) {
    $line = trim($line);
    if ($line === '' || strpos($line, '#') === 0) {
        continue;
    }
    if (strpos($line, '=') === false) {
        continue;
    }
    $key = trim(substr($line, 0, strpos($line, '=')));
    $value = trim(substr($line, strpos($line, '=') + 1));
    if ($key === '') {
        continue;
    }
    if (preg_match('/^["\'](.+)["\']\s*$/', $value, $m)) {
        $value = $m[1];
    }
    putenv($key . '=' . $value);
    $_ENV[$key] = $value;
}
