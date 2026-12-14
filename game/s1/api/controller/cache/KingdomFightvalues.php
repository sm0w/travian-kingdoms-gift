<?php

$prefix = $engine->server->prefix;
$uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
$kid = isset($action[2]) && is_numeric($action[2]) && (int)$action[2] > 0 ? (int)$action[2] : 0;
if ($kid <= 0 && $uid > 0) {
    $uRow = query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
    $kid = $uRow ? (int)$uRow['kingdom'] : 0;
}
$items = [];
if ($kid > 0 && method_exists($engine->kingdom, 'getFightStrengthRanks')) {
    try {
        $ranks = $engine->kingdom->getFightStrengthRanks($kid);
        if (is_array($ranks)) {
            foreach ($ranks as $rk) {
                $pid = (int)($rk['playerId'] ?? 0);
                if ($pid > 0) {
                    $items[] = [
                        "name" => "KingdomFightvalues:" . $pid,
                        "data" => $rk,
                    ];
                }
            }
        }
    } catch (Throwable $e) {}
}
$r = [
    "name" => "Collection:KingdomFightvalues:" . ($action[2] ?? ''),
    "data" => [
        "operation" => 1,
        "cache" => $items,
    ],
];
