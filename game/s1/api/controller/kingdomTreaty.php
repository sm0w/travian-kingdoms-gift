<?php

$action = $data['action'] ?? '';
$params = $data['params'] ?? [];
$uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);

try {
    query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}kingdom_treaty` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `fromKingdomId` INT NOT NULL,
        `toKingdomId` INT NOT NULL,
        `type` INT NOT NULL DEFAULT 1,
        `status` TINYINT NOT NULL DEFAULT 0,
        `createdAt` INT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) {}

$u = $uid > 0 ? query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC) : null;
$myKid = $u ? (int)$u['kingdom'] : 0;
$myRole = $myKid > 0 ? (int)$engine->kingdom->getRole($myKid, $uid) : 0;
$affectedKids = $myKid > 0 ? [$myKid] : [];

if ($myKid > 0 && ($myRole === 1 || $myRole === 2)) {
    if ($action === 'offer') {
        $toKid = (int)($params['kingdomId'] ?? ($params['targetKingdomId'] ?? 0));
        $type = (int)($params['type'] ?? 1);
        if ($toKid > 0 && $myKid !== $toKid) {
            $existing = query("SELECT `id` FROM `{$engine->server->prefix}kingdom_treaty` WHERE (`fromKingdomId`=? AND `toKingdomId`=?) OR (`fromKingdomId`=? AND `toKingdomId`=?) LIMIT 1", [$myKid, $toKid, $toKid, $myKid])->fetchColumn();
            if ($existing) {
                query("UPDATE `{$engine->server->prefix}kingdom_treaty` SET `fromKingdomId`=?, `toKingdomId`=?, `type`=?, `status`=0, `createdAt`=? WHERE `id`=?", [$myKid, $toKid, $type, time(), $existing]);
            } else {
                query("INSERT INTO `{$engine->server->prefix}kingdom_treaty` (`fromKingdomId`, `toKingdomId`, `type`, `status`, `createdAt`) VALUES (?, ?, ?, 0, ?)", [
                    $myKid, $toKid, $type, time()
                ]);
            }
            $affectedKids[] = $toKid;
        }
    } elseif ($action === 'accept') {
        $tid = (int)($params['id'] ?? ($params['treatyId'] ?? 0));
        $tr = $tid > 0 ? query("SELECT * FROM `{$engine->server->prefix}kingdom_treaty` WHERE `id`=? AND `toKingdomId`=? LIMIT 1", [$tid, $myKid])->fetch(PDO::FETCH_ASSOC) : null;
        if ($tr) {
            query("UPDATE `{$engine->server->prefix}kingdom_treaty` SET `status`=1 WHERE `id`=?", [$tid]);
            $affectedKids[] = (int)$tr['fromKingdomId'];
        }
    } elseif ($action === 'deny' || $action === 'cancel') {
        $tid = (int)($params['id'] ?? ($params['treatyId'] ?? 0));
        $tr = $tid > 0 ? query("SELECT * FROM `{$engine->server->prefix}kingdom_treaty` WHERE `id`=? AND (`fromKingdomId`=? OR `toKingdomId`=?) LIMIT 1", [$tid, $myKid, $myKid])->fetch(PDO::FETCH_ASSOC) : null;
        if ($tr) {
            query("DELETE FROM `{$engine->server->prefix}kingdom_treaty` WHERE `id`=?", [$tid]);
            $affectedKids[] = (int)$tr['fromKingdomId'];
            $affectedKids[] = (int)$tr['toKingdomId'];
        }
    }
}

$cache = [];
foreach (array_unique($affectedKids) as $akid) {
    $kCache = $engine->kingdom->get($akid, true);
    if ($akid === $myKid) {
        $cache[] = $kCache;
    }
    $members = query("SELECT `uid` FROM `{$engine->server->prefix}user` WHERE `kingdom`=?", [$akid])->fetchAll(PDO::FETCH_COLUMN);
    foreach ($members as $muid) {
        if ((int)$muid !== $uid) {
            $engine->auto->emitCache((int)$muid, $kCache);
        }
    }
}

echo json_encode([
    "cache" => $cache,
    "response" => ["success" => true],
    "serialNo" => $engine->session->serialNo(),
    "time" => round(microtime(true) * 1000),
]);
