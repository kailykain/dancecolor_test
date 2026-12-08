<?php

declare(strict_types=1);

use Dancecolor\Start\services\Loader;

require __DIR__ . '/../vendor/autoload.php';

$loader = new Loader();
$data = $loader->loadData();