<?php

class Report {
    # Share Token : (report id) + (0 + {id of collection (เลข 1 หลัก)}[เลข 2 หลัก]) + (0 + {report token (เลข 6 หลัก)}[เลข 7 หลัก])
    //Report.DISPLAY_TYPE_SUPPORT = 1;
    //Report.DISPLAY_TYPE_TRADE = 2;
    //Report.DISPLAY_TYPE_ADVENTURE = 3;
    //Report.DISPLAY_TYPE_FIGHT = 4;
    //Report.DISPLAY_TYPE_SPY = 5;
    //Report.DISPLAY_TYPE_VISIT = 6;
    //Report.DISPLAY_TYPE_SUPPORT_ATTACKED = 7;
    //Report.DISPLAY_TYPE_TROOP_RELEASE = 8;
    //Report.DISPLAY_TYPE_ANIMALS_CAPTURE = 9;
    //Report.DISPLAY_TYPE_PRESTIGE = 10;
    //Report.DISPLAY_TYPE_FARMLIST_RAID = 11;
    //Report.DISPLAY_TYPE_FARMLIST_RAID_COMPLETE = 12;
    //Report.DISPLAY_TYPES_FIGHT = [
    //	Report.DISPLAY_TYPE_FIGHT,
    //	Report.DISPLAY_TYPE_SPY,
    //	Report.DISPLAY_TYPE_VISIT,
    //	Report.DISPLAY_TYPE_SUPPORT_ATTACKED,
    //	Report.DISPLAY_TYPE_ANIMALS_CAPTURE
    //];
    //Report.ADVENTURE_LOOT_TYPE_NOTHING = 0;
    //Report.ADVENTURE_LOOT_TYPE_RESOURCES = 3;
    //Report.ADVENTURE_LOOT_TYPE_SILVER = 4;
    //Report.ADVENTURE_LOOT_TYPE_TROOPS = 5;

    public function get($id, $collection = "own") {
        global $engine;

        $report_head = query("SELECT * FROM `{$engine->server->prefix}report_head` WHERE `ref`=?", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$report_head) {
            return ['header' => null, 'body' => null];
        }

        return [
            'header' => $this->getHead($id, $collection),
            'body' => $this->getBody($report_head['body'])
        ];
    }

    public function genRef($str) {
        return hash('crc32', $str . time()) . hash('crc32b', $this->genToken() . time() . $str) . hash('adler32', $str . time() . $this->genToken());
    }

    public function genToken() {
        return rand(0, 9) . rand(0, 9) . rand(0, 9) . rand(0, 9) . rand(0, 9) . rand(0, 9);
    }

