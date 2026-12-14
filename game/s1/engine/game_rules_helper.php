<?php

if (!class_exists('GameRulesConfig')) {
    class GameRulesConfig {
        private static $memCache = [];

        public static function defaults() {
            return [
                'season' => 'none', // 'none', 'winter', 'halloween' (legacy)
                'snowfall' => false,
                'special_world' => 'none', // 'none', 'halloween', 'birthday', 'mayhem', 'dynasty'
                'challenge_enabled' => false,
                'birthday_hair_unlocked' => false,
                'cosmetics_locked_by_default' => false,
                'halloween_boost_bonus_pct' => 25,
                'tier2_days' => 0,  // 0 = auto based on world speed / ww_spawn_days
                'tier3_days' => 0,  // 0 = auto based on world speed / ww_spawn_days
                'force_tier_unlocked' => 1, // 1 = normal, 2 = Tier 2 unlocked, 3 = Tier 3 unlocked
                'adventure' => [
                    'res_weight' => 2,
                    'item_weight' => 3,
                    'nothing_weight' => 1,
                    'xp_mult' => 1.0,
                    'hp_loss_mult' => 1.0,
                    'res_mult' => 1.0,
                ],
                'robber' => [
                    'loot_mult' => 1.0,
                    'treasure_mult' => 1.0,
                    'troop_mult' => 1.0,
                ],
                'cardgame' => [
                    'daily_free_rolls' => 1,
                    'single_gold' => 5,
                    'four_of_five_gold' => 20,
                    'gold_min' => 3,
                    'gold_max' => 10,
                    'silver_min' => 250,
                    'silver_max' => 1000,
                    'item_x2_chance' => 30,
                ],
                'balancing' => [
                    'tribute_percent' => 20,
                    'treasury_transform_time' => 86400,
                    'kingdom_union_enabled' => true,
                    'vacation_days' => 14,
                    'vacation_min_days' => 2,
                    'vacation_activation_time' => 172800,
                    'farmlist_default_limit' => 10,
                    'farmlist_village_limit' => 100,
                    'farmlist_max_lists' => 100,
                    'oasis_bonus_pct' => 25,
                    'ww_min_attack_units' => 50,
                    'loot_limit_enabled' => true,
                    'crop_diet' => false,
                ],
                'live_events' => [],
            ];
        }

        public static function filePath($prefix = 's1_') {
            $safe = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$prefix) ?: 's1_';
            return __DIR__ . '/cache_data/game_rules_' . $safe . '.json';
        }

        public static function get($prefix = 's1_', $forceReload = false) {
            $safe = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$prefix) ?: 's1_';
            $path = self::filePath($safe);
            $mtime = @filemtime($path) ?: 0;
            if (!$forceReload && isset(self::$memCache[$safe]) && self::$memCache[$safe]['mtime'] === $mtime) {
                return self::$memCache[$safe]['data'];
            }
            $defs = self::defaults();
            if (is_file($path)) {
                $raw = @json_decode((string)@file_get_contents($path), true);
                if (is_array($raw)) {
                    $defs = self::mergeRecursive($defs, $raw);
                }
            }
            self::$memCache[$safe] = ['mtime' => $mtime, 'data' => $defs];
            return $defs;
        }

        private static function mergeRecursive(array $base, array $over) {
            foreach ($over as $k => $v) {
                if ($k === 'live_events' && is_array($v)) {
                    $base[$k] = array_values($v);
                } elseif (isset($base[$k]) && is_array($base[$k]) && is_array($v)) {
                    $base[$k] = self::mergeRecursive($base[$k], $v);
                } else {
                    $base[$k] = $v;
                }
            }
            return $base;
        }

        public static function save($prefix, array $data) {
            $safe = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$prefix) ?: 's1_';
            $path = self::filePath($safe);
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
            $merged = self::mergeRecursive(self::defaults(), $data);
            $ok = (@file_put_contents($path, json_encode($merged, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false);
            @clearstatcache(true, $path);
            unset(self::$memCache[$safe]);
            return $ok;
        }

        public static function getActiveMultipliers($prefix = 's1_', $now = null) {
            if ($now === null) $now = time();
            $cfg = self::get($prefix);
            $res = [
                'prod_mult' => 1.0,
                'cp_mult' => 1.0,
                'train_speed_mult' => 1.0,
                'build_speed_mult' => 1.0,
                'adv_xp_mult' => (float)($cfg['adventure']['xp_mult'] ?? 1.0),
                'extra_daily_cards' => 0,
                'active_events' => [],
            ];
            if (!empty($cfg['live_events']) && is_array($cfg['live_events'])) {
                foreach ($cfg['live_events'] as $ev) {
                    if (empty($ev['enabled'])) continue;
                    $start = (int)($ev['start_at'] ?? 0);
                    $end = (int)($ev['end_at'] ?? 0);
                    if ($start > 0 && $now < $start) continue;
                    if ($end > 0 && $now > $end) continue;
                    $res['prod_mult'] *= max(0.1, (float)($ev['prod_mult'] ?? 1.0));
                    $res['cp_mult'] *= max(0.1, (float)($ev['cp_mult'] ?? 1.0));
                    $res['train_speed_mult'] *= max(0.1, (float)($ev['train_speed_mult'] ?? 1.0));
                    $res['build_speed_mult'] *= max(0.1, (float)($ev['build_speed_mult'] ?? 1.0));
                    $res['adv_xp_mult'] *= max(0.1, (float)($ev['adv_xp_mult'] ?? 1.0));
                    $res['extra_daily_cards'] += max(0, (int)($ev['extra_daily_cards'] ?? 0));
                    $res['active_events'][] = $ev['title'] ?? 'Etkinlik';
                }
            }
            return $res;
        }
    }
}
