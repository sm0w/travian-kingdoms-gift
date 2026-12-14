<?php
include 'C:/laragon/www/travian5/game/s1/engine/engine.php';

function evaluateQuests($uid) {
    global $engine;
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

    $wrenQuests = [600, 601, 602, 603, 604, 605, 606, 607, 608, 609, 610, 611, 612, 613, 621, 622, 623, 624, 625, 626, 627, 628, 629, 630, 631, 632, 633, 634, 635, 636, 637, 638, 639, 640, 641, 642, 643, 644, 660, 561];
    $marcusQuests = [501, 502, 503, 504, 505, 506, 507, 508, 509, 510, 511, 512, 513, 514, 515, 516, 517, 518, 519, 520, 521, 522, 523, 524, 526, 534, 535, 536, 537, 538, 539, 540];
    $chiefQuests = [202, 205, 533, 701, 702, 703, 704, 705, 712, 713, 714, 715, 716, 717, 721, 722, 731, 732, 733, 734, 735, 736, 737, 741, 742, 901, 902, 903, 904, 905, 906];
    $adventurerQuests = [801, 811, 812, 813, 814, 815, 820, 821, 822, 823, 824, 825, 826, 827, 828, 829, 830, 831, 832, 833, 834, 835, 836, 837, 838, 850];

    $all = array_merge($chiefQuests, $marcusQuests, $wrenQuests, $adventurerQuests);
    $npcStatus = [1 => ['done' => [], 'open' => []], 3 => ['done' => [], 'open' => []], 9 => ['done' => [], 'open' => []], 11 => ['done' => [], 'open' => []]];

    foreach ($all as $q) {
        $giver = 0;
        if (in_array($q, $wrenQuests)) $giver = 1;
        elseif (in_array($q, $marcusQuests)) $giver = 3;
        elseif (in_array($q, $chiefQuests)) $giver = 9;
        elseif (in_array($q, $adventurerQuests)) $giver = 11;

        if (in_array($q, $qList)) {
            // Already finished
            continue;
        }

        $met = false;
        switch ($q) {
            case 600: $met = ($maxLvl[1] ?? 0) >= 1 && ($maxLvl[2] ?? 0) >= 1 && ($maxLvl[3] ?? 0) >= 1 && ($maxLvl[4] ?? 0) >= 1; break;
            case 601: $met = ($maxLvl[1] ?? 0) >= 1; break;
            case 602: $met = ($maxLvl[2] ?? 0) >= 1; break;
            case 603: $met = ($maxLvl[3] ?? 0) >= 1; break;
            case 604: $met = ($maxLvl[1] ?? 0) >= 2 && ($maxLvl[2] ?? 0) >= 2 && ($maxLvl[3] ?? 0) >= 2 && ($maxLvl[4] ?? 0) >= 2; break;
            case 605: $met = ($minLvl[1] ?? 0) >= 2 && ($minLvl[2] ?? 0) >= 2 && ($minLvl[3] ?? 0) >= 2 && ($minLvl[4] ?? 0) >= 2; break;
            case 606: $met = ($maxLvl[1] ?? 0) >= 5 && ($maxLvl[2] ?? 0) >= 5 && ($maxLvl[3] ?? 0) >= 5 && ($maxLvl[4] ?? 0) >= 5; break;
            case 607: $met = ($minLvl[1] ?? 0) >= 5 && ($minLvl[2] ?? 0) >= 5 && ($minLvl[3] ?? 0) >= 5 && ($minLvl[4] ?? 0) >= 5; break;
            case 608: $met = ($maxLvl[10] ?? 0) >= 5; break;
            case 609: $met = ($minLvl[1] ?? 0) >= 7 && ($minLvl[2] ?? 0) >= 7 && ($minLvl[3] ?? 0) >= 7 && ($minLvl[4] ?? 0) >= 7; break;
            case 610: $met = ($maxLvl[1] ?? 0) >= 10; break;
            case 611: $met = ($maxLvl[2] ?? 0) >= 10; break;
            case 612: $met = ($maxLvl[3] ?? 0) >= 10; break;
            case 613: $met = ($minLvl[1] ?? 0) >= 3 && ($minLvl[2] ?? 0) >= 3 && ($minLvl[3] ?? 0) >= 3 && ($minLvl[4] ?? 0) >= 3; break;
            case 621: $met = ($maxLvl[4] ?? 0) >= 1; break;
            case 622: $met = ($minLvl[4] ?? 0) >= 2; break;
            case 623: $met = ($maxLvl[4] ?? 0) >= 5; break;
            case 624: $met = ($maxLvl[8] ?? 0) >= 1; break;
            case 625: $met = ($maxLvl[11] ?? 0) >= 3; break;
            case 626: $met = ($maxLvl[4] ?? 0) >= 10; break;
            case 627: $met = ($maxLvl[9] ?? 0) >= 1; break;
            case 628: $met = ($maxLvl[10] ?? 0) >= 3; break;
            case 629: $met = ($minLvl[4] ?? 0) >= 5; break;
            case 630: $met = ($minLvl[4] ?? 0) >= 7; break;
            case 632: $met = ($maxLvl[6] ?? 0) >= 1; break;
            case 633: $met = ($maxLvl[5] ?? 0) >= 1; break;
            case 634: $met = ($maxLvl[7] ?? 0) >= 1; break;
            case 635: $met = ($minLvl[1] ?? 0) >= 10 && ($minLvl[2] ?? 0) >= 10 && ($minLvl[3] ?? 0) >= 10; break;
            case 636: $met = ($minLvl[4] ?? 0) >= 10; break;
            case 643: $met = ($minLvl[4] ?? 0) >= 3; break;
            case 644: $met = ($maxLvl[10] ?? 0) >= 10; break;

            case 501: $met = ($maxLvl[23] ?? 0) >= 1; break;
            case 504: $met = $totalUnits >= 5; break;
            case 505: $met = $totalUnits >= 25; break;
            case 506: $met = $totalUnits >= 100; break;
            case 507: $met = $totalUnits >= 250; break;
            case 503: $met = $totalUnits >= 500; break;
            case 508: $met = $totalUnits >= 1000; break;
            case 502: $met = $totalUnits >= 3000; break;
            case 509: $met = $totalUnits >= 10000; break;
            case 510: $met = ($maxLvl[13] ?? 0) >= 3; break;
            case 511: $met = ($maxLvl[19] ?? 0) >= 3; break;
            case 512: $met = ($maxLvl[22] ?? 0) >= 5; break;
            case 514: $met = $totalUnits >= 1; break;
            case 526: $met = ($maxLvl[23] ?? 0) >= 5; break;
            case 536: $met = ($maxLvl[22] ?? 0) >= 1; break;
            case 538: $met = ($maxLvl[20] ?? 0) >= 1; break;
            case 539: $met = ($maxLvl[21] ?? 0) >= 1; break;

            case 202: $met = !empty($vRow['vname']) && stripos($vRow['vname'], "'s village") === false; break;
            case 205: $met = $tut >= 22; break;
            case 533: $met = ($maxLvl[18] ?? 0) >= 1; break;
            case 701: $met = ($maxLvl[17] ?? 0) >= 1; break;
            case 702: $met = ($maxLvl[10] ?? 0) >= 1; break;
            case 703: $met = ($maxLvl[11] ?? 0) >= 1; break;
            case 704: $met = ($maxLvl[11] ?? 0) >= 5; break;
            case 705: $met = ($maxLvl[11] ?? 0) >= 10; break;
            case 712: $met = ($maxLvl[25] ?? 0) >= 1 || ($maxLvl[26] ?? 0) >= 1; break;
            case 713: $met = ($maxLvl[17] ?? 0) >= 5; break;
            case 714: $met = ($maxLvl[25] ?? 0) >= 5 || ($maxLvl[26] ?? 0) >= 5; break;
            case 733: $met = ($maxLvl[24] ?? 0) >= 1; break;
            case 734: $met = $villageCount >= 5; break;
            case 735: $met = $villageCount >= 10; break;
            case 902: $met = ($hero && (int)($hero['level'] ?? 0) >= 2); break;

            case 801: $met = ($hero && (int)($hero['level'] ?? 0) >= 1); break;
            case 831: $met = ($hero && (int)($hero['level'] ?? 0) >= 5); break;
        }

        if ($met) {
            $npcStatus[$giver]['done'][] = $q;
        } else {
            $npcStatus[$giver]['open'][] = $q;
        }
    }
    return $npcStatus;
}

$res = evaluateQuests(122);
echo "UID 122 Quests per NPC:\n";
foreach ($res as $npc => $data) {
    echo "NPC $npc: " . count($data['done']) . " done, " . count($data['open']) . " open\n";
    if (!empty($data['done'])) echo "   Done sample: " . implode(',', array_slice($data['done'], 0, 5)) . "\n";
    if (!empty($data['open'])) echo "   Open sample: " . implode(',', array_slice($data['open'], 0, 5)) . "\n";
}
