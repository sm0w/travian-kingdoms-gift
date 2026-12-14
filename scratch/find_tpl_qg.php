<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/templates.html');
preg_match_all('/<[^>]+questgiver[^>]+>/i', $c, $m);
print_r($m[0]);
preg_match_all('/<[^>]+quest-giver[^>]+>/i', $c, $m2);
print_r($m2[0]);
