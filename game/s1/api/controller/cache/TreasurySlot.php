<?php

$prefix = $engine->server->prefix;
$uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
$kid = isset($action[2]) && is_numeric($action[2]) && (int)$action[2] > 0 ? (int)$action[2] : 0;
if ($kid <= 0 && $uid > 0) {
    $uRow = query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
    $kid = $uRow ? (int)$uRow['kingdom'] : 0;
}

$slots = [];
if ($kid > 0) {
    try {
        $k = query("SELECT * FROM `{$prefix}kingdom` WHERE `id`=? LIMIT 1", [$kid])->fetch(PDO::FETCH_ASSOC);
        if ($k) {
            $leaders = [];
            if (!empty($k['king'])) $leaders[(int)$k['king']] = 1;
            foreach (['duke1', 'duke2', 'duke3', 'duke4'] as $dk) {
                if (!empty($k[$dk])) $leaders[(int)$k[$dk]] = 2;
            }
            $slotId = 1;
            foreach ($leaders as $pId => $kRole) {
                $tVillages = query(
                    "SELECT v.`wid` FROM `{$prefix}village` v
                     LEFT JOIN `{$prefix}field` f ON f.`wid`=v.`wid` AND f.`type`=27 AND f.`level`>0
                     WHERE v.`owner`=? AND (f.`id` IS NOT NULL OR v.`area`<>0)
                     GROUP BY v.`wid` ORDER BY v.`capitel` DESC",
                    [$pId]
                )->fetchAll(PDO::FETCH_COLUMN);
                if (empty($tVillages)) {
                    $capWid = (int)query("SELECT `wid` FROM `{$prefix}village` WHERE `owner`=? ORDER BY `capitel` DESC LIMIT 1", [$pId])->fetchColumn();
                    $slots[] = [
                        "name" => "TreasurySlot:" . $slotId,
                        "data" => [
                            "slotId" => $slotId,
                            "kingdomId" => $kid,
                            "playerId" => $pId,
                            "villageId" => $capWid,
                            "kingdomRole" => $kRole,
                        ],
                    ];
                    $slotId++;
                } else {
                    foreach ($tVillages as $vwid) {
                        $slots[] = [
                            "name" => "TreasurySlot:" . $slotId,
                            "data" => [
                                "slotId" => $slotId,
                                "kingdomId" => $kid,
                                "playerId" => $pId,
                                "villageId" => (int)$vwid,
                                "kingdomRole" => $kRole,
                            ],
                        ];
                        $slotId++;
                    }
                }
            }
        }
    } catch (Throwable $e) {}
}

$colSuffix = isset($action[2]) ? $action[2] : '';
$r = [
    "name" => "Collection:TreasurySlot:" . $colSuffix,
    "data" => [
        "operation" => 1,
        "cache" => $slots,
    ],
];
