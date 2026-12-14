<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/lang/en_quests_version2.js');
$questIds = [1, 23, 30, 101, 102, 202, 203, 204, 205, 302, 399, 501, 510, 600, 610, 701, 712, 801, 821, 827, 901];
foreach ($questIds as $qid) {
    if (preg_match('/QuestHeader_' . $qid . '="([^"]+)"/', $c, $m)) {
        echo "Quest $qid: " . $m[1] . "\n";
    }
}
