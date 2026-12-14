<?php
include 'C:/laragon/www/travian5/game/s1/engine/engine.php';
$q = $engine->quest->get("", 122);
$activeQuests = [];
foreach ($q['data']['cache'] as $item) {
    if ($item['data']['status'] >= 2 && $item['data']['status'] < 5) {
        $activeQuests[] = $item['data'];
    }
}
echo "Total active quests for uid 122: " . count($activeQuests) . "\n";
print_r($activeQuests);
