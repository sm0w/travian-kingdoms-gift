<?php

$prefix = $engine->server->prefix;
$list = [];
try {
    $kingdoms = query("SELECT `id` FROM `{$prefix}kingdom` ORDER BY `id` ASC")->fetchAll(PDO::FETCH_COLUMN);
    $membersRows = query("SELECT `uid`, `kingdom` FROM `{$prefix}user` WHERE `kingdom`>0")->fetchAll(PDO::FETCH_ASSOC);
    $byKingdom = [];
    foreach ($membersRows as $mr) {
        $byKingdom[(int)$mr['kingdom']][] = (int)$mr['uid'];
    }
    foreach ($kingdoms as $kid) {
        $kid = (int)$kid;
        $list[] = [
            'name' => 'KingdomMemberlist:' . $kid,
            'data' => [
                'id' => $kid,
                'members' => $byKingdom[$kid] ?? [],
            ],
        ];
    }
} catch (Throwable $e) {}

$r = [
    'name' => 'Collection:KingdomMemberlist:',
    'data' => [
        'cache' => $list,
        'operation' => 1,
    ],
];
