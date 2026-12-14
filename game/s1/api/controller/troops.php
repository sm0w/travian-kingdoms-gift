<?php

if ($data['action'] == "getMarkers") {
    $return = (array(
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
    if (count($engine->village->getAll('own')) > 0 && $_SESSION[$engine->server->prefix . 'tutorial'] >= 256) {
        $return['response'][count($return['response'])] = $engine->account->getAjax($_SESSION[$engine->server->prefix . 'uid']);
    }
    echo json_encode($return);
} elseif ($data['action'] == "checkTarget") {
    $r = $engine->unit->checkTarget(
        $data['params']['destVillageId'] ?? 0,
        $data['params']['villageId'] ?? 0,
        $data['params']['movementType'] ?? 3,
        $data['params']['heroPresent'] ?? false,
        $data['params']['redeployHero'] ?? false,
        true
    );
    echo json_encode([
        "response" => $r,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "send") {
    $vid = (int)($data['params']['villageId'] ?? 0);
    $extra = [
        'catapultTarget1' => (int)($data['params']['catapultTarget1'] ?? ($data['params']['cata1'] ?? 0)),
        'catapultTarget2' => (int)($data['params']['catapultTarget2'] ?? ($data['params']['cata2'] ?? 0)),
    ];
    $engine->move->send(
        $vid,
        $data['params']['destVillageId'] ?? 0,
        $data['params']['movementType'] ?? 3,
        $data['params']['spyMission'] ?? '',
        $data['params']['redeployHero'] ?? false,
        $data['params']['units'] ?? [],
        $extra
    );
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $respCache = [
        $engine->unit->getStay($vid),
        $engine->move->get($vid),
    ];
    if ($uid > 0 && !empty($data['params']['units'][11])) {
        $respCache[] = $engine->hero->get($uid);
    }
    echo json_encode([
        "response" => [],
        "cache" => $respCache,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "abortTroopMovement") {
    $village = $engine->move->abort($data['params']['troopId']);
    echo json_encode(array(
        "response" => array(),
        "cache" => array(
            $engine->unit->getStay($village),
            $engine->move->get($village),
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "fightSimulate") {
    $sum = $engine->unit->calculate_power($data['params']);

    echo json_encode(array(
        "response" => $sum,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "fetchTributesForVillages") {
    $wid = (int)($data['params']['villageId'] ?? 0);
    $destIds = $data['params']['destVillageIds'] ?? [];
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cache = [];
    if ($wid > 0 && is_array($destIds) && $uid > 0) {
        $kingRow = query("SELECT `kingdom`, `plus` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
        $kingKid = $kingRow ? (int)$kingRow['kingdom'] : 0;
        $role = ($kingKid > 0) ? (int)$engine->kingdom->getRole($kingKid, $uid) : 0;
        $collectorV = query("SELECT `owner`, `maxstore`, `maxcrop` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$wid])->fetch(PDO::FETCH_ASSOC);
        if ($kingKid > 0 && ($role === 1 || $role === 2) && $collectorV && (int)$collectorV['owner'] === $uid) {
            $nowTs = time();
            $totalW = 0; $totalC = 0; $totalI = 0; $totalF = 0;
            foreach ($destIds as $dWid) {
                $dWid = (int)$dWid;
                $dv = query("SELECT v.*, u.`kingdom` FROM `{$engine->server->prefix}village` v LEFT JOIN `{$engine->server->prefix}user` u ON v.`owner`=u.`uid` WHERE v.`wid`=? LIMIT 1", [$dWid])->fetch(PDO::FETCH_ASSOC);
                $allowTrib = isset($dv['allowTributeCollection']) ? (int)$dv['allowTributeCollection'] : 1;
                if ($dv && (int)$dv['kingdom'] === $kingKid && (int)$dv['owner'] !== $uid && $allowTrib === 1) {
                    $lastFetch = !empty($dv['lastTributeFetch']) ? (int)$dv['lastTributeFetch'] : (!empty($dv['settled']) ? (int)$dv['settled'] : ($nowTs - 1800));
                    $elapsed = max(0, $nowTs - $lastFetch);
                    $tribCap = max(800, (int)round($dv['maxstore'] * 0.25));
                    $rCfgT = class_exists('GameRulesConfig') ? GameRulesConfig::get($engine->server->prefix) : [];
                    $tribRateT = max(0.0, min(0.80, ((float)($rCfgT['balancing']['tribute_percent'] ?? 20)) / 100.0));
                    $tw = min($tribCap, (int)floor((max(0.0, (float)$dv['pwood']) * $tribRateT / 3600.0) * $elapsed));
                    $tc = min($tribCap, (int)floor((max(0.0, (float)$dv['pclay']) * $tribRateT / 3600.0) * $elapsed));
                    $ti = min($tribCap, (int)floor((max(0.0, (float)$dv['piron']) * $tribRateT / 3600.0) * $elapsed));
                    if (($tw + $tc + $ti) >= 50) {
                        $totalW += $tw;
                        $totalC += $tc;
                        $totalI += $ti;
                        query("UPDATE `{$engine->server->prefix}village` SET `lastTributeFetch`=? WHERE `wid`=?", [$nowTs, $dWid]);
                        $govV = $engine->village->get($dWid);
                        $cache[] = $govV;
                        if (!empty($dv['owner'])) {
                            $engine->auto->emitCache((int)$dv['owner'], $govV);
                        }
                    }
                }
            }
            if ($totalW + $totalC + $totalI > 0) {
                $engine->auto->procRes($wid);
                $hasPlus = ((int)($kingRow['plus'] ?? 0) === -1 || (int)($kingRow['plus'] ?? 0) > $nowTs);
                $capS = (float)$collectorV['maxstore'] * ($hasPlus ? 1.25 : 1.0);
                query("UPDATE `{$engine->server->prefix}village` SET `wood`=LEAST(?, `wood`+?), `clay`=LEAST(?, `clay`+?), `iron`=LEAST(?, `iron`+?) WHERE `wid`=?", [
                    $capS, $totalW, $capS, $totalC, $capS, $totalI, $wid
                ]);
                $cache[] = $engine->village->get($wid);
            }
        }
    }
    echo json_encode([
        "response" => [],
        "cache" => $cache,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "startFarmListRaid" || $data['action'] == "startPartialFarmListRaid") {
    include_once __DIR__ . '/../../engine/farmlist_helper.php';
    $wid = (int)($data['params']['villageId'] ?? ($_COOKIE['village'] ?? 0));
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cache = [];
    if ($wid > 0 && $uid > 0) {
        $vRow = query("SELECT `owner` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$wid])->fetch(PDO::FETCH_ASSOC);
        if ($vRow && (int)$vRow['owner'] === $uid) {
            try {
                FarmListHelper::ensureTables($engine->server->prefix);
                $entries = [];
                $touchedLists = [];
                if ($data['action'] == "startPartialFarmListRaid" && !empty($data['params']['entryIds']) && is_array($data['params']['entryIds'])) {
                    $ids = array_map('intval', $data['params']['entryIds']);
                    if (!empty($ids)) {
                        $ph = implode(',', array_fill(0, count($ids), '?'));
                        $entries = query("SELECT * FROM `{$engine->server->prefix}farmlist_entry` WHERE `owner`=? AND `id` IN ($ph)", array_merge([$uid], $ids))->fetchAll(PDO::FETCH_ASSOC);
                    }
                } elseif (!empty($data['params']['listIds']) && is_array($data['params']['listIds'])) {
                    $lids = array_map('intval', $data['params']['listIds']);
                    if (!empty($lids)) {
                        $ph = implode(',', array_fill(0, count($lids), '?'));
                        $entries = query("SELECT * FROM `{$engine->server->prefix}farmlist_entry` WHERE `owner`=? AND `listId` IN ($ph)", array_merge([$uid], $lids))->fetchAll(PDO::FETCH_ASSOC);
                    }
                }
                foreach ($entries as $ent) {
                    $destWid = (int)($ent['targetVillageId'] ?? ($ent['wid'] ?? 0));
                    $units = !empty($ent['units']) ? json_decode($ent['units'], true) : [];
                    if ($destWid !== 0 && is_array($units) && array_sum($units) > 0) {
                        $sent = $engine->move->send($wid, $destWid, 4, '', false, $units);
                        if ($sent !== false) {
                            $touchedLists[(int)$ent['listId']] = true;
                        }
                    }
                }
                if (!empty($touchedLists)) {
                    $lidsUpd = array_keys($touchedLists);
                    $phUpd = implode(',', array_fill(0, count($lidsUpd), '?'));
                    query("UPDATE `{$engine->server->prefix}farmlist` SET `last_sent`=? WHERE `id` IN ($phUpd)", array_merge([time()], $lidsUpd));
                }
                $cache[] = FarmListHelper::getListCollectionCache($engine->server->prefix, $uid);
            } catch (Throwable $e) {}
            $cache[] = $engine->unit->getStay($wid);
            $cache[] = $engine->move->get($wid);
        }
    }
    echo json_encode([
        "response" => ["success" => true],
        "cache" => $cache,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "disband") {
    $troopId = (int)($data['params']['troopId'] ?? 0);
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cache = [];
    if ($troopId > 0 && $uid > 0) {
        $stay = query(
            "SELECT s.`id` AS stay_id, s.`wid` AS cur_wid, s.`owner` AS stay_owner, s.`unit` AS unit_id, u.`wid` AS home_wid,
                    v_cur.`owner` AS cur_owner, v_home.`owner` AS home_owner
             FROM `{$engine->server->prefix}troop_stay` s
             INNER JOIN `{$engine->server->prefix}units` u ON s.`unit` = u.`id`
             LEFT JOIN `{$engine->server->prefix}village` v_cur ON s.`wid` = v_cur.`wid`
             LEFT JOIN `{$engine->server->prefix}village` v_home ON u.`wid` = v_home.`wid`
             WHERE u.`id`=? OR s.`id`=? LIMIT 1",
            [$troopId, $troopId]
        )->fetch(PDO::FETCH_ASSOC);
        if ($stay && ((int)$stay['cur_owner'] === $uid || (int)$stay['home_owner'] === $uid || (int)$stay['stay_owner'] === $uid)) {
            $curWid = (int)$stay['cur_wid'];
            $unitId = (int)$stay['unit_id'];
            query("DELETE FROM `{$engine->server->prefix}troop_stay` WHERE `id`=?", [(int)$stay['stay_id']]);
            if ($unitId > 0) {
                query("DELETE FROM `{$engine->server->prefix}units` WHERE `id`=?", [$unitId]);
            }
            $cache[] = $engine->unit->getStay($curWid);
            $cache[] = $engine->village->get($curWid);
        }
    }
    echo json_encode([
        "response" => [],
        "cache" => $cache,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "moveTroopsHome") {
    $troopId = (int)($data['params']['troopId'] ?? 0);
    $reqUnits = isset($data['params']['units']) && is_array($data['params']['units']) ? $data['params']['units'] : null;
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cache = [];
    if ($troopId > 0 && $uid > 0) {
        $stay = query(
            "SELECT s.`id` AS stay_id, s.`wid` AS cur_wid, s.`owner` AS stay_owner, s.`unit` AS unit_id, u.*,
                    v_cur.`owner` AS cur_owner, v_home.`owner` AS home_owner
             FROM `{$engine->server->prefix}troop_stay` s
             INNER JOIN `{$engine->server->prefix}units` u ON s.`unit` = u.`id`
             LEFT JOIN `{$engine->server->prefix}village` v_cur ON s.`wid` = v_cur.`wid`
             LEFT JOIN `{$engine->server->prefix}village` v_home ON u.`wid` = v_home.`wid`
             WHERE u.`id`=? OR s.`id`=? LIMIT 1",
            [$troopId, $troopId]
        )->fetch(PDO::FETCH_ASSOC);
        if ($stay && ((int)$stay['cur_owner'] === $uid || (int)$stay['home_owner'] === $uid || (int)$stay['stay_owner'] === $uid)) {
            $curWid = (int)$stay['cur_wid'];
            $homeWid = (int)$stay['wid']; // u.wid is home village
            $unitId = (int)$stay['unit_id'];
            if ($homeWid !== 0 && $curWid !== $homeWid && $unitId > 0) {
                $sendUnits = [];
                $remainUnits = [];
                $totalSend = 0;
                $totalRemain = 0;
                for ($i = 1; $i <= 11; $i++) {
                    $avail = max(0, (int)($stay['u' . $i] ?? 0));
                    $take = ($reqUnits !== null && array_key_exists($i, $reqUnits)) ? min($avail, max(0, (int)$reqUnits[$i])) : ($reqUnits === null ? $avail : 0);
                    $sendUnits[$i] = $take;
                    $remainUnits[$i] = $avail - $take;
                    $totalSend += $take;
                    $totalRemain += ($avail - $take);
                }
                if ($totalSend > 0) {
                    $homePlayer = $engine->account->getByVillage($homeWid);
                    $tribe = max(1, (int)($homePlayer['tribe'] ?? 1));
                    $speeds = [];
                    for ($i = 1; $i <= 10; $i++) {
                        if ($sendUnits[$i] > 0) {
                            $speeds[] = UnitData::get(($tribe - 1) * 10 + $i, 'speed') * $engine->server->speed_unit;
                        }
                    }
                    if (!empty($sendUnits[11])) {
                        $speeds[] = 7 * $engine->server->speed_unit;
                    }
                    $dist = $engine->world->getDistance($curWid, $homeWid);
                    $minSpd = !empty($speeds) ? min($speeds) : (7 * $engine->server->speed_unit);
                    $dur = max(1, (int)round(($dist / max(0.1, $minSpd)) * 3600));
                    $newTid = $engine->unit->createUnit($homeWid, $sendUnits);
                    $homeOwnerUid = (int)($homePlayer['uid'] ?? $uid);
                    query("INSERT INTO `{$engine->server->prefix}troop_move` (`from`,`owner`,`to`,`type`,`spy`,`redeployHero`,`start`,`end`,`unit`,`data`) VALUES (?,?,?,?,?,?,?,?,?,?)", [
                        $curWid, $homeOwnerUid, $homeWid, 9, '', '', time(), time() + $dur, $newTid, ''
                    ]);
                    if ($totalRemain <= 0) {
                        query("DELETE FROM `{$engine->server->prefix}troop_stay` WHERE `id`=?", [(int)$stay['stay_id']]);
                        query("DELETE FROM `{$engine->server->prefix}units` WHERE `id`=?", [$unitId]);
                    } else {
                        query("UPDATE `{$engine->server->prefix}units` SET `u1`=?,`u2`=?,`u3`=?,`u4`=?,`u5`=?,`u6`=?,`u7`=?,`u8`=?,`u9`=?,`u10`=?,`u11`=? WHERE `id`=?", [
                            $remainUnits[1], $remainUnits[2], $remainUnits[3], $remainUnits[4], $remainUnits[5],
                            $remainUnits[6], $remainUnits[7], $remainUnits[8], $remainUnits[9], $remainUnits[10], $remainUnits[11],
                            $unitId
                        ]);
                    }
                    if ($homeOwnerUid > 0 && $homeOwnerUid !== $uid) {
                        $engine->auto->emitCache($homeOwnerUid, $engine->move->get($homeWid));
                    }
                }
                $cache[] = $engine->unit->getStay($curWid);
                $cache[] = $engine->move->get($curWid);
                if ((int)$stay['home_owner'] === $uid) {
                    $cache[] = $engine->move->get($homeWid);
                }
            }
        }
    }
    echo json_encode([
        "response" => [],
        "cache" => $cache,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "sendBackAll") {
    $wid = (int)($data['params']['villageId'] ?? 0);
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cache = [];
    if ($wid > 0 && $uid > 0) {
        $vCheck = query("SELECT `owner` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$wid])->fetch(PDO::FETCH_ASSOC);
        if ($vCheck && (int)$vCheck['owner'] === $uid) {
            $stays = query(
                "SELECT s.`id` AS stay_id, s.`wid` AS cur_wid, s.`unit` AS unit_id, u.*
                 FROM `{$engine->server->prefix}troop_stay` s
                 INNER JOIN `{$engine->server->prefix}units` u ON s.`unit` = u.`id`
                 WHERE s.`wid`=? AND u.`wid`<>?",
                [$wid, $wid]
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($stays as $stay) {
                $homeWid = (int)$stay['wid'];
                $unitId = (int)$stay['unit_id'];
                if ($homeWid !== 0 && $unitId > 0) {
                    $units = [];
                    $speeds = [];
                    $homePlayer = $engine->account->getByVillage($homeWid);
                    $tribe = max(1, (int)($homePlayer['tribe'] ?? 1));
                    for ($i = 1; $i <= 11; $i++) {
                        $cnt = max(0, (int)($stay['u' . $i] ?? 0));
                        $units[$i] = $cnt;
                        if ($cnt > 0 && $i <= 10) {
                            $speeds[] = UnitData::get(($tribe - 1) * 10 + $i, 'speed') * $engine->server->speed_unit;
                        } elseif ($cnt > 0 && $i == 11) {
                            $speeds[] = 7 * $engine->server->speed_unit;
                        }
                    }
                    if (array_sum($units) > 0) {
                        $dist = $engine->world->getDistance($wid, $homeWid);
                        $minSpd = !empty($speeds) ? min($speeds) : (7 * $engine->server->speed_unit);
                        $dur = max(1, (int)round(($dist / max(0.1, $minSpd)) * 3600));
                        $newTid = $engine->unit->createUnit($homeWid, $units);
                        $homeOwnerUid = (int)($homePlayer['uid'] ?? 0);
                        query("INSERT INTO `{$engine->server->prefix}troop_move` (`from`,`owner`,`to`,`type`,`spy`,`redeployHero`,`start`,`end`,`unit`,`data`) VALUES (?,?,?,?,?,?,?,?,?,?)", [
                            $wid, $homeOwnerUid, $homeWid, 9, '', '', time(), time() + $dur, $newTid, ''
                        ]);
                        if ($homeOwnerUid > 0) {
                            $engine->auto->emitCache($homeOwnerUid, $engine->move->get($homeWid));
                        }
                    }
                    query("DELETE FROM `{$engine->server->prefix}troop_stay` WHERE `id`=?", [(int)$stay['stay_id']]);
                    query("DELETE FROM `{$engine->server->prefix}units` WHERE `id`=?", [$unitId]);
                }
            }
            $cache[] = $engine->unit->getStay($wid);
            $cache[] = $engine->move->get($wid);
        }
    }
    echo json_encode([
        "response" => [],
        "cache" => $cache,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "release") {
    $troopId = (int)($data['params']['troopId'] ?? 0);
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cache = [];
    if ($troopId > 0 && $uid > 0) {
        $stay = query(
            "SELECT s.`id` AS stay_id, s.`wid` AS cur_wid, s.`unit` AS unit_id, u.*
             FROM `{$engine->server->prefix}troop_stay` s
             INNER JOIN `{$engine->server->prefix}units` u ON s.`unit` = u.`id`
             WHERE (u.`id`=? OR s.`id`=?) LIMIT 1",
            [$troopId, $troopId]
        )->fetch(PDO::FETCH_ASSOC);
        if ($stay) {
            $curWid = (int)$stay['cur_wid'];
            $homeWid = (int)$stay['wid'];
            $unitId = (int)$stay['unit_id'];
            $totalReleased = 0;
            $units = [];
            for ($i = 1; $i <= 11; $i++) {
                $units[$i] = max(0, (int)($stay['u' . $i] ?? 0));
                $totalReleased += $units[$i];
            }
            if ($homeWid !== 0 && $curWid !== $homeWid && $totalReleased > 0) {
                $homePlayer = $engine->account->getByVillage($homeWid);
                $homeOwnerUid = (int)($homePlayer['uid'] ?? 0);
                $dist = $engine->world->getDistance($curWid, $homeWid);
                $dur = max(1, (int)round(($dist / max(0.1, 7 * $engine->server->speed_unit)) * 3600));
                $newTid = $engine->unit->createUnit($homeWid, $units);
                query("INSERT INTO `{$engine->server->prefix}troop_move` (`from`,`owner`,`to`,`type`,`spy`,`redeployHero`,`start`,`end`,`unit`,`data`) VALUES (?,?,?,?,?,?,?,?,?,?)", [
                    $curWid, $homeOwnerUid, $homeWid, 9, '', '', time(), time() + $dur, $newTid, ''
                ]);
                query("UPDATE `{$engine->server->prefix}village` SET `traps_used`=GREATEST(0, `traps_used`-?) WHERE `wid`=?", [$totalReleased, $curWid]);
            }
            query("DELETE FROM `{$engine->server->prefix}troop_stay` WHERE `id`=?", [(int)$stay['stay_id']]);
            if ($unitId > 0) {
                query("DELETE FROM `{$engine->server->prefix}units` WHERE `id`=?", [$unitId]);
            }
            $cache[] = $engine->unit->getStay($curWid);
        }
    }
    echo json_encode([
        "response" => [],
        "cache" => $cache,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "setMarker") {
    $troopId = (int)($data['params']['troopId'] ?? 0);
    $marker = (int)($data['params']['marker'] ?? 0);
    if ($troopId > 0) {
        try {
            $col = query("SHOW COLUMNS FROM `{$engine->server->prefix}troop_move` LIKE 'marker'")->fetch();
            if (!$col) {
                query("ALTER TABLE `{$engine->server->prefix}troop_move` ADD COLUMN `marker` INT NOT NULL DEFAULT 0");
            }
            query("UPDATE `{$engine->server->prefix}troop_move` SET `marker`=? WHERE `id`=?", [$marker, $troopId]);
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
}

# Controller : troops
# Action : checkTarget
# Data : {"time":1456407904153,"serialNo":177,"response":{"srcVillageId":"-12421","srcVillageName":"phoomin2012's village","srcVillageTribe":"3","srcVillageType":"1","srcPlayerId":"3293","srcPlayerName":"phoomin2012","villageId":536920065,"villageName":"Robber hideout ","villageTribe":1,"villageType":5,"destPlayerId":-1,"destPlayerName":"Robber","isOasis":false,"isGovernorNPCVillage":false,"isRobberVillage":true,"isWorldWonderVillage":false,"durations":{"1":3,"101":3,"2":3,"102":3,"3":3,"103":3,"4":3,"104":3,"5":3,"105":3,"6":3,"106":3,"7":3,"107":3,"8":3,"108":3,"9":3,"109":3,"10":3,"110":3},"distance":2,"ownVillage":false}}
#
# \/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/
#
# Action : send
# Controller : troops
# Data : {"cache":[{"name":"Collection:Troops:moving:-12421","data":{"cache":[{"name":"Troops:2828794","data":{"troopId":2828794,"tribeId":"3","playerId":"3293","playerName":"phoomin2012","villageId":"-12421","villageName":null,"villageIdLocation":1,"villageNameLocation":"","playerIdLocation":"-1","playerNameLocation":"","filter":"","villageIdSupply":"-12421","status":"transit","units":{"2":12,"11":1},"capacity":540,"supplyTroops":12,"movement":{"troopId":2828794,"villageIdStart":"-12421","villageIdTarget":"1","playerIdTarget":"-1","allianceIdTarget":-1,"coordinateID":"0","timeStart":"1456407909","timeFinish":1456407914,"movementType":3,"resources":{"1":0,"2":0,"3":0,"4":0},"treasures":0,"spyTarget":0,"catapultTarget1":0,"catapultTarget2":0,"merchants":0}}}],"operation":2}},{"name":"Collection:Troops:moving:1","data":{"cache":[{"name":"Troops:2828794","data":{"troopId":2828794,"tribeId":"3","playerId":"3293","playerName":"phoomin2012","villageId":"-12421","villageName":null,"villageIdLocation":1,"villageNameLocation":"","playerIdLocation":"-1","playerNameLocation":"","filter":"","villageIdSupply":"-12421","status":"transit","units":{"2":12,"11":1},"capacity":540,"supplyTroops":12,"movement":{"troopId":2828794,"villageIdStart":"-12421","villageIdTarget":"1","playerIdTarget":"-1","allianceIdTarget":-1,"coordinateID":"0","timeStart":"1456407909","timeFinish":1456407914,"movementType":3,"resources":{"1":0,"2":0,"3":0,"4":0},"treasures":0,"spyTarget":0,"catapultTarget1":0,"catapultTarget2":0,"merchants":0}}}],"operation":2}},{"name":"Troops:2745127","data":{"troopId":"2745127","tribeId":"3","playerId":"3293","playerName":null,"villageId":"-12421","villageName":null,"villageIdLocation":"-12421","villageNameLocation":"","playerIdLocation":"0","playerNameLocation":"","filter":null,"villageIdSupply":"-12421","status":"home","units":{"1":5},"capacity":175,"supplyTroops":5}},{"name":"Hero:3293","data":{"playerId":"3293","villageId":"-12421","destVillageId":"1","destVillageName":"Robber hideout","destPlayerName":"Robber","status":2,"health":100,"lastHealthTime":"1456407909","baseRegenerationRate":30,"regenerationRate":30,"fightStrengthPoints":"0","attBonusPoints":"0","defBonusPoints":"0","resBonusPoints":"0","resBonusType":"0","freePoints":"0","speed":14,"untilTime":1456407914,"bonuses":[],"maxScrollsPerDay":"0","scrollsUsedToday":"0","waterbucketUsedToday":"0","ointmentsUsedToday":"0","adventurePointCardUsedToday":"0","resourceChestsUsedToday":"0","cropChestsUsedToday":"0","artworkUsedToday":"0","isMoving":true,"adventurePoints":"16","adventurePointTime":"1456413729","levelUp":"0","xp":"0","xpThisLevel":0,"xpNextLevel":50,"level":"0"}}],"ignoreSerial":4,"time":1456407909531,"serialNo":179,"response":[]}
#
# \/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/
# Send finish
# Action :  
# Controller : 
# Data : {"cache":[{"name":"Collection:QuestGiver:","data":{"cache":[{"name":"QuestGiver:23517","data":{"npcId":"0","questId":1,"dialog":-2,"questStatus":4}}],"operation":1}},{"name":"Collection:Quest:","data":{"cache":[{"name":"Quest:626","data":{"id":626,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":4500,"2":5500,"3":4500,"4":1000}}}},{"name":"Quest:812","data":{"id":812,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":500}}},{"name":"Quest:628","data":{"id":628,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":500,"2":600,"3":360,"4":0}}}},{"name":"Quest:102","data":{"id":102,"questGiver":10,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:629","data":{"id":629,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":25,"data":[],"rewards":{"2":{"1":3000,"2":4000,"3":3000,"4":1000}}}},{"name":"Quest:627","data":{"id":627,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":0,"2":0,"3":0,"4":7000}}}},{"name":"Quest:25","data":{"id":25,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:33","data":{"id":33,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:742","data":{"id":742,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":10000,"2":11000,"3":11000,"4":1500}}}},{"name":"Quest:992","data":{"id":992,"questGiver":11,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":2,"rewards":[]}},{"name":"Quest:533","data":{"id":533,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":350,"2":400,"3":350,"4":250}}}},{"name":"Quest:507","data":{"id":507,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":150,"data":0,"rewards":{"2":{"1":8000,"2":12000,"3":4000,"4":0}}}},{"name":"Quest:101","data":{"id":101,"questGiver":10,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:633","data":{"id":633,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":1000,"2":0,"3":0,"4":0}}}},{"name":"Quest:203","data":{"id":203,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:523","data":{"id":523,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":200,"data":0,"rewards":{"4":1200}}},{"name":"Quest:636","data":{"id":636,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":15,"data":[],"rewards":{"2":{"1":25000,"2":30000,"3":25000,"4":7000}}}},{"name":"Quest:813","data":{"id":813,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"10":2}}},{"name":"Quest:524","data":{"id":524,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":500,"2":500,"3":500,"4":500}}}},{"name":"Quest:602","data":{"id":602,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":4,"data":[],"rewards":{"2":{"1":150,"2":350,"3":50,"4":100}}}},{"name":"Quest:23","data":{"id":23,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:991","data":{"id":991,"questGiver":11,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":1,"rewards":[]}},{"name":"Quest:24","data":{"id":24,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":470,"2":440,"3":360,"4":200}}}},{"name":"Quest:600","data":{"id":600,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":150,"2":150,"3":100,"4":50}}}},{"name":"Quest:703","data":{"id":703,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":0,"2":0,"3":0,"4":500}}}},{"name":"Quest:822","data":{"id":822,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":10,"data":0,"rewards":{"1":125}}},{"name":"Quest:733","data":{"id":733,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"8":800}}},{"name":"Quest:635","data":{"id":635,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":36,"data":[],"rewards":{"2":{"1":50000,"2":50000,"3":30000,"4":40000}}}},{"name":"Quest:601","data":{"id":601,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":4,"data":[],"rewards":{"2":{"1":100,"2":250,"3":120,"4":150}}}},{"name":"Quest:634","data":{"id":634,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":0,"2":0,"3":1000,"4":0}}}},{"name":"Quest:35","data":{"id":35,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":[]}},{"name":"Quest:504","data":{"id":504,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"2":{"1":700,"2":800,"3":400,"4":0}}}},{"name":"Quest:801","data":{"id":801,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"6":"Resources"}}},{"name":"Quest:32","data":{"id":32,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":[]}},{"name":"Quest:731","data":{"id":731,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":12000,"2":15000,"3":10000,"4":8000}}}},{"name":"Quest:606","data":{"id":606,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":6,"data":[],"rewards":{"2":{"1":2400,"2":2400,"3":2400,"4":2400}}}},{"name":"Quest:631","data":{"id":631,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":400,"2":350,"3":250,"4":150}}}},{"name":"Quest:510","data":{"id":510,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":500,"2":700,"3":1000,"4":300}}}},{"name":"Quest:526","data":{"id":526,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":[],"rewards":{"2":{"1":150,"2":200,"3":115,"4":50}}}},{"name":"Quest:402","data":{"id":402,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:701","data":{"id":701,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":50,"2":50,"3":100,"4":50}}}},{"name":"Quest:821","data":{"id":821,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"1":75}}},{"name":"Quest:741","data":{"id":741,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"8":500}}},{"name":"Quest:722","data":{"id":722,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":3500,"2":3500,"3":3500,"4":1000}}}},{"name":"Quest:713","data":{"id":713,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":[],"rewards":{"2":{"1":200,"2":200,"3":333,"4":150}}}},{"name":"Quest:515","data":{"id":515,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"2":{"1":450,"2":250,"3":50,"4":0}}}},{"name":"Quest:613","data":{"id":613,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":12,"data":[],"rewards":{"2":{"1":1200,"2":1200,"3":1000,"4":750}}}},{"name":"Quest:611","data":{"id":611,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":5000,"2":2500,"3":5000,"4":3333}}}},{"name":"Quest:31","data":{"id":31,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":[]}},{"name":"Quest:303","data":{"id":303,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:34","data":{"id":34,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:732","data":{"id":732,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":15000,"2":15000,"3":15000,"4":10000}}}},{"name":"Quest:623","data":{"id":623,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":625,"2":800,"3":600,"4":200}}}},{"name":"Quest:502","data":{"id":502,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":2000,"data":0,"rewards":{"2":{"1":23333,"2":30000,"3":13333,"4":0}}}},{"name":"Quest:30","data":{"id":30,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:630","data":{"id":630,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":12,"data":[],"rewards":{"2":{"1":5000,"2":6000,"3":5000,"4":1500}}}},{"name":"Quest:511","data":{"id":511,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":2,"data":[],"rewards":{"2":{"1":600,"2":350,"3":700,"4":300}}}},{"name":"Quest:811","data":{"id":811,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"1":50}}},{"name":"Quest:1","data":{"id":1,"questGiver":0,"status":4,"progress":3,"finishedSteps":1,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:625","data":{"id":625,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":300,"2":400,"3":250,"4":0}}}},{"name":"Quest:831","data":{"id":831,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"10":3}}},{"name":"Quest:521","data":{"id":521,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":40,"data":0,"rewards":{"2":{"1":2000,"2":2000,"3":2000,"4":2000}}}},{"name":"Quest:509","data":{"id":509,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":7000,"data":0,"rewards":{"2":{"1":46666,"2":60000,"3":26666,"4":0}}}},{"name":"Quest:603","data":{"id":603,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":4,"data":[],"rewards":{"2":{"1":260,"2":210,"3":60,"4":150}}}},{"name":"Quest:604","data":{"id":604,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":350,"2":350,"3":300,"4":300}}}},{"name":"Quest:607","data":{"id":607,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":18,"data":[],"rewards":{"2":{"1":5000,"2":5000,"3":4000,"4":4000}}}},{"name":"Quest:401","data":{"id":401,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:605","data":{"id":605,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":9,"data":[],"rewards":{"2":{"1":975,"2":1000,"3":1050,"4":750}}}},{"name":"Quest:508","data":{"id":508,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":500,"data":0,"rewards":{"2":{"1":22500,"2":26000,"3":11250,"4":0}}}},{"name":"Quest:503","data":{"id":503,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":250,"data":0,"rewards":{"2":{"1":7500,"2":9000,"3":3750,"4":0}}}},{"name":"Quest:834","data":{"id":834,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":25,"data":0,"rewards":{"10":5}}},{"name":"Quest:610","data":{"id":610,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":2500,"2":6000,"3":3500,"4":4000}}}},{"name":"Quest:609","data":{"id":609,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":24,"data":[],"rewards":{"2":{"1":11500,"2":12000,"3":8000,"4":7000}}}},{"name":"Quest:820","data":{"id":820,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"1":200}}},{"name":"Quest:302","data":{"id":302,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:202","data":{"id":202,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":50,"2":50,"3":50,"4":50}}}},{"name":"Quest:399","data":{"id":399,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:516","data":{"id":516,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"1":100}}},{"name":"Quest:832","data":{"id":832,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"10":3}}},{"name":"Quest:624","data":{"id":624,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":0,"2":0,"3":0,"4":1400}}}},{"name":"Quest:833","data":{"id":833,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":15,"data":0,"rewards":{"10":4}}},{"name":"Quest:400","data":{"id":400,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":[]}},{"name":"Quest:702","data":{"id":702,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":500,"2":500,"3":500,"4":0}}}},{"name":"Quest:622","data":{"id":622,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":6,"data":[],"rewards":{"2":{"1":1000,"2":1400,"3":1000,"4":350}}}},{"name":"Quest:835","data":{"id":835,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":50,"data":0,"rewards":{"10":7}}},{"name":"Quest:825","data":{"id":825,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":13,"data":0,"rewards":{"1":300}}},{"name":"Quest:514","data":{"id":514,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":500,"2":400,"3":1400,"4":0}}}},{"name":"Quest:824","data":{"id":824,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":50,"data":0,"rewards":{"1":500}}},{"name":"Quest:513","data":{"id":513,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":700,"2":500,"3":300,"4":0}}}},{"name":"Quest:525","data":{"id":525,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":500,"2":500,"3":500,"4":500}}}},{"name":"Quest:204","data":{"id":204,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"6":"Map"}}},{"name":"Quest:721","data":{"id":721,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":0,"rewards":{"2":{"1":4500,"2":6000,"3":4500,"4":0}}}},{"name":"Quest:501","data":{"id":501,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":70,"2":50,"3":50,"4":0}}}},{"name":"Quest:505","data":{"id":505,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":20,"data":0,"rewards":{"2":{"1":1050,"2":1300,"3":600,"4":0}}}},{"name":"Quest:520","data":{"id":520,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":10,"data":0,"rewards":{"2":{"1":1000,"2":1000,"3":1000,"4":1000}}}},{"name":"Quest:403","data":{"id":403,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:612","data":{"id":612,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":6000,"2":5000,"3":1500,"4":3500}}}},{"name":"Quest:823","data":{"id":823,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":17,"data":0,"rewards":{"1":400}}},{"name":"Quest:512","data":{"id":512,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":[],"rewards":{"2":{"1":1000,"2":1000,"3":1000,"4":300}}}},{"name":"Quest:714","data":{"id":714,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":10,"data":[],"rewards":{"2":{"1":15000,"2":10000,"3":8000,"4":5000}}}},{"name":"Quest:522","data":{"id":522,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":50,"data":0,"rewards":{"4":800}}},{"name":"Quest:632","data":{"id":632,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":0,"2":1000,"3":0,"4":0}}}},{"name":"Quest:621","data":{"id":621,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":6,"data":[],"rewards":{"2":{"1":260,"2":350,"3":260,"4":70}}}},{"name":"Quest:608","data":{"id":608,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":700,"2":800,"3":400,"4":0}}}},{"name":"Quest:506","data":{"id":506,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":75,"data":0,"rewards":{"2":{"1":4000,"2":5000,"3":2000,"4":0}}}},{"name":"Quest:10000","data":{"id":10000,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10007","data":{"id":10007,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10018","data":{"id":10018,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10009","data":{"id":10009,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":200}}},{"name":"Quest:10010","data":{"id":10010,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":200}}},{"name":"Quest:10001","data":{"id":10001,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":150}}},{"name":"Quest:10006","data":{"id":10006,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10015","data":{"id":10015,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10004","data":{"id":10004,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":0,"rewards":{"4":100}}},{"name":"Quest:10017","data":{"id":10017,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10016","data":{"id":10016,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10008","data":{"id":10008,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":10,"data":0,"rewards":{"4":150}}},{"name":"Quest:10013","data":{"id":10013,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10002","data":{"id":10002,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10014","data":{"id":10014,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":150}}},{"name":"Quest:10012","data":{"id":10012,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":150}}},{"name":"Quest:10005","data":{"id":10005,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10011","data":{"id":10011,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":150}}},{"name":"Quest:10003","data":{"id":10003,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10019","data":{"id":10019,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}}],"operation":1}}],"ignoreSerial":0,"time":1458545078343,"serialNo":115,"response":[]}
#
# \/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/
# Next
# Action : dialogAction
# Controller : quest
# Data : {"cache":[{"name":"Village:-21095","data":{"villageId":"-21095","playerId":"8141","name":"phoomin009's village","tribeId":"3","belongsToKing":"0","type":"1","population":"5","coordinates":{"x":"0","y":"0"},"isMainVillage":true,"isTown":false,"treasuresUsable":"0","treasures":"0","supplyBuildings":"5","supplyTroops":"-6","production":{"1":"0","2":"0","3":"0","4":"13"},"storage":{"1":600,"2":600,"3":600,"4":600},"treasury":{"1":"0","2":"0","3":"0","4":0},"storageCapacity":{"1":"800","2":"800","3":"800","4":"800"},"usedControlPoints":"0","availableControlPoints":"0","culturePoints":1.0353125,"celebrationType":"0","celebrationEnd":"0","culturePointProduction":"27","treasureResourceBonus":"0","acceptance":100,"acceptanceProduction":"0.01666","tributes":{"1":0,"2":0,"3":0,"4":0},"tributesCapacity":"800","tributeTreasures":0,"tributeProduction":0,"tributeTime":"0","tributesRequiredToFetch":0}},{"name":"Collection:Building:-21095","data":{"cache":[{"name":"Building:464148","data":{"buildingType":"15","villageId":"-21095","locationId":"27","lvl":"3","lvlNext":"4","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":165,"2":95,"3":140,"4":45},"upgradeTime":900,"upgradeSupplyUsage":1,"category":1,"sortOrder":15,"effect":[93,90,86,83]}},{"name":"Building:464149","data":{"buildingType":"16","villageId":"-21095","locationId":"32","lvl":"1","lvlNext":"2","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":145,"2":215,"3":120,"4":95},"upgradeTime":240,"upgradeSupplyUsage":1,"category":2,"sortOrder":16}},{"name":"Building:464150","data":{"buildingType":-1,"villageId":"-21095","locationId":"29","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":null,"upgradeCosts":{"1":null,"2":null,"3":null,"4":null},"upgradeTime":0,"upgradeSupplyUsage":null,"category":null,"sortOrder":null}},{"name":"Building:464151","data":{"buildingType":"11","villageId":"-21095","locationId":"35","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":80,"2":100,"3":70,"4":20},"upgradeTime":30,"upgradeSupplyUsage":1,"category":1,"sortOrder":11,"rubble":{"1":"100","2":"130","3":"0","4":"50"},"rubbleDismantleTime":28,"effect":[0,1200,1700,2300]}},{"name":"Building:464152","data":{"buildingType":"10","villageId":"-21095","locationId":"20","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":140,"2":180,"3":100,"4":0},"upgradeTime":30,"upgradeSupplyUsage":1,"category":1,"sortOrder":10,"rubble":{"1":"100","2":"250","3":"150","4":"0"},"rubbleDismantleTime":50,"effect":[0,1200,1700,2300]}},{"name":"Building:464153","data":{"buildingType":"17","villageId":"-21095","locationId":"39","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":80,"2":70,"3":120,"4":70},"upgradeTime":30,"upgradeSupplyUsage":4,"category":1,"sortOrder":17,"rubble":{"1":"250","2":"100","3":"175","4":"125"},"rubbleDismantleTime":65,"effect":["0",1,2,3]}},{"name":"Building:464154","data":{"buildingType":"8","villageId":"-21095","locationId":"23","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":5,"upgradeCosts":{"1":500,"2":440,"3":380,"4":1240},"upgradeTime":445,"upgradeSupplyUsage":3,"category":3,"sortOrder":8,"rubble":{"1":"0","2":"150","3":"100","4":"400"},"rubbleDismantleTime":65}},{"name":"Building:464155","data":{"buildingType":"13","villageId":"-21095","locationId":"38","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":180,"2":250,"3":500,"4":160},"upgradeTime":35,"upgradeSupplyUsage":4,"category":2,"sortOrder":13,"rubble":{"1":"120","2":"150","3":"300","4":"0"},"rubbleDismantleTime":57}},{"name":"Building:464156","data":{"buildingType":"18","villageId":"-21095","locationId":"34","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":180,"2":130,"3":150,"4":80},"upgradeTime":35,"upgradeSupplyUsage":3,"category":1,"sortOrder":18,"rubble":{"1":"270","2":"200","3":"100","4":"300"},"rubbleDismantleTime":87}},{"name":"Building:464157","data":{"buildingType":"22","villageId":"-21095","locationId":"31","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":220,"2":160,"3":90,"4":40},"upgradeTime":35,"upgradeSupplyUsage":4,"category":2,"sortOrder":22,"rubble":{"1":"350","2":"333","3":"225","4":"133"},"rubbleDismantleTime":104}},{"name":"Building:464158","data":{"buildingType":"4","villageId":"-21095","locationId":"2","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464159","data":{"buildingType":"4","villageId":"-21095","locationId":"8","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464160","data":{"buildingType":"4","villageId":"-21095","locationId":"9","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464161","data":{"buildingType":"4","villageId":"-21095","locationId":"12","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464162","data":{"buildingType":"4","villageId":"-21095","locationId":"13","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464163","data":{"buildingType":"4","villageId":"-21095","locationId":"15","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464164","data":{"buildingType":"33","villageId":"-21095","locationId":"33","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":160,"2":100,"3":80,"4":60},"upgradeTime":30,"upgradeSupplyUsage":0,"category":2,"sortOrder":33,"effect":[0,2,5,8]}},{"name":"Building:464206","data":{"buildingType":"0","villageId":"-21095","locationId":"19","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464207","data":{"buildingType":"0","villageId":"-21095","locationId":"21","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464208","data":{"buildingType":"0","villageId":"-21095","locationId":"22","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464209","data":{"buildingType":"0","villageId":"-21095","locationId":"24","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464210","data":{"buildingType":"0","villageId":"-21095","locationId":"25","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464211","data":{"buildingType":"0","villageId":"-21095","locationId":"26","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464212","data":{"buildingType":"0","villageId":"-21095","locationId":"28","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464213","data":{"buildingType":"0","villageId":"-21095","locationId":"30","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464214","data":{"buildingType":"0","villageId":"-21095","locationId":"36","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464215","data":{"buildingType":"0","villageId":"-21095","locationId":"37","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464216","data":{"buildingType":"0","villageId":"-21095","locationId":"40","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}}],"operation":1}},{"name":"Village:-21095","data":{"villageId":"-21095","playerId":"8141","name":"phoomin009's village","tribeId":"3","belongsToKing":"0","type":"1","population":"5","coordinates":{"x":"0","y":"0"},"isMainVillage":true,"isTown":false,"treasuresUsable":"0","treasures":"0","supplyBuildings":"5","supplyTroops":"-6","production":{"1":"0","2":"0","3":"0","4":"13"},"storage":{"1":600,"2":600,"3":600,"4":600},"treasury":{"1":"0","2":"0","3":"0","4":0},"storageCapacity":{"1":"800","2":"800","3":"800","4":"800"},"usedControlPoints":"0","availableControlPoints":"0","culturePoints":1.0353125,"celebrationType":"0","celebrationEnd":"0","culturePointProduction":"27","treasureResourceBonus":"0","acceptance":100,"acceptanceProduction":"0.01666","tributes":{"1":0,"2":0,"3":0,"4":0},"tributesCapacity":"800","tributeTreasures":0,"tributeProduction":0,"tributeTime":"0","tributesRequiredToFetch":0}},{"name":"Collection:Building:-21095","data":{"cache":[{"name":"Building:464148","data":{"buildingType":"15","villageId":"-21095","locationId":"27","lvl":"3","lvlNext":"4","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":165,"2":95,"3":140,"4":45},"upgradeTime":900,"upgradeSupplyUsage":1,"category":1,"sortOrder":15,"effect":[93,90,86,83]}},{"name":"Building:464149","data":{"buildingType":"16","villageId":"-21095","locationId":"32","lvl":"1","lvlNext":"2","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":145,"2":215,"3":120,"4":95},"upgradeTime":240,"upgradeSupplyUsage":1,"category":2,"sortOrder":16}},{"name":"Building:464150","data":{"buildingType":-1,"villageId":"-21095","locationId":"29","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":null,"upgradeCosts":{"1":null,"2":null,"3":null,"4":null},"upgradeTime":0,"upgradeSupplyUsage":null,"category":null,"sortOrder":null}},{"name":"Building:464151","data":{"buildingType":"11","villageId":"-21095","locationId":"35","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":80,"2":100,"3":70,"4":20},"upgradeTime":30,"upgradeSupplyUsage":1,"category":1,"sortOrder":11,"rubble":{"1":"100","2":"130","3":"0","4":"50"},"rubbleDismantleTime":28,"effect":[0,1200,1700,2300]}},{"name":"Building:464152","data":{"buildingType":"10","villageId":"-21095","locationId":"20","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":140,"2":180,"3":100,"4":0},"upgradeTime":30,"upgradeSupplyUsage":1,"category":1,"sortOrder":10,"rubble":{"1":"100","2":"250","3":"150","4":"0"},"rubbleDismantleTime":50,"effect":[0,1200,1700,2300]}},{"name":"Building:464153","data":{"buildingType":"17","villageId":"-21095","locationId":"39","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":80,"2":70,"3":120,"4":70},"upgradeTime":30,"upgradeSupplyUsage":4,"category":1,"sortOrder":17,"rubble":{"1":"250","2":"100","3":"175","4":"125"},"rubbleDismantleTime":65,"effect":["0",1,2,3]}},{"name":"Building:464154","data":{"buildingType":"8","villageId":"-21095","locationId":"23","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":5,"upgradeCosts":{"1":500,"2":440,"3":380,"4":1240},"upgradeTime":445,"upgradeSupplyUsage":3,"category":3,"sortOrder":8,"rubble":{"1":"0","2":"150","3":"100","4":"400"},"rubbleDismantleTime":65}},{"name":"Building:464155","data":{"buildingType":"13","villageId":"-21095","locationId":"38","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":180,"2":250,"3":500,"4":160},"upgradeTime":35,"upgradeSupplyUsage":4,"category":2,"sortOrder":13,"rubble":{"1":"120","2":"150","3":"300","4":"0"},"rubbleDismantleTime":57}},{"name":"Building:464156","data":{"buildingType":"18","villageId":"-21095","locationId":"34","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":180,"2":130,"3":150,"4":80},"upgradeTime":35,"upgradeSupplyUsage":3,"category":1,"sortOrder":18,"rubble":{"1":"270","2":"200","3":"100","4":"300"},"rubbleDismantleTime":87}},{"name":"Building:464157","data":{"buildingType":"22","villageId":"-21095","locationId":"31","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":220,"2":160,"3":90,"4":40},"upgradeTime":35,"upgradeSupplyUsage":4,"category":2,"sortOrder":22,"rubble":{"1":"350","2":"333","3":"225","4":"133"},"rubbleDismantleTime":104}},{"name":"Building:464158","data":{"buildingType":"4","villageId":"-21095","locationId":"2","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464159","data":{"buildingType":"4","villageId":"-21095","locationId":"8","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464160","data":{"buildingType":"4","villageId":"-21095","locationId":"9","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464161","data":{"buildingType":"4","villageId":"-21095","locationId":"12","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464162","data":{"buildingType":"4","villageId":"-21095","locationId":"13","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464163","data":{"buildingType":"4","villageId":"-21095","locationId":"15","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":99,"upgradeCosts":{"1":75,"2":90,"3":85,"4":0},"upgradeTime":20,"upgradeSupplyUsage":0,"category":3,"sortOrder":4,"effect":[2,5,9,15]}},{"name":"Building:464164","data":{"buildingType":"33","villageId":"-21095","locationId":"33","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":20,"upgradeCosts":{"1":160,"2":100,"3":80,"4":60},"upgradeTime":30,"upgradeSupplyUsage":0,"category":2,"sortOrder":33,"effect":[0,2,5,8]}},{"name":"Building:464206","data":{"buildingType":"0","villageId":"-21095","locationId":"19","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464207","data":{"buildingType":"0","villageId":"-21095","locationId":"21","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464208","data":{"buildingType":"0","villageId":"-21095","locationId":"22","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464209","data":{"buildingType":"0","villageId":"-21095","locationId":"24","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464210","data":{"buildingType":"0","villageId":"-21095","locationId":"25","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464211","data":{"buildingType":"0","villageId":"-21095","locationId":"26","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464212","data":{"buildingType":"0","villageId":"-21095","locationId":"28","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464213","data":{"buildingType":"0","villageId":"-21095","locationId":"30","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464214","data":{"buildingType":"0","villageId":"-21095","locationId":"36","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464215","data":{"buildingType":"0","villageId":"-21095","locationId":"37","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}},{"name":"Building:464216","data":{"buildingType":"0","villageId":"-21095","locationId":"40","lvl":"0","lvlNext":"1","isMaxLvl":false,"lvlMax":0,"upgradeCosts":{"1":0,"2":0,"3":0,"4":0},"upgradeTime":30,"upgradeSupplyUsage":0,"category":0,"sortOrder":0}}],"operation":1}},{"name":"Collection:QuestGiver:","data":{"cache":[{"name":"QuestGiver:23517","data":{"npcId":"0","questId":31,"dialog":-2,"questStatus":3}}],"operation":1}},{"name":"Collection:Quest:","data":{"cache":[{"name":"Quest:626","data":{"id":626,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":4500,"2":5500,"3":4500,"4":1000}}}},{"name":"Quest:812","data":{"id":812,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":500}}},{"name":"Quest:628","data":{"id":628,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":500,"2":600,"3":360,"4":0}}}},{"name":"Quest:102","data":{"id":102,"questGiver":10,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:629","data":{"id":629,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":25,"data":[],"rewards":{"2":{"1":3000,"2":4000,"3":3000,"4":1000}}}},{"name":"Quest:627","data":{"id":627,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":0,"2":0,"3":0,"4":7000}}}},{"name":"Quest:25","data":{"id":25,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:33","data":{"id":33,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:742","data":{"id":742,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":10000,"2":11000,"3":11000,"4":1500}}}},{"name":"Quest:992","data":{"id":992,"questGiver":11,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":2,"rewards":[]}},{"name":"Quest:533","data":{"id":533,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":350,"2":400,"3":350,"4":250}}}},{"name":"Quest:507","data":{"id":507,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":150,"data":0,"rewards":{"2":{"1":8000,"2":12000,"3":4000,"4":0}}}},{"name":"Quest:101","data":{"id":101,"questGiver":10,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:633","data":{"id":633,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":1000,"2":0,"3":0,"4":0}}}},{"name":"Quest:203","data":{"id":203,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:523","data":{"id":523,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":200,"data":0,"rewards":{"4":1200}}},{"name":"Quest:636","data":{"id":636,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":15,"data":[],"rewards":{"2":{"1":25000,"2":30000,"3":25000,"4":7000}}}},{"name":"Quest:813","data":{"id":813,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"10":2}}},{"name":"Quest:524","data":{"id":524,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":500,"2":500,"3":500,"4":500}}}},{"name":"Quest:602","data":{"id":602,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":4,"data":[],"rewards":{"2":{"1":150,"2":350,"3":50,"4":100}}}},{"name":"Quest:23","data":{"id":23,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:991","data":{"id":991,"questGiver":11,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":1,"rewards":[]}},{"name":"Quest:24","data":{"id":24,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":470,"2":440,"3":360,"4":200}}}},{"name":"Quest:600","data":{"id":600,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":150,"2":150,"3":100,"4":50}}}},{"name":"Quest:703","data":{"id":703,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":0,"2":0,"3":0,"4":500}}}},{"name":"Quest:822","data":{"id":822,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":10,"data":0,"rewards":{"1":125}}},{"name":"Quest:733","data":{"id":733,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"8":800}}},{"name":"Quest:635","data":{"id":635,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":36,"data":[],"rewards":{"2":{"1":50000,"2":50000,"3":30000,"4":40000}}}},{"name":"Quest:601","data":{"id":601,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":4,"data":[],"rewards":{"2":{"1":100,"2":250,"3":120,"4":150}}}},{"name":"Quest:634","data":{"id":634,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":0,"2":0,"3":1000,"4":0}}}},{"name":"Quest:35","data":{"id":35,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":[]}},{"name":"Quest:504","data":{"id":504,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"2":{"1":700,"2":800,"3":400,"4":0}}}},{"name":"Quest:801","data":{"id":801,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"6":"Resources"}}},{"name":"Quest:32","data":{"id":32,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":[]}},{"name":"Quest:731","data":{"id":731,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":12000,"2":15000,"3":10000,"4":8000}}}},{"name":"Quest:606","data":{"id":606,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":6,"data":[],"rewards":{"2":{"1":2400,"2":2400,"3":2400,"4":2400}}}},{"name":"Quest:631","data":{"id":631,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":400,"2":350,"3":250,"4":150}}}},{"name":"Quest:510","data":{"id":510,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":500,"2":700,"3":1000,"4":300}}}},{"name":"Quest:526","data":{"id":526,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":[],"rewards":{"2":{"1":150,"2":200,"3":115,"4":50}}}},{"name":"Quest:402","data":{"id":402,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:701","data":{"id":701,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":50,"2":50,"3":100,"4":50}}}},{"name":"Quest:821","data":{"id":821,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"1":75}}},{"name":"Quest:741","data":{"id":741,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"8":500}}},{"name":"Quest:722","data":{"id":722,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":3500,"2":3500,"3":3500,"4":1000}}}},{"name":"Quest:713","data":{"id":713,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":[],"rewards":{"2":{"1":200,"2":200,"3":333,"4":150}}}},{"name":"Quest:515","data":{"id":515,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"2":{"1":450,"2":250,"3":50,"4":0}}}},{"name":"Quest:613","data":{"id":613,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":12,"data":[],"rewards":{"2":{"1":1200,"2":1200,"3":1000,"4":750}}}},{"name":"Quest:611","data":{"id":611,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":5000,"2":2500,"3":5000,"4":3333}}}},{"name":"Quest:31","data":{"id":31,"questGiver":0,"status":3,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":[]}},{"name":"Quest:303","data":{"id":303,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:34","data":{"id":34,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:732","data":{"id":732,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":15000,"2":15000,"3":15000,"4":10000}}}},{"name":"Quest:623","data":{"id":623,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":625,"2":800,"3":600,"4":200}}}},{"name":"Quest:502","data":{"id":502,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":2000,"data":0,"rewards":{"2":{"1":23333,"2":30000,"3":13333,"4":0}}}},{"name":"Quest:30","data":{"id":30,"questGiver":0,"status":3,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:630","data":{"id":630,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":12,"data":[],"rewards":{"2":{"1":5000,"2":6000,"3":5000,"4":1500}}}},{"name":"Quest:511","data":{"id":511,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":2,"data":[],"rewards":{"2":{"1":600,"2":350,"3":700,"4":300}}}},{"name":"Quest:811","data":{"id":811,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"1":50}}},{"name":"Quest:1","data":{"id":1,"questGiver":0,"status":5,"progress":3,"finishedSteps":1,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:625","data":{"id":625,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":300,"2":400,"3":250,"4":0}}}},{"name":"Quest:831","data":{"id":831,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"10":3}}},{"name":"Quest:521","data":{"id":521,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":40,"data":0,"rewards":{"2":{"1":2000,"2":2000,"3":2000,"4":2000}}}},{"name":"Quest:509","data":{"id":509,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":7000,"data":0,"rewards":{"2":{"1":46666,"2":60000,"3":26666,"4":0}}}},{"name":"Quest:603","data":{"id":603,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":4,"data":[],"rewards":{"2":{"1":260,"2":210,"3":60,"4":150}}}},{"name":"Quest:604","data":{"id":604,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":350,"2":350,"3":300,"4":300}}}},{"name":"Quest:607","data":{"id":607,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":18,"data":[],"rewards":{"2":{"1":5000,"2":5000,"3":4000,"4":4000}}}},{"name":"Quest:401","data":{"id":401,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:605","data":{"id":605,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":9,"data":[],"rewards":{"2":{"1":975,"2":1000,"3":1050,"4":750}}}},{"name":"Quest:508","data":{"id":508,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":500,"data":0,"rewards":{"2":{"1":22500,"2":26000,"3":11250,"4":0}}}},{"name":"Quest:503","data":{"id":503,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":250,"data":0,"rewards":{"2":{"1":7500,"2":9000,"3":3750,"4":0}}}},{"name":"Quest:834","data":{"id":834,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":25,"data":0,"rewards":{"10":5}}},{"name":"Quest:610","data":{"id":610,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":2500,"2":6000,"3":3500,"4":4000}}}},{"name":"Quest:609","data":{"id":609,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":24,"data":[],"rewards":{"2":{"1":11500,"2":12000,"3":8000,"4":7000}}}},{"name":"Quest:820","data":{"id":820,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"1":200}}},{"name":"Quest:302","data":{"id":302,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:202","data":{"id":202,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":50,"2":50,"3":50,"4":50}}}},{"name":"Quest:399","data":{"id":399,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:516","data":{"id":516,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"1":100}}},{"name":"Quest:832","data":{"id":832,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":0,"rewards":{"10":3}}},{"name":"Quest:624","data":{"id":624,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":0,"2":0,"3":0,"4":1400}}}},{"name":"Quest:833","data":{"id":833,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":15,"data":0,"rewards":{"10":4}}},{"name":"Quest:400","data":{"id":400,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":[]}},{"name":"Quest:702","data":{"id":702,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":500,"2":500,"3":500,"4":0}}}},{"name":"Quest:622","data":{"id":622,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":6,"data":[],"rewards":{"2":{"1":1000,"2":1400,"3":1000,"4":350}}}},{"name":"Quest:835","data":{"id":835,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":50,"data":0,"rewards":{"10":7}}},{"name":"Quest:825","data":{"id":825,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":13,"data":0,"rewards":{"1":300}}},{"name":"Quest:514","data":{"id":514,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":500,"2":400,"3":1400,"4":0}}}},{"name":"Quest:824","data":{"id":824,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":50,"data":0,"rewards":{"1":500}}},{"name":"Quest:513","data":{"id":513,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":700,"2":500,"3":300,"4":0}}}},{"name":"Quest:525","data":{"id":525,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"2":{"1":500,"2":500,"3":500,"4":500}}}},{"name":"Quest:204","data":{"id":204,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"6":"Map"}}},{"name":"Quest:721","data":{"id":721,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":0,"rewards":{"2":{"1":4500,"2":6000,"3":4500,"4":0}}}},{"name":"Quest:501","data":{"id":501,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":70,"2":50,"3":50,"4":0}}}},{"name":"Quest:505","data":{"id":505,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":20,"data":0,"rewards":{"2":{"1":1050,"2":1300,"3":600,"4":0}}}},{"name":"Quest:520","data":{"id":520,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":10,"data":0,"rewards":{"2":{"1":1000,"2":1000,"3":1000,"4":1000}}}},{"name":"Quest:403","data":{"id":403,"questGiver":0,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":[]}},{"name":"Quest:612","data":{"id":612,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":6000,"2":5000,"3":1500,"4":3500}}}},{"name":"Quest:823","data":{"id":823,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":17,"data":0,"rewards":{"1":400}}},{"name":"Quest:512","data":{"id":512,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":5,"data":[],"rewards":{"2":{"1":1000,"2":1000,"3":1000,"4":300}}}},{"name":"Quest:714","data":{"id":714,"questGiver":9,"status":1,"progress":0,"finishedSteps":0,"finalStep":10,"data":[],"rewards":{"2":{"1":15000,"2":10000,"3":8000,"4":5000}}}},{"name":"Quest:522","data":{"id":522,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":50,"data":0,"rewards":{"4":800}}},{"name":"Quest:632","data":{"id":632,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":[],"rewards":{"2":{"1":0,"2":1000,"3":0,"4":0}}}},{"name":"Quest:621","data":{"id":621,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":6,"data":[],"rewards":{"2":{"1":260,"2":350,"3":260,"4":70}}}},{"name":"Quest:608","data":{"id":608,"questGiver":1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":[],"rewards":{"2":{"1":700,"2":800,"3":400,"4":0}}}},{"name":"Quest:506","data":{"id":506,"questGiver":3,"status":1,"progress":0,"finishedSteps":0,"finalStep":75,"data":0,"rewards":{"2":{"1":4000,"2":5000,"3":2000,"4":0}}}},{"name":"Quest:10000","data":{"id":10000,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10007","data":{"id":10007,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10018","data":{"id":10018,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10009","data":{"id":10009,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":200}}},{"name":"Quest:10010","data":{"id":10010,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":200}}},{"name":"Quest:10001","data":{"id":10001,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":150}}},{"name":"Quest:10006","data":{"id":10006,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10015","data":{"id":10015,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10004","data":{"id":10004,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":3,"data":0,"rewards":{"4":100}}},{"name":"Quest:10017","data":{"id":10017,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10016","data":{"id":10016,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10008","data":{"id":10008,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":10,"data":0,"rewards":{"4":150}}},{"name":"Quest:10013","data":{"id":10013,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10002","data":{"id":10002,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10014","data":{"id":10014,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":150}}},{"name":"Quest:10012","data":{"id":10012,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":150}}},{"name":"Quest:10005","data":{"id":10005,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10011","data":{"id":10011,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":150}}},{"name":"Quest:10003","data":{"id":10003,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}},{"name":"Quest:10019","data":{"id":10019,"questGiver":-1,"status":1,"progress":0,"finishedSteps":0,"finalStep":1,"data":0,"rewards":{"4":100}}}],"operation":1}}],"ignoreSerial":2,"time":1458545313988,"serialNo":118,"response":[]}
#
# \/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/\/
# 
#
#
#
#
#
#
#
#