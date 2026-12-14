<?php

class FarmListHelper {

    public static function ensureTables($prefix) {
        static $checked = [];
        if (!empty($checked[$prefix])) {
            return;
        }
        $checked[$prefix] = true;
        try {
            query("CREATE TABLE IF NOT EXISTS `{$prefix}farmlist` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `owner` INT NOT NULL,
                `name` VARCHAR(64) NOT NULL DEFAULT 'Yağma Listesi',
                `is_default` TINYINT(1) NOT NULL DEFAULT 0,
                `order_nr` INT NOT NULL DEFAULT 0,
                `last_sent` INT NOT NULL DEFAULT 0,
                INDEX `idx_owner` (`owner`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

            query("CREATE TABLE IF NOT EXISTS `{$prefix}farmlist_entry` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `listId` INT NOT NULL,
                `owner` INT NOT NULL,
                `targetVillageId` INT NOT NULL,
                `units` VARCHAR(255) NOT NULL DEFAULT '{}',
                UNIQUE KEY `uniq_list_target` (`listId`, `targetVillageId`),
                INDEX `idx_owner` (`owner`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Throwable $e) {}
    }

    public static function ensureDefaultList($prefix, $uid) {
        $uid = (int)$uid;
        if ($uid <= 0) {
            return 0;
        }
        self::ensureTables($prefix);
        $def = query("SELECT `id` FROM `{$prefix}farmlist` WHERE `owner`=? AND `is_default`=1 LIMIT 1", [$uid])->fetchColumn();
        if ($def) {
            return (int)$def;
        }
        query("INSERT INTO `{$prefix}farmlist` (`owner`, `name`, `is_default`, `order_nr`, `last_sent`) VALUES (?, ?, 1, 0, 0)", [$uid, function_exists('tk_t') ? tk_t('Custom.StarterFarmList', 'Starter List') : 'Starter List']);
        global $engine;
        return (int)$engine->sql->lastInsertId();
    }

    public static function formatEntry($prefix, $entryRow, $activeWid = 0) {
        global $engine;
        $eid = (int)$entryRow['id'];
        $listId = (int)$entryRow['listId'];
        $targetWid = (int)$entryRow['targetVillageId'];
        $rawUnits = json_decode($entryRow['units'] ?: '{}', true);
        if (!is_array($rawUnits)) {
            $rawUnits = [];
        }
        $units = [];
        $troopsAmt = 0;
        for ($i = 1; $i <= 6; $i++) {
            $cnt = max(0, (int)($rawUnits[$i] ?? 0));
            $units[$i] = $cnt;
            $troopsAmt += $cnt;
        }

        $v = query("SELECT * FROM `{$prefix}village` WHERE `wid`=? LIMIT 1", [$targetWid])->fetch(PDO::FETCH_ASSOC);
        $w = $engine->world->getMapDetail($targetWid);
        $coords = $engine->world->id2xy($targetWid);
        $isOasis = !empty($w['isOasis']);
        $vName = $v ? $v['vname'] : ($isOasis ? ('Vaha (' . $coords[0] . '|' . $coords[1] . ')') : ('(' . $coords[0] . '|' . $coords[1] . ')'));
        $pop = $v ? (int)$v['pop'] : 0;
        $ownerId = $v ? (int)$v['owner'] : 0;
        $kingId = 0;
        if ($ownerId > 0) {
            $uRow = $engine->account->getById($ownerId);
            if ($uRow && !empty($uRow['kingdom'])) {
                $kRow = $engine->kingdom->getData($uRow['kingdom']);
                $kingId = $kRow ? (int)($kRow['king'] ?? 0) : 0;
            }
        }
        $dist = ($activeWid !== 0) ? round($engine->world->getDistance($activeWid, $targetWid), 1) : 0;

        return [
            "name" => "FarmListEntry:" . $eid,
            "data" => [
                "id" => $eid,
                "entryId" => $eid,
                "listId" => $listId,
                "villageId" => $targetWid,
                "villageName" => $vName,
                "population" => $pop,
                "coords" => ["x" => $coords[0], "y" => $coords[1]],
                "distance" => $dist,
                "isOasis" => $isOasis,
                "units" => $units,
                "troopsAmount" => $troopsAmt,
                "targetOwnerId" => $ownerId,
                "belongsToKing" => $kingId,
                "underAttack" => ["count" => 0],
                "lastReport" => null,
            ],
        ];
    }

    public static function getListCollectionCache($prefix, $uid) {
        $uid = (int)$uid;
        if ($uid <= 0) {
            return ["name" => "Collection:FarmList:", "data" => ["operation" => 1, "cache" => []]];
        }
        self::ensureDefaultList($prefix, $uid);
        $lists = query("SELECT * FROM `{$prefix}farmlist` WHERE `owner`=? ORDER BY `is_default` DESC, `order_nr` ASC, `id` ASC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $entries = query("SELECT * FROM `{$prefix}farmlist_entry` WHERE `owner`=? ORDER BY `id` ASC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $byList = [];
        foreach ($entries as $e) {
            $byList[(int)$e['listId']][] = $e;
        }
        $out = [];
        foreach ($lists as $idx => $l) {
            $lid = (int)$l['id'];
            $isDef = !empty($l['is_default']);
            $lEntries = $byList[$lid] ?? [];
            $entryIds = [];
            $villageIds = [];
            $sumUnits = [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0];
            $totalTroops = 0;
            foreach ($lEntries as $le) {
                $entryIds[] = (int)$le['id'];
                $villageIds[] = (int)$le['targetVillageId'];
                $uArr = json_decode($le['units'] ?: '{}', true) ?: [];
                for ($u = 1; $u <= 6; $u++) {
                    $c = max(0, (int)($uArr[$u] ?? 0));
                    $sumUnits[$u] += $c;
                    $totalTroops += $c;
                }
            }
            $out[] = [
                "name" => "FarmList:" . $lid,
                "data" => [
                    "listId" => $lid,
                    "listName" => $l['name'],
                    "ownerId" => $uid,
                    "isDefault" => $isDef,
                    "maxEntriesCount" => $isDef ? 10 : 100,
                    "entryIds" => $entryIds,
                    "villageIds" => $villageIds,
                    "units" => $sumUnits,
                    "troopsAmount" => $totalTroops,
                    "lastSent" => (int)$l['last_sent'],
                    "orderNr" => $idx,
                    "underAttack" => 0,
                ],
            ];
        }
        return [
            "name" => "Collection:FarmList:",
            "data" => [
                "operation" => 1,
                "cache" => $out,
            ],
        ];
    }

    public static function getEntryCollectionCache($prefix, $listId, $activeWid = 0) {
        $listId = (int)$listId;
        self::ensureTables($prefix);
        $rows = query("SELECT * FROM `{$prefix}farmlist_entry` WHERE `listId`=? ORDER BY `id` ASC", [$listId])->fetchAll(PDO::FETCH_ASSOC);
        $cache = [];
        foreach ($rows as $row) {
            $cache[] = self::formatEntry($prefix, $row, $activeWid);
        }
        return [
            "name" => "Collection:FarmListEntry:" . $listId,
            "data" => [
                "operation" => 1,
                "cache" => $cache,
            ],
        ];
    }
}
