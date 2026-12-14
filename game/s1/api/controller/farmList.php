<?php
include_once __DIR__ . '/../../engine/farmlist_helper.php';

$prefix = $engine->server->prefix;
$uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
$activeWid = (int)($_COOKIE['village'] ?? 0);
$action = $data['action'] ?? '';
$params = $data['params'] ?? [];
$response = [];
$cache = [];

FarmListHelper::ensureDefaultList($prefix, $uid);

if ($action == "checkTarget") {
    $vid = (int)($params['villageId'] ?? 0);
    $v = query("SELECT * FROM `{$prefix}village` WHERE `wid`=? LIMIT 1", [$vid])->fetch(PDO::FETCH_ASSOC);
    $w = $engine->world->getMapDetail($vid);
    $isOasis = !empty($w['isOasis']);
    $response = [
        "valid" => ($v || $isOasis) ? true : false,
        "isOasis" => $isOasis,
    ];
} elseif ($action == "createList" && $uid > 0) {
    $rulesBal = class_exists('GameRulesConfig') ? (GameRulesConfig::get($prefix)['balancing'] ?? []) : [];
    $maxLists = max(1, (int)($rulesBal['farmlist_max_lists'] ?? 100));
    $curListCnt = (int)query("SELECT COUNT(*) FROM `{$prefix}farmlist` WHERE `owner`=?", [$uid])->fetchColumn();
    if ($curListCnt >= $maxLists) {
        $response = ["success" => false, "error" => "MaxFarmListsReached"];
    } else {
        $name = trim((string)($params['name'] ?? 'Yağma Listesi'));
        if ($name === '') $name = 'Yağma Listesi';
        $name = mb_substr($name, 0, 30);
        $maxOrd = (int)query("SELECT COALESCE(MAX(`order_nr`), 0) FROM `{$prefix}farmlist` WHERE `owner`=?", [$uid])->fetchColumn();
        query("INSERT INTO `{$prefix}farmlist` (`owner`, `name`, `is_default`, `order_nr`, `last_sent`) VALUES (?, ?, 0, ?, 0)", [$uid, $name, $maxOrd + 1]);
        $newId = (int)$engine->sql->lastInsertId();
        $response = ["listId" => $newId, "name" => $name];
        $cache[] = FarmListHelper::getListCollectionCache($prefix, $uid);
        $cache[] = FarmListHelper::getEntryCollectionCache($prefix, $newId, $activeWid);
    }
} elseif ($action == "editList" && $uid > 0) {
    $listId = (int)($params['listId'] ?? 0);
    $name = trim((string)($params['name'] ?? ''));
    if ($listId > 0 && $name !== '') {
        query("UPDATE `{$prefix}farmlist` SET `name`=? WHERE `id`=? AND `owner`=?", [mb_substr($name, 0, 30), $listId, $uid]);
    }
    $response = ["success" => true];
    $cache[] = FarmListHelper::getListCollectionCache($prefix, $uid);
} elseif ($action == "deleteList" && $uid > 0) {
    $listId = (int)($params['listId'] ?? 0);
    $listRow = query("SELECT * FROM `{$prefix}farmlist` WHERE `id`=? AND `owner`=? LIMIT 1", [$listId, $uid])->fetch(PDO::FETCH_ASSOC);
    if ($listRow && empty($listRow['is_default'])) {
        query("DELETE FROM `{$prefix}farmlist_entry` WHERE `listId`=? AND `owner`=?", [$listId, $uid]);
        query("DELETE FROM `{$prefix}farmlist` WHERE `id`=? AND `owner`=?", [$listId, $uid]);
    }
    $response = ["success" => true];
    $cache[] = FarmListHelper::getListCollectionCache($prefix, $uid);
} elseif ($action == "changeListOrder" && $uid > 0) {
    $listId = (int)($params['listId'] ?? 0);
    $newOrder = max(1, (int)($params['orderNr'] ?? ($params['newOrder'] ?? 1)));
    $lists = query("SELECT `id` FROM `{$prefix}farmlist` WHERE `owner`=? AND `is_default`=0 ORDER BY `order_nr` ASC, `id` ASC", [$uid])->fetchAll(PDO::FETCH_COLUMN);
    $lists = array_values(array_map('intval', $lists));
    $curPos = array_search($listId, $lists, true);
    if ($curPos !== false) {
        array_splice($lists, $curPos, 1);
        $targetIdx = max(0, min(count($lists), $newOrder - 1));
        array_splice($lists, $targetIdx, 0, [$listId]);
        foreach ($lists as $idx => $lid) {
            query("UPDATE `{$prefix}farmlist` SET `order_nr`=? WHERE `id`=? AND `owner`=?", [$idx + 1, $lid, $uid]);
        }
    }
    $response = ["success" => true];
    $cache[] = FarmListHelper::getListCollectionCache($prefix, $uid);
} elseif (($action == "addEntry" || $action == "toggleEntry") && $uid > 0) {
    $listId = (int)($params['listId'] ?? 0);
    $targetWid = (int)($params['villageId'] ?? 0);
    $units = isset($params['units']) && is_array($params['units']) ? $params['units'] : [1 => 5, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0];
    $listRow = query("SELECT * FROM `{$prefix}farmlist` WHERE `id`=? AND `owner`=? LIMIT 1", [$listId, $uid])->fetch(PDO::FETCH_ASSOC);
    if ($listRow && $targetWid !== 0) {
        $existing = query("SELECT `id` FROM `{$prefix}farmlist_entry` WHERE `listId`=? AND `targetVillageId`=? LIMIT 1", [$listId, $targetWid])->fetchColumn();
        if ($existing) {
            if ($action == "toggleEntry") {
                query("DELETE FROM `{$prefix}farmlist_entry` WHERE `id`=?", [(int)$existing]);
            }
        } else {
            $rulesBal = class_exists('GameRulesConfig') ? (GameRulesConfig::get($prefix)['balancing'] ?? []) : [];
            $defLim = max(1, (int)($rulesBal['farmlist_default_limit'] ?? 10));
            $vilLim = max(1, (int)($rulesBal['farmlist_village_limit'] ?? 100));
            $maxAllowed = !empty($listRow['is_default']) ? $defLim : $vilLim;
            $curCnt = (int)query("SELECT COUNT(*) FROM `{$prefix}farmlist_entry` WHERE `listId`=?", [$listId])->fetchColumn();
            if ($curCnt < $maxAllowed) {
                $cleanUnits = [];
                for ($u = 1; $u <= 6; $u++) {
                    $cleanUnits[$u] = max(0, (int)($units[$u] ?? 0));
                }
                query("INSERT INTO `{$prefix}farmlist_entry` (`listId`, `owner`, `targetVillageId`, `units`) VALUES (?, ?, ?, ?)", [
                    $listId, $uid, $targetWid, json_encode($cleanUnits)
                ]);
            }
        }
        $cache[] = FarmListHelper::getListCollectionCache($prefix, $uid);
        $cache[] = FarmListHelper::getEntryCollectionCache($prefix, $listId, $activeWid);
    }
    $response = ["success" => true];
} elseif (($action == "removeEntry" || $action == "deleteEntry") && $uid > 0) {
    $entryId = (int)($params['entryId'] ?? ($params['id'] ?? 0));
    $listId = (int)($params['listId'] ?? 0);
    $entryIds = isset($params['entryIds']) && is_array($params['entryIds']) ? array_map('intval', $params['entryIds']) : ($entryId > 0 ? [$entryId] : []);
    $affectedLists = $listId > 0 ? [$listId] : [];
    if (!empty($entryIds)) {
        $ph = implode(',', array_fill(0, count($entryIds), '?'));
        $rows = query("SELECT `listId` FROM `{$prefix}farmlist_entry` WHERE `owner`=? AND `id` IN ($ph)", array_merge([$uid], $entryIds))->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as $lid) $affectedLists[] = (int)$lid;
        query("DELETE FROM `{$prefix}farmlist_entry` WHERE `owner`=? AND `id` IN ($ph)", array_merge([$uid], $entryIds));
    }
    $cache[] = FarmListHelper::getListCollectionCache($prefix, $uid);
    foreach (array_unique($affectedLists) as $lid) {
        $cache[] = FarmListHelper::getEntryCollectionCache($prefix, $lid, $activeWid);
    }
    $response = ["success" => true];
} elseif ($action == "copyEntry" && $uid > 0) {
    $entryId = (int)($params['entryId'] ?? 0);
    $newListId = (int)($params['newListId'] ?? ($params['listId'] ?? 0));
    $src = query("SELECT * FROM `{$prefix}farmlist_entry` WHERE `id`=? AND `owner`=? LIMIT 1", [$entryId, $uid])->fetch(PDO::FETCH_ASSOC);
    $dstList = query("SELECT * FROM `{$prefix}farmlist` WHERE `id`=? AND `owner`=? LIMIT 1", [$newListId, $uid])->fetch(PDO::FETCH_ASSOC);
    if ($src && $dstList) {
        $exists = query("SELECT `id` FROM `{$prefix}farmlist_entry` WHERE `listId`=? AND `targetVillageId`=? LIMIT 1", [$newListId, $src['targetVillageId']])->fetchColumn();
        if (!$exists) {
            query("INSERT INTO `{$prefix}farmlist_entry` (`listId`, `owner`, `targetVillageId`, `units`) VALUES (?, ?, ?, ?)", [
                $newListId, $uid, $src['targetVillageId'], $src['units']
            ]);
        }
        $cache[] = FarmListHelper::getListCollectionCache($prefix, $uid);
        $cache[] = FarmListHelper::getEntryCollectionCache($prefix, $newListId, $activeWid);
    }
    $response = ["success" => true];
} elseif ($action == "editTroops" && $uid > 0) {
    $entryIds = isset($params['entryIds']) && is_array($params['entryIds']) ? array_map('intval', $params['entryIds']) : (!empty($params['entryId']) ? [(int)$params['entryId']] : []);
    $rawUnits = isset($params['units']) && is_array($params['units']) ? $params['units'] : [];
    $cleanUnits = [];
    for ($u = 1; $u <= 6; $u++) {
        $cleanUnits[$u] = max(0, (int)($rawUnits[$u] ?? 0));
    }
    $affectedLists = [];
    if (!empty($entryIds)) {
        $ph = implode(',', array_fill(0, count($entryIds), '?'));
        $rows = query("SELECT `id`, `listId` FROM `{$prefix}farmlist_entry` WHERE `owner`=? AND `id` IN ($ph)", array_merge([$uid], $entryIds))->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $affectedLists[] = (int)$r['listId'];
            query("UPDATE `{$prefix}farmlist_entry` SET `units`=? WHERE `id`=? AND `owner`=?", [json_encode($cleanUnits), (int)$r['id'], $uid]);
        }
    }
    $cache[] = FarmListHelper::getListCollectionCache($prefix, $uid);
    foreach (array_unique($affectedLists) as $lid) {
        $cache[] = FarmListHelper::getEntryCollectionCache($prefix, $lid, $activeWid);
    }
    $response = ["success" => true];
} elseif ($action == "getAttackInfo") {
    $listId = (int)($params['listId'] ?? 0);
    $atkInfo = [];
    if ($listId > 0) {
        $rows = query("SELECT e.`id`, v.`owner`, u.`protection`, u.`vacationState` FROM `{$prefix}farmlist_entry` e LEFT JOIN `{$prefix}village` v ON e.`targetVillageId`=v.`wid` LEFT JOIN `{$prefix}user` u ON v.`owner`=u.`uid` WHERE e.`listId`=?", [$listId])->fetchAll(PDO::FETCH_ASSOC);
        $now = time();
        foreach ($rows as $rw) {
            $eid = (int)$rw['id'];
            $noob = (!empty($rw['protection']) && (int)$rw['protection'] > $now) ? 1 : 0;
            $vac = (!empty($rw['vacationState']) && (int)$rw['vacationState'] == 2) ? 1 : 0;
            $atkInfo[$eid] = [
                "noobProtection" => $noob,
                "nightPeaceStatus" => 0,
                "vacation" => $vac,
                "relocation" => 0,
            ];
        }
    }
    $response = [
        "targets" => $atkInfo,
        "attackInfo" => $atkInfo,
    ];
}

echo json_encode([
    "cache" => $cache,
    "response" => $response,
    "serialNo" => $engine->session->serialNo(),
    "time" => round(microtime(true) * 1000),
]);
