<?php

declare(strict_types=1);

// The built-in dev server routes everything to this script; serve static
// assets (the Vue demo page) directly when the file exists.
if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (is_string($path) && !str_contains($path, '..')) {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($extension, ['html', 'css', 'js', 'ico', 'png', 'svg'], true) && is_file(__DIR__ . $path)) {
            return false;
        }
    }
}

ini_set('display_errors', '0');

defined('YII_DEBUG') || define('YII_DEBUG', false);
defined('YII_ENV') || define('YII_ENV', 'prod');

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../vendor/yiisoft/yii2/Yii.php';

$config = require __DIR__ . '/../config/web.php';

(new yii\web\Application($config))->run();
