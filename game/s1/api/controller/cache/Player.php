<?php

$sub = $action[2] ?? '';
$players = [];
if ($sub === "king") {
    try {
        $kingUids = query("SELECT DISTINCT `king` FROM `{$engine->server->prefix}kingdom` WHERE `king`>0")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($kingUids as $kuid) {
            $ajax = $engine->account->getAjax((int)$kuid);
            if (!empty($ajax)) {
                $players[] = $ajax;
            }
        }
    } catch (Throwable $e) {}
}
$r = [
    "name" => "Collection:Player:" . $sub,
    "data" => [
        "operation" => 1,
        "cache" => $players,
    ],
];
