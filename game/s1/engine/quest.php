<?php

class Quest {
    #
    # Status
    #   1 = Inactive
    #   2 = Activeable
    #   3 = Active
    #   4 = Done
    #   5 = Finished
    #
    # QuestGiver.DAILY = -1;
    # QuestGiver.MYSELF = 0;
    # QuestGiver.WREN = 1;
    # QuestGiver.FARMER = 2;
    # QuestGiver.SCOUT = 3;
    # QuestGiver.WOODCUTTER = 4;
    # QuestGiver.CLAY_MAN = 5;
    # QuestGiver.MINER = 6;
    # QuestGiver.TRADER = 7;
    # QuestGiver.ROBBER = 8;
    # QuestGiver.CHIEF = 9;
    # QuestGiver.ENVOY = 10;
    # QuestGiver.ADVENTURER = 11;
    # QuestGiver.GENERAL = 12;

    private function ensureDailyTable() {
        global $engine;
        query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}daily_quest` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `uid` INT NOT NULL,
            `questId` INT NOT NULL,
            `slot` TINYINT NOT NULL DEFAULT 1,
            `progress` INT NOT NULL DEFAULT 0,
            `finalStep` INT NOT NULL DEFAULT 1,
            `status` TINYINT NOT NULL DEFAULT 2,
            `periodStart` INT NOT NULL DEFAULT 0,
            `updatedAt` INT NOT NULL DEFAULT 0,
            KEY `idx_uid_period` (`uid`, `periodStart`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}player_meta` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `uid` INT NOT NULL,
            `meta_key` VARCHAR(100) NOT NULL,
            `meta_val` VARCHAR(255) NOT NULL DEFAULT '',
            `created_at` INT NOT NULL DEFAULT 0,
            KEY `idx_uid_key` (`uid`, `meta_key`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    private function getDailyDefinitions() {
        return [
            10000 => ['event' => 'trade', 'final' => 2, 'res' => 400, 'silver' => 50],
            10001 => ['event' => 'win_auction', 'final' => 1, 'res' => 500, 'silver' => 100],
            10002 => ['event' => 'spy', 'final' => 1, 'res' => 350, 'silver' => 50],
            10003 => ['event' => 'sell_item', 'final' => 1, 'res' => 350, 'silver' => 50],
            10004 => ['event' => 'build', 'final' => 3, 'res' => 450, 'silver' => 75],
            10005 => ['event' => 'attack', 'final' => 2, 'res' => 500, 'silver' => 75],
            10006 => ['event' => 'research', 'final' => 1, 'res' => 450, 'silver' => 50],
            10007 => ['event' => 'celebration', 'final' => 1, 'res' => 800, 'silver' => 100],
            10008 => ['event' => 'catch_animals', 'final' => 10, 'res' => 500, 'silver' => 75],
            10009 => ['event' => 'reinforce', 'final' => 1, 'res' => 400, 'silver' => 50],
            10010 => ['event' => 'kill_troops', 'final' => 25, 'res' => 600, 'silver' => 100],
            10011 => ['event' => 'steal_res', 'final' => 2000, 'res' => 550, 'silver' => 75],
            10012 => ['event' => 'train', 'final' => 25, 'res' => 500, 'silver' => 75],
            10013 => ['event' => 'trade_res', 'final' => 1000, 'res' => 450, 'silver' => 50],
            10014 => ['event' => 'pop_gain', 'final' => 10, 'res' => 450, 'silver' => 50],
            10017 => ['event' => 'adventure', 'final' => 1, 'res' => 400, 'silver' => 75],
        ];
    }

    public function getCurrentDailyPeriod() {
        $now = time();
        return (int)(floor($now / 43200) * 43200);
    }

    private function syncDailySlots($uid) {
        global $engine;
        $uid = (int)$uid;
        if ($uid <= 0) return [];
        $this->ensureDailyTable();
        $period = $this->getCurrentDailyPeriod();
        $defs = $this->getDailyDefinitions();

        $rows = query("SELECT * FROM `{$engine->server->prefix}daily_quest` WHERE `uid`=? AND `periodStart`=? ORDER BY `slot` ASC", [$uid, $period])->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            query("DELETE FROM `{$engine->server->prefix}daily_quest` WHERE `uid`=? AND `periodStart`<?", [$uid, $period - 86400]);
            $pool = [10004, 10012, 10017, 10000, 10005, 10006, 10013, 10014, 10002, 10003, 10010, 10011, 10007, 10001];
            shuffle($pool);
            $chosen = array_slice($pool, 0, 3);
            $now = time();
            foreach ($chosen as $idx => $qId) {
                $final = (int)$defs[$qId]['final'];
                query(
                    "INSERT INTO `{$engine->server->prefix}daily_quest` (`uid`, `questId`, `slot`, `progress`, `finalStep`, `status`, `periodStart`, `updatedAt`) VALUES (?, ?, ?, 0, ?, 3, ?, ?)",
                    [$uid, $qId, $idx + 1, $final, $period, $now]
                );
            }
            $rows = query("SELECT * FROM `{$engine->server->prefix}daily_quest` WHERE `uid`=? AND `periodStart`=? ORDER BY `slot` ASC", [$uid, $period])->fetchAll(PDO::FETCH_ASSOC);
        }
        return $rows;
    }

