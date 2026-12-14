<?php
include_once __DIR__ . '/../../../engine/farmlist_helper.php';

$uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
$r = FarmListHelper::getListCollectionCache($engine->server->prefix, $uid);
