<?php
include 'C:/laragon/www/travian5/game/s1/engine/engine.php';

// Let's test checking village fields for uid 122
$uid = 122;
$vRow = query("SELECT wid FROM `{$engine->server->prefix}village` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
$wid = $vRow ? (int)$vRow['wid'] : 0;
echo "Owner wid: $wid\n";

$fields = query("SELECT type, level FROM `{$engine->server->prefix}field` WHERE `wid`=?", [$wid])->fetchAll(PDO::FETCH_ASSOC);
$maxLvl = [];
$minLvl = [];
foreach ($fields as $f) {
    $t = (int)$f['type'];
    $l = (int)$f['level'];
    if (!isset($maxLvl[$t]) || $l > $maxLvl[$t]) $maxLvl[$t] = $l;
    if (!isset($minLvl[$t]) || $l < $minLvl[$t]) $minLvl[$t] = $l;
}
echo "Building types present in village:\n";
print_r($maxLvl);
