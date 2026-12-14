<?php

class Achievement {

    private function calcProgress($value, $thresholds, $prestigePerLevel) {
        $maxLevel = count($thresholds);
        $level = 0;
        $endValue = $thresholds[0];
        $startValue = 0;

        foreach ($thresholds as $idx => $th) {
            if ($value >= $th) {
                $level = $idx + 1;
            } else {
                $endValue = $th;
                $startValue = ($idx > 0) ? $thresholds[$idx - 1] : 0;
                break;
            }
        }
        if ($level >= $maxLevel) {
            $endValue = $thresholds[$maxLevel - 1];
            $startValue = ($maxLevel > 1) ? $thresholds[$maxLevel - 2] : 0;
        }

        return [
            'level' => $level,
            'maxLevel' => $maxLevel,
            'value' => $value,
            'startValue' => $startValue,
            'endValue' => $endValue,
            'prestige' => $prestigePerLevel,
        ];
    }

    public function get() {
        global $engine;

        $uid = isset($_SESSION['lobby_uid']) ? (int)$_SESSION['lobby_uid'] : 0;
        $email = !empty($_SESSION['lobby_email']) ? (string)$_SESSION['lobby_email'] : '';

        if ($email === '' && $uid > 0) {
            try {
                $email = (string)query("SELECT `email` FROM `global_user` WHERE `uid`=?", [$uid])->fetchColumn();
            } catch (Throwable $e) {}
        }

        // Aggregate real stats across all installed game servers for this player
        $maxVillages = 0;
        $maxCities = 0;
        $maxTotalPop = 0;
        $maxHeroLevel = 0;
        $maxTroopsInVillage = 0;
        $maxNetCrop = 0;
        $maxTotalRes = 0;
        $maxBuildingLevels = 0;
        $maxCrannies = 0;
        $maxWwLevel = 0;
        $totalCompletedQuests = 0;
        $totalTreasuresInKingdom = 0;
        $totalKingdomVillages = 0;
        $totalAttPoints = 0;
        $totalDefPoints = 0;
        $totalCelebrations = 0;
        $totalResearches = 0;
        $finishedWorlds = 0;
        $wonWorlds = [];

        try {
            $servers = query("SELECT `sid`, `name`, `prefix`, `start` FROM `global_server_data` WHERE `installed`=1")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($servers as $srv) {
                $prefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$srv['prefix']);
                if ($prefix === '' || $email === '') continue;
                try {
                    $u = query("SELECT * FROM `{$prefix}user` WHERE `email`=? AND `role`!='npc' LIMIT 1", [$email])->fetch(PDO::FETCH_ASSOC);
                    if (!$u) continue;
                    $suid = (int)$u['uid'];

                    $totalAttPoints += (int)($u['attp'] ?? 0);
                    $totalDefPoints += (int)($u['defp'] ?? 0);

                    if (!empty($u['quest'])) {
                        $qArr = array_filter(explode(',', $u['quest']), function($v) { return trim($v) !== ''; });
                        $totalCompletedQuests += count($qArr);
                    }

                    // Villages & cities & pop
                    $villages = query("SELECT `wid`, `town`, `pop`, `wood`, `clay`, `iron`, `crop`, `prodcrop` FROM `{$prefix}village` WHERE `owner`=?", [$suid])->fetchAll(PDO::FETCH_ASSOC);
                    $vCount = count($villages);
                    if ($vCount > $maxVillages) $maxVillages = $vCount;

                    $srvCities = 0;
                    $srvPop = 0;
                    $srvRes = 0;
                    $wids = [];
                    foreach ($villages as $v) {
                        $wids[] = (int)$v['wid'];
                        if ((int)$v['town'] > 0) $srvCities++;
                        $srvPop += (int)$v['pop'];
                        $srvRes += (int)$v['wood'] + (int)$v['clay'] + (int)$v['iron'] + (int)$v['crop'];
                        $netCrop = (int)$v['prodcrop'] - (int)$v['pop'];
                        if ($netCrop > $maxNetCrop) $maxNetCrop = $netCrop;
                    }
                    if ($srvCities > $maxCities) $maxCities = $srvCities;
                    if ($srvPop > $maxTotalPop) $maxTotalPop = $srvPop;
                    if ($srvRes > $maxTotalRes) $maxTotalRes = $srvRes;

                    // Hero level
                    $hLvl = (int)query("SELECT COALESCE(MAX(`level`), 0) FROM `{$prefix}hero` WHERE `owner`=?", [$suid])->fetchColumn();
                    if ($hLvl > $maxHeroLevel) $maxHeroLevel = $hLvl;

                    if (!empty($wids)) {
                        $inList = implode(',', $wids);
                        // Building levels sum
                        $bSum = (int)query("SELECT COALESCE(SUM(`level`), 0) FROM `{$prefix}field` WHERE `wid` IN ({$inList}) AND `level` > 0")->fetchColumn();
                        if ($bSum > $maxBuildingLevels) $maxBuildingLevels = $bSum;

                        // Cranny count in a single village
                        $crCount = (int)query("SELECT COALESCE(MAX(cnt), 0) FROM (SELECT COUNT(*) AS cnt FROM `{$prefix}field` WHERE `wid` IN ({$inList}) AND `type`=23 AND `level`>0 GROUP BY `wid`) t")->fetchColumn();
                        if ($crCount > $maxCrannies) $maxCrannies = $crCount;

                        // Wonder of the World
                        $wwLvl = (int)query("SELECT COALESCE(MAX(`level`), 0) FROM `{$prefix}field` WHERE `wid` IN ({$inList}) AND `type`=40")->fetchColumn();
                        if ($wwLvl > $maxWwLevel) $maxWwLevel = $wwLvl;

                        // Troops in a single village
                        $trRows = query("SELECT `wid`, (u1+u2+u3+u4+u5+u6+u7+u8+u9+u10+u11) AS tot FROM `{$prefix}troop_stay` WHERE `wid` IN ({$inList})")->fetchAll(PDO::FETCH_ASSOC);
                        $perVil = [];
                        foreach ($trRows as $tr) {
                            $w = (int)$tr['wid'];
                            $perVil[$w] = ($perVil[$w] ?? 0) + (int)$tr['tot'];
                        }
                        if (!empty($perVil)) {
                            $mTr = max($perVil);
                            if ($mTr > $maxTroopsInVillage) $maxTroopsInVillage = $mTr;
                        }

                        // Researches
                        $tdRows = query("SELECT * FROM `{$prefix}tdata` WHERE `wid` IN ({$inList})")->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($tdRows as $td) {
                            for ($ti = 2; $ti <= 10; $ti++) {
                                if (isset($td['t' . $ti]) && (int)$td['t' . $ti] > 0) {
                                    $totalResearches++;
                                }
                            }
                        }
                    }

                    // King stats
                    if ((int)$u['kingdom'] > 0) {
                        $kRow = query("SELECT `id`, `king`, `name`, `tag`, `vpoint` FROM `{$prefix}kingdom` WHERE `id`=?", [(int)$u['kingdom']])->fetch(PDO::FETCH_ASSOC);
                        if ($kRow && (int)$kRow['king'] === $suid) {
                            $kVills = (int)query("SELECT COUNT(*) FROM `{$prefix}village` v JOIN `{$prefix}user` u2 ON u2.`uid`=v.`owner` WHERE u2.`kingdom`=?", [(int)$kRow['id']])->fetchColumn();
                            $totalKingdomVillages = max($totalKingdomVillages, $kVills);
                        }
                    }

                    // Check if server world actually finished (WW level >= 100)
                    $srvWwMax = query("SELECT v.`owner`, f.`level` FROM `{$prefix}field` f JOIN `{$prefix}village` v ON v.`wid`=f.`wid` WHERE f.`type`=40 AND f.`level`>=100 ORDER BY f.`level` DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                    if ($srvWwMax) {
                        $finishedWorlds++;
                        if ((int)$srvWwMax['owner'] === $suid) {
                            $wonWorlds[] = [
                                'serverName' => $srv['name'],
                                'kingdomTag' => !empty($u['kingdom']) ? (string)query("SELECT `tag` FROM `{$prefix}kingdom` WHERE `id`=?", [(int)$u['kingdom']])->fetchColumn() : '',
                            ];
                        }
                    }
                } catch (Throwable $innerEx) {
                    continue;
                }
            }
        } catch (Throwable $e) {}

