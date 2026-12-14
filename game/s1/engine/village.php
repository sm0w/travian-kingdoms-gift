<?php

/*
 * Develop by Phumin Chanthalert from Thailand
 * Facebook : http://fb.com/phoomin2012
 * Tel. : 091-8585234 (Thai mobile)
 * Copy Rigth © Phumin Chanthalert.
 */

class Village {

    public $data = null;
    public $select = '';
    public $current = null;

    public function getAll($id, $head = true) {
        global $engine;
        if ($id == "own") {
            $id = $_SESSION[$engine->server->prefix . 'uid'];
        }
        $v = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `owner`=?", array($id))->fetchAll(PDO::FETCH_ASSOC);
        $editheBonus = 1.0;
        try {
            $edRow = query("SELECT `level` FROM `{$engine->server->prefix}champion` WHERE `villageId`=? AND `type`=3 LIMIT 1", [$id])->fetch(PDO::FETCH_ASSOC);
            if ($edRow) {
                $editheBonus += ((5 + ((int)$edRow['level'] * 5)) / 100.0);
            }
        } catch (Throwable $e) {}
        $plusMult = (((int)($p['plus'] ?? 0) === -1 || (int)($p['plus'] ?? 0) > time()) ? 1.25 : 1.0) * $editheBonus;

        $r = array();
        for ($i = 0; $i < count($v); $i++) {
            array_push($r, $this->get($v[$i]['wid'], $head));
        }
        return $r;
    }

    public function getById($id) {
        global $engine;
        $v = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `wid`=?", array($id))->fetch(PDO::FETCH_ASSOC);
        return $v;
    }

