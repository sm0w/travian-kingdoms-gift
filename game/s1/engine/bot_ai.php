<?php

class BotAI {

    private $lastBotTick = 0;
    private $lastRobberTick = 0;
    private $lastOasisTick = 0;
    private $lastNatarTick = 0;
    private $lastWwTick = 0;
    private $schemaChecked = [];

    public static function getConfigPath() {
        return dirname(__FILE__) . '/../../../admin/bot_ai_config.json';
    }

    public static function getDefaults() {
        return [
            'bot_ai_enabled' => true,
            'bot_tick_interval' => 30,
            'default_aggression' => 2,
            'bots_attack_players' => true,
            'bots_auto_build' => true,
            'bots_auto_train' => true,
            'bots_auto_raid' => true,
            'bots_auto_expand' => true,
            // World NPC Auto-Spawners
            'auto_robber_enabled' => true,
            'auto_robber_target' => 10,
            'auto_robber_interval' => 180,
            'auto_oasis_animals_enabled' => true,
            'auto_oasis_interval' => 300,
            'auto_natar_enabled' => true,
            'auto_natar_target' => 5,
            'auto_natar_interval' => 300,
        ];
    }

    public static function getAggressionLabels() {
        return [
            0 => 'Pasif (Sadece Ekonomi)',
            1 => 'Savunmacı (Haydut/Vaha)',
            2 => 'Dengeli (Normal)',
            3 => 'Saldırgan (Sık Baskın)',
            4 => 'Aşırı Saldırgan (Vahşi)',
        ];
    }

    public static function getConfig($prefix = 's1_') {
        $defaults = self::getDefaults();
        $file = self::getConfigPath();
        if (!file_exists($file)) {
            return $defaults;
        }
        $all = json_decode(@file_get_contents($file), true);
        if (!is_array($all)) {
            return $defaults;
        }
        $srvCfg = isset($all[$prefix]) && is_array($all[$prefix]) ? $all[$prefix] : $all;
        return array_merge($defaults, $srvCfg);
    }

