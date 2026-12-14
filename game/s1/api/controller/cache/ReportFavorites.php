<?php
global $engine;

$favItems = [];
try {
    if (isset($engine) && isset($engine->server->prefix)) {
        $prefix = $engine->server->prefix;
        $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
        if ($uid > 0) {
            $rows = query("SELECT `body` FROM `{$prefix}report_head` WHERE `owner`=? AND `favorite`=1 ORDER BY `id` DESC LIMIT 200", [$uid])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $bRef = (string)$row['body'];
                if ($bRef !== '') {
                    $favItems[] = [
                        "name" => "ReportFavorites:" . $bRef,
                        "data" => $bRef,
                    ];
                }
            }
        }
    }
} catch (Throwable $e) {}

$r = array(
    "name" => "Collection:ReportFavorites:",
    "data" => array(
        "operation" => 1,
        "cache" => $favItems
    )
);
