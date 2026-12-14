<?php

class Movement {
    /*
      Troops.MOVEMENT_TYPE_ATTACK = 3;
      Troops.MOVEMENT_TYPE_RAID = 4;
      Troops.MOVEMENT_TYPE_SUPPORT = 5;
      Troops.MOVEMENT_TYPE_SPY = 6;
      Troops.MOVEMENT_TYPE_TRANSPORT = 7;
      Troops.MOVEMENT_TYPE_RETURN = 9;
      Troops.MOVEMENT_TYPE_SETTLE = 10;
      Troops.MOVEMENT_TYPE_TRIBUTE_COLLECT = 12;
      Troops.MOVEMENT_TYPE_ADVENTURE = 20;
      Troops.MOVEMENT_TYPE_RETURN_ADVENTURE = 27;
      Troops.MOVEMENT_TYPE_TRANSPORT_RETURN = 33;
      Troops.MOVEMENT_TYPE_REGENERATION = 36;
      Troops.MOVEMENT_TYPE_SIEGE = 47;
      Troops.MOVEMENT_TYPE_TREASURE_RESOURCES = 50;

      Troops.TYPE_RAM = 7;
      Troops.TYPE_CATAPULT = 8;
      Troops.TYPE_LEADER = 9;
      Troops.TYPE_SETTLER = 10;
      Troops.TYPE_HERO = 11;

      Troops.TYPE_TRAPS = 79;

      Troops.SECOND_TARGET_CATAPULTS = 20;
     */

    public function get($wid = null) {
        global $engine;

        $r = array();
        $v = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `wid`=?;", array($wid))->fetch(PDO::FETCH_ASSOC);
        $moves = query("SELECT * FROM `" . $engine->server->prefix . "troop_move` WHERE (`from`=? AND `owner`=?) OR `to`=?;", array($wid, $v['owner'], $wid))->fetchAll(PDO::FETCH_ASSOC);
        $owner = $engine->account->getByVillage($wid);

        foreach ($moves as $move) {
            $u = query("SELECT * FROM `" . $engine->server->prefix . "units` WHERE `id`=?;", array($move['unit']))->fetch(PDO::FETCH_ASSOC);
            $v = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `wid`=?;", array($u['wid']))->fetch(PDO::FETCH_ASSOC);
            $vt = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `wid`=?;", array($move['to']))->fetch(PDO::FETCH_ASSOC);
            $p = $engine->account->getById($move['owner']);
            if (!$p && ((int)$move['owner'] === -1 || (int)$move['owner'] === 2)) {
                $p = ['uid' => '-1', 'username' => 'Haydut', 'tribe' => '1'];
            }
            $pt = $engine->account->getByVillage($move['to']);
            if (!$pt || !is_array($pt)) {
                $pt = ['uid' => '-1', 'username' => ((int)$move['to'] === 536887296 ? 'Haydut' : '')];
            }
            if (!$p || !is_array($p)) {
                $p = ['uid' => '-1', 'username' => 'Haydut', 'tribe' => '1'];
            }
            $w = $engine->world->getMapDetail($u['wid']);

            /* if ($w['isOasis'] == true) {
              $vid = $u['wid'];
              $vname = "Oasis (" . $engine->world->id2xy($vid)[0] . "|" . $engine->world->id2xy($vid)[1] . ")";
              } else {
              $vid = $v['wid'];
              $vname = $v['vname'];
              }
             */

            $supply = 0;
            for ($i = 1; $i <= 10; $i++) {
                $supply += $u['u' . $i] * UnitData::get($i + (($p['tribe'] - 1) * 10), 'pop');
            }
            $status = "transit";
            $rn = array(
                "name" => "Troops:" . $u['id'],
                "data" => array(
                    "troopId" => $u['id'],
                    "tribeId" => $p['tribe'],
                    "capacity" => 715,
                    "filter" => "",
                    "playerId" => $p['uid'],
                    "playerIdLocation" => $pt['uid'],
                    "playerName" => $p['username'],
                    "playerNameLocation" => $pt['username'],
                    "villageId" => $move['from'],
                    "villageIdLocation" => $move['to'],
                    "villageIdSupply" => $move['from'],
                    "villageName" => "",
                    "villageNameLocation" => "",
                    "status" => $status,
                    "supplyTroops" => $supply,
                    "units" => array(
                        1 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u1'],
                        2 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u2'],
                        3 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u3'],
                        4 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u4'],
                        5 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u5'],
                        6 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u6'],
                        7 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u7'],
                        8 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u8'],
                        9 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u9'],
                        10 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u10'],
                        11 => ($owner['uid'] != $move['owner']) ? '-1' : $u['u11'],
                    ),
                    "movement" => array(
                        "troopId" => $u['id'],
                        "villageIdStart" => $move['from'],
                        "villageIdTarget" => $move['to'],
                        "playerIdTarget" => $pt['uid'],
                        "kingdomIdTarget" => "-1",
                        "coordinateID" => 0,
                        "timeStart" => $move['start'],
                        "timeFinish" => $move['end'],
                        "movementType" => $move['type'],
                        "resources" => array(
                            1 => 0,
                            2 => 0,
                            3 => 0,
                            4 => 0,
                        ),
                        "treasures" => "0",
                        "spyTarget" => ($move['spy'] == 'resource') ? '2' : '1',
                        "catapultTarget1" => '',
                        "catapultTarget2" => '',
                        "merchants" => "0",
                    )
                )
            );
            if ($move['type'] != 6) {
                unset($rn['data']['movement']['spyTarget']);
            }
            if ($move['type'] == 7 || $move['type'] == 33) {
                $res = json_decode($move['data'], true);

                $rn['data']['movement'] = [
                    "troopId" => $u['id'],
                    "villageIdStart" => $move['from'],
                    "villageIdTarget" => $move['to'],
                    "playerIdTarget" => $pt['uid'],
                    "coordinateID" => 0,
                    "timeStart" => $move['start'],
                    "timeFinish" => $move['end'],
                    "movementType" => $move['type'],
                    "resources" => [
                        "1" => $res[0],
                        "2" => $res[1],
                        "3" => $res[2],
                        "4" => $res[3]
                    ],
                    "treasures" => $res[4],
                    "spyTarget" => "0",
                    "catapultTarget1" => "0",
                    "catapultTarget2" => "0",
                    "merchants" => "1",
                    "recurrences" => "1",
                    "recurrencesTotal" => "1"
                ];
            }
            array_push($r, $rn);
        }
        return array(
            "name" => "Collection:Troops:moving:" . $wid,
            "data" => array(
                'cache' => $r,
                'operation' => 1,
            )
        );
    }

