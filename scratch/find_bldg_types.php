<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/js/game.js');
$pos = strpos($c, 'Building.TYPE =');
if ($pos !== false) {
    echo substr($c, $pos, 1000);
}
