<?php
include 'C:/laragon/www/travian5/game/s1/engine/engine.php';

$uid = 122;
$player = $engine->account->getById($uid);
$qList = !empty($player['quest']) ? explode(',', $player['quest']) : [];

$vRow = query("SELECT wid, vname FROM `{$engine->server->prefix}village` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
$wid = $vRow ? (int)$vRow['wid'] : 0;
$fields = $wid ? query("SELECT type, level FROM `{$engine->server->prefix}field` WHERE `wid`=?", [$wid])->fetchAll(PDO::FETCH_ASSOC) : [];
$maxLvl = [];
$minLvl = [];
foreach ($fields as $f) {
    $t = (int)$f['type'];
    $l = (int)$f['level'];
    if (!isset($maxLvl[$t]) || $l > $maxLvl[$t]) $maxLvl[$t] = $l;
    if (!isset($minLvl[$t]) || $l < $minLvl[$t]) $minLvl[$t] = $l;
}

$unitsRow = $wid ? query("SELECT * FROM `{$engine->server->prefix}units` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC) : null;
$totalUnits = 0;
if ($unitsRow) {
    for ($u = 1; $u <= 50; $u++) {
        $totalUnits += (int)($unitsRow['u' . $u] ?? 0);
    }
}
$villageCount = (int)query("SELECT count(*) FROM `{$engine->server->prefix}village` WHERE `owner`=?", [$uid])->fetchColumn();
$hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
$tut = (int)($player['tutorial'] ?? 0);

$wrenDone = 0;
$wrenOpen = 0;
$marcusDone = 0;
$marcusOpen = 0;
$chiefDone = 0;
$chiefOpen = 0;

$wrenQuests = [600, 601, 602, 603, 604, 605, 606, 607, 608, 609, 610, 611, 612, 613, 621, 622, 623, 624, 625, 626, 627, 628, 629, 630, 631, 632, 633, 634, 635, 636, 637, 638, 639, 640, 641, 642, 643, 644, 660, 561];
$marcusQuests = [501, 502, 503, 504, 505, 506, 507, 508, 509, 510, 511, 512, 514, 516, 517, 518, 524, 526, 536, 538, 539, 540];
$chiefQuests = [202, 205, 533, 701, 702, 703, 704, 705, 712, 713, 714, 715, 716, 717, 721, 722, 731, 732, 733, 734, 735, 736, 737, 741, 742, 901, 902, 903, 904, 905, 906];

echo "Wren check:\n";
foreach ($wrenQuests as $q) {
    if (in_array($q, $qList)) continue;
    // test condition
    if ($q == 600 && ($maxLvl[1]??0)>=1 && ($maxLvl[2]??0)>=1 && ($maxLvl[3]??0)>=1 && ($maxLvl[4]??0)>=1) {
        $wrenDone++;
        echo " - Quest $q DONE\n";
    } else {
        $wrenOpen++;
    }
}
echo "Wren done: $wrenDone, open: $wrenOpen\n";
