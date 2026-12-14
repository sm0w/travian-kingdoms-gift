<?php

if ($data['action'] == "getBuildingList") {
    echo json_encode(array(
        "response" => $engine->building->getBuildable($data['params']['villageId'], $data['params']['locationId']),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getQueue") {
    $wid = isset($data['params']['villageId']) ? $data['params']['villageId'] : null;
    if ($wid) {
        $engine->auto->buildComplete($wid);
    }
    echo json_encode(array(
        "cache" => [
            $engine->building->getQueue($wid, false),
            $engine->building->getBuildings($wid, false),
            $engine->village->get($wid),
        ],
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "upgrade") {
    $wid = $data['params']['villageId'];
    $loc = $data['params']['locationId'];
    $engine->building->StartBuild($loc, $data['params']['buildingType'], $wid);
    echo json_encode(array(
        "cache" => [
            $engine->building->getQueue($wid, false),
            $engine->building->getBuilding(array(
                'wid' => $wid,
                'location' => $loc,
            ), false),
            $engine->building->getBuildings($wid, false),
            $engine->village->get($wid),
        ],
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "useMasterBuilder") {
    $wid = $data['params']['villageId'];
    $loc = $data['params']['locationId'];
    isset($data['params']['count']) ? $count = max(1, min(5, (int)$data['params']['count'])) : $count = 1;
    $entryId = false;
    for ($i = 0; $i < $count; $i++) {
        $resId = $engine->building->MasterBuild($loc, $data['params']['buildingType'], $wid);
        if ($resId) {
            $entryId = $resId;
        }
    }
    if ($entryId && isset($data['params']['reserveResources'])) {
        if ($data['params']['reserveResources'] == true) {
            $engine->building->reserveResources($entryId);
        }
    }
    echo json_encode(array(
        "cache" => array(
            $engine->building->getQueue($wid, false),
            $engine->building->getBuilding(array(
                'wid' => $wid,
                'location' => $loc,
            ), false),
            $engine->building->getBuildings($wid, false),
            $engine->village->get($wid),
        ),
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "cancel") {
    $wid = $data['params']['villageId'];
    $q = $engine->building->getSingleQueue($data['params']['eventId']);
    $engine->building->cancelBuild($data['params']['eventId']);
    echo json_encode(array(
        "cache" => array(
            $engine->building->getQueue($wid, false),
            $q ? $engine->building->getBuilding(array(
                'wid' => $q['wid'],
                'location' => $q['location'],
            ), false) : [],
            $engine->building->getBuildings($wid, false),
            $engine->village->get($wid),
        ),
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "destroy") {
    $engine->building->destroy($data['params']);
    echo json_encode(array(
        "cache" => array(
            $engine->building->getQueue($data['params']['villageId'])
        ),
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "reserveResources") {
    $engine->building->reserveResources($data['params']['entryId']);
    echo json_encode(array(
        "cache" => array(
            $engine->building->getQueue($data['params']['villageId']),
            $engine->village->get($data['params']['villageId'])
        ),
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getCelebrationList") {
    $effect = $engine->building->BuildingEffect(24, $engine->building->getTypeLevel($data['params']['villageId'], 24)) / 100;
    echo json_encode(array(
        "response" => array(
            1 => array(
                "type" => 1,
                "maxCount" => 1,
                "duration" => 86400 * $effect / $engine->server->speed_world,
                "culturePoints" => min(500,$engine->village->get($data['params']['villageId'],false)['culturePointProduction']),
                "costs" => array(
                    1 => 3800,
                    2 => 4000,
                    3 => 3030,
                    4 => 9500
                )
            ),
            2 => array(
                "type" => 2,
                "maxCount" => 1,
                "duration" => 216000 * $effect / $engine->server->speed_world,
                "culturePoints" => min(2000,$engine->village->get($data['params']['villageId'],false)['culturePointProduction']),
                "costs" => array(
                    1 => 16200,
                    2 => 20250,
                    3 => 17500,
                    4 => 47700
                )
            ),
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
    "locationId";
    "villageId";
} elseif ($data['action'] == "startCelebration") {
    $wid = $data['params']['villageId'];
    $type = $data['params']['type'];
    $res = $engine->celebrate->start($wid, $type);
    echo json_encode(array(
        "cache" => array(
            $engine->village->get($wid),
            [
                "name" => "CelebrationQueue:" . $wid,
                "data" => [
                    "queues" => [
                        24 => $engine->celebrate->getQueue($wid),
                        33 => []
                    ],
                    "lastFinished" => [
                        24 => time(),
                        33 => time()
                    ]
                ]
            ],
            $engine->account->getAjax($_SESSION[$engine->server->prefix . 'uid'])
        ),
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "researchUnit") {
    $engine->tech->Research($data['params']['villageId'], $data['params']['unitType']);
    echo json_encode(array(
        "cache" => array(
            $engine->village->get($data['params']['villageId']),
            $engine->tech->getResearch($data['params']['villageId']),
            $engine->tech->getResearchQueue($data['params']['villageId']),
        ),
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getRecruitList") {
    echo json_encode(array(
        "response" => $engine->unit->getTrainList($data['params']['villageId'], $data['params']['locationId']),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "recruitUnits") {
    foreach ($data['params']['units'] as $key => $value) {
        $engine->unit->training($data['params']['villageId'], $key, $value);
    }
    echo json_encode(array(
        "cache" => array(
            $engine->village->get($data['params']['villageId']),
            $engine->unit->getTraining($data['params']['villageId']),
        ),
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getCulturePointBalance") {
    echo json_encode(array(
        "response" => array(
            'currentCP' => round($engine->account->getByVillage($data['params']['villageId'], 'cp')),
            'neededCP' => 1000,
            'productionAllVillages' => $engine->account->getCPproduce($engine->account->getByVillage($data['params']['villageId'], 'uid')),
            'productionHero' => null,
            'productionThisVillage' => $engine->village->getProc($data['params']['villageId'], 5),
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getCpData") {
    $cpp = $engine->account->getCPproduce($engine->account->getByVillage($data['params']['villageId'], 'uid'));
    $ncp = round($engine->account->getByVillage($data['params']['villageId'], 'cp'));

    $num_village = count($engine->village->getAll('own'));
    $slots = [];
    for ($s = 1; $s <= 9; $s++) {
        array_push($slots, [
            "slotNumber" => $s + $num_village,
            "culturePoints" => (new CP)->get($s + $num_village),
            "required" => (new CP)->get($s + $num_village) - $ncp,
        ]);
    }
    $nextpossible = 0;
    for ($s = 1; $s < (new CP)->max(); $s++) {
        if ((new CP)->get($s) > $ncp) {
            $nextpossible = (new CP)->get($s);
            break;
        }
    }

    $timeneed = time() + (($nextpossible - $engine->account->getByVillage($data['params']['villageId'], 'cp')) / $cpp) * 86400;

    echo json_encode(array(
        "response" => array(
            "cpProduction" => array(
                "activeVillage" => $cpp,
                "otherVillages" => $cpp - $engine->village->getProc($data['params']['villageId'], 5),
                "hero" => 0,
                "sum" => $cpp,
            ),
            "expansionSlots" => array(
                "numberOfVillages" => $num_village,
                "numberOfTowns" => 0,
                "producedCulturePoints" => $ncp,
                "nextVillagePossible" => $nextpossible,
                "timeNeeded" => $timeneed,
                "slots" => $slots,
            ),
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getOasisList") {
    echo json_encode(array(
        "response" => $engine->oasis->getList($data['params']['villageId']),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getTreasuryTransformations") {
    echo json_encode(array(
        "response" => $engine->building->getTreasuryTransformations(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "transformHiddenTreasury") {
    $engine->village->startTreasuryTransformations($data['params']['villageId']);
    echo json_encode(array(
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "transformTreasury") {
    $engine->village->removeTreasuryTransformations($data['params']['villageId'],$data['params']['locationId']);
    echo json_encode(array(
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "cancelTransformHiddenTreasury") {
    $engine->village->cancelTreasuryTransformations($data['params']['villageId']);
    echo json_encode(array(
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "countForTransformingToTreasuryFreeSlots") {
    echo json_encode(array(
        "response" => [
            'available' => 1,
            'totalSlots' => 3,
            'maxSlotsReached' => false,
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getTrapperInfos") {
    $wid = isset($data['params']['villageId']) ? (int)$data['params']['villageId'] : 0;
    $loc = isset($data['params']['locationId']) ? (int)$data['params']['locationId'] : 0;
    $prefix = $engine->server->prefix;

    $fRow = query("SELECT `level` FROM `{$prefix}field` WHERE `wid`=? AND `location`=? AND `type`=36 LIMIT 1;", [$wid, $loc])->fetch(PDO::FETCH_ASSOC);
    if (!$fRow) {
        $fRow = query("SELECT MAX(`level`) AS `level` FROM `{$prefix}field` WHERE `wid`=? AND `type`=36;", [$wid])->fetch(PDO::FETCH_ASSOC);
    }
    $lvl = $fRow ? (int)$fRow['level'] : 0;
    $bData = $lvl > 0 ? BuildingData::get(36, $lvl) : null;
    $maxTraps = ($bData && isset($bData['effect'])) ? (int)$bData['effect'] : ($lvl * 20);

    $vTrapRow = query("SELECT `traps`, `traps_used` FROM `{$prefix}village` WHERE `wid`=? LIMIT 1;", [$wid])->fetch(PDO::FETCH_ASSOC);
    $curTraps = $vTrapRow ? min($maxTraps, max(0, (int)($vTrapRow['traps'] ?? 0))) : 0;
    $usedTraps = $vTrapRow ? min($curTraps, max(0, (int)($vTrapRow['traps_used'] ?? 0))) : 0;
    $queueTraps = 0;

    $speed = max(1, (int)($engine->server->speed_world ?? 1));
    $trapTime = max(1, (int)round(600 / $speed));

    echo json_encode(array(
        "response" => array(
            "total" => $curTraps,
            "queue" => $queueTraps,
            "used" => $usedTraps,
            "max" => $maxTraps,
            "unit" => array(
                "costs" => array("1" => 35, "2" => 30, "3" => 10, "4" => 20),
                "crop" => 0,
                "time" => $trapTime,
            ),
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "shiftMasterBuilder") {
    $engine->building->shiftMasterBuild($data['params']['villageId'], $data['params']['from'], $data['params']['to']);
    echo json_encode(array(
        "cache" => array(
            $engine->building->getQueue($data['params']['villageId'])
        ),
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "makeVillageCapital") {
    $wid = (int)($data['params']['villageId'] ?? 0);
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cache = [];
    if ($wid > 0 && $uid > 0) {
        $vRow = query("SELECT `owner` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$wid])->fetch(PDO::FETCH_ASSOC);
        if ($vRow && (int)$vRow['owner'] === $uid) {
            query("UPDATE `{$engine->server->prefix}village` SET `capitel`=0 WHERE `owner`=?", [$uid]);
            query("UPDATE `{$engine->server->prefix}village` SET `capitel`=1 WHERE `wid`=? AND `owner`=?", [$wid, $uid]);
            $allV = query("SELECT `wid` FROM `{$engine->server->prefix}village` WHERE `owner`=?", [$uid])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($allV as $av) {
                $cache[] = $engine->village->get((int)$av['wid']);
            }
        }
    }
    echo json_encode([
        "cache" => $cache,
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "buildTraps") {
    $wid = (int)($data['params']['villageId'] ?? 0);
    $amount = max(0, (int)($data['params']['amount'] ?? 0));
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cache = [];
    if ($wid > 0 && $amount > 0 && $uid > 0) {
        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=? AND `owner`=? LIMIT 1", [$wid, $uid])->fetch(PDO::FETCH_ASSOC);
        if ($v) {
            $trapLvl = (int)$engine->building->getTypeLevel($wid, 36);
            $bData = $trapLvl > 0 ? BuildingData::get(36, $trapLvl) : null;
            $maxTraps = ($bData && isset($bData['effect'])) ? (int)$bData['effect'] : ($trapLvl * 20);
            $curTraps = (int)($v['traps'] ?? 0);
            $amount = min($amount, max(0, $maxTraps - $curTraps));
            $c1 = 35 * $amount; $c2 = 30 * $amount; $c3 = 10 * $amount; $c4 = 20 * $amount;
            if ($amount > 0 && (float)$v['wood'] >= $c1 && (float)$v['clay'] >= $c2 && (float)$v['iron'] >= $c3 && (float)$v['crop'] >= $c4) {
                query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`-?, `clay`=`clay`-?, `iron`=`iron`-?, `crop`=`crop`-?, `traps`=`traps`+? WHERE `wid`=?", [$c1, $c2, $c3, $c4, $amount, $wid]);
                $cache[] = $engine->village->get($wid);
            }
        }
    }
    echo json_encode([
        "cache" => $cache,
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "healUnits") {
    $wid = (int)($data['params']['villageId'] ?? 0);
    $cache = $wid > 0 ? [$engine->village->get($wid), $engine->unit->getStay($wid)] : [];
    echo json_encode([
        "cache" => $cache,
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "claimHiddenTreasuryResources") {
    $wid = (int)($data['params']['villageId'] ?? 0);
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $prefix = $engine->server->prefix;
    $cache = [];
    $claimed = false;
    $claimedAmounts = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
    if ($wid > 0 && $uid > 0) {
        $v = query("SELECT * FROM `{$prefix}village` WHERE `wid`=? AND `owner`=? LIMIT 1", [$wid, $uid])->fetch(PDO::FETCH_ASSOC);
        if ($v) {
            $htLvl = max((int)$engine->building->getTypeLevel($wid, 45), (int)$engine->building->getTypeLevel($wid, 27));
            if ($htLvl > 0) {
                try {
                    $colChk = query("SHOW COLUMNS FROM `{$prefix}village` LIKE 'lastHiddenClaim'")->fetch();
                    if (!$colChk) {
                        query("ALTER TABLE `{$prefix}village` ADD COLUMN `lastHiddenClaim` INT NOT NULL DEFAULT 0");
                        $v['lastHiddenClaim'] = 0;
                    }
                    $nowTs = time();
                    $lastClaim = !empty($v['lastHiddenClaim']) ? (int)$v['lastHiddenClaim'] : ($nowTs - 3600);
                    $elapsed = max(0, $nowTs - $lastClaim);
                    if ($elapsed >= 300) {
                        $bonusFactor = min(0.25, $htLvl * 0.01) * min(86400, $elapsed) / 3600.0;
                        $addW = max(10, (int)round(max(20, (float)$v['pwood']) * $bonusFactor));
                        $addC = max(10, (int)round(max(20, (float)$v['pclay']) * $bonusFactor));
                        $addI = max(10, (int)round(max(20, (float)$v['piron']) * $bonusFactor));
                        $addF = max(10, (int)round(max(20, (float)$v['pcrop']) * $bonusFactor));
                        $engine->auto->procRes($wid);
                        query(
                            "UPDATE `{$prefix}village` SET `wood`=LEAST(`maxstore`, `wood`+?), `clay`=LEAST(`maxstore`, `clay`+?), `iron`=LEAST(`maxstore`, `iron`+?), `crop`=LEAST(`maxcrop`, `crop`+?), `lastHiddenClaim`=? WHERE `wid`=?",
                            [$addW, $addC, $addI, $addF, $nowTs, $wid]
                        );
                        $claimed = true;
                        $claimedAmounts = [1 => $addW, 2 => $addC, 3 => $addI, 4 => $addF];
                    }
                } catch (Throwable $e) {}
            }
            $cache[] = $engine->village->get($wid);
        }
    }
    echo json_encode([
        "cache" => $cache,
        "response" => ["claimed" => $claimed, "resources" => $claimedAmounts],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "produceFirst") {
    $wid = (int)($data['params']['villageId'] ?? 0);
    $unitType = (int)($data['params']['unitsType'] ?? 0);
    if ($wid > 0 && $unitType > 0) {
        try {
            query("UPDATE `{$engine->server->prefix}train_queue` SET `start`=`start`-1 WHERE `wid`=? AND `unit`=?", [$wid, $unitType]);
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "cache" => $wid > 0 ? [$engine->unit->getTraining($wid)] : [],
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getWorldWonderRankByVillageId") {
    $wid = (int)($data['params']['villageId'] ?? 0);
    $rank = 0;
    try {
        $rows = query("SELECT `wid` FROM `{$engine->server->prefix}field` WHERE `type`=40 AND `level`>0 ORDER BY `level` DESC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $idx => $r) {
            if ((int)$r['wid'] === $wid) {
                $rank = $idx + 1;
                break;
            }
        }
    } catch (Throwable $e) {}
    echo json_encode([
        "response" => ["rank" => $rank],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
}