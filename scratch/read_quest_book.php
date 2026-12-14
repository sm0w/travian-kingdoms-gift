<?php
$c = file_get_contents('C:/laragon\www\travian5\cdn\0.120.30\js\game.js');
$pos = strpos($c, 'Quest.isEnvoyQuest(k.data.id)');
echo substr($c, max(0, $pos - 500), 1800);
