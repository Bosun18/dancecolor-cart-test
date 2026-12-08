<?php

declare(strict_types=1);

$dataPath = getenv('DATA_PATH');

return [
    'dataPath' => is_string($dataPath) && $dataPath !== '' ? $dataPath : dirname(__DIR__) . '/data',
];