    public function queryReports($collection = 'own', $start = 0, $count = 12, $filters = []) {
        global $engine;

        $prefix = $engine->server->prefix;
        $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
        if ($uid <= 0) {
            return ['reports' => [], 'total' => 0];
        }

        $start = max(0, (int)$start);
        $count = max(1, min(100, (int)$count));
        $collection = (string)$collection;
        if (!is_array($filters)) {
            $filters = [];
        }

        $typeFilters = [];
        $lastTime = null;
        $societyId = 0;
        $searchVillageId = 0;
        $searchPlayerId = 0;
        $searchName = '';

        foreach ($filters as $fItem) {
            if (is_numeric($fItem)) {
                $typeFilters[] = (int)$fItem;
            } elseif (is_array($fItem)) {
                if (isset($fItem['lastTime']) && is_numeric($fItem['lastTime'])) {
                    $lastTime = (int)$fItem['lastTime'];
                }
                if (isset($fItem['societyId']) && is_numeric($fItem['societyId'])) {
                    $societyId = (int)$fItem['societyId'];
                }
                if (isset($fItem['villageId']) && is_numeric($fItem['villageId'])) {
                    $searchVillageId = (int)$fItem['villageId'];
                }
                if (isset($fItem['playerId']) && is_numeric($fItem['playerId'])) {
                    $searchPlayerId = (int)$fItem['playerId'];
                }
                if (!empty($fItem['name']) && is_string($fItem['name'])) {
                    $searchName = trim($fItem['name']);
                }
            }
        }

        $where = [];
        $params = [];

        if ($collection === 'favorite') {
            $where[] = "`owner`=?";
            $where[] = "`favorite`=1";
            $params[] = $uid;
        } elseif ($collection === 'king' || $collection === 'king_minions') {
            $myKingdom = (int)query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetchColumn();
            if ($myKingdom <= 0) {
                return ['reports' => [], 'total' => 0];
            }
            $where[] = "(`owner` IN (SELECT `uid` FROM `{$prefix}user` WHERE `kingdom`=?) AND (`type` IN (4, 5) OR `collection` IN ('king', 'king_minions')))";
            $params[] = $myKingdom;
        } elseif ($collection === 'society') {
            $socIds = [];
            try {
                if ($societyId > 0) {
                    $isMember = query("SELECT `societyId` FROM `{$prefix}society_member` WHERE `societyId`=? AND `playerId`=? LIMIT 1", [$societyId, $uid])->fetchColumn();
                    if ($isMember) {
                        $socIds = [$societyId];
                    }
                } else {
                    $socIds = query("SELECT `societyId` FROM `{$prefix}society_member` WHERE `playerId`=?", [$uid])->fetchAll(PDO::FETCH_COLUMN);
                }
            } catch (Throwable $e) {
                $socIds = [];
            }
            if (empty($socIds)) {
                return ['reports' => [], 'total' => 0];
            }
            $socPlaceholders = implode(',', array_fill(0, count($socIds), '?'));
            $where[] = "(`owner` IN (SELECT `playerId` FROM `{$prefix}society_member` WHERE `societyId` IN ({$socPlaceholders})) AND (`type` IN (4, 5) OR `collection`='society'))";
            foreach ($socIds as $sId) {
                $params[] = (int)$sId;
            }
        } elseif ($collection === 'search') {
            $myKingdom = (int)query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetchColumn();
            if ($myKingdom > 0) {
                $where[] = "(`owner`=? OR (`owner` IN (SELECT `uid` FROM `{$prefix}user` WHERE `kingdom`=?) AND `type` IN (4, 5)))";
                $params[] = $uid;
                $params[] = $myKingdom;
            } else {
                $where[] = "`owner`=?";
                $params[] = $uid;
            }
            if ($searchVillageId > 0) {
                $where[] = "(`source_data` LIKE ? OR `target_data` LIKE ?)";
                $vPat = '%"villageId":' . $searchVillageId . '%';
                $params[] = $vPat;
                $params[] = $vPat;
            }
            if ($searchPlayerId > 0) {
                $where[] = "(`source_data` LIKE ? OR `target_data` LIKE ?)";
                $pPat = '%"playerId":' . $searchPlayerId . '%';
                $params[] = $pPat;
                $params[] = $pPat;
            }
            if ($searchName !== '') {
                $where[] = "(`source_data` LIKE ? OR `target_data` LIKE ?)";
                $nPat = '%' . $searchName . '%';
                $params[] = $nPat;
                $params[] = $nPat;
            }
        } else {
            // 'own'
            $where[] = "`owner`=?";
            $params[] = $uid;
        }

        if ($lastTime !== null) {
            $where[] = "CAST(`time` AS UNSIGNED) >= ?";
            $params[] = $lastTime;
        }

        $whereSql = implode(' AND ', $where);

        if (empty($typeFilters)) {
            $total = (int)query("SELECT COUNT(*) FROM `{$prefix}report_head` WHERE {$whereSql}", $params)->fetchColumn();
            $rhs = query("SELECT `ref` FROM `{$prefix}report_head` WHERE {$whereSql} ORDER BY CAST(`time` AS UNSIGNED) DESC, `id` DESC LIMIT {$start},{$count}", $params)->fetchAll(PDO::FETCH_ASSOC);
            $r = [];
            foreach ($rhs as $rh) {
                $head = $this->getHead($rh['ref'], $collection);
                if ($head !== null) {
                    $r[] = $head;
                }
            }
            return ['reports' => $r, 'total' => $total];
        }

        // When notificationType filters are active, evaluate headers so attacker/defender/spy subtypes match accurately
        $rhs = query("SELECT `ref` FROM `{$prefix}report_head` WHERE {$whereSql} ORDER BY CAST(`time` AS UNSIGNED) DESC, `id` DESC LIMIT 500", $params)->fetchAll(PDO::FETCH_ASSOC);
        $matched = [];
        $wantShared = in_array(64, $typeFilters, true) || in_array(60, $typeFilters, true) || in_array(61, $typeFilters, true) || in_array(63, $typeFilters, true);
        foreach ($rhs as $rh) {
            $head = $this->getHead($rh['ref'], $collection);
            if ($head === null) continue;
            $nType = (int)($head['notificationType'] ?? 0);
            $isSharedMatch = ($wantShared && !empty($head['sharedBy']));
            if ($isSharedMatch || in_array($nType, $typeFilters, true)) {
                $matched[] = $head;
            }
        }
        return [
            'reports' => array_slice($matched, $start, $count),
            'total' => count($matched),
        ];
    }

