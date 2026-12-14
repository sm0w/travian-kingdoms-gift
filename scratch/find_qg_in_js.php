<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/js/game.js');
preg_match_all('/[^\n;\{\}]{0,80}\bquestGiver\b[^\n;\{\}]{0,80}/i', $c, $m);
$unique = array_unique($m[0]);
print_r(array_slice($unique, 0, 40));
