<?php

class Notification {

    public function getAll($id = null, $timedOnly = false) {
        global $engine;
        if ($id === null) {
            $id = $_SESSION[$engine->server->prefix . 'uid'];
        }
        $n = query("SELECT * FROM `" . $engine->server->prefix . "notification` WHERE `player`=?;", array($id))->fetchAll(PDO::FETCH_ASSOC);
        $r = array();
        for ($i = 0; $i < count($n); $i++) {
            $typeNum = (int)$n[$i]['type'];
            $isTimed = ($typeNum >= 70 && $typeNum <= 99);
            if ($timedOnly !== $isTimed) {
                continue;
            }
            $expVal = (int)($n[$i]['expire'] ?? 0);
            $d = [
                "id" => (int)$n[$i]['id'],
                "itemId" => $n[$i]['itemId'],
                "type" => $typeNum,
                "pId" => (int)$n[$i]['player'],
                "count" => (int)$n[$i]['count'],
                "icon" => !empty($n[$i]['icon']) ? $n[$i]['icon'] : 'feature_report_medium_flat_black',
                "expireTime" => $isTimed ? $expVal : 0,
                "time" => (int)time() - 10,
                "payload" => ["tooltipData" => ""],
            ];
            array_push($r, array(
                "name" => "Notifications:" . $n[$i]['id'],
                "data" => $d,
            ));
        }
        return $r;
    }

    public function add($uid, $type, $itemId, $icon, $expire = 2592000) {
        global $engine;

        $numtype = query("SELECT * FROM `" . $engine->server->prefix . "notification` WHERE `player`=? AND `type`=?;", [$uid, $type])->rowCount();
        if ($numtype == 0)
            query("INSERT INTO `" . $engine->server->prefix . "notification` (`player`,`type`,`itemId`,`icon`,`expire`) VALUES (?,?,?,?,?);", [$uid, $type, $itemId, $icon, $expire]);
        else
            query("UPDATE `" . $engine->server->prefix . "notification` SET `count`=`count`+1, `itemId`=?, `icon`=? WHERE `player`=? AND `type`=?", [$itemId, $icon, $uid, $type]);

        // Send Notification Cache
        $isTimedType = ((int)$type >= 70 && (int)$type <= 99);
        $engine->auto->emitCache($uid, [
            "name" => "Collection:Notifications:" . ($isTimedType ? "timed" : ""),
            "data" => array(
                "operation" => 1,
                "cache" => $this->getAll($uid, $isTimedType),
            ),
        ]);
    }

    public function delete($id, $all = false) {
        global $engine;
        if ($all === false) {
            $owner = query("SELECT * FROM `" . $engine->server->prefix . "notification` WHERE `id`=?;", [$id])->fetch(PDO::FETCH_ASSOC);
            if ($owner) {
                query("DELETE FROM `" . $engine->server->prefix . "notification` WHERE `id`=?;", [$id]);
                $engine->auto->emitCache($owner['player'], [
                    "name" => "Collection:Notifications:",
                    "data" => array(
                        "operation" => 1,
                        "cache" => $this->getAll($owner['player']),
                    ),
                ]);
            }
        } else {
            query("DELETE FROM `" . $engine->server->prefix . "notification` WHERE `player`=?;", [$id]);
            $engine->auto->emitCache($id, [
                "name" => "Collection:Notifications:",
                "data" => array(
                    "operation" => 1,
                    "cache" => $this->getAll($id),
                ),
            ]);
        }
    }

    public function deleteByType($uid, $type) {
        global $engine;
        query("DELETE FROM `" . $engine->server->prefix . "notification` WHERE `type`=? AND `player`=?;", [$type, $uid]);
        $engine->auto->emitCache($uid, [
            "name" => "Collection:Notifications:",
            "data" => array(
                "operation" => 1,
                "cache" => $this->getAll($uid),
            ),
        ]);
    }

}
