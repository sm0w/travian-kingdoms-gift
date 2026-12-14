<?php
$pdo = new PDO("mysql:host=127.0.0.1;dbname=travian5_new", "root", "");
$msid = "imperator_test_token";
$token = md5($msid);
$email = "imperator@localtest.me";
$pdo->query("DELETE FROM global_msid WHERE email='$email' OR token='$msid'");
$stmt = $pdo->prepare("INSERT INTO global_msid (token, email, ip) VALUES (?, ?, '127.0.0.1')");
$stmt->execute([$msid, $email]);

echo "Login URL: http://ks1.localtest.me/api/login.php?msid={$msid}&token={$token}\n";
