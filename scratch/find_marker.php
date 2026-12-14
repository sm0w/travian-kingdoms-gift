<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/js/game.js');
preg_match_all('/[a-zA-Z0-9_\.]*\.marker\b[^\;\{\}]*/', $c, $m);
print_r(array_unique(array_slice($m[0], 0, 50)));
