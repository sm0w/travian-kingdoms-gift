<?php
$pdo = new PDO("mysql:host=127.0.0.1;dbname=travian5_new", "root", "");
$wid = 537608211;
$uid = 1001;

// Delete other villages for user 1001
$pdo->query("DELETE FROM s1_village WHERE owner=1001 AND wid != $wid");
$pdo->query("DELETE FROM s1_field WHERE wid != $wid AND wid IN (537509900, 537083916, 537149448, 537182228)");

// Update hero village
$pdo->query("UPDATE s1_hero SET village=$wid WHERE owner=$uid");

// Ensure global_avatar exists
$aid = $pdo->query("SELECT avatar FROM s1_user WHERE uid=$uid")->fetchColumn();
if (!$aid || $aid == 0) {
    $pdo->query("INSERT INTO global_avatar (email, gender, hairColor, beard, ear, eye, eyebrow, hair, mouth, nose) VALUES ('imperator@localtest.me', 0, 0, 0, 0, 0, 0, 0, 0, 0)");
    $aid = $pdo->lastInsertId();
    $pdo->query("UPDATE s1_user SET avatar=$aid WHERE uid=$uid");
    $pdo->query("UPDATE global_user SET avatar_id=$aid WHERE uid=$uid");
} else {
    $pdo->query("INSERT INTO global_avatar (id, email, gender, hairColor, beard, ear, eye, eyebrow, hair, mouth, nose) VALUES ($aid, 'imperator@localtest.me', 0, 0, 0, 0, 0, 0, 0, 0, 0) ON DUPLICATE KEY UPDATE gender=0, hairColor=0, beard=0, ear=0, eye=0, eyebrow=0, hair=0, mouth=0, nose=0");
}

// Reset MSID token
$msid = "imperator_test_token";
$pdo->query("DELETE FROM global_msid WHERE email='imperator@localtest.me' OR token='$msid'");
$pdo->query("INSERT INTO global_msid (token, email, ip) VALUES ('$msid', 'imperator@localtest.me', '127.0.0.1')");

echo "Cleaned up! User 1001 has exactly 1 village ($wid) and valid avatar ($aid).\n";
