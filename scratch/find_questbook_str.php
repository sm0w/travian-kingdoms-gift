<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/js/game.js');
$pos = 0;
while (($pos = strpos($c, '"questBook"', $pos)) !== false) {
    echo "Found at $pos: " . substr($c, max(0, $pos - 50), 120) . "\n";
    $pos += 11;
}
