<?php

$uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
$champions = [];

$champDefs = [
    0 => ['name' => 'caesar', 'order' => 0, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    1 => ['name' => 'cleopatra', 'order' => 1, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    2 => ['name' => 'vercingetorix', 'order' => 2, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    3 => ['name' => 'edithe', 'order' => 3, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    4 => ['name' => 'incitatus', 'order' => 4, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    5 => ['name' => 'arleno', 'order' => 5, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    6 => ['name' => 'galen', 'order' => 6, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    7 => ['name' => 'teutobod', 'order' => 7, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    8 => ['name' => 'hermann', 'order' => 8, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    9 => ['name' => 'peccia', 'order' => 9, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    10 => ['name' => 'agrippina', 'order' => 10, 'bonusBase' => 5, 'bonusUpgrade' => 5],
    11 => ['name' => 'tinkerer_triplets', 'order' => 11, 'bonusBase' => 5, 'bonusUpgrade' => 5],
];

if ($uid > 0) {
    $byType = [];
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
        $rows = query("SELECT * FROM `{$engine->server->prefix}champion` WHERE `uid`=? ORDER BY `type` ASC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $byType[(int)$row['type']] = $row;
        }
    } catch (Throwable $e) {}

    foreach ($champDefs as $cType => $cfg) {
        $row = $byType[$cType] ?? null;
        $lvl = $row ? max(0, min(3, (int)$row['level'])) : 0;
        $vid = $row ? (int)$row['villageId'] : 0;
        $vSlot = $row ? (int)$row['slot'] : 0;
        $bonus = (int)$cfg['bonusBase'] + ((int)$cfg['bonusUpgrade'] * $lvl);
        $champions[] = [
            'name' => 'Champion:' . $uid . ':' . $cType,
            'data' => [
                'playerId' => (string)$uid,
                'type' => $cType,
                'level' => $lvl,
                'villageId' => $vid,
                'villageSlot' => $vSlot,
                'slot' => $vSlot,
                'deployTime' => $vid > 0 ? time() : 0,
                'bonus' => $bonus,
                'bonusAdditional' => ($cType === 2 ? ($bonus * 2) : 0),
                'config' => $cfg,
            ],
        ];
    }
}

$r = [
    'name' => 'Collection:Champion:own',
    'data' => [
        'operation' => 1,
        'cache' => $champions,
    ],
];