    public static function saveConfig($prefix, $newCfg) {
        $file = self::getConfigPath();
        $all = file_exists($file) ? json_decode(@file_get_contents($file), true) : [];
        if (!is_array($all)) {
            $all = [];
        }
        $all[$prefix] = array_merge(self::getDefaults(), $newCfg);
        @file_put_contents($file, json_encode($all, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        return $all[$prefix];
    }

    public function ensureSchema($prefix) {
        if (!empty($this->schemaChecked[$prefix])) {
            return;
        }
        $this->schemaChecked[$prefix] = true;
        try {
            $cols = query("SHOW COLUMNS FROM `{$prefix}user`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('is_bot', $cols)) {
                query("ALTER TABLE `{$prefix}user` ADD COLUMN `is_bot` TINYINT(1) NOT NULL DEFAULT 0");
                query("UPDATE `{$prefix}user` SET `is_bot`=1 WHERE `email` LIKE '%@bot.local' OR `username` LIKE 'Bot_%'");
            }
            if (!in_array('bot_aggression', $cols)) {
                query("ALTER TABLE `{$prefix}user` ADD COLUMN `bot_aggression` TINYINT(1) NOT NULL DEFAULT 2");
            }
            if (!in_array('bot_last_tick', $cols)) {
                query("ALTER TABLE `{$prefix}user` ADD COLUMN `bot_last_tick` INT NOT NULL DEFAULT 0");
            }
        } catch (Throwable $e) {
            // Ignore if table doesn't exist yet
        }
    }

    public function tick() {
        global $engine;
        if (empty($engine->server->prefix)) {
            return;
        }
        $prefix = $engine->server->prefix;
        $this->ensureSchema($prefix);

        $cfg = self::getConfig($prefix);
        $now = time();

        // 1. Smart Bot AI loop
        if (!empty($cfg['bot_ai_enabled'])) {
            $interval = max(10, (int)($cfg['bot_tick_interval'] ?? 30));
            if ($this->lastBotTick + min($interval, 10) <= $now) {
                $this->lastBotTick = $now;
                $this->processBots($prefix, $cfg, $interval);
            }
        }

        // 2. Auto-spawn Robber Camps
        if (!empty($cfg['auto_robber_enabled'])) {
            $rInt = max(30, (int)($cfg['auto_robber_interval'] ?? 180));
            if ($this->lastRobberTick + $rInt <= $now) {
                $this->lastRobberTick = $now;
                $this->maintainRobbers($prefix, max(1, (int)($cfg['auto_robber_target'] ?? 10)));
            }
        }

        // 3. Auto-respawn Oasis Wild Animals
        if (!empty($cfg['auto_oasis_animals_enabled'])) {
            $oInt = max(60, (int)($cfg['auto_oasis_interval'] ?? 300));
            if ($this->lastOasisTick + $oInt <= $now) {
                $this->lastOasisTick = $now;
                $this->respawnOasisAnimals($prefix, 20);
            }
        }

        // 4. Auto-spawn Natar Villages
        if (!empty($cfg['auto_natar_enabled'])) {
            $nInt = max(60, (int)($cfg['auto_natar_interval'] ?? 300));
            if ($this->lastNatarTick + $nInt <= $now) {
                $this->lastNatarTick = $now;
                $this->maintainNatars($prefix, max(1, (int)($cfg['auto_natar_target'] ?? 5)));
            }
        }

        // 5. Auto-spawn Scheduled World Wonders when ww_spawn_at is reached
        if ($this->lastWwTick + 60 <= $now) {
            $this->lastWwTick = $now;
            $this->checkScheduledWorldWonder($prefix);
        }
    }

    public function checkScheduledWorldWonder($prefix) {
        global $engine;
        try {
            $srv = query("SELECT `sid`, `ww_position`, `ww_spawn_at`, `ww_spawned` FROM `global_server_data` WHERE `prefix`=? LIMIT 1", [$prefix])->fetch(PDO::FETCH_ASSOC);
            if (!$srv || !empty($srv['ww_spawned'])) {
                return 0;
            }
            $spawnAt = (int)($srv['ww_spawn_at'] ?? 0);
            if ($spawnAt <= 0 || $spawnAt > time()) {
                return 0;
            }
            $this->ensureNpcAccount($prefix, 3, 'Natarlar', 'natar@npc.local', 5);
            $positions = json_decode($srv['ww_position'] ?? '[]', true);
            if (!is_array($positions) || empty($positions)) {
                $positions = [[0, 0], [22, 45], [50, 0], [22, -45], [-22, 45], [-50, 0], [-22, -45]];
            }
            $spawned = 0;
            foreach ($positions as $idx => $pos) {
                $x = (int)$pos[0];
                $y = (int)$pos[1];
                $wid = ($x + 16384) + 32768 * ($y + 16384);
                $exists = query("SELECT `wid` FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetchColumn();
                if ($exists) {
                    query("UPDATE `{$prefix}field` SET `type`=40, `level`=1 WHERE `wid`=? AND `location`=26", [$wid]);
                    $spawned++;
                    continue;
                }
                $wwName = 'Dünya Harikası #' . ($idx + 1);
                $engine->village->createVillage(3, 'Natarlar', $wid, $wwName, 250);
                query("UPDATE `{$prefix}village` SET `wood`=50000, `clay`=50000, `iron`=50000, `crop`=50000, `maxstore`=100000, `maxcrop`=100000, `capitel`=0 WHERE `wid`=?", [$wid]);
                query("UPDATE `{$prefix}field` SET `level`=8 WHERE `wid`=? AND `location`<=18", [$wid]);
                query("UPDATE `{$prefix}field` SET `type`=15, `level`=15 WHERE `wid`=? AND `location`=19", [$wid]);
                query("UPDATE `{$prefix}field` SET `type`=10, `level`=15 WHERE `wid`=? AND `location`=20", [$wid]);
                query("UPDATE `{$prefix}field` SET `type`=11, `level`=15 WHERE `wid`=? AND `location`=21", [$wid]);
                query("UPDATE `{$prefix}field` SET `type`=40, `level`=0 WHERE `wid`=? AND `location`=26", [$wid]);
                query("UPDATE `{$prefix}field` SET `type`=31, `level`=15 WHERE `wid`=? AND `location`=33", [$wid]);
                $engine->unit->addUnit($wid, 1, rand(300, 600), 3);
                $engine->unit->addUnit($wid, 2, rand(250, 500), 3);
                $engine->unit->addUnit($wid, 3, rand(150, 350), 3);
                $engine->unit->addUnit($wid, 5, rand(100, 250), 3);
                $spawned++;
            }
            query("UPDATE `global_server_data` SET `ww_spawned`=1, `ww_spawn_at`=? WHERE `sid`=?", [time(), $srv['sid']]);
            $engine->auto->emitCache([
                "name" => "Gameworld:",
                "data" => ["status" => 0, "worldWonderActivated" => 1, "ended" => false]
            ]);
            return $spawned;
        } catch (Throwable $e) {
            return 0;
        }
    }

    private function processBots($prefix, $cfg, $interval) {
        $now = time();
        $cutoff = $now - $interval;
        $bots = query(
            "SELECT * FROM `{$prefix}user` WHERE `is_bot`=1 AND `locked`=0 AND `bot_last_tick`<=? ORDER BY `bot_last_tick` ASC LIMIT 12",
            [$cutoff]
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($bots as $bot) {
            query("UPDATE `{$prefix}user` SET `bot_last_tick`=?, `lastLogin`=? WHERE `uid`=?", [$now, $now, $bot['uid']]);
            $aggr = max(0, min(4, (int)($bot['bot_aggression'] ?? $cfg['default_aggression'] ?? 2)));

            $villages = query("SELECT * FROM `{$prefix}village` WHERE `owner`=?", [$bot['uid']])->fetchAll(PDO::FETCH_ASSOC);
            if (empty($villages)) {
                continue;
            }

            foreach ($villages as $v) {
                if (!empty($cfg['bots_auto_build'])) {
                    $this->botBuildStep($prefix, $bot, $v, $aggr);
                }
                if (!empty($cfg['bots_auto_train'])) {
                    $this->botTrainStep($prefix, $bot, $v, $aggr);
                }
                if (!empty($cfg['bots_auto_raid']) && $aggr > 0) {
                    $this->botCombatStep($prefix, $bot, $v, $aggr, $cfg);
                }
            }

            if (!empty($cfg['bots_auto_expand']) && count($villages) < 3) {
                $this->botExpandStep($prefix, $bot, $villages[0]);
            }
        }
    }

    private function botBuildStep($prefix, $bot, $v, $aggr) {
        global $engine;
        $wid = $v['wid'];

        $b1 = (int)query("SELECT COUNT(*) FROM `{$prefix}building` WHERE `wid`=? AND `queue`=1", [$wid])->fetchColumn();
        $b2 = (int)query("SELECT COUNT(*) FROM `{$prefix}building` WHERE `wid`=? AND `queue`=2", [$wid])->fetchColumn();

        $canVillage = ($bot['tribe'] == 1) ? ($b1 == 0) : (($b1 + $b2) == 0);
        $canRes = ($bot['tribe'] == 1) ? ($b2 == 0) : (($b1 + $b2) == 0);

        if (!$canVillage && !$canRes) {
            return;
        }

        $fields = query("SELECT * FROM `{$prefix}field` WHERE `wid`=?", [$wid])->fetchAll(PDO::FETCH_ASSOC);
        $byLoc = [];
        $byType = [];
        foreach ($fields as $f) {
            $byLoc[(int)$f['location']] = $f;
            if ((int)$f['type'] > 0) {
                $byType[(int)$f['type']][] = $f;
            }
        }

        // Priority 1: Storage check (Warehouse 10 / Granary 11)
        $maxStore = max(800, (float)$v['maxstore']);
        $maxCrop = max(800, (float)$v['maxcrop']);
        $needWarehouse = ($v['wood'] > $maxStore * 0.80 || $v['clay'] > $maxStore * 0.80 || $v['iron'] > $maxStore * 0.80);
        $needGranary = ($v['crop'] > $maxCrop * 0.80);

        if ($canVillage && $needWarehouse) {
            $loc = $this->findOrEmptySlot($byType, $byLoc, 10, 20);
            if ($loc && $this->tryStartBuild($wid, $loc, 10, $byLoc)) return;
        }
        if ($canVillage && $needGranary) {
            $loc = $this->findOrEmptySlot($byType, $byLoc, 11, 21);
            if ($loc && $this->tryStartBuild($wid, $loc, 11, $byLoc)) return;
        }

        // Priority 2: Low crop production -> upgrade lowest cropland (type 4)
        $cropNet = (float)$v['pcrop'] - (float)$v['pop'];
        if ($canRes && $cropNet < 35 && !empty($byType[4])) {
            usort($byType[4], function($a, $b) { return (int)$a['level'] <=> (int)$b['level']; });
            foreach ($byType[4] as $cf) {
                if ((int)$cf['level'] < 10 && $this->tryStartBuild($wid, (int)$cf['location'], 4, $byLoc)) {
                    return;
                }
            }
        }

        // Priority 3: Core infrastructure & aggression-weighted village buildings
        $wallType = ($bot['tribe'] == 1) ? 31 : (($bot['tribe'] == 2) ? 32 : 33);
        $wantMilitaryFirst = ($aggr >= 3 && rand(1, 100) <= 65) || ($aggr == 2 && rand(1, 100) <= 45) || ($aggr == 1 && rand(1, 100) <= 35);

        if ($canVillage && $wantMilitaryFirst) {
            $buildPlan = [];
            if ($aggr == 1) {
                // Defensive: Wall, Barracks, Main Building, Cranny(23), Warehouse
                $buildPlan = [
                    [$wallType, 33, 12],
                    [19, 22, 10],
                    [15, 19, 10],
                    [23, 25, 10],
                    [10, 20, 12],
                    [11, 21, 12],
                ];
            } elseif ($aggr >= 3) {
                // Aggressive: Barracks, Rally Point, Stable, Academy, Wall, Main Building
                $buildPlan = [
                    [16, 32, 10],
                    [19, 22, 15],
                    [15, 19, 12],
                    [22, 24, 10],
                    [20, 26, 12],
                    [$wallType, 33, 10],
                    [25, 27, 10],
                ];
            } else {
                // Balanced
                $buildPlan = [
                    [15, 19, 12],
                    [16, 32, 8],
                    [19, 22, 12],
                    [10, 20, 12],
                    [11, 21, 12],
                    [$wallType, 33, 10],
                    [22, 24, 8],
                    [20, 26, 10],
                    [17, 23, 8],
                    [25, 27, 10],
                ];
            }

            foreach ($buildPlan as $plan) {
                list($bType, $prefLoc, $capLvl) = $plan;
                $loc = $this->findOrEmptySlot($byType, $byLoc, $bType, $prefLoc);
                if ($loc) {
                    $curLvl = isset($byLoc[$loc]) ? (int)$byLoc[$loc]['level'] : 0;
                    if ($curLvl < $capLvl && $this->tryStartBuild($wid, $loc, $bType, $byLoc)) {
                        return;
                    }
                }
            }
        }

        // Priority 4: Lowest level resource field (1-18)
        if ($canRes) {
            $resFields = [];
            for ($l = 1; $l <= 18; $l++) {
                if (isset($byLoc[$l]) && (int)$byLoc[$l]['type'] >= 1 && (int)$byLoc[$l]['type'] <= 4 && (int)$byLoc[$l]['level'] < 10) {
                    $resFields[] = $byLoc[$l];
                }
            }
            if (!empty($resFields)) {
                usort($resFields, function($a, $b) { return (int)$a['level'] <=> (int)$b['level']; });
                $pick = $resFields[0];
                if ($this->tryStartBuild($wid, (int)$pick['location'], (int)$pick['type'], $byLoc)) {
                    return;
                }
            }
        }

        // Fallback: upgrade Main Building / Warehouse / Barracks
        if ($canVillage) {
            foreach ([[15, 19, 15], [10, 20, 15], [11, 21, 15], [19, 22, 15]] as $fb) {
                $loc = $this->findOrEmptySlot($byType, $byLoc, $fb[0], $fb[1]);
                if ($loc && (int)($byLoc[$loc]['level'] ?? 0) < $fb[2]) {
                    if ($this->tryStartBuild($wid, $loc, $fb[0], $byLoc)) return;
                }
            }
        }
    }

    private function findOrEmptySlot($byType, $byLoc, $type, $preferredLoc) {
        if (!empty($byType[$type])) {
            return (int)$byType[$type][0]['location'];
        }
        if ($preferredLoc == 32 || $preferredLoc == 33) {
            return $preferredLoc;
        }
        if (isset($byLoc[$preferredLoc]) && (int)$byLoc[$preferredLoc]['type'] === 0) {
            return $preferredLoc;
        }
        for ($l = 20; $l <= 31; $l++) {
            if (isset($byLoc[$l]) && (int)$byLoc[$l]['type'] === 0) {
                return $l;
            }
        }
        return null;
    }

    private function tryStartBuild($wid, $loc, $type, $byLoc) {
        global $engine;
        $curLvl = isset($byLoc[$loc]) ? (int)$byLoc[$loc]['level'] : 0;
        $maxLvl = $engine->building->getMax($wid, $type);
        if ($maxLvl > 0 && $curLvl >= $maxLvl) {
            return false;
        }
        return (bool)$engine->building->StartBuild($loc, $type, $wid, true);
    }

    private function botTrainStep($prefix, $bot, $v, $aggr) {
        global $engine;
        $wid = $v['wid'];
        $tribe = max(1, min(3, (int)$bot['tribe']));

        // Must have Barracks (19)
        $barracksLvl = (int)query("SELECT MAX(`level`) FROM `{$prefix}field` WHERE `wid`=? AND `type`=19", [$wid])->fetchColumn();
        if ($barracksLvl <= 0) {
            return;
        }
        $stableLvl = (int)query("SELECT MAX(`level`) FROM `{$prefix}field` WHERE `wid`=? AND `type`=20", [$wid])->fetchColumn();

        // Check current home troops cap by aggression
        $homeUnits = $this->getHomeUnits($prefix, $wid, $bot['uid']);
        $totalHome = array_sum($homeUnits);
        $armyCap = [0 => 60, 1 => 350, 2 => 600, 3 => 1200, 4 => 2500][$aggr] ?? 500;
        if ($totalHome >= $armyCap) {
            return;
        }

        // Keep resource reserve for building (lower reserve for aggressive bots)
        $reserve = [0 => 1800, 1 => 1000, 2 => 700, 3 => 400, 4 => 200][$aggr] ?? 700;
        $availW = max(0, (float)$v['wood'] - $reserve);
        $availC = max(0, (float)$v['clay'] - $reserve);
        $availI = max(0, (float)$v['iron'] - $reserve);
        $availCr = max(0, (float)$v['crop'] - $reserve);

        if ($availW < 150 || $availC < 150 || $availI < 150) {
            return;
        }

        // Pick tribe-appropriate unit slot based on aggression
        $pool = [];
        if ($tribe == 1) { // Roman
            $pool = ($aggr <= 1) ? [1, 2, 2] : (($aggr == 2) ? [1, 2, 3, 5] : [3, 3, 5, 6]);
        } elseif ($tribe == 2) { // Teuton
            $pool = ($aggr <= 1) ? [2, 2, 5] : (($aggr == 2) ? [1, 2, 3, 5] : [1, 3, 3, 6]);
        } else { // Gaul
            $pool = ($aggr <= 1) ? [1, 1, 5] : (($aggr == 2) ? [1, 2, 4, 5] : [2, 4, 4, 6]);
        }

        // Filter out cavalry slots (4,5,6) if no Stable
        if ($stableLvl <= 0) {
            $pool = array_values(array_filter($pool, function($s) { return $s <= 3; }));
            if (empty($pool)) $pool = [1];
        }

        $slot = $pool[array_rand($pool)];
        $unitId = ($tribe - 1) * 10 + $slot;

        $costW = (int)UnitData::get($unitId, 'wood') ?: 120;
        $costC = (int)UnitData::get($unitId, 'clay') ?: 100;
        $costI = (int)UnitData::get($unitId, 'iron') ?: 120;
        $costCr = (int)UnitData::get($unitId, 'crop') ?: 40;

        $maxAfford = (int)min(
            floor($availW / max(1, $costW)),
            floor($availC / max(1, $costC)),
            floor($availI / max(1, $costI)),
            floor($availCr / max(1, $costCr))
        );

        $batchCap = [0 => 3, 1 => 6, 2 => 10, 3 => 18, 4 => 30][$aggr] ?? 10;
        $trainCount = min($maxAfford, $batchCap);
        if ($trainCount <= 0) {
            return;
        }

        // Deduct resources & add units
        query(
            "UPDATE `{$prefix}village` SET `wood`=`wood`-?, `clay`=`clay`-?, `iron`=`iron`-?, `crop`=`crop`-? WHERE `wid`=?",
            [$trainCount * $costW, $trainCount * $costC, $trainCount * $costI, $trainCount * $costCr, $wid]
        );
        $engine->unit->addUnit($wid, $slot, $trainCount, $bot['uid']);
    }

    private function botCombatStep($prefix, $bot, $v, $aggr, $cfg) {
        global $engine;
        $wid = $v['wid'];

        // Chance per tick scaled by aggression
        $attackChance = [1 => 18, 2 => 32, 3 => 55, 4 => 80][$aggr] ?? 25;
        if (rand(1, 100) > $attackChance) {
            return;
        }

        // Limit simultaneous outgoing movements from this village
        $maxOut = [1 => 1, 2 => 1, 3 => 2, 4 => 3][$aggr] ?? 1;
        $curOut = (int)query("SELECT COUNT(*) FROM `{$prefix}troop_move` WHERE `from`=? AND `owner`=? AND `type` IN (3, 4)", [$wid, $bot['uid']])->fetchColumn();
        if ($curOut >= $maxOut) {
            return;
        }

        $homeUnits = $this->getHomeUnits($prefix, $wid, $bot['uid']);
        $totalHome = array_sum($homeUnits);
        $minArmy = [1 => 45, 2 => 35, 3 => 25, 4 => 15][$aggr] ?? 35;
        if ($totalHome < $minArmy) {
            return;
        }

        // Send fraction of troops, keeping defensive garrison at home
        $sendRatio = [1 => 0.40, 2 => 0.55, 3 => 0.72, 4 => 0.85][$aggr] ?? 0.55;
        $sendUnits = [];
        $sendTotal = 0;
        for ($i = 1; $i <= 11; $i++) {
            $cnt = ($i <= 6) ? (int)floor(($homeUnits[$i] ?? 0) * $sendRatio) : 0;
            $sendUnits[$i] = $cnt;
            $sendTotal += $cnt;
        }
        if ($sendTotal < 10) {
            return;
        }

        // Find a smart target within radius
        $maxRadius = [1 => 18, 2 => 25, 3 => 40, 4 => 60][$aggr] ?? 25;
        $allowPlayers = !empty($cfg['bots_attack_players']) && ($aggr >= 2);
        $target = $this->pickSmartTarget($prefix, $bot, $wid, $sendTotal, $aggr, $maxRadius, $allowPlayers);
        if (!$target) {
            return;
        }

        // Raid (4) for farming/raiding, Normal Attack (3) for high aggression
        $moveType = ($aggr >= 4 && rand(1, 100) <= 55) || ($aggr == 3 && rand(1, 100) <= 30) ? 3 : 4;
        $engine->move->send($wid, $target['wid'], $moveType, '', 0, $sendUnits);
    }

    private function pickSmartTarget($prefix, $bot, $fromWid, $myArmy, $aggr, $maxRadius, $allowPlayers) {
        global $engine;
        $now = time();
        $candidates = [];

        // 1. Nearby Robber Camps (owner = 2) & villages (bots / unprotected players)
        $sql = "SELECT v.wid, v.owner, v.pop, u.is_bot, u.protection, u.vacationState
                FROM `{$prefix}village` v
                JOIN `{$prefix}user` u ON u.uid = v.owner
                WHERE v.owner != ? AND v.wid != ?
                ORDER BY RAND() LIMIT 40";
        $rows = query($sql, [$bot['uid'], $fromWid])->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $row) {
            $owner = (int)$row['owner'];
            $isRobber = ($owner === 2);
            $isNatar = ($owner === 3);
            $isBotTarget = !empty($row['is_bot']);
            $isHuman = (!$isRobber && !$isNatar && !$isBotTarget);

            // Aggression 1 (Defensive): only attack Robbers
            if ($aggr == 1 && !$isRobber) {
                continue;
            }
            // Human player safety checks
            if ($isHuman) {
                if (!$allowPlayers) continue;
                if ((int)$row['protection'] > $now) continue;
                if ((int)$row['vacationState'] > 0) continue;
            }
            // Avoid Natars unless high aggression & strong army
            if ($isNatar && ($aggr < 3 || $myArmy < 120)) {
                continue;
            }

            $dist = $engine->world->getDistance($fromWid, $row['wid']);
            if ($dist > $maxRadius || $dist <= 0) {
                continue;
            }

            // Smart strength check: don't suicide into much stronger targets
            $defArmy = $this->getTotalDefenders($prefix, $row['wid']);
            $maxAllowedDef = ($aggr >= 4) ? ($myArmy * 1.4) : ($myArmy * 0.85);
            if ($defArmy > $maxAllowedDef) {
                continue;
            }

            // Score target: prefer closer targets & robbers
            $score = ($maxRadius - $dist) + ($isRobber ? 25 : 0) + ($isHuman && $aggr >= 3 ? 15 : 0);
            $candidates[] = ['wid' => $row['wid'], 'score' => $score];
        }

        // 2. Also consider nearby Wild Oases if no strong village targets or Defensive/Balanced
        if (empty($candidates) || $aggr <= 2) {
            $xy = $engine->world->id2xy($fromWid);
            $oases = query(
                "SELECT id FROM `{$prefix}world` WHERE `oasistype` > 0 AND ABS(`x` - ?) <= ? AND ABS(`y` - ?) <= ? ORDER BY RAND() LIMIT 10",
                [$xy[0], min(15, $maxRadius), $xy[1], min(15, $maxRadius)]
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($oases as $owid) {
                $defArmy = $this->getTotalDefenders($prefix, $owid);
                if ($defArmy > 0 && $defArmy <= $myArmy * 0.7) {
                    $candidates[] = ['wid' => $owid, 'score' => 12];
                }
            }
        }

        if (empty($candidates)) {
            return null;
        }
        usort($candidates, function($a, $b) { return $b['score'] <=> $a['score']; });
        // Pick among top 3 for natural variety
        $top = array_slice($candidates, 0, min(3, count($candidates)));
        return $top[array_rand($top)];
    }

    private function botExpandStep($prefix, $bot, $capital) {
        global $engine;
        if ((int)$capital['pop'] < 160) {
            return;
        }
        if ((float)$capital['wood'] < 3500 || (float)$capital['clay'] < 3500 || (float)$capital['iron'] < 3500 || (float)$capital['crop'] < 3500) {
            return;
        }
        if (rand(1, 100) > 8) {
            return;
        }

        $xy = $engine->world->id2xy($capital['wid']);
        $tile = query(
            "SELECT w.id FROM `{$prefix}world` w
             LEFT JOIN `{$prefix}village` v ON v.wid = w.id
             WHERE w.fieldtype > 0 AND w.oasistype = 0 AND v.wid IS NULL
               AND ABS(w.x - ?) <= 12 AND ABS(w.y - ?) <= 12
             ORDER BY RAND() LIMIT 1",
            [$xy[0], $xy[1]]
        )->fetchColumn();

        if (!$tile) {
            return;
        }

        query("UPDATE `{$prefix}village` SET `wood`=`wood`-3000, `clay`=`clay`-3000, `iron`=`iron`-3000, `crop`=`crop`-3000 WHERE `wid`=?", [$capital['wid']]);
        $vCount = (int)query("SELECT COUNT(*) FROM `{$prefix}village` WHERE `owner`=?", [$bot['uid']])->fetchColumn();
        $newName = $bot['username'] . ' Köy #' . ($vCount + 1);
        $engine->village->createVillage($bot['uid'], $bot['username'], $tile, $newName, 10);
        query("UPDATE `{$prefix}village` SET `capitel`=0, `wood`=1500, `clay`=1500, `iron`=1500, `crop`=1500, `maxstore`=4000, `maxcrop`=4000 WHERE `wid`=?", [$tile]);
    }

    private function getHomeUnits($prefix, $wid, $owner) {
        $row = query(
            "SELECT un.* FROM `{$prefix}troop_stay` ts JOIN `{$prefix}units` un ON un.id = ts.unit WHERE ts.wid=? AND ts.owner=? LIMIT 1",
            [$wid, $owner]
        )->fetch(PDO::FETCH_ASSOC);
        $out = [];
        for ($i = 1; $i <= 11; $i++) {
            $out[$i] = $row ? (int)$row['u' . $i] : 0;
        }
        return $out;
    }

    private function getTotalDefenders($prefix, $wid) {
        $row = query(
            "SELECT COALESCE(SUM(un.u1+un.u2+un.u3+un.u4+un.u5+un.u6+un.u7+un.u8+un.u9+un.u10+un.u11), 0)
             FROM `{$prefix}troop_stay` ts
             JOIN `{$prefix}units` un ON un.id = ts.unit
             WHERE ts.wid=?",
            [$wid]
        )->fetchColumn();
        return (int)$row;
    }

    // ==================== WORLD NPC AUTO-SPAWNERS ====================

    private function ensureNpcAccount($prefix, $uid, $username, $email, $tribe) {
        $exists = query("SELECT uid FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetchColumn();
        if (!$exists) {
            query(
                "INSERT INTO `{$prefix}user` (`uid`, `username`, `email`, `tribe`, `gold`, `silver`, `plus`, `tutorial`, `lastLogin`, `role`, `is_admin`, `is_bot`, `bot_aggression`)
                 VALUES (?, ?, ?, ?, '0', 0, '0', 100, ?, 'npc', 0, 0, 0)",
                [$uid, $username, $email, $tribe, time()]
            );
        }
    }

    public function maintainRobbers($prefix, $targetCount = 10) {
        global $engine;
        $this->ensureNpcAccount($prefix, 2, 'Haydutlar', 'robber@npc.local', 2);

        // 1. Clean up defeated/empty robber camps (0 troops and low resources)
        $existing = query("SELECT wid, wood, clay, iron, crop FROM `{$prefix}village` WHERE `owner`=2")->fetchAll(PDO::FETCH_ASSOC);
        $activeCount = 0;
        foreach ($existing as $camp) {
            $troops = $this->getTotalDefenders($prefix, $camp['wid']);
            $totalRes = (float)$camp['wood'] + (float)$camp['clay'] + (float)$camp['iron'] + (float)$camp['crop'];
            if ($troops <= 0 && $totalRes < 800) {
                query("DELETE FROM `{$prefix}field` WHERE `wid`=?", [$camp['wid']]);
                query("DELETE FROM `{$prefix}building` WHERE `wid`=?", [$camp['wid']]);
                query("DELETE FROM `{$prefix}troop_stay` WHERE `wid`=?", [$camp['wid']]);
                query("DELETE FROM `{$prefix}village` WHERE `wid`=?", [$camp['wid']]);
            } else {
                $activeCount++;
            }
        }

        // Also clean expired s1_robber rows
        try {
            query("DELETE FROM `{$prefix}robber` WHERE `expire` > 0 AND `expire` < ?", [time()]);
        } catch (Throwable $e) {}

        $toSpawn = max(0, $targetCount - $activeCount);
        if ($toSpawn <= 0) {
            return 0;
        }
        return $this->spawnRobberCamps($prefix, min($toSpawn, 15));
    }

    public function spawnRobberCamps($prefix, $count = 5) {
        global $engine;
        $this->ensureNpcAccount($prefix, 2, 'Haydutlar', 'robber@npc.local', 2);

        // Find active human player villages to spawn near them
        $humanVillages = query(
            "SELECT v.wid, v.owner, u.kingdom FROM `{$prefix}village` v
             JOIN `{$prefix}user` u ON u.uid = v.owner
             WHERE u.is_bot=0 AND v.owner > 10 AND v.wid > 0
             ORDER BY RAND() LIMIT 10"
        )->fetchAll(PDO::FETCH_ASSOC);

        $spawned = 0;
        $campNames = ['Haydut Kampı', 'Haydut Sığınağı', 'Karanlık İni', 'Soyguncu Karargahı', 'Eşkıya Kampı'];

        for ($i = 0; $i < $count; $i++) {
            $tile = null;
            $anchor = !empty($humanVillages) ? $humanVillages[$i % count($humanVillages)] : null;

            if ($anchor) {
                $xy = $engine->world->id2xy($anchor['wid']);
                $tile = query(
                    "SELECT w.id FROM `{$prefix}world` w
                     LEFT JOIN `{$prefix}village` v ON v.wid = w.id
                     WHERE w.fieldtype > 0 AND w.oasistype = 0 AND v.wid IS NULL
                       AND ABS(w.x - ?) BETWEEN 3 AND 16 AND ABS(w.y - ?) BETWEEN 3 AND 16
                     ORDER BY RAND() LIMIT 1",
                    [$xy[0], $xy[1]]
                )->fetchColumn();
            }

            if (!$tile) {
                $tile = query(
                    "SELECT w.id FROM `{$prefix}world` w
                     LEFT JOIN `{$prefix}village` v ON v.wid = w.id
                     WHERE w.fieldtype > 0 AND w.oasistype = 0 AND v.wid IS NULL
                       AND ABS(w.x) <= 45 AND ABS(w.y) <= 45
                     ORDER BY RAND() LIMIT 1"
                )->fetchColumn();
            }
            if (!$tile) continue;

            $robCfg = class_exists('GameRulesConfig') ? (GameRulesConfig::get($prefix)['robber'] ?? []) : [];
            $lootMult = max(0.1, (float)($robCfg['loot_mult'] ?? 1.0));
            $troopMult = max(0.1, (float)($robCfg['troop_mult'] ?? 1.0));
            $treasureMult = max(0.1, (float)($robCfg['treasure_mult'] ?? 1.0));

            $name = $campNames[array_rand($campNames)] . ' #' . rand(10, 99);
            $loot = (int)round(rand(3000, 12000) * $lootMult);
            $engine->village->createVillage(2, 'Haydutlar', $tile, $name, rand(15, 45));
            query(
                "UPDATE `{$prefix}village` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `maxstore`=?, `maxcrop`=?, `capitel`=0 WHERE `wid`=?",
                [$loot, $loot, $loot, $loot, max(25000, $loot + 5000), max(25000, $loot + 5000), $tile]
            );

            // Garrison robber troops (Teuton club/spear/axe)
            $u1 = max(1, (int)round(rand(15, 65) * $troopMult));
            $u2 = max(1, (int)round(rand(10, 40) * $troopMult));
            $u3 = max(0, (int)round(rand(5, 25) * $troopMult));
            $engine->unit->addUnit($tile, 1, $u1, 2);
            $engine->unit->addUnit($tile, 2, $u2, 2);
            $engine->unit->addUnit($tile, 3, $u3, 2);

            // Also record in {$prefix}robber table if anchored to a player
            if ($anchor) {
                try {
                    query(
                        "INSERT INTO `{$prefix}robber` (`owner`, `kingdom`, `wood`, `clay`, `iron`, `crop`, `treasure`, `troop`, `expire`, `wid`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                        [$anchor['owner'], (int)($anchor['kingdom'] ?? 0), $loot, $loot, $loot, $loot, max(1, (int)round(rand(5, 30) * $treasureMult)), "1:{$u1},2:{$u2},3:{$u3}", time() + 86400 * 2, $tile]
                    );
                } catch (Throwable $e) {
                    try {
                        query(
                            "INSERT INTO `{$prefix}robber` (`owner`, `kingdom`, `wood`, `clay`, `iron`, `crop`, `treasure`, `troop`, `expire`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                            [$anchor['owner'], (int)($anchor['kingdom'] ?? 0), $loot, $loot, $loot, $loot, max(1, (int)round(rand(5, 30) * $treasureMult)), "1:{$u1},2:{$u2},3:{$u3}", time() + 86400 * 2]
                        );
                    } catch (Throwable $e2) {}
                }
            }

            $spawned++;
        }
        return $spawned;
    }

    public function respawnOasisAnimals($prefix, $limit = 25) {
        global $engine;
        // Find wild oases with no stationed animals
        $oases = query(
            "SELECT w.id, w.oasistype, w.bonus FROM `{$prefix}world` w
             LEFT JOIN `{$prefix}troop_stay` ts ON ts.wid = w.id
             WHERE w.oasistype > 0 AND ts.id IS NULL
             ORDER BY RAND() LIMIT " . (int)$limit
        )->fetchAll(PDO::FETCH_ASSOC);

        $filled = 0;
        foreach ($oases as $o) {
            $is50 = ($o['bonus'] == '50');
            $mult = $is50 ? 2 : 1;

            // Nature animals: u1=Rat, u2=Spider, u3=Snake, u4=Bat, u5=Boar, u6=Wolf, u7=Bear, u8=Croc, u9=Tiger, u10=Elephant
            $oType = (int)$o['oasistype'];
            if ($oType == 1) { // Wood
                $engine->unit->addUnit($o['id'], 1, rand(8, 20) * $mult, 0);
                $engine->unit->addUnit($o['id'], 5, rand(4, 12) * $mult, 0);
                $engine->unit->addUnit($o['id'], 6, rand(2, 8) * $mult, 0);
            } elseif ($oType == 2) { // Clay
                $engine->unit->addUnit($o['id'], 2, rand(8, 18) * $mult, 0);
                $engine->unit->addUnit($o['id'], 5, rand(4, 10) * $mult, 0);
                $engine->unit->addUnit($o['id'], 7, rand(1, 5) * $mult, 0);
            } elseif ($oType == 3) { // Iron
                $engine->unit->addUnit($o['id'], 1, rand(6, 15) * $mult, 0);
                $engine->unit->addUnit($o['id'], 4, rand(5, 14) * $mult, 0);
                $engine->unit->addUnit($o['id'], 6, rand(3, 8) * $mult, 0);
            } else { // Crop
                $engine->unit->addUnit($o['id'], 3, rand(6, 16) * $mult, 0);
                $engine->unit->addUnit($o['id'], 8, rand(2, 6) * $mult, 0);
                if ($is50) {
                    $engine->unit->addUnit($o['id'], 9, rand(1, 4), 0);
                }
            }
            $filled++;
        }
        return $filled;
    }

    public function maintainNatars($prefix, $targetCount = 5) {
        $this->ensureNpcAccount($prefix, 3, 'Natarlar', 'natar@npc.local', 5);
        $cur = (int)query("SELECT COUNT(*) FROM `{$prefix}village` WHERE `owner`=3")->fetchColumn();
        $toSpawn = max(0, $targetCount - $cur);
        if ($toSpawn <= 0) {
            return 0;
        }
        return $this->spawnNatarVillages($prefix, min($toSpawn, 10));
    }

    public function spawnNatarVillages($prefix, $count = 3) {
        global $engine;
        $this->ensureNpcAccount($prefix, 3, 'Natarlar', 'natar@npc.local', 5);
        $natarNames = ['Natar Kalesi', 'Kadim Natar Şehri', 'Natar Sığınağı', 'Natar Garnizonu', 'Natar Tapınağı'];
        $spawned = 0;

        for ($i = 0; $i < $count; $i++) {
            $tile = query(
                "SELECT w.id FROM `{$prefix}world` w
                 LEFT JOIN `{$prefix}village` v ON v.wid = w.id
                 WHERE w.fieldtype > 0 AND w.oasistype = 0 AND v.wid IS NULL
                   AND ABS(w.x) <= 50 AND ABS(w.y) <= 50
                 ORDER BY RAND() LIMIT 1"
            )->fetchColumn();
            if (!$tile) continue;

            $name = $natarNames[array_rand($natarNames)] . ' #' . rand(10, 99);
            $loot = rand(12000, 35000);
            $engine->village->createVillage(3, 'Natarlar', $tile, $name, rand(80, 180));
            query(
                "UPDATE `{$prefix}village` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `maxstore`=50000, `maxcrop`=50000, `capitel`=0 WHERE `wid`=?",
                [$loot, $loot, $loot, $loot, $tile]
            );
            query("UPDATE `{$prefix}field` SET `level`=? WHERE `wid`=? AND `location`<=18", [rand(5, 8), $tile]);
            query("UPDATE `{$prefix}field` SET `type`=31, `level`=10 WHERE `wid`=? AND `location`=33", [$tile]);

            // Fortified Natar garrison
            $engine->unit->addUnit($tile, 1, rand(80, 200), 3);
            $engine->unit->addUnit($tile, 2, rand(60, 150), 3);
            $engine->unit->addUnit($tile, 3, rand(40, 100), 3);
            $engine->unit->addUnit($tile, 5, rand(20, 60), 3);

            $spawned++;
        }
        return $spawned;
    }

}
