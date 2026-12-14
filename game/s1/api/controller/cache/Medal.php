<?php

$prefix = $engine->server->prefix;
$targetUid = (int)($action[2] ?? ($_SESSION[$prefix . 'uid'] ?? 0));
$medals = [];

if ($targetUid > 0) {
    try {
        // Compute player's current Top-10 eligibility medals for attackers (type 2) and defenders (type 3)
        $uRow = query("SELECT `uid`, `attp`, `defp` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$targetUid])->fetch(PDO::FETCH_ASSOC);
        if ($uRow) {
            if ((int)$uRow['attp'] > 0) {
                $rankAtt = 1 + (int)query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `uid`>4 AND `attp`>?", [(int)$uRow['attp']])->fetchColumn();
                if ($rankAtt <= 10) {
                    $medals[] = [
                        'name' => 'Medal:' . $targetUid . '_2',
                        'data' => [
                            'medalId' => 2,
                            'type' => 2,
                            'week' => max(1, (int)date('W')),
                            'playerId' => $targetUid,
                            'rank' => $rankAtt,
                            'time' => time(),
                            'prestige' => max(1, (11 - $rankAtt) * 10),
                        ],
                    ];
                }
            }
            if ((int)$uRow['defp'] > 0) {
                $rankDef = 1 + (int)query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `uid`>4 AND `defp`>?", [(int)$uRow['defp']])->fetchColumn();
                if ($rankDef <= 10) {
                    $medals[] = [
                        'name' => 'Medal:' . $targetUid . '_3',
                        'data' => [
                            'medalId' => 3,
                            'type' => 3,
                            'week' => max(1, (int)date('W')),
                            'playerId' => $targetUid,
                            'rank' => $rankDef,
                            'time' => time(),
                            'prestige' => max(1, (11 - $rankDef) * 10),
                        ],
                    ];
                }
            }
        }
    } catch (Throwable $e) {}
}

$r = [
    "name" => "Collection:Medal:" . ($action[2] ?? ''),
    "data" => [
        "operation" => 1,
        "cache" => $medals,
    ]
];
