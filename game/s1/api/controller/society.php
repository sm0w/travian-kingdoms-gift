<?php
if (!defined('DIR_ENGINE')) {
    include_once dirname(__FILE__) . '/../../engine/engine.php';
}

$action = isset($data['action']) ? $data['action'] : '';
$params = isset($data['params']) ? $data['params'] : [];

if ($action == "getSharedInformations") {
    $targetVid = isset($params['villageId']) ? (int)$params['villageId'] : 0;
    $cropDetails = null;

    if ($targetVid > 0) {
        $v = query("SELECT `crop`, `maxcrop`, `pcrop` FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$targetVid])->fetch(PDO::FETCH_ASSOC);
        if ($v) {
            $cropDetails = [
                "current" => (float)$v['crop'],
                "max" => (float)($v['maxcrop'] ?: 800),
                "production" => (float)$v['pcrop']
            ];
        }
    }

    echo json_encode([
        "response" => [
            "cropDetails" => $cropDetails,
            "nextAttack" => false,
            "defenders" => [],
            "supportTroops" => []
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif (in_array($action, ['create', 'invite', 'acceptInvitation', 'declineInvitation', 'kick', 'leave', 'close', 'changeDescription'], true)) {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cache = [];
    if ($uid > 0) {
        try {
            query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}society` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(120) NOT NULL,
                `description` TEXT NULL,
                `attitude` INT NOT NULL DEFAULT 0,
                `sharedInformations` INT NOT NULL DEFAULT 0,
                `founderId` INT NOT NULL,
                `createdAt` INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}society_member` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `societyId` INT NOT NULL,
                `playerId` INT NOT NULL,
                `role` TINYINT NOT NULL DEFAULT 0,
                UNIQUE KEY `uniq_soc_player` (`societyId`, `playerId`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            $sid = (int)($params['societyId'] ?? ($params['id'] ?? 0));
            if ($action === 'create') {
                $name = trim((string)($params['name'] ?? 'Secret Society'));
                if ($name === '') $name = 'Secret Society';
                $desc = (string)($params['description'] ?? '');
                $att = (int)($params['attitude'] ?? 0);
                $shared = (int)($params['sharedInformations'] ?? 0);
                query("INSERT INTO `{$engine->server->prefix}society` (`name`, `description`, `attitude`, `sharedInformations`, `founderId`, `createdAt`) VALUES (?, ?, ?, ?, ?, ?)", [
                    $name, $desc, $att, $shared, $uid, time()
                ]);
                $newSid = (int)$engine->sql->lastInsertId();
                if ($newSid > 0) {
                    query("INSERT IGNORE INTO `{$engine->server->prefix}society_member` (`societyId`, `playerId`, `role`) VALUES (?, ?, 1)", [$newSid, $uid]);
                }
            } elseif ($action === 'changeDescription' && $sid > 0) {
                $desc = (string)($params['description'] ?? '');
                query("UPDATE `{$engine->server->prefix}society` SET `description`=? WHERE `id`=? AND `founderId`=?", [$desc, $sid, $uid]);
            } elseif ($action === 'invite' && $sid > 0) {
                $targetPid = (int)($params['playerId'] ?? 0);
                if ($targetPid > 0) {
                    query("INSERT IGNORE INTO `{$engine->server->prefix}society_member` (`societyId`, `playerId`, `role`) VALUES (?, ?, 0)", [$sid, $targetPid]);
                }
            } elseif ($action === 'acceptInvitation' && $sid > 0) {
                query("INSERT IGNORE INTO `{$engine->server->prefix}society_member` (`societyId`, `playerId`, `role`) VALUES (?, ?, 0)", [$sid, $uid]);
            } elseif ($action === 'declineInvitation' && $sid > 0) {
                query("DELETE FROM `{$engine->server->prefix}society_member` WHERE `societyId`=? AND `playerId`=?", [$sid, $uid]);
            } elseif ($action === 'kick' && $sid > 0) {
                $targetPid = (int)($params['playerId'] ?? 0);
                if ($targetPid > 0) {
                    query("DELETE FROM `{$engine->server->prefix}society_member` WHERE `societyId`=? AND `playerId`=?", [$sid, $targetPid]);
                }
            } elseif ($action === 'leave' && $sid > 0) {
                query("DELETE FROM `{$engine->server->prefix}society_member` WHERE `societyId`=? AND `playerId`=?", [$sid, $uid]);
            } elseif ($action === 'close' && $sid > 0) {
                query("DELETE FROM `{$engine->server->prefix}society_member` WHERE `societyId`=?", [$sid]);
                query("DELETE FROM `{$engine->server->prefix}society` WHERE `id`=? AND `founderId`=?", [$sid, $uid]);
            }
        } catch (Throwable $e) {}
        include __DIR__ . '/cache/Society.php';
        if (isset($r)) $cache[] = $r;
    }
    echo json_encode([
        "cache" => $cache,
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} else {
    echo json_encode([
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
}
