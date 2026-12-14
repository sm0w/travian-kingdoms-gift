<?php

class Prestige {

    public function get($uid=null) {
        global $engine;
        if ($uid === null) {
            $uid = isset($_SESSION['lobby_uid']) ? intval($_SESSION['lobby_uid']) : 1;
        } else {
            $uid = intval($uid);
        }

        $email = !empty($_SESSION['lobby_email']) ? $_SESSION['lobby_email'] : '';
        $basePrestige = 0;
        if ($uid > 0) {
            try {
                $uRow = query("SELECT `email`, `prestige` FROM `global_user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
                if ($uRow) {
                    if (empty($email)) $email = $uRow['email'];
                    $basePrestige = intval($uRow['prestige'] ?? 0);
                }
            } catch (Throwable $e) {}
        }

        $activePrestige = 0;
        $finishedPrestige = 0;
        if (!empty($email)) {
            try {
                $servers = query("SELECT `sid`, `prefix`, `ended` FROM `global_server_data` WHERE `installed`=1")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($servers as $s) {
                    $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($s['prefix'] ?? ''));
                    if ($prefix === '') continue;
                    try {
                        $sd = query("SELECT `uid` FROM `{$prefix}user` WHERE `email`=? LIMIT 1", [$email])->fetch(PDO::FETCH_ASSOC);
                        if (!$sd) continue;
                        $vRow = query("SELECT COUNT(*) as vcount, COALESCE(SUM(pop), 0) as totalpop FROM `{$prefix}village` WHERE `owner`=?", [$sd['uid']])->fetch(PDO::FETCH_ASSOC);
                        $pop = $vRow ? intval($vRow['totalpop']) : 0;
                        $vCount = $vRow ? intval($vRow['vcount']) : 1;
                        $worldPrestige = max(25, ($vCount * 50) + (int)floor($pop / 2));
                        if (!empty($s['ended'])) {
                            $finishedPrestige += $worldPrestige;
                        } else {
                            $activePrestige += $worldPrestige;
                        }
                    } catch (Throwable $ie) {}
                }
            } catch (Throwable $e) {}
        }

        $achievementPrestige = max(3, $basePrestige);
        $globalPrestige = $achievementPrestige + $activePrestige + $finishedPrestige;
        $level = max(1, (int)floor($globalPrestige / 100) + 1);
        $nextLevel = $level + 1;
        $currLevelPts = ($level - 1) * 100;
        $nextLevelPts = $level * 100;
        $progressPct = min(100, max(0, (int)round((($globalPrestige - $currLevelPts) / 100) * 100)));

        $r = [
            "name" => "PrestigeDetails:{$uid}",
            "data" => [
                "achievementPrestige" => $achievementPrestige,
                "activeGameWorldsPrestige" => $activePrestige,
                "currentLevelPrestigePoints" => $globalPrestige,
                "finishedGameWorldsPrestige" => $finishedPrestige,
                "globalPrestige" => $globalPrestige,
                "level" => $level,
                "levelProgressPercentage" => $progressPct,
                "nextLevel" => $nextLevel,
                "nextLevelPrestigePoints" => $nextLevelPts,
                "stars" => [
                    "bronze" => min(5, $level),
                    "silver" => min(5, (int)floor($level / 2)),
                ]
            ]
        ];
        return $r;
    }

}
