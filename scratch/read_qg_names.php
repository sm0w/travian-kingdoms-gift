<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/lang/en.js');
preg_match_all('/QuestGiver_[a-zA-Z0-9_]+="([^"]+)"/', $c, $m);
for ($i = 0; $i < count($m[0]); $i++) {
    echo $m[0][$i] . "\n";
}