        $defs = [
            // BATTLE (Category 1)
            [ "id" => 1,  "category" => 1, "val" => $totalAttPoints,     "th" => [100, 500, 2000, 10000, 50000],     "p" => 10 ],
            [ "id" => 4,  "category" => 1, "val" => 0,                   "th" => [1, 5, 25, 100, 500],               "p" => 10 ],
            [ "id" => 6,  "category" => 1, "val" => ($totalAttPoints > 0 ? 1 : 0), "th" => [1, 10, 50, 200, 1000],  "p" => 15 ],
            [ "id" => 35, "category" => 1, "val" => $maxTroopsInVillage, "th" => [50, 250, 1000, 5000, 25000],       "p" => 15 ],

            // BUILDING (Category 2)
            [ "id" => 12, "category" => 2, "val" => $maxVillages,        "th" => [2, 3, 5, 10, 20],                  "p" => 25 ],
            [ "id" => 13, "category" => 2, "val" => $maxWwLevel,         "th" => [1, 25, 50, 75, 100],               "p" => 50 ],
            [ "id" => 15, "category" => 2, "val" => $maxCities,          "th" => [1, 2, 3, 5, 10],                   "p" => 20 ],
            [ "id" => 16, "category" => 2, "val" => $maxBuildingLevels,  "th" => [50, 150, 400, 1000, 2500],         "p" => 15 ],
            [ "id" => 17, "category" => 2, "val" => $totalResearches,    "th" => [1, 5, 15, 30, 50],                 "p" => 10 ],
            [ "id" => 57, "category" => 2, "val" => $maxCrannies,        "th" => [20],                               "p" => 25 ],

            // HERO (Category 3)
            [ "id" => 20, "category" => 3, "val" => $maxHeroLevel,       "th" => [1, 5, 15, 30, 50],                 "p" => 20 ],
            [ "id" => 30, "category" => 3, "val" => $totalCompletedQuests, "th" => [5, 15, 30, 60, 100],             "p" => 15 ],

            // RESOURCES (Category 4)
            [ "id" => 58, "category" => 4, "val" => ($maxNetCrop >= 10000 ? 1 : 0), "th" => [1],                     "p" => 20 ],
            [ "id" => 60, "category" => 4, "val" => $maxTotalRes,        "th" => [10000000],                         "p" => 30 ],

            // SPECIAL / POWER (Category 5)
            [ "id" => 37, "category" => 5, "val" => $totalKingdomVillages, "th" => [5, 15, 50, 150, 500],            "p" => 20 ],
            [ "id" => 49, "category" => 5, "val" => $finishedWorlds,     "th" => [1, 3, 5, 10, 20],                  "p" => 50 ],
        ];

