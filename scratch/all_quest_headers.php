<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/lang/en_quests_version2.js');
preg_match_all('/QuestHeader_(\d+)/', $c, $m);
$ids = array_unique($m[1]);
sort($ids, SORT_NUMERIC);
foreach ($ids as $id) {
    if (preg_match('/QuestHeader_' . $id . '="([^"]+)"/', $c, $m2)) {
        echo "$id => {$m2[1]}\n";
    }
}