    public function recordProgress($uid, $eventName, $amount = 1) {
        global $engine;
        $uid = (int)$uid;
        $amount = max(1, (int)$amount);
        if ($uid <= 4) return;
        try {
            $this->ensureDailyTable();
            $prefix = $engine->server->prefix;
            // Track general quest action flags in player_meta
            if (in_array($eventName, ['place_bid', 'sell_item', 'win_auction', 'spy', 'attack', 'celebration', 'trade', 'npc_trade', 'reinforce', 'catch_animals'], true)) {
                $flagKey = 'qflag_' . $eventName;
                $has = query("SELECT `id` FROM `{$prefix}player_meta` WHERE `uid`=? AND `meta_key`=? LIMIT 1", [$uid, $flagKey])->fetchColumn();
                if (!$has) {
                    query("INSERT INTO `{$prefix}player_meta` (`uid`, `meta_key`, `created_at`) VALUES (?, ?, ?)", [$uid, $flagKey, time()]);
                }
            }

            $rows = $this->syncDailySlots($uid);
            $defs = $this->getDailyDefinitions();
            $changed = false;
            foreach ($rows as $row) {
                $qid = (int)$row['questId'];
                $st = (int)$row['status'];
                if ($st >= 4 || !isset($defs[$qid])) continue;
                if ($defs[$qid]['event'] === $eventName) {
                    $newProg = min((int)$row['finalStep'], (int)$row['progress'] + $amount);
                    $newSt = ($newProg >= (int)$row['finalStep']) ? 4 : 3;
                    query(
                        "UPDATE `{$prefix}daily_quest` SET `progress`=?, `status`=?, `updatedAt`=? WHERE `id`=?",
                        [$newProg, $newSt, time(), $row['id']]
                    );
                    $changed = true;
                }
            }
            if ($changed && isset($engine->auto)) {
                $engine->auto->emitCache($uid, $this->get(-1, $uid));
                $engine->auto->emitCache($uid, $this->giver($uid));
            }
        } catch (Throwable $e) {}
    }