    public function get($id, $head = true) {
        global $engine;
        $v = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `wid`=?", array($id))->fetch(PDO::FETCH_ASSOC);
        $p = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `uid`=?", array($v['owner']))->fetch(PDO::FETCH_ASSOC);
        $k = query("SELECT * FROM `" . $engine->server->prefix . "kingdom` WHERE `id`=?", array($p['kingdom']))->fetch(PDO::FETCH_ASSOC);

        $treasuresUsable = (int)$engine->building->BuildingEffect(27, $engine->building->getTypeLevel($v['wid'], 27));
        $activeTreasures = 0;
        if ($treasuresUsable > 0 && !empty($p['uid'])) {
            $totTr = (int)query("SELECT COALESCE(SUM(`amount`), 0) FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `type`=120", [$p['uid']])->fetchColumn();
            $activeTreasures = min($treasuresUsable, $totTr);
        }

        // Real Tribute accumulation for governor villages inside a kingdom
        $kingUid = !empty($k['king']) ? (int)$k['king'] : 0;
        $allowTrib = isset($v['allowTributeCollection']) ? (int)$v['allowTributeCollection'] : 1;
        $tribArr = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
        $tribCap = max(800, (int)round($v['maxstore'] * 0.25));
        $tribProd = 0;
        $lastFetch = !empty($v['lastTributeFetch']) ? (int)$v['lastTributeFetch'] : (!empty($v['settled']) ? (int)$v['settled'] : (time() - 1800));
        $rulesCfg = class_exists('GameRulesConfig') ? GameRulesConfig::get($engine->server->prefix) : [];
        $tribRate = max(0.0, min(0.80, ((float)($rulesCfg['balancing']['tribute_percent'] ?? 20)) / 100.0));
        if ($kingUid > 0 && (int)($p['uid'] ?? 0) !== $kingUid && $allowTrib === 1) {
            $elapsedTrib = max(0, time() - $lastFetch);
            $pw = max(0.0, (float)$v['pwood']);
            $pc = max(0.0, (float)$v['pclay']);
            $pi = max(0.0, (float)$v['piron']);
            $tribProd = (int)round(($pw + $pc + $pi) * $tribRate);
            $tribArr[1] = min($tribCap, (int)floor(($pw * $tribRate / 3600.0) * $elapsedTrib));
            $tribArr[2] = min($tribCap, (int)floor(($pc * $tribRate / 3600.0) * $elapsedTrib));
            $tribArr[3] = min($tribCap, (int)floor(($pi * $tribRate / 3600.0) * $elapsedTrib));
            $tribArr[4] = 0;
        }

        $editheBonus = 1.0;
        try {
            $edRow = query("SELECT `level` FROM `{$engine->server->prefix}champion` WHERE `villageId`=? AND `type`=3 LIMIT 1", [$id])->fetch(PDO::FETCH_ASSOC);
            if ($edRow) {
                $editheBonus += ((5 + ((int)$edRow['level'] * 5)) / 100.0);
            }
        } catch (Throwable $e) {}
        $plusMult = (((int)($p['plus'] ?? 0) === -1 || (int)($p['plus'] ?? 0) > time()) ? 1.25 : 1.0) * $editheBonus;

        $r = array(
            'name' => 'Village:' . $id,
            'data' => array(
                'villageId' => $id,
                'playerId' => $p['uid'] ?? 0,
                'name' => $v['vname'],
                'tribeId' => $p['tribe'] ?? 1,
                'belongsToKing' => $kingUid,
                'belongsToKingdom' => !empty($k['id']) ? $k['id'] : 0,
                'type' => ($v['town'] == 0 ? (($v['capitel'] == 1) ? 1 : 0) : (($v['capitel'] == 1) ? 3 : 2)),
                'population' => $v['pop'],
                'coordinates' => array(
                    'x' => $engine->world->id2xy($v['wid'])[0],
                    'y' => $engine->world->id2xy($v['wid'])[1],
                ),
                'isMainVillage' => ($v['capitel'] == 1) ? true : false,
                'isTown' => ($v['town'] == 0 ? false : true),
                'supplyBuildings' => $v['pop'],
                'supplyTroops' => (string)$engine->unit->getVillageSupply($v['wid']),
                'production' => array(
                    1 => $v['pwood'],
                    2 => $v['pclay'],
                    3 => $v['piron'],
                    4 => $v['pcrop'],
                ),
                'storage' => array(
                    1 => $v['wood'],
                    2 => $v['clay'],
                    3 => $v['iron'],
                    4 => $v['crop'],
                ),
                'treasureResourceBonus' => (string)$activeTreasures,
                'treasuresUsable' => $treasuresUsable,
                'treasures' => (string)$activeTreasures,
                'treasury' => array(
                    1 => '0',
                    2 => '0',
                    3 => '0',
                    4 => '0',
                ),
                'storageCapacity' => array(
                    1 => round($v['maxstore'] * $plusMult),
                    2 => round($v['maxstore'] * $plusMult),
                    3 => round($v['maxstore'] * $plusMult),
                    4 => round($v['maxcrop'] * $plusMult),
                ),
                'usedControlPoints' => $v['settler_used'],
                'availableControlPoints' => $v['settler'],
                'culturePoints' => $p['cp'] ?? 0,
                'culturePointProduction' => $v['cp'],
                'celebrationType' => (string) (isset($v['celebrationType']) && isset($v['celebrationEnd']) && $v['celebrationEnd'] > time() ? $v['celebrationType'] : '0'),
                'celebrationEnd' => (string) (isset($v['celebrationEnd']) && $v['celebrationEnd'] > time() ? $v['celebrationEnd'] : '0'),
                'acceptance' => isset($v['acceptance']) ? (int)round((float)$v['acceptance']) : 100,
                'acceptanceProduction' => (string)round((max(1, max((int)$engine->building->getTypeLevel($v['wid'], 25), (int)$engine->building->getTypeLevel($v['wid'], 26))) * max(1, (int)$engine->server->speed_world)) / 3600, 5),
                'tributes' => $tribArr,
                'tributeCollectorPlayerId' => $kingUid,
                'tributesCapacity' => (string)$tribCap,
                'tributeTreasures' => 0,
                'tributeProduction' => $tribProd,
                'tributeTime' => (string)$lastFetch,
                'tributesRequiredToFetch' => 50,
                'realTributePercent' => $tribRate,
                'protectionGranted' => (!empty($p['protection']) && (int)$p['protection'] > time()) ? '1' : '0',
                'allowTributeCollection' => $allowTrib,
            ),
        );
        if ($head) {
            return $r;
        } else {
            return $r['data'];
        }
    }

