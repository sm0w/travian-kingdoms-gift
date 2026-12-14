<?php
require_once dirname(__DIR__) . '/game/s1/engine/engine.php';
$u = query("SELECT uid, username, serial FROM s1_user WHERE username='zamansiz'")->fetch(PDO::FETCH_ASSOC);
print_r($u);
