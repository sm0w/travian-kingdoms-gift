<?php
$c = file_get_contents('C:/laragon/www/travian5/game/s1/engine/quest.php');
preg_match_all('/status[\'"]?\s*(=>|=)\s*([^\;,\n]+)/i', $c, $m);
for ($i = 0; $i < count($m[0]); $i++) {
    echo $m[0][$i] . "\n";
}