    public function robber_start($from = '536887296', $to = null, $units = [], $tutorial = false, $time = false) {
        global $engine;

        ##################  Check Arguments  ######################
        if (is_numeric($tutorial)) {
            $time = $tutorial;
            $tutorial = false;
        }
        if (is_numeric($units)) {
            $time = $units;
            $units = [];
        }
        if (is_array($to)) {
            $units = $to;
            $to = null;
        }
        if (is_bool($to)) {
            $tutorial = $to;
            $to = null;
        }
        if (is_array($from)) {
            $units = $from;
            $from = '536887296';
        }
        if (is_bool($from)) {
            $tutorial = $from;
            $from = '536887296';
        }

        ($to === null) ? $to = $_COOKIE['village'] : '';
        ###########################################################

        $tid = $engine->unit->createUnit('536887296', $units);
        $dist = $engine->world->getDistance($from, $to);
        $start = time();
        $end = $start + (($time) ? $time : ($dist / (0.5 * $engine->server->speed_unit) * 3600));

        if ($tutorial) {
            $p = $engine->account->getByVillage($to);
            $end = $start + $time;
            $engine->account->edit('tutorial', 11, $p['uid']);
        }

        $params = [$from, '-1', $to, '3', '', '', $start, $end, $tid, json_encode(['robber' => true, 'tutorial' => $tutorial])];
        query("INSERT INTO `" . $engine->server->prefix . "troop_move` (`from`,`owner`,`to`,`type`,`spy`,`redeployHero`,`start`,`end`,`unit`,`data`) VALUES (?,?,?,?,?,?,?,?,?,?);", $params);
        $uid = $engine->account->getByVillage($to, 'uid');
        if (!empty($uid)) {
            $engine->auto->emitCache($uid, $this->get($to));
        }
    }