    public function getAllPop($uid) {
        global $engine;
        $data = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `owner`=?;", array($uid))->fetchAll();
        $pop = 0;
        foreach ($data as $v) {
            $pop += $v['pop'];
        }
        return $pop;
    }

    public function LoadData($uid = null) {
        global $engine;
        if ($uid === null) {
            $uid = $_SESSION[$engine->server->prefix . 'uid'];
        }

        $data = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `owner`=?;", array($uid))->fetchAll();

        if (!isset($_COOKIE['village'])) {
            if (count($data) > 0) {
                setcookie("village", $data[0]['wid'], 0, "/");
                $_COOKIE['village'] = $data[0]['wid'];
            } else {
                setcookie("village", 0, 0, "/");
                $_COOKIE['village'] = 0;
            }
        }

        $this->data = $data;
        for ($i = 0; $i < count($this->data); $i += 1) {
            $engine->auto->procRes($this->data[$i]['wid']);
            if ($this->data[$i]['wid'] == $_COOKIE['village']) {
                $this->current = $this->data[$i];
            }
        }
    }

    public function changeName($post) {
        global $engine;
        if (query("UPDATE `" . $engine->server->prefix . "village` SET `vname`=? WHERE `wid`=?;", array($post['name'], $post['wid']))) {
            return true;
        } else {
            return false;
        }
    }

    public function createVillage($uid, $username = null, $wid = null, $name = null, $pop = null, $option = []) {
        global $engine;
        if ($wid === null) {
            $wid = $engine->world->bestPosition();
        }
        $wdata = $engine->world->getMapDetail($wid);
        if ($wid < 0) {
            $wdata['resType'] = "4446";
        }

        if ($wdata['resType'] == "4446") {
            $engine->building->createBuilding($wid, 1, 1, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 1, 0, 3);
            $engine->building->createBuilding($wid, 4, 3, 0, 3);
            $engine->building->createBuilding($wid, 5, 2, 0, 3);
            $engine->building->createBuilding($wid, 6, 2, 0, 3);
            $engine->building->createBuilding($wid, 7, 3, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 3, 0, 3);
            $engine->building->createBuilding($wid, 11, 3, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 1, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 1, 0, 3);
            $engine->building->createBuilding($wid, 18, 2, 0, 3);
        } elseif ($wdata['resType'] == "11115") {
            $engine->building->createBuilding($wid, 1, 4, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 1, 0, 3);
            $engine->building->createBuilding($wid, 4, 3, 0, 3);
            $engine->building->createBuilding($wid, 5, 4, 0, 3);
            $engine->building->createBuilding($wid, 6, 4, 0, 3);
            $engine->building->createBuilding($wid, 7, 4, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 4, 0, 3);
            $engine->building->createBuilding($wid, 11, 4, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 4, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 4, 0, 3);
            $engine->building->createBuilding($wid, 18, 4, 0, 3);
        } elseif ($wdata['resType'] == "3339") {
            $engine->building->createBuilding($wid, 1, 4, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 1, 0, 3);
            $engine->building->createBuilding($wid, 4, 4, 0, 3);
            $engine->building->createBuilding($wid, 5, 4, 0, 3);
            $engine->building->createBuilding($wid, 6, 2, 0, 3);
            $engine->building->createBuilding($wid, 7, 3, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 3, 0, 3);
            $engine->building->createBuilding($wid, 11, 3, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 1, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 1, 0, 3);
            $engine->building->createBuilding($wid, 18, 2, 0, 3);
        } elseif ($wdata['resType'] == "3456") {
            $engine->building->createBuilding($wid, 1, 3, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 1, 0, 3);
            $engine->building->createBuilding($wid, 4, 3, 0, 3);
            $engine->building->createBuilding($wid, 5, 2, 0, 3);
            $engine->building->createBuilding($wid, 6, 2, 0, 3);
            $engine->building->createBuilding($wid, 7, 3, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 3, 0, 3);
            $engine->building->createBuilding($wid, 11, 3, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 1, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 1, 0, 3);
            $engine->building->createBuilding($wid, 18, 2, 0, 3);
        } elseif ($wdata['resType'] == "4536") {
            $engine->building->createBuilding($wid, 1, 1, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 1, 0, 3);
            $engine->building->createBuilding($wid, 4, 2, 0, 3);
            $engine->building->createBuilding($wid, 5, 2, 0, 3);
            $engine->building->createBuilding($wid, 6, 2, 0, 3);
            $engine->building->createBuilding($wid, 7, 3, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 3, 0, 3);
            $engine->building->createBuilding($wid, 11, 3, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 1, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 1, 0, 3);
            $engine->building->createBuilding($wid, 18, 2, 0, 3);
        } elseif ($wdata['resType'] == "5346") {
            $engine->building->createBuilding($wid, 1, 1, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 1, 0, 3);
            $engine->building->createBuilding($wid, 4, 3, 0, 3);
            $engine->building->createBuilding($wid, 5, 1, 0, 3);
            $engine->building->createBuilding($wid, 6, 2, 0, 3);
            $engine->building->createBuilding($wid, 7, 3, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 3, 0, 3);
            $engine->building->createBuilding($wid, 11, 3, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 1, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 1, 0, 3);
            $engine->building->createBuilding($wid, 18, 2, 0, 3);
        } elseif ($wdata['resType'] == "4437") {
            $engine->building->createBuilding($wid, 1, 1, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 4, 0, 3);
            $engine->building->createBuilding($wid, 4, 1, 0, 3);
            $engine->building->createBuilding($wid, 5, 2, 0, 3);
            $engine->building->createBuilding($wid, 6, 2, 0, 3);
            $engine->building->createBuilding($wid, 7, 3, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 3, 0, 3);
            $engine->building->createBuilding($wid, 11, 3, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 1, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 1, 0, 3);
            $engine->building->createBuilding($wid, 18, 2, 0, 3);
        } elseif ($wdata['resType'] == "3447") {
            $engine->building->createBuilding($wid, 1, 3, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 4, 0, 3);
            $engine->building->createBuilding($wid, 4, 1, 0, 3);
            $engine->building->createBuilding($wid, 5, 2, 0, 3);
            $engine->building->createBuilding($wid, 6, 2, 0, 3);
            $engine->building->createBuilding($wid, 7, 3, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 3, 0, 3);
            $engine->building->createBuilding($wid, 11, 3, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 1, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 1, 0, 3);
            $engine->building->createBuilding($wid, 18, 2, 0, 3);
        } elseif ($wdata['resType'] == "4347") {
            $engine->building->createBuilding($wid, 1, 3, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 4, 0, 3);
            $engine->building->createBuilding($wid, 4, 1, 0, 3);
            $engine->building->createBuilding($wid, 5, 1, 0, 3);
            $engine->building->createBuilding($wid, 6, 2, 0, 3);
            $engine->building->createBuilding($wid, 7, 3, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 3, 0, 3);
            $engine->building->createBuilding($wid, 11, 3, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 1, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 1, 0, 3);
            $engine->building->createBuilding($wid, 18, 2, 0, 3);
        } elseif ($wdata['resType'] == "3546") {
            $engine->building->createBuilding($wid, 1, 3, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 1, 0, 3);
            $engine->building->createBuilding($wid, 4, 2, 0, 3);
            $engine->building->createBuilding($wid, 5, 2, 0, 3);
            $engine->building->createBuilding($wid, 6, 2, 0, 3);
            $engine->building->createBuilding($wid, 7, 3, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 3, 0, 3);
            $engine->building->createBuilding($wid, 11, 3, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 1, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 1, 0, 3);
            $engine->building->createBuilding($wid, 18, 2, 0, 3);
        } elseif ($wdata['resType'] == "5436") {
            $engine->building->createBuilding($wid, 1, 1, 0, 3);
            $engine->building->createBuilding($wid, 2, 4, 0, 3);
            $engine->building->createBuilding($wid, 3, 1, 0, 3);
            $engine->building->createBuilding($wid, 4, 1, 0, 3);
            $engine->building->createBuilding($wid, 5, 2, 0, 3);
            $engine->building->createBuilding($wid, 6, 2, 0, 3);
            $engine->building->createBuilding($wid, 7, 3, 0, 3);
            $engine->building->createBuilding($wid, 8, 4, 0, 3);
            $engine->building->createBuilding($wid, 9, 4, 0, 3);
            $engine->building->createBuilding($wid, 10, 3, 0, 3);
            $engine->building->createBuilding($wid, 11, 3, 0, 3);
            $engine->building->createBuilding($wid, 12, 4, 0, 3);
            $engine->building->createBuilding($wid, 13, 4, 0, 3);
            $engine->building->createBuilding($wid, 14, 1, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 1, 0, 3);
            $engine->building->createBuilding($wid, 18, 2, 0, 3);
        } elseif ($wdata['resType'] == "4356") {
            $engine->building->createBuilding($wid, 1, 3, 0, 3);
            $engine->building->createBuilding($wid, 2, 1, 0, 3);
            $engine->building->createBuilding($wid, 3, 4, 0, 3);
            $engine->building->createBuilding($wid, 4, 3, 0, 3);
            $engine->building->createBuilding($wid, 5, 1, 0, 3);
            $engine->building->createBuilding($wid, 6, 1, 0, 3);
            $engine->building->createBuilding($wid, 7, 4, 0, 3);
            $engine->building->createBuilding($wid, 8, 3, 0, 3);
            $engine->building->createBuilding($wid, 9, 1, 0, 3);
            $engine->building->createBuilding($wid, 10, 2, 0, 3);
            $engine->building->createBuilding($wid, 11, 2, 0, 3);
            $engine->building->createBuilding($wid, 12, 3, 0, 3);
            $engine->building->createBuilding($wid, 13, 1, 0, 3);
            $engine->building->createBuilding($wid, 14, 4, 0, 3);
            $engine->building->createBuilding($wid, 15, 4, 0, 3);
            $engine->building->createBuilding($wid, 16, 2, 0, 3);
            $engine->building->createBuilding($wid, 17, 4, 0, 3);
            $engine->building->createBuilding($wid, 18, 4, 0, 3);
        }


        $engine->building->createBuilding($wid, 19, 0, 0, 0);
        $engine->building->createBuilding($wid, 20, 0, 0, 0);
        $engine->building->createBuilding($wid, 21, 0, 0, 0);
        $engine->building->createBuilding($wid, 22, 0, 0, 0);
        $engine->building->createBuilding($wid, 23, 0, 0, 0);
        $engine->building->createBuilding($wid, 24, 0, 0, 0);
        $engine->building->createBuilding($wid, 25, 0, 0, 0);
        $engine->building->createBuilding($wid, 26, 0, 0, 0);
        $engine->building->createBuilding($wid, 27, 15, 1, 2); //Main building
        $engine->building->createBuilding($wid, 28, 0, 0, 0);
        $engine->building->createBuilding($wid, 29, 0, 0, 0);
        $engine->building->createBuilding($wid, 30, 0, 0, 0);
        $engine->building->createBuilding($wid, 31, 0, 0, 0);
        $engine->building->createBuilding($wid, 32, 0, 0, 0);
        $engine->building->createBuilding($wid, 33, 0, 0, 0);
        $engine->building->createBuilding($wid, 34, 0, 0, 0);
        $engine->building->createBuilding($wid, 35, 0, 0, 0);
        $engine->building->createBuilding($wid, 36, 0, 0, 0);
        $engine->building->createBuilding($wid, 37, 0, 0, 0);
        $engine->building->createBuilding($wid, 38, 0, 0, 0);
        $engine->building->createBuilding($wid, 39, 0, 0, 0);
        $engine->building->createBuilding($wid, 40, 0, 0, 0);

        !isset($option['settled']) ? $option['settled'] = time() : '';
        !isset($option['expandedfrom']) ? $option['expandedfrom'] = $wid : '';

        if (query("INSERT INTO `" . $engine->server->prefix . "village` (`wid`,`vname`,`owner`,`pop`,`maxstore`,`maxcrop`,`capitel`) VALUE (?,?,?,?,?,?,?);", array($wid, ($name != null ? $name : (($username == null || $username == "") ? "New Village" : $username . "'s village")), $uid, ($pop == null ? 1 : $pop), $engine->server->multiple_storage * $engine->server->base_storage, $engine->server->multiple_storage * $engine->server->base_storage, 1))) {
            $engine->unit->setUnit($wid, 1, 0);
            query("INSERT INTO `" . $engine->server->prefix . "tdata` (`wid`) VALUES (?);", array($wid));
            return true;
        } else {
            return false;
        }
    }

