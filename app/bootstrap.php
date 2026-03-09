<?php
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/helpers.php';
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $base = __DIR__ . '/';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) return;
    $rel = substr($class, $len);
    $file = $base . str_replace('\\', '/', $rel) . '.php';
    if (file_exists($file)) require $file;
});
