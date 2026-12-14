<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/js/game.js');
$pos = strpos($c, 'Travian.Controller.questBook');
if ($pos === false) $pos = strpos($c, 'Controller.questBook');
if ($pos !== false) {
    echo substr($c, $pos, 2000);
} else {
    echo "questBook controller not found directly";
}
