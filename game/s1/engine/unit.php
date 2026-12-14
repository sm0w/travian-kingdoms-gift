<?php

/*
 * Develop by Phumin Chanthalert from Thailand
 * Facebook : http://fb.com/phoomin2012
 * Tel. : 091-8585234 (Thai mobile)
 * Copy Rigth © Phumin Chanthalert.
 */

class Unit {

    var $barrack = array(1, 2, 3, 11, 12, 13, 21, 22);
    var $stable = array(4, 5, 6, 14, 15, 16, 23, 24, 25, 26);
    var $workshop = array(7, 8, 17, 18, 27, 28);
    var $residence_palase = array(9, 10, 19, 20, 29, 30);

    public function getTraining($id) {
        global $engine;

        $r = array(
            'name' => 'UnitQueue:' . $id,
            'data' => array(
                'villageId' => $id,
                'buildingTypes' => array(
                    "19" => array(),
                    "20" => array(),
                    "21" => array(),
                    "25" => array(),
                    "26" => array(),
                ),
            ),
        );

        $tq = query("SELECT * FROM `{$engine->server->prefix}train` WHERE `wid`=?", array($id))->fetchAll();

        for ($i = 0; $i < count($tq); $i++) {

            $all_unit = 0;
            $last_time = $tq[$i]['start'];
            $duration = 0;
            $tqsub = query("SELECT * FROM `{$engine->server->prefix}train_queue` WHERE `tid`=?", array($tq[$i]['id']))->fetchAll();
            foreach ($tqsub as $value) {
                if ($duration == 0) {
                    $duration = $value['duration'];
                }
                $all_unit += $value['amount'];
                $last_time += ($value['amount'] * $value['duration']);
            }

            if (in_array($tq[$i]['type'], $this->barrack)) {
                array_push($r['data']['buildingTypes']['19'], array(
                    "unitType" => $tq[$i]['type'],
                    "count" => $all_unit,
                    "durationPerUnit" => $duration,
                    "timeFinishedNext" => $tq[$i]['next'],
                    "timeFinishedLast" => $last_time,
                ));
            } elseif (in_array($tq[$i]['type'], $this->stable)) {
                array_push($r['data']['buildingTypes']['20'], array(
                    "unitType" => $tq[$i]['type'],
                    "count" => $all_unit,
                    "durationPerUnit" => $duration,
                    "timeFinishedNext" => $tq[$i]['next'],
                    "timeFinishedLast" => $last_time,
                ));
            } elseif (in_array($tq[$i]['type'], $this->workshop)) {
                array_push($r['data']['buildingTypes']['21'], array(
                    "unitType" => $tq[$i]['type'],
                    "count" => $all_unit,
                    "durationPerUnit" => $duration,
                    "timeFinishedNext" => $tq[$i]['next'],
                    "timeFinishedLast" => $last_time,
                ));
            } elseif (in_array($tq[$i]['type'], $this->residence_palase)) {
                $residence = $engine->building->getTypeLevel($tq[$i]['wid'], 25);
                $palase = $engine->building->getTypeLevel($tq[$i]['wid'], 26);
                if ($residence > 0) {
                    array_push($r['data']['buildingTypes']['25'], array(
                        "unitType" => $tq[$i]['type'],
                        "count" => $all_unit,
                        "durationPerUnit" => $duration,
                        "timeFinishedNext" => $tq[$i]['next'],
                        "timeFinishedLast" => $last_time,
                    ));
                } elseif ($palase > 0) {
                    array_push($r['data']['buildingTypes']['26'], array(
                        "unitType" => $tq[$i]['type'],
                        "count" => $all_unit,
                        "durationPerUnit" => $duration,
                        "timeFinishedNext" => $tq[$i]['next'],
                        "timeFinishedLast" => $last_time,
                    ));
                }
            }
        }

        return $r;
    }

    public function finishTraining($wid, $type) {
        global $engine;

        query("UPDATE `{$engine->server->prefix}train` SET `");
    }

