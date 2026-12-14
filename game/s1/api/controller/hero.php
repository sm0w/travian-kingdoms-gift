<?php

if ($data['action'] == "getValuePoints") {
    echo json_encode([
        "response" => [
            "attBonus" => 0.2,
            "defBonus" => 0.2,
            "fightStrength" => 800,
            "fightStrengthBaseLevel" => 4,
            "maxPerSkill" => 100,
            "resBonusAll" => 5,
            "resBonusBaseAll" => 20,
            "resBonusBaseSingle" => 60,
            "resBonusSingle" => 20,
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "addAttributePoints") {
    $engine->hero->addAttr($data['params']);
    echo json_encode([
        "cache" => [
            $engine->hero->get($_SESSION[$engine->server->prefix . 'uid']),
        ],
        "response" => [
            "attBonus" => 0.2,
            "defBonus" => 0.2,
            "fightStrength" => 800,
            "fightStrengthBaseLevel" => 4,
            "maxPerSkill" => 100,
            "resBonusAll" => 5,
            "resBonusBaseAll" => 20,
            "resBonusBaseSingle" => 60,
            "resBonusSingle" => 20,
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "confirmHeroLevelUp") {
    query("UPDATE `{$engine->server->prefix}hero` SET `levelUp`=? WHERE `owner`=?", [0, $_SESSION[$engine->server->prefix . 'uid']]);
    echo json_encode([
        "cache" => [
            $engine->hero->get($_SESSION[$engine->server->prefix . 'uid']),
        ],
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "saveFace") {

    $engine->hero->saveFace($_SESSION[$engine->server->prefix . 'avatar'], $data['params']);
    echo json_encode(array(
        "cache" => array(
            $engine->hero->getFace($_SESSION[$engine->server->prefix . 'uid'], $_SESSION[$engine->server->prefix . 'avatar'])
        ),
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getLastInventoryView") {
    echo json_encode([
        "response" => ["data" => time()],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "revive") {
    $cache = $engine->hero->revive($_SESSION[$engine->server->prefix.'uid'],$data['params']['villageId']);
    echo json_encode([
        "cache" => $cache['cache'],
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "switchItems") {
    $engine->item->swap($data['params']);
    echo json_encode([
        "cache" => [
            [
                "name" => "Collection:HeroItem:own",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->item->getAll('own'),
                ]
            ],
        ],
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "useItem") {
    $r = $engine->item->useItem($data['params']);
    echo json_encode([
        "cache" => $r['cache'],
        "response" => $r['response'],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getTreasureSellPrice") {
    echo json_encode([
        "response" => [
            1 => 100,
            2 => 100,
            3 => 100,
            4 => 0,
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getDurationToClosestVillageWithInfluence") {
    echo json_encode([
        "response" => [
            "data" => 19,
            "playerId" => 0,
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getResourceForResourceChest") {
    $percent = isset($data['params']['percent']) ? (float)$data['params']['percent'] : 1.0;
    $baseAmount = round(1000 * max(1, $percent));
    echo json_encode([
        "response" => [
            "deltaForNextUse" => 0,
            "resources" => [
                1 => $baseAmount,
                2 => $baseAmount,
                3 => $baseAmount,
                4 => $baseAmount,
            ],
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "setLastInventoryView") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    if ($uid > 0) {
        $_SESSION[$engine->server->prefix . 'lastInventoryView'] = time();
    }
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "upgradeItem" || $data['action'] == "mergeItem" || $data['action'] == "bandagesUpgrade" || $data['action'] == "transformPiles") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $targetId = (int)($data['params']['targetItemId'] ?? ($data['params']['itemId'] ?? ($data['params']['id'] ?? 0)));
    $gemId = (int)($data['params']['upgradeItemId'] ?? ($data['params']['sourceItemId'] ?? 0));
    $cache = [];
    if ($uid > 0) {
        try {
            if ($data['action'] == "upgradeItem" && $targetId > 0) {
                $item = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=? AND `owner`=? LIMIT 1", [$targetId, $uid])->fetch(PDO::FETCH_ASSOC);
                if ($item) {
                    $curUpg = is_numeric($item['upgrade'] ?? null) ? (int)$item['upgrade'] : 0;
                    if ($curUpg < 5) {
                        if ($gemId > 0) {
                            $gem = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=? AND `owner`=? LIMIT 1", [$gemId, $uid])->fetch(PDO::FETCH_ASSOC);
                            if ($gem) {
                                if ((int)$gem['amount'] > 1) {
                                    query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`-1 WHERE `id`=?", [$gem['id']]);
                                } else {
                                    query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$gem['id']]);
                                }
                            }
                        }
                        query("UPDATE `{$engine->server->prefix}hero_item` SET `upgrade`=? WHERE `id`=? AND `owner`=?", [(string)($curUpg + 1), $targetId, $uid]);
                        $engine->item->syncHeroEquipmentStats($uid);
                    }
                }
            } elseif ($data['action'] == "bandagesUpgrade" && $targetId > 0) {
                $item = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=? AND `owner`=? LIMIT 1", [$targetId, $uid])->fetch(PDO::FETCH_ASSOC);
                if ($item && ((int)$item['type'] === 117 || (int)$item['type'] === 118)) {
                    $newType = ((int)$item['type'] === 117) ? 141 : 142;
                    query("UPDATE `{$engine->server->prefix}hero_item` SET `type`=? WHERE `id`=? AND `owner`=?", [$newType, $targetId, $uid]);
                }
            } elseif ($data['action'] == "mergeItem" && $targetId > 0 && $gemId > 0 && $targetId !== $gemId) {
                $it1 = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=? AND `owner`=? LIMIT 1", [$targetId, $uid])->fetch(PDO::FETCH_ASSOC);
                $it2 = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=? AND `owner`=? LIMIT 1", [$gemId, $uid])->fetch(PDO::FETCH_ASSOC);
                if ($it1 && $it2 && (int)$it1['type'] === (int)$it2['type']) {
                    query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`+? WHERE `id`=?", [(int)$it2['amount'], $it1['id']]);
                    query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$it2['id']]);
                }
            }
            $cache[] = $engine->item->getAll('own', true);
            $cache[] = $engine->hero->get($uid);
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "cache" => $cache,
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "distributeFireworks") {
    $prefix = $engine->server->prefix;
    $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
    $itemType = (int)($data['params']['itemType'] ?? 0);
    $cache = [];
    $stockpiles = [];
    if ($uid > 0 && in_array($itemType, [155, 156], true)) {
        try {
            $fwItem = query("SELECT * FROM `{$prefix}hero_item` WHERE `owner`=? AND `type`=? AND `amount`>0 LIMIT 1", [$uid, (string)$itemType])->fetch(PDO::FETCH_ASSOC);
            if ($fwItem) {
                $newAmt = (int)$fwItem['amount'] - 1;
                if ($newAmt > 0) {
                    query("UPDATE `{$prefix}hero_item` SET `amount`=? WHERE `id`=?", [$newAmt, $fwItem['id']]);
                } else {
                    query("DELETE FROM `{$prefix}hero_item` WHERE `id`=?", [$fwItem['id']]);
                }
                $gain = ($itemType == 156) ? 500 : 250;
                $pts = ($itemType == 156) ? 3 : 1;
                $curFw = $engine->account->getPlayerMetaInt($uid, 'fireworks_sent', 0);
                $engine->account->setPlayerMeta($uid, 'fireworks_sent', $curFw + $pts);
                $vList = query("SELECT `wid`, `vname` FROM `{$prefix}village` WHERE `owner`=? ORDER BY `wid` ASC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
                foreach ($vList as $vr) {
                    query("UPDATE `{$prefix}village` SET `wood`=LEAST(`maxstore`, `wood`+?), `clay`=LEAST(`maxstore`, `clay`+?), `iron`=LEAST(`maxstore`, `iron`+?), `crop`=LEAST(`maxcrop`, `crop`+?) WHERE `wid`=?", [$gain, $gain, $gain, $gain, $vr['wid']]);
                    $stockpiles[] = [
                        'villageId' => (int)$vr['wid'],
                        'villageName' => (string)$vr['vname'],
                        'status' => 'active',
                        'fireworks' => ($itemType == 155 ? 1 : 0),
                        'superFireworks' => ($itemType == 156 ? 1 : 0),
                    ];
                    $cache[] = $engine->village->get($vr['wid']);
                }
                $cache[] = $engine->item->getAll('own', true);
            }
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "cache" => $cache,
        "response" => $stockpiles,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
}