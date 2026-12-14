<?php
session_start();
include 'C:/laragon/www/travian5/game/s1/engine/engine.php';
$_SESSION['s1_uid'] = 122;
$engine->setting->change(['notpadsVisible' => true, 'enableTabNotifications' => true, 'playerId' => 122]);
echo json_encode($engine->setting->getAll(true));
