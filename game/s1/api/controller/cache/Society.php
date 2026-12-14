<?php

$uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
$societies = [];
if ($uid > 0) {
    try {
        $rows = query("SELECT s.* FROM `{$engine->server->prefix}society` s INNER JOIN `{$engine->server->prefix}society_member` m ON s.`id`=m.`societyId` WHERE m.`playerId`=? ORDER BY s.`id` ASC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $sid = (int)$row['id'];
            $members = query("SELECT `playerId`, `role` FROM `{$engine->server->prefix}society_member` WHERE `societyId`=?", [$sid])->fetchAll(PDO::FETCH_ASSOC);
            $memberIds = [];
            foreach ($members as $mb) {
                $memberIds[] = (int)$mb['playerId'];
            }
            $societies[] = [
                'name' => 'Society:' . $sid,
                'data' => [
                    'societyId' => $sid,
                    'name' => $row['name'],
                    'description' => $row['description'] ?? '',
                    'attitude' => (int)($row['attitude'] ?? 0),
                    'sharedInformations' => (int)($row['sharedInformations'] ?? 0),
                    'founderId' => (int)$row['founderId'],
                    'memberIds' => $memberIds,
                ],
            ];
        }
    } catch (Throwable $e) {}
}

$r = array(
    "name" => "Collection:Society:",
    "data" => array(
        "operation" => 1,
        "cache" => $societies
    )
);
