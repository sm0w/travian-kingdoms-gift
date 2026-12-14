<?php
include 'C:/laragon/www/travian5/game/s1/engine/engine.php';

$uid = 122;
$g = $engine->quest->giver($uid);
echo "=== QuestGiver Collection ===\n";
foreach ($g['data']['cache'] as $item) {
    echo "{$item['name']}: npcId={$item['data']['npcId']}, questId={$item['data']['questId']}, dialog={$item['data']['dialog']}, questStatus={$item['data']['questStatus']}\n";
}

$q = $engine->quest->get("", $uid);
echo "\n=== Quests Summary ===\n";
$npcCounts = [1 => ['4' => 0, '2' => 0, '5' => 0], 3 => ['4' => 0, '2' => 0, '5' => 0], 9 => ['4' => 0, '2' => 0, '5' => 0], 11 => ['4' => 0, '2' => 0, '5' => 0]];
foreach ($q['data']['cache'] as $item) {
    $giver = $item['data']['questGiver'];
    $status = $item['data']['status'];
    if (isset($npcCounts[$giver][$status])) {
        $npcCounts[$giver][$status]++;
    }
}
print_r($npcCounts);