    public function exchangeDailyQuest($uid, $questId) {
        global $engine;
        $uid = (int)$uid;
        $questId = (int)$questId;
        if ($uid <= 0 || $questId <= 0) return false;
        $this->ensureDailyTable();
        $period = $this->getCurrentDailyPeriod();
        $exKey = 'daily_ex_' . $period;
        $already = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}player_meta` WHERE `uid`=? AND `meta_key`=?", [$uid, $exKey])->fetchColumn();
        if ($already >= 1) {
            return false;
        }
        $rows = $this->syncDailySlots($uid);
        $currentIds = array_map(fn($r) => (int)$r['questId'], $rows);
        $defs = $this->getDailyDefinitions();
        $candidates = array_values(array_diff(array_keys($defs), $currentIds));
        if (empty($candidates)) return false;
        $newQid = $candidates[array_rand($candidates)];
        $newFinal = (int)$defs[$newQid]['final'];
        foreach ($rows as $row) {
            if ((int)$row['questId'] === $questId && (int)$row['status'] < 4) {
                query(
                    "UPDATE `{$engine->server->prefix}daily_quest` SET `questId`=?, `progress`=0, `finalStep`=?, `status`=3, `updatedAt`=? WHERE `id`=?",
                    [$newQid, $newFinal, time(), $row['id']]
                );
                query("INSERT INTO `{$engine->server->prefix}player_meta` (`uid`, `meta_key`, `created_at`) VALUES (?, ?, ?)", [$uid, $exKey, time()]);
                return true;
            }
        }
        return false;
    }

    public function getDailyRewardInfo($uid, $questId) {
        $defs = $this->getDailyDefinitions();
        return $defs[(int)$questId] ?? null;
    }

    public function giver($uid = null) {
        global $engine;
        $uid == null ? $uid = $_SESSION[$engine->server->prefix . 'uid'] : null;
        $player = $engine->account->getById($uid);
        $i = 1;
        $r = [];
        $t = (int)($player['tutorial'] ?? 0);
        if ($t < 22) {
            $status = 2;
            $dialog = -2;
            if ($t < 6) {
                if ($t >= 2) {
                    $status = 3;
                }
                $qid = "1";
            } elseif ($t < 13) {
                $qid = "30";
            } elseif ($t < 17) {
                $qid = "35";
            } elseif ($t < 19) {
                $qid = "203";
            } else {
                $qid = "204";
            }
            array_push($r, [
                'name' => 'QuestGiver:' . $i++,
                'data' => [
                    'npcId' => '0',
                    'questId' => $qid,
                    'dialog' => $dialog,
                    'questStatus' => $status,
                ],
            ]);
        } else {
            $eval = $this->evaluateQuests($uid);

            // Adventurer (11)
            $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);
            $advStatus = (!empty($eval[11]['done'])) ? '4' : (($hero && $hero['move'] == '' && $hero['dead'] == 0) ? '2' : '1');
            $advQid = (!empty($eval[11]['done'])) ? (string)$eval[11]['done'][0] : '991';
            array_push($r, [
                'name' => 'QuestGiver:' . $i++,
                'data' => [
                    'npcId' => '11',
                    'questId' => $advQid,
                    'dialog' => '1',
                    'questStatus' => $advStatus,
                ],
            ]);

            // Daily Quests Giver (-1)
            $dailyRows = $this->syncDailySlots($uid);
            $dailyDone = false;
            $dailyOpenQid = '-1';
            foreach ($dailyRows as $dr) {
                if ((int)$dr['status'] === 4) {
                    $dailyDone = true;
                    $dailyOpenQid = (string)$dr['questId'];
                    break;
                } elseif ((int)$dr['status'] < 4 && $dailyOpenQid === '-1') {
                    $dailyOpenQid = (string)$dr['questId'];
                }
            }
            array_push($r, [
                'name' => 'QuestGiver:' . $i++,
                'data' => [
                    'npcId' => '-1',
                    'questId' => $dailyOpenQid,
                    'dialog' => '-1',
                    'questStatus' => $dailyDone ? '4' : '2',
                ],
            ]);

            // Chief (9) - Kabile Reisi
            $chiefStatus = (!empty($eval[9]['done'])) ? '4' : ((!empty($eval[9]['open'])) ? '2' : '1');
            $chiefQid = (!empty($eval[9]['done'])) ? (string)$eval[9]['done'][0] : ((!empty($eval[9]['open'])) ? (string)$eval[9]['open'][0] : '-1');
            array_push($r, [
                'name' => 'QuestGiver:' . $i++,
                'data' => [
                    'npcId' => '9',
                    'questId' => $chiefQid,
                    'dialog' => ($chiefStatus != '1') ? '1' : '-1',
                    'questStatus' => $chiefStatus,
                ],
            ]);

            // Wren (1)
            $wrenStatus = (!empty($eval[1]['done'])) ? '4' : ((!empty($eval[1]['open'])) ? '2' : '1');
            $wrenQid = (!empty($eval[1]['done'])) ? (string)$eval[1]['done'][0] : ((!empty($eval[1]['open'])) ? (string)$eval[1]['open'][0] : '-1');
            array_push($r, [
                'name' => 'QuestGiver:' . $i++,
                'data' => [
                    'npcId' => '1',
                    'questId' => $wrenQid,
                    'dialog' => ($wrenStatus != '1') ? '1' : '-1',
                    'questStatus' => $wrenStatus,
                ],
            ]);

            // Farmer (2)
            array_push($r, [
                'name' => 'QuestGiver:' . $i++,
                'data' => [
                    'npcId' => '2',
                    'questId' => '-1',
                    'dialog' => '-1',
                    'questStatus' => '1',
                ],
            ]);

            // Scout / Marcus (3)
            $marcusStatus = (!empty($eval[3]['done'])) ? '4' : ((!empty($eval[3]['open'])) ? '2' : '1');
            $marcusQid = (!empty($eval[3]['done'])) ? (string)$eval[3]['done'][0] : ((!empty($eval[3]['open'])) ? (string)$eval[3]['open'][0] : '-1');
            array_push($r, [
                'name' => 'QuestGiver:' . $i++,
                'data' => [
                    'npcId' => '3',
                    'questId' => $marcusQid,
                    'dialog' => ($marcusStatus != '1') ? '1' : '-1',
                    'questStatus' => $marcusStatus,
                ],
            ]);

            // Envoy (10)
            array_push($r, [
                'name' => 'QuestGiver:' . $i++,
                'data' => [
                    'npcId' => '10',
                    'questId' => '-1',
                    'dialog' => '-1',
                    'questStatus' => '1',
                ],
            ]);
        }

        return [
            "name" => "Collection:QuestGiver:",
            "data" => [
                "operation" => 1,
                "cache" => $r
            ]
        ];
    }

    public function evaluateQuests($uid) {
        global $engine;
        $prefix = $engine->server->prefix;
        $player = $engine->account->getById($uid);
        $qList = !empty($player['quest']) ? explode(',', $player['quest']) : [];

        // Check across ALL villages owned by the player (not just the first village!)
        $vRows = query("SELECT `wid`, `vname`, `town` FROM `{$prefix}village` WHERE `owner`=?", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $vRow = !empty($vRows) ? $vRows[0] : null;
        $wid = $vRow ? (int)$vRow['wid'] : 0;
        $wids = array_map(fn($x) => (int)$x['wid'], $vRows);
        $maxLvl = [];
        $minLvl = [];
        $maxLvl5Villages = [];
        $maxLvl12Villages = [];
        $hasTown = false;
        $hasCapRubble = false;

        foreach ($vRows as $vr) {
            if (!empty($vr['town'])) $hasTown = true;
            $fList = query("SELECT `type`, `level`, `rubble` FROM `{$prefix}field` WHERE `wid`=?", [$vr['wid']])->fetchAll(PDO::FETCH_ASSOC);
            $vMax = [];
            $vMin = [];
            foreach ($fList as $f) {
                $t = (int)$f['type'];
                $l = (int)$f['level'];
                if (!empty($f['rubble'])) $hasCapRubble = true;
                if (!isset($maxLvl[$t]) || $l > $maxLvl[$t]) $maxLvl[$t] = $l;
                if (!isset($minLvl[$t]) || $l < $minLvl[$t]) $minLvl[$t] = $l;
                if (!isset($vMax[$t]) || $l > $vMax[$t]) $vMax[$t] = $l;
                if (!isset($vMin[$t]) || $l < $vMin[$t]) $vMin[$t] = $l;
            }
            if (($vMin[1] ?? 0) >= 10 && ($vMin[2] ?? 0) >= 10 && ($vMin[3] ?? 0) >= 10) {
                $maxLvl5Villages[] = $vr['wid'];
            }
            if (($vMin[4] ?? 0) >= 10) {
                $maxLvl12Villages[] = $vr['wid'];
            }
        }

        // Sum home + support + moving troops owned by this player
        $totalUnits = 0;
        $scoutUnits = 0;
        $siegeUnits = 0;
        $settlerUnits = 0;
        $scoutSlot = ((int)($player['tribe'] ?? 1) === 3) ? 3 : 4;
        $unitIdPool = [];
        try {
            $stayIds = query("SELECT `unit` FROM `{$prefix}troop_stay` WHERE `owner`=?", [$uid])->fetchAll(PDO::FETCH_COLUMN);
            $moveIds = query("SELECT `unit` FROM `{$prefix}troop_move` WHERE `owner`=?", [$uid])->fetchAll(PDO::FETCH_COLUMN);
            $unitIdPool = array_values(array_unique(array_filter(array_map('intval', array_merge($stayIds, $moveIds)))));
        } catch (Throwable $e) {}
        $uRows = [];
        if (!empty($unitIdPool)) {
            $uPh = implode(',', array_fill(0, count($unitIdPool), '?'));
            $uRows = query("SELECT * FROM `{$prefix}units` WHERE `id` IN ({$uPh})", $unitIdPool)->fetchAll(PDO::FETCH_ASSOC);
        }
        if (!empty($wids)) {
            $wPh = implode(',', array_fill(0, count($wids), '?'));
            $homeRows = query("SELECT * FROM `{$prefix}units` WHERE `wid` IN ({$wPh})", $wids)->fetchAll(PDO::FETCH_ASSOC);
            $seenUids = [];
            foreach ($uRows as $ur) {
                $seenUids[(int)$ur['id']] = true;
            }
            foreach ($homeRows as $hr) {
                if (empty($seenUids[(int)$hr['id']])) {
                    $uRows[] = $hr;
                    $seenUids[(int)$hr['id']] = true;
                }
            }
        }
        foreach ($uRows as $ur) {
            for ($u = 1; $u <= 10; $u++) {
                $cnt = (int)($ur['u' . $u] ?? 0);
                $totalUnits += $cnt;
                if ($u === $scoutSlot) $scoutUnits += $cnt;
                if ($u === 7 || $u === 8) $siegeUnits += $cnt;
                if ($u === 10) $settlerUnits += $cnt;
            }
        }
        $villageCount = count($vRows);
        $hero = query("SELECT * FROM `{$prefix}hero` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        $tut = (int)($player['tutorial'] ?? 0);
        $flags = [];
        try {
            $flRows = query("SELECT `meta_key` FROM `{$prefix}player_meta` WHERE `uid`=? AND `meta_key` LIKE 'qflag_%'", [$uid])->fetchAll(PDO::FETCH_COLUMN);
            foreach ($flRows as $fk) $flags[substr($fk, 6)] = true;
        } catch (Throwable $e) {}
        $equipCnt = 0;
        $hasHorse = false;
        try {
            $eqRows = query("SELECT `type` FROM `{$prefix}hero_item` WHERE `owner`=? AND `equip`=1", [$uid])->fetchAll(PDO::FETCH_COLUMN);
            $equipCnt = count($eqRows);
            foreach ($eqRows as $et) {
                if ((int)$et >= 103 && (int)$et <= 111) $hasHorse = true;
            }
        } catch (Throwable $e) {}
        $oasisUsed = 0;
        try {
            if (!empty($wids)) {
                $ph = implode(',', array_fill(0, count($wids), '?'));
                $oasisUsed = (int)query("SELECT COUNT(*) FROM `{$prefix}oasis` WHERE `wid` IN ($ph)", $wids)->fetchColumn();
            }
        } catch (Throwable $e) {}
        $hasDuke = false;
        if (!empty($player['kingdom'])) {
            $kRow = query("SELECT `duke1`, `duke2`, `duke3`, `duke4` FROM `{$prefix}kingdom` WHERE `id`=? LIMIT 1", [$player['kingdom']])->fetch(PDO::FETCH_ASSOC);
            if ($kRow && (!empty($kRow['duke1']) || !empty($kRow['duke2']) || !empty($kRow['duke3']) || !empty($kRow['duke4']))) {
                $hasDuke = true;
            }
        }

        $wrenQuests = [600, 601, 602, 603, 604, 605, 606, 607, 608, 609, 610, 611, 612, 613, 621, 622, 623, 624, 625, 626, 627, 628, 629, 630, 631, 632, 633, 634, 635, 636, 637, 638, 639, 640, 641, 642, 643, 644, 660, 561];
        $marcusQuests = [501, 502, 503, 504, 505, 506, 507, 508, 509, 510, 511, 512, 513, 514, 515, 516, 517, 518, 519, 520, 521, 522, 523, 524, 526, 534, 535, 536, 537, 538, 539, 540];
        $chiefQuests = [202, 205, 533, 701, 702, 703, 704, 705, 712, 713, 714, 715, 716, 717, 721, 722, 731, 732, 733, 734, 735, 736, 737, 741, 742, 901, 902, 903, 904, 905, 906];
        $adventurerQuests = [801, 811, 812, 813, 814, 815, 820, 821, 822, 823, 824, 825, 826, 827, 828, 829, 830, 831, 832, 833, 834, 835, 836, 837, 838, 850];

        $all = array_merge($chiefQuests, $marcusQuests, $wrenQuests, $adventurerQuests);
        $npcStatus = [
            1 => ['done' => [], 'open' => []],
            3 => ['done' => [], 'open' => []],
            9 => ['done' => [], 'open' => []],
            11 => ['done' => [], 'open' => []]
        ];

        foreach ($all as $q) {
            $giver = 0;
            if (in_array($q, $wrenQuests)) $giver = 1;
            elseif (in_array($q, $marcusQuests)) $giver = 3;
            elseif (in_array($q, $chiefQuests)) $giver = 9;
            elseif (in_array($q, $adventurerQuests)) $giver = 11;

            if (in_array($q, $qList)) {
                continue;
            }

            $met = false;
            switch ($q) {
                case 600: $met = ($maxLvl[1] ?? 0) >= 1 && ($maxLvl[2] ?? 0) >= 1 && ($maxLvl[3] ?? 0) >= 1 && ($maxLvl[4] ?? 0) >= 1; break;
                case 601: $met = ($maxLvl[1] ?? 0) >= 1; break;
                case 602: $met = ($maxLvl[2] ?? 0) >= 1; break;
                case 603: $met = ($maxLvl[3] ?? 0) >= 1; break;
                case 604: $met = ($maxLvl[1] ?? 0) >= 2 && ($maxLvl[2] ?? 0) >= 2 && ($maxLvl[3] ?? 0) >= 2 && ($maxLvl[4] ?? 0) >= 2; break;
                case 605: $met = ($minLvl[1] ?? 0) >= 2 && ($minLvl[2] ?? 0) >= 2 && ($minLvl[3] ?? 0) >= 2 && ($minLvl[4] ?? 0) >= 2; break;
                case 606: $met = ($maxLvl[1] ?? 0) >= 5 && ($maxLvl[2] ?? 0) >= 5 && ($maxLvl[3] ?? 0) >= 5 && ($maxLvl[4] ?? 0) >= 5; break;
                case 607: $met = ($minLvl[1] ?? 0) >= 5 && ($minLvl[2] ?? 0) >= 5 && ($minLvl[3] ?? 0) >= 5 && ($minLvl[4] ?? 0) >= 5; break;
                case 608: $met = ($maxLvl[10] ?? 0) >= 5; break;
                case 609: $met = ($minLvl[1] ?? 0) >= 7 && ($minLvl[2] ?? 0) >= 7 && ($minLvl[3] ?? 0) >= 7 && ($minLvl[4] ?? 0) >= 7; break;
                case 610: $met = ($maxLvl[1] ?? 0) >= 10; break;
                case 611: $met = ($maxLvl[2] ?? 0) >= 10; break;
                case 612: $met = ($maxLvl[3] ?? 0) >= 10; break;
                case 613: $met = ($minLvl[1] ?? 0) >= 3 && ($minLvl[2] ?? 0) >= 3 && ($minLvl[3] ?? 0) >= 3 && ($minLvl[4] ?? 0) >= 3; break;
                case 621: $met = ($maxLvl[4] ?? 0) >= 1; break;
                case 622: $met = ($minLvl[4] ?? 0) >= 2; break;
                case 623: $met = ($maxLvl[4] ?? 0) >= 5; break;
                case 624: $met = ($maxLvl[8] ?? 0) >= 1; break;
                case 625: $met = ($maxLvl[11] ?? 0) >= 3; break;
                case 626: $met = ($maxLvl[4] ?? 0) >= 10; break;
                case 627: $met = ($maxLvl[9] ?? 0) >= 1; break;
                case 628: $met = ($maxLvl[10] ?? 0) >= 3; break;
                case 629: $met = ($minLvl[4] ?? 0) >= 5; break;
                case 630: $met = ($minLvl[4] ?? 0) >= 7; break;
                case 631: $met = ($oasisUsed >= 1); break;
                case 632: $met = ($maxLvl[6] ?? 0) >= 1; break;
                case 633: $met = ($maxLvl[5] ?? 0) >= 1; break;
                case 634: $met = ($maxLvl[7] ?? 0) >= 1; break;
                case 635: $met = ($minLvl[1] ?? 0) >= 10 && ($minLvl[2] ?? 0) >= 10 && ($minLvl[3] ?? 0) >= 10; break;
                case 636: $met = ($minLvl[4] ?? 0) >= 10; break;
                case 637: $met = ($minLvl[1] ?? 0) >= 12 && ($minLvl[2] ?? 0) >= 12 && ($minLvl[3] ?? 0) >= 12; break;
                case 638: $met = ($minLvl[4] ?? 0) >= 12; break;
                case 639: $met = count($maxLvl5Villages) >= 5; break;
                case 640: $met = count($maxLvl12Villages) >= 5; break;
                case 641: $met = count($maxLvl5Villages) >= 12; break;
                case 642: $met = count($maxLvl12Villages) >= 12; break;
                case 643: $met = ($minLvl[4] ?? 0) >= 3; break;
                case 644: $met = ($maxLvl[10] ?? 0) >= 10; break;
                case 660: $met = !$hasCapRubble && ($maxLvl[15] ?? 0) >= 3; break;
                case 561: $met = !empty($flags['npc_trade']); break;

                case 501: $met = ($maxLvl[23] ?? 0) >= 1; break;
                case 504: $met = $totalUnits >= 5; break;
                case 505: $met = $totalUnits >= 25; break;
                case 506: $met = $totalUnits >= 100; break;
                case 507: $met = $totalUnits >= 250; break;
                case 503: $met = $totalUnits >= 500; break;
                case 508: $met = $totalUnits >= 1000; break;
                case 502: $met = $totalUnits >= 3000; break;
                case 509: $met = $totalUnits >= 10000; break;
                case 517: $met = $totalUnits >= 30000; break;
                case 518: $met = $totalUnits >= 100000; break;
                case 510: $met = ($maxLvl[13] ?? 0) >= 3; break;
                case 511: $met = ($maxLvl[19] ?? 0) >= 3; break;
                case 512: $met = ($maxLvl[22] ?? 0) >= 5; break;
                case 513: $met = $scoutUnits >= 1; break;
                case 514: $met = $totalUnits >= 1; break;
                case 515: $met = $scoutUnits >= 5; break;
                case 516: $met = !empty($flags['spy']); break;
                case 524: $met = !empty($flags['attack']); break;
                case 526: $met = ($maxLvl[23] ?? 0) >= 5; break;
                case 536: $met = ($maxLvl[22] ?? 0) >= 1; break;
                case 538: $met = ($maxLvl[20] ?? 0) >= 1; break;
                case 539: $met = ($maxLvl[21] ?? 0) >= 1; break;
                case 540: $met = $siegeUnits >= 10; break;

                case 202:
                    $vn = trim((string)($vRow['vname'] ?? ''));
                    $met = ($vn !== '' && stripos($vn, "'s village") === false && stripos($vn, "'ın Köyü") === false && stripos($vn, "New Village") === false);
                    break;
                case 205: $met = $tut >= 22; break;
                case 533: $met = ($maxLvl[18] ?? 0) >= 1; break;
                case 701: $met = ($maxLvl[17] ?? 0) >= 1; break;
                case 702: $met = ($maxLvl[10] ?? 0) >= 1; break;
                case 703: $met = ($maxLvl[11] ?? 0) >= 1; break;
                case 704: $met = ($maxLvl[11] ?? 0) >= 5; break;
                case 705: $met = ($maxLvl[11] ?? 0) >= 10; break;
                case 712: $met = ($maxLvl[25] ?? 0) >= 1 || ($maxLvl[26] ?? 0) >= 1; break;
                case 713: $met = ($maxLvl[17] ?? 0) >= 5; break;
                case 714: $met = ($maxLvl[25] ?? 0) >= 5 || ($maxLvl[26] ?? 0) >= 5; break;
                case 715:
                case 716: $met = !empty($flags['trade']); break;
                case 721: $met = $settlerUnits >= 3 || $villageCount >= 2; break;
                case 722:
                case 731: $met = $villageCount >= 2 || $hasTown; break;
                case 732: $met = $hasTown; break;
                case 733: $met = ($maxLvl[24] ?? 0) >= 1; break;
                case 734: $met = $villageCount >= 5; break;
                case 735: $met = $villageCount >= 10; break;
                case 736: $met = $villageCount >= 15; break;
                case 737: $met = $villageCount >= 20; break;
                case 741:
                case 742: $met = !empty($flags['celebration']); break;
                case 901: $met = $hasDuke; break;
                case 902: $met = ($hero && (int)($hero['level'] ?? 0) >= 2); break;
                case 903: $met = ($hero && !empty($hero['use_ointments'])); break;
                case 906: $met = !empty($flags['reinforce']); break;

                case 801: $met = ($hero && ((int)($hero['resBonus'] ?? 0) > 0 || (int)($hero['level'] ?? 0) >= 1)); break;
                case 811: $met = ($hero && (int)($hero['useAdvPoint'] ?? 0) >= 5); break;
                case 812: $met = !empty($flags['sell_item']); break;
                case 813: $met = !empty($flags['win_auction']); break;
                case 814: $met = $hasHorse; break;
                case 815: $met = !empty($flags['place_bid']); break;
                case 820: $met = ($equipCnt >= 5); break;
                case 831: $met = ($hero && (int)($hero['level'] ?? 0) >= 5); break;
                case 832: $met = ($hero && (int)($hero['level'] ?? 0) >= 10); break;
                case 833: $met = ($hero && (int)($hero['level'] ?? 0) >= 25); break;
                case 834: $met = ($hero && (int)($hero['level'] ?? 0) >= 50); break;
                case 835: $met = ($hero && (int)($hero['level'] ?? 0) >= 100); break;
                case 836: $met = ($hero && (int)($hero['level'] ?? 0) >= 150); break;
                case 837: $met = ($hero && (int)($hero['level'] ?? 0) >= 200); break;
                case 838: $met = ($hero && (int)($hero['level'] ?? 0) >= 250); break;
                case 850: $met = !empty($flags['catch_animals']); break;
            }

            if ($met) {
                $npcStatus[$giver]['done'][] = $q;
            } else {
                $npcStatus[$giver]['open'][] = $q;
            }
        }

        return $npcStatus;
    }

    public function get($giver = "", $uid = null) {
        global $engine;
        $r = [];
        $uid == null ? $uid = (isset($_SESSION[$engine->server->prefix . 'uid']) ? $_SESSION[$engine->server->prefix . 'uid'] : $giver) : '';

        if ($giver <= 12 && $giver >= -1) {
            if ($giver == -1) {
                $r = array_merge($r, $this->daliy($uid));
            } else {
                $tutorial = $engine->account->getById($uid, 'tutorial');
                if ($tutorial < 100) {
                    $r = array_merge($r, $this->tutorial($uid), $this->normal($uid), $this->heroAdventure($uid), $this->daliy($uid));
                } else {
                    $r = array_merge($r, $this->normal($uid), $this->heroAdventure($uid), $this->daliy($uid));
                }
            }
        } else {
            $r = array_merge($r, $this->tutorial($uid), $this->normal($uid), $this->heroAdventure($uid), $this->daliy($uid));
        }
        return [
            "name" => "Collection:Quest:" . (($giver <= 12) ? $giver : ''),
            "data" => [
                "operation" => 1,
                "cache" => $r,
            ],
        ];
    }

    private function normal($uid = null) {
        global $engine;
        $player = $engine->account->getById($uid);
        $qList = !empty($player['quest']) ? explode(',', $player['quest']) : [];
        $quests = [];
        array_push($quests, 202, 205);
        array_push($quests, 501, 502, 503, 504, 505, 506, 507, 508, 509, 510, 511, 512, 513, 514, 515, 516, 517, 518, 519, 520, 521, 522, 523, 524, 526, 533, 534, 535, 536, 537, 538, 539, 540, 561);
        array_push($quests, 600, 601, 602, 603, 604, 605, 606, 607, 608, 609, 610, 611, 612, 613, 621, 622, 623, 624, 625, 626, 627, 628, 629, 630, 631, 632, 633, 634, 635, 636, 637, 638, 639, 640, 641, 642, 643, 644, 660);
        array_push($quests, 701, 702, 703, 704, 705, 712, 713, 714, 715, 716, 717, 721, 722, 731, 732, 733, 734, 735, 736, 737, 741, 742);
        array_push($quests, 801, 811, 812, 813, 814, 815, 820, 821, 822, 824, 823, 825, 826, 827, 828, 829, 830, 831, 832, 833, 834, 835, 836, 837, 838, 850);
        array_push($quests, 901, 902, 903, 904, 905, 906);

        $wrenQuests = [600, 601, 602, 603, 604, 605, 606, 607, 608, 609, 610, 611, 612, 613, 621, 622, 623, 624, 625, 626, 627, 628, 629, 630, 631, 632, 633, 634, 635, 636, 637, 638, 639, 640, 641, 642, 643, 644, 660, 561];
        $marcusQuests = [501, 502, 503, 504, 505, 506, 507, 508, 509, 510, 511, 512, 513, 514, 515, 516, 517, 518, 519, 520, 521, 522, 523, 524, 526, 534, 535, 536, 537, 538, 539, 540];
        $chiefQuests = [202, 205, 533, 701, 702, 703, 704, 705, 712, 713, 714, 715, 716, 717, 721, 722, 731, 732, 733, 734, 735, 736, 737, 741, 742, 901, 902, 903, 904, 905, 906];
        $adventurerQuests = [801, 811, 812, 813, 814, 815, 820, 821, 822, 823, 824, 825, 826, 827, 828, 829, 830, 831, 832, 833, 834, 835, 836, 837, 838, 850];

        $eval = $this->evaluateQuests($uid);
        $doneSet = [];
        foreach ($eval as $npcId => $d) {
            foreach ($d['done'] as $dq) {
                $doneSet[$dq] = true;
            }
        }

        $r = [];
        foreach ($quests as $q) {
            $giver = 0;
            if (in_array($q, $wrenQuests)) $giver = 1;
            elseif (in_array($q, $marcusQuests)) $giver = 3;
            elseif (in_array($q, $chiefQuests)) $giver = 9;
            elseif (in_array($q, $adventurerQuests)) $giver = 11;

            $rewardAmount = ($q >= 828) ? 2000 : (($q >= 823) ? 1000 : 500);

            $rn = [
                'name' => 'Quest:' . $q,
                'data' => [
                    'id' => $q,
                    'questGiver' => $giver,
                    'data' => 0,
                    'progress' => 0,
                    'finishedSteps' => 0,
                    'finalStep' => 1,
                    'rewards' => [
                        2 => [
                            1 => $rewardAmount,
                            2 => $rewardAmount,
                            3 => $rewardAmount,
                            4 => $rewardAmount,
                        ],
                    ],
                    'status' => 2,
                ],
            ];
            if (in_array($q, $qList)) {
                $rn['data']['status'] = 5;
                $rn['data']['finishedSteps'] = 1;
                $rn['data']['progress'] = 1;
            } elseif (in_array($q, [826, 827, 821, 822, 825, 823, 824, 828, 829, 830])) {
                $rn = $this->quest_adventure($q, $rn, $uid);
            } elseif (isset($doneSet[$q])) {
                $rn['data']['status'] = 4;
                $rn['data']['finishedSteps'] = 1;
                $rn['data']['progress'] = 1;
            } elseif (!empty($_SESSION[$engine->server->prefix . 'activated_quests'][$q])) {
                $rn['data']['status'] = 3;
            }

            array_push($r, $rn);
        }
        return $r;
    }

    private function tutorial($uid = null) {
        global $engine;
        $player = $engine->account->getById($uid);
        $quests = [1, 23, 24, 25, 30, 31, 32, 33, 34, 35, 101, 102, 203, 204, 302, 303, 399, 400, 401, 402, 403];
        $r = [];
        $t = (int)($player['tutorial'] ?? 0);
        if ($t >= 100) {
            foreach ($quests as $q) {
                $r[] = [
                    'name' => 'Quest:' . $q,
                    'data' => [
                        'id' => $q,
                        'questGiver' => 0,
                        'status' => 5,
                        'data' => 0,
                        'progress' => 5,
                        'finishedSteps' => 1,
                        'finalStep' => 1,
                        'rewards' => [],
                    ],
                ];
            }
            return $r;
        }
        foreach ($quests as $q) {
            $rn = [
                'name' => 'Quest:' . $q,
                'data' => [
                    'id' => $q,
                    'questGiver' => 0,
                    'status' => 1,
                    'data' => 0,
                    'progress' => 0,
                    'finishedSteps' => 0,
                    'finalStep' => 1,
                    'rewards' => [],
                ],
            ];
            if ($q == 1) {
                if ($t == 1) {
                    $rn['data']['status'] = 2;
                } elseif ($t == 2) {
                    $rn['data']['status'] = 3;
                } elseif ($t == 3) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 2;
                    $rn['data']['finishedSteps'] = 1;
                } elseif ($t == 4) {
                    $rn['data']['status'] = 4;
                    $rn['data']['progress'] = 2;
                    $rn['data']['finishedSteps'] = 1;
                } elseif ($t == 5) {
                    $rn['data']['status'] = 4;
                    $rn['data']['progress'] = 3;
                    $rn['data']['finishedSteps'] = 1;
                } elseif ($t >= 6) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 3;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 30) {
                if ($t == 6) {
                    $rn['data']['status'] = 3;
                } elseif ($t == 7) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 1;
                } elseif ($t == 8) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 1;
                } elseif ($t == 9) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 2;
                } elseif ($t == 10) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 3;
                } elseif ($t == 11) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 4;
                } elseif ($t == 12) {
                    $rn['data']['status'] = 4;
                    $rn['data']['progress'] = 5;
                    $rn['data']['finishedSteps'] = 1;
                } elseif ($t >= 13) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 5;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 31) {
                if ($t == 6) {
                    $rn['data']['status'] = 3;
                } elseif ($t == 7) {
                    $rn['data']['status'] = 4;
                    $rn['data']['progress'] = 1;
                    $rn['data']['finishedSteps'] = 1;
                } elseif ($t >= 8) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 1;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 32) {
                if ($t == 8) {
                    $rn['data']['status'] = 3;
                } elseif ($t >= 9) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 1;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 33) {
                if ($t == 9) {
                    $rn['data']['status'] = 3;
                } elseif ($t >= 10) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 1;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 34) {
                if ($t >= 16) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 1;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 35) {
                if ($t == 13) {
                    $rn['data']['status'] = 2;
                } elseif ($t == 14) {
                    $rn['data']['status'] = 3;
                } elseif ($t == 15) {
                    $rn['data']['status'] = 4;
                    $rn['data']['progress'] = 1;
                    $rn['data']['finishedSteps'] = 1;
                } elseif ($t >= 16) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 1;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 203) {
                if ($t == 16 || $t == 17) {
                    $rn['data']['status'] = 2;
                } elseif ($t == 18) {
                    $rn['data']['status'] = 3;
                } elseif ($t >= 19) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 2;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 204) {
                $rn['data']['data'] = 3;
                $rn['data']['rewards'] = [6 => 'Map'];
                if ($t == 19) {
                    $rn['data']['status'] = 2;
                } elseif ($t == 20) {
                    $rn['data']['status'] = 3;
                } elseif ($t == 21) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 4;
                } elseif ($t >= 22) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 4;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 302) {
                if ($t == 22) {
                    $rn['data']['status'] = 2;
                } elseif ($t == 23) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 0;
                } elseif ($t == 24) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 2;
                } elseif ($t == 25) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 3;
                } elseif ($t >= 26) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 5;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 303) {
                if ($t == 26) {
                    $rn['data']['status'] = 2;
                } elseif ($t == 27) {
                    $rn['data']['status'] = 3;
                    $rn['data']['progress'] = 0;
                } elseif ($t == 28) {
                    $rn['data']['status'] = 4;
                    $rn['data']['progress'] = 2;
                    $rn['data']['finishedSteps'] = 1;
                } elseif ($t >= 29) {
                    $rn['data']['status'] = 5;
                    $rn['data']['progress'] = 2;
                    $rn['data']['finishedSteps'] = 1;
                }
            } elseif ($q == 399) {
                if ($t == 29) {
                    $rn['data']['status'] = 2;
                } elseif ($t == 30) {
                    $rn['data']['status'] = 3;
                } elseif ($t >= 100) {
                    $rn['data']['status'] = 5;
                    $rn['data']['finishedSteps'] = 1;
                }
            }
            array_push($r, $rn);
        }
        return $r;
    }

    private function daliy($uid = null) {
        global $engine;
        $uid = $uid ?: ($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
        if ($uid <= 0) return [];
        $rows = $this->syncDailySlots($uid);
        $defs = $this->getDailyDefinitions();
        $r = [];
        foreach ($rows as $row) {
            $qid = (int)$row['questId'];
            $def = $defs[$qid] ?? ['res' => 400, 'silver' => 50, 'final' => 1];
            $resAmt = (int)$def['res'];
            $silAmt = (int)$def['silver'];
            $rewards = [
                2 => [
                    1 => $resAmt,
                    2 => $resAmt,
                    3 => $resAmt,
                    4 => $resAmt,
                ],
                1 => $silAmt,
            ];
            $prog = (int)$row['progress'];
            $final = max(1, (int)$row['finalStep']);
            $st = (int)$row['status'];
            $r[] = [
                'name' => 'Quest:' . $qid,
                'data' => [
                    'id' => $qid,
                    'questGiver' => -1,
                    'data' => $final,
                    'progress' => $prog,
                    'finishedSteps' => $prog,
                    'finalStep' => $final,
                    'rewards' => $rewards,
                    'status' => $st,
                ],
            ];
        }
        return $r;
    }

    private function heroAdventure($uid) {
        global $engine;
        $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);
        $r = [
            [
                'name' => 'Quest:991',
                'data' => [
                    'id' => 991,
                    'questGiver' => 11,
                    'data' => 1,
                    'progress' => $hero['advShort'],
                    'finishedSteps' => 0,
                    'finalStep' => 1,
                    'rewards' => [],
                    'status' => $hero['move'] == '' && $hero['dead'] == 0 ? 2 : 3,
                ],
            ],
            [
                'name' => 'Quest:992',
                'data' => [
                    'id' => 992,
                    'questGiver' => 11,
                    'data' => 2,
                    'progress' => $hero['advLong'],
                    'finishedSteps' => 0,
                    'finalStep' => 1,
                    'rewards' => [],
                    'status' => $hero['move'] == '' && $hero['dead'] == 0 ? 2 : 3,
                ],
            ],
        ];
        return $r;
    }

    public function quest_adventure($id, $rn, $uid = null) {
        global $engine;
        $uid === null ? $uid = $_SESSION[$engine->server->prefix . 'uid'] : false;
        $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);

        $thresholds = [
            826 => 1,
            827 => 3,
            821 => 10,
            822 => 20,
            825 => 33,
            823 => 50,
            824 => 100,
            828 => 200,
            829 => 350,
            830 => 500,
        ];

        if (isset($thresholds[$id])) {
            $need = $thresholds[$id];
            $current = (int)($hero['useAdvPoint'] ?? 0);
            $rn['data']['data'] = $need;
            $rn['data']['progress'] = min($current, $need);
            $rn['data']['finalStep'] = $need;
            $rn['data']['finishedSteps'] = min($current, $need);
            $rewardAmount = ($id >= 828) ? 2000 : (($id >= 823) ? 1000 : 500);
            $rn['data']['rewards'] = [
                2 => [
                    1 => $rewardAmount,
                    2 => $rewardAmount,
                    3 => $rewardAmount,
                    4 => $rewardAmount,
                ],
            ];
            if ($current >= $need) {
                $rn['data']['status'] = 4;
            } else {
                $rn['data']['status'] = 3;
            }
        }
        return $rn;
    }

}
