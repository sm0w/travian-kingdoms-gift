<?php

if ($action[2] == "stationary") {
    $r = $engine->unit->getStay($action[3]);
} elseif ($action[2] == "moving") {
    $r = $engine->move->get($action[3]);
} elseif ($action[2] == "trapped") {
    $targetWid = isset($action[3]) ? (int)$action[3] : 0;
    $trappedList = [];
    if ($targetWid !== 0) {
        $rows = query(
            "SELECT s.`wid` AS loc_wid, u.*
             FROM `{$engine->server->prefix}troop_stay` s
             INNER JOIN `{$engine->server->prefix}units` u ON s.`unit`=u.`id`
             WHERE (s.`wid`=? OR u.`wid`=?) AND s.`owner`=-1",
            [$targetWid, $targetWid]
        )->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $homeV = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$row['wid']])->fetch(PDO::FETCH_ASSOC);
            $homeP = $homeV ? $engine->account->getById($homeV['owner']) : null;
            $locV = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$row['loc_wid']])->fetch(PDO::FETCH_ASSOC);
            $locP = $locV ? $engine->account->getById($locV['owner']) : null;
            $tribeId = $homeP ? max(1, (int)$homeP['tribe']) : 1;
            $trappedList[] = [
                "name" => "Troops:" . $row['id'],
                "data" => [
                    "troopId" => $row['id'],
                    "tribeId" => $tribeId,
                    "capacity" => 0,
                    "filter" => "",
                    "playerId" => $homeP ? $homeP['uid'] : 0,
                    "playerName" => $homeP ? $homeP['username'] : '',
                    "villageId" => $row['wid'],
                    "villageName" => $homeV ? $homeV['vname'] : '',
                    "villageIdSupply" => $row['wid'],
                    "playerIdLocation" => $locP ? $locP['uid'] : 0,
                    "playerNameLocation" => $locP ? $locP['username'] : '',
                    "villageIdLocation" => $row['loc_wid'],
                    "villageNameLocation" => $locV ? $locV['vname'] : '',
                    "status" => "trapped",
                    "supplyTroops" => 0,
                    "units" => [
                        1 => $row['u1'], 2 => $row['u2'], 3 => $row['u3'], 4 => $row['u4'],
                        5 => $row['u5'], 6 => $row['u6'], 7 => $row['u7'], 8 => $row['u8'],
                        9 => $row['u9'], 10 => $row['u10'], 11 => $row['u11'],
                    ],
                ],
            ];
        }
    }
    $r = array(
        "name" => "Collection:Troops:trapped:" . $action[3],
        "data" => array(
            "operation" => 1,
            "cache" => $trappedList,
        )
    );
} elseif ($action[2] == "elsewhere") {
    $homeWid = isset($action[3]) ? (int)$action[3] : 0;
    $elsewhereList = [];
    if ($homeWid !== 0) {
        $rows = query(
            "SELECT s.`wid` AS loc_wid, u.*
             FROM `{$engine->server->prefix}troop_stay` s
             INNER JOIN `{$engine->server->prefix}units` u ON s.`unit`=u.`id`
             WHERE u.`wid`=? AND s.`wid`<>? AND s.`owner`<>-1",
            [$homeWid, $homeWid]
        )->fetchAll(PDO::FETCH_ASSOC);
        $homeV = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$homeWid])->fetch(PDO::FETCH_ASSOC);
        $homeP = $homeV ? $engine->account->getById($homeV['owner']) : null;
        $tribeId = $homeP ? max(1, (int)$homeP['tribe']) : 1;
        foreach ($rows as $row) {
            $locV = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$row['loc_wid']])->fetch(PDO::FETCH_ASSOC);
            $locP = $locV ? $engine->account->getById($locV['owner']) : null;
            $supply = 0;
            for ($i = 1; $i <= 10; $i++) {
                $supply += (int)$row['u' . $i] * (int)UnitData::get($i + (($tribeId - 1) * 10), 'pop');
            }
            $elsewhereList[] = [
                "name" => "Troops:" . $row['id'],
                "data" => [
                    "troopId" => $row['id'],
                    "tribeId" => $tribeId,
                    "capacity" => 0,
                    "filter" => "",
                    "playerId" => $homeP ? $homeP['uid'] : 0,
                    "playerName" => $homeP ? $homeP['username'] : '',
                    "villageId" => $homeWid,
                    "villageName" => $homeV ? $homeV['vname'] : '',
                    "villageIdSupply" => $row['loc_wid'],
                    "playerIdLocation" => $locP ? $locP['uid'] : 0,
                    "playerNameLocation" => $locP ? $locP['username'] : '',
                    "villageIdLocation" => $row['loc_wid'],
                    "villageNameLocation" => $locV ? $locV['vname'] : '',
                    "status" => "support",
                    "supplyTroops" => $supply,
                    "units" => [
                        1 => $row['u1'], 2 => $row['u2'], 3 => $row['u3'], 4 => $row['u4'],
                        5 => $row['u5'], 6 => $row['u6'], 7 => $row['u7'], 8 => $row['u8'],
                        9 => $row['u9'], 10 => $row['u10'], 11 => $row['u11'],
                    ],
                ],
            ];
        }
    }
    $r = array(
        "name" => "Collection:Troops:elsewhere:" . $action[3],
        "data" => array(
            "operation" => 1,
            "cache" => $elsewhereList,
        )
    );
}