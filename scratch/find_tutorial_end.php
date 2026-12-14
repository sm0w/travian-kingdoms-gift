<?php
$c = file_get_contents('C:/laragon\www\travian5\cdn\0.120.30\js\game.js');
$pos = strpos($c, 'Travian.Service.TutorialService = function');
$pos2 = strpos($c, 'fa.marker = null');
echo substr($c, $pos2, 1000);
