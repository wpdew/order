<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Wpdew\Order\Razom\Razom;

session_start();

$razom = new Razom(__DIR__ . '/razom-data');
echo $razom->renderAdmin($_SERVER, $_GET, $_POST, $_SESSION);
