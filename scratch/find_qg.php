<?php
$c = file_get_contents('C:/laragon/www/travian5/cdn/0.120.30/lang/tr.js');
preg_match_all('/QuestGiver_[a-zA-Z0-9_-]+["\']?\s*:\s*["\'][^"\']+/i', $c, $m);
print_r($m[0]);
