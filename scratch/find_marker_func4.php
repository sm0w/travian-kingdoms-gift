<?php
$c = file_get_contents('C:/laragon\www\travian5\cdn\0.120.30\js\game.js');
$pos = strpos($c, 'fa.marker = null');
echo substr($c, max(0, $pos - 12000), 2500);