    public function send($from, $to, $type, $spy, $rdhero, $unit, $extraData = []) {
        global $engine;

        $p = $engine->account->getByVillage($from);
        if (!$p && $from < 0) {
            $p = $engine->account->getById(abs((int)$from) - 10000);
        }

        // Enforce Beginner Protection, Vacation Mode & Ban on PvP hostile movements
        if (in_array((int)$type, [3, 4, 6, 47], true) && (int)$to !== 20 && (int)$to !== 536887296) {
            $nowTs = time();
            if (!empty($p['vacationState']) && (int)$p['vacationState'] === 2 && ((int)($p['vacationStateEnd'] ?? 0) === 0 || (int)$p['vacationStateEnd'] > $nowTs)) {
                return false;
            }
            $destV = query("SELECT `owner` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$to])->fetch(PDO::FETCH_ASSOC);
            if ($destV) {
                $destOwner = (int)$destV['owner'];
                $srcOwner = (int)($p['uid'] ?? 0);
                if ($destOwner > 4 && $destOwner !== $srcOwner) {
                    $destUser = query("SELECT `protection`, `locked`, `vacationState`, `vacationStateEnd` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$destOwner])->fetch(PDO::FETCH_ASSOC);
                    if ($destUser) {
                        if (!empty($destUser['locked'])) {
                            return false;
                        }
                        if ((int)($destUser['vacationState'] ?? 0) === 2 && ((int)($destUser['vacationStateEnd'] ?? 0) === 0 || (int)$destUser['vacationStateEnd'] > $nowTs)) {
                            return false;
                        }
                        if ((int)($destUser['protection'] ?? 0) > $nowTs) {
                            return false;
                        }
                    }
                    // If an active real player under Beginner Protection initiates a PvP attack, lift their own Beginner Protection
                    if ($srcOwner > 4 && empty($p['is_bot']) && !empty($p['protection']) && (int)$p['protection'] > $nowTs) {
                        query("UPDATE `{$engine->server->prefix}user` SET `protection`='0' WHERE `uid`=?", [$srcOwner]);
                        try {
                            $engine->notification->deleteByType($srcOwner, 73);
                            $engine->auto->emitCache($srcOwner, $engine->account->getAjax($srcOwner));
                        } catch (Throwable $e) {}
                    }
                }
            }
        }

        $dist = ($type == 20) ? 0 : $engine->world->getDistance($from, $to);

        // Sanitize & cap requested units against stationary home units
        $homeStay = query("SELECT u.* FROM `{$engine->server->prefix}troop_stay` s INNER JOIN `{$engine->server->prefix}units` u ON s.`unit`=u.`id` WHERE s.`wid`=? AND u.`wid`=? LIMIT 1", [$from, $from])->fetch(PDO::FETCH_ASSOC);
        $totalSend = 0;
        $speeds = array();
        $tribe = max(1, (int)($p['tribe'] ?? 1));
        for ($i = 1; $i <= 11; $i++) {
            $req = isset($unit[$i]) ? max(0, (int)$unit[$i]) : 0;
            if ($type != 20 && $homeStay) {
                $avail = max(0, (int)($homeStay['u' . $i] ?? 0));
                $req = min($req, $avail);
            }
            $unit[$i] = $req;
            $totalSend += $req;
            if ($i <= 10 && $req > 0) {
                array_push($speeds, UnitData::get(($tribe - 1) * 10 + $i, 'speed') * $engine->server->speed_unit);
            }
        }
        if ($totalSend <= 0 && $type != 20) {
            return false;
        }
        if (in_array((int)$type, [3, 4, 47], true) && (int)$to > 0) {
            $isWwTarget = ((int)$engine->building->getTypeLevel($to, 40) > 0);
            if ($isWwTarget && $totalSend < 50) {
                return false;
            }
        }
        if (!empty($unit[11])) {
            $heroRow = !empty($p['uid']) ? query("SELECT `speed` FROM `{$engine->server->prefix}hero` WHERE `owner`=? LIMIT 1", [$p['uid']])->fetch(PDO::FETCH_ASSOC) : null;
            $baseHeroSpd = ($heroRow && (int)$heroRow['speed'] > 0) ? (int)$heroRow['speed'] : 7;
            array_push($speeds, $baseHeroSpd * $engine->server->speed_unit);
        }

        // Decrease troops from village
        for ($i = 1; $i <= 11; $i++) {
            if ($unit[$i] > 0) {
                $engine->unit->removeUnit($from, (string)$i, $unit[$i]);
            }
        }
        if (!empty($unit[11]) && !empty($p['uid']) && $type != 20) {
            query("UPDATE `{$engine->server->prefix}hero` SET `move`=? WHERE `owner`=?", [(string)$type, $p['uid']]);
        }
        $tid = $engine->unit->createUnit($from, $unit);

        // Set time (including Tournament Square bonus beyond 20 tiles)
        if ($type == 20) {
            $start = time();
            $duration = (!empty($to) && is_numeric($to)) ? (int)$to : (isset($engine->hero->adv_short[0]) ? rand($engine->hero->adv_short[0], $engine->hero->adv_short[1]) : 15);
            $end = $start + $duration;
            $to = 20;
        } else {
            $start = time();
            $minSpeed = !empty($speeds) ? min($speeds) : (7 * $engine->server->speed_unit);
            if ($minSpeed <= 0) {
                $minSpeed = 7 * $engine->server->speed_unit;
            }
            if ($dist <= 20) {
                $travelHours = $dist / $minSpeed;
            } else {
                $tsLvl = (int)$engine->building->getTypeLevel($from, 14);
                $tsEffect = $tsLvl > 0 ? (float)(BuildingData::get(14, $tsLvl)['effect'] ?? ($tsLvl * 20)) : 0.0;
                $boostedSpeed = $minSpeed * (1.0 + ($tsEffect / 100.0));
                $travelHours = (20.0 / $minSpeed) + (($dist - 20.0) / $boostedSpeed);
            }
            if ($type == 47) {
                // Siege travels slower (+100% travel time / half speed)
                $travelHours *= 2.0;
            }
            $end = $start + max(1, (int)round($travelHours * 3600));
        }

        // Edit time for tutorial quest
        if (!empty($p['tutorial']) && $p['tutorial'] == 2) {
            $to = 536887296;
            $engine->account->edit('tutorial', 3, $p['uid']);
            $engine->auto->emitCache($p['uid'], $engine->quest->get('', $p['uid']));
            $end = $start + 5;
        } elseif (!empty($p['tutorial']) && $p['tutorial'] == 23) {
            $rbTut = query("SELECT `id` FROM `{$engine->server->prefix}robber` WHERE `owner`=? AND `wid`=? LIMIT 1", [$p['uid'], $to])->fetch(PDO::FETCH_ASSOC);
            if ($rbTut) {
                $engine->account->edit('tutorial', 24, $p['uid']);
                $engine->auto->emitCache($p['uid'], $engine->quest->get('', $p['uid']));
                $engine->auto->emitCache($p['uid'], $engine->quest->giver($p['uid']));
                $end = $start + 10;
            }
        }

        // Create new movement
        $ownerUid = !empty($p['uid']) ? $p['uid'] : ($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
        $dataJson = !empty($extraData) ? json_encode($extraData) : '';
        $params = [$from, $ownerUid, $to, $type, $spy, $rdhero ? 1 : 0, $start, $end, $tid, $dataJson];
        query("INSERT INTO `" . $engine->server->prefix . "troop_move` (`from`,`owner`,`to`,`type`,`spy`,`redeployHero`,`start`,`end`,`unit`,`data`) VALUES (?,?,?,?,?,?,?,?,?,?);", $params);

        if (!empty($ownerUid)) {
            $engine->auto->emitEvent($ownerUid, array(
                "name" => "flashNotification",
                "data" => "32",
            ));
        }
        if ($type != 10 && $type != 20) {
            $pt = $engine->account->getByVillage($to, 'uid');
            if (!empty($pt) && is_numeric($pt) && (int)$pt > 10) {
                $ptu = $engine->account->getByVillage($to, 'username');
                $vTargetName = $engine->village->getVillageField($to, 'vname');
                $targetLabel = !empty($vTargetName) ? $vTargetName : (!empty($ptu) ? $ptu : '');
                $engine->auto->emitCache($pt, $this->get($to));
                if (($type == 3 || $type == 4 || $type == 47) && $targetLabel !== '') {
                    $engine->auto->emitEvent($pt, array(
                        "name" => "flashNotification",
                        "data" => [
                            "notificationId" => "58",
                            "option" => $targetLabel
                        ],
                    ));
                }
            }
        }
    }

    public function abort($troopId) {
        global $engine;

        $move = query("SELECT * FROM `" . $engine->server->prefix . "troop_move` WHERE `unit`=?", array($troopId))->fetch(PDO::FETCH_ASSOC);

        $start = time();
        $end = (time() * 2 - $move['start']) + (60 / $engine->server->speed_unit);

        query("UPDATE `" . $engine->server->prefix . "troop_move` SET `from`=?, `to`=?,`type`='9',`start`=?,`end`=? WHERE `unit`=?", array($move['to'], $move['from'], $start, $end, $troopId));

        // Send Data to target
        $pt = $engine->account->getByVillage($move['to'], 'uid');
        if (!empty($pt)) {
            $engine->auto->emitCache($pt, $this->get($move['to']));
        }

        // Send Data Back
        return $move['from'];
    }

    public function reinforcement($data) {
        global $engine;

        // Prepare data
        $p = $engine->account->getByVillage($data['from'], 'uid');
        $pt = $engine->account->getByVillage($data['to'], 'uid');
        $unit = query("SELECT * FROM `{$engine->server->prefix}units` WHERE `id`=?", array($data['unit']))->fetch();

        // Add troops to village
        $heroOwnerUid = $engine->account->getByVillage($unit['wid'], 'uid') ?: $pt;
        $isRedeploy = ($data['type'] == 5 && !empty($data['redeployHero']) && (int)$heroOwnerUid === (int)$pt);
        $targetHomeWid = $isRedeploy ? $data['to'] : $unit['wid'];
        for ($i = 1; $i <= 11; $i++) {
            if (!empty($unit['u' . $i])) {
                $engine->unit->addUnit($data['to'], $i, $unit['u' . $i], ($data['to'] == $targetHomeWid) ? null : $targetHomeWid);
            }
            if ($i == 11 && !empty($unit['u11']) && $heroOwnerUid) {
                if ($isRedeploy) {
                    query("UPDATE `{$engine->server->prefix}hero` SET `village`=?, `move`='' WHERE `owner`=?;", [$data['to'], $heroOwnerUid]);
                } elseif ($data['type'] == 5 && $data['to'] != $unit['wid']) {
                    query("UPDATE `{$engine->server->prefix}hero` SET `move`='5' WHERE `owner`=?;", [$heroOwnerUid]);
                } else {
                    query("UPDATE `{$engine->server->prefix}hero` SET `move`='' WHERE `owner`=?;", [$heroOwnerUid]);
                }
                $engine->auto->emitCache($heroOwnerUid, $engine->hero->get($heroOwnerUid));
                $engine->auto->emitCache($heroOwnerUid, $engine->quest->get('', $heroOwnerUid));
                $engine->auto->emitCache($heroOwnerUid, $engine->quest->giver($heroOwnerUid));
            }
        }
        // If have resource
        $res = json_decode($data['data'], true);
        if ($res) {
            $engine->auto->procRes($data['to']);
            query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`+?,`clay`=`clay`+?,`iron`=`iron`+?,`crop`=`crop`+? WHERE `wid`=?", array($res[1], $res[2], $res[3], $res[4], $data['to']));
            $engine->auto->emitCache($pt, $engine->village->get($data['to']));
        }

        // Remove movement
        query("DELETE FROM `{$engine->server->prefix}units` WHERE `id`=?", array($data['unit']));
        query("DELETE FROM `{$engine->server->prefix}troop_move` WHERE `id`=?", array($data['id']));

        // Check if returning troops complete tutorial Quest 302
        if ($data['type'] == 9 && $pt != null) {
            $ptTut = (int)$engine->account->getById($pt, 'tutorial');
            if ($ptTut == 24) {
                $engine->account->edit('tutorial', 25, $pt);
                $engine->auto->emitCache($pt, $engine->quest->get('', $pt));
                $engine->auto->emitCache($pt, $engine->quest->giver($pt));
            }
        }

        // Send Data Back
        if ($p != null) {
            $engine->auto->emitCache($p, $this->get($data['from']));
            if ((int)$data['type'] === 5 && isset($engine->quest)) {
                $engine->quest->recordProgress((int)$p, 'reinforce', 1);
            }
        }
        if ($pt != null) {
            $engine->auto->emitCache($pt, $this->get($data['to']));
            $engine->auto->emitCache($pt, $engine->unit->getStay($data['to']));
        }

        // Send notifications
        if ($data['type'] != 9) {
            if ($p != null) {
                $engine->auto->emitEvent($p, array(
                    "name" => "flashNotification",
                    "data" => "37",
                ));
            }
            if ($pt != null) {
                $engine->auto->emitEvent($pt, array(
                    "name" => "flashNotification",
                    "data" => "8",
                ));
            }
        } else {
            if ($pt != null) {
                $engine->auto->emitEvent($pt, array(
                    "name" => "flashNotification",
                    "data" => "36",
                ));
            }
        }
    }

    public function attack($data) {
        global $engine;

        $data['data'] = json_decode($data['data'] ?? '', true);
        if ($data['owner'] == "-1" && !empty($data['data']['tutorial'])) {
            $uid = $engine->account->getByVillage($data['to'], 'uid');
            $engine->account->edit('tutorial', 12, $uid);
            $engine->auto->emitCache($uid, $engine->quest->get('', $uid));
            query("DELETE FROM `" . $engine->server->prefix . "units` WHERE `id`=?", array($data['unit']));
            query("DELETE FROM `" . $engine->server->prefix . "troop_move` WHERE `id`=?", array($data['id']));
        } else {
            $paCheck = $engine->account->getByVillage($data['from']);
            $rbTarget = ($paCheck && !empty($paCheck['uid']))
                ? query("SELECT * FROM `" . $engine->server->prefix . "robber` WHERE `owner`=? AND `wid`=? LIMIT 1", [$paCheck['uid'], $data['to']])->fetch(PDO::FETCH_ASSOC)
                : false;
            if ($rbTarget) {
                $duration = ((int)$paCheck['tutorial'] == 24) ? 10 : max(10, $data['end'] - $data['start']);
                $attUnits = query("SELECT * FROM `" . $engine->server->prefix . "units` WHERE `id`=? LIMIT 1", [$data['unit']])->fetch(PDO::FETCH_ASSOC);
                $attTribe = (int)($paCheck['tribe'] ?? 1);
                $carryCap = 0;
                if ($attUnits) {
                    for ($ui = 1; $ui <= 10; $ui++) {
                        $cnt = (int)($attUnits['u' . $ui] ?? 0);
                        if ($cnt > 0) {
                            $uCap = (int)UnitData::get($ui + (($attTribe - 1) * 10), 'cap');
                            $carryCap += $cnt * ($uCap > 0 ? $uCap : 40);
                        }
                    }
                }
                if ($carryCap <= 0) $carryCap = 400;

                $rbW = (int)($rbTarget['wood'] ?? 200);
                $rbC = (int)($rbTarget['clay'] ?? 200);
                $rbI = (int)($rbTarget['iron'] ?? 200);
                $rbF = (int)($rbTarget['crop'] ?? 200);
                $totalRbRes = $rbW + $rbC + $rbI + $rbF;
                if ($totalRbRes > 0 && $totalRbRes > $carryCap) {
                    $ratio = $carryCap / $totalRbRes;
                    $takeW = (int)floor($rbW * $ratio);
                    $takeC = (int)floor($rbC * $ratio);
                    $takeI = (int)floor($rbI * $ratio);
                    $takeF = (int)floor($rbF * $ratio);
                } else {
                    $takeW = $rbW; $takeC = $rbC; $takeI = $rbI; $takeF = $rbF;
                }
                $lootRes = [1 => $takeW, 2 => $takeC, 3 => $takeI, 4 => $takeF];
                $remW = max(0, $rbW - $takeW);
                $remC = max(0, $rbC - $takeC);
                $remI = max(0, $rbI - $takeI);
                $remF = max(0, $rbF - $takeF);

                $treasureAmt = max(0, (int)($rbTarget['treasure'] ?? 2));
                $takeTreasure = ($treasureAmt > 1) ? 1 : (($remW + $remC + $remI + $remF > 0) ? 0 : $treasureAmt);
                $remTreasure = max(0, $treasureAmt - $takeTreasure);
                if ($takeTreasure > 0) {
                    $engine->item->add($paCheck['uid'], 120, $takeTreasure);
                }
                if ($remW + $remC + $remI + $remF + $remTreasure <= 0) {
                    query("DELETE FROM `" . $engine->server->prefix . "robber` WHERE `id`=?", [$rbTarget['id']]);
                } else {
                    query("UPDATE `" . $engine->server->prefix . "robber` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `treasure`=? WHERE `id`=?", [
                        $remW, $remC, $remI, $remF, $remTreasure, $rbTarget['id']
                    ]);
                }
                query("UPDATE `" . $engine->server->prefix . "troop_move` SET `from`=?,`to`=?,`start`=?,`end`=?,`type`=?,`data`=? WHERE `id`=?", array($data['to'], $data['from'], time(), time() + $duration, 9, json_encode($lootRes), $data['id']));
                $engine->auto->emitCache($paCheck['uid'], $engine->item->getAll($paCheck['uid'], true));
                $engine->auto->emitCache($paCheck['uid'], $this->get($data['from']));
                $engine->auto->emitEvent([
                    "name" => "invalidateCache",
                    "data" => "MapDetails:" . $data['to'],
                ]);
                $engine->auto->emitEvent([
                    "name" => "mapChanged",
                    "data" => (string)$data['to'],
                ]);
                return;
            }
            $duration = $data['end'] - $data['start'];
            query("UPDATE `" . $engine->server->prefix . "troop_move` SET `from`=?,`to`=?,`start`=?,`end`=?,`type`=?  WHERE `id`=?", array($data['to'], $data['from'], time(), time() + $duration, 9, $data['id']));
        }
        // Calcurate Battle Result
        $t = $engine->account->getByVillage($data['from'], 'tutorial'); //Get tutorial status
        $engine->unit->realBattle($data);

        if ($t == 3) {
            //Send troop back
            $p = $engine->account->getByVillage($data['from'], 'uid');
            $engine->auto->emitCache($p, $this->get($data['from']));
            $engine->auto->emitCache($p, $engine->village->get($data['from']));

            $engine->auto->emitEvent([
                "name" => "invalidateCache",
                "data" => "MapDetails:536887296",
            ]);
            $engine->auto->emitEvent([
                "name" => "mapChanged",
                "data" => "536887296",
            ]);
        } else {
            // Send Data Back
            $p = $engine->account->getByVillage($data['from'], 'uid');
            if ($p) {
                $engine->auto->emitCache($p, $this->get($data['from']));
                $engine->auto->emitCache($p, $engine->unit->getStay($data['from']));
            }

            $pt = $engine->account->getByVillage($data['to'], 'uid');
            if ($pt) {
                $engine->auto->emitCache($pt, $this->get($data['to']));
                $engine->auto->emitCache($pt, $engine->unit->getStay($data['to']));
            }
        }
    }

    public function returnMerchant($data) {
        global $engine;
        query("DELETE FROM `" . $engine->server->prefix . "units` WHERE `id`=?", array($data['unit']));
        query("DELETE FROM `" . $engine->server->prefix . "troop_move` WHERE `id`=?", array($data['id']));

        // Send Data Back
        $p = $data['owner'] ?: $engine->account->getByVillage($data['to'], 'uid');
        if ($p) {
            $engine->auto->emitCache($p, $this->get($data['to']));
            $engine->auto->emitCache($p, $engine->unit->getStay($data['to']));
            $engine->auto->emitCache($p, [
                "name" => "Merchants:" . $data['to'],
                "data" => $engine->market->get($data['to']),
            ]);
            // Send flash notification to source
            $engine->auto->emitEvent($p, array(
                "name" => "flashNotification",
                "data" => "35",
            ));
        }
    }

    public function sendResource($data) {
        global $engine;

        $duration = max(1, (int)$data['end'] - (int)$data['start']);
        query("UPDATE `" . $engine->server->prefix . "troop_move` SET `from`=?,`to`=?,`start`=?,`end`=?,`type`=?,`data`=? WHERE `id`=?", array($data['to'], $data['from'], time(), time() + $duration, 33, '', $data['id']));

        // Send Data Back
        $p = $engine->account->getByVillage($data['from'], 'uid');
        $pt = $engine->account->getByVillage($data['to'], 'uid');
        $engine->auto->emitCache($p, $this->get($data['from']));
        $engine->auto->emitCache($pt, $this->get($data['to']));

        // Add resource to village
        $res = json_decode($data['data'], true);
        $engine->auto->procRes($data['to']);
        query("UPDATE `" . $engine->server->prefix . "village` SET `wood`=`wood`+?,`clay`=`clay`+?,`iron`=`iron`+?,`crop`=`crop`+? WHERE `wid`=?", array($res[1], $res[2], $res[3], $res[4], $data['to']));
        $engine->auto->emitCache($pt, $engine->village->get($data['to']));

        // Send flash notification to source
        $engine->auto->emitEvent($p, array(
            "name" => "flashNotification",
            "data" => "34",
        ));
        $engine->auto->emitEvent($p, array(
            "name" => "flashNotification",
            "data" => "10",
        ));

        // Send flash notification to target
        $engine->auto->emitEvent($pt, array(
            "name" => "flashNotification",
            "data" => "35",
        ));

        // Send notification
        $engine->notification->add($p, 10, '', 'movement_trade_medium_flat_black');
        $engine->notification->add($pt, 10, '', 'movement_trade_medium_flat_black');
    }

    public function spy($data) {
        global $engine;

        $pa = $engine->account->getByVillage($data['from']);
        $va = $engine->village->get($data['from'], false);
        $pd = $engine->account->getByVillage($data['to']);
        $vd = $engine->village->get($data['to'], false);
        $attUnits = $engine->unit->getUnit($data['unit'], false);
        $attTribe = max(1, (int)($pa['tribe'] ?? 1));
        $attScoutSlot = ($attTribe === 3) ? 3 : 4;
        $attScouts = max(0, (int)($attUnits[$attScoutSlot] ?? 0));
        if ($attScouts <= 0) {
            for ($s = 1; $s <= 10; $s++) {
                if (!empty($attUnits[$s])) {
                    $attScoutSlot = $s;
                    $attScouts = (int)$attUnits[$s];
                    break;
                }
            }
        }

        // Gather defender stationary scouts
        $stays = $engine->unit->getStay($data['to'], false);
        $defScoutPower = 0.0;
        $defModules = [];
        foreach ($stays as $idx => $st) {
            $stTribe = max(1, (int)($st['tribeId'] ?? 1));
            $stScoutSlot = ($stTribe === 3) ? 3 : 4;
            $stScouts = ($stTribe <= 3 || $stTribe === 5) ? max(0, (int)($st['units'][$stScoutSlot] ?? 0)) : 0;
            $defScoutPower += $stScouts * 20.0;
            $origMap = [];
            $lostMap = [];
            for ($u = 1; $u <= 11; $u++) {
                $origMap[(string)$u] = (int)($st['units'][$u] ?? 0);
                $lostMap[(string)$u] = 0;
            }
            $defModules[] = [
                "wid" => $data['to'],
                "tribeId" => $stTribe,
                "playerId" => $st['playerId'] ?? 0,
                "playerName" => $st['playerName'] ?? 'Doğa',
                "villageId" => $st['villageId'] ?? $data['to'],
                "villageName" => $st['villageName'] ?? '',
                "originalTroops" => $origMap,
                "lostTroops" => $lostMap,
            ];
        }
        // Wall multiplies scout defense too
        $wallType = ($pd && (int)$pd['tribe'] === 2) ? 32 : (($pd && (int)$pd['tribe'] === 3) ? 33 : 31);
        $wallLvl = $vd ? (int)$engine->building->getTypeLevel($data['to'], $wallType) : 0;
        if ($wallLvl > 0) {
            $wallBase = ($wallType === 31) ? 1.03 : (($wallType === 33) ? 1.025 : 1.02);
            $defScoutPower *= pow($wallBase, $wallLvl);
        }

        $attScoutPower = max(1.0, $attScouts * 35.0);
        if ($defScoutPower <= 0) {
            $lostScouts = 0;
        } elseif ($attScoutPower <= $defScoutPower) {
            $lostScouts = $attScouts;
        } else {
            $ratio = pow($defScoutPower / $attScoutPower, 1.5);
            $lostScouts = min($attScouts, (int)round($attScouts * $ratio));
        }
        $survScouts = max(0, $attScouts - $lostScouts);
        $noSurvivors = ($survScouts <= 0);

        // Return surviving scouts or remove dead unit
        $duration = max(1, (int)$data['end'] - (int)$data['start']);
        if ($noSurvivors) {
            query("DELETE FROM `{$engine->server->prefix}units` WHERE `id`=?", [$data['unit']]);
            query("DELETE FROM `{$engine->server->prefix}troop_move` WHERE `id`=?", [$data['id']]);
        } else {
            $survArr = array_fill(1, 11, 0);
            $survArr[$attScoutSlot] = $survScouts;
            query("UPDATE `{$engine->server->prefix}units` SET `u1`=?,`u2`=?,`u3`=?,`u4`=?,`u5`=?,`u6`=?,`u7`=?,`u8`=?,`u9`=?,`u10`=?,`u11`=? WHERE `id`=?", [
                $survArr[1], $survArr[2], $survArr[3], $survArr[4], $survArr[5],
                $survArr[6], $survArr[7], $survArr[8], $survArr[9], $survArr[10], $survArr[11],
                $data['unit']
            ]);
            query("UPDATE `{$engine->server->prefix}troop_move` SET `from`=?,`to`=?,`start`=?,`end`=?,`type`=9,`data`='' WHERE `id`=?", [
                $data['to'], $data['from'], time(), time() + $duration, $data['id']
            ]);
        }

        // Build spy module data
        $spyBody = ['noSurvivors' => $noSurvivors];
        $mission = strtolower(trim((string)($data['spy'] ?? 'resources')));
        if (!$noSurvivors) {
            if ($vd) {
                $engine->auto->procRes($data['to']);
                $vRow = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$data['to']])->fetch(PDO::FETCH_ASSOC);
                if ($mission === 'buildings' || $mission === 'defences' || $mission === '2') {
                    $defList = [];
                    foreach ([31, 32, 33, 42, 25, 26] as $bt) {
                        $bl = (int)$engine->building->getTypeLevel($data['to'], $bt);
                        if ($bl > 0) {
                            $defList[] = ['buildingType' => $bt, 'buildingLevel' => $bl];
                        }
                    }
                    if (empty($defList)) {
                        $defList[] = ['buildingType' => $wallType, 'buildingLevel' => 0];
                    }
                    $spyBody['defence'] = $defList;
                } else {
                    $spyBody['resources'] = [
                        1 => (int)round((float)($vRow['wood'] ?? 0)),
                        2 => (int)round((float)($vRow['clay'] ?? 0)),
                        3 => (int)round((float)($vRow['iron'] ?? 0)),
                        4 => (int)round((float)($vRow['crop'] ?? 0)),
                    ];
                    $crannies = query("SELECT `level` FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `type`=23 AND `level`>0", [$data['to']])->fetchAll(PDO::FETCH_ASSOC);
                    $crannyCap = 0;
                    foreach ($crannies as $cr) {
                        $crannyCap += (int)(BuildingData::get(23, (int)$cr['level'])['effect'] ?? 0);
                    }
                    if ($pd && (int)$pd['tribe'] === 3) {
                        $crannyCap *= 2;
                    }
                    $htLvl = (int)$engine->building->getTypeLevel($data['to'], 45);
                    $htCap = $htLvl > 0 ? (int)(BuildingData::get(45, $htLvl)['effect'] ?? 0) : 0;
                    $spyBody['hiddenByAllCrannies'] = $crannyCap;
                    $spyBody['hiddenByTreasury'] = $htCap;
                }
            } else {
                $spyBody['resources'] = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
            }
        }

        // Attacker module
        $attOrig = [];
        $attLost = [];
        for ($u = 1; $u <= 11; $u++) {
            $attOrig[(string)$u] = ($u === $attScoutSlot) ? $attScouts : 0;
            $attLost[(string)$u] = ($u === $attScoutSlot) ? $lostScouts : 0;
        }
        if ($noSurvivors) {
            // Attacker sees -1 (unknown) for defender troops if all scouts died
            $defUnknown = [];
            for ($u = 1; $u <= 11; $u++) {
                $defUnknown[(string)$u] = -1;
            }
            $attViewDef = [
                "wid" => $data['to'],
                "tribeId" => $pd ? (int)$pd['tribe'] : 4,
                "playerId" => $pd ? (int)$pd['uid'] : 0,
                "playerName" => $pd ? $pd['username'] : 'Doğa',
                "villageId" => $vd ? $vd['villageId'] : $data['to'],
                "villageName" => $vd ? $vd['name'] : '',
                "originalTroops" => array_fill_keys(array_map('strval', range(1, 11)), 0),
                "lostTroops" => $defUnknown,
            ];
            $attSupportMods = [];
        } else {
            $attViewDef = !empty($defModules[0]) ? $defModules[0] : [
                "wid" => $data['to'],
                "tribeId" => $pd ? (int)$pd['tribe'] : 4,
                "playerId" => $pd ? (int)$pd['uid'] : 0,
                "playerName" => $pd ? $pd['username'] : 'Doğa',
                "villageId" => $vd ? $vd['villageId'] : $data['to'],
                "villageName" => $vd ? $vd['name'] : '',
                "originalTroops" => array_fill_keys(array_map('strval', range(1, 11)), 0),
                "lostTroops" => array_fill_keys(array_map('strval', range(1, 11)), 0),
            ];
            $attSupportMods = [];
            for ($idx = 1; $idx < count($defModules); $idx++) {
                $attSupportMods[] = ["name" => "troops/support", "body" => $defModules[$idx]];
            }
        }

        $source = [
            'troopId' => $data['unit'],
            'tribeId' => $attTribe,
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
            'coordinates' => ['x' => $targetXy[0], 'y' => $targetXy[1]],
        ];
        $detail = [
            'attackType' => 6,
            'capacity' => 0,
            'bounty' => ['wood' => 0, 'clay' => 0, 'iron' => 0, 'crop' => 0],
            'final' => [
                'attacker' => ['sum' => $attScouts, 'loss' => $lostScouts],
                'defender' => ['sum' => 0, 'loss' => 0],
            ],
            'extraModules' => [
                ['name' => 'spy', 'body' => $spyBody],
            ],
        ];
        $modules = [
            'attacker' => [
                'name' => 'troops/attacker',
                'body' => [
                    'wid' => $data['from'],
                    'tribeId' => $attTribe,
                    'playerId' => $pa['uid'],
                    'playerName' => $pa['username'],
                    'villageId' => $va['villageId'],
                    'villageName' => $va['name'],
                    'originalTroops' => $attOrig,
                    'lostTroops' => $attLost,
                ],
            ],
            'defender' => ['name' => 'troops/defender', 'body' => $attViewDef],
            'support' => $attSupportMods,
            'sum' => [],
        ];

        if (!empty($pa['uid']) && (int)$pa['uid'] > 0) {
            $repId = $engine->report->add(5, $pa['uid'], $source, $target, $detail, $modules);
            $icon = $noSurvivors ? 'movement_spy_medium_flat_negative' : ($lostScouts > 0 ? 'movement_spy_medium_flat_uncertain' : 'movement_spy_medium_flat_positive');
            $engine->notification->add($pa['uid'], 2, $repId, $icon);
            $engine->auto->emitCache($pa['uid'], $this->get($data['from']));
            $engine->auto->emitCache($pa['uid'], $engine->unit->getStay($data['from']));
            if (isset($engine->quest)) {
                $engine->quest->recordProgress((int)$pa['uid'], 'spy', 1);
            }
        }
        // Defender only notices spy mission if at least 1 attacker scout died
        if ($lostScouts > 0 && $pd && !empty($pd['uid']) && (int)$pd['uid'] > 0) {
            $defRepId = $engine->report->add(5, $pd['uid'], $source, $target, $detail, $modules);
            $defIcon = $noSurvivors ? 'movement_spy_medium_flat_positive' : 'movement_spy_medium_flat_uncertain';
            $engine->notification->add($pd['uid'], 2, $defRepId, $defIcon);
            $engine->auto->emitCache($pd['uid'], $this->get($data['to']));
        }
    }

    public function raid($data) {
        global $engine;

        $engine->unit->realBattle($data);

        // Send Data Back
        $p = $engine->account->getByVillage($data['from'], 'uid');
        $pt = $engine->account->getByVillage($data['to'], 'uid');
        if ($p) {
            $engine->auto->emitCache($p, $this->get($data['from']));
            $engine->auto->emitCache($p, $engine->unit->getStay($data['from']));
        }
        if ($pt) {
            $engine->auto->emitCache($pt, $this->get($data['to']));
            $engine->auto->emitCache($pt, $engine->unit->getStay($data['to']));
        }
    }

    public function adventure($data) {
        global $engine;
        // Prepare data
        $pt = $engine->account->getByVillage($data['from']);
        $vt = $engine->village->get($data['from'], false);
        $duration = $data['end'] - $data['start'];
        $long = $duration >= $engine->hero->adv_long[0] ? true : false;
        $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$pt['uid']])->fetch(PDO::FETCH_ASSOC);

        $rulesCfg = class_exists('GameRulesConfig') ? GameRulesConfig::get($engine->server->prefix) : [];
        $evMultsAdv = class_exists('GameRulesConfig') ? GameRulesConfig::getActiveMultipliers($engine->server->prefix) : ['adv_xp_mult' => 1.0];
        $hpLossMult = max(0.0, (float)($rulesCfg['adventure']['hp_loss_mult'] ?? 1.0));
        $advXpMult = max(0.1, (float)($evMultsAdv['adv_xp_mult'] ?? 1.0));

        // Calculate health point
        $hp = max(0, (int)round(rand(8, 19) * ($long ? 2 : 1) * $hpLossMult));
        $new_hp = $hero['health'] - $hp;
        $dead = $new_hp <= 0 ? true : false;

        // Calculate XP & cliam reward
        $res = null;
        if ($dead) {
            $rewards = [];
        } else {
            $rewards = $engine->hero->randomReward($hero, $long);
            foreach ($rewards as $reward) {
                if ($reward['type'] == 3) {
                    $res = $reward['amount'];
                } else {
                    
                }
            }
            $engine->auto->emitCache($pt['uid'], $engine->item->getAll($pt['uid'], true));
        }
        $xp = rand(10, 30) * ($long ? 2 : 1) * (count($rewards) == 0 ? 2.25 : 1) * $advXpMult;
        $xp = round($xp);

        // Save attributes
        if ($new_hp <= 0) {
            query("UPDATE `{$engine->server->prefix}hero` SET `useAdvPoint`=`useAdvPoint`+?,`health`=?,`xp`=`xp`+?,`dead`=?,`move`=?  WHERE `owner`=?", [$long ? 2 : 1, 0, $xp, 1, '', $pt['uid']]);
        } else {
            query("UPDATE `{$engine->server->prefix}hero` SET `useAdvPoint`=`useAdvPoint`+?,`health`=?,`xp`=`xp`+?  WHERE `owner`=?", [$long ? 2 : 1, $new_hp, $xp, $pt['uid']]);
        }
        $engine->hero->checkLevelUp($pt['uid'], false, $dead);
        if (!empty($pt['uid']) && isset($engine->quest)) {
            $engine->quest->recordProgress((int)$pt['uid'], 'adventure', 1);
        }

        // New adventure duration
        $short = rand($engine->hero->adv_short[0], $engine->hero->adv_short[1]);
        $long = rand($engine->hero->adv_long[0], $engine->hero->adv_long[1]);
        query("UPDATE `{$engine->server->prefix}hero` SET `advShort`=?,`advLong`=?  WHERE `owner`=?", [$short, $long, $pt['uid']]);

        // Check for level up

        if (!$dead) {
            // Return hero to home village
            query("UPDATE `{$engine->server->prefix}troop_move` SET `from`=?,`to`=?,`start`=?,`end`=?,`type`=?,`data`=?  WHERE `id`=?", [$data['to'], $data['from'], time(), time() + $duration, 27, ($res !== null) ? json_encode($res) : '', $data['id']]);
        } else {
            // Remove movement
            query("DELETE FROM `{$engine->server->prefix}troop_move` WHERE `id`=?;", [$data['id']]);
        }

        // Prepare data & create new report
        $source = [
            'troopId' => $data['unit'],
            'tribeId' => $pt['tribe'],
            'playerId' => $pt['uid'],
            'playerName' => $pt['username'],
            'villageId' => $vt['villageId'],
            'villageName' => $vt['name'],
        ];
        $target = [];
        $detail = [
            'neededRights' => 0,
            'xp' => $xp,
            'hp' => $hp,
            'won' => $dead ? false : true,
            'loot' => $rewards,
        ];
        $modules = ['attacker' => [], 'defender' => [], 'support' => [], 'sum' => []];
        $reportId = $engine->report->add(3, $pt['uid'], $source, $target, $detail, $modules);
        $engine->notification->add($pt['uid'], 21, $reportId, 'movement_adventure_medium_flat_black');

        // Send Data Back
        $engine->auto->emitCache($pt['uid'], $this->get($vt['villageId']));
        $engine->auto->emitCache($pt['uid'], $engine->unit->getStay($vt['villageId']));
        $engine->auto->emitCache($pt['uid'], $engine->hero->get($pt['uid']));
        $engine->auto->emitCache($pt['uid'], $engine->quest->get('', $pt['uid']));
        $engine->auto->emitCache($pt['uid'], $engine->quest->giver($pt['uid']));
    }

    public function settle($data) {
        global $engine;

        // Get important data
        $wid = $data['to'];
        $uid = $engine->account->getByVillage($data['from'], 'uid');
        $username = $engine->account->getByVillage($data['from'], 'username');

        // Create New village
        $engine->village->createVillage($uid, $username, $wid);
        $engine->auto->procRes($wid);
        query("UPDATE `{$engine->server->prefix}village` SET `settled`=?, `expandedfrom`=?,`capitel`=? WHERE `wid`=?", [time(), $data['from'], 0, $wid]);
        // Send data of new village
        $engine->auto->emitCache($uid, $engine->building->getQueue($wid));
        $engine->auto->emitCache($uid, $engine->building->getBuildings($wid));
        $engine->auto->emitCache($uid, $engine->village->get($wid));
        $engine->auto->emitCache($uid, $engine->unit->getStay($wid));
        $engine->auto->emitCache($uid, $engine->account->getAjax($uid));
        $engine->auto->emitCache($uid, array(
            'name' => 'Collection:Village:own',
            'data' => array(
                'cache' => $engine->village->getAll($uid),
                'operation' => 1,
            ),
        ));
        $engine->auto->emitCache($uid, array(
            "name" => "MapDetails:" . $wid,
            "data" => $engine->world->getMapDetail($wid)
        ));
        $engine->auto->emitEvent([
            "name" => "mapChanged",
            "data" => $wid,
        ]);
        $engine->auto->emitEvent([
            "name" => "invalidateCache",
            "data" => "MapDetails:{$wid}",
        ]);

        // Delete movement data and send new data
        query("DELETE FROM `{$engine->server->prefix}troop_move` WHERE `id`=?", [$data['id']]);
        query("DELETE FROM `{$engine->server->prefix}units` WHERE `id`=?", [$data['unit']]);
        $engine->auto->emitCache($uid, $this->get($data['from']));
    }

}
