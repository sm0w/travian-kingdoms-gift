<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: *');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

include_once __DIR__ . '/../engine/session.php';

$page = new Page();
!isset($a) ? $a = 0 : false;
if ($page->getURI($a + 1) == "name.html") {
    include_once __DIR__.'/_name.php';
} elseif ($page->getURI($a + 1) == "proxy.html") {
    include_once __DIR__.'/_proxy.php';
} else {
    echo "<pre>";
    var_dump($page->getURI());
    echo "</pre>";
}