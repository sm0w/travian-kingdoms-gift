<?php

/*
 * Develop by Phumin Chanthalert from Thailand
 * Facebook : http://fb.com/phoomin2012
 * Tel. : 091-8585234 (Thai mobile)
 * Copy Rigth © Phumin Chanthalert.
 */

class Building {

    private $html = "";
    public $data = null;
    public $buildArray = null;

    public function getQueue($id = null, $runComplete = true) {
        global $engine;
        if ($id == null) {
            $id = $engine->village->select;
        }
        if ($id && $runComplete) {
            $engine->auto->buildComplete($id);
        }
        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", array($id))->fetch(PDO::FETCH_ASSOC);
        $p = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=?", array($v['owner']))->fetch(PDO::FETCH_ASSOC);
        $b1 = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `queue`=? ORDER BY `sort` ASC;", array($id, 1))->fetchAll(PDO::FETCH_ASSOC);
        $b2 = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `queue`=? ORDER BY `sort` ASC;", array($id, 2))->fetchAll(PDO::FETCH_ASSOC);
        $b4 = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `queue`=? ORDER BY `paid` DESC,`sort` ASC;", array($id, 4))->fetchAll(PDO::FETCH_ASSOC);
        $b5 = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `queue`=? ORDER BY `sort` ASC;", array($id, 5))->fetchAll(PDO::FETCH_ASSOC);
        $b1n = [];
        $b2n = [];
        $b4n = [];
        $b5n = [];
        foreach ($b1 as $key => $value) {
            $b1n[count($b1n)] = $this->makeQueue($value);
        }
        foreach ($b2 as $key => $value) {
            $b2n[count($b2n)] = $this->makeQueue($value);
        }
        foreach ($b4 as $key => $value) {
            $b4n[count($b4n)] = $this->makeQueue($value);
        }
        foreach ($b5 as $key => $value) {
            $b5n[count($b5n)] = $this->makeQueue($value);
        }
        $slotfree = [1, 1];
        if ($p['tribe'] == 1) {
            $slotfree[0] = 1 - count($b1n);
            $slotfree[1] = 1 - count($b2n);
        } else {
            $slotfree[0] = 1 - count($b1n) - count($b2n);
            $slotfree[1] = 1 - count($b1n) - count($b2n);
        }
        $r = array(
            'name' => 'BuildingQueue:' . $id,
            'data' =>
            array(
                'villageId' => $id,
                'tribeId' => $p['tribe'],
                'freeSlots' => array(
                    1 => $slotfree[0],
                    2 => $slotfree[1],
                    4 => 1 + $p['master'] - count($b4n),
                ),
                'queues' => array(
                    1 => $b1n,
                    2 => $b2n,
                    4 => $b4n,
                    5 => $b5n,
                ),
                'canUseInstantConstruction' => false,
                'canUseInstantConstructionOnlyInVillage' => false,
            ),
        );
        return $r;
    }

    public function getSingleQueue($id) {
        global $engine;

        return query("SELECT * FROM `{$engine->server->prefix}building` WHERE `id`=?;", array($id))->fetch(PDO::FETCH_ASSOC);
    }

    private function makeQueue($data) {
        return array(
            "id" => $data['id'],
            "villageId" => $data['wid'],
            "locationId" => $data['location'],
            "buildingType" => $data['type'],
            "isRubble" => 0,
            "paid" => $data['paid'],
            "queueType" => $data['queue'],
            "timeStart" => $data['start'],
            "finished" => $data['timestamp'],
            "waiting" => false
        );
    }

    public function inQueue($wid, $type, $location = null) {
        global $engine;
        if ($location === null) {
            return query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `type`=? AND `queue` IN (1, 2);", array($wid, $type))->fetchAll(PDO::FETCH_ASSOC);
        } else {
            return query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `location`=? AND `type`=? AND `queue` IN (1, 2);", array($wid, $location, $type))->fetchAll(PDO::FETCH_ASSOC);
        }
    }

    public function getBuildings($id, $runComplete = true) {
        global $engine;
        if ($id && $runComplete) {
            $engine->auto->buildComplete($id);
        }
        $v = is_numeric($id) ? query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", array($id))->fetch(PDO::FETCH_ASSOC) : false;
        if (!$v) {
            return array(
                'name' => 'Collection:Building:' . $id,
                'data' => array(
                    'operation' => 1,
                    'cache' => []
                )
            );
        }
        $b = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=?", array($id))->fetchAll(PDO::FETCH_ASSOC);
        $ba = [];
        for ($i = 0; $i < count($b); $i++) {
            $ba[count($ba)] = $this->makeDetail($b[$i]['id'], $id, $b[$i]['location'], $b[$i]['type'], $b[$i]['level']);
        }
        $r = array(
            'name' => 'Collection:Building:' . $id,
            'data' => array(
                'operation' => 1,
                'cache' => $ba
            )
        );
        return $r;
    }

    public function getBuilding($option, $runComplete = true) {
        global $engine;
        if (!is_array($option)) {
            return $this->getBuildings($option, $runComplete);
        }
        if (!empty($option['wid']) && $runComplete) {
            $engine->auto->buildComplete($option['wid']);
        }
        if (isset($option['id'])) {
            $b = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `id`=?", array($option['id']))->fetch(PDO::FETCH_ASSOC);
        } elseif (isset($option['wid']) && isset($option['location'])) {
            $b = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `location`=?", array($option['wid'], $option['location']))->fetch(PDO::FETCH_ASSOC);
        } else {
            return [];
        }
        if (!$b) {
            return [];
        }
        return $this->makeDetail($b['id'], $b['wid'], $b['location'], $b['type'], $b['level']);
    }

    public function makeDetail($id, $wid, $location, $type, $level, $option = [], $status = 0) {
        global $engine;
        if ($wid === null || $location === null || $type === null) {
            return [];
        }

        $queue = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `location`=? AND `type`=?;", [$wid, $location, $type])->rowCount();
        $max = $this->getMax($wid, $type);
        $cat = 1;
        $cat1 = array(10, 11, 15, 17, 18, 23);
        $cat2 = array(16, 19, 22, 33);
        $cat3 = array(1, 2, 3, 4);
        $cat4 = array(15);
        if (in_array($type, $cat1)) {
            $cat = 1;
        } elseif (in_array($type, $cat2)) {
            $cat = 2;
        } elseif (in_array($type, $cat3)) {
            $cat = 3;
        } elseif (in_array($type, $cat4)) {
            $cat = 4;
        } else {
            $cat = 1;
        }
        $order = [23 => 27, 45 => 23];
        $return = array(
            'name' => 'Building:' . $id,
            'data' => array(
                'buildingType' => $type,
                'villageId' => $wid,
                'locationId' => $location,
                'lvl' => $level,
                'lvlNext' => $level + 1 + $queue,
                'isMaxLvl' => $this->isMax($wid, $location, $type, $level),
                'lvlMax' => $max,
                'upgradeCosts' => [],
                'upgradeTime' => 0,
                'nextUpgradeCosts' => [],
                'nextUpgradeTimes' => [],
                'upgradeSupplyUsage' => 0,
                'upgradeSupplyUsageSums' => [],
                'category' => $cat,
                'sortOrder' => in_array($id, $order) ? $order[$id] : $id,
                'effect' => [],
            ),
        );
        $f = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `location`=?", array($wid, $location))->fetch(PDO::FETCH_ASSOC);
        if ($location > 18 && $type == 0 && (empty($f) || empty($f['rubble']))) {
            return array(
                'name' => 'Building:' . $id,
                'data' => array(
                    'buildingType' => -1,
                    'villageId' => (int)$wid,
                    'locationId' => (int)$location,
                    'lvl' => 0,
                    'lvlNext' => 0,
                    'isMaxLvl' => false,
                    'lvlMax' => null,
                    'upgradeCosts' => array(1 => null, 2 => null, 3 => null, 4 => null),
                    'upgradeTime' => null,
                    'nextUpgradeCosts' => [],
                    'nextUpgradeTimes' => [],
                    'upgradeSupplyUsage' => 0,
                    'upgradeSupplyUsageSums' => [],
                    'category' => null,
                    'sortOrder' => null,
                    'effect' => [],
                ),
            );
        }
        if ($location > 18) {
            if (!empty($f['rubble']) && $f['rubble'] == "1" && ($type != 0 && $type != 31 && $type != 32 && $type != 33)) {
                $upgrade = BuildingData::get($type, $f['level']);
                $return['data']['lvl'] = 0;
                $return['data']['lvlNext'] = 1;
                $return['data']['rubbleDismantleTime'] = $upgrade['time'];
                $return['data']['rubble'] = array(1 => $upgrade['wood'], 2 => $upgrade['clay'], 3 => $upgrade['iron'], 4 => $upgrade['crop']);
            }
        }
        /*
         * ค่า $status
         * 0 = สิ่งก่อสร้างปกติ
         * 1 = พื้นที่ก่อสร้าง
         * 2 = ขยะ
         */
        if ($status == 1) {
            $level = 0;
            $return['data']['lvl'] = 0;
            $return['data']['lvlNext'] = 1;
        } elseif ($status == 2) {
            $max = 0;
        }
        if ($level == 0 && $location > 18 && $location != 41 && $status != 1) {
            $level = $level - 1;
        }
        $upgrade = BuildingData::get($type, $level + 1);
        $return['data']['upgradeCosts'] = array(1 => $upgrade['wood'], 2 => $upgrade['clay'], 3 => $upgrade['iron'], 4 => $upgrade['crop']);
        $evMultsB = class_exists('GameRulesConfig') ? GameRulesConfig::getActiveMultipliers($engine->server->prefix) : ['build_speed_mult' => 1.0];
        $bldSpdMult = max(0.1, (float)($evMultsB['build_speed_mult'] ?? 1.0));
        $return['data']['upgradeTime'] = round((($upgrade['time'] * ($this->BuildingEffect(15, $this->getTypeLevel($wid, 15)) / 100)) / $engine->server->speed_world) / $bldSpdMult);
        $bOwner = $engine->account->getByVillage($wid);
        if ($bOwner && (int)($bOwner['tutorial'] ?? 0) > 0 && (int)($bOwner['tutorial'] ?? 0) < 100) {
            $return['data']['upgradeTime'] = 3;
        }

        // Calculate supply
        $supply = 0;
        for ($i3 = 1; $i3 <= $level; $i3++) {
            $upgrade = BuildingData::get($type, $i3);
            $supply += $upgrade['pop'];
        }
        $return['data']['upgradeSupplyUsage'] = $supply;
        //End

        $upgrade = BuildingData::get($type, $level);
        // Get effect
        $ignore_effect = [13, 16, 18, 22, 24, 25, 26, 40];
        if (!in_array($type, $ignore_effect)) {
            $return['data']['effect'][0] = $upgrade['effect'];
        }
        //End

        for ($i2 = $level; $i2 <= (($level + 7 > $max) ? $max : $level + 7); $i2++) {
            $upgrade = BuildingData::get($type, $i2 + 1);
            if ($upgrade) {
                $return['data']['nextUpgradeCosts'][($status == 1 || $status == 2) ? $i2 - $level : $i2] = array(1 => $upgrade['wood'], 2 => $upgrade['clay'], 3 => $upgrade['iron'], 4 => $upgrade['crop']);
                $nextUpTime = round((($upgrade['time'] * ($this->BuildingEffect(15, $this->getTypeLevel($wid, 15)) / 100)) / $engine->server->speed_world) / $bldSpdMult);
                if ($bOwner && (int)($bOwner['tutorial'] ?? 0) > 0 && (int)($bOwner['tutorial'] ?? 0) < 100) {
                    $nextUpTime = 3;
                }
                $return['data']['nextUpgradeTimes'][($status == 1 || $status == 2) ? $i2 - $level : $i2] = $nextUpTime;

                // Calculate supply
                $supply = 0;
                for ($i3 = 1; $i3 <= $i2; $i3++) {
                    $upgrade = BuildingData::get($type, $i3);
                    $supply += $upgrade['pop'];
                }
                $return['data']['upgradeSupplyUsageSums'][($status == 1 || $status == 2) ? $i2 - $level : $i2] = $supply;
                //End

                $upgrade = BuildingData::get($type, $i2);
                // Get effect
                if (!in_array($type, $ignore_effect)) {
                    if ($type == 1 || $type == 2 || $type == 3 || $type == 4) {
                        $return['data']['effect'][$i2 - $level] = round($upgrade['effect']) * $engine->server->speed_world;
                    } else {
                        $return['data']['effect'][$i2 - $level] = round($upgrade['effect']);
                    }
                }
                //End
            }
        }

        foreach ($option as $key => $value) {
            $return['data'][$key] = $option[$key];
        }
        if ($status == 1) {
            return $return['data'];
        } else {
            return $return;
        }
    }

    public function createBuilding($wid, $location, $type, $level = 1) {
        global $engine;
        query("INSERT INTO `{$engine->server->prefix}field` (`type`,`wid`,`location`,`level`) VALUES (?,?,?,?)", [$type, $wid, $location, $level]);
    }

    public function setBuilding($wid, $location, $type, $level = 1, $rubble = false) {
        global $engine;
        $check = query("SELECT `id` FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `location`=?;", [$wid, $location])->fetch(PDO::FETCH_ASSOC);
        if ($check) {
            query("UPDATE `{$engine->server->prefix}field` SET `type`=?,`level`=?,`rubble`=? WHERE `wid`=? AND `location`=?;", [$type, $level, $rubble ? 1 : 0, $wid, $location]);
        } else {
            query("INSERT INTO `{$engine->server->prefix}field` (`type`,`wid`,`location`,`level`,`rubble`) VALUES (?,?,?,?,?);", [$type, $wid, $location, $level, $rubble ? 1 : 0]);
        }
    }

    public function getAllBuildlist($vid = null) {
        global $engine;
        $return = [];

        $q = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `owner`=?;", array($engine->session->data->uid));
        $data = $q->fetchAll(PDO::FETCH_ASSOC);
        for ($i = 0; $i < $q->rowCount(); $i += 1) {
            $b = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? ORDER BY `timestamp` ASC;", array($data[$i]['wid']));
            if ($b->rowCount() == 0) {
                $return[$i] = [];
            } else {
                $this->buildArray = $b->fetchAll(PDO::FETCH_ASSOC);
                $return[$i] = $this->buildArray;
            }
        }
        if ($vid == null) {
            return $return;
        } else {
            return $return;
        }
    }

    public function cancelBuild($id) {
        global $engine;
        $b = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `id`=?", [$id])->fetch(PDO::FETCH_ASSOC);
        $f = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `location`=?", [$b['wid'], $b['location']])->fetch(PDO::FETCH_ASSOC);
        if ($b['paid'] == 1) {
            $request = BuildingData::get($b['type'], $f['level'] + 1);
            $request['wood'] *= 1;
            $request['clay'] *= 1;
            $request['iron'] *= 1;
            $request['crop'] *= 1;
            if (($f['level'] == 1 || $f['level'] == 0) && $b['location'] > 18 && $location != 41) {
                query("UPDATE `{$engine->server->prefix}field` SET `type`=? WHERE `wid`=? AND `location`=?", array(0, $b['wid'], $b['location']));
            }
            query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`+?,`clay`=`clay`+?,`iron`=`iron`+?,`crop`=`crop`+? WHERE `wid`=?", array($request['wood'], $request['clay'], $request['iron'], $request['crop'], $b['wid']));
        }
        query("UPDATE `{$engine->server->prefix}building` SET `sort`=`sort`-1 WHERE `wid`=? AND `sort`>=?", [$b['wid'], $b['sort']]);
        if (query("DELETE FROM `{$engine->server->prefix}building` WHERE `id`=?", array($id))) {
            return true;
        } else {
            return false;
        }
    }

    public function shiftMasterBuild($wid, $from, $to) {
        global $engine;
        $bq_from = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `sort`=?", [$wid, $from + 1])->fetch(PDO::FETCH_ASSOC);
        $bq_to = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `sort`=?", [$wid, $to + 1])->fetch(PDO::FETCH_ASSOC);

        query("UPDATE `{$engine->server->prefix}building` SET `sort`=? WHERE `id`=?", [$to + 1, $bq_from['id']]);
        query("UPDATE `{$engine->server->prefix}building` SET `sort`=? WHERE `id`=?", [$from + 1, $bq_to['id']]);
    }

    public function isBuildableType($wid, $location, $type) {
        $data = $this->getBuildable($wid, $location);
        if (!isset($data['buildings']['buildable']) || !is_array($data['buildings']['buildable'])) {
            return false;
        }
        foreach ($data['buildings']['buildable'] as $item) {
            $t = isset($item['buildingType']) ? $item['buildingType'] : (isset($item['data']['buildingType']) ? $item['data']['buildingType'] : 0);
            if ($t == $type) {
                return true;
            }
        }
        return false;
    }

    public function MasterBuild($location, $type = 0, $wid = 0) {
        global $engine;
        if ($wid == 0) {
            $wid = $engine->village->select;
        }
        $engine->auto->buildComplete($wid);
        $owner = $engine->account->getByVillage($wid);
        $field = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `location`=?", array($wid, $location))->fetch(PDO::FETCH_ASSOC);
        if (!$field) {
            return false;
        }
        if ($type == 0) {
            $type = $field['type'];
        }
        if ($location == 32) {
            $type = 16;
        } elseif ($location == 33) {
            $type = 30 + $owner['tribe'];
        }
        if ($type == 16) {
            $location = 32;
        } elseif ($type == 30 + $owner['tribe']) {
            $location = 33;
        }
        if ($location > 18 && (empty($field['type']) || $field['type'] != $type)) {
            if (!$this->isBuildableType($wid, $location, $type)) {
                return false;
            }
        }

        // Enforce Master Builder slot limit
        $currentQueue4 = query("SELECT COUNT(*) FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `queue`=4", [$wid])->fetchColumn();
        $maxQueue4Slots = 1 + (int)($owner['master'] ?? 0);
        if ($currentQueue4 >= $maxQueue4Slots) {
            return false;
        }

        // Enforce maximum building level (current level + already queued upgrades at this location)
        $intask_same = query("SELECT COUNT(*) FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `location`=? AND `queue` IN (1, 2, 4)", array($wid, $location))->fetchColumn();
        $level = (int)$field['level'] + 1 + (int)$intask_same;
        $maxLevel = $this->getMax($wid, $type);
        if ($maxLevel > 0 && $level > $maxLevel) {
            return false;
        }

        $queuetype = 4;
        $request = BuildingData::get($type, $level);
        if (!$request || !isset($request['wood'])) {
            return false;
        }

        $engine->auto->procRes($wid);
        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
        $evMultsBQ = class_exists('GameRulesConfig') ? GameRulesConfig::getActiveMultipliers($engine->server->prefix) : ['build_speed_mult' => 1.0];
        $bldSpdMultQ = max(0.1, (float)($evMultsBQ['build_speed_mult'] ?? 1.0));
        $calcTime = round((($request['time'] * ($this->BuildingEffect(15, $this->getTypeLevel($wid, 15)) / 100)) / $engine->server->speed_world) / $bldSpdMultQ);
        $duration = max(4, (int)$calcTime);
        if ($owner && (int)($owner['tutorial'] ?? 0) > 0 && (int)($owner['tutorial'] ?? 0) < 100) {
            $duration = 3;
        }

        if (($v['wood'] - $request['wood'] >= 0) && ($v['clay'] - $request['clay'] >= 0) && ($v['iron'] - $request['iron'] >= 0) && ($v['crop'] - $request['crop'] >= 0)) {
            // Paid cost construction
            query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`-?,`clay`=`clay`-?,`iron`=`iron`-?,`crop`=`crop`-? WHERE `wid`=?", array($request['wood'], $request['clay'], $request['iron'], $request['crop'], $wid));
            query("UPDATE `{$engine->server->prefix}field` SET `type`=? WHERE `wid`=? AND `location`=?", array($type, $wid, $location));
            // Sort strictly within queue 4
            $inqueue_paid = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `queue`=4 AND `paid`=1", [$wid])->fetchColumn();
            query("UPDATE `{$engine->server->prefix}building` SET `sort`=`sort`+1 WHERE `wid`=? AND `queue`=4 AND `paid`=0", [$wid]);
            query("INSERT INTO `{$engine->server->prefix}building` (`wid`,`location`,`sort`,`type`,`queue`,`paid`,`duration`,`cost`,`timestamp`) VALUE (?,?,?,?,?,?,?,?,?);", array($wid, $location, $inqueue_paid + 1, $type, $queuetype, 1, $duration, "[]", 0));
        } else {
            // Only add to queue (unpaid)
            $cost = json_encode($request);
            query("UPDATE `{$engine->server->prefix}field` SET `type`=? WHERE `wid`=? AND `location`=?", array($type, $wid, $location));
            $inqueue = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `queue`=4", [$wid])->fetchColumn();
            query("INSERT INTO `{$engine->server->prefix}building` (`wid`,`location`,`sort`,`type`,`queue`,`paid`,`duration`,`cost`,`timestamp`) VALUE (?,?,?,?,?,?,?,?,?);", array($wid, $location, $inqueue + 1, $type, $queuetype, 0, $duration, $cost, 0));
        }
        return $engine->sql->lastInsertId();
    }

