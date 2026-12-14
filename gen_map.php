<?php
set_time_limit(0);
ini_set('memory_limit', '1024M');
include_once __DIR__ . '/admin/engine/engine.php';

$s = $engine->database->getServer(1);
$engine->server = (object) $s;
echo "Starting map generation for server {$s['name']}...\n";
$start = microtime(true);
$engine->world->generateMap();
query("UPDATE `global_server_data` SET `start`=?,`installed`=? WHERE `sid`=?;", [time(), 1, 1]);
$elapsed = round(microtime(true) - $start, 2);
echo "Map generated successfully in {$elapsed} seconds!\n";