    public function getLast($collection = 'own', $start = 0, $count = 12, $filters = []) {
        $res = $this->queryReports($collection, $start, $count, $filters);
        return $res['reports'];
    }

    public function add($type, $owner, $source, $target, $detail, $modules) {
        global $engine;
        // ##############################
        //  Body of report
        // ##############################
        $tokenb = $this->genRef('body:' . $type);

        $params = [$tokenb, $owner, json_encode($source), json_encode($target), json_encode($detail), json_encode($modules['attacker']), json_encode($modules['defender']), json_encode($modules['support']), time()];
        query("INSERT INTO `{$engine->server->prefix}report_body` (`ref`,`owner`,`source_data`,`target_data`,`detail_data`,`module_source`,`module_target`,`module_support`,`time`) VALUES (?,?,?,?,?,?,?,?,?)", $params);

        // ##############################
        //  Head of report
        // ##############################
        $tokenh = $this->genRef('head:' . $type);
        $params = [$tokenh, $owner, $tokenb, 'own', $type, $this->genToken(), json_encode($source), json_encode($target), json_encode($detail), time()];
        query("INSERT INTO `{$engine->server->prefix}report_head` (`ref`,`owner`,`body`,`collection`,`type`,`token`,`source_data`,`target_data`,`detail_data`,`time`) VALUES (?,?,?,?,?,?,?,?,?,?)", $params);

        return $tokenh;
    }

    public function getHead($id, $collectionOverride = null) {
        global $engine;

        $report = query("SELECT * FROM `{$engine->server->prefix}report_head` WHERE `ref`=?", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$report) {
            return null;
        }
        $report['source_data'] = json_decode($report['source_data'], true) ?: [];
        $report['target_data'] = json_decode($report['target_data'], true) ?: [];
        $report['detail_data'] = json_decode($report['detail_data'], true) ?: [];
        $effectiveColl = $collectionOverride ?: ($report['collection'] ?: 'own');
        $curUid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);

