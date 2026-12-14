<?php

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$readOnlyActions = [
    'getHeatmapMaximums' => true,
    'getByRegionIds' => true,
    'getKingdomInfluenceStatistics' => true,
    'getConnectedVillages' => true,
];
if (isset($readOnlyActions[$data['action'] ?? ''])) {
    $serialNo = isset($engine->session->data->serial)
        ? (int)$engine->session->data->serial
        : (int)($_SESSION[$engine->server->prefix . 'serial'] ?? 1);
} else {
    $serialNo = $engine->session->serialNo();
}

if ($data['action'] == "getHeatmapMaximums") {
    echo json_encode([
        "response" => $engine->world->getHeatmapMaximums(),
        "serialNo" => $serialNo,
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getByRegionIds") {
    $regions = $data['params']['regionIdCollection'] ?? [];

    $c = [1 => [], 2 => [], 3 => [], 4 => [], 5 => [], 6 => []];
    if (is_array($regions)) {
        foreach ($regions as $k => $a) {
            if (!is_array($a) || count($a) === 0) {
                continue;
            }
            if ($k == 1 || $k == 2) {
                $batch = $engine->world->getRegionsBatch1($a);
                $c[$k] = [
                    'region' => $batch['region'],
                    'player' => $batch['player'],
                    'kingdom' => $batch['kingdom'],
                    'reports' => [],
                ];
            } elseif ($k == 3) {
                $c[$k] = $engine->world->getRegionsBatch3($a);
            } elseif ($k == 4 || $k == 5 || $k == 6) {
                $c[$k] = $engine->world->getRegionsBatchHeatmap($a, (int)$k);
            }
        }
    }
    echo json_encode([
        'time' => round(microtime(true) * 1000),
        'serialNo' => $serialNo,
        'response' => [
            1 => $c[1],
            2 => $c[2],
            3 => $c[3],
            4 => $c[4],
            5 => $c[5],
            6 => $c[6]
        ],
    ]);
} elseif ($data['action'] == "getKingdomInfluenceStatistics") {
    echo json_encode([
        "response" => $engine->kingdom->getInf(),
        "serialNo" => $serialNo,
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "editMapMarkers" || $data['action'] == "fieldMarkerMinimize" || $data['action'] == "fieldMarkerClose" || $data['action'] == "fieldMarkerDelete") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    if ($uid > 0) {
        try {
            query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}map_marker` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `owner` INT NOT NULL,
                `type` INT NOT NULL DEFAULT 1,
                `color` INT NOT NULL DEFAULT 0,
                `targetId` INT NOT NULL DEFAULT 0,
                `editText` VARCHAR(120) NOT NULL DEFAULT '',
                `data` TEXT NULL,
                INDEX `idx_owner` (`owner`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            if ($data['action'] == "editMapMarkers" && !empty($data['params']['markers']) && is_array($data['params']['markers'])) {
                foreach ($data['params']['markers'] as $mk) {
                    $mId = (int)($mk['id'] ?? 0);
                    $targetId = (int)($mk['targetId'] ?? 0);
                    $color = (int)($mk['color'] ?? 0);
                    $text = trim((string)($mk['editText'] ?? ($mk['text'] ?? '')));
                    $type = (int)($mk['type'] ?? 1);
                    $isDelete = !empty($mk['delete']) || ((int)($mk['editType'] ?? 0) === 2);
                    if ($isDelete && $mId > 0) {
                        query("DELETE FROM `{$engine->server->prefix}map_marker` WHERE `id`=? AND `owner`=?", [$mId, $uid]);
                    } elseif ($mId > 0) {
                        query("UPDATE `{$engine->server->prefix}map_marker` SET `color`=?, `editText`=?, `data`=? WHERE `id`=? AND `owner`=?", [$color, $text, json_encode($mk), $mId, $uid]);
                    } else {
                        query("INSERT INTO `{$engine->server->prefix}map_marker` (`owner`, `type`, `color`, `targetId`, `editText`, `data`) VALUES (?, ?, ?, ?, ?, ?)", [$uid, $type, $color, $targetId, $text, json_encode($mk)]);
                    }
                }
            } elseif ($data['action'] == "fieldMarkerDelete") {
                $mId = (int)($data['params']['id'] ?? 0);
                if ($mId > 0) {
                    query("DELETE FROM `{$engine->server->prefix}map_marker` WHERE `id`=? AND `owner`=?", [$mId, $uid]);
                }
            }
        } catch (Throwable $e) {}
    }
    $cacheItems = [];
    include __DIR__ . '/cache/MapMarker.php';
    if (isset($r)) {
        $cacheItems[] = $r;
    }
    echo json_encode([
        "cache" => $cacheItems,
        "response" => [],
        "serialNo" => $serialNo,
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getConnectedVillages") {
    $prefix = $engine->server->prefix;
    $kingId = (int)($data['params']['kingId'] ?? 0);
    $vid = (int)($data['params']['villageId'] ?? ($_COOKIE['village'] ?? 0));
    $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
    $connected = [];

    try {
        $kid = 0;
        if ($kingId > 0) {
            $ku = query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$kingId])->fetch(PDO::FETCH_ASSOC);
            $kid = $ku ? (int)$ku['kingdom'] : 0;
        } elseif ($uid > 0) {
            $uu = query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
            $kid = $uu ? (int)$uu['kingdom'] : 0;
        }
        if ($kid > 0) {
            $vRows = query(
                "SELECT v.`wid` FROM `{$prefix}village` v INNER JOIN `{$prefix}user` u ON v.`owner`=u.`uid` WHERE u.`kingdom`=?",
                [$kid]
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($vRows as $vwid) {
                $connected[(string)$vwid] = true;
            }
        } elseif ($vid > 0) {
            $connected[(string)$vid] = true;
        }
    } catch (Throwable $e) {}

    echo json_encode([
        "response" => $connected,
        "serialNo" => $serialNo,
        "time" => round(microtime(true) * 1000),
    ]);
}