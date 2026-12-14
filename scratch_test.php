<?php
include 'C:/laragon/www/travian5/game/s1/engine/engine.php';
$wid = 537608211;
$detail = $engine->building->getBuilding(['wid' => $wid, 'location' => 1]);
echo json_encode($detail, JSON_PRETTY_PRINT);
