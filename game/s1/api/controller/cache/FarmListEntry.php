<?php
include_once __DIR__ . '/../../../engine/farmlist_helper.php';

$listId = isset($action[2]) ? (int)$action[2] : 0;
$activeWid = (int)($_COOKIE['village'] ?? 0);
$r = FarmListHelper::getEntryCollectionCache($engine->server->prefix, $listId, $activeWid);
