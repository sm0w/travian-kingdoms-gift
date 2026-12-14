<?php

$uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
$sub = $action[2] ?? 'bidden';
if ($sub === 'bidden') {
    $r = $engine->auction->getBidden($uid);
} else {
    $pageData = $engine->auction->runningPage(['page' => 0]);
    $r = [
        "name" => "Collection:Auction:" . $sub,
        "data" => $pageData,
    ];
}