    public function getVillageField($wid, $field) {
        global $engine;
        $r = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `wid`=?", array($wid))->fetch(PDO::FETCH_ASSOC);
        return $r[$field];
    }

    public function getExpansion($wid) {
        global $engine;
        $r = [];
        $villages = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `expandedfrom`=?", [$wid])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($villages as $village) {
            $owner = $engine->account->getById($village['owner']);
            array_push($r, [
                "name" => "ExpansionListEntry:",
                "data" => [
                    "villageId" => $village['wid'],
                    "villageName" => $village['vname'],
                    "ownerName" => $owner['username'],
                    "foundingTime" => $village['settled'],
                ]
            ]);
        }
        return $r;
    }

    public function setVillageField($wid, $field, $value) {
        global $engine;
        query("UPDATE `" . $engine->server->prefix . "village` SET `" . $field . "`=? WHERE `wid`=?", array($value, $wid));
        return true;
    }

    public function getProc($wid, $type) {
        global $engine;
        $evMults = class_exists('GameRulesConfig') ? GameRulesConfig::getActiveMultipliers($engine->server->prefix) : ['prod_mult' => 1.0, 'cp_mult' => 1.0];
        if ($type == 5 || $type == 'cp') {
            $product = $this->getVillageField($wid, 'cp') * $engine->server->speed_world * (float)($evMults['cp_mult'] ?? 1.0);
            try {
                $agRow = query("SELECT `level` FROM `{$engine->server->prefix}champion` WHERE `villageId`=? AND `type`=10 LIMIT 1", [$wid])->fetch(PDO::FETCH_ASSOC);
                if ($agRow) {
                    $product *= (1.0 + ((5 + ((int)$agRow['level'] * 5)) / 100.0));
                }
            } catch (Throwable $e) {}
        } else {
            $field = query("SELECT * FROM `" . $engine->server->prefix . "field` WHERE `wid`=? AND `type`=?;", array($wid, $type))->fetchAll(PDO::FETCH_ASSOC);
            $player = $engine->account->getByVillage($wid);
            $product = 0;
            foreach ($field as $key => $value) {
                $product2 = (new BuildingData)->get($type, $value['level']);
                $product += $product2['effect'] * $engine->server->speed_world;
            }

            $bonusFactor = $engine->building->getTypeLevel($wid, $type + 4);
            $bonusProduct = 1 + ((new BuildingData)->get($type + 4, $bonusFactor)['effect'] / 100);

            if ($type == 4) {
                $bonusFactor = $engine->building->getTypeLevel($wid, 9);
                $bonusProduct += (new BuildingData)->get(9, $bonusFactor)['effect'] / 100;
            }
            $oasisPct = method_exists($engine->oasis, 'getBonusForVillage') ? (int)$engine->oasis->getBonusForVillage($wid, $type) : 0;
            if ($oasisPct > 0) {
                $bonusProduct += ($oasisPct / 100);
            }
            // Champion bonus: Cleopatra (type 1) boosts crop (type 4); Tinkerer Triplets (type 11) boosts wood/clay/iron (types 1..3)
            try {
                $matchChampType = ($type == 4) ? 1 : 11;
                $champRow = query("SELECT `level` FROM `{$engine->server->prefix}champion` WHERE `villageId`=? AND `type`=? LIMIT 1", [$wid, $matchChampType])->fetch(PDO::FETCH_ASSOC);
                if ($champRow) {
                    $bonusProduct += ((5 + ((int)$champRow['level'] * 5)) / 100);
                }
            } catch (Throwable $e) {}

            $product *= $bonusProduct;

            $nowTs = time();
            if ($type == 4) {
                if (isset($player['cropBonus']) && ((int)$player['cropBonus'] === -1 || (int)$player['cropBonus'] > $nowTs)) {
                    $product *= 1.25;
                }
            } else {
                if (isset($player['resBonus']) && ((int)$player['resBonus'] === -1 || (int)$player['resBonus'] > $nowTs)) {
                    $product *= 1.25;
                }
            }

            // Hero resource production boost
            if (isset($player['uid'])) {
                $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=? AND `village`=? AND `dead`=0", [$player['uid'], $wid])->fetch(PDO::FETCH_ASSOC);
                if ($hero && isset($hero['resBonus']) && $hero['resBonus'] > 0) {
                    if ($hero['resType'] == 0) {
                        $product += $hero['resBonus'] * 3 * $engine->server->speed_world;
                    } elseif ($hero['resType'] == $type) {
                        $product += $hero['resBonus'] * 12 * $engine->server->speed_world;
                    }
                }
            }

            // Live event production multiplier & Halloween Boost
            $hbUntil = (!empty($player['uid']) && method_exists($engine->account, 'getPlayerMetaInt'))
                ? $engine->account->getPlayerMetaInt((int)$player['uid'], 'halloween_boost_until')
                : 0;
            if ($hbUntil > $nowTs) {
                $hbCfg = class_exists('GameRulesConfig') ? GameRulesConfig::get($engine->server->prefix) : [];
                $hbPct = max(0, (int)($hbCfg['halloween_boost_bonus_pct'] ?? 25));
                if ($hbPct > 0) {
                    $product *= (1.0 + ($hbPct / 100.0));
                }
            }
            if (!empty($evMults['prod_mult']) && (float)$evMults['prod_mult'] !== 1.0) {
                $product *= (float)$evMults['prod_mult'];
            }

            // Subtract population + troop supply AFTER production multipliers on crop
            if ($type == 4) {
                $product -= ($this->getVillageField($wid, 'pop') + $engine->unit->getVillageSupply($wid));
            }
        }
        return $product;
    }

    public function getProductDetail($wid) {
        global $engine;

        $product = [];
        for ($type = 1; $type <= 4; $type++) {
            $fields = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `type`=?", [$wid, $type])->fetchAll(PDO::FETCH_ASSOC);

            $product[$type] = ["baseFactors" => [], "bonusFactors" => [], "globalBase" => [], "globalBonus" => []];

            foreach ($fields as $f) {
                array_push($product[$type]['baseFactors'], [
                    "resourceType" => $type,
                    "type" => $f['type'],
                    "level" => $f['level'],
                    "category" => 1,
                    "value" => (new BuildingData)->get($type, $f['level'])['effect'] * $engine->server->speed_world,
                ]);
            }

            $bonusFactor = $engine->building->getTypeLevel($wid, $type + 4);
            array_push($product[$type]['bonusFactors'], [
                "resourceType" => $type + 4,
                "type" => $type + 4,
                "level" => $bonusFactor,
                "category" => 1,
                "value" => (new BuildingData)->get($type + 4, $bonusFactor)['effect'] / 100,
            ]);
            if ($type == 4) {
                $bonusFactor = $engine->building->getTypeLevel($wid, 9);
                array_push($product[$type]['bonusFactors'], [
                    "resourceType" => 9,
                    "type" => 9,
                    "level" => $bonusFactor,
                    "category" => 1,
                    "value" => (new BuildingData)->get(9, $bonusFactor)['effect'] / 100,
                ]);
                if ((int)($engine->session->data->cropBonus ?? 0) === -1 || (int)($engine->session->data->cropBonus ?? 0) > time()) {
                    array_push($product[$type]['globalBonus'], [
                        "resourceType" => $type,
                        "type" => 0,
                        "level" => 0,
                        "category" => 6,
                        "value" => 0.25,
                    ]);
                }
            }else{
                if ((int)($engine->session->data->resBonus ?? 0) === -1 || (int)($engine->session->data->resBonus ?? 0) > time()) {
                    array_push($product[$type]['globalBonus'], [
                        "resourceType" => $type,
                        "type" => 0,
                        "level" => 0,
                        "category" => 6,
                        "value" => 0.25,
                    ]);
                }
            }
        }
        return $product;
    }

    public function emitEvent($data) {
        global $engine;
        if (isset($engine->auto)) {
            $engine->auto->emitEvent($data);
        }
    }

    public function up2Town($wid) {
        global $engine;

        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?;", [$wid])->fetch(PDO::FETCH_ASSOC);
        if (!$v || (int)$v['owner'] !== $uid || (int)$v['town'] !== 0) {
            return ['ok' => false, 'error' => 'InvalidVillage'];
        }
        if ((int)$v['pop'] < 500) {
            return ['ok' => false, 'error' => 'NotEnoughPopulation'];
        }
        $mbLevel = (int)$engine->building->getTypeLevel($wid, 15);
        if ($mbLevel < 20) {
            return ['ok' => false, 'error' => 'MainBuildingLevelTooLow'];
        }

        $addCp = !empty($v['capitel']) ? 500 : 200;
        query("UPDATE `{$engine->server->prefix}village` SET `town`=?,`pop`=`pop`+?,`cp`=`cp`+? WHERE `wid`=?;", [1, 500, $addCp, $wid]);
        $engine->building->setBuilding($wid, 41, 42, 0);

        if (isset($engine->auto)) {
            $engine->auto->emitEvent([
                "name" => "invalidateCache",
                "data" => "MapDetails:$wid",
            ]);
            $engine->auto->emitEvent([
                "name" => "mapChanged",
                "data" => $wid,
            ]);
        }
        return ['ok' => true];
    }

    public function startTreasuryTransformations($wid) {
        global $engine;

        $duration = 86400;
        $duration = $duration / $engine->server->speed_world;

        query("UPDATE `{$engine->server->prefix}village` SET `area`=? WHERE `wid`=?;", [time() + $duration, $wid]);
    }

    public function removeTreasuryTransformations($wid, $location) {
        global $engine;

        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);

        query("UPDATE `{$engine->server->prefix}field` SET `type`=? WHERE `location`=? AND `wid`=?;", [45, $location, $wid]);
        query("UPDATE `{$engine->server->prefix}village` SET `area`=? WHERE `wid`=?;", [0, $wid]);
        $engine->auto->emitCache($v['owner'], $engine->building->getBuilding(["wid" => $wid, "location" => $location]));
        $engine->auto->emitCache($v['owner'], $engine->building->getBuildings($v['wid']));
        $engine->auto->emitCache($v['owner'], $engine->village->get($v['wid']));
    }

    public function cancelTreasuryTransformations($wid) {
        global $engine;

        query("UPDATE `{$engine->server->prefix}village` SET `area`=? WHERE `wid`=?;", [0, $wid]);
    }

}
