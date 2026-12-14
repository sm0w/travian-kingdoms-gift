<?php

class Oasis {

    private function ensureRankTable() {
        global $engine;
        // s1_oasis_rank exists in schema; safe guard
    }

    public function getMaxOasesForVillage($wid) {
        global $engine;
        $embassyLvl = (int)$engine->building->getTypeLevel($wid, 18);
        if ($embassyLvl >= 20) return 3;
        if ($embassyLvl >= 10) return 2;
        if ($embassyLvl >= 1) return 1;
        return 0;
    }

    public function getBonusForVillage($wid, $resType) {
        global $engine;
        $bonus = 0;
        try {
            $rows = query("SELECT `oasis` FROM `{$engine->server->prefix}oasis_rank` WHERE `village`=?", [$wid])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $detail = $engine->world->getMapDetail((int)$r['oasis']);
                if (!empty($detail['isOasis']) && !empty($detail['oasisBonus'][(string)$resType])) {
                    $bonus += (int)$detail['oasisBonus'][(string)$resType];
                }
            }
        } catch (Throwable $e) {}
        return $bonus;
    }

    public function getList($wid) {
        global $engine;

        $xy = $engine->world->id2xy($wid);
        $in = [];
        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);

        $assignedMap = [];
        try {
            $rRows = query("SELECT `oasis`, `player`, `village`, `rank` FROM `{$engine->server->prefix}oasis_rank`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rRows as $rr) {
                $assignedMap[(int)$rr['oasis']] = $rr;
            }
        } catch (Throwable $e) {}

        for ($x = -3; $x <= 3; $x++) {
            for ($y = -3; $y <= 3; $y++) {
                $id = $engine->world->xy2id($xy[0] + $x, $xy[1] + $y);
                $o = $engine->world->getMapDetail($id);
                if (!empty($o['isOasis'])) {
                    $asg = $assignedMap[(int)$id] ?? null;
                    $usedBy = $asg ? (int)$asg['village'] : 0;
                    $oRow = query("SELECT `owner` FROM `{$engine->server->prefix}oasis` WHERE `wid`=? LIMIT 1", [$id])->fetch(PDO::FETCH_ASSOC);
                    $ownerId = $oRow ? (int)$oRow['owner'] : 0;
                    $isWild = ($ownerId === 0 && $usedBy === 0);
                    $kingId = 0;
                    $kingdomId = 0;
                    if ($ownerId > 0) {
                        $uRow = query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$ownerId])->fetch(PDO::FETCH_ASSOC);
                        $kingdomId = $uRow ? (int)$uRow['kingdom'] : 0;
                    }
                    array_push($in, [
                        "villageId" => $id,
                        "type" => $o['oasisType'],
                        "isWild" => $isWild,
                        "coordsX" => $xy[0] + $x,
                        "coordsY" => $xy[1] + $y,
                        "usedByVillage" => $usedBy,
                        "myRank" => ($asg && (int)$asg['player'] === $uid) ? (int)$asg['rank'] : 1,
                        "kingdomId" => (string)$kingdomId,
                        "kingId" => (string)$kingId,
                        "kingdomInfluence" => $kingdomId > 0 ? 1 : 0,
                        "bonus" => $o['oasisBonus'],
                    ]);
                }
            }
        }

        return [
            "radius" => 3,
            "inReach" => $in
        ];
    }

    public function useOasis($villageId, $oasisId) {
        global $engine;
        $villageId = (int)$villageId;
        $oasisId = (int)$oasisId;
        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
        if ($uid <= 0 || $villageId <= 0 || $oasisId <= 0) {
            return ['ok' => false, 'error' => 'InvalidParameters'];
        }
        $vRow = query("SELECT `wid`, `owner` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$villageId])->fetch(PDO::FETCH_ASSOC);
        if (!$vRow || (int)$vRow['owner'] !== $uid) {
            return ['ok' => false, 'error' => 'NotVillageOwner'];
        }
        $vXy = $engine->world->id2xy($villageId);
        $oXy = $engine->world->id2xy($oasisId);
        if (abs($vXy[0] - $oXy[0]) > 3 || abs($vXy[1] - $oXy[1]) > 3) {
            return ['ok' => false, 'error' => 'OasisOutOfRange'];
        }
        $maxOases = $this->getMaxOasesForVillage($villageId);
        $curCount = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}oasis_rank` WHERE `village`=?", [$villageId])->fetchColumn();
        if ($curCount >= max(1, $maxOases)) {
            return ['ok' => false, 'error' => 'MaxOasesReached'];
        }

        $exists = query("SELECT `id` FROM `{$engine->server->prefix}oasis_rank` WHERE `oasis`=? AND `village`=? LIMIT 1", [$oasisId, $villageId])->fetch(PDO::FETCH_ASSOC);
        if (!$exists) {
            query("INSERT INTO `{$engine->server->prefix}oasis_rank` (`oasis`, `player`, `village`, `rank`, `point`) VALUES (?, ?, ?, 1, 10)", [$oasisId, $uid, $villageId]);
        }
        query("UPDATE `{$engine->server->prefix}oasis` SET `owner`=? WHERE `wid`=? AND (`owner`=0 OR `owner` IS NULL)", [$uid, $oasisId]);
        $engine->auto->procRes($villageId);
        return ['ok' => true];
    }

    public function clearOasis($villageId, $oasisId) {
        global $engine;
        $villageId = (int)$villageId;
        $oasisId = (int)$oasisId;
        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
        if ($uid <= 0 || $villageId <= 0 || $oasisId <= 0) {
            return ['ok' => false, 'error' => 'InvalidParameters'];
        }
        query("DELETE FROM `{$engine->server->prefix}oasis_rank` WHERE `oasis`=? AND `village`=? AND `player`=?", [$oasisId, $villageId, $uid]);
        $rem = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}oasis_rank` WHERE `oasis`=?", [$oasisId])->fetchColumn();
        if ($rem === 0) {
            query("UPDATE `{$engine->server->prefix}oasis` SET `owner`=0 WHERE `wid`=?", [$oasisId]);
        }
        $engine->auto->procRes($villageId);
        return ['ok' => true];
    }

    public function getVillagesWithInfluenceOnOasisForPlayer($oasisId, $playerId) {
        global $engine;
        $oasisId = (int)$oasisId;
        $playerId = (int)$playerId;
        $oXy = $engine->world->id2xy($oasisId);
        $vills = query("SELECT `wid`, `vname` FROM `{$engine->server->prefix}village` WHERE `owner`=?", [$playerId])->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($vills as $v) {
            $vXy = $engine->world->id2xy((int)$v['wid']);
            if (abs($vXy[0] - $oXy[0]) <= 3 && abs($vXy[1] - $oXy[1]) <= 3) {
                $out[] = [
                    'villageId' => (int)$v['wid'],
                    'villageName' => $v['vname'],
                    'rank' => 1,
                ];
            }
        }
        return $out;
    }

    public function getRank($wid) {
        global $engine;
        $ranks = query("SELECT * FROM `{$engine->server->prefix}oasis_rank` WHERE `oasis`=? ORDER BY `rank` ASC, `point` ASC", [$wid])->fetchAll(PDO::FETCH_ASSOC);
        return $ranks;
    }

    public function get($wid) {
        global $engine;
        $oasis = query("SELECT * FROM `{$engine->server->prefix}oasis` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
        return $oasis;
    }

    private $lastAnimalTick = 0;

    public function tickAnimals() {
        global $engine;
        $now = time();
        if ($now - $this->lastAnimalTick < 300) {
            return;
        }
        $this->lastAnimalTick = $now;
        try {
            $emptyOases = query(
                "SELECT o.`wid` FROM `{$engine->server->prefix}oasis` o
                 LEFT JOIN `{$engine->server->prefix}troop_stay` s ON s.`wid` = o.`wid`
                 WHERE (o.`owner` = 0 OR o.`owner` IS NULL) AND s.`id` IS NULL
                 LIMIT 5"
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($emptyOases as $eo) {
                $owid = (int)$eo['wid'];
                $u1 = mt_rand(2, 6);
                $u2 = mt_rand(1, 5);
                $u3 = mt_rand(0, 3);
                $tid = $engine->unit->createUnit($owid, [1 => $u1, 2 => $u2, 3 => $u3]);
                $engine->unit->addStay($owid, 0, $tid);
            }
        } catch (Throwable $e) {}
    }

}
