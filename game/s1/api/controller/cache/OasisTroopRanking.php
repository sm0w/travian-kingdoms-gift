<?php

$oasisId = isset($action[2]) ? (int)$action[2] : 0;
$ranks = [];
if ($oasisId !== 0 && isset($engine->oasis) && method_exists($engine->oasis, 'getRankList')) {
    try {
        $ranks = $engine->oasis->getRankList($oasisId);
    } catch (Throwable $e) {}
}
$r = [
    "name" => "Collection:OasisTroopRanking:" . ($action[2] ?? ''),
    "data" => [
        "operation" => 1,
        "cache" => is_array($ranks) ? $ranks : [],
    ],
];
