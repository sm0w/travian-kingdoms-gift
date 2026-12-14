<?php

class Market {

    public function get($wid = null) {
        global $engine;

        $owner = $engine->account->getByVillage($wid);

        $r = [
            "villageId" => $wid,
            "speed" => ($owner['tribe'] == 1) ? 16 : (($owner['tribe'] == 2) ? 24 : 12),
            "max" => $engine->building->getTypeLevel($wid, 17),
            "inTransport" => 0,
            "inOffers" => 0,
            "carry" => ($owner['tribe'] == 1) ? 500 : (($owner['tribe'] == 2) ? 750 : 1000),
        ];
        return $r;
    }

    public function getOffer($wid, $option = ["own" => false, "search" => 0, "offer" => 0, "rate" => 0, "start" => 0, "count" => 8]) {
        global $engine;
        !isset($option['own']) ? $option['own'] = false : '';

        $r = [];
        if ($option['own'])
            $offers = query("SELECT * FROM `{$engine->server->prefix}market` WHERE `wid`=?", [$wid]);
        else
            $offers = query("SELECT * FROM `{$engine->server->prefix}market` WHERE `wid`<>?", [$wid]);
        $offer_count = $offers->rowCount();
        $offers = $offers->fetchAll(PDO::FETCH_ASSOC);

        foreach ($offers as $offer) {
            $owner = $engine->account->getByVillage($offer['wid']);
            $duration = $engine->world->getDuration(16, $wid, $offer['wid']);

            if ($option['own']) {
                array_push($r, [
                    "name" => "TradeOffer:{$offer['id']}",
                    "data" => [
                        "offerId" => $offer['id'],
                        "villageId" => $offer['wid'],
                        "playerId" => $owner['uid'],
                        "playerName" => $owner['username'],
                        "offeredAmount" => $offer['gamt'],
                        "offeredResource" => $offer['gtype'],
                        "searchedAmount" => $offer['wamt'],
                        "searchedResource" => $offer['wtype'],
                        "duration" => $duration,
                        "maximumDuration" => round($offer['maxtime'] / 3600),
                        "limitDuration" => $offer['maxtime'] == 0 ? false : true,
                        "blockedMerchants" => "1",
                        "kingdomId" => $offer['kingdom'],
                        "limitKingdom" => $offer['kingdom'] == 0 ? false : true,
                    ]
                ]);
            } else {
                array_push($r, [
                    "offerId" => $offer['id'],
                    "villageId" => $offer['wid'],
                    "playerId" => $owner['uid'],
                    "playerName" => $owner['username'],
                    "offeredAmount" => $offer['gamt'],
                    "offeredResource" => $offer['gtype'],
                    "searchedAmount" => $offer['wamt'],
                    "searchedResource" => $offer['wtype'],
                    "duration" => $duration,
                    "maximumDuration" => round($offer['maxtime'] / 3600),
                    "limitDuration" => $offer['maxtime'] == 0 ? false : true,
                    "blockedMerchants" => "1",
                    "kingdomId" => $offer['kingdom'],
                    "limitKingdom" => $offer['kingdom'] == 0 ? false : true,
                ]);
            }
        }

        if ($option['own']) {
            return $r;
        } else {
            return [
                "countEntries" => $offer_count,
                "data" => $r,
            ];
        }
    }

