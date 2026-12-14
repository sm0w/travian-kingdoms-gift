<?php

$uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
$r = $engine->auction->getOwnBids($uid);