    public function StartBuild($location, $type = 0, $wid = 0, $skipComplete = false) {
        global $engine;
        if ($wid == 0) {
            $wid = $engine->village->select;
        }
        if (!$skipComplete) {
            $engine->auto->buildComplete($wid);
        }
        $owner = $engine->account->getByVillage($wid);
        $field = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `location`=?", array($wid, $location))->fetch(PDO::FETCH_ASSOC);
        if (!$field) {
            return false;
        }
        if ($type == 0) {
            $type = $field['type'];
        }
        if ($location == 32) {
            $type = 16;
        }
        if ($location == 33) {
            $type = 30 + $owner['tribe'];
        }
        if ($location > 18 && empty($field['rubble']) && (empty($field['type']) || $field['type'] != $type)) {
            if (!$this->isBuildableType($wid, $location, $type)) {
                return false;
            }
        }
        if ($field['rubble'] == 1 && ($type != 31 && $type != 32 && $type != 33)) {
            $queuetype = 5;
            $request = BuildingData::get($type, 0);
            $start = time();
            $time = time() + $request['time'];
            query("INSERT INTO `{$engine->server->prefix}building` (`wid`,`location`,`type`,`timestamp`,`start`,`queue`,`paid`) VALUE (?,?,?,?,?,?,?);", array($wid, $location, $type, $time, $start, $queuetype, 1));
            if (!empty($owner['uid'])) {
                $engine->auto->emitEvent($owner['uid'], [
                    "name" => "flashNotification",
                    "data" => "33",
                ]);
            }
            return true;
        } else {
            $queuetype = ($location >= 1 && $location <= 18) ? 2 : 1;

            // Check active queue slot availability (prevents rapid double-click duplicates)
            if ($owner['tribe'] == 1) {
                $activeInSlot = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `queue`=?", [$wid, $queuetype])->fetchColumn();
            } else {
                $activeInSlot = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `queue` IN (1, 2)", [$wid])->fetchColumn();
            }
            if ($activeInSlot >= 1) {
                return false;
            }

            // Enforce maximum building level (current level + queued upgrades at this location)
            $intask_same = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `location`=? AND `queue` IN (1, 2)", array($wid, $location))->fetchColumn();
            $level = (int)$field['level'] + 1 + $intask_same;
            $maxLevel = $this->getMax($wid, $type);
            if ($maxLevel > 0 && $level > $maxLevel) {
                return false;
            }

            $start = time();
            $request = BuildingData::get($type, $level);
            if (!$request || !isset($request['wood'])) {
                return false;
            }
            $evMultsBQ = class_exists('GameRulesConfig') ? GameRulesConfig::getActiveMultipliers($engine->server->prefix) : ['build_speed_mult' => 1.0];
        $bldSpdMultQ = max(0.1, (float)($evMultsBQ['build_speed_mult'] ?? 1.0));
        $calcTime = round((($request['time'] * ($this->BuildingEffect(15, $this->getTypeLevel($wid, 15)) / 100)) / $engine->server->speed_world) / $bldSpdMultQ);
            $duration = max(4, (int)$calcTime);
            $time = $start + $duration;

            if ($owner['tutorial'] > 0 && $owner['tutorial'] < 100) {
                $duration = 4;
                $time = $start + 4;
            }

            $engine->auto->procRes($wid);
            $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
            if (($v['wood'] - $request['wood'] >= 0) && ($v['clay'] - $request['clay'] >= 0) && ($v['iron'] - $request['iron'] >= 0) && ($v['crop'] - $request['crop'] >= 0)) {
                query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`-?,`clay`=`clay`-?,`iron`=`iron`-?,`crop`=`crop`-? WHERE `wid`=?", array($request['wood'], $request['clay'], $request['iron'], $request['crop'], $wid));
                query("UPDATE `{$engine->server->prefix}field` SET `type`=? WHERE `wid`=? AND `location`=?", array($type, $wid, $location));
                query("INSERT INTO `{$engine->server->prefix}building` (`wid`,`location`,`type`,`timestamp`,`start`,`queue`,`paid`,`duration`) VALUE (?,?,?,?,?,?,?,?);", array($wid, $location, $type, $time, $start, $queuetype, 1, $duration));
                if (!empty($owner['uid'])) {
                    $engine->auto->emitEvent($owner['uid'], [
                        "name" => "flashNotification",
                        "data" => "33",
                    ]);
                }
                return true;
            } else {
                return false;
            }
        }
    }

    public function getTreasuryTransformations() {
        global $engine;

        $vs = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `area`>? AND `owner`=?;", [0, $engine->session->data->uid])->fetchAll();
        $r = [];
        foreach ($vs as $v) {
            array_push($r, [
                "villageId" => $v['wid'],
                "finished" => $v['area']
            ]);
        }
        return $r;
    }

    public function BuildingEffect($type, $level) {
        global $engine;
        $effect = BuildingData::get($type, $level);
        if ($level == 0) {
            if ($type == 15) {
                $effect = array('effect' => 100);
            }
        }
        return $effect['effect'];
    }

    public function isMax($wid, $location, $type, $level = null) {
        global $engine;
        $q = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `location`=? AND `type`=?;", [$wid, $location, $type]);
        $loop = $q->rowCount();
        if ($level === null) {
            $field = $q->fetch(PDO::FETCH_ASSOC);
            $type = $field['type'];
            $level = $field['type'];
        }
        if ($type === null || $type === 0 || $type === '0') {
            return false;
        }
        $dataarray = BuildingData::get($type);
        if (!is_array($dataarray)) {
            return false;
        }
        $village = $engine->village->get($wid, false);
        //var_dump([$type, $village['isMainVillage'], $level, $loop, (count($dataarray) - 1)]);exit();
        if ($type <= 4) {
            if (!empty($village['isMainVillage'])) {
                return ($level + $loop >= (count($dataarray) - 1 ));
            } else {
                return ($level + $loop >= (count($dataarray) - 11));
            }
        } else {
            return ($level + $loop >= count($dataarray) - 1);
        }
    }

    public function getMax($wid, $type) {
        global $engine;
        if ($type === null || $type === 0 || $type === '0') {
            return 0;
        }
        $dataarray = BuildingData::get($type);
        if (!is_array($dataarray)) {
            return 0;
        }
        $village = $engine->village->get($wid, false);
        if ($type <= 4) {
            if (!empty($village['isMainVillage']) && $village['isMainVillage'] == 1) {
                return (count($dataarray) - 1);
            } elseif (!empty($village['isMainVillage']) && $village['isMainVillage'] == 0) {
                return (count($dataarray) - 11);
            } else {
                return (count($dataarray) - 11);
            }
        } else {
            return count($dataarray) - 1;
        }
    }

    public function getTypeLevel($wid, $type) {
        global $engine;
        $a = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `type`=?;", array($wid, $type))->fetchAll(PDO::FETCH_ASSOC);
        $c = 0;
        foreach ($a as $b) {
            $b['level'] > $c ? $c = $b['level'] : '';
        }
        return $c;
    }

    public function getLocation($wid, $type) {
        global $engine;
        $a = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `type`=?;", array($wid, $type))->fetchAll(PDO::FETCH_ASSOC);
        $r = [];
        foreach ($a as $b) {
            array_push($r, $b['location']);
        }
        return $r;
    }

    public function destroy($params) {
        global $engine;
        $wid = $params['villageId'];
        $location = $params['locationId'];
        $field = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `location`=?;", array($wid, $location))->fetch(PDO::FETCH_ASSOC);
        $type = $field['type'];
        $level = $field['level'];
        $uppertime = BuildingData::get($type, $level);
        $start = time();
        $duration = ($uppertime['time'] / 2) / $engine->server->speed_world;
        $time = $start + $duration;

        query("INSERT INTO `{$engine->server->prefix}building` (`wid`,`location`,`type`,`timestamp`,`start`,`level`,`queue`,`paid`,`duration`) VALUE (?,?,?,?,?,?,?,?,?);", array($wid, $location, $type, $time, $start, $level, 5, 0, $duration));
    }

    public function reserveResources($bid) {
        global $engine;

        $bq = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `id`=?", array($bid))->fetch(PDO::FETCH_ASSOC);
        $f = query("SELECT * FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `location`=?", array($bq['wid'], $bq['location']))->fetch(PDO::FETCH_ASSOC);

        $request = BuildingData::get($bq['type'], $bq['level']);
        $engine->auto->procRes($bq['wid']);

        $v = $engine->village->getById($bq['wid']);
        if ($v['wood'] >= $request['wood'] && $v['clay'] >= $request['clay'] && $v['iron'] >= $request['iron'] && $v['crop'] >= $request['crop']) {
            query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`-?,`clay`=`clay`-?,`iron`=`iron`-?,`crop`=`crop`-? WHERE `wid`=?", [$request['wood'], $request['clay'], $request['iron'], $request['crop'], $bq['wid']]);
            // Resort task queue
            query("UPDATE `{$engine->server->prefix}building` SET `sort`=`sort`+1 WHERE `wid`=? AND `sort`<? AND `paid`=?", [$bq['wid'], $bq['sort'], 0]);
            $inqueue_paid = query("SELECT * FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `paid`=?;", [$bq['wid'], 1])->rowCount();
            query("UPDATE `{$engine->server->prefix}building` SET `sort`=?,`paid`=? WHERE `id`=?", [$inqueue_paid + 1, 1, $bid]);
        }
    }

    public function getBuildable($wid, $id) {
        global $engine;
        $buildable = [];
        $notBuildable = [];

        $artEffGrt = 0;
        $village = $engine->village->get($wid, false);

        $twall = 32;
        if ($engine->session->data->tribe <= 3) {
            $twall = $engine->session->data->tribe + 30;
        }

        $woodcutter = $this->getTypeLevel($wid, 1);
        $claypit = $this->getTypeLevel($wid, 2);
        $ironmine = $this->getTypeLevel($wid, 3);
        $cropland = $this->getTypeLevel($wid, 4);
        $sawmill = $this->getTypeLevel($wid, 5);
        $brickyard = $this->getTypeLevel($wid, 6);
        $ironfoundry = $this->getTypeLevel($wid, 7);
        $grainmill = $this->getTypeLevel($wid, 8);
        $bakery = $this->getTypeLevel($wid, 9);
        $warehouse = $this->getTypeLevel($wid, 10);
        $granary = $this->getTypeLevel($wid, 11);
        $blacksmith = $this->getTypeLevel($wid, 13);
        $tournamentsquare = $this->getTypeLevel($wid, 14);
        $mainbuilding = $this->getTypeLevel($wid, 15);
        $rallypoint = $this->getTypeLevel($wid, 16);
        $market = $this->getTypeLevel($wid, 17);
        $embassy = $this->getTypeLevel($wid, 18);
        $barrack = $this->getTypeLevel($wid, 19);
        $stable = $this->getTypeLevel($wid, 20);
        $workshop = $this->getTypeLevel($wid, 21);
        $academy = $this->getTypeLevel($wid, 22);
        $cranny = $this->getTypeLevel($wid, 23);
        $townhall = $this->getTypeLevel($wid, 24);
        $residence = $this->getTypeLevel($wid, 25);
        $palace = $this->getTypeLevel($wid, 26);
        $treasury = $this->getTypeLevel($wid, 27);
        $tradeoffice = $this->getTypeLevel($wid, 28);
        $greatbarracks = $this->getTypeLevel($wid, 29);
        $greatstable = $this->getTypeLevel($wid, 30);
        $wall = $this->getTypeLevel($wid, $twall); //31, 32, 33
        $stonemasonslodge = $this->getTypeLevel($wid, 34);
        $brewery = $this->getTypeLevel($wid, 35);
        $trapper = $this->getTypeLevel($wid, 36);
        $greatwarehouse = $this->getTypeLevel($wid, 38);
        $greatgranary = $this->getTypeLevel($wid, 39);
        $wonderworld = $this->getTypeLevel($wid, 40);
        $horsedrinkingtrough = $this->getTypeLevel($wid, 41);
        $waterdutch = $this->getTypeLevel($wid, 42);
        $naterwall = $this->getTypeLevel($wid, 43);
        $teahouse = $this->getTypeLevel($wid, 44);
        $hiddentreasury = $this->getTypeLevel($wid, 45);

        $hasPalaceAnywhere = 0;
        $hasWW = 0;

        // Rally Point (16) - Slot 32 only
        if ($id == 32 && $rallypoint == 0 && !$this->inQueue($wid, 16)) {
            $buildable[] = $this->makeDetail(0, $wid, $id, 16, 0, ['requiredBuildings' => []], true, 1);
        }

        // Wall (31, 32, 33) - Slot 33 only
        if ($id == 33 && $wall == 0 && !$this->inQueue($wid, $twall)) {
            $buildable[] = $this->makeDetail(0, $wid, $id, $twall, 0, ['requiredBuildings' => []], true, 1);
        }

        // Normal building plots (id != 32 && id != 33)
        if ($id != 32 && $id != 33) {
            // Main Building (15)
            if ($mainbuilding == 0 && !$this->inQueue($wid, 15)) {
                $b = $this->makeDetail(0, $wid, $id, 15, 0, ['requiredBuildings' => []], true, 1);
                $buildable[] = $b;
            }

            // Cranny (23)
            if (($cranny == 0 && !$this->inQueue($wid, 23)) || $cranny == 10) {
                if ($cranny == 10) {
                    $option = ['requiredBuildings' => [
                        ['buildingType' => 23, 'currentLevel' => $cranny, 'requiredLevel' => 10, 'valid' => ($cranny >= 10)]
                    ]];
                } else {
                    $option = ['requiredBuildings' => []];
                }
                $buildable[] = $this->makeDetail(0, $wid, $id, 23, 0, $option, true, 1);
            }

            // Granary (11)
            if (($granary == 0 && !$this->inQueue($wid, 11)) || $granary == 20) {
                if ($granary == 20) {
                    $option = ['requiredBuildings' => [
                        ['buildingType' => 11, 'currentLevel' => $granary, 'requiredLevel' => 20, 'valid' => ($granary >= 20)],
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 1, 'valid' => ($mainbuilding >= 1)]
                    ]];
                } else {
                    $option = ['requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 1, 'valid' => ($mainbuilding >= 1)]
                    ]];
                }
                $b = $this->makeDetail(0, $wid, $id, 11, 0, $option, true, 1);
                if ($mainbuilding >= 1) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Warehouse (10)
            if (($warehouse == 0 && !$this->inQueue($wid, 10)) || $warehouse == 20) {
                if ($warehouse == 20) {
                    $option = ['requiredBuildings' => [
                        ['buildingType' => 10, 'currentLevel' => $warehouse, 'requiredLevel' => 20, 'valid' => ($warehouse >= 20)],
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 1, 'valid' => ($mainbuilding >= 1)]
                    ]];
                } else {
                    $option = ['requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 1, 'valid' => ($mainbuilding >= 1)]
                    ]];
                }
                $b = $this->makeDetail(0, $wid, $id, 10, 0, $option, true, 1);
                if ($mainbuilding >= 1) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Embassy (18)
            if ($embassy == 0 && !$this->inQueue($wid, 18)) {
                $option = ['requiredBuildings' => [
                    ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 1, 'valid' => ($mainbuilding >= 1)]
                ]];
                $b = $this->makeDetail(0, $wid, $id, 18, 0, $option, true, 1);
                if ($mainbuilding >= 1) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Hidden Treasury (45)
            if ($hiddentreasury == 0 && !$this->inQueue($wid, 45)) {
                $option = ['requiredBuildings' => [
                    ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 1, 'valid' => ($mainbuilding >= 1)]
                ]];
                $b = $this->makeDetail(0, $wid, $id, 45, 0, $option, true, 1);
                if ($mainbuilding >= 1) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Barracks (19)
            if ($barrack == 0 && !$this->inQueue($wid, 19)) {
                $b = $this->makeDetail(0, $wid, $id, 19, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 1, 'valid' => ($mainbuilding >= 1)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 1) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Trapper (36) - Gauls only
            if ($engine->session->data->tribe == 3 && (($trapper == 0 && !$this->inQueue($wid, 36)) || $trapper == 20)) {
                $option = [
                    'requiredBuildings' => [
                        ['buildingType' => 16, 'currentLevel' => $rallypoint, 'requiredLevel' => 1, 'valid' => ($rallypoint >= 1)]
                    ]
                ];
                if ($trapper == 20) {
                    $option['requiredBuildings'][] = ['buildingType' => 36, 'currentLevel' => $trapper, 'requiredLevel' => 20, 'valid' => ($trapper >= 20)];
                }
                $b = $this->makeDetail(0, $wid, $id, 36, 0, $option, true, 1);
                if ($rallypoint >= 1 && ($trapper == 0 || $trapper >= 20)) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Marketplace (17)
            if ($market == 0 && !$this->inQueue($wid, 17)) {
                $b = $this->makeDetail(0, $wid, $id, 17, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 3, 'valid' => ($mainbuilding >= 3)],
                        ['buildingType' => 10, 'currentLevel' => $warehouse, 'requiredLevel' => 1, 'valid' => ($warehouse >= 1)],
                        ['buildingType' => 11, 'currentLevel' => $granary, 'requiredLevel' => 1, 'valid' => ($granary >= 1)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 3 && $warehouse >= 1 && $granary >= 1) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Academy (22)
            if ($academy == 0 && !$this->inQueue($wid, 22)) {
                $b = $this->makeDetail(0, $wid, $id, 22, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 3, 'valid' => ($mainbuilding >= 3)],
                        ['buildingType' => 19, 'currentLevel' => $barrack, 'requiredLevel' => 3, 'valid' => ($barrack >= 3)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 3 && $barrack >= 3) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Blacksmith / Smithy (13)
            if ($blacksmith == 0 && !$this->inQueue($wid, 13)) {
                $b = $this->makeDetail(0, $wid, $id, 13, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 3, 'valid' => ($mainbuilding >= 3)],
                        ['buildingType' => 22, 'currentLevel' => $academy, 'requiredLevel' => 1, 'valid' => ($academy >= 1)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 3 && $academy >= 1) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Stable (20)
            if ($stable == 0 && !$this->inQueue($wid, 20)) {
                $b = $this->makeDetail(0, $wid, $id, 20, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 13, 'currentLevel' => $blacksmith, 'requiredLevel' => 3, 'valid' => ($blacksmith >= 3)],
                        ['buildingType' => 22, 'currentLevel' => $academy, 'requiredLevel' => 5, 'valid' => ($academy >= 5)]
                    ]
                ], true, 1);
                if ($blacksmith >= 3 && $academy >= 5) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Workshop (21)
            if ($workshop == 0 && !$this->inQueue($wid, 21)) {
                $b = $this->makeDetail(0, $wid, $id, 21, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 5, 'valid' => ($mainbuilding >= 5)],
                        ['buildingType' => 22, 'currentLevel' => $academy, 'requiredLevel' => 10, 'valid' => ($academy >= 10)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 5 && $academy >= 10) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Residence (25)
            if ($residence == 0 && $palace == 0 && !$this->inQueue($wid, 25) && !$this->inQueue($wid, 26)) {
                $b = $this->makeDetail(0, $wid, $id, 25, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 5, 'valid' => ($mainbuilding >= 5)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 5) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Palace (26)
            if ($palace == 0 && $residence == 0 && !$this->inQueue($wid, 26) && !$this->inQueue($wid, 25) && !$hasPalaceAnywhere && $hasWW != 40) {
                $b = $this->makeDetail(0, $wid, $id, 26, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 5, 'valid' => ($mainbuilding >= 5)],
                        ['buildingType' => 18, 'currentLevel' => $embassy, 'requiredLevel' => 1, 'valid' => ($embassy >= 1)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 5 && $embassy >= 1) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Treasury (27)
            if ($treasury == 0 && !$this->inQueue($wid, 27) && $hasWW != 40) {
                $b = $this->makeDetail(0, $wid, $id, 27, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 10, 'valid' => ($mainbuilding >= 10)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 10) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Town Hall (24)
            if ($townhall == 0 && !$this->inQueue($wid, 24)) {
                $b = $this->makeDetail(0, $wid, $id, 24, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 10, 'valid' => ($mainbuilding >= 10)],
                        ['buildingType' => 22, 'currentLevel' => $academy, 'requiredLevel' => 10, 'valid' => ($academy >= 10)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 10 && $academy >= 10) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Trade Office (28)
            if ($tradeoffice == 0 && !$this->inQueue($wid, 28)) {
                $b = $this->makeDetail(0, $wid, $id, 28, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 17, 'currentLevel' => $market, 'requiredLevel' => 20, 'valid' => ($market >= 20)],
                        ['buildingType' => 20, 'currentLevel' => $stable, 'requiredLevel' => 10, 'valid' => ($stable >= 10)]
                    ]
                ], true, 1);
                if ($market >= 20 && $stable >= 10) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Tournament Square (14)
            if ($tournamentsquare == 0 && !$this->inQueue($wid, 14)) {
                $b = $this->makeDetail(0, $wid, $id, 14, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 16, 'currentLevel' => $rallypoint, 'requiredLevel' => 15, 'valid' => ($rallypoint >= 15)]
                    ]
                ], true, 1);
                if ($rallypoint >= 15) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Grain Mill (8)
            if ($grainmill == 0 && !$this->inQueue($wid, 8)) {
                $b = $this->makeDetail(0, $wid, $id, 8, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 4, 'currentLevel' => $cropland, 'requiredLevel' => 5, 'valid' => ($cropland >= 5)]
                    ]
                ], true, 1);
                if ($cropland >= 5) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Bakery (9)
            if ($bakery == 0 && !$this->inQueue($wid, 9)) {
                $b = $this->makeDetail(0, $wid, $id, 9, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 8, 'currentLevel' => $grainmill, 'requiredLevel' => 5, 'valid' => ($grainmill >= 5)],
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 5, 'valid' => ($mainbuilding >= 5)],
                        ['buildingType' => 4, 'currentLevel' => $cropland, 'requiredLevel' => 10, 'valid' => ($cropland >= 10)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 5 && $grainmill >= 5 && $cropland >= 10) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Sawmill (5)
            if ($sawmill == 0 && !$this->inQueue($wid, 5)) {
                $b = $this->makeDetail(0, $wid, $id, 5, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 5, 'valid' => ($mainbuilding >= 5)],
                        ['buildingType' => 1, 'currentLevel' => $woodcutter, 'requiredLevel' => 10, 'valid' => ($woodcutter >= 10)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 5 && $woodcutter >= 10) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Brickyard (6)
            if ($brickyard == 0 && !$this->inQueue($wid, 6)) {
                $b = $this->makeDetail(0, $wid, $id, 6, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 5, 'valid' => ($mainbuilding >= 5)],
                        ['buildingType' => 2, 'currentLevel' => $claypit, 'requiredLevel' => 10, 'valid' => ($claypit >= 10)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 5 && $claypit >= 10) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Iron Foundry (7)
            if ($ironfoundry == 0 && !$this->inQueue($wid, 7)) {
                $b = $this->makeDetail(0, $wid, $id, 7, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 5, 'valid' => ($mainbuilding >= 5)],
                        ['buildingType' => 3, 'currentLevel' => $ironmine, 'requiredLevel' => 10, 'valid' => ($ironmine >= 10)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 5 && $ironmine >= 10) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Stonemason's Lodge (34) - Capital only
            if ($stonemasonslodge == 0 && !$this->inQueue($wid, 34) && !empty($village['isMainVillage'])) {
                $b = $this->makeDetail(0, $wid, $id, 34, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 15, 'currentLevel' => $mainbuilding, 'requiredLevel' => 5, 'valid' => ($mainbuilding >= 5)],
                        ['buildingType' => 26, 'currentLevel' => $palace, 'requiredLevel' => 3, 'valid' => ($palace >= 3)]
                    ]
                ], true, 1);
                if ($mainbuilding >= 5 && $palace >= 3) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Brewery (35) - Teutons only
            if ($engine->session->data->tribe == 2 && $brewery == 0 && !$this->inQueue($wid, 35)) {
                $b = $this->makeDetail(0, $wid, $id, 35, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 16, 'currentLevel' => $rallypoint, 'requiredLevel' => 10, 'valid' => ($rallypoint >= 10)],
                        ['buildingType' => 11, 'currentLevel' => $granary, 'requiredLevel' => 20, 'valid' => ($granary >= 20)]
                    ]
                ], true, 1);
                if ($rallypoint >= 10 && $granary >= 20) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Horse Drinking Trough (41) - Romans only
            if ($engine->session->data->tribe == 1 && $horsedrinkingtrough == 0 && !$this->inQueue($wid, 41)) {
                $b = $this->makeDetail(0, $wid, $id, 41, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 16, 'currentLevel' => $rallypoint, 'requiredLevel' => 10, 'valid' => ($rallypoint >= 10)],
                        ['buildingType' => 20, 'currentLevel' => $stable, 'requiredLevel' => 20, 'valid' => ($stable >= 20)]
                    ]
                ], true, 1);
                if ($rallypoint >= 10 && $stable >= 20) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Great Barracks (29) - Non-capital village
            if ($greatbarracks == 0 && !$this->inQueue($wid, 29) && empty($village['isMainVillage'])) {
                $b = $this->makeDetail(0, $wid, $id, 29, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 19, 'currentLevel' => $barrack, 'requiredLevel' => 20, 'valid' => ($barrack >= 20)]
                    ]
                ], true, 1);
                if ($barrack >= 20) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }

            // Great Stable (30) - Non-capital village
            if ($greatstable == 0 && !$this->inQueue($wid, 30) && empty($village['isMainVillage'])) {
                $b = $this->makeDetail(0, $wid, $id, 30, 0, [
                    'requiredBuildings' => [
                        ['buildingType' => 20, 'currentLevel' => $stable, 'requiredLevel' => 20, 'valid' => ($stable >= 20)]
                    ]
                ], true, 1);
                if ($stable >= 20) {
                    $buildable[] = $b;
                } else {
                    $notBuildable[] = $b;
                }
            }
        }

        return array(
            'buildings' => array(
                'buildable' => $buildable,
                'notBuildable' => $notBuildable,
            )
        );
    }

}

?>