        if ($report['type'] == "3") {
            $p = $engine->account->getById($report['source_data']['playerId']);
            $p['kingdom'] != 0 ? $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$p['kingdom']])->fetch(PDO::FETCH_ASSOC) : $k = ['id' => 0, 'tag' => ''];

            $r = [
                "_id" => [
                    "\$id" => $id,
                ],
                "bodyId" => [
                    "\$id" => $report['body'],
                ],
                "time" => $report['time'],
                "collection" => $effectiveColl,
                "notificationType" => 21,
                "displayType" => (int) $report['type'],
                "securityCode" => $report['token'],
                "sourceId" => $report['source_data']['villageId'],
                "sourceName" => $report['source_data']['villageName'],
                "sourcePlayerId" => $report['source_data']['playerId'],
                "sourcePlayerName" => $report['source_data']['playerName'],
                "sourceKingdomId" => $k['id'],
                "sourceKingdomTag" => $k['tag'],
                'neededRights' => $report['detail_data']['neededRights'],
                'won' => $report['detail_data']['won'],
                'loot' => $report['detail_data']['loot'],
            ];
        } elseif ($report['type'] == "4" || $report['type'] == "5") {

            $p = !empty($report['source_data']['playerId']) ? $engine->account->getById($report['source_data']['playerId']) : null;
            $k = ($p && !empty($p['kingdom'])) ? (query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$p['kingdom']])->fetch(PDO::FETCH_ASSOC) ?: ['id' => 0, 'tag' => '']) : ['id' => 0, 'tag' => ''];

            $pt = !empty($report['target_data']['playerId']) ? $engine->account->getById($report['target_data']['playerId']) : null;
            $kt = ($pt && !empty($pt['kingdom'])) ? (query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$pt['kingdom']])->fetch(PDO::FETCH_ASSOC) ?: ['id' => 0, 'tag' => '']) : ['id' => 0, 'tag' => ''];

            $isSpy = ($report['type'] == "5");
            $ownRole = ((int)$report['owner'] === (int)($report['source_data']['playerId'] ?? -1)) ? "attacker" : "defender";
            $bountyArr = $report['detail_data']['bounty'] ?? ['wood' => 0, 'clay' => 0, 'iron' => 0, 'crop' => 0];
            $attSum = (int)($report['detail_data']['final']['attacker']['sum'] ?? 0);
            $attLoss = (int)($report['detail_data']['final']['attacker']['loss'] ?? 0);
            $defSum = (int)($report['detail_data']['final']['defender']['sum'] ?? 0);
            $defLoss = (int)($report['detail_data']['final']['defender']['loss'] ?? 0);

            if ($isSpy) {
                if ($ownRole === 'attacker') {
                    $notifType = ($attSum > 0 && $attLoss >= $attSum) ? 17 : ($attLoss > 0 ? 16 : 15);
                } else {
                    $notifType = ($attSum > 0 && $attLoss >= $attSum) ? 18 : 19;
                }
            } else {
                if ($ownRole === 'attacker') {
                    $notifType = ($attSum == 0 || $attLoss >= $attSum) ? 3 : ($attLoss > 0 ? 2 : 1);
                } else {
                    if ($defLoss > 0 && $defLoss >= $defSum) {
                        $notifType = 6;
                    } elseif ($defSum == 0 && ($attSum == 0 || $attLoss < $attSum)) {
                        $notifType = 7;
                    } elseif ($defLoss > 0) {
                        $notifType = 5;
                    } else {
                        $notifType = 4;
                    }
                }
            }

            $r = [
                "_id" => [
                    "\$id" => $id,
                ],
                "bodyId" => [
                    "\$id" => $report['body'],
                ],
                "time" => $report['time'],
                "notificationType" => $notifType,
                "displayType" => (int) $report['type'],
                "neededRights" => 0,
                "otherKingdomId" => 0,
                "collection" => $effectiveColl,
                "ownRole" => $ownRole,
                "securityCode" => $report['token'],
                "attackType" => (int)($report['detail_data']['attackType'] ?? ($isSpy ? 6 : 3)),
                "attackerTroopSum" => $report['detail_data']['final']['attacker']['sum'] ?? 0,
                "attackerTroopLossSum" => $report['detail_data']['final']['attacker']['loss'] ?? 0,
                "defenderTroopSum" => $report['detail_data']['final']['defender']['sum'] ?? 0,
                "defenderTroopLossSum" => $report['detail_data']['final']['defender']['loss'] ?? 0,
                "playerId" => $report['owner'],
                "sourceId" => $report['source_data']['villageId'],
                "sourceName" => $report['source_data']['villageName'],
                "sourcePlayerId" => $report['source_data']['playerId'],
                "sourcePlayerName" => $report['source_data']['playerName'],
                "sourceTribeId" => $report['source_data']['tribeId'],
                "sourceKingdomId" => $k['id'],
                "sourceKingdomTag" => $k['tag'],
                "destId" => $report['target_data']['villageId'],
                "destName" => $report['target_data']['villageName'],
                "destPlayerId" => $report['target_data']['playerId'],
                "destPlayerName" => $report['target_data']['playerName'],
                "destTribeId" => $report['target_data']['tribeId'],
                "destKingdomId" => $kt['id'],
                "destKingdomTag" => $kt['tag'],
                "destType" => 1,
                "destX" => $report['target_data']['coordinates']['x'] ?? 0,
                "destY" => $report['target_data']['coordinates']['y'] ?? 0,
                "troopId" => $report['source_data']['troopId'] ?? 0,
                "bounty" => ($bountyArr['wood'] ?? 0) + ($bountyArr['clay'] ?? 0) + ($bountyArr['iron'] ?? 0) + ($bountyArr['crop'] ?? 0),
                "capacity" => $report['detail_data']['capacity'] ?? 0,
            ];
            if ($curUid > 0 && (int)$report['owner'] !== $curUid) {
                $r['sharedBy'] = (int)$report['owner'];
            }
        }

        return $r ?? null;
    }

    public function getBody($id) {
        global $engine;
        $report = query("SELECT * FROM `{$engine->server->prefix}report_body` WHERE `ref`=?", [$id])->fetch(PDO::FETCH_ASSOC);
        $head = query("SELECT * FROM `{$engine->server->prefix}report_head` WHERE `body`=?", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$report || !$head) {
            return null;
        }

        if ($head['type'] == "3") {
            $report['source_data'] = json_decode($report['source_data'], true);
            $report['detail_data'] = json_decode($report['detail_data'], true);

            $p = $engine->account->getById($report['source_data']['playerId']);
            $p['kingdom'] != 0 ? $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$p['kingdom']])->fetch(PDO::FETCH_ASSOC) : $k = ['id' => 0, 'tag' => ''];

            $r = [
                "_id" => [
                    "\$id" => $id,
                ],
                'time' => $report['time'],
                'sourceId' => $report['source_data']['villageId'],
                'sourceName' => $report['source_data']['villageName'],
                'sourcePlayerId' => $report['source_data']['playerId'],
                'sourcePlayerName' => $report['source_data']['playerName'],
                'sourceKingdomId' => $k['id'],
                'sourceKingdomTag' => $k['tag'],
                'tribeId' => $report['source_data']['tribeId'],
                'xp' => $report['detail_data']['xp'],
                'hp' => $report['detail_data']['hp'],
                'won' => $report['detail_data']['won'],
                'loot' => $report['detail_data']['loot'],
                "modules" => [],
                "originalTroops" => [
                    1 => 0,
                    2 => 0,
                    3 => 0,
                    4 => 0,
                    5 => 0,
                    6 => 0,
                    7 => 0,
                    8 => 0,
                    9 => 0,
                    10 => 0,
                    11 => 1,
                ]
            ];
        } elseif ($head['type'] == "4" || $head['type'] == "5") {
            $report['source_data'] = json_decode($report['source_data'], true);
            $report['target_data'] = json_decode($report['target_data'], true);
            $report['detail_data'] = json_decode($report['detail_data'], true);
            $report['module_source'] = json_decode($report['module_source'], true);
            $report['module_target'] = json_decode($report['module_target'], true);
            $report['module_support'] = json_decode($report['module_support'], true);

            $p = !empty($report['source_data']['playerId']) ? $engine->account->getById($report['source_data']['playerId']) : null;
            $k = ($p && !empty($p['kingdom'])) ? (query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$p['kingdom']])->fetch(PDO::FETCH_ASSOC) ?: ['id' => 0, 'tag' => '']) : ['id' => 0, 'tag' => ''];

            $pt = !empty($report['target_data']['playerId']) ? $engine->account->getById($report['target_data']['playerId']) : null;
            $kt = ($pt && !empty($pt['kingdom'])) ? (query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$pt['kingdom']])->fetch(PDO::FETCH_ASSOC) ?: ['id' => 0, 'tag' => '']) : ['id' => 0, 'tag' => ''];

            $modules = [];
            if (!empty($report['module_source'])) {
                array_push($modules, $report['module_source']);
            }
            if (!empty($report['module_target'])) {
                array_push($modules, $report['module_target']);
            }
            if (is_array($report['module_support'])) {
                foreach ($report['module_support'] as $support) {
                    if (!empty($support)) {
                        array_push($modules, $support);
                    }
                }
            }
            if (!empty($report['detail_data']['extraModules']) && is_array($report['detail_data']['extraModules'])) {
                foreach ($report['detail_data']['extraModules'] as $extraMod) {
                    if (!empty($extraMod)) {
                        array_push($modules, $extraMod);
                    }
                }
            }
            $ownRole = ((int)$report['owner'] === (int)($report['source_data']['playerId'] ?? -1)) ? "attacker" : "defender";
            $bountyArr = $report['detail_data']['bounty'] ?? ['wood' => 0, 'clay' => 0, 'iron' => 0, 'crop' => 0];
            $r = [
                "_id" => [
                    "\$id" => $id,
                ],
                "time" => $report['time'],
                "duration" => 60,
                "otherKingdomId" => 0,
                "ownRole" => $ownRole,
                "attackType" => (int)($report['detail_data']['attackType'] ?? ($head['type'] == "5" ? 6 : 3)),
                "playerId" => $report['owner'],
                "sourceId" => $report['source_data']['villageId'],
                "sourceName" => $report['source_data']['villageName'],
                "sourcePlayerId" => $report['source_data']['playerId'],
                "sourcePlayerName" => $report['source_data']['playerName'],
                "sourceTribeId" => $report['source_data']['tribeId'],
                "sourceKingdomId" => $k['id'],
                "sourceKingdomTag" => $k['tag'],
                "destId" => $report['target_data']['villageId'],
                "destName" => $report['target_data']['villageName'],
                "destPlayerId" => $report['target_data']['playerId'],
                "destPlayerName" => $report['target_data']['playerName'],
                "destTribeId" => $report['target_data']['tribeId'],
                "destKingdomId" => $kt['id'],
                "destKingdomTag" => $kt['tag'],
                "destType" => 1,
                "destX" => $report['target_data']['coordinates']['x'] ?? 0,
                "destY" => $report['target_data']['coordinates']['y'] ?? 0,
                "troopId" => 1,
                "supply" => 119,
                "bounty" => [
                    1 => $bountyArr['wood'] ?? 0,
                    2 => $bountyArr['clay'] ?? 0,
                    3 => $bountyArr['iron'] ?? 0,
                    4 => $bountyArr['crop'] ?? 0,
                ],
                "capacity" => $report['detail_data']['capacity'] ?? 0,
                "stolenGoods" => null,
                "treasures" => $report['detail_data']['treasures'] ?? null,
                "tributeBounty" => null,
                "victoryPoints" => null,
                "modules" => $modules,
            ];
        }
        return $r;
    }

}
