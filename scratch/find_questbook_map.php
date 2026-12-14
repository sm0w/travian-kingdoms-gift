<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/js/game.js');
$pos = strpos($c, 'questBook:');
if ($pos === false) $pos = strpos($c, '"questBook":');
if ($pos !== false) {
    echo substr($c, $pos, 300);
} else {
    echo "Not found with colon";
}
