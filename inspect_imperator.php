<?php
$pdo = new PDO("mysql:host=127.0.0.1;dbname=travian5_new", "root", "");
$v = $pdo->query("SELECT wid, vname, owner FROM s1_village WHERE owner=1001")->fetchAll(PDO::FETCH_ASSOC);
echo "User 1001 villages:\n";
print_r($v);

$h = $pdo->query("SELECT * FROM s1_hero WHERE owner=1001")->fetch(PDO::FETCH_ASSOC);
echo "User 1001 hero:\n";
print_r($h);