    public function createOffer($wid, $offerAmount = 1, $offerType = 1, $searchAmount = 1, $searchType = 2, $onlyKingdom = false, $maxtime = 0) {
        global $engine;
        $engine->auto->procRes($wid);
        if ($offerType == 1)
            query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`-? WHERE `wid`=?", [$offerAmount, $wid]);
        elseif ($offerType == 2)
            query("UPDATE `{$engine->server->prefix}village` SET `clay`=`clay`-? WHERE `wid`=?", [$offerAmount, $wid]);
        elseif ($offerType == 3)
            query("UPDATE `{$engine->server->prefix}village` SET `iron`=`iron`-? WHERE `wid`=?", [$offerAmount, $wid]);
        elseif ($offerType == 4)
            query("UPDATE `{$engine->server->prefix}village` SET `crop`=`crop`-? WHERE `wid`=?", [$offerAmount, $wid]);
        query("INSERT INTO `{$engine->server->prefix}market` (`wid`,`gtype`,`gamt`,`wtype`,`wamt`,`maxtime`,`kingdom`,`merchant`) VALUES (?,?,?,?,?,?,?,?);", [$wid, $offerType, $offerAmount, $searchType, $searchAmount, $maxtime, $onlyKingdom ? 1 : 0, 1]);
    }

    public function cancelOffer($id) {
        global $engine;
        $offer = query("SELECT * FROM `{$engine->server->prefix}market` WHERE `id`=?", [$id])->fetch(PDO::FETCH_ASSOC);
        $engine->auto->procRes($offer['wid']);
        if ($offer['gtype'] == 1)
            query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`+? WHERE `wid`=?", [$offer['gamt'], $offer['wid']]);
        elseif ($offer['gtype'] == 2)
            query("UPDATE `{$engine->server->prefix}village` SET `clay`=`clay`+? WHERE `wid`=?", [$offer['gamt'], $offer['wid']]);
        elseif ($offer['gtype'] == 3)
            query("UPDATE `{$engine->server->prefix}village` SET `iron`=`iron`+? WHERE `wid`=?", [$offer['gamt'], $offer['wid']]);
        elseif ($offer['gtype'] == 4)
            query("UPDATE `{$engine->server->prefix}village` SET `crop`=`crop`+? WHERE `wid`=?", [$offer['gamt'], $offer['wid']]);
        query("DELETE FROM `{$engine->server->prefix}market` WHERE `id`=?", [$id]);
        return $offer['wid'];
    }

    public function acceptOffer($offerId, $buyerWid) {
        global $engine;
        $offer = query("SELECT * FROM `{$engine->server->prefix}market` WHERE `id`=?", [$offerId])->fetch(PDO::FETCH_ASSOC);
        if (!$offer) {
            return false;
        }

        $sellerWid = $offer['wid'];
        if ($sellerWid == $buyerWid) {
            return false;
        }

        $engine->auto->procRes($buyerWid);
        $engine->auto->procRes($sellerWid);

        $resNames = [1 => 'wood', 2 => 'clay', 3 => 'iron', 4 => 'crop'];
        $wRes = $resNames[$offer['wtype']];
        $gRes = $resNames[$offer['gtype']];

        $buyerRes = $engine->village->getVillageField($buyerWid, $wRes);
        if ($buyerRes < $offer['wamt']) {
            return false;
        }

        query("UPDATE `{$engine->server->prefix}village` SET `{$wRes}`=`{$wRes}`-? WHERE `wid`=?", [$offer['wamt'], $buyerWid]);
        query("UPDATE `{$engine->server->prefix}village` SET `{$gRes}`=`{$gRes}`+? WHERE `wid`=?", [$offer['gamt'], $buyerWid]);
        query("UPDATE `{$engine->server->prefix}village` SET `{$wRes}`=`{$wRes}`+? WHERE `wid`=?", [$offer['wamt'], $sellerWid]);
        query("DELETE FROM `{$engine->server->prefix}market` WHERE `id`=?", [$offerId]);

        $sellerUid = $engine->account->getByVillage($sellerWid, 'uid');
        if ($sellerUid) {
            $engine->auto->emitCache($sellerUid, $engine->village->get($sellerWid));
            $engine->auto->emitCache($sellerUid, [
                "name" => "Merchant:{$sellerWid}",
                "data" => $this->get($sellerWid),
            ]);
            $engine->auto->emitCache($sellerUid, [
                "name" => "Collection:TradeOffer:own:{$sellerWid}",
                "data" => [
                    "operation" => 1,
                    "cache" => $this->getOffer($sellerWid, ['own' => true]),
                ]
            ]);
        }

        return $sellerWid;
    }

    public function checkTarget($from, $to) {
        global $engine;

        $target = $engine->account->getByVillage($to);
        $owner = $engine->account->getByVillage($from);
        $duration = $engine->world->getDuration(($owner['tribe'] == 1) ? 16 : (($owner['tribe'] == 2) ? 24 : 12), $from, $to);
        $village = $engine->village->get($to, false);
        return [
            "playerId" => $target['uid'],
            "villageId" => $village['villageId'],
            "villageName" => $village['name'],
            "mayCreateRoute" => true,
            "duration" => $duration
        ];
    }

