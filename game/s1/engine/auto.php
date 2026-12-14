<?php

class Auto {

    var $last = ['pong' => 0, 'freeSilver' => 0, 'hpHero' => 0, 'procRes' => 0, 'procAdv' => 0, 'auction' => 0];
    private $isProcessingBuild = false;

    public function emitEvent($uid = null, $data = []) {
        global $engine;
        if ($uid === null || $uid == "" || is_array($uid)) {
            if (is_array($uid)) {
                $data = $uid;
                $uid = null;
            }
            $online = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `online`=?", [1])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($online as $user) {
                $r = [
                    "event" => [$data],
                    "response" => [],
                    "ignoreSerial" => 1,
                    "ts" => time() * 1000,
                ];
                query("INSERT INTO `{$engine->server->prefix}nodejs` (`uid`,`data`) VALUES (?,?)", array($user['uid'], json_encode($r)));
            }
        } else {
            $r = [
                "event" => [$data],
                "response" => [],
                "ignoreSerial" => 1,
                "ts" => time() * 1000,
            ];
            query("INSERT INTO `{$engine->server->prefix}nodejs` (`uid`,`data`) VALUES (?,?)", array($uid, json_encode($r)));
        }
    }

    public function emitCache($uid, $data = []) {
        global $engine;
        if ($uid === null || $uid == "" || is_array($uid)) {
            if (is_array($uid)) {
                $data = $uid;
                $uid = null;
            }
            $online = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `online`=?", [1])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($online as $user) {
                $serial = $engine->session->serialNo($user['uid']);
                $r = [
                    "cache" => (isset($data['name']) ? [$data] : (array)$data),
                    "response" => [],
                    "ignoreSerial" => 1,
                    "serialNo" => $serial,
                    "ts" => time() * 1000,
                ];
                query("INSERT INTO `{$engine->server->prefix}nodejs` (`uid`,`data`) VALUES (?,?)", array($user['uid'], json_encode($r)));
            }
        } else {
            $serial = $engine->session->serialNo($uid);
            $r = [
                "cache" => (isset($data['name']) ? [$data] : (array)$data),
                "response" => [],
                "ignoreSerial" => 1,
                "serialNo" => $serial,
                "ts" => time() * 1000,
            ];
            query("INSERT INTO `{$engine->server->prefix}nodejs` (`uid`,`data`) VALUES (?,?)", array($uid, json_encode($r)));
        }
    }

    public function emitBundle($uid, $cacheItems = [], $eventItems = []) {
        global $engine;
        if ($uid === null || $uid == "") {
            $online = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `online`=?", [1])->fetchAll(PDO::FETCH_ASSOC);
            $uids = array_column($online, 'uid');
        } else {
            $uids = [$uid];
        }

        $formattedCache = [];
        foreach ($cacheItems as $c) {
            if (empty($c)) continue;
            if (!empty($c['name'])) {
                $formattedCache[] = $c;
            } elseif (is_array($c)) {
                foreach ($c as $sub) {
                    if (is_array($sub) && !empty($sub['name'])) {
                        $formattedCache[] = $sub;
                    }
                }
            }
        }

        $formattedEvents = [];
        foreach ($eventItems as $e) {
            if (!empty($e['name'])) {
                $formattedEvents[] = $e;
            }
        }

        foreach ($uids as $targetUid) {
            $serial = $engine->session->serialNo($targetUid);
            $r = [
                "event" => $formattedEvents,
                "cache" => $formattedCache,
                "response" => [],
                "ignoreSerial" => 1,
                "serialNo" => $serial,
                "ts" => time() * 1000,
            ];
            query("INSERT INTO `{$engine->server->prefix}nodejs` (`uid`,`data`) VALUES (?,?)", array($targetUid, json_encode($r)));
        }
    }

    public function buildComplete($targetWid = null) {
        global $engine;

        if ($this->isProcessingBuild) {
            return;
        }
        $this->isProcessingBuild = true;
        try {
            $prefix = $engine->server->prefix;

            // Process active building queue first
            $sql = "SELECT * FROM `{$prefix}building` WHERE `timestamp`<=? AND `queue`<>?";
            $params = array(time(), 4);
            if ($targetWid !== null) {
                $sql .= " AND `wid`=?";
                $params[] = $targetWid;
            }
            $bs = query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
            for ($i = 0; $i < count($bs); $i++) {
                $b = $bs[$i];
                if ($b['queue'] == "1" || $b['queue'] == "2") {
                    // Atomic claim: delete queue row FIRST so concurrent PHP/worker processes cannot double-increment level!
                    $del = query("DELETE FROM `{$prefix}building` WHERE `id`=? AND `timestamp`<=? AND `queue`=?", [$b['id'], time(), $b['queue']]);
                    if ($del->rowCount() === 0) {
                        continue;
                    }

                    $f = query("SELECT * FROM `{$prefix}field` WHERE `wid`=? AND `location`=?;", [$b['wid'], $b['location']])->fetch(PDO::FETCH_ASSOC);
                    if (!$f) {
                        continue;
                    }
                    $maxLevel = $engine->building->getMax($b['wid'], $b['type']);
                    $newLevel = (int)$f['level'] + 1;
                    if ($maxLevel > 0 && $newLevel > $maxLevel) {
                        $newLevel = $maxLevel;
                    }
                    if ($newLevel <= (int)$f['level']) {
                        continue;
                    }

                    query("UPDATE `{$prefix}field` SET `level`=?,`type`=?,`rubble`=0 WHERE `wid`=? AND `location`=?;", [$newLevel, $b['type'], $b['wid'], $b['location']]);
                    $level = $newLevel;

                    $bD = BuildingData::get($b['type'], $level);
                    if ($bD) {
                        query("UPDATE `{$prefix}village` SET `pop`=`pop`+?,`cp`=`cp`+? WHERE `wid`=?;", array($bD['pop'], $bD['cp'], $b['wid']));
                    }
                    $engine->world->calInf($b['wid']);

                    $v = query("SELECT * FROM `{$prefix}village` WHERE `wid`=?", array($b['wid']))->fetch(PDO::FETCH_ASSOC);
                    $p = query("SELECT * FROM `{$prefix}user` WHERE `uid`=?", array($v['owner']))->fetch(PDO::FETCH_ASSOC);

                    if ($b['type'] == 10) { //Warehouse
                        $max = $engine->village->getVillageField($b['wid'], "maxstore");
                        if ($level == '1' && $max == $engine->server->base_storage) {
                            $max -= $engine->server->base_storage;
                        }
                        if ($level > 1)
                            $max -= BuildingData::get(10, $level - 1)['effect'] * $engine->server->multiple_storage;
                        $max += BuildingData::get(10, $level)['effect'] * $engine->server->multiple_storage;
                        $engine->village->setVillageField($b['wid'], "maxstore", $max);
                    } elseif ($b['type'] == 11) { //Granary
                        $max = $engine->village->getVillageField($b['wid'], "maxcrop");
                        if ($level == '1' && $max == $engine->server->base_storage) {
                            $max -= $engine->server->base_storage;
                        }
                        if ($level > 1)
                            $max -= BuildingData::get(11, $level - 1)['effect'] * $engine->server->multiple_storage;
                        $max += BuildingData::get(11, $level)['effect'] * $engine->server->multiple_storage;
                        $engine->village->setVillageField($b['wid'], "maxcrop", $max);
                    } elseif ($b['type'] == 25) { //Residence
                        if ($level == 10) {
                            $engine->village->setVillageField($b['wid'], "settler", 3);
                        } elseif ($level == 20) {
                            $engine->village->setVillageField($b['wid'], "settler", 6);
                        }
                    } elseif ($b['type'] == 26) { //Palance
                        if ($level == 10) {
                            $engine->village->setVillageField($b['wid'], "settler", 3);
                        } elseif ($level == 15) {
                            $engine->village->setVillageField($b['wid'], "settler", 6);
                        } elseif ($level == 20) {
                            $engine->village->setVillageField($b['wid'], "settler", 9);
                        }
                    } elseif ($b['type'] == 17) { //Market
                        $this->emitCache($p['uid'], [
                            "name" => "Merchants:{$b['wid']}",
                            "data" => $engine->market->get($b['wid']),
                        ]);
                    } elseif ($b['type'] == 40 && $level >= 100) { // World Wonder Lv 100 -> End World
                        $nowEnd = time();
                        query("UPDATE `global_server_data` SET `ended`=1, `end_time`=?, `allow_signup`=0 WHERE `prefix`=? AND `ended`=0", [$nowEnd, $prefix]);
                        $engine->server->ended = 1;
                        $gwEndMsg = json_encode([
                            "cache" => [[
                                "name" => "Gameworld:",
                                "data" => [
                                    "status" => 2,
                                    "data" => [
                                        "winnerPlayerId" => (int)$v['owner'],
                                        "winnerKingdomId" => (int)($p['kingdom'] ?? 0),
                                        "wwVillageId" => (int)$b['wid'],
                                    ],
                                    "messageTitle" => "Dünya Harikası Tamamlandı!",
                                    "messageText" => htmlspecialchars($p['username'] ?? 'Oyuncu') . " Dünya Harikasını 100. seviyeye ulaştırdı ve oyun dünyasını kazandı!",
                                    "startTime" => (string)($engine->server->start ?: $nowEnd),
                                    "worldWonderActivated" => 1,
                                    "maintenance" => false,
                                ]
                            ]],
                            "response" => [],
                            "ignoreSerial" => 1,
                            "ts" => $nowEnd * 1000
                        ]);
                        query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES ('', ?)", [$gwEndMsg]);
                    }

                    $this->procRes($b['wid']);
                    $tutChanged = false;
                    if ($p['tutorial'] == 6) {
                        if ($b['location'] == "33" || ($b['type'] >= 31 && $b['type'] <= 33)) {
                            $engine->account->edit('tutorial', 7, $p['uid']);
                            $tutChanged = true;
                        }
                    } elseif ($p['tutorial'] == 8 || $p['tutorial'] == 7) {
                        if ($b['type'] == 19) {
                            $engine->account->edit('tutorial', 9, $p['uid']);
                            $tutChanged = true;
                            // Reseach unit tier2 free
                            query("UPDATE `{$prefix}tdata` SET `t2`=? WHERE `wid`=?", array(0, $b['wid']));
                            // Ensure enough resources to train 3 tutorial units for any tribe
                            query("UPDATE `{$prefix}village` SET `wood`=GREATEST(`wood`, 500),`clay`=GREATEST(`clay`, 500),`iron`=GREATEST(`iron`, 500),`crop`=GREATEST(`crop`, 500) WHERE `wid`=?", array($b['wid']));
                        }
                    } elseif ($p['tutorial'] == 14) {
                        if ($b['type'] == "4") {
                            $engine->account->edit('tutorial', 15, $p['uid']);
                            $tutChanged = true;
                        }
                    }

                    if (!empty($p['uid']) && isset($engine->quest)) {
                        $engine->quest->recordProgress((int)$p['uid'], 'build', 1);
                    }

                    $bundleCaches = [
                        $engine->building->getQueue($b['wid'], false),
                        $engine->building->getBuilding(array("wid" => $b['wid'], "location" => $b['location']), false),
                        $engine->building->getBuildings($b['wid'], false),
                        $engine->village->get($b['wid'])
                    ];
                    if ($tutChanged) {
                        $bundleCaches[] = $engine->quest->get('', $p['uid']);
                        $bundleCaches[] = $engine->quest->giver($p['uid']);
                        $bundleCaches[] = $engine->account->getAjax($p['uid']);
                    }
                    $this->emitBundle(
                        $p['uid'],
                        $bundleCaches,
                        [
                            ["name" => "flashNotification", "data" => "39"],
                            ["name" => "invalidateCache", "data" => "MapDetails:{$b['wid']}"],
                            ["name" => "mapChanged", "data" => $b['wid']]
                        ]
                    );
                } elseif ($b['queue'] == "5") {
                    // Atomic claim for rubble removal
                    $del = query("DELETE FROM `{$prefix}building` WHERE `id`=? AND `timestamp`<=? AND `queue`=5", [$b['id'], time()]);
                    if ($del->rowCount() === 0) {
                        continue;
                    }

                    $f = query("SELECT * FROM `{$prefix}field` WHERE `wid`=? AND `location`=?", [$b['wid'], $b['location']])->fetch(PDO::FETCH_ASSOC);
                    if ($f) {
                        if ($f['rubble'] != 1) {
                            query("UPDATE `{$prefix}field` SET `rubble`=? WHERE `wid`=? AND `location`=?", array(1, $b['wid'], $b['location']));
                        } else {
                            $bD = BuildingData::get($f['type'], $f['level']);
                            $this->procRes($b['wid']);
                            query("UPDATE `{$prefix}field` SET `rubble`=?,`level`=?,`type`=? WHERE `wid`=? AND `location`=?", array(0, 0, 0, $b['wid'], $b['location']));
                            if ($bD) {
                                query("UPDATE `{$prefix}village` SET `wood`=`wood`+?,`clay`=`clay`+?,`iron`=`iron`+?,`crop`=`crop`+? WHERE `wid`=?", array($bD['wood'], $bD['clay'], $bD['iron'], $bD['crop'], $b['wid']));
                            }
                        }
                    }

                    $v = query("SELECT * FROM `{$prefix}village` WHERE `wid`=?", array($b['wid']))->fetch(PDO::FETCH_ASSOC);
                    $p = query("SELECT * FROM `{$prefix}user` WHERE `uid`=?", array($v['owner']))->fetch(PDO::FETCH_ASSOC);

                    $this->procRes($b['wid']);
                    $this->emitBundle(
                        $p['uid'],
                        [
                            $engine->building->getQueue($b['wid'], false),
                            $engine->building->getBuilding(array("wid" => $b['wid'], "location" => $b['location']), false),
                            $engine->building->getBuildings($b['wid'], false),
                            $engine->village->get($b['wid'])
                        ],
                        [
                            ["name" => "flashNotification", "data" => "41"]
                        ]
                    );
                }
            }

            // Process master building queue (queue = 4) cleanly ordered by paid DESC, sort ASC, id ASC
            $q4Sql = "SELECT * FROM `{$prefix}building` WHERE `queue`=4";
            $q4Params = [];
            if ($targetWid !== null) {
                $q4Sql .= " AND `wid`=?";
                $q4Params[] = $targetWid;
            }
            $q4Sql .= " ORDER BY `wid` ASC, `paid` DESC, `sort` ASC, `id` ASC";
            $bs = query($q4Sql, $q4Params)->fetchAll(PDO::FETCH_ASSOC);

            $promotedWids = [];
            for ($i = 0; $i < count($bs); $i++) {
                $b = $bs[$i];
                $bWid = $b['wid'];

                $v = query("SELECT * FROM `{$prefix}village` WHERE `wid`=?", array($bWid))->fetch(PDO::FETCH_ASSOC);
                if (!$v) continue;
                $p = query("SELECT * FROM `{$prefix}user` WHERE `uid`=?", array($v['owner']))->fetch(PDO::FETCH_ASSOC);
                if (!$p) continue;

                $b1 = (int)query("SELECT COUNT(*) FROM `{$prefix}building` WHERE `wid`=? AND `queue`=1", [$bWid])->fetchColumn();
                $b2 = (int)query("SELECT COUNT(*) FROM `{$prefix}building` WHERE `wid`=? AND `queue`=2", [$bWid])->fetchColumn();

                $canPromote = false;
                if ($p['tribe'] == 1) {
                    if (($b1 == 0 && $b['location'] >= 19) || ($b2 == 0 && $b['location'] < 19)) {
                        $canPromote = true;
                    }
                } elseif ($b1 + $b2 == 0) {
                    $canPromote = true;
                }

                if (!$canPromote) {
                    continue;
                }

                $f = query("SELECT * FROM `{$prefix}field` WHERE `wid`=? AND `location`=?", [$bWid, $b['location']])->fetch(PDO::FETCH_ASSOC);
                $level = ($f ? (int)$f['level'] : 0) + 1;
                $maxLevel = $engine->building->getMax($bWid, $b['type']);

                // If building already reached max level, remove obsolete queue-4 entry
                if ($maxLevel > 0 && $level > $maxLevel) {
                    query("DELETE FROM `{$prefix}building` WHERE `id`=? AND `queue`=4", [$b['id']]);
                    $promotedWids[$bWid] = true;
                    continue;
                }

                if ($b['paid'] == 0) {
                    if ($engine->building->StartBuild($b['location'], $b['type'], $bWid, true)) {
                        query("DELETE FROM `{$prefix}building` WHERE `id`=? AND `queue`=4", [$b['id']]);
                        $promotedWids[$bWid] = true;
                        $this->procRes($bWid);
                        $this->emitBundle(
                            $p['uid'],
                            [
                                $engine->building->getQueue($bWid, false),
                                $engine->building->getBuilding(array("wid" => $bWid, "location" => $b['location']), false),
                                $engine->building->getBuildings($bWid, false),
                                $engine->village->get($bWid)
                            ],
                            [
                                ["name" => "flashNotification", "data" => "33"]
                            ]
                        );
                    }
                } else {
                    $bD = BuildingData::get($b['type'], $level);
                    $calcTime = round(($bD['time'] * ($engine->building->BuildingEffect(15, $engine->building->getTypeLevel($bWid, 15)) / 100)) / $engine->server->speed_world);
                    $duration = max(4, (int)$calcTime);
                    if ($p['tutorial'] > 0 && $p['tutorial'] <= 16) {
                        $duration = 3;
                    }
                    $now = time();
                    $time = $now + $duration;
                    $queue = ($b['location'] < 19) ? 2 : 1;
                    $upd = query("UPDATE `{$prefix}building` SET `start`=?,`timestamp`=?,`duration`=?,`queue`=?,`sort`=0 WHERE `id`=? AND `queue`=4", array($now, $time, $duration, $queue, $b['id']));
                    if ($upd->rowCount() > 0) {
                        $promotedWids[$bWid] = true;
                        $this->procRes($bWid);
                        $this->emitBundle(
                            $p['uid'],
                            [
                                $engine->building->getQueue($bWid, false),
                                $engine->building->getBuilding(array("wid" => $bWid, "location" => $b['location']), false),
                                $engine->building->getBuildings($bWid, false),
                                $engine->village->get($bWid)
                            ],
                            [
                                ["name" => "flashNotification", "data" => "33"]
                            ]
                        );
                    }
                }
            }

            // Re-index remaining queue=4 sort numbers cleanly for affected villages
            foreach (array_keys($promotedWids) as $pWid) {
                $rem = query("SELECT `id` FROM `{$prefix}building` WHERE `wid`=? AND `queue`=4 ORDER BY `paid` DESC, `sort` ASC, `id` ASC", [$pWid])->fetchAll(PDO::FETCH_COLUMN);
                $idx = 1;
                foreach ($rem as $rid) {
                    query("UPDATE `{$prefix}building` SET `sort`=? WHERE `id`=?", [$idx++, $rid]);
                }
            }
        } finally {
            $this->isProcessingBuild = false;
        }
    }

    public function procRes($wid = null) {
        global $engine;
        if ($wid === null) {
            $data = query("SELECT * FROM `{$engine->server->prefix}village`")->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $data = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetchAll(PDO::FETCH_ASSOC);
        }
        for ($i = 0; $i < count($data); $i += 1) {
            $lastupdate = !empty($data[$i]['lastupdate']) ? (float)$data[$i]['lastupdate'] : microtime(true);
            $timeDiff = max(0.0, microtime(true) - $lastupdate);
            $pwood = $engine->village->getProc($data[$i]['wid'], 1);
            $pclay = $engine->village->getProc($data[$i]['wid'], 2);
            $piron = $engine->village->getProc($data[$i]['wid'], 3);
            $pcrop = $engine->village->getProc($data[$i]['wid'], 4);
            $data[$i]['wood'] = (float)$data[$i]['wood'] + (($pwood / 3600) * $timeDiff);
            $data[$i]['clay'] = (float)$data[$i]['clay'] + (($pclay / 3600) * $timeDiff);
            $data[$i]['iron'] = (float)$data[$i]['iron'] + (($piron / 3600) * $timeDiff);
            $data[$i]['crop'] = (float)$data[$i]['crop'] + (($pcrop / 3600) * $timeDiff);
            $cp = (($engine->village->getProc($data[$i]['wid'], 5) / 86400) * $timeDiff);
            $nowMicro = microtime(true);

            // Check travian plus (-1 = whole round, > time() = active timed) & increase 25% capacity
            $p = $engine->account->getById($data[$i]['owner']);
            $hasPlus = $p && ((int)($p['plus'] ?? 0) === -1 || (int)($p['plus'] ?? 0) > time());
            $effMaxStore = $data[$i]['maxstore'] * ($hasPlus ? 1.25 : 1);
            $effMaxCrop = $data[$i]['maxcrop'] * ($hasPlus ? 1.25 : 1);

            if ($data[$i]['wood'] >= $effMaxStore) {
                $data[$i]['wood'] = $effMaxStore;
            }
            if ($data[$i]['clay'] >= $effMaxStore) {
                $data[$i]['clay'] = $effMaxStore;
            }
            if ($data[$i]['iron'] >= $effMaxStore) {
                $data[$i]['iron'] = $effMaxStore;
            }
            if ($data[$i]['crop'] >= $effMaxCrop) {
                $data[$i]['crop'] = $effMaxCrop;
            } elseif ($data[$i]['crop'] < 0) {
                $data[$i]['crop'] = 0;
                // Crop diet rule: starve 1 home troop when granary hits 0 with negative net crop
                try {
                    $uRow = query("SELECT * FROM `{$engine->server->prefix}units` WHERE `wid`=? AND `status`=1 LIMIT 1", [$data[$i]['wid']])->fetch(PDO::FETCH_ASSOC);
                    if ($uRow) {
                        for ($ui = 10; $ui >= 1; $ui--) {
                            if ((int)($uRow['u' . $ui] ?? 0) > 0) {
                                query("UPDATE `{$engine->server->prefix}units` SET `u{$ui}`=`u{$ui}`-1 WHERE `id`=?", [$uRow['id']]);
                                break;
                            }
                        }
                    }
                } catch (Throwable $e) {}
            }

            if ($cp > 0 && !empty($data[$i]['owner'])) {
                query("UPDATE `{$engine->server->prefix}user` SET `cp`=`cp`+? WHERE `uid`=?", [$cp, $data[$i]['owner']]);
            }
            $curAcc = isset($data[$i]['acceptance']) ? (float)$data[$i]['acceptance'] : 100.0;
            $maxAcc = !empty($data[$i]['town']) ? 200.0 : 100.0;
            if ($curAcc < $maxAcc) {
                $resPalLvl = max((int)$engine->building->getTypeLevel($data[$i]['wid'], 25), (int)$engine->building->getTypeLevel($data[$i]['wid'], 26));
                $accPerHour = max(1.0, $resPalLvl * 1.0) * max(1, (int)$engine->server->speed_world);
                $curAcc = min($maxAcc, $curAcc + (($accPerHour / 3600.0) * $timeDiff));
            }
            query("UPDATE `{$engine->server->prefix}village` SET `wood`=?,`clay`=?,`iron`=?,`crop`=?,`pwood`=?,`pclay`=?,`piron`=?,`pcrop`=?,`acceptance`=?,`lastupdate`=? WHERE `wid`=?;", array(
                $data[$i]['wood'],
                $data[$i]['clay'],
                $data[$i]['iron'],
                $data[$i]['crop'],
                $pwood,
                $pclay,
                $piron,
                $pcrop,
                $curAcc,
                $nowMicro,
                $data[$i]['wid']));
        }
    }

    private function researchComplete() {
        global $engine;
        $t = query("SELECT * FROM `" . $engine->server->prefix . "tqueue` WHERE `end`<=?", array(time()))->fetchAll(PDO::FETCH_ASSOC);
        for ($i = 0; $i < count($t); $i++) {
            $tl = $engine->tech->getTech($t[$i]['wid'], $t[$i]['type']);
            if ($tl == -2) {
                $nl = 0;
            } else {
                $nl = $tl + 1;
            }
            query("UPDATE `" . $engine->server->prefix . "tdata` SET `t" . ($t[$i]['type'] % 10) . "`=? WHERE `wid`=?", array($nl, $t[$i]['wid']));
            query("DELETE FROM `" . $engine->server->prefix . "tqueue` WHERE `id`=?;", array($t[$i]['id']));
            $v = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `wid`=?", array($t[$i]['wid']))->fetch(PDO::FETCH_ASSOC);
            $p = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `uid`=?", array($v['owner']))->fetch(PDO::FETCH_ASSOC);
            $this->emitCache($p['uid'], $engine->tech->getResearch($t[$i]['wid']));
            $this->emitCache($p['uid'], $engine->tech->getResearchQueue($t[$i]['wid']));
            if (!empty($p['uid']) && isset($engine->quest)) {
                $engine->quest->recordProgress((int)$p['uid'], 'research', 1);
            }
            $engine->auto->emitEvent($p['uid'], array(
                "name" => "flashNotification",
                "data" => "42",
            ));
        }
    }

    public function trainComplete($wid = null) {
        global $engine;

        if ($wid === null) {
            $t = query("SELECT * FROM `" . $engine->server->prefix . "train` WHERE `next`<=?", array(time()))->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $t = query("SELECT * FROM `" . $engine->server->prefix . "train` WHERE `next`<=? AND `wid`=?", array(time(), $wid))->fetchAll(PDO::FETCH_ASSOC);
        }
        for ($i = 0; $i < count($t); $i++) {
            $unit = 0;
            $all_unit = 0;
            $last_unit = 0;
            $time = 0;
            $tsub = query("SELECT * FROM `" . $engine->server->prefix . "train_queue` WHERE `tid`=?", array($t[$i]['id']))->fetchAll(PDO::FETCH_ASSOC);
            foreach ($tsub as $value) {
                $all_unit += $value['amount'];
                $last_unit = 0;
                if ($time < 1) {
                    for ($l = 0; $l <= $value['amount']; $l++) {
                        if ($time < 1) {
                            $unit += 1;
                            $last_unit += 1;
                            $time += $value['duration'];
                        } else {
                            if ($value['amount'] - $last_unit == 0) {
                                query("DELETE FROM `" . $engine->server->prefix . "train_queue` WHERE `id`=?", array($value['id']));
                            } else {
                                query("UPDATE `" . $engine->server->prefix . "train_queue` SET `amount`=`amount`-? WHERE `id`=?", array($last_unit, $value['id']));
                            }
                            $l = $value['amount'];
                        }
                    }
                }
            }
            $p = $engine->account->getByVillage($t[$i]['wid']);
            if (!$p && $t[$i]['wid'] < 0) {
                $uid = abs((int)$t[$i]['wid']) - 10000;
                $p = $engine->account->getById($uid);
            }
            $unitSlot = ($t[$i]['type'] > 11) ? ((($t[$i]['type'] - 1) % 10) + 1) : $t[$i]['type'];
            $engine->unit->addUnit($t[$i]['wid'], $unitSlot, $unit);
            if ($all_unit == 0) {
                query("DELETE FROM `" . $engine->server->prefix . "train` WHERE `id`=?", array($t[$i]['id']));
            } else {
                query("UPDATE `" . $engine->server->prefix . "train` SET `next`=?,`start`=? WHERE `id`=?", array(time() + $time, time(), $t[$i]['id']));
            }
            if (!empty($p['uid'])) {
                $this->emitCache($p['uid'], $engine->unit->getTraining($t[$i]['wid']));
                $this->emitCache($p['uid'], $engine->unit->getStay($t[$i]['wid']));
                if ($unit > 0 && isset($engine->quest)) {
                    $engine->quest->recordProgress((int)$p['uid'], 'train', (int)$unit);
                }
            }
        }
    }

    private function freeSilver() {
        global $engine;
        if ($engine->auto->last['freeSilver'] + 60 < time()) {
            $engine->auto->last['freeSilver'] = time();
            $ps = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `online`=?", [1])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($ps as $p) {
                query("UPDATE `" . $engine->server->prefix . "user` SET `silver`=`silver`+50 WHERE `uid`=?", array($p['uid']));
                $this->emitCache($p['uid'], $engine->account->getAjax($p['uid']));
            }
        }
    }

    private function movement() {
        global $engine;

        $m = query("SELECT * FROM `" . $engine->server->prefix . "troop_move` WHERE `end`<=?", [time()])->fetchAll(PDO::FETCH_ASSOC);
        for ($i = 0; $i < count($m); $i++) {
            if ($m[$i]['type'] == "2") {
                $engine->move->reinforcement($m[$i]);
            } elseif ($m[$i]['type'] == "3") {
                $engine->move->attack($m[$i]);
            } elseif ($m[$i]['type'] == "4") {
                $engine->move->raid($m[$i]);
            } elseif ($m[$i]['type'] == "5") {
                $engine->move->reinforcement($m[$i]);
            } elseif ($m[$i]['type'] == "6") {
                $engine->move->spy($m[$i]);
            } elseif ($m[$i]['type'] == "7") {
                $engine->move->sendResource($m[$i]);
            } elseif ($m[$i]['type'] == "9") {
                $engine->move->reinforcement($m[$i]);
            } elseif ($m[$i]['type'] == "10") {
                $engine->move->settle($m[$i]);
            } elseif ($m[$i]['type'] == "20") {
                $engine->move->adventure($m[$i]);
            } elseif ($m[$i]['type'] == "27") {
                $engine->move->reinforcement($m[$i]);
            } elseif ($m[$i]['type'] == "33") {
                $engine->move->returnMerchant($m[$i]);
            } elseif ($m[$i]['type'] == "47") {
                $engine->move->attack($m[$i]);
            }
        }
    }

    public function procTreasuryTransformations() {
        global $engine;

        $vs = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `area`<=? AND (`area`<>? AND `area`<>?)", [time(), 0, -1])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($vs as $v) {
            $l = $engine->building->getLocation($v['wid'], 45)[0];

            query("UPDATE `{$engine->server->prefix}field` SET `type`=? WHERE `location`=? AND `wid`=?;", [27, $l, $v['wid']]);
            query("UPDATE `{$engine->server->prefix}village` SET `area`=? WHERE `wid`=?;", [-1, $v['wid']]);
            $engine->world->calInf($v['wid']);

            $this->emitCache($v['owner'], $engine->building->getBuilding(["wid" => $v['wid'], "location" => $l]));
            $this->emitCache($v['owner'], $engine->building->getBuildings($v['wid']));
            $this->emitCache($v['owner'], $engine->village->get($v['wid']));
            $this->emitEvent([
                "name" => "invalidateCache",
                "data" => "MapDetails:{$v['wid']}",
            ]);
            $this->emitEvent([
                "name" => "mapChanged",
                "data" => $v['wid'],
            ]);
        }
    }

    public function procAdventurePoint() {
        global $engine;

        $hs = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `advNext`<=?", [time()])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($hs as $h) {

            $next = time() + (min($h['advPoint'] * 600, 86400)) / $engine->server->speed_world;

            query("UPDATE `{$engine->server->prefix}hero` SET `advPoint`=`advPoint`+1,`advNext`=? WHERE `id`=?;", [$next, $h['id']]);
            $this->emitCache($h['owner'], $engine->hero->get($h['owner']));
        }
    }

    public function healthHero() {
        global $engine;

        $hs = query("SELECT `id`, `health`, `regen`, `lastupdate` FROM `{$engine->server->prefix}hero` WHERE `dead`=? AND `health`<100;", [0])->fetchAll(PDO::FETCH_ASSOC);
        $now = microtime(true);
        foreach ($hs as $h) {
            $hp = (float)$h['health'];
            $lastupdate = !empty($h['lastupdate']) ? (float)$h['lastupdate'] : $now;
            $hp = $hp + (($h['regen'] * $engine->server->speed_world / 86400) * ($now - $lastupdate));
            if ($hp > 100) {
                $hp = 100;
            }
            query("UPDATE `{$engine->server->prefix}hero` SET `health`=?,`lastupdate`=? WHERE `id`=?;", [$hp, $now, $h['id']]);

            /* if ($engine->server->speed_world >= 100)
              $timer = 10;
              else
              $timer = 120;
              if ($this->last['hpHero'] + $timer < time()) {
              $this->last['hpHero'] = time();
              $this->emitCache($h['owner'], $engine->hero->get($h['owner']));
              } */
        }
    }

    public function reviveHero() {
        global $engine;

        $hs = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `revive`<=? AND `revive`<>?", [time(), 0])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($hs as $h) {
            $engine->unit->addUnit($h['village'], 11, 1, $h['owner']);
            $engine->auto->emitCache($h['owner'], $engine->unit->getStay($h['village']));
            query("UPDATE `{$engine->server->prefix}hero` SET `revive`=?,`health`=?,`dead`=? WHERE `id`=?;", [0, 100, 0, $h['id']]);
            $this->emitCache($h['owner'], $engine->hero->get($h['owner']));
            $this->emitCache($h['owner'], $engine->quest->get('',$h['owner']));
            $this->emitCache($h['owner'], $engine->quest->giver($h['owner']));
        }
    }

    public function work() {
        global $engine;

        $now = time();
        $this->buildComplete();
        if (($this->last['procRes'] ?? 0) + 5 <= $now) {
            $this->last['procRes'] = $now;
            $this->procRes();
        }
        $this->researchComplete();
        $this->trainComplete();
        $this->movement();
        $this->procTreasuryTransformations();
        $this->procAdventurePoint();
        $this->healthHero();
        $this->reviveHero();
        $engine->celebrate->checkComplete();
        if (($this->last['auction'] ?? 0) + 5 <= $now) {
            $this->last['auction'] = $now;
            if (isset($engine->auction) && method_exists($engine->auction, 'processEndedAuctions')) {
                try {
                    $engine->auction->processEndedAuctions();
                } catch (Throwable $e) {}
            }
        }
        try {
            $engine->market->processTradeRoutes();
        } catch (Throwable $e) {}
        try {
            $engine->oasis->tickAnimals();
        } catch (Throwable $e) {}

        $this->freeSilver();

        if (isset($engine->botAi)) {
            try {
                $engine->botAi->tick();
            } catch (Throwable $e) {
                echo "BotAI Error: " . $e->getMessage() . "\n";
            }
        }

        echo "Work (" . time() . ")...\n";

        if ($engine->auto->last['pong'] + 120 < time()) {
            $engine->auto->last['pong'] = time();

            $user_online = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `online`=?", [1])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($user_online as $u) {
                $this->emitEvent($u['uid'], array(
                    "name" => "pong",
                    "data" => 1,
                ));
            }
        }
    }

}
