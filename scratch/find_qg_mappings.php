<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/js/game.js');
preg_match_all('/questGiver\s*[:=]\s*[0-9]+/i', $c, $m);
print_r(array_count_values($m[0]));
