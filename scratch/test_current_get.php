<?php
include 'C:/laragon/www/travian5/game/s1/engine/engine.php';

$uid = 122;
// Let's test calling normal()
$quests = $engine->quest->get("", $uid);
echo "Current total quests returned by quest->get(): " . count($quests['data']['cache']) . "\n";