    public function training($wid, $type, $amount = 0) {
        global $engine;

        $uid = $engine->account->getByVillage($wid, 'uid');
        $engine->auto->emitEvent($uid, array(
            "name" => "flashNotification",
            "data" => "53",
        ));

        $res = UnitData::get($type);
        if (in_array($type, $this->barrack)) {
            $btype = 19;
        } elseif (in_array($type, $this->stable)) {
            $btype = 20;
        } elseif (in_array($type, $this->workshop)) {
            $btype = 21;
        } elseif (in_array($type, $this->residence_palase)) {
            $residence = $engine->building->getTypeLevel($wid, 25);
            $palase = $engine->building->getTypeLevel($wid, 26);
            if ($residence > 0) {
                $btype = 25;
            } elseif ($palase > 0) {
                $btype = 26;
            }
        }
        if ($type == 9 || $type == 19 || $type == 29) {
            $engine->village->setVillageField($wid, "settler_used", $engine->village->getVillageField($wid, "settler_used") + 3 * $amount);
        } elseif ($type == 10 || $type == 20 || $type == 30) {
            $engine->village->setVillageField($wid, "settler_used", $engine->village->getVillageField($wid, "settler_used") + 1 * $amount);
        }

        $evMultsU = class_exists('GameRulesConfig') ? GameRulesConfig::getActiveMultipliers($engine->server->prefix) : ['train_speed_mult' => 1.0];
        $trainSpdMult = max(0.1, (float)($evMultsU['train_speed_mult'] ?? 1.0));
        $duration = (($res['time'] * ($engine->building->BuildingEffect($btype, $engine->building->getTypeLevel($wid, $btype)) / 100)) / $engine->server->speed_world) / $trainSpdMult;
        try {
            $champType = in_array($type, $this->barrack, true) ? 0 : (in_array($type, $this->stable, true) ? 4 : -1);
            if ($champType >= 0) {
                $cRow = query("SELECT `level` FROM `{$engine->server->prefix}champion` WHERE `villageId`=? AND `type`=? LIMIT 1", [$wid, $champType])->fetch(PDO::FETCH_ASSOC);
                if ($cRow) {
                    $pct = min(40, 5 + ((int)$cRow['level'] * 5));
                    $duration *= (1.0 - ($pct / 100.0));
                }
            }
        } catch (Throwable $e) {}
        $pTut = $engine->account->getById($uid);
        if ($pTut && (int)($pTut['tutorial'] ?? 0) > 0 && (int)($pTut['tutorial'] ?? 0) < 100) {
            $duration = 2;
        }
        $start = time();
        $next = $start + $duration;

        $qt = query("SELECT * FROM `{$engine->server->prefix}train` WHERE `wid`=? AND `type`=?", array($wid, $type));
        if ($qt->rowCount() > 0) {
            $last = $qt->fetch()['id'];
        } else {
            query("INSERT INTO `{$engine->server->prefix}train` (`wid`,`type`,`duration`,`start`,`next`) VALUES (?,?,?,?,?)", array($wid, $type, $duration, $start, $next));
            $last = $engine->sql->lastInsertId();
        }
        $tsub = query("SELECT * FROM `{$engine->server->prefix}train_queue` WHERE `tid`=? AND `duration`=?", array($last, $duration));
        if ($tsub->rowCount() > 0) {
            query("UPDATE `{$engine->server->prefix}train_queue` SET `amount`=`amount`+? WHERE `tid`=? AND `duration`=?", array($amount, $last, $duration));
        } else {
            query("INSERT INTO `{$engine->server->prefix}train_queue` (`tid`,`amount`,`duration`) VALUES (?,?,?)", array($last, $amount, $duration));
        }
        $res = UnitData::get($type);
        $res['wood'] = $res['wood'] * $amount;
        $res['clay'] = $res['clay'] * $amount;
        $res['iron'] = $res['iron'] * $amount;
        $res['crop'] = $res['crop'] * $amount;
        $engine->auto->procRes($wid);
        query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`-?,`clay`=`clay`-?,`iron`=`iron`-?,`crop`=`crop`-? WHERE `wid`=?", array($res['wood'], $res['clay'], $res['iron'], $res['crop'], $wid));

        $p = $engine->account->getById($_SESSION[$engine->server->prefix . 'uid']);
        if ($p['tutorial'] == 9) {
            $engine->account->edit('tutorial', 10, $p['uid']);
            $engine->auto->emitCache($p['uid'], $engine->quest->get($p['uid']));
        }
    }

    public function getVillageSupply($wid) {
        global $engine;
        $u = query("SELECT * FROM `{$engine->server->prefix}units` WHERE `wid`=?;", array($wid))->fetch();
        $p = $engine->account->getByVillage($wid);
        $pecciaMult = 1.0;
        $arlenoMult = 1.0;
        try {
            $cRows = query("SELECT `type`, `level` FROM `{$engine->server->prefix}champion` WHERE `villageId`=? AND `type` IN (5, 9)", [$wid])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cRows as $cr) {
                $red = min(0.40, (5 + ((int)$cr['level'] * 5)) / 100.0);
                if ((int)$cr['type'] === 9) $pecciaMult = 1.0 - $red; // Infantry upkeep
                if ((int)$cr['type'] === 5) $arlenoMult = 1.0 - $red; // Cavalry upkeep
            }
        } catch (Throwable $e) {}
        $supply = 0;
        if ($u && $p) {
            for ($i = 1; $i <= 10; $i++) {
                $unitId = $i + (($p['tribe'] - 1) * 10);
                $uPop = (int)($u['u' . $i] ?? 0) * UnitData::get($unitId, 'pop');
                if (in_array($unitId, $this->barrack, true)) {
                    $uPop *= $pecciaMult;
                } elseif (in_array($unitId, $this->stable, true)) {
                    $uPop *= $arlenoMult;
                }
                $supply += $uPop;
            }
        }
        return (int)round($supply);
    }

    public function getUnit($id, $head = true) {
        global $engine;
        $u = query("SELECT * FROM `{$engine->server->prefix}units` WHERE `id`=?;", array($id))->fetch();
        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?;", array($u['wid']))->fetch();
        $p = $engine->account->getByVillage($u['wid']);

        $supply = 0;
        for ($i = 1; $i <= 10; $i++) {
            $supply += $u['u' . $i] * UnitData::get($i + (($p['tribe'] - 1) * 10), 'pop');
        }

        if (!$p) {
            $p = [
                'uid' => 0,
                'username' => null,
                'tribe' => 4,
            ];
            $v = [
                'wid' => $id,
                'vname' => null
            ];
        }

        $return = array(
            "name" => "Troops:" . $u['id'],
            "data" => array(
                "capacity" => 715,
                "filter" => "",
                "playerId" => $p['uid'],
                "playerIdLocation" => "0",
                "playerName" => $p['username'],
                "playerNameLocation" => "",
                "status" => "",
                "supplyTroops" => $supply,
                "tribeId" => $p['tribe'],
                "troopId" => $u['id'],
                "units" => array(
                    1 => $u['u1'],
                    2 => $u['u2'],
                    3 => $u['u3'],
                    4 => $u['u4'],
                    5 => $u['u5'],
                    6 => $u['u6'],
                    7 => $u['u7'],
                    8 => $u['u8'],
                    9 => $u['u9'],
                    10 => $u['u10'],
                    11 => $u['u11'],
                ),
                "villageId" => $v['wid'],
                "villageIdLocation" => $v['wid'],
                "villageIdSupply" => $v['wid'],
                "villageName" => $v['vname'],
                "villageNameLocation" => ""
            )
        );
        if ($head == false) {
            return $return['data']['units'];
        } else {
            return $return;
        }
    }

    public function checkTarget($target, $village, $type, $hero = false, $redeployHero = false, $short_time = false) {
        global $engine;
        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?;", array($village))->fetch();
        $p = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=?;", array($v['owner']))->fetch();

        $dist = $engine->world->getDistance($village, $target);
        $dataTarget = $engine->world->getMapDetail($target);
        if (!is_array($dataTarget)) {
            $dataTarget = ['isOasis' => false, 'village' => '', 'tribe' => '0', 'oasisType' => 0];
        }
        $dataTargetPlayer = $engine->account->getByVillage($target);
        if (!is_array($dataTargetPlayer)) {
            $dataTargetPlayer = ['uid' => 0, 'username' => ''];
        }
        $dataVillage = $engine->world->getMapDetail($village);

        $hero = $engine->hero->get($v['owner'], false);
        $heroSpeed = max(1, (int)($hero['speed'] ?? 7));

        $duration = array(
            1 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 1, 'speed') * $engine->server->speed_unit) * 3600,
            101 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 1, 'speed') * $engine->server->speed_unit) * 3600,
            2 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 2, 'speed') * $engine->server->speed_unit) * 3600,
            102 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 2, 'speed') * $engine->server->speed_unit) * 3600,
            3 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 3, 'speed') * $engine->server->speed_unit) * 3600,
            103 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 3, 'speed') * $engine->server->speed_unit) * 3600,
            4 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 4, 'speed') * $engine->server->speed_unit) * 3600,
            104 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 4, 'speed') * $engine->server->speed_unit) * 3600,
            5 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 5, 'speed') * $engine->server->speed_unit) * 3600,
            105 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 5, 'speed') * $engine->server->speed_unit) * 3600,
            6 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 6, 'speed') * $engine->server->speed_unit) * 3600,
            106 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 6, 'speed') * $engine->server->speed_unit) * 3600,
            7 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 7, 'speed') * $engine->server->speed_unit) * 3600,
            107 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 7, 'speed') * $engine->server->speed_unit) * 3600,
            8 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 8, 'speed') * $engine->server->speed_unit) * 3600,
            108 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 8, 'speed') * $engine->server->speed_unit) * 3600,
            9 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 9, 'speed') * $engine->server->speed_unit) * 3600,
            109 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 9, 'speed') * $engine->server->speed_unit) * 3600,
            10 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 10, 'speed') * $engine->server->speed_unit) * 3600,
            110 => $dist / (UnitData::get(($p['tribe'] - 1) * 10 + 10, 'speed') * $engine->server->speed_unit) * 3600,
            11 => $dist / ($heroSpeed * $engine->server->speed_unit) * 3600,
            111 => $dist / ($heroSpeed * $engine->server->speed_unit) * 3600,
        );

        if ($type == 10) {
            $dataTarget['isOasis'] = 0;
            $dataTarget['village'] = null;
            $dataTarget['tribe'] = null;
            $dataTarget['oasisType'] = null;
            $dataTargetPlayer['uid'] = null;
            $dataTargetPlayer['username'] = null;
        }

        $xytarget = $engine->world->id2xy($target);

        $tutStep = (int)($p['tutorial'] ?? ($_SESSION[$engine->server->prefix . 'tutorial'] ?? 0));
        if ($tutStep > 0 && $tutStep <= 21) {
            $dist = 2;
            $xytarget = [0, 0];
            $dataTarget['isOasis'] = false;
            $dataTarget['village'] = 'Robber hideout';
            $dataTarget['tribe'] = '1';
            $dataTarget['oasisType'] = 0;
            $dataTarget['playerId'] = '-1';
            $dataTargetPlayer['uid'] = '-1';
            $dataTargetPlayer['username'] = 'Robber';
            $duration = [
                1 => 3,
                101 => 3,
                2 => 3,
                102 => 3,
                3 => 3,
                103 => 3,
                4 => 3,
                104 => 3,
                5 => 3,
                105 => 3,
                6 => 3,
                106 => 3,
                7 => 3,
                107 => 3,
                8 => 3,
                108 => 3,
                9 => 3,
                109 => 3,
                10 => 3,
                110 => 3,
                11 => 3,
                111 => 3,
            ];
        }

        $isRobberHideout = false;
        if (!empty($dataTarget['playerId']) && (string)$dataTarget['playerId'] === '-1') {
            $isRobberHideout = true;
            $dataTargetPlayer = ['uid' => '-1', 'username' => 'Robber'];
        }
        $r = array(
            'destPlayerId' => ($dataTarget['isOasis']) ? 0 : ($dataTargetPlayer['uid'] ?? 0),
            'destPlayerName' => ($dataTarget['isOasis']) ? '' : ($dataTargetPlayer['username'] ?? ''),
            'distance' => $dist,
            'durations' => $duration,
            'isGovernorNPCVillage' => false,
            'isOasis' => ($dataTarget['isOasis']) ? $dataTarget['oasisType'] : false,
            'isRobberVillage' => $isRobberHideout,
            'isWorldWonderVillage' => (!$dataTarget['isOasis'] && (int)$engine->building->getTypeLevel($target, 40) > 0),
            'ownVillage' => false,
            'srcPlayerId' => $p['uid'],
            'srcPlayerName' => $p['username'],
            'srcVillageId' => $v['wid'],
            'srcVillageName' => $v['vname'],
            'srcVillageTribe' => $p['tribe'],
            'srcVillageType' => "1",
            'villageId' => (string) $target,
            'villageName' => ($dataTarget['isOasis']) ? tk_t('Oasis', 'Oasis') . " (" . $xytarget[0] . "|" . $xytarget[1] . ")" : $dataTarget['village'],
            'villageTribe' => ($dataTarget['isOasis']) ? 4 : $dataTarget['tribe'],
            'villageType' => ($dataTarget['isOasis']) ? $dataTarget['oasisType'] : ($isRobberHideout ? 5 : '0'),
            'warning' => array(),
        );

        if ($type == 10) {
            $ncp = round($engine->account->getByVillage($village, 'cp'));
            $num_village = count($engine->village->getAll('own'));
            $usecp = (new CP)->get($num_village + 1);
            if ($ncp < $usecp) {
                $r = [
                    "errors" => [
                        [
                            "message" => "NotEnoughCulturePoints",
                            "params" => []
                        ]
                    ]
                ];
            }
        } elseif (in_array((int)$type, [3, 4, 6, 47], true) && empty($dataTarget['isOasis']) && !$isRobberHideout) {
            $destUid = (int)($dataTargetPlayer['uid'] ?? 0);
            $srcUid = (int)($p['uid'] ?? 0);
            $nowTs = time();
            if (!empty($p['vacationState']) && (int)$p['vacationState'] === 2 && ((int)($p['vacationStateEnd'] ?? 0) === 0 || (int)$p['vacationStateEnd'] > $nowTs)) {
                $r = ["errors" => [["message" => "targetInSuspension", "params" => []]]];
            } elseif ($destUid > 4 && $destUid !== $srcUid) {
                if (!empty($dataTargetPlayer['locked'])) {
                    $r = ["errors" => [["message" => "targetHasLimitation", "params" => []]]];
                } elseif (!empty($dataTargetPlayer['vacationState']) && (int)$dataTargetPlayer['vacationState'] === 2 && ((int)($dataTargetPlayer['vacationStateEnd'] ?? 0) === 0 || (int)$dataTargetPlayer['vacationStateEnd'] > $nowTs)) {
                    $r = ["errors" => [["message" => "targetInSuspension", "params" => []]]];
                } elseif (!empty($dataTargetPlayer['protection']) && (int)$dataTargetPlayer['protection'] > $nowTs) {
                    $r = ["errors" => [["message" => "targetInNoobProtection", "params" => []]]];
                }
            }
        }
        return $r;
    }

    private function buildTrainData($wid, $type) {
        global $engine;
        if (in_array($type, $this->barrack)) {
            $btype = 19;
        } elseif (in_array($type, $this->stable)) {
            $btype = 20;
        } elseif (in_array($type, $this->workshop)) {
            $btype = 21;
        } elseif (in_array($type, $this->residence_palase)) {
            $residence = $engine->building->getTypeLevel($wid, 25);
            $palase = $engine->building->getTypeLevel($wid, 26);
            if ($residence > 0) {
                $btype = 25;
            } elseif ($palase > 0) {
                $btype = 26;
            }
        }
        $t = $engine->tech->getTech($wid, $type);
        $evMultsU2 = class_exists('GameRulesConfig') ? GameRulesConfig::getActiveMultipliers($engine->server->prefix) : ['train_speed_mult' => 1.0];
        $trainSpdMult2 = max(0.1, (float)($evMultsU2['train_speed_mult'] ?? 1.0));
        $trainDur = ((UnitData::get($type, 'time') * ($engine->building->BuildingEffect($btype, $engine->building->getTypeLevel($wid, $btype)) / 100)) / $engine->server->speed_world) / $trainSpdMult2;
        try {
            $champType = in_array($type, $this->barrack, true) ? 0 : (in_array($type, $this->stable, true) ? 4 : -1);
            if ($champType >= 0) {
                $cRow = query("SELECT `level` FROM `{$engine->server->prefix}champion` WHERE `villageId`=? AND `type`=? LIMIT 1", [$wid, $champType])->fetch(PDO::FETCH_ASSOC);
                if ($cRow) {
                    $pct = min(40, 5 + ((int)$cRow['level'] * 5));
                    $trainDur *= (1.0 - ($pct / 100.0));
                }
            }
        } catch (Throwable $e) {}
        return array(
            "costs" => array(1 => UnitData::get($type, 'wood'), 2 => UnitData::get($type, 'clay'), 3 => UnitData::get($type, 'iron'), 4 => UnitData::get($type, 'crop')),
            "time" => $trainDur,
            "crop" => UnitData::get($type, 'pop'),
            "currentStrength" => array(
                "attack" => UnitData::get($type, 'atk'),
                "defence" => UnitData::get($type, 'di'),
                "defenceCavalry" => UnitData::get($type, 'dc')
            )
        );
    }

    public function getTrainList($wid, $location) {
        global $engine;
        $type = $engine->building->getBuilding(array('wid' => $wid, 'location' => $location))['data']['buildingType'];
        $tribe = $engine->account->getByVillage($wid, 'tribe');

        $r = array(
            "buildable" => array(),
            "notResearched" => array()
        );

        $t = $engine->tech->getTech($wid);
        if ($type == "19") {
            $r['buildable'][1 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 1 + (($tribe - 1) * 10));
            if ($t['t2'] >= 0) {
                $r['buildable'][2 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 2 + (($tribe - 1) * 10));
            } else {
                $r['notResearched'][2 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 2 + (($tribe - 1) * 10));
            }
            if ($t['t3'] >= 0) {
                $r['buildable'][3 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 3 + (($tribe - 1) * 10));
            } else {
                $r['notResearched'][3 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 3 + (($tribe - 1) * 10));
            }
        } elseif ($type == "20") {
            if ($t['t4'] >= 0) {
                $r['buildable'][4 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 4 + (($tribe - 1) * 10));
            } else {
                $r['notResearched'][4 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 4 + (($tribe - 1) * 10));
            }
            if ($t['t5'] >= 0) {
                $r['buildable'][5 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 5 + (($tribe - 1) * 10));
            } else {
                $r['notResearched'][5 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 5 + (($tribe - 1) * 10));
            }
            if ($t['t6'] >= 0) {
                $r['buildable'][6 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 6 + (($tribe - 1) * 10));
            } else {
                $r['notResearched'][6 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 6 + (($tribe - 1) * 10));
            }
        } elseif ($type == "21") {
            if ($t['t7'] >= 0) {
                $r['buildable'][7 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 7 + (($tribe - 1) * 10));
            } else {
                $r['notResearched'][7 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 7 + (($tribe - 1) * 10));
            }if ($t['t8'] >= 0) {
                $r['buildable'][8 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 8 + (($tribe - 1) * 10));
            } else {
                $r['notResearched'][8 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 8 + (($tribe - 1) * 10));
            }
        } elseif ($type == "25" || $type == "26") {
            if ($t['t9'] >= 0) {
                $r['buildable'][9 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 9 + (($tribe - 1) * 10));
            } else {
                $r['notResearched'][9 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 9 + (($tribe - 1) * 10));
            }
            $r['buildable'][10 + (($tribe - 1) * 10)] = $this->buildTrainData($wid, 10 + (($tribe - 1) * 10));
        }
        return $r;
    }

    public function getVillageUnit($vref = null) {
        global $engine;
        if ($vref === null) {
            $return = array();
            for ($i = 0; $i < count($engine->village->data); $i += 1) {
                $return[$i] = query("SELECT * FROM `{$engine->server->prefix}units` WHERE `wid`=?", array($engine->village->data[$i]['wid']))->fetch();
                if ($return[$i] == false) {
                    $return[$i] = array();
                }
            }
        } else {
            $return = query("SELECT * FROM `{$engine->server->prefix}units` WHERE `wid`=?", array($vref))->fetch();
        }
        return $return;
    }

    public function getStay($wid, $head = true) {
        global $engine;

        $r = array();
        $stays = query("SELECT * FROM `{$engine->server->prefix}troop_stay` WHERE `wid`=?;", array($wid))->fetchAll();

        foreach ($stays as $stay) {
            $u = query("SELECT * FROM `{$engine->server->prefix}units` WHERE `id`=?;", array($stay['unit']))->fetch(PDO::FETCH_ASSOC);
            if (!$u) {
                continue;
            }
            $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?;", array($u['wid']))->fetch(PDO::FETCH_ASSOC);
            $stayOwner = (int)$stay['owner'];
            $p = ($stayOwner > 0 && $stayOwner !== 4) ? $engine->account->getById($stayOwner) : null;
            if (!$p && $v && !empty($v['owner'])) {
                $p = $engine->account->getById($v['owner']);
            }
            $w = $engine->world->getMapDetail($u['wid']);
            $isOasis = !empty($w['isOasis']);
            $isNature = ($stayOwner === 0 || $stayOwner === 4 || (!$p && $isOasis));
            $tribeId = $isNature ? 4 : max(1, (int)($p['tribe'] ?? 1));

            if ($isOasis) {
                $vid = $u['wid'];
                $coords = $engine->world->id2xy($vid);
                $vname = tk_t('Oasis', 'Oasis') . " (" . $coords[0] . "|" . $coords[1] . ")";
            } else {
                $vid = $v ? $v['wid'] : $u['wid'];
                $vname = $v ? $v['vname'] : '';
            }
            if ($isNature) {
                $uid = 0;
                $username = null;
            } else {
                $uid = $p ? $p['uid'] : 0;
                $username = $p ? $p['username'] : '';
            }

            $vl = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?;", array($stay['wid']))->fetch(PDO::FETCH_ASSOC);
            $pl = $vl ? $engine->account->getById($vl['owner']) : null;

            $supply = 0;
            for ($i = 1; $i <= 10; $i++) {
                $uIdx = $i + (($tribeId - 1) * 10);
                $popCost = ($uIdx >= 1 && $uIdx <= 50) ? (int)UnitData::get($uIdx, 'pop') : 1;
                $supply += (int)$u['u' . $i] * $popCost;
            }
            $status = ($wid == $u['wid']) ? "home" : "support";
            $troop = [
                "name" => "Troops:" . $u['id'],
                "data" => array(
                    "troopId" => $u['id'],
                    "tribeId" => $tribeId,
                    "capacity" => 715,
                    "filter" => "",
                    "playerId" => $uid,
                    "playerName" => $username,
                    "villageId" => $vid,
                    "villageName" => $vname,
                    "villageIdSupply" => $stay['wid'],
                    "playerIdLocation" => $pl ? $pl['uid'] : 0,
                    "playerNameLocation" => $pl ? $pl['username'] : null,
                    "villageIdLocation" => $stay['wid'],
                    "villageNameLocation" => $vl ? $vl['vname'] : $vname,
                    "status" => $status,
                    "supplyTroops" => $supply,
                    "units" => array(
                        1 => $u['u1'],
                        2 => $u['u2'],
                        3 => $u['u3'],
                        4 => $u['u4'],
                        5 => $u['u5'],
                        6 => $u['u6'],
                        7 => $u['u7'],
                        8 => $u['u8'],
                        9 => $u['u9'],
                        10 => $u['u10'],
                        11 => $u['u11'],
                    ),
                )
            ];
            array_push($r, $head ? $troop : $troop['data']);
        }
        $r = array(
            "name" => "Collection:Troops:stationary:" . $wid,
            "data" => array(
                "operation" => 1,
                "cache" => $r,
            )
        );
        return $head ? $r : $r['data']['cache'];
    }

    public function createUnit($owner, $units) {
        global $engine;
        for ($i = 1; $i <= 11; $i++) {
            !isset($units[$i]) ? $units[$i] = 0 : '';
        }
        query("INSERT INTO `{$engine->server->prefix}units` (`wid`,`u1`,`u2`,`u3`,`u4`,`u5`,`u6`,`u7`,`u8`,`u9`,`u10`,`u11`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)", array($owner, $units[1], $units[2], $units[3], $units[4], $units[5], $units[6], $units[7], $units[8], $units[9], $units[10], $units[11]));
        return $engine->sql->lastInsertId();
    }

    public function addStay($village, $owner = 0, $unit = 0) {
        global $engine;
        $owner === null ? $owner = 0 : false;
        query("INSERT INTO `{$engine->server->prefix}troop_stay` (`wid`,`owner`,`unit`) VALUES (?,?,?)", array($village, $owner, $unit));
    }

    public function addUnit($village, $type, $amount = 0, $owner = null) {
        global $engine;
        if ($owner === null || $owner < 0 || ($owner == $village && ($village < 0 || $village > 100))) {
            $owner = $engine->account->getByVillage($village, 'uid');
            if (!$owner && $village < 0) {
                $owner = abs((int)$village) - 10000;
            }
            if (!$owner) {
                $owner = 0;
            }
        }

        $slot = (int)$type;
        if ($slot > 11) {
            $slot = (($slot - 1) % 10) + 1;
        }
        $slot = max(1, min(11, $slot));

        $sq = query("SELECT * FROM `{$engine->server->prefix}troop_stay` WHERE `wid`=? AND `owner`=?;", [$village, $owner]);
        if ($sq->rowCount() == 0) {
            $tid = $this->createUnit($village, []);
            $this->addStay($village, $owner, $tid);
        } else {
            $stayRow = $sq->fetch();
            $tid = $stayRow['unit'];
            $uExists = query("SELECT `id` FROM `{$engine->server->prefix}units` WHERE `id`=?", [$tid])->fetchColumn();
            if (!$uExists) {
                $tid = $this->createUnit($village, []);
                query("UPDATE `{$engine->server->prefix}troop_stay` SET `unit`=? WHERE `id`=?", [$tid, $stayRow['id']]);
            }
        }
        query("UPDATE `{$engine->server->prefix}units` SET `u" . $slot . "`=`u" . $slot . "`+? WHERE `id`=?;", array($amount, $tid));
    }

    public function setUnit($village, $type, $amount = 0, $owner = null) {
        global $engine;
        if ($owner === null || $owner < 0 || ($owner == $village && ($village < 0 || $village > 100))) {
            $owner = $engine->account->getByVillage($village, 'uid');
            if (!$owner && $village < 0) {
                $owner = abs((int)$village) - 10000;
            }
            if (!$owner) {
                $owner = 0;
            }
        }

        $slot = (int)$type;
        if ($slot > 11) {
            $slot = (($slot - 1) % 10) + 1;
        }
        $slot = max(1, min(11, $slot));

        $sq = query("SELECT * FROM `{$engine->server->prefix}troop_stay` WHERE `wid`=? AND `owner`=?;", array($village, $owner));
        if ($sq->rowCount() == 0) {
            $tid = $this->createUnit($village, []);
            $this->addStay($village, $owner, $tid);
        } else {
            $tid = $sq->fetch()['unit'];
        }
        query("UPDATE `{$engine->server->prefix}units` SET `u" . $slot . "`=? WHERE `id`=?;", array($amount, $tid));
    }

    public function removeUnit($village, $type, $amount = 'all', $owner = null) {
        global $engine;
        if ($owner === null || $owner < 0 || ($owner == $village && ($village < 0 || $village > 100))) {
            $owner = $engine->account->getByVillage($village, 'uid');
            if (!$owner && $village < 0) {
                $owner = abs((int)$village) - 10000;
            }
            if (!$owner) {
                $owner = 0;
            }
        }

        $slot = (int)$type;
        if ($slot > 11) {
            $slot = (($slot - 1) % 10) + 1;
        }
        $slot = max(1, min(11, $slot));

        $stay = query("SELECT * FROM `{$engine->server->prefix}troop_stay` WHERE `wid`=? AND `owner`=?;", array($village, $owner))->fetch();
        $q = query("SELECT * FROM `{$engine->server->prefix}units` WHERE `id`=?;", array($stay['unit']))->rowCount();
        if ($q != 0) {
            $tid = $stay['unit'];
            query("UPDATE `{$engine->server->prefix}units` SET `u" . $slot . "`=`u" . $slot . "`-? WHERE `id`=?;", array($amount, $tid));
        }
    }

    public function calculate_power($data = []) {
        global $engine;

        $attacker = [
            'tribe' => $data['attackerTribe'],
            'unit' => $data['attackerUnits'],
            'research' => $data['attackerResearch'],
        ];
        $defender = [];

        for ($i = 0; $i < count($data['defenderUnits']); $i++) {
            array_push($defender, [
                'tribe' => $data['defenderTribe'][$i],
                'unit' => $data['defenderUnits'][$i],
                'research' => isset($data['defenderResearch'][$i]) ? $data['defenderResearch'][$i] : [],
            ]);
        }

        $battleResult = $engine->battle->calculateBattle(3, $attacker, $defender);
        $modules = [];

        array_push($modules, [
            "name" => "troops/attacker",
            "body" => $battleResult['attacker'],
        ]);
        foreach ($battleResult['defender'] as $k => $brd) {
            array_push($modules, [
                "name" => $k == 0 ? "troops/defender" : "troops/support",
                "body" => $brd,
            ]);
        }
        foreach ($battleResult['sum'] as $brs) {
            array_push($modules, [
                "name" => "troops/tribeSum",
                "body" => $brs,
            ]);
        }

        $r = [
            "attackType" => 0,
            "bounty" => null,
            "capacity" => 500,
            "destId" => 0,
            "destKingdomId" => null,
            "destKingdomTag" => "",
            "destName" => "",
            "destPlayerId" => -1,
            "destPlayerName" => "Robber",
            "destTribeId" => 1,
            "destType" => 0,
            "destX" => null,
            "destY" => null,
            "modules" => $modules,
            "otherKingdomId" => null,
            "ownRole" => "defender",
            "playerId" => 0,
            "sourceId" => 0,
            "sourceKingdomId" => null,
            "sourceKingdomTag" => "",
            "sourceName" => "",
            "sourcePlayerId" => 0,
            "sourcePlayerName" => "attacker",
            "sourceTribeId" => 1,
            "statistics" => $battleResult['data'],
            "stolenGoods" => null,
            "supply" => 0,
            "time" => time(),
            "treasures" => null,
            "tributeBounty" => null,
            "troopId" => -1,
            "victoryPoints" => null,
        ];

        return $r;
    }

    public function realBattle($data) {
        global $engine;

        $pa = $engine->account->getByVillage($data['from']);
        $va = $engine->village->get($data['from'], false);
        $attacker = [
            'wid' => $data['from'],
            'player' => [
                'id' => $pa['uid'],
                'name' => $pa['username'],
            ],
            'village' => [
                'id' => '',
                'name' => '',
                'pop' => '',
            ],
            'tribe' => $pa['tribe'],
            'unit' => $this->getUnit($data['unit'], false)
        ];
        $defender = [];

        $troopsStay = $this->getStay($data['to'], false);
        $pd = $engine->account->getByVillage($data['to']);
        $vd = $engine->village->get($data['to'], false);
        foreach ($troopsStay as $troop) {
            array_push($defender, [
                'wid' => $data['to'],
                'player' => [
                    'id' => $troop['playerId'],
                    'name' => $troop['playerName'],
                ],
                'village' => [
                    'id' => $troop['villageId'],
                    'name' => $troop['villageName'],
                    'pop' => '',
                ],
                'tribe' => $troop['tribeId'],
                'tribeId' => $troop['tribeId'],
                'unit' => $troop['units'],
            ]);
        }
        if ($pa['tutorial'] == 3) {
            array_push($defender, [
                'wid' => '536920065',
                'player' => [
                    'id' => '-1',
                    'name' => 'Robber',
                ],
                'village' => [
                    'id' => '536920065',
                    'name' => 'Robber hideout',
                    'pop' => '',
                ],
                'tribe' => '1',
                'tribeId' => '1',
                'unit' => [1 => 5],
            ]);
        }

        // Hero Cages (item type=119 equipped in bag): capture wild oasis animals peacefully when Hero attacks/raids an oasis alone
        $atkOtherTroops = 0;
        for ($ti = 1; $ti <= 10; $ti++) {
            $atkOtherTroops += max(0, (int)($attacker['unit'][$ti] ?? 0));
        }
        $destMapInfo = $engine->world->getMapDetail($data['to']);
        if (!$vd && !empty($destMapInfo['isOasis']) && !empty($attacker['unit'][11]) && $atkOtherTroops === 0 && !empty($pa['uid'])) {
            $cageItem = query("SELECT `id`, `amount` FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `type`=119 AND `place`=1 AND `amount`>0 LIMIT 1", [$pa['uid']])->fetch(PDO::FETCH_ASSOC);
            if ($cageItem && (int)$cageItem['amount'] > 0) {
                $cagesLeft = (int)$cageItem['amount'];
                $caughtAnimals = array_fill(1, 10, 0);
                $totalCaught = 0;
                $oasisUnits = $troopsStay;
                $changed = true;
                while ($cagesLeft > 0 && $changed) {
                    $changed = false;
                    for ($slot = 1; $slot <= 10 && $cagesLeft > 0; $slot++) {
                        foreach ($oasisUnits as &$ot) {
                            if ((int)$ot['tribeId'] === 4 && (int)($ot['units'][$slot] ?? 0) > 0) {
                                $ot['units'][$slot]--;
                                $caughtAnimals[$slot]++;
                                $totalCaught++;
                                $cagesLeft--;
                                $changed = true;
                                break;
                            }
                        }
                        unset($ot);
                    }
                }
                if ($totalCaught > 0) {
                    // Deduct captured animals from oasis
                    foreach ($oasisUnits as $ot) {
                        $sumRem = 0;
                        $sets = [];
                        $vals = [];
                        for ($slot = 1; $slot <= 10; $slot++) {
                            $cnt = max(0, (int)($ot['units'][$slot] ?? 0));
                            $sumRem += $cnt;
                            $sets[] = "`u{$slot}`=?";
                            $vals[] = $cnt;
                        }
                        if ($sumRem <= 0) {
                            query("DELETE FROM `{$engine->server->prefix}units` WHERE `id`=?", [$ot['troopId']]);
                            query("DELETE FROM `{$engine->server->prefix}troop_stay` WHERE `unit`=?", [$ot['troopId']]);
                        } else {
                            $vals[] = $ot['troopId'];
                            query("UPDATE `{$engine->server->prefix}units` SET " . implode(',', $sets) . " WHERE `id`=?", $vals);
                        }
                    }
                    // Consume cages
                    if ($cagesLeft > 0) {
                        query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=? WHERE `id`=?", [$cagesLeft, $cageItem['id']]);
                    } else {
                        query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$cageItem['id']]);
                    }
                    // Station captured animals at attacker's home village as wild support
                    $caughtUnits = $caughtAnimals;
                    $caughtUnits[11] = 0;
                    $ntid = $this->createUnit($data['to'], $caughtUnits);
                    $this->addStay($data['from'], 0, $ntid);
                    // Send hero back via returning movement (type 9)
                    $dur = max(1, (int)$data['end'] - (int)$data['start']);
                    query(
                        "UPDATE `{$engine->server->prefix}troop_move` SET `from`=?, `to`=?, `type`='9', `start`=?, `end`=? WHERE `id`=?",
                        [$data['to'], $data['from'], time(), time() + $dur, $data['id']]
                    );
                    if (isset($engine->quest)) {
                        $engine->quest->recordProgress((int)$pa['uid'], 'catch_animals', $totalCaught);
                    }
                    $engine->auto->emitCache((int)$pa['uid'], $engine->item->getAll((int)$pa['uid'], true));
                    $engine->auto->emitCache((int)$pa['uid'], $this->getStay($data['from']));
                    $engine->auto->emitCache((int)$pa['uid'], $engine->movement->get($data['from']));
                    return;
                }
            }
        }

        // Gaul Trapper: capture incoming attackers if free traps exist on target village
        $extraReportModules = [];
        $trappedUnits = array_fill(1, 11, 0);
        $totalTrapped = 0;
        if ($vd && $pd && (int)$pd['tribe'] === 3 && (int)$pd['uid'] !== (int)$pa['uid']) {
            $vTrapInfo = query("SELECT `traps`, `traps_used` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$data['to']])->fetch(PDO::FETCH_ASSOC);
            $freeTraps = $vTrapInfo ? max(0, (int)$vTrapInfo['traps'] - (int)$vTrapInfo['traps_used']) : 0;
            if ($freeTraps > 0) {
                for ($ti = 1; $ti <= 11 && $freeTraps > 0; $ti++) {
                    $availU = max(0, (int)($attacker['unit'][$ti] ?? 0));
                    if ($availU > 0) {
                        $capU = min($availU, $freeTraps);
                        $trappedUnits[$ti] = $capU;
                        $attacker['unit'][$ti] -= $capU;
                        $freeTraps -= $capU;
                        $totalTrapped += $capU;
                    }
                }
                if ($totalTrapped > 0) {
                    query("UPDATE `{$engine->server->prefix}village` SET `traps_used`=`traps_used`+? WHERE `wid`=?", [$totalTrapped, $data['to']]);
                }
            }
        }

        $battleResult = $engine->battle->calculateBattle(intval($data['type']), $attacker, $defender);

        // Deduct losses from defender units in DB & track crop supply killed for attacker attp/Hero XP
        $killedDefenderCrop = 0;
        foreach ($troopsStay as $k => $troop) {
            if (isset($battleResult['defender'][$k])) {
                $defLost = $battleResult['defender'][$k]['lostTroops'];
                $dTribe = max(1, (int)($troop['tribeId'] ?? 1));
                for ($u = 1; $u <= 10; $u++) {
                    $lCnt = isset($defLost[$u]) ? (int)$defLost[$u] : 0;
                    if ($lCnt > 0) {
                        $uIdx = $u + (($dTribe - 1) * 10);
                        $killedDefenderCrop += $lCnt * (($uIdx >= 1 && $uIdx <= 50) ? max(1, (int)UnitData::get($uIdx, 'pop')) : 1);
                    }
                }
                if (!empty($defLost[11]) && !empty($troop['playerId'])) {
                    $killedDefenderCrop += 6;
                    query("UPDATE `{$engine->server->prefix}hero` SET `dead`=1, `health`=0, `move`='' WHERE `owner`=?", [(int)$troop['playerId']]);
                }
                $unitRow = query("SELECT * FROM `{$engine->server->prefix}units` WHERE `id`=?", [$troop['troopId']])->fetch(PDO::FETCH_ASSOC);
                if ($unitRow) {
                    $defSurviving = [];
                    $defTotalSurv = 0;
                    for ($u = 1; $u <= 11; $u++) {
                        $cur = intval($unitRow['u' . $u]);
                        $lostU = isset($defLost[$u]) ? intval($defLost[$u]) : 0;
                        $survU = max(0, $cur - $lostU);
                        $defSurviving[$u] = $survU;
                        $defTotalSurv += $survU;
                    }
                    if ($defTotalSurv <= 0) {
                        query("DELETE FROM `{$engine->server->prefix}units` WHERE `id`=?", [$troop['troopId']]);
                        query("DELETE FROM `{$engine->server->prefix}troop_stay` WHERE `unit`=?", [$troop['troopId']]);
                    } else {
                        query("UPDATE `{$engine->server->prefix}units` SET `u1`=?,`u2`=?,`u3`=?,`u4`=?,`u5`=?,`u6`=?,`u7`=?,`u8`=?,`u9`=?,`u10`=?,`u11`=? WHERE `id`=?", [
                            $defSurviving[1], $defSurviving[2], $defSurviving[3], $defSurviving[4], $defSurviving[5],
                            $defSurviving[6], $defSurviving[7], $defSurviving[8], $defSurviving[9], $defSurviving[10], $defSurviving[11],
                            $troop['troopId']
                        ]);
                    }
                }
            }
        }

        // Calculate surviving attacker troops, carry capacity & killed attacker crop for defender defp
        $attackerLost = $battleResult['attacker']['lostTroops'];
        $surviving = [];
        $totalSurviving = 0;
        $totalCarry = 0;
        $killedAttackerCrop = 0;
        for ($i = 1; $i <= 11; $i++) {
            $orig = isset($attacker['unit'][$i]) ? intval($attacker['unit'][$i]) : 0;
            $lost = isset($attackerLost[$i]) ? intval($attackerLost[$i]) : 0;
            $surv = max(0, $orig - $lost);
            $surviving[$i] = $surv;
            $totalSurviving += $surv;
            if ($i <= 10) {
                $unitType = $i + (10 * ($pa['tribe'] - 1));
                $totalCarry += $surv * UnitData::get($unitType, 'cap');
                if ($lost > 0) {
                    $killedAttackerCrop += $lost * max(1, (int)UnitData::get($unitType, 'pop'));
                }
            } elseif ($i == 11 && $orig > 0 && !empty($pa['uid'])) {
                $lossRatio = $battleResult['data']['lossPercentageAttacker'] ?? ($orig > 0 ? ($lost / $orig) : 0);
                $hpLoss = max(1, (int)round($lossRatio * 100));
                $hCur = query("SELECT `health` FROM `{$engine->server->prefix}hero` WHERE `owner`=? LIMIT 1", [$pa['uid']])->fetch(PDO::FETCH_ASSOC);
                $remHp = $hCur ? max(0, (float)$hCur['health'] - $hpLoss) : 0;
                if ($remHp <= 0 || $lost > 0) {
                    $surviving[11] = 0;
                    $totalSurviving = max(0, $totalSurviving - $surv);
                    $killedAttackerCrop += 6;
                    query("UPDATE `{$engine->server->prefix}hero` SET `dead`=1, `health`=0, `move`='', `xp`=`xp`+? WHERE `owner`=?", [$killedDefenderCrop, $pa['uid']]);
                } else {
                    query("UPDATE `{$engine->server->prefix}hero` SET `health`=?, `xp`=`xp`+? WHERE `owner`=?", [$remHp, $killedDefenderCrop, $pa['uid']]);
                }
                $engine->hero->checkLevelUp($pa['uid'], true, $surviving[11] == 0);
            }
        }

        // Update player Attack & Defense ranking points (attp / defp)
        if (!empty($pa['uid']) && (int)$pa['uid'] > 0) {
            if (isset($engine->quest)) {
                $engine->quest->recordProgress((int)$pa['uid'], 'attack', 1);
            }
            if ($killedDefenderCrop > 0) {
                query("UPDATE `{$engine->server->prefix}user` SET `attp`=`attp`+? WHERE `uid`=?", [$killedDefenderCrop, $pa['uid']]);
                if (isset($engine->quest)) {
                    $engine->quest->recordProgress((int)$pa['uid'], 'kill_troops', (int)$killedDefenderCrop);
                }
            }
        }
        if ($killedAttackerCrop > 0 && $pd && !empty($pd['uid']) && (int)$pd['uid'] > 0) {
            query("UPDATE `{$engine->server->prefix}user` SET `defp`=`defp`+? WHERE `uid`=?", [$killedAttackerCrop, $pd['uid']]);
        }

        // Handle trapped units: if attacker won a normal/siege attack, free trapped units; otherwise station them in trapper
        $atkTypeInt = intval($data['type']);
        if ($totalTrapped > 0) {
            if (($atkTypeInt === 3 || $atkTypeInt === 47) && $totalSurviving > 0) {
                // Attacker frees trapped troops (25% of traps destroyed)
                for ($ti = 1; $ti <= 11; $ti++) {
                    $surviving[$ti] += $trappedUnits[$ti];
                    $totalSurviving += $trappedUnits[$ti];
                }
                $brokenTraps = (int)ceil($totalTrapped * 0.25);
                query("UPDATE `{$engine->server->prefix}village` SET `traps_used`=GREATEST(0, `traps_used`-?), `traps`=GREATEST(0, `traps`-?) WHERE `wid`=?", [$totalTrapped, $brokenTraps, $data['to']]);
                $extraReportModules[] = [
                    'name' => 'rescue',
                    'body' => ['ownTroopsFreed' => $totalTrapped, 'ownTroopsSurvived' => $totalTrapped, 'otherTroopsFreed' => 0, 'otherTroopsSurvived' => 0],
                ];
            } else {
                $trapTid = $this->createUnit($data['from'], $trappedUnits);
                $this->addStay($data['to'], -1, $trapTid);
            }
        }

        // Calculate plunder from target village (respecting Crannies & Hidden Treasury) if surviving troops exist
        $bounty = ['1' => 0, '2' => 0, '3' => 0, '4' => 0];
        $stolenTreasures = 0;
        if ($totalSurviving > 0 && $vd) {
            $engine->auto->procRes($data['to']);
            $crannies = query("SELECT `level` FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `type`=23 AND `level`>0", [$data['to']])->fetchAll(PDO::FETCH_ASSOC);
            $crannyProtect = 0;
            foreach ($crannies as $cr) {
                $crannyProtect += (int)(BuildingData::get(23, (int)$cr['level'])['effect'] ?? 0);
            }
            if ($pd && (int)$pd['tribe'] === 3) {
                $crannyProtect *= 2; // Gaul double cranny protection
            }
            if ((int)$pa['tribe'] === 2) {
                $crannyProtect = (int)floor($crannyProtect * 0.8); // Teuton dip bonus
            }
            $htLvl = (int)$engine->building->getTypeLevel($data['to'], 45);
            $htProtect = $htLvl > 0 ? (int)(BuildingData::get(45, $htLvl)['effect'] ?? 0) : 0;
            $protectedEach = $crannyProtect + $htProtect;

            $w = max(0, floatval($engine->village->getVillageField($data['to'], 'wood')) - $protectedEach);
            $c = max(0, floatval($engine->village->getVillageField($data['to'], 'clay')) - $protectedEach);
            $ir = max(0, floatval($engine->village->getVillageField($data['to'], 'iron')) - $protectedEach);
            $cr = max(0, floatval($engine->village->getVillageField($data['to'], 'crop')) - $protectedEach);

            $availTotal = $w + $c + $ir + $cr;
            if ($availTotal > 0 && $totalCarry > 0) {
                if ($availTotal <= $totalCarry) {
                    $stolenW = (int)floor($w);
                    $stolenC = (int)floor($c);
                    $stolenI = (int)floor($ir);
                    $stolenCr = (int)floor($cr);
                } else {
                    $ratio = $totalCarry / $availTotal;
                    $stolenW = (int)floor($w * $ratio);
                    $stolenC = (int)floor($c * $ratio);
                    $stolenI = (int)floor($ir * $ratio);
                    $stolenCr = (int)floor($cr * $ratio);
                }
                query("UPDATE `{$engine->server->prefix}village` SET `wood`=GREATEST(0,`wood`-?), `clay`=GREATEST(0,`clay`-?), `iron`=GREATEST(0,`iron`-?), `crop`=GREATEST(0,`crop`-?) WHERE `wid`=?", [
                    $stolenW, $stolenC, $stolenI, $stolenCr, $data['to']
                ]);
                $bounty = ['1' => $stolenW, '2' => $stolenC, '3' => $stolenI, '4' => $stolenCr];
                $stolenSum = $stolenW + $stolenC + $stolenI + $stolenCr;
                if ($stolenSum > 0 && !empty($pa['uid']) && (int)$pa['uid'] > 0 && isset($engine->quest)) {
                    $engine->quest->recordProgress((int)$pa['uid'], 'steal_res', (int)$stolenSum);
                }
            }

            // Stone Mason's Lodge (type=34) durability factor (1 + 0.1 * level)
            $smLvl = (int)$engine->building->getTypeLevel($data['to'], 34);
            $durability = 1.0 + ($smLvl * 0.10);
            $siegeMult = ($atkTypeInt === 47) ? 1.5 : 1.0;

            // Ram wall destruction (u7 on normal attack 3 or siege 47)
            if (($atkTypeInt === 3 || $atkTypeInt === 47) && !empty($surviving[7]) && intval($surviving[7]) > 0) {
                $wRow = query("SELECT `id`, `type`, `level` FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `type` IN (31,32,33,43) AND `level`>0 LIMIT 1", [$data['to']])->fetch(PDO::FETCH_ASSOC);
                if ($wRow) {
                    $origWall = (int)$wRow['level'];
                    $ramDmg = max(1, (int)round((sqrt((int)$surviving[7]) * 1.4 * $siegeMult) / $durability));
                    $newWall = max(0, $origWall - $ramDmg);
                    query("UPDATE `{$engine->server->prefix}field` SET `level`=?, `rubble`=0 WHERE `id`=?", [$newWall, $wRow['id']]);
                    if ($newWall < $origWall) {
                        $extraReportModules[] = [
                            'name' => 'damage',
                            'body' => [
                                'buildingType' => (int)$wRow['type'],
                                'buildingOriginalLevel' => $origWall,
                                'buildingFinalLevel' => $newWall,
                            ],
                        ];
                    }
                }
            }

            // Catapult building damage (u8 on normal attack 3 or siege 47)
            if (($atkTypeInt === 3 || $atkTypeInt === 47) && !empty($surviving[8]) && intval($surviving[8]) > 0) {
                try {
                    $mData = is_string($data['data'] ?? null) ? (json_decode($data['data'], true) ?: []) : (is_array($data['data'] ?? null) ? $data['data'] : []);
                    $targets = array_values(array_filter([intval($mData['catapultTarget1'] ?? 0), intval($mData['catapultTarget2'] ?? 0)]));
                    if (empty($targets)) {
                        $targets = [99]; // random
                    }
                    $cataPerWave = max(1, (int)floor(intval($surviving[8]) / count($targets)));
                    $dmg = max(1, (int)round((sqrt($cataPerWave) * 1.25 * $siegeMult) / $durability));
                    $popLost = 0;
                    foreach ($targets as $btType) {
                        if ($btType === 99) {
                            $bRow = query("SELECT `id`, `type`, `level`, `location` FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `type`>0 AND `type` NOT IN (23,31,32,33,42,43,45) AND `level`>0 ORDER BY RAND() LIMIT 1", [$data['to']])->fetch(PDO::FETCH_ASSOC);
                        } else {
                            $bRow = query("SELECT `id`, `type`, `level`, `location` FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `type`=? AND `type` NOT IN (23,42,45) AND `level`>0 ORDER BY `level` DESC LIMIT 1", [$data['to'], $btType])->fetch(PDO::FETCH_ASSOC);
                        }
                        if ($bRow) {
                            $origLvl = (int)$bRow['level'];
                            $newLvl = max(0, $origLvl - $dmg);
                            if ($newLvl === 0 && (int)$bRow['location'] > 18) {
                                query("UPDATE `{$engine->server->prefix}field` SET `level`=0, `type`=0 WHERE `id`=?", [$bRow['id']]);
                            } else {
                                query("UPDATE `{$engine->server->prefix}field` SET `level`=? WHERE `id`=?", [$newLvl, $bRow['id']]);
                            }
                            $popLost += ($origLvl - $newLvl) * 2;
                            $extraReportModules[] = [
                                'name' => 'damage',
                                'body' => [
                                    'buildingType' => (int)$bRow['type'],
                                    'buildingOriginalLevel' => $origLvl,
                                    'buildingFinalLevel' => $newLvl,
                                ],
                            ];
                        }
                    }
                    if ($popLost > 0) {
                        query("UPDATE `{$engine->server->prefix}village` SET `pop`=GREATEST(1, `pop`-?) WHERE `wid`=?", [$popLost, $data['to']]);
                    }
                    if ($pd && !empty($pd['uid'])) {
                        $engine->auto->emitCache($pd['uid'], $engine->building->getBuildings($data['to']));
                    }
                } catch (Throwable $e) {}
            }

            // Conquer Village (Senator / Chief / Chieftain u9 on normal attack 3 or siege 47)
            if (($atkTypeInt === 3 || $atkTypeInt === 47) && !empty($surviving[9]) && intval($surviving[9]) > 0) {
                $targetV = query("SELECT `owner`, `capitel`, `acceptance` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$data['to']])->fetch(PDO::FETCH_ASSOC);
                if ($targetV && (int)$targetV['owner'] !== (int)$pa['uid']) {
                    $resPalStanding = (int)$engine->building->getTypeLevel($data['to'], 25) + (int)$engine->building->getTypeLevel($data['to'], 26);
                    if (!empty($targetV['capitel'])) {
                        $extraReportModules[] = ['name' => 'acceptance', 'body' => ['statusCode' => 1, 'originalValue' => 100, 'finalValue' => 100]];
                    } elseif ($resPalStanding > 0) {
                        $extraReportModules[] = ['name' => 'acceptance', 'body' => ['statusCode' => 2, 'originalValue' => (int)round((float)$targetV['acceptance']), 'finalValue' => (int)round((float)$targetV['acceptance'])]];
                    } else {
                        $perAdmin = ((int)$pa['tribe'] === 1) ? rand(20, 30) : rand(20, 25);
                        $drop = intval($surviving[9]) * $perAdmin;
                        $curAcc = isset($targetV['acceptance']) ? (int)round((float)$targetV['acceptance']) : 100;
                        $newAcc = max(0, $curAcc - $drop);
                        if ($newAcc <= 0) {
                            $oldOwner = (int)$targetV['owner'];
                            query("UPDATE `{$engine->server->prefix}village` SET `owner`=?, `acceptance`=100, `expandedfrom`=? WHERE `wid`=?", [(int)$pa['uid'], $data['from'], $data['to']]);
                            // Consume 1 administrator on conquest
                            $surviving[9] = max(0, $surviving[9] - 1);
                            $totalSurviving = max(0, $totalSurviving - 1);
                            // Remove tribe-specific buildings (walls)
                            query("UPDATE `{$engine->server->prefix}field` SET `level`=0, `type`=0 WHERE `wid`=? AND `type` IN (31,32,33,35,36,41)", [$data['to']]);
                            if (method_exists($engine->world, 'invalidateWorldGridCache')) {
                                $engine->world->invalidateWorldGridCache();
                            }
                            $engine->auto->emitCache((int)$pa['uid'], [
                                'name' => 'Collection:Village:own',
                                'data' => ['cache' => $engine->village->getAll((int)$pa['uid']), 'operation' => 1]
                            ]);
                            if ($oldOwner > 0) {
                                $engine->auto->emitCache($oldOwner, [
                                    'name' => 'Collection:Village:own',
                                    'data' => ['cache' => $engine->village->getAll($oldOwner), 'operation' => 1]
                                ]);
                            }
                            $engine->auto->emitEvent(['name' => 'mapChanged', 'data' => (string)$data['to']]);
                            $engine->auto->emitEvent(['name' => 'invalidateCache', 'data' => "MapDetails:{$data['to']}"]);
                        } else {
                            query("UPDATE `{$engine->server->prefix}village` SET `acceptance`=? WHERE `wid`=?", [$newAcc, $data['to']]);
                        }
                        $extraReportModules[] = [
                            'name' => 'acceptance',
                            'body' => ['statusCode' => 0, 'originalValue' => $curAcc, 'finalValue' => $newAcc],
                        ];
                    }
                }
            }

            // Steal treasures (type=120) from defeated player when Hero accompanies normal/siege attack
            if (($atkTypeInt === 3 || $atkTypeInt === 47) && !empty($surviving[11]) && $pd && !empty($pd['uid']) && (int)$pd['uid'] !== (int)$pa['uid']) {
                try {
                    $tItem = query("SELECT `id`, `amount` FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `type`='120' AND `amount`>0 LIMIT 1", [(int)$pd['uid']])->fetch(PDO::FETCH_ASSOC);
                    if ($tItem) {
                        $steal = min((int)$tItem['amount'], max(1, (int)ceil((int)$tItem['amount'] * 0.33)));
                        if ($steal > 0) {
                            if ((int)$tItem['amount'] > $steal) {
                                query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`-? WHERE `id`=?", [$steal, $tItem['id']]);
                            } else {
                                query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$tItem['id']]);
                            }
                            $engine->item->add((int)$pa['uid'], 120, $steal);
                            $stolenTreasures = $steal;
                        }
                    }
                } catch (Throwable $e) {}
            }
        }

        $source = [
            'troopId' => $data['unit'],
            'tribeId' => $pa['tribe'],
            'playerId' => $pa['uid'],
            'playerName' => $pa['username'],
            'villageId' => $va['villageId'],
            'villageName' => $va['name'],
        ];
        $targetXy = $vd ? [$vd['coordinates']['x'], $vd['coordinates']['y']] : $engine->world->id2xy($data['to']);
        $target = [
            'tribeId' => $pd ? $pd['tribe'] : 4,
            'playerId' => $pd ? $pd['uid'] : 0,
            'playerName' => $pd ? $pd['username'] : 'Doğa',
            'villageId' => $vd ? $vd['villageId'] : $data['to'],
            'villageName' => $vd ? $vd['name'] : ('Vaha (' . $targetXy[0] . '|' . $targetXy[1] . ')'),
            'coordinates' => [
                'x' => $targetXy[0],
                'y' => $targetXy[1],
            ],
        ];
        $detail = [
            'attackType' => intval($data['type']),
            'capacity' => $totalCarry,
            'bounty' => [
                'wood' => $bounty['1'],
                'clay' => $bounty['2'],
                'iron' => $bounty['3'],
                'crop' => $bounty['4'],
            ],
            'treasures' => $stolenTreasures > 0 ? $stolenTreasures : null,
            'final' => $battleResult['final'],
            'extraModules' => $extraReportModules,
        ];
        $modules = ['attacker' => [], 'defender' => [], 'support' => [], 'sum' => []];

        $modules['attacker'] = [
            "name" => "troops/attacker",
            "body" => $battleResult['attacker'],
        ];
        foreach ($battleResult['defender'] as $k => $brd) {
            if ($k == 0) {
                $modules['defender'] = [
                    "name" => "troops/defender",
                    "body" => $brd,
                ];
            } else {
                array_push($modules['support'], [
                    "name" => "troops/support",
                    "body" => $brd,
                ]);
            }
        }
        foreach ($battleResult['sum'] as $brs) {
            array_push($modules['sum'], [
                "name" => "troops/tribeSum",
                "body" => $brs,
            ]);
        }

        // Apply movement return or deletion
        $duration = $data['end'] - $data['start'];
        if ($totalSurviving <= 0) {
            query("DELETE FROM `{$engine->server->prefix}units` WHERE `id`=?", [$data['unit']]);
            query("DELETE FROM `{$engine->server->prefix}troop_move` WHERE `id`=?", [$data['id']]);
        } else {
            query("UPDATE `{$engine->server->prefix}units` SET `u1`=?,`u2`=?,`u3`=?,`u4`=?,`u5`=?,`u6`=?,`u7`=?,`u8`=?,`u9`=?,`u10`=?,`u11`=? WHERE `id`=?", [
                $surviving[1], $surviving[2], $surviving[3], $surviving[4], $surviving[5],
                $surviving[6], $surviving[7], $surviving[8], $surviving[9], $surviving[10], $surviving[11],
                $data['unit']
            ]);
            query("UPDATE `{$engine->server->prefix}troop_move` SET `from`=?,`to`=?,`start`=?,`end`=?,`type`=9,`data`=? WHERE `id`=?", [
                $data['to'], $data['from'], time(), time() + $duration, json_encode($bounty), $data['id']
            ]);
        }

        if (!empty($pa['uid']) && (int)$pa['uid'] > 0) {
            $id = $engine->report->add(4, $pa['uid'], $source, $target, $detail, $modules);
            if (!empty($pd['uid']) && is_numeric($pd['uid']) && $pd['uid'] > 0 && (int)$pd['uid'] !== (int)$pa['uid']) {
                $defRepId = $engine->report->add(4, $pd['uid'], $source, $target, $detail, $modules);
            } else {
                $defRepId = $id;
            }
            // Attacker
            if (!empty($pa['uid']) && is_numeric($pa['uid'])) {
                if ($detail['final']['attacker']['loss'] == $detail['final']['attacker']['sum']) {
                    $engine->notification->add($pa['uid'], 1, $id, 'movement_attack_medium_flat_negative');
                } elseif ($detail['final']['attacker']['loss'] == 0) {
                    $engine->notification->add($pa['uid'], 1, $id, 'movement_attack_medium_flat_positive');
                } else {
                    $engine->notification->add($pa['uid'], 1, $id, 'movement_attack_medium_flat_uncertain');
                }
            }
            // Defender
            if (!empty($pd['uid']) && is_numeric($pd['uid']) && $pd['uid'] > 0 && (int)$pd['uid'] !== (int)$pa['uid']) {
                if ($detail['final']['defender']['loss'] == $detail['final']['defender']['sum']) {
                    $engine->notification->add($pd['uid'], 1, $defRepId, 'movement_defender_medium_flat_negative');
                } elseif ($detail['final']['defender']['sum'] == 0) {
                    $engine->notification->add($pd['uid'], 1, $defRepId, 'movement_defender_medium_flat_neutral');
                } elseif ($detail['final']['defender']['loss'] == 0) {
                    $engine->notification->add($pd['uid'], 1, $defRepId, 'movement_defender_medium_flat_positive');
                } else {
                    $engine->notification->add($pd['uid'], 1, $defRepId, 'movement_defender_medium_flat_uncertain');
                }
            }
        }

        if ($pa['tutorial'] == 3) {
            $engine->account->edit('tutorial', 4, $pa['uid']);
            $engine->auto->emitCache($pa['uid'], $engine->quest->get($pa['uid']));
        }
    }

}