    public function send($from, $to, $recurrences, $res) {
        global $engine;

        $tid = $engine->unit->createUnit($from, [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0, 8 => 0, 9 => 0, 10 => 0, 11 => 0]);

        $owner = $engine->account->getByVillage($from);
        $duration = $engine->world->getDuration(($owner['tribe'] == 1) ? 16 : (($owner['tribe'] == 2) ? 24 : 12), $from, $to);
        $start = time();
        $end = $start + $duration;
        $p = $engine->account->getByVillage($from, 'uid');

        $params = array($from, $p, $to, 7, 0, 0, $start, $end, $tid, 1, json_encode($res));
        query("INSERT INTO `" . $engine->server->prefix . "troop_move` (`from`,`owner`,`to`,`type`,`spy`,`redeployHero`,`start`,`end`,`unit`,`merchant`,`data`) VALUES (?,?,?,?,?,?,?,?,?,?,?);", $params);

        // Decrease resources from village
        $engine->auto->procRes($from);
        query("UPDATE `" . $engine->server->prefix . "village` SET `wood`=`wood`-?,`clay`=`clay`-?,`iron`=`iron`-?,`crop`=`crop`-? WHERE `wid`=?", array($res[1], $res[2], $res[3], $res[4], $from));
        $engine->auto->emitCache($p, $engine->village->get($from));

        // Send data to source
        $us = $engine->account->getByVillage($from, 'uid');
        $engine->auto->emitCache($us, $engine->move->get($from));

        //Send data to target
        $ut = $engine->account->getByVillage($to, 'uid');
        $engine->auto->emitCache($ut, $engine->move->get($to));

        //Send flash notification
        $engine->auto->emitEvent($us, array(
            "name" => "flashNotification",
            "data" => "50",
        ));

        return $tid;
    }

