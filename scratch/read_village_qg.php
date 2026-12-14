<?php
$c = file_get_contents('C:/laragon\www\travian5\cdn\0.120.30\templates.html');
$pos = strpos($c, 'villageQuestGivers');
echo substr($c, max(0, $pos - 200), 800);
