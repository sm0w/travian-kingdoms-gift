<?php

$action = $data['action'] ?? '';
$params = $data['params'] ?? [];
$uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
$cache = [];
$errors = [];

if ($uid > 0) {
    try {
        query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}champion` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `uid` INT NOT NULL,
            `type` INT NOT NULL,
            `level` INT NOT NULL DEFAULT 0,
            `villageId` INT NOT NULL DEFAULT 0,
            `slot` TINYINT NOT NULL DEFAULT 0,
            UNIQUE KEY `uniq_uid_type` (`uid`, `type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $cType = isset($params['championType']) ? (int)$params['championType'] : (isset($params['type']) ? (int)$params['type'] : -1);
        $wid = (int)($params['villageId'] ?? 0);
        $vSlot = isset($params['villageSlot']) ? (int)$params['villageSlot'] : -1;

        if ($action === 'assign' && $wid > 0 && $cType >= 0 && $cType <= 11) {
            $vRow = query("SELECT `wid`, `owner`, `town` FROM `{$engine->server->prefix}village` WHERE `wid`=? AND `owner`=? LIMIT 1", [$wid, $uid])->fetch(PDO::FETCH_ASSOC);
            if (!$vRow) {
                $errors[] = ["message" => "VillageNotFound"];
            } else {
                $maxVillageSlots = !empty($vRow['town']) ? 2 : 1;
                $usedInVil = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}champion` WHERE `uid`=? AND `villageId`=? AND `type`<>?", [$uid, $wid, $cType])->fetchColumn();
                $totalAssigned = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}champion` WHERE `uid`=? AND `villageId`>0 AND `type`<>?", [$uid, $cType])->fetchColumn();
                $maxTotalSlots = 3; // Default 2 + extra 1 allowed
                if ($usedInVil >= $maxVillageSlots || $totalAssigned >= $maxTotalSlots) {
                    $errors[] = ["message" => "ChampionSlotLimitReached"];
                } else {
                    $slot = $usedInVil + 1;
                    $exists = query("SELECT `id`, `villageId` FROM `{$engine->server->prefix}champion` WHERE `uid`=? AND `type`=? LIMIT 1", [$uid, $cType])->fetch(PDO::FETCH_ASSOC);
                    $prevWid = $exists ? (int)$exists['villageId'] : 0;
                    if ($exists) {
                        query("UPDATE `{$engine->server->prefix}champion` SET `villageId`=?, `slot`=? WHERE `id`=?", [$wid, $slot, $exists['id']]);
                    } else {
                        query("INSERT INTO `{$engine->server->prefix}champion` (`uid`, `type`, `level`, `villageId`, `slot`) VALUES (?, ?, 0, ?, ?)", [$uid, $cType, $wid, $slot]);
                    }
                    $cache[] = $engine->village->get($wid);
                    if ($prevWid > 0 && $prevWid !== $wid) {
                        $cache[] = $engine->village->get($prevWid);
                    }
                }
            }
        } elseif ($action === 'unassign') {
            $affectedWid = $wid;
            if ($wid > 0 && $vSlot >= 0) {
                query("UPDATE `{$engine->server->prefix}champion` SET `villageId`=0, `slot`=0 WHERE `uid`=? AND `villageId`=? AND (`slot`=? OR `slot`=?)", [$uid, $wid, $vSlot, $vSlot + 1]);
            } elseif ($cType >= 0) {
                $curWid = (int)query("SELECT `villageId` FROM `{$engine->server->prefix}champion` WHERE `uid`=? AND `type`=? LIMIT 1", [$uid, $cType])->fetchColumn();
                if ($affectedWid <= 0) $affectedWid = $curWid;
                query("UPDATE `{$engine->server->prefix}champion` SET `villageId`=0, `slot`=0 WHERE `uid`=? AND `type`=?", [$uid, $cType]);
            }
            if ($affectedWid > 0) {
                $cache[] = $engine->village->get($affectedWid);
            }
        } elseif ($action === 'upgrade' && $cType >= 0 && $cType <= 11) {
            $curRow = query("SELECT * FROM `{$engine->server->prefix}champion` WHERE `uid`=? AND `type`=? LIMIT 1", [$uid, $cType])->fetch(PDO::FETCH_ASSOC);
            $curLvl = $curRow ? (int)$curRow['level'] : 0;
            if ($curLvl >= 3) {
                $errors[] = ["message" => "MaxLevelReached"];
            } else {
                $tabletType = 163 + $curLvl;
                $tabRow = query("SELECT `id`, `amount` FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `type`=? AND `amount`>0 LIMIT 1", [$uid, $tabletType])->fetch(PDO::FETCH_ASSOC);
                if (!$tabRow) {
                    $errors[] = ["message" => "NotEnoughItems"];
                } else {
                    if ((int)$tabRow['amount'] > 1) {
                        query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`-1 WHERE `id`=?", [$tabRow['id']]);
                    } else {
                        query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$tabRow['id']]);
                    }
                    $cache[] = $engine->item->getAll('own', true);
                    if ($curRow) {
                        query("UPDATE `{$engine->server->prefix}champion` SET `level`=`level`+1 WHERE `id`=?", [$curRow['id']]);
                        if ((int)$curRow['villageId'] > 0) {
                            $cache[] = $engine->village->get((int)$curRow['villageId']);
                        }
                    } else {
                        query("INSERT INTO `{$engine->server->prefix}champion` (`uid`, `type`, `level`, `villageId`, `slot`) VALUES (?, ?, 1, 0, 0)", [$uid, $cType]);
                    }
                }
            }
        }

        include __DIR__ . '/cache/Champion.php';
        if (isset($r)) $cache[] = $r;
    } catch (Throwable $e) {}
}

if (!empty($errors)) {
    echo json_encode([
        "errors" => $errors,
        "cache" => $cache,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} else {
    echo json_encode([
        "cache" => $cache,
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
}
