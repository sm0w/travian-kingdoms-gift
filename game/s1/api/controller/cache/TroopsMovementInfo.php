<?php

$prefix = $engine->server->prefix;
$subKey = $action[3] ?? '';
$movesOut = [];
try {
    $now = time();
    if ($subKey !== '' && is_numeric($subKey)) {
        $targetWid = (int)$subKey;
        $rows = query(
            "SELECT m.*, vs.`vname` AS src_name, vt.`vname` AS dst_name, vt.`owner` AS dst_owner, ut.`username` AS dst_player
             FROM `{$prefix}troop_move` m
             LEFT JOIN `{$prefix}village` vs ON m.`from` = vs.`wid`
             LEFT JOIN `{$prefix}village` vt ON m.`to` = vt.`wid`
             LEFT JOIN `{$prefix}user` ut ON vt.`owner` = ut.`uid`
             WHERE m.`to`=? AND m.`type` IN (3, 4, 47) AND m.`end`>?
             ORDER BY m.`end` ASC",
            [$targetWid, $now]
        )->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
        $uRow = $uid > 0 ? query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC) : null;
        $kid = $uRow ? (int)$uRow['kingdom'] : 0;
        if ($kid > 0) {
            $rows = query(
                "SELECT m.*, vs.`vname` AS src_name, vt.`vname` AS dst_name, vt.`owner` AS dst_owner, ut.`username` AS dst_player
                 FROM `{$prefix}troop_move` m
                 INNER JOIN `{$prefix}village` vt ON m.`to` = vt.`wid`
                 INNER JOIN `{$prefix}user` ut ON vt.`owner` = ut.`uid`
                 LEFT JOIN `{$prefix}village` vs ON m.`from` = vs.`wid`
                 WHERE ut.`kingdom`=? AND m.`type` IN (3, 4, 47) AND m.`end`>?
                 ORDER BY m.`end` ASC",
                [$kid, $now]
            )->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $rows = [];
        }
    }
    foreach ($rows as $rw) {
        $tid = (int)$rw['unit'];
        $movesOut[] = [
            "name" => "TroopsMovementInfo:" . $tid,
            "data" => [
                "troopId" => $tid,
                "villageIdStart" => (int)$rw['from'],
                "villageNameStart" => $rw['src_name'] ?? '',
                "villageIdTarget" => (int)$rw['to'],
                "villageNameTarget" => $rw['dst_name'] ?? '',
                "playerNameTarget" => $rw['dst_player'] ?? '',
                "playerIdTarget" => (int)($rw['dst_owner'] ?? 0),
                "timeStart" => (int)$rw['start'],
                "timeFinish" => (int)$rw['end'],
                "movementType" => (int)$rw['type'],
                "resources" => [1 => 0, 2 => 0, 3 => 0, 4 => 0],
                "treasures" => 0,
                "spyTarget" => 0,
                "catapultTarget1" => 0,
                "catapultTarget2" => 0,
            ],
        ];
    }
} catch (Throwable $e) {}

$r = [
    "name" => "Collection:TroopsMovementInfo:" . ($action[2] ?? 'attackVillage') . (isset($action[3]) ? (':' . $action[3]) : ''),
    "data" => [
        "operation" => 1,
        "cache" => $movesOut,
    ],
];
