<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Wpdew\Order\Razom\Razom;

session_start();

if (!isset($_SESSION['utms']) || !is_array($_SESSION['utms'])) {
    $_SESSION['utms'] = [];
}

$utmParams = ['utm_source', 'utm_medium', 'utm_term', 'utm_content', 'utm_campaign'];
foreach ($utmParams as $utm) {
    if (isset($_GET[$utm])) {
        $_SESSION['utms'][$utm] = (string) $_GET[$utm];
    }
}

$razom = new Razom(__DIR__ . '/razom-data');
$result = $razom->processOrder($_POST, $_SERVER, $_SESSION);

header('Content-Type: application/json; charset=UTF-8');
echo json_encode($result, JSON_UNESCAPED_UNICODE);