        $items = [];
        foreach ($defs as $def) {
            $calc = $this->calcProgress($def['val'], $def['th'], $def['p']);
            $completedLevels = [];
            for ($lvl = 1; $lvl <= $calc['level']; $lvl++) {
                $completedLevels[] = [
                    "level" => $lvl,
                    "date" => time(),
                    "prestige" => $def['p'] * $lvl,
                    "collected" => 1
                ];
            }

            $items[] = [
                "name" => "Achievement:{$def['id']}",
                "data" => [
                    "id" => $def['id'],
                    "type" => $def['id'],
                    "category" => $def['category'],
                    "level" => $calc['level'],
                    "maxLevel" => $calc['maxLevel'],
                    "value" => $calc['value'],
                    "startValue" => $calc['startValue'],
                    "endValue" => $calc['endValue'],
                    "increasing" => true,
                    "prestige" => $calc['prestige'],
                    "achieved" => ($calc['level'] >= $calc['maxLevel']),
                    "completedLevels" => $completedLevels,
                    "extraData" => (object)[]
                ]
            ];
        }

        // Only add real Victory achievement (id=62) if the player actually won a finished WW server
        if (!empty($wonWorlds)) {
            $w0 = $wonWorlds[0];
            $items[] = [
                "name" => "Achievement:62",
                "data" => [
                    "id" => 62,
                    "type" => 62,
                    "category" => 5,
                    "level" => 1,
                    "maxLevel" => 1,
                    "value" => 1,
                    "startValue" => 0,
                    "endValue" => 1,
                    "increasing" => true,
                    "prestige" => 100,
                    "achieved" => true,
                    "completedLevels" => [[
                        "level" => 1,
                        "date" => time(),
                        "prestige" => 100,
                        "collected" => 1
                    ]],
                    "extraData" => [
                        "serverName" => $w0['serverName'],
                        "kingdomTag" => $w0['kingdomTag'],
                        "allianceName" => $w0['kingdomTag'],
                        "month" => date('m'),
                        "year" => date('Y')
                    ]
                ]
            ];
        }

        return [
            "name" => "Collection:Achievement:",
            "data" => [
                "operation" => 1,
                "cache" => $items,
            ]
        ];
    }

}