    private function ensureTradeRouteTable() {
        global $engine;
        query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}trade_route` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `villageId` INT NOT NULL,
            `destVillageId` INT NOT NULL,
            `resources` TEXT NOT NULL,
            `times` INT NOT NULL DEFAULT 0,
            `minutesOffset` INT NOT NULL DEFAULT 0,
            `lastExecuted` INT NOT NULL DEFAULT 0,
            `nextExecution` INT NOT NULL DEFAULT 0,
            `merchants` INT NOT NULL DEFAULT 1,
            `duration` INT NOT NULL DEFAULT 0,
            `recurrences` INT NOT NULL DEFAULT 1,
            `status` TINYINT NOT NULL DEFAULT 1,
            INDEX `idx_vid` (`villageId`),
            INDEX `idx_next` (`status`, `nextExecution`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    private function computeNextRouteTime($timesMask, $minutesOffset, $afterTs = null) {
        $now = $afterTs ?? time();
        $mask = (int)$timesMask;
        $offSec = ((int)$minutesOffset) * 60;
        if ($mask <= 0) {
            return $now + 3600;
        }
        $todayBase = strtotime(date('Y-m-d 00:00:00', $now));
        for ($d = 0; $d <= 1; $d++) {
            for ($h = 0; $h < 24; $h++) {
                if (($mask & (1 << $h)) !== 0) {
                    $cand = $todayBase + ($d * 86400) + ($h * 3600) + $offSec;
                    if ($cand > $now + 30) {
                        return $cand;
                    }
                }
            }
        }
        return $now + 3600;
    }

    public function getTradeRoutes($wid) {
        global $engine;
        $this->ensureTradeRouteTable();
        $wid = (int)$wid;
        $rows = query("SELECT * FROM `{$engine->server->prefix}trade_route` WHERE `villageId`=? ORDER BY `id` ASC", [$wid])->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $row) {
            $res = json_decode($row['resources'], true) ?: ["1" => 0, "2" => 0, "3" => 0, "4" => 0];
            $out[] = [
                "name" => "TradeRoute:" . $row['id'],
                "data" => [
                    "id" => (int)$row['id'],
                    "villageId" => (int)$row['villageId'],
                    "destVillageId" => (int)$row['destVillageId'],
                    "resources" => $res,
                    "times" => (int)$row['times'],
                    "minutesOffset" => (int)$row['minutesOffset'],
                    "lastExecuted" => (int)$row['lastExecuted'],
                    "nextExecution" => (int)$row['nextExecution'],
                    "merchants" => (int)$row['merchants'],
                    "duration" => (int)$row['duration'],
                    "recurrences" => (int)$row['recurrences'],
                    "status" => (int)$row['status'],
                ]
            ];
        }
        return $out;
    }

    public function createTradeRoute($wid, $destWid, $resources, $times, $minutesOffset = 0, $recurrences = 1, $editId = 0) {
        global $engine;
        $this->ensureTradeRouteTable();
        $wid = (int)$wid;
        $destWid = (int)$destWid;
        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
        $vRow = query("SELECT `owner` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$wid])->fetch(PDO::FETCH_ASSOC);
        if (!$vRow || ($uid > 0 && (int)$vRow['owner'] !== $uid)) {
            return 0;
        }
        $resMap = [
            "1" => max(0, (int)($resources[1] ?? $resources['1'] ?? 0)),
            "2" => max(0, (int)($resources[2] ?? $resources['2'] ?? 0)),
            "3" => max(0, (int)($resources[3] ?? $resources['3'] ?? 0)),
            "4" => max(0, (int)($resources[4] ?? $resources['4'] ?? 0)),
        ];
        $sumRes = array_sum($resMap);
        $mInfo = $this->get($wid);
        $carry = max(1, (int)($mInfo['carry'] ?? 500));
        $merchants = max(1, (int)ceil($sumRes / $carry));
        $targetInfo = $this->checkTarget($wid, $destWid);
        $duration = (int)($targetInfo['duration'] ?? 600);
        $nextExec = $this->computeNextRouteTime($times, $minutesOffset);
        $resJson = json_encode($resMap);
        $editId = (int)$editId;
        if ($editId > 0) {
            query("UPDATE `{$engine->server->prefix}trade_route` SET `destVillageId`=?, `resources`=?, `times`=?, `minutesOffset`=?, `nextExecution`=?, `merchants`=?, `duration`=?, `recurrences`=? WHERE `id`=? AND `villageId`=?", [
                $destWid, $resJson, (int)$times, (int)$minutesOffset, $nextExec, $merchants, $duration, max(1, (int)$recurrences), $editId, $wid
            ]);
            return $editId;
        }
        query("INSERT INTO `{$engine->server->prefix}trade_route` (`villageId`, `destVillageId`, `resources`, `times`, `minutesOffset`, `lastExecuted`, `nextExecution`, `merchants`, `duration`, `recurrences`, `status`) VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?, 1)", [
            $wid, $destWid, $resJson, (int)$times, (int)$minutesOffset, $nextExec, $merchants, $duration, max(1, (int)$recurrences)
        ]);
        return (int)$engine->sql->lastInsertId();
    }

    public function changeTradeRouteStatus($id, $status) {
        global $engine;
        $this->ensureTradeRouteTable();
        $id = (int)$id;
        $row = query("SELECT `villageId`, `times`, `minutesOffset` FROM `{$engine->server->prefix}trade_route` WHERE `id`=? LIMIT 1", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$row) return 0;
        $st = (int)$status;
        $nextExec = ($st === 1) ? $this->computeNextRouteTime($row['times'], $row['minutesOffset']) : 0;
        query("UPDATE `{$engine->server->prefix}trade_route` SET `status`=?, `nextExecution`=IF(? > 0, ?, `nextExecution`) WHERE `id`=?", [$st, $nextExec, $nextExec, $id]);
        return (int)$row['villageId'];
    }

    public function deleteTradeRoute($id) {
        global $engine;
        $this->ensureTradeRouteTable();
        $id = (int)$id;
        $row = query("SELECT `villageId` FROM `{$engine->server->prefix}trade_route` WHERE `id`=? LIMIT 1", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$row) return 0;
        query("DELETE FROM `{$engine->server->prefix}trade_route` WHERE `id`=?", [$id]);
        return (int)$row['villageId'];
    }

    public function processTradeRoutes() {
        global $engine;
        $this->ensureTradeRouteTable();
        $now = time();
        $due = query("SELECT * FROM `{$engine->server->prefix}trade_route` WHERE `status`=1 AND `nextExecution`>0 AND `nextExecution`<=? LIMIT 20", [$now])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($due as $rt) {
            $nextExec = $this->computeNextRouteTime($rt['times'], $rt['minutesOffset'], $now);
            query("UPDATE `{$engine->server->prefix}trade_route` SET `lastExecuted`=?, `nextExecution`=? WHERE `id`=?", [$now, $nextExec, $rt['id']]);
            try {
                $res = json_decode($rt['resources'], true);
                if (is_array($res)) {
                    $this->send((int)$rt['villageId'], (int)$rt['destVillageId'], (int)$rt['recurrences'], [
                        1 => (int)($res['1'] ?? 0),
                        2 => (int)($res['2'] ?? 0),
                        3 => (int)($res['3'] ?? 0),
                        4 => (int)($res['4'] ?? 0),
                    ]);
                }
            } catch (Throwable $e) {}
        }
    }

}
