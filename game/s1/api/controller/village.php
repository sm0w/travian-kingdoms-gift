<?php

if ($data['action'] == "getAllianceInformation") {
    echo json_encode(array(
        "response" => array("villages" => array()),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getProductionDetails") {
    echo json_encode(array(
        "response" => array(
            "production" => $engine->village->getProductDetail($data['params']['villageId'])
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "updateName") {
    query("UPDATE `" . $engine->server->prefix . "village` SET `vname`=? WHERE `wid`=?;", array($data['params']['villageName'], $data['params']['villageId']));
    $engine->auto->emitEvent([
        "name" => "mapChanged",
        "data" => $data['params']['villageId'],
    ]);
    $engine->auto->emitEvent([
        "name" => "invalidateCache",
        "data" => "MapDetails:{$data['params']['villageId']}",
    ]);
    echo json_encode(array(
        "serialNo" => $engine->session->serialNo(),
        "response" => array(),
        "cache" => array(
            $engine->village->get($data['params']['villageId'])
        ),
        "time" => round(microtime(true) * 1000)
    ));
} elseif ($data['action'] == "checkUnitProduction") {
    $engine->auto->trainComplete($data['params']['villageId']);
    echo json_encode(array(
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getKingdomVillageAttacks") {
    echo json_encode(array(
        "response" => $engine->kingdom->getVillageAttack(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getVictoryPointsAndInfluenceBonus") {
    $vid = (int)($data['params']['villageId'] ?? ($_COOKIE['village'] ?? 0));
    $vData = $vid ? $engine->village->get($vid, false) : null;
    $activeTr = $vData ? (int)($vData['treasures'] ?? 0) : 0;
    echo json_encode(array(
        "response" => [
            'currentTerritoryBonusBoundary' => 100,
            'currentTerritoryBonusFactor' => round(1 + min(0.25, $activeTr * 0.001), 3),
            'homeProductionPerDay' => $activeTr * max(1, (int)$engine->server->speed_world),
            'maxTerritoryBonusFactor' => 1.25,
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getTreasuriesCapacity") {
    $capacity = 4000;
    $villageId = isset($data['params']['villageId']) ? $data['params']['villageId'] : 0;
    $buildings = query("SELECT `type`, `level` FROM `{$engine->server->prefix}field` WHERE `wid`=? AND (`type`=27 OR `type`=28);", [$villageId])->fetchAll();
    if (!empty($buildings)) {
        $capacity = 0;
        foreach ($buildings as $b) {
            $capacity += max(4000, $b['level'] * 4000);
        }
    }
    echo json_encode(array(
        "response" => array(
            "data" => $capacity
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "upgradeToTown") {
    $res = $engine->village->up2Town($data['params']['villageId']);
    if (empty($res['ok'])) {
        echo json_encode(array(
            "errors" => array(array("message" => $res['error'] ?? "UpgradeFailed")),
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ));
    } else {
        echo json_encode(array(
            "response" => [],
            "cache" => [
                array(
                    'name' => 'Collection:Village:own',
                    'data' => array(
                        'cache' => $engine->village->getAll('own'),
                        'operation' => 1,
                    ),
                ),
                $engine->village->get($data['params']['villageId']),
                $engine->building->getBuildings($data['params']['villageId']),
                $engine->account->getAjax($_SESSION[$engine->server->prefix . 'uid']),
            ],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ));
    }
} elseif ($data['action'] == "useOasis") {
    $vid = (int)($data['params']['villageId'] ?? 0);
    $oid = (int)($data['params']['oasisId'] ?? 0);
    $res = $engine->oasis->useOasis($vid, $oid);
    if (empty($res['ok'])) {
        echo json_encode([
            "errors" => [["message" => $res['error'] ?? 'Error']],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } else {
        echo json_encode([
            "response" => $engine->oasis->getList($vid),
            "cache" => [
                $engine->village->get($vid),
                [
                    'name' => 'Collection:Village:own',
                    'data' => ['cache' => $engine->village->getAll('own'), 'operation' => 1],
                ],
            ],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    }
} elseif ($data['action'] == "clearOasis") {
    $vid = (int)($data['params']['villageId'] ?? 0);
    $oid = (int)($data['params']['oasisId'] ?? 0);
    $res = $engine->oasis->clearOasis($vid, $oid);
    echo json_encode([
        "response" => $engine->oasis->getList($vid),
        "cache" => [
            $engine->village->get($vid),
            [
                'name' => 'Collection:Village:own',
                'data' => ['cache' => $engine->village->getAll('own'), 'operation' => 1],
            ],
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getVillagesWithInfluenceOnOasisForPlayer") {
    $oid = (int)($data['params']['oasisId'] ?? 0);
    $pid = (int)($data['params']['playerId'] ?? ($_SESSION[$engine->server->prefix . 'uid'] ?? 0));
    echo json_encode([
        "response" => $engine->oasis->getVillagesWithInfluenceOnOasisForPlayer($oid, $pid),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "toggleAllowTributeCollection") {
    $wid = (int)($data['params']['villageId'] ?? 0);
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cache = [];
    if ($wid > 0 && $uid > 0) {
        try {
            $col = query("SHOW COLUMNS FROM `{$engine->server->prefix}village` LIKE 'allowTributeCollection'")->fetch();
            if (!$col) {
                query("ALTER TABLE `{$engine->server->prefix}village` ADD COLUMN `allowTributeCollection` TINYINT(1) NOT NULL DEFAULT 1");
            }
            query("UPDATE `{$engine->server->prefix}village` SET `allowTributeCollection` = 1 - `allowTributeCollection` WHERE `wid`=? AND `owner`=?", [$wid, $uid]);
            $cache[] = $engine->village->get($wid);
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "cache" => $cache,
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "grantProtection") {
    $wid = (int)($data['params']['villageId'] ?? 0);
    $callerUid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    if ($wid > 0 && $callerUid > 0) {
        $caller = query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$callerUid])->fetch(PDO::FETCH_ASSOC);
        $callerKid = $caller ? (int)$caller['kingdom'] : 0;
        $role = $callerKid > 0 ? (int)$engine->kingdom->getRole($callerKid, $callerUid) : 0;
        if ($callerKid > 0 && ($role === 1 || $role === 2)) {
            $v = query("SELECT v.`owner`, u.`kingdom`, u.`protection` FROM `{$engine->server->prefix}village` v INNER JOIN `{$engine->server->prefix}user` u ON v.`owner`=u.`uid` WHERE v.`wid`=? LIMIT 1", [$wid])->fetch(PDO::FETCH_ASSOC);
            if ($v && (int)$v['kingdom'] === $callerKid && (int)$v['protection'] <= time()) {
                query("UPDATE `{$engine->server->prefix}user` SET `protection`=? WHERE `uid`=?", [time() + 86400, (int)$v['owner']]);
            }
        }
    }
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "processRobberCamp") {
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "clickSpecial") {
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getPreparedFireworks") {
    $prefix = $engine->server->prefix;
    $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
    $stockpiles = [];
    if ($uid > 0) {
        $vList = query("SELECT `wid`, `vname` FROM `{$prefix}village` WHERE `owner`=? ORDER BY `wid` ASC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($vList as $vr) {
            $stockpiles[] = [
                'villageId' => (int)$vr['wid'],
                'villageName' => (string)$vr['vname'],
                'status' => 'active',
                'fireworks' => 0,
                'superFireworks' => 0,
            ];
        }
    }
    echo json_encode([
        "response" => $stockpiles,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
}