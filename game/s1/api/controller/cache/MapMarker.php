<?php

$uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
$markers = [];
if ($uid > 0) {
    try {
        $rows = query("SELECT * FROM `{$engine->server->prefix}map_marker` WHERE `owner`=? ORDER BY `id` ASC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $extra = !empty($row['data']) ? json_decode($row['data'], true) : null;
            $markerOwner = (is_array($extra) && isset($extra['owner']) && (int)$extra['owner'] === 2) ? 2 : 1;
            $markers[] = [
                'name' => 'MapMarker:' . $row['id'],
                'data' => [
                    'id' => (int)$row['id'],
                    'type' => (int)$row['type'],
                    'color' => (int)$row['color'],
                    'targetId' => (int)$row['targetId'],
                    'editText' => $row['editText'],
                    'owner' => $markerOwner,
                ],
            ];
        }
    } catch (Throwable $e) {}
}

$r = array(
    'name' => 'Collection:MapMarker:',
    'data' => array(
        'cache' => $markers,
        'operation' => 1,
    ),
);
