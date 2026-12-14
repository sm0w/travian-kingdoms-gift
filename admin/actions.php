<?php
include_once __DIR__ . '/engine/engine.php';
require_once dirname(__DIR__) . '/cdn/lang_helper.php';
require_once dirname(__DIR__) . '/game/s1/engine/game_rules_helper.php';

$sid = isset($_REQUEST['sid']) ? (int)$_REQUEST['sid'] : 1;
$s = $engine->database->getServer($sid);
if (!$s) {
    $servers = $engine->database->listServer();
    if (!empty($servers)) {
        $s = $servers[0];
        $sid = (int)$s['sid'];
    }
}
$engine->server = (object) $s;
$prefix = $engine->server->prefix;

$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';
$tab = isset($_REQUEST['tab']) ? $_REQUEST['tab'] : '';
$inGame = isset($_REQUEST['in_game']) && $_REQUEST['in_game'] == 1;
$adminLang = $_REQUEST['admin_lang'] ?? $_COOKIE['admin_lang'] ?? 'tr';
$redirect = "index.php?sid=" . $sid . ($tab ? "&tab=" . $tab : "") . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");

function flashMsg($type, $text) {
    $_SESSION['flash_msg'] = ['type' => $type, 'text' => $text];
}

function formatAdminRemain($seconds) {
    $seconds = max(0, (int)$seconds);
    $d = intdiv($seconds, 86400);
    $h = intdiv($seconds % 86400, 3600);
    $m = intdiv($seconds % 3600, 60);
    $parts = [];
    if ($d > 0) $parts[] = "{$d} gün";
    if ($h > 0) $parts[] = "{$h} saat";
    if ($d === 0 && $m > 0) $parts[] = "{$m} dk";
    return !empty($parts) ? implode(' ', $parts) : '1 dk altı';
}

function adminSyncPlayerState($prefix, $uid) {
    $uid = (int)$uid;
    if ($uid <= 0) return;
    $p = query("SELECT * FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
    if (!$p) return;

    $now = time();
    $protTs = (int)($p['protection'] ?? 0);
    $hasProt = ($protTs > $now);

    // Sync beginner protection timed notification (type=73)
    try {
        if ($hasProt) {
            $existing = query("SELECT `id` FROM `{$prefix}notification` WHERE `player`=? AND `type`=73 LIMIT 1", [$uid])->fetchColumn();
            if ($existing) {
                query("UPDATE `{$prefix}notification` SET `expire`=?, `icon`='feature_beginnersProtection_medium_flat_black' WHERE `id`=?", [$protTs, $existing]);
            } else {
                query("INSERT INTO `{$prefix}notification` (`player`, `type`, `itemId`, `icon`, `count`, `expire`) VALUES (?, 73, '', 'feature_beginnersProtection_medium_flat_black', 1, ?)", [$uid, $protTs]);
            }
        } else {
            query("DELETE FROM `{$prefix}notification` WHERE `player`=? AND `type`=73", [$uid]);
        }
    } catch (Throwable $e) {}

    // Build real-time cache push for online player
    try {
        $timedNotifs = [];
        $nRows = query("SELECT * FROM `{$prefix}notification` WHERE `player`=? AND `type`>=70 AND `type`<=99", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($nRows as $nr) {
            $timedNotifs[] = [
                "name" => "Notifications:" . $nr['id'],
                "data" => [
                    "id" => (int)$nr['id'],
                    "itemId" => (string)($nr['itemId'] ?? ''),
                    "type" => (int)$nr['type'],
                    "pId" => $uid,
                    "count" => (int)($nr['count'] ?? 1),
                    "icon" => !empty($nr['icon']) ? $nr['icon'] : 'feature_beginnersProtection_medium_flat_black',
                    "expireTime" => (int)($nr['expire'] ?? 0),
                    "time" => $now - 5,
                    "payload" => ["tooltipData" => ""],
                ],
            ];
        }

        $cachePayload = [
            [
                "name" => "Player:" . $uid,
                "data" => [
                    "playerId" => (string)$uid,
                    "hasNoobProtection" => $hasProt,
                    "gold" => (int)($p['gold'] ?? 0),
                    "silver" => (int)($p['silver'] ?? 0),
                    "plusAccountTime" => (int)($p['plus'] ?? 0),
                    "productionBonusTime" => (int)($p['resBonus'] ?? 0),
                    "cropProductionBonusTime" => (int)($p['cropBonus'] ?? 0),
                    "vacationState" => (int)($p['vacationState'] ?? 0),
                    "vacationStateStart" => (int)($p['vacationStateStart'] ?? 0),
                    "vacationStateEnd" => (int)($p['vacationStateEnd'] ?? 0),
                    "deletionTime" => (string)($p['deletionTime'] ?? '0'),
                ],
            ],
            [
                "name" => "Collection:Notifications:timed",
                "data" => [
                    "operation" => 1,
                    "cache" => $timedNotifs,
                ],
            ],
        ];

        $vRows = query("SELECT `wid` FROM `{$prefix}village` WHERE `owner`=?", [$uid])->fetchAll(PDO::FETCH_COLUMN);
        foreach ($vRows as $vwid) {
            $cachePayload[] = [
                "name" => "Village:" . $vwid,
                "data" => [
                    "villageId" => (string)$vwid,
                    "protectionGranted" => $hasProt ? '1' : '0',
                ],
            ];
        }

        $msg = [
            "cache" => $cachePayload,
            "response" => [],
            "serial" => $now,
            "serialNo" => $now,
            "ts" => round(microtime(true) * 1000),
        ];
        query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$uid, json_encode($msg)]);
    } catch (Throwable $e) {}
}

function getBestPosition($prefix, $sector = 0, $density = 'random') {
    $sector = (int)$sector;
    if ($sector < 1 || $sector > 4) {
        $sector = rand(1, 4);
    }

    $conditions = [
        "`fieldtype` = '4446'",
        "`id` NOT IN (SELECT `wid` FROM `{$prefix}village`)"
    ];

    switch ($sector) {
        case 1: $conditions[] = "(`x` < 0 AND `y` > 0)"; break;
        case 2: $conditions[] = "(`x` > 0 AND `y` > 0)"; break;
        case 3: $conditions[] = "(`x` > 0 AND `y` < 0)"; break;
        case 4: $conditions[] = "(`x` < 0 AND `y` < 0)"; break;
    }

    if ($density === 'sparse') {
        $conditions[] = "(ABS(`x`) > 20 OR ABS(`y`) > 20)";
    } elseif ($density === 'dense') {
        $conditions[] = "(ABS(`x`) <= 25 AND ABS(`y`) <= 25)";
    }

    $whereSql = implode(' AND ', $conditions);
    $q = "SELECT `id` FROM `{$prefix}world` WHERE {$whereSql} ORDER BY RAND() LIMIT 1";
    $w = query($q)->fetch(PDO::FETCH_ASSOC);
    if ($w && !empty($w['id'])) {
        return (int)$w['id'];
    }

    // Fallback without density filter
    $condFallback = [
        "`fieldtype` = '4446'",
        "`id` NOT IN (SELECT `wid` FROM `{$prefix}village`)"
    ];
    switch ($sector) {
        case 1: $condFallback[] = "(`x` < 0 AND `y` > 0)"; break;
        case 2: $condFallback[] = "(`x` > 0 AND `y` > 0)"; break;
        case 3: $condFallback[] = "(`x` > 0 AND `y` < 0)"; break;
        case 4: $condFallback[] = "(`x` < 0 AND `y` < 0)"; break;
    }
    $whereFallback = implode(' AND ', $condFallback);
    $wFallback = query("SELECT `id` FROM `{$prefix}world` WHERE {$whereFallback} ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($wFallback && !empty($wFallback['id'])) {
        return (int)$wFallback['id'];
    }

    $fallback = query("SELECT `id` FROM `{$prefix}world` WHERE `fieldtype` = '4446' AND `id` NOT IN (SELECT `wid` FROM `{$prefix}village`) ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    return $fallback ? (int)$fallback['id'] : 537182207;
}

function createVillageComplete($prefix, $uid, $username, $wid, $vname, $pop = 2) {
    // Insert village
    query("INSERT INTO `{$prefix}village` (`wid`, `owner`, `vname`, `pop`, `wood`, `clay`, `iron`, `crop`, `maxstore`, `maxcrop`, `cp`, `celebrationType`, `celebrationEnd`) VALUES (?, ?, ?, ?, 1000, 1000, 1000, 1000, 1600, 1600, 1, 0, 0)", [
        $wid, $uid, $vname, $pop
    ]);

    // Insert 18 resource fields (standard 4446 layout)
    $resLayout = [
        1 => 1, 2 => 4, 3 => 1, 4 => 3, 5 => 2, 6 => 2,
        7 => 3, 8 => 4, 9 => 4, 10 => 3, 11 => 3, 12 => 4,
        13 => 4, 14 => 1, 15 => 4, 16 => 2, 17 => 1, 18 => 2
    ];
    for ($loc = 1; $loc <= 18; $loc++) {
        $type = $resLayout[$loc] ?? 1;
        query("REPLACE INTO `{$prefix}field` (`wid`, `location`, `type`, `level`, `rubble`) VALUES (?, ?, ?, 0, 0)", [
            $wid, $loc, $type
        ]);
    }

    // Insert empty interior fields (19 to 40)
    for ($loc = 19; $loc <= 40; $loc++) {
        query("REPLACE INTO `{$prefix}field` (`wid`, `location`, `type`, `level`, `rubble`) VALUES (?, ?, 0, 0, 0)", [
            $wid, $loc
        ]);
    }
    // Main building at location 19
    query("UPDATE `{$prefix}field` SET `type`=15, `level`=1 WHERE `wid`=? AND `location`=19", [$wid]);

    // Initialize units
    query("REPLACE INTO `{$prefix}units` (`wid`, `u1`, `u2`, `u3`, `u4`, `u5`, `u6`, `u7`, `u8`, `u9`, `u10`) VALUES (?, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0)", [$wid]);

    return $wid;
}

// If accessed directly without an action, redirect immediately to index.php
if (empty($action)) {
    header("Location: index.php?sid=" . $sid);
    exit;
}

try {
    switch ($action) {
        case 'save_settings':
            tk_ensure_server_country_columns($engine->sql);
            $speed_world = (int)$_POST['speed_world'];
            $speed_unit = (int)$_POST['speed_unit'];
            $multiple_storage = (int)$_POST['multiple_storage'];
            $multiple_hero_item = (int)$_POST['multiple_hero_item'];
            $multiple_hero_resource = (int)$_POST['multiple_hero_resource'];
            $multiple_hero_speed = (int)$_POST['multiple_hero_speed'];
            $multiple_hero_power = (int)$_POST['multiple_hero_power'];
            $plus_time = (string)$_POST['plus_time'];
            $allow_signup = isset($_POST['allow_signup']) ? 1 : 0;
            $protection = isset($_POST['protection_hours']) ? max(0, (int)$_POST['protection_hours']) * 3600 : (int)($srv['protection'] ?? 259200);
            $country = isset($_POST['country']) ? tk_normalize_server_country($_POST['country'], ($srv['country'] ?? 'en')) : ($srv['country'] ?? 'en');
            $region = isset($_POST['region']) && trim((string)$_POST['region']) !== '' ? preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string)$_POST['region'])) : tk_default_region_for_country($country);

            query("UPDATE `global_server_data` SET 
                `country`=?, `region`=?, `speed_world`=?, `speed_unit`=?, `multiple_storage`=?, 
                `multiple_hero_item`=?, `multiple_hero_resource`=?, `multiple_hero_speed`=?, `multiple_hero_power`=?, 
                `plus_time`=?, `allow_signup`=?, `protection`=? WHERE `sid`=?", [
                $country, $region, $speed_world, $speed_unit, $multiple_storage,
                $multiple_hero_item, $multiple_hero_resource, $multiple_hero_speed, $multiple_hero_power,
                $plus_time, $allow_signup, $protection, $sid
            ]);
            flashMsg('success', 'Sunucu ayarları ve hızları başarıyla güncellendi.');
            break;

        case 'save_header_links':
            $settingsFile = dirname(__FILE__) . '/../site_settings.json';
            $settings = file_exists($settingsFile) ? (json_decode(file_get_contents($settingsFile), true) ?: []) : [];
            if (isset($_POST['help_center_url'])) {
                $settings['help_center_url'] = trim($_POST['help_center_url']);
            }
            if (isset($_POST['social_discord'])) {
                $settings['social_discord'] = trim($_POST['social_discord']);
            }
            file_put_contents($settingsFile, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            flashMsg('success', 'Oyun içi Header Yardım Merkezi ve Discord bağlantıları başarıyla güncellendi.');
            $redirect = "index.php?sid={$sid}&tab=settings" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_branding':
            $brandingFile = dirname(__FILE__) . '/../branding.json';
            $customDir = dirname(__FILE__) . '/../cdn/custom';
            if (!is_dir($customDir)) {
                @mkdir($customDir, 0777, true);
            }

            // Load existing branding
            $curBranding = [
                'loading_logo' => '',
                'loading_bg' => '',
                'loading_bg_color' => '#9CA55B',
                'loading_highlight' => '1',
                'game_logo' => '',
                'lobby_logo' => '',
            ];
            if (file_exists($brandingFile)) {
                $bData = json_decode(file_get_contents($brandingFile), true);
                if (is_array($bData)) {
                    $curBranding = array_merge($curBranding, $bData);
                }
            }

            // 1. Reset all if requested
            if (isset($_POST['reset_all'])) {
                $curBranding = [
                    'loading_logo' => '',
                    'loading_bg' => '',
                    'loading_bg_color' => '#9CA55B',
                    'loading_highlight' => '1',
                    'game_logo' => '',
                    'lobby_logo' => '',
                ];
                $defLogoBackup = dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/logo/logo_default_backup.png';
                $defLogoTarget = dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/logo/logo.png';
                if (file_exists($defLogoBackup)) {
                    @copy($defLogoBackup, $defLogoTarget);
                }
                $defLoadingBackup = dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/loadingScreen/loading_screen_logo_default_backup.png';
                $defLoadingTarget = dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/loadingScreen/loading_screen_logo.png';
                if (file_exists($defLoadingBackup)) {
                    @copy($defLoadingBackup, $defLoadingTarget);
                }

                @file_put_contents($brandingFile, json_encode($curBranding, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
                query("DELETE FROM `global_branding`");
                flashMsg('success', 'Tüm logo ve loading görseli ayarları varsayılana sıfırlandı.');
                $redirect = "index.php?sid={$sid}&tab=branding" . ($inGame ? "&in_game=1" : "");
                break;
            }

            // 2. Individual Resets
            if (isset($_POST['reset_loading_logo'])) {
                $curBranding['loading_logo'] = '';
                $defLoadingBackup = dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/loadingScreen/loading_screen_logo_default_backup.png';
                $defLoadingTarget = dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/loadingScreen/loading_screen_logo.png';
                if (file_exists($defLoadingBackup)) {
                    @copy($defLoadingBackup, $defLoadingTarget);
                }
            }
            if (isset($_POST['reset_loading_bg'])) {
                $curBranding['loading_bg'] = '';
            }
            if (isset($_POST['reset_game_logo'])) {
                $curBranding['game_logo'] = '';
                $defLogoBackup = dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/logo/logo_default_backup.png';
                $defLogoTarget = dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/logo/logo.png';
                if (file_exists($defLogoBackup)) {
                    @copy($defLogoBackup, $defLogoTarget);
                }
            }

            $allowedExts = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg'];

            // 3. Handle Loading Logo Upload
            if (!empty($_FILES['loading_logo_file']['name']) && $_FILES['loading_logo_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['loading_logo_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts)) {
                    $newFilename = 'loading_logo_' . time() . '.' . $ext;
                    $destPath = $customDir . '/' . $newFilename;
                    if (move_uploaded_file($_FILES['loading_logo_file']['tmp_name'], $destPath)) {
                        $curBranding['loading_logo'] = 'http://cdn.localtest.me/custom/' . $newFilename;
                        if ($ext === 'png') {
                            @copy($destPath, dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/loadingScreen/loading_screen_logo.png');
                        }
                    }
                } else {
                    throw new Exception("Loading logosu için geçersiz dosya formatı. (Desteklenen: PNG, JPG, WEBP, SVG, GIF)");
                }
            } elseif (isset($_POST['loading_logo_url']) && !isset($_POST['reset_loading_logo'])) {
                $curBranding['loading_logo'] = trim($_POST['loading_logo_url']);
            }

            // 4. Handle Loading Background Visual Upload
            if (!empty($_FILES['loading_bg_file']['name']) && $_FILES['loading_bg_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['loading_bg_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts)) {
                    $newFilename = 'loading_bg_' . time() . '.' . $ext;
                    $destPath = $customDir . '/' . $newFilename;
                    if (move_uploaded_file($_FILES['loading_bg_file']['tmp_name'], $destPath)) {
                        $curBranding['loading_bg'] = 'http://cdn.localtest.me/custom/' . $newFilename;
                    }
                } else {
                    throw new Exception("Loading arka plan görseli için geçersiz dosya formatı. (Desteklenen: PNG, JPG, WEBP)");
                }
            } elseif (isset($_POST['loading_bg_url']) && !isset($_POST['reset_loading_bg'])) {
                $curBranding['loading_bg'] = trim($_POST['loading_bg_url']);
            }

            // 5. Handle Game / Header Logo Upload
            if (!empty($_FILES['game_logo_file']['name']) && $_FILES['game_logo_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['game_logo_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts)) {
                    $newFilename = 'game_logo_' . time() . '.' . $ext;
                    $destPath = $customDir . '/' . $newFilename;
                    if (move_uploaded_file($_FILES['game_logo_file']['tmp_name'], $destPath)) {
                        $curBranding['game_logo'] = 'http://cdn.localtest.me/custom/' . $newFilename;
                        if ($ext === 'png') {
                            @copy($destPath, dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/logo/logo.png');
                        }
                    }
                } else {
                    throw new Exception("Oyun logosu için geçersiz dosya formatı.");
                }
            } elseif (isset($_POST['game_logo_url']) && !isset($_POST['reset_game_logo'])) {
                $curBranding['game_logo'] = trim($_POST['game_logo_url']);
            }

            // Sync logos if checked
            if (!empty($_POST['sync_logos']) && !empty($curBranding['loading_logo'])) {
                $curBranding['game_logo'] = $curBranding['loading_logo'];
            }

            // 6. Colors and effects
            if (!empty($_POST['loading_bg_color'])) {
                $curBranding['loading_bg_color'] = trim($_POST['loading_bg_color']);
            }
            if (isset($_POST['loading_highlight'])) {
                $curBranding['loading_highlight'] = trim($_POST['loading_highlight']);
            }

            // Save to JSON
            @file_put_contents($brandingFile, json_encode($curBranding, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            // Save to DB
            foreach ($curBranding as $bKey => $bVal) {
                query("INSERT INTO `global_branding` (`setting_key`, `setting_value`) VALUES (?, ?) 
                       ON DUPLICATE KEY UPDATE `setting_value`=VALUES(`setting_value`)", [$bKey, $bVal]);
            }

            flashMsg('success', 'Logo ve Loading ekranı görsel ayarları başarıyla kaydedildi!');
            $redirect = "index.php?sid={$sid}&tab=branding" . ($inGame ? "&in_game=1" : "");
            break;

        case 'save_portal_settings':
            $settingsFile = dirname(__FILE__) . '/../site_settings.json';
            $brandingFile = dirname(__FILE__) . '/../branding.json';
            $customDir = dirname(__FILE__) . '/../cdn/custom';
            if (!is_dir($customDir)) {
                @mkdir($customDir, 0777, true);
            }

            // Load existing site settings
            $settings = [];
            if (file_exists($settingsFile)) {
                $settings = json_decode(file_get_contents($settingsFile), true) ?: [];
            }

            $allowedExts = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'ico'];

            // 1. Resets
            if (isset($_POST['reset_homepage_logo'])) {
                $settings['homepage_logo'] = '';
            }
            if (isset($_POST['reset_lobby_logo'])) {
                $settings['lobby_logo'] = '';
            }
            if (isset($_POST['reset_game_logo'])) {
                $settings['game_logo'] = '';
            }
            if (isset($_POST['reset_loading_logo'])) {
                $settings['loading_logo'] = '';
            }
            if (isset($_POST['reset_favicon'])) {
                $settings['favicon'] = '/favicon.ico';
            }

            // 2. File Uploads & URLs
            if (!empty($_FILES['homepage_logo_file']['name']) && $_FILES['homepage_logo_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['homepage_logo_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts)) {
                    $newFilename = 'homepage_logo_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['homepage_logo_file']['tmp_name'], $customDir . '/' . $newFilename)) {
                        $settings['homepage_logo'] = 'http://cdn.localtest.me/custom/' . $newFilename;
                    }
                }
            } elseif (isset($_POST['homepage_logo_url']) && !isset($_POST['reset_homepage_logo'])) {
                $settings['homepage_logo'] = trim($_POST['homepage_logo_url']);
            }

            if (!empty($_FILES['lobby_logo_file']['name']) && $_FILES['lobby_logo_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['lobby_logo_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts)) {
                    $newFilename = 'lobby_logo_' . time() . '.' . $ext;
                    if (move_uploaded_file($_FILES['lobby_logo_file']['tmp_name'], $customDir . '/' . $newFilename)) {
                        $settings['lobby_logo'] = 'http://cdn.localtest.me/custom/' . $newFilename;
                    }
                }
            } elseif (isset($_POST['lobby_logo_url']) && !isset($_POST['reset_lobby_logo'])) {
                $settings['lobby_logo'] = trim($_POST['lobby_logo_url']);
            }

            if (!empty($_FILES['game_logo_file']['name']) && $_FILES['game_logo_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['game_logo_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts)) {
                    $newFilename = 'game_logo_' . time() . '.' . $ext;
                    $destPath = $customDir . '/' . $newFilename;
                    if (move_uploaded_file($_FILES['game_logo_file']['tmp_name'], $destPath)) {
                        $settings['game_logo'] = 'http://cdn.localtest.me/custom/' . $newFilename;
                        if ($ext === 'png') {
                            @copy($destPath, dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/logo/logo.png');
                        }
                    }
                }
            } elseif (isset($_POST['game_logo_url']) && !isset($_POST['reset_game_logo'])) {
                $settings['game_logo'] = trim($_POST['game_logo_url']);
            }

            if (!empty($_FILES['loading_logo_file']['name']) && $_FILES['loading_logo_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['loading_logo_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts)) {
                    $newFilename = 'loading_logo_' . time() . '.' . $ext;
                    $destPath = $customDir . '/' . $newFilename;
                    if (move_uploaded_file($_FILES['loading_logo_file']['tmp_name'], $destPath)) {
                        $settings['loading_logo'] = 'http://cdn.localtest.me/custom/' . $newFilename;
                        if ($ext === 'png') {
                            @copy($destPath, dirname(__FILE__) . '/../cdn/0.66/layout/images/illustration/loadingScreen/loading_screen_logo.png');
                        }
                    }
                }
            } elseif (isset($_POST['loading_logo_url']) && !isset($_POST['reset_loading_logo'])) {
                $settings['loading_logo'] = trim($_POST['loading_logo_url']);
            }

            if (!empty($_FILES['favicon_file']['name']) && $_FILES['favicon_file']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['favicon_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, $allowedExts)) {
                    $newFilename = 'favicon_' . time() . '.' . $ext;
                    $destPath = $customDir . '/' . $newFilename;
                    if (move_uploaded_file($_FILES['favicon_file']['tmp_name'], $destPath)) {
                        $settings['favicon'] = 'http://cdn.localtest.me/custom/' . $newFilename;
                    }
                }
            } elseif (isset($_POST['favicon_url']) && !isset($_POST['reset_favicon'])) {
                $settings['favicon'] = trim($_POST['favicon_url']);
            }

            // 3. Site Meta & Slogan
            if (isset($_POST['site_title'])) $settings['site_title'] = trim($_POST['site_title']);
            if (isset($_POST['site_description'])) $settings['site_description'] = trim($_POST['site_description']);
            if (isset($_POST['site_keywords'])) $settings['site_keywords'] = trim($_POST['site_keywords']);
            if (isset($_POST['hero_caption'])) $settings['hero_caption'] = trim($_POST['hero_caption']);
            if (isset($_POST['hero_title'])) $settings['hero_title'] = trim($_POST['hero_title']);
            if (isset($_POST['hero_subtitle'])) $settings['hero_subtitle'] = trim($_POST['hero_subtitle']);

            // 4. Support & Community Links
            if (isset($_POST['help_center_url'])) $settings['help_center_url'] = trim($_POST['help_center_url']);
            if (isset($_POST['forum_url'])) $settings['forum_url'] = trim($_POST['forum_url']);
            if (isset($_POST['wiki_url'])) $settings['wiki_url'] = trim($_POST['wiki_url']);
            if (isset($_POST['social_blog'])) $settings['social_blog'] = trim($_POST['social_blog']);
            if (isset($_POST['social_facebook'])) $settings['social_facebook'] = trim($_POST['social_facebook']);
            if (isset($_POST['social_youtube'])) $settings['social_youtube'] = trim($_POST['social_youtube']);
            if (isset($_POST['social_twitter'])) $settings['social_twitter'] = trim($_POST['social_twitter']);
            if (isset($_POST['social_discord'])) $settings['social_discord'] = trim($_POST['social_discord']);
            if (isset($_POST['social_instagram'])) $settings['social_instagram'] = trim($_POST['social_instagram']);

            // 5. Also From Travian
            if (isset($_POST['also_title'])) $settings['also_title'] = trim($_POST['also_title']);
            if (isset($_POST['also_names']) && is_array($_POST['also_names'])) {
                $items = [];
                foreach ($_POST['also_names'] as $idx => $name) {
                    $name = trim($name);
                    if ($name === '') continue;
                    $items[] = [
                        'id' => $_POST['also_ids'][$idx] ?? ('item_' . $idx),
                        'name' => $name,
                        'url' => trim($_POST['also_urls'][$idx] ?? ''),
                        'icon' => trim($_POST['also_icons'][$idx] ?? 'tkIcon-travianLegends')
                    ];
                }
                $settings['also_items'] = $items;
            }

            // 6. Legal Pages
            $legalPages = ['imprint', 'rules', 'terms', 'privacy'];
            foreach ($legalPages as $lp) {
                if (!isset($settings['legal_pages'][$lp])) {
                    $settings['legal_pages'][$lp] = [];
                }
                if (isset($_POST["legal_{$lp}_title"])) {
                    $settings['legal_pages'][$lp]['title'] = trim($_POST["legal_{$lp}_title"]);
                }
                if (isset($_POST["legal_{$lp}_mode"])) {
                    $settings['legal_pages'][$lp]['mode'] = trim($_POST["legal_{$lp}_mode"]);
                }
                if (isset($_POST["legal_{$lp}_url"])) {
                    $settings['legal_pages'][$lp]['url'] = trim($_POST["legal_{$lp}_url"]);
                }
                if (isset($_POST["legal_{$lp}_content"])) {
                    $settings['legal_pages'][$lp]['content'] = trim($_POST["legal_{$lp}_content"]);
                }
            }

            // 7. Post-Registration Account Terms Modal (mellon-dialog c-account-terms)
            if (isset($_POST['account_terms_present'])) {
                $settings['account_terms_enabled'] = !empty($_POST['account_terms_enabled']) ? 1 : 0;
            }
            if (isset($_POST['account_terms_title'])) {
                $settings['account_terms_title'] = trim($_POST['account_terms_title']);
            }
            if (isset($_POST['account_terms_content'])) {
                $settings['account_terms_content'] = trim($_POST['account_terms_content']);
            }
            if (isset($_POST['account_terms_cancel_text'])) {
                $settings['account_terms_cancel_text'] = trim($_POST['account_terms_cancel_text']);
            }
            if (isset($_POST['account_terms_accept_text'])) {
                $settings['account_terms_accept_text'] = trim($_POST['account_terms_accept_text']);
            }

            // 8. Registration Legal Modals (Terms & Privacy)
            if (isset($_POST['register_terms_title'])) {
                $settings['register_terms_title'] = trim($_POST['register_terms_title']);
            }
            if (isset($_POST['register_terms_content'])) {
                $settings['register_terms_content'] = trim($_POST['register_terms_content']);
            }
            if (isset($_POST['register_privacy_title'])) {
                $settings['register_privacy_title'] = trim($_POST['register_privacy_title']);
            }
            if (isset($_POST['register_privacy_content'])) {
                $settings['register_privacy_content'] = trim($_POST['register_privacy_content']);
            }

            // 9. Social Media OAuth Providers (Google, Facebook, Instagram, GitHub, Apple)
            if (isset($_POST['social_oauth_present'])) {
                $oauthProviders = ['google', 'facebook', 'instagram', 'github', 'apple'];
                if (!isset($settings['social_oauth']) || !is_array($settings['social_oauth'])) {
                    $settings['social_oauth'] = [];
                }
                foreach ($oauthProviders as $op) {
                    $settings['social_oauth'][$op] = [
                        'enabled' => !empty($_POST["oauth_{$op}_enabled"]) ? 1 : 0,
                        'client_id' => trim($_POST["oauth_{$op}_client_id"] ?? ''),
                        'client_secret' => trim($_POST["oauth_{$op}_client_secret"] ?? ''),
                    ];
                }
            }

            // Save settings file
            @file_put_contents($settingsFile, json_encode($settings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            // Sync with branding.json
            if (file_exists($brandingFile)) {
                $bData = json_decode(file_get_contents($brandingFile), true) ?: [];
            } else {
                $bData = [];
            }
            if (isset($settings['loading_logo'])) $bData['loading_logo'] = $settings['loading_logo'];
            if (isset($settings['game_logo'])) $bData['game_logo'] = $settings['game_logo'];
            if (isset($settings['lobby_logo'])) $bData['lobby_logo'] = $settings['lobby_logo'];
            if (isset($settings['site_title'])) $bData['site_title'] = $settings['site_title'];
            @file_put_contents($brandingFile, json_encode($bData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            flashMsg('success', 'Portal ve site ayarları başarıyla kaydedildi!');
            $redirect = "index.php?sid={$sid}&tab=portal" . ($inGame ? "&in_game=1" : "");
            break;

        case 'save_language':
            $langCode = strtolower(trim($_POST['lang_code'] ?? ''));
            $langName = trim($_POST['lang_name'] ?? '');
            $isDefault = !empty($_POST['set_default']);
            $isEnabled = isset($_POST['is_enabled']) ? (int)$_POST['is_enabled'] : 1;

            if (!preg_match('/^[a-z]{2,5}$/', $langCode)) {
                throw new Exception("Geçersiz dil kodu! Sadece 2-5 küçük harf olmalıdır (örn: tr, en, de).");
            }
            if (empty($langName)) {
                $langName = strtoupper($langCode);
            }

            $langDir120 = dirname(__FILE__) . '/../cdn/0.120.30/lang';
            $langDir066 = dirname(__FILE__) . '/../cdn/0.66/lang';
            $langDir048 = dirname(__FILE__) . '/../cdn/0.48/lang';
            if (!is_dir($langDir120)) @mkdir($langDir120, 0777, true);
            if (!is_dir($langDir066)) @mkdir($langDir066, 0777, true);
            if (!is_dir($langDir048)) @mkdir($langDir048, 0777, true);

            $mainSaved = false;
            $mainBytes = 0;
            $questsSaved = false;
            $questsBytes = 0;

            // 1. Ana Dil Dosyası İşleme (Upload veya URL)
            $mainContent = '';
            if (!empty($_FILES['main_file']['name']) && $_FILES['main_file']['error'] === UPLOAD_ERR_OK) {
                $mainContent = file_get_contents($_FILES['main_file']['tmp_name']);
            } elseif (!empty($_POST['main_file_url'])) {
                $mUrl = trim($_POST['main_file_url']);
                $ctx = stream_context_create(['http' => ['timeout' => 20, 'header' => "User-Agent: Mozilla/5.0\r\n"]]);
                $mainContent = @file_get_contents($mUrl, false, $ctx);
                if ($mainContent === false) {
                    throw new Exception("Ana dil dosyası belirtilen URL'den indirilemedi: " . htmlspecialchars($mUrl));
                }
            }

            if (!empty($mainContent)) {
                if (!mb_check_encoding($mainContent, 'UTF-8')) {
                    $mainContent = mb_convert_encoding($mainContent, 'UTF-8', 'ISO-8859-9, WINDOWS-1254, ISO-8859-1, UTF-8');
                }
                $mainContent = preg_replace('/^\xEF\xBB\xBF/', '', $mainContent);
                $mainContent = str_replace('var b=c.defineLocale(', 'if(!c||typeof c.defineLocale!=="function")return null;var b=c.defineLocale(', $mainContent);
                file_put_contents($langDir120 . '/' . $langCode . '.js', $mainContent);
                file_put_contents($langDir066 . '/' . $langCode . '.js', $mainContent);
                file_put_contents($langDir048 . '/' . $langCode . '.js', $mainContent);
                @unlink(rtrim(sys_get_temp_dir(), '/\\') . '/tk_lang_' . md5($langDir120 . '/' . $langCode . '.js') . '.json');
                $mainSaved = true;
                $mainBytes = strlen($mainContent);
            } elseif (!file_exists($langDir120 . '/' . $langCode . '.js') && file_exists($langDir120 . '/en.js')) {
                @copy($langDir120 . '/en.js', $langDir120 . '/' . $langCode . '.js');
            }

            // 2. Görev Dil Dosyası İşleme (Upload veya URL)
            $questsContent = '';
            if (!empty($_FILES['quests_file']['name']) && $_FILES['quests_file']['error'] === UPLOAD_ERR_OK) {
                $questsContent = file_get_contents($_FILES['quests_file']['tmp_name']);
            } elseif (!empty($_POST['quests_file_url'])) {
                $qUrl = trim($_POST['quests_file_url']);
                $ctx = stream_context_create(['http' => ['timeout' => 20, 'header' => "User-Agent: Mozilla/5.0\r\n"]]);
                $questsContent = @file_get_contents($qUrl, false, $ctx);
                if ($questsContent === false) {
                    throw new Exception("Görev dil dosyası belirtilen URL'den indirilemedi: " . htmlspecialchars($qUrl));
                }
            }

            if (!empty($questsContent)) {
                if (!mb_check_encoding($questsContent, 'UTF-8')) {
                    $questsContent = mb_convert_encoding($questsContent, 'UTF-8', 'ISO-8859-9, WINDOWS-1254, ISO-8859-1, UTF-8');
                }
                $questsContent = preg_replace('/^\xEF\xBB\xBF/', '', $questsContent);
                file_put_contents($langDir120 . '/' . $langCode . '_quests_version2.js', $questsContent);
                file_put_contents($langDir066 . '/' . $langCode . '_quests_version2.js', $questsContent);
                file_put_contents($langDir048 . '/' . $langCode . '_quests_version2.js', $questsContent);
                $questsSaved = true;
                $questsBytes = strlen($questsContent);
            } elseif (!file_exists($langDir120 . '/' . $langCode . '_quests_version2.js') && file_exists($langDir120 . '/en_quests_version2.js')) {
                @copy($langDir120 . '/en_quests_version2.js', $langDir120 . '/' . $langCode . '_quests_version2.js');
            }

            // 3. languages.json Güncelleme
            $langConfigFile = dirname(__FILE__) . '/../languages.json';
            $langConfig = file_exists($langConfigFile) ? json_decode(file_get_contents($langConfigFile), true) : [];
            if (!is_array($langConfig)) $langConfig = [];
            if (!isset($langConfig['languages'])) $langConfig['languages'] = [];

            $existing = $langConfig['languages'][$langCode] ?? [];
            $langConfig['languages'][$langCode] = [
                'name' => $langName,
                'main_file' => $langCode . '.js',
                'quests_file' => $langCode . '_quests_version2.js',
                'enabled' => $isEnabled ? true : false,
                'updated_at' => date('Y-m-d H:i:s')
            ];

            if ($isDefault) {
                $langConfig['default_language'] = $langCode;
                $cfgFile = dirname(__FILE__) . '/../config.php';
                if (file_exists($cfgFile)) {
                    $cfgContent = file_get_contents($cfgFile);
                    $cfgContent = preg_replace("/define\s*\(\s*['\"]LANGUAGE['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('LANGUAGE', '{$langCode}');", $cfgContent);
                    file_put_contents($cfgFile, $cfgContent);
                }
            }

            file_put_contents($langConfigFile, json_encode($langConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            $infoMsg = "<b>{$langName} ({$langCode})</b> dil ayarları başarıyla kaydedildi!";
            if ($mainSaved) $infoMsg .= "<br>• Ana Dil Dosyası yüklendi (" . number_format($mainBytes) . " bayt, UTF-8 doğrulandı).";
            if ($questsSaved) $infoMsg .= "<br>• Görev Dil Dosyası yüklendi (" . number_format($questsBytes) . " bayt, UTF-8 doğrulandı).";
            if ($isDefault) $infoMsg .= "<br>• Oyunun varsayılan dili yapıldı.";
            flashMsg('success', $infoMsg);
            $redirect = "index.php?sid={$sid}&tab=languages" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'set_default_language':
            $langCode = strtolower(trim($_POST['lang_code'] ?? ''));
            $langConfigFile = dirname(__FILE__) . '/../languages.json';
            $langConfig = file_exists($langConfigFile) ? json_decode(file_get_contents($langConfigFile), true) : [];
            if (isset($langConfig['languages'][$langCode])) {
                $langConfig['default_language'] = $langCode;
                file_put_contents($langConfigFile, json_encode($langConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                
                $cfgFile = dirname(__FILE__) . '/../config.php';
                if (file_exists($cfgFile)) {
                    $cfgContent = file_get_contents($cfgFile);
                    $cfgContent = preg_replace("/define\s*\(\s*['\"]LANGUAGE['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('LANGUAGE', '{$langCode}');", $cfgContent);
                    file_put_contents($cfgFile, $cfgContent);
                }
                flashMsg('success', "Varsayılan oyun dili <b>{$langConfig['languages'][$langCode]['name']} ({$langCode})</b> olarak ayarlandı.");
            }
            $redirect = "index.php?sid={$sid}&tab=languages" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'toggle_language':
            $langCode = strtolower(trim($_POST['lang_code'] ?? ''));
            $langConfigFile = dirname(__FILE__) . '/../languages.json';
            $langConfig = file_exists($langConfigFile) ? json_decode(file_get_contents($langConfigFile), true) : [];
            if (isset($langConfig['languages'][$langCode])) {
                $langConfig['languages'][$langCode]['enabled'] = empty($langConfig['languages'][$langCode]['enabled']);
                file_put_contents($langConfigFile, json_encode($langConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                flashMsg('info', "<b>{$langConfig['languages'][$langCode]['name']}</b> durumu güncellendi: " . ($langConfig['languages'][$langCode]['enabled'] ? 'Aktif' : 'Pasif'));
            }
            $redirect = "index.php?sid={$sid}&tab=languages" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'delete_language':
            $langCode = strtolower(trim($_POST['lang_code'] ?? ''));
            $langConfigFile = dirname(__FILE__) . '/../languages.json';
            $langConfig = file_exists($langConfigFile) ? json_decode(file_get_contents($langConfigFile), true) : [];
            if (($langConfig['default_language'] ?? '') === $langCode) {
                throw new Exception("Varsayılan dil silinemez! Önce başka bir dili varsayılan yapın.");
            }
            if (isset($langConfig['languages'][$langCode])) {
                $delName = $langConfig['languages'][$langCode]['name'];
                unset($langConfig['languages'][$langCode]);
                file_put_contents($langConfigFile, json_encode($langConfig, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                flashMsg('warning', "<b>{$delName} ({$langCode})</b> dili listeden kaldırıldı.");
            }
            $redirect = "index.php?sid={$sid}&tab=languages" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'add_lang_key':
            $newKey = trim($_POST['new_key'] ?? '');
            if (!preg_match('/^[a-zA-Z0-9_.-]+$/', $newKey)) {
                throw new Exception("Geçersiz anahtar adı! Yalnızca harf, rakam, nokta (.), tire (-) ve alt çizgi (_) kullanılabilir.");
            }
            $translations = $_POST['translations'] ?? [];
            $savedCount = 0;
            if (is_array($translations)) {
                foreach ($translations as $lc => $val) {
                    $lc = strtolower(trim((string)$lc));
                    $val = trim((string)$val);
                    if ($val !== '' && preg_match('/^[a-z]{2,5}$/', $lc)) {
                        if (tk_set_cdn_lang_entries($lc, [$newKey => $val])) {
                            $savedCount++;
                        }
                    }
                }
            }
            $editLangRedir = strtolower(trim($_POST['edit_lang'] ?? 'tr'));
            flashMsg('success', "Anahtar <code>" . htmlspecialchars($newKey) . "</code> {$savedCount} dil dosyasına kaydedildi!");
            $redirect = "index.php?sid={$sid}&tab=languages&edit_lang=" . urlencode($editLangRedir) . "&key_q=" . urlencode($newKey) . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_lang_translations':
            $editLang = strtolower(trim($_POST['edit_lang'] ?? 'tr'));
            $entries = $_POST['entries'] ?? [];
            $cleanEntries = [];
            if (is_array($entries)) {
                foreach ($entries as $k => $v) {
                    $k = trim((string)$k);
                    if (preg_match('/^[a-zA-Z0-9_.-]+$/', $k)) {
                        $cleanEntries[$k] = (string)$v;
                    }
                }
            }
            if (!empty($cleanEntries)) {
                tk_set_cdn_lang_entries($editLang, $cleanEntries);
                flashMsg('success', count($cleanEntries) . " çeviri anahtarı <b>" . htmlspecialchars(strtoupper($editLang)) . "</b> dil dosyasında güncellendi!");
            }
            $kq = trim($_POST['key_q'] ?? '');
            $kscope = trim($_POST['key_scope'] ?? 'custom');
            $kp = max(1, (int)($_POST['kp'] ?? 1));
            $redirect = "index.php?sid={$sid}&tab=languages&edit_lang=" . urlencode($editLang) . "&key_scope=" . urlencode($kscope) . "&key_q=" . urlencode($kq) . "&kp=" . $kp . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'delete_lang_key':
            $editLang = strtolower(trim($_POST['edit_lang'] ?? 'tr'));
            $delKey = trim($_POST['del_key'] ?? '');
            if ($delKey !== '' && tk_delete_cdn_lang_key($editLang, $delKey)) {
                flashMsg('warning', "Anahtar <code>" . htmlspecialchars($delKey) . "</code> <b>" . htmlspecialchars(strtoupper($editLang)) . "</b> dosyasından silindi.");
            }
            $kq = trim($_POST['key_q'] ?? '');
            $kscope = trim($_POST['key_scope'] ?? 'custom');
            $redirect = "index.php?sid={$sid}&tab=languages&edit_lang=" . urlencode($editLang) . "&key_scope=" . urlencode($kscope) . "&key_q=" . urlencode($kq) . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'toggle_maintenance':
            $newM = ($s['maintenance'] == 1) ? 0 : 1;
            query("UPDATE `global_server_data` SET `maintenance`=? WHERE `sid`=?", [$newM, $sid]);
            flashMsg('info', 'Bakım modu durumu değiştirildi: ' . ($newM ? 'AÇIK (Sunucu Bakımda)' : 'KAPALI (Sunucu Açık)'));
            break;

        case 'toggle_peace':
            $newP = ($s['peace'] == 1) ? 0 : 1;
            query("UPDATE `global_server_data` SET `peace`=? WHERE `sid`=?", [$newP, $sid]);
            flashMsg('info', 'Barış modu durumu değiştirildi: ' . ($newP ? 'AÇIK' : 'KAPALI'));
            break;

        case 'toggle_signup':
            $newS = ($s['allow_signup'] == 1) ? 0 : 1;
            query("UPDATE `global_server_data` SET `allow_signup`=? WHERE `sid`=?", [$newS, $sid]);
            flashMsg('info', 'Üyelik kayıt durumu değiştirildi: ' . ($newS ? 'AÇIK' : 'KAPALI'));
            break;

        case 'install_server':
            if (substr($prefix, -1) !== '_') {
                $prefix = $prefix . '_';
                query("UPDATE `global_server_data` SET `prefix`=? WHERE `sid`=?", [$prefix, $sid]);
                $engine->server->prefix = $prefix;
            }

            query("SET FOREIGN_KEY_CHECKS=0");
            $s1Tables = query("SHOW TABLES LIKE 's1_%'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($s1Tables as $s1Table) {
                $suffix = substr($s1Table, 3);
                $targetTable = $prefix . $suffix;
                if ($targetTable !== $s1Table) {
                    query("CREATE TABLE IF NOT EXISTS `{$targetTable}` LIKE `{$s1Table}`");
                }
                query("TRUNCATE TABLE `{$targetTable}`");
            }
            query("SET FOREIGN_KEY_CHECKS=1");

            $engine->world->generateMap();
            query("UPDATE `global_server_data` SET `start`=?, `installed`=1 WHERE `sid`=?", [time(), $sid]);
            flashMsg('success', "Sunucu dünyası ({$s['name']}) başarıyla kuruldu, tüm tablolar ve harita oluşturuldu!");
            break;

        case 'reset_world':
            if (substr($prefix, -1) !== '_') {
                $prefix = $prefix . '_';
                query("UPDATE `global_server_data` SET `prefix`=? WHERE `sid`=?", [$prefix, $sid]);
                $engine->server->prefix = $prefix;
            }

            $safePrefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$prefix);
            $likeTarget = str_replace('_', '\\_', $safePrefix) . '%';

            query("SET FOREIGN_KEY_CHECKS=0");
            $s1Tables = query("SHOW TABLES LIKE 's1\\_%'")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($s1Tables as $s1Table) {
                $suffix = substr($s1Table, 3);
                $targetTable = $safePrefix . $suffix;
                if ($targetTable !== $s1Table) {
                    query("CREATE TABLE IF NOT EXISTS `{$targetTable}` LIKE `{$s1Table}`");
                }
            }
            $allTargetTables = query("SHOW TABLES LIKE ?", [$likeTarget])->fetchAll(PDO::FETCH_COLUMN);
            foreach ($allTargetTables as $tbl) {
                query("TRUNCATE TABLE `{$tbl}`");
            }
            query("SET FOREIGN_KEY_CHECKS=1");

            // Clear world-specific duals & sitters (preserve global accounts, gold, hall of fame, bank history)
            try { query("DELETE FROM `global_dual` WHERE `world_id`=?", [$sid]); } catch (Throwable $e) {}
            try { query("DELETE FROM `global_sitter` WHERE `world_id`=?", [$sid]); } catch (Throwable $e) {}

            // Generate clean map
            if (!$engine->sql->inTransaction()) {
                $engine->sql->beginTransaction();
            }
            $engine->world->generateMap();
            if ($engine->sql->inTransaction()) {
                $engine->sql->commit();
            }

            // Reset server lifecycle flags so ended/WW/Natar/maintenance states are cleared
            query("UPDATE `global_server_data` SET `start`=?, `installed`=1, `ended`=0, `end_time`=0, `ww_spawned`=0, `ww_spawn_at`=0, `natar`=0, `maintenance`=0, `peace`='0', `allow_signup`=1 WHERE `sid`=?", [time(), $sid]);

            // Clear cached server_meta.json in game engines
            foreach (glob(dirname(__DIR__) . '/game/*/engine/cache_data/server_meta.json') ?: [] as $smf) {
                @unlink($smf);
            }

            flashMsg('success', 'Oyun dünyası (tüm dünya tabloları, harita, ortak/temsilci bağları, WW/Natar ve bitiş durumu dahil) başarıyla sıfırlandı!');
            break;

        case 'create_player':
            $username = trim($_POST['username']);
            $email = trim($_POST['email']);
            $password = trim($_POST['password']);
            $tribe = (int)$_POST['tribe'];
            $gold = (int)$_POST['gold'];
            $silver = (int)$_POST['silver'];
            $isPlus = isset($_POST['plus']) ? (time() + 86400 * 30) : 0;

            if (empty($username)) {
                throw new Exception("Kullanıcı adı boş bırakılamaz.");
            }

            // Check if user exists in global_user / mellon
            $gUser = query("SELECT * FROM `global_user` WHERE `username`=? OR `email`=?", [$username, $email])->fetch(PDO::FETCH_ASSOC);
            if (!$gUser) {
                $hash = password_hash($password ?: '123456', PASSWORD_BCRYPT);
                query("INSERT INTO `global_user` (`username`, `email`, `password`, `created_at`) VALUES (?, ?, ?, ?)", [
                    $username, $email ?: $username . '@localtest.me', $hash, time()
                ]);
                $uid = query("SELECT LAST_INSERT_ID()")->fetchColumn();
            } else {
                $uid = $gUser['id'] ?? $gUser['uid'];
            }

            // Check if user exists in s1_user
            $sUser = query("SELECT * FROM `{$prefix}user` WHERE `uid`=? OR `username`=?", [$uid, $username])->fetch(PDO::FETCH_ASSOC);
            if ($sUser) {
                throw new Exception("Bu kullanıcı zaten bu sunucuda mevcut!");
            }

            $role = isset($_POST['role']) && $_POST['role'] === 'admin' ? 'admin' : 'player';
            $isAdmin = ($role === 'admin') ? 1 : 0;
            $sector = isset($_POST['sector']) ? (int)$_POST['sector'] : 0;
            $density = isset($_POST['density']) ? $_POST['density'] : 'random';
            $protHours = isset($_POST['protection_hours']) ? max(0, (int)$_POST['protection_hours']) : 0;
            $initProt = $protHours > 0 ? (string)(time() + $protHours * 3600) : '0';

            query("INSERT INTO `{$prefix}user` (`uid`, `username`, `email`, `tribe`, `gold`, `silver`, `plus`, `protection`, `spawn`, `tutorial`, `lastLogin`, `role`, `is_admin`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 256, ?, ?, ?)", [
                $uid, $username, $email ?: $username . '@localtest.me', $tribe, (string)$gold, $silver, (string)$isPlus, $initProt, (string)time(), time(), $role, $isAdmin
            ]);

            query("UPDATE `global_user` SET `role`=?, `is_admin`=? WHERE `email`=?", [$role, $isAdmin, $email ?: $username . '@localtest.me']);

            // Create first village on map
            $wid = getBestPosition($prefix, $sector, $density);
            createVillageComplete($prefix, $uid, $username, $wid, $username . "'ın Köyü", 2);

            // Create hero
            query("INSERT INTO `{$prefix}hero` (`owner`, `village`, `health`, `attack`, `tribe`, `level`) VALUES (?, ?, 100, 100, ?, 1)", [$uid, $wid, $tribe]);

            adminSyncPlayerState($prefix, $uid);

            $protInfo = $protHours > 0 ? " (Başlangıç Koruması: {$protHours} saat)" : " (Korumasız)";
            flashMsg('success', "Oyuncu '{$username}' (ID: {$uid}, Rol: " . ($isAdmin ? 'Yönetici' : 'Oyuncu') . "){$protInfo} ve ilk köyü başarıyla oluşturuldu.");
            $redirect = "index.php?sid={$sid}&tab=players" . ($inGame ? "&in_game=1" : "");
            break;

        case 'edit_player':
            $uid = (int)$_POST['uid'];
            $currP = query("SELECT * FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
            if (!$currP) {
                throw new Exception("Oyuncu bulunamadı (#{$uid}).");
            }
            $now = time();
            $gold = (int)$_POST['gold'];
            $silver = (int)$_POST['silver'];
            $tribe = (int)$_POST['tribe'];
            $cpVal = isset($_POST['cp']) && $_POST['cp'] !== '' ? max(0, (float)$_POST['cp']) : (float)($currP['cp'] ?? 0);

            // Preserve remaining active bonus duration unless turned on from expired state or unchecked
            $currPlus = (int)($currP['plus'] ?? 0);
            $currResB = (int)($currP['resBonus'] ?? 0);
            $currCropB = (int)($currP['cropBonus'] ?? 0);
            $plus = isset($_POST['plus']) ? ($currPlus > $now ? $currPlus : ($now + 86400 * 30)) : 0;
            $resBonus = isset($_POST['resBonus']) ? ($currResB > $now ? $currResB : ($now + 86400 * 30)) : 0;
            $cropBonus = isset($_POST['cropBonus']) ? ($currCropB > $now ? $currCropB : ($now + 86400 * 30)) : 0;
            if (!empty($_POST['bonus_add_days'])) {
                $addSec = max(0, (int)$_POST['bonus_add_days']) * 86400;
                if ($addSec > 0) {
                    if (isset($_POST['plus'])) $plus = max($now, $currPlus) + $addSec;
                    if (isset($_POST['resBonus'])) $resBonus = max($now, $currResB) + $addSec;
                    if (isset($_POST['cropBonus'])) $cropBonus = max($now, $currCropB) + $addSec;
                }
            }

            // Beginner protection management inside Edit Player modal
            $currProt = (int)($currP['protection'] ?? 0);
            $protMode = $_POST['protection_mode'] ?? 'keep';
            $protHours = isset($_POST['protection_hours']) ? (float)$_POST['protection_hours'] : 0;
            $newProt = $currProt;
            if ($protMode === 'remove') {
                $newProt = 0;
            } elseif ($protMode === 'extend' && $protHours != 0) {
                $baseTs = max($now, $currProt);
                $calcTs = (int)round($baseTs + ($protHours * 3600));
                $newProt = ($calcTs > $now) ? $calcTs : 0;
            } elseif ($protMode === 'set_from_now') {
                $newProt = ($protHours > 0) ? (int)round($now + ($protHours * 3600)) : 0;
            }

            // Vacation & tutorial & deletion controls
            $vacState = (int)($currP['vacationState'] ?? 0);
            $vacStart = (int)($currP['vacationStateStart'] ?? 0);
            $vacEnd = (int)($currP['vacationStateEnd'] ?? 0);
            if (!empty($_POST['end_vacation'])) {
                $vacState = 0;
                $vacStart = 0;
                $vacEnd = 0;
            } elseif (!empty($_POST['start_vacation_days']) && (int)$_POST['start_vacation_days'] > 0) {
                $vDays = min(30, max(1, (int)$_POST['start_vacation_days']));
                $vacState = 1;
                $vacStart = $now;
                $vacEnd = $now + ($vDays * 86400);
            }

            $tutVal = (int)($currP['tutorial'] ?? 0);
            if (!empty($_POST['complete_tutorial']) && $tutVal < 256) {
                $tutVal = 256;
            }

            $delTime = (int)($currP['deletionTime'] ?? 0);
            if (!empty($_POST['cancel_deletion'])) {
                $delTime = 0;
            }

            $locked = isset($_POST['locked']) ? 1 : 0;
            if (isset($_POST['role'])) {
                $role = $_POST['role'] === 'admin' ? 'admin' : 'player';
                $isAdmin = ($role === 'admin') ? 1 : 0;
            } else {
                $isAdmin = (!empty($currP['is_admin']) || ($currP['role'] ?? '') === 'admin') ? 1 : 0;
                $role = $isAdmin ? 'admin' : 'player';
            }

            query("UPDATE `{$prefix}user` SET `gold`=?, `silver`=?, `tribe`=?, `cp`=?, `protection`=?, `plus`=?, `resBonus`=?, `cropBonus`=?, `vacationState`=?, `vacationStateStart`=?, `vacationStateEnd`=?, `tutorial`=?, `deletionTime`=?, `locked`=?, `role`=?, `is_admin`=? WHERE `uid`=?", [
                (string)$gold, $silver, $tribe, $cpVal, (string)$newProt, (string)$plus, (string)$resBonus, (string)$cropBonus, $vacState, $vacStart, $vacEnd, $tutVal, $delTime, $locked, $role, $isAdmin, $uid
            ]);

            $email = $currP['email'] ?? '';
            if ($email) {
                query("UPDATE `global_user` SET `role`=?, `is_admin`=? WHERE `email`=?", [$role, $isAdmin, $email]);
            }

            // Update Hero if fields passed
            if (isset($_POST['hero_health'])) {
                $hHealth = min(100, max(0, (int)$_POST['hero_health']));
                $hLevel = max(1, (int)$_POST['hero_level']);
                $hXp = max(0, (int)$_POST['hero_xp']);
                $hPower = max(100, (int)$_POST['hero_power']);
                $hAdv = max(0, (int)$_POST['hero_adv']);
                $hDead = ($hHealth > 0) ? 0 : 1;

                $heroExists = query("SELECT `id` FROM `{$prefix}hero` WHERE `owner`=?", [$uid])->fetchColumn();
                if ($heroExists) {
                    query("UPDATE `{$prefix}hero` SET `health`=?, `level`=?, `xp`=?, `power`=?, `advPoint`=?, `dead`=? WHERE `owner`=?", [
                        $hHealth, $hLevel, $hXp, $hPower, $hAdv, $hDead, $uid
                    ]);
                } else {
                    $vRow = query("SELECT `wid` FROM `{$prefix}village` WHERE `owner`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
                    $firstWid = $vRow ? $vRow['wid'] : 537182207;
                    query("INSERT INTO `{$prefix}hero` (`owner`, `village`, `health`, `level`, `xp`, `power`, `advPoint`, `dead`) VALUES (?, ?, ?, ?, ?, ?, ?, ?)", [
                        $uid, $firstWid, $hHealth, $hLevel, $hXp, $hPower, $hAdv, $hDead
                    ]);
                }
            }

            adminSyncPlayerState($prefix, $uid);
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'edit_player', ?, ?)", [$sid, "Edited player #{$uid} ({$currP['username']})", $now]); } catch (Throwable $e) {}

            $searchRet = !empty($_POST['return_search']) ? '&search=' . urlencode($_POST['return_search']) : '';
            $filterRet = !empty($_POST['return_filter']) ? '&pfilter=' . urlencode($_POST['return_filter']) : '';
            flashMsg('success', "Oyuncu <b>" . htmlspecialchars($currP['username']) . "</b> (#{$uid}) bilgileri başarıyla güncellendi.");
            $redirect = "index.php?sid={$sid}&tab=players{$searchRet}{$filterRet}" . ($inGame ? "&in_game=1" : "");
            break;

        case 'player_remove_protection':
            $uid = (int)($_POST['uid'] ?? 0);
            $pRow = query("SELECT `uid`, `username`, `protection` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
            if (!$pRow) {
                throw new Exception("Oyuncu bulunamadı (#{$uid}).");
            }
            query("UPDATE `{$prefix}user` SET `protection`='0' WHERE `uid`=?", [$uid]);
            adminSyncPlayerState($prefix, $uid);
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'remove_protection', ?, ?)", [$sid, "Removed beginner protection for #{$uid} ({$pRow['username']})", time()]); } catch (Throwable $e) {}

            $searchRet = !empty($_POST['return_search']) ? '&search=' . urlencode($_POST['return_search']) : '';
            $filterRet = !empty($_POST['return_filter']) ? '&pfilter=' . urlencode($_POST['return_filter']) : '';
            flashMsg('warning', "<b>" . htmlspecialchars($pRow['username']) . "</b> (#{$uid}) oyuncusunun başlangıç koruması kaldırıldı.");
            $redirect = "index.php?sid={$sid}&tab=players{$searchRet}{$filterRet}" . ($inGame ? "&in_game=1" : "");
            break;

        case 'player_extend_protection':
            $uid = (int)($_POST['uid'] ?? 0);
            $hours = (float)($_POST['hours'] ?? 24);
            $mode = $_POST['mode'] ?? 'extend'; // 'extend' or 'from_now'
            $pRow = query("SELECT `uid`, `username`, `protection` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
            if (!$pRow) {
                throw new Exception("Oyuncu bulunamadı (#{$uid}).");
            }
            $now = time();
            $currProt = (int)($pRow['protection'] ?? 0);
            if ($mode === 'from_now') {
                $newProt = ($hours > 0) ? (int)round($now + ($hours * 3600)) : 0;
            } else {
                $baseTs = max($now, $currProt);
                $calcTs = (int)round($baseTs + ($hours * 3600));
                $newProt = ($calcTs > $now) ? $calcTs : 0;
            }

            query("UPDATE `{$prefix}user` SET `protection`=? WHERE `uid`=?", [(string)$newProt, $uid]);
            adminSyncPlayerState($prefix, $uid);

            $searchRet = !empty($_POST['return_search']) ? '&search=' . urlencode($_POST['return_search']) : '';
            $filterRet = !empty($_POST['return_filter']) ? '&pfilter=' . urlencode($_POST['return_filter']) : '';
            if ($newProt <= $now) {
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'remove_protection', ?, ?)", [$sid, "Protection expired/removed for #{$uid} ({$pRow['username']})", $now]); } catch (Throwable $e) {}
                flashMsg('warning', "<b>" . htmlspecialchars($pRow['username']) . "</b> (#{$uid}) oyuncusunun başlangıç koruması sona erdirildi.");
            } else {
                $remText = formatAdminRemain($newProt - $now);
                $endText = date('d.m.Y H:i', $newProt);
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'extend_protection', ?, ?)", [$sid, "Updated protection ({$hours}h, {$mode}) for #{$uid} ({$pRow['username']}) -> {$endText}", $now]); } catch (Throwable $e) {}
                flashMsg('success', "<b>" . htmlspecialchars($pRow['username']) . "</b> (#{$uid}) başlangıç koruması güncellendi! Kalan süre: <b>{$remText}</b> (Bitiş: {$endText}).");
            }
            $redirect = "index.php?sid={$sid}&tab=players{$searchRet}{$filterRet}" . ($inGame ? "&in_game=1" : "");
            break;

        case 'bulk_player_protection':
            $scope = $_POST['scope'] ?? 'real_players'; // real_players | all_players
            $op = $_POST['bulk_op'] ?? 'extend';        // extend | from_now | remove_all
            $hours = max(0, (float)($_POST['hours'] ?? 24));
            $now = time();

            $whereClause = "`uid` > 4";
            if ($scope === 'real_players') {
                $whereClause .= " AND COALESCE(`is_bot`, 0) = 0";
            }
            $targetUsers = query("SELECT `uid`, `protection` FROM `{$prefix}user` WHERE {$whereClause}")->fetchAll(PDO::FETCH_ASSOC);
            $updatedCount = 0;

            foreach ($targetUsers as $tu) {
                $tUid = (int)$tu['uid'];
                $cProt = (int)($tu['protection'] ?? 0);
                if ($op === 'remove_all') {
                    if ($cProt > 0) {
                        query("UPDATE `{$prefix}user` SET `protection`='0' WHERE `uid`=?", [$tUid]);
                        adminSyncPlayerState($prefix, $tUid);
                        $updatedCount++;
                    }
                } elseif ($hours > 0) {
                    $nProt = ($op === 'from_now')
                        ? (int)round($now + ($hours * 3600))
                        : (int)round(max($now, $cProt) + ($hours * 3600));
                    query("UPDATE `{$prefix}user` SET `protection`=? WHERE `uid`=?", [(string)$nProt, $tUid]);
                    adminSyncPlayerState($prefix, $tUid);
                    $updatedCount++;
                }
            }

            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'bulk_protection', ?, ?)", [$sid, "Bulk protection ({$op}, {$hours}h, {$scope}) affected {$updatedCount} players", $now]); } catch (Throwable $e) {}
            if ($op === 'remove_all') {
                flashMsg('warning', "Toplu işlem tamamlandı: <b>{$updatedCount}</b> oyuncunun başlangıç koruması kaldırıldı.");
            } else {
                flashMsg('success', "Toplu işlem tamamlandı: <b>{$updatedCount}</b> oyuncunun başlangıç koruması <b>{$hours} saat</b> güncellendi.");
            }
            $redirect = "index.php?sid={$sid}&tab=players" . ($inGame ? "&in_game=1" : "");
            break;

        case 'player_quick_action':
            $uid = (int)($_POST['uid'] ?? 0);
            $qType = $_POST['quick_type'] ?? '';
            $pRow = query("SELECT * FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
            if (!$pRow) {
                throw new Exception("Oyuncu bulunamadı (#{$uid}).");
            }
            $now = time();
            $uname = htmlspecialchars($pRow['username']);

            switch ($qType) {
                case 'end_vacation':
                    query("UPDATE `{$prefix}user` SET `vacationState`=0, `vacationStateStart`=0, `vacationStateEnd`=0 WHERE `uid`=?", [$uid]);
                    adminSyncPlayerState($prefix, $uid);
                    flashMsg('success', "<b>{$uname}</b> (#{$uid}) oyuncusunun tatil modu sonlandırıldı.");
                    break;

                case 'start_vacation_3d':
                    $vEnd = $now + (3 * 86400);
                    query("UPDATE `{$prefix}user` SET `vacationState`=1, `vacationStateStart`=?, `vacationStateEnd`=? WHERE `uid`=?", [$now, $vEnd, $uid]);
                    adminSyncPlayerState($prefix, $uid);
                    flashMsg('info', "<b>{$uname}</b> (#{$uid}) oyuncusu 3 günlük tatil moduna alındı (Bitiş: " . date('d.m.Y H:i', $vEnd) . ").");
                    break;

                case 'cancel_deletion':
                    query("UPDATE `{$prefix}user` SET `deletionTime`=0 WHERE `uid`=?", [$uid]);
                    adminSyncPlayerState($prefix, $uid);
                    flashMsg('success', "<b>{$uname}</b> (#{$uid}) oyuncusunun hesap silme sayacı iptal edildi.");
                    break;

                case 'complete_tutorial':
                    query("UPDATE `{$prefix}user` SET `tutorial`=256 WHERE `uid`=?", [$uid]);
                    adminSyncPlayerState($prefix, $uid);
                    flashMsg('success', "<b>{$uname}</b> (#{$uid}) oyuncusunun başlangıç öğreticisi (tutorial) tamamlandı olarak işaretlendi.");
                    break;

                case 'heal_hero':
                    $heroId = query("SELECT `id` FROM `{$prefix}hero` WHERE `owner`=? LIMIT 1", [$uid])->fetchColumn();
                    if ($heroId) {
                        query("UPDATE `{$prefix}hero` SET `health`=100, `dead`=0 WHERE `owner`=?", [$uid]);
                        flashMsg('success', "<b>{$uname}</b> (#{$uid}) oyuncusunun kahramanı diriltildi ve sağlığı %100 yapıldı.");
                    } else {
                        flashMsg('warning', "<b>{$uname}</b> (#{$uid}) oyuncusuna ait kahraman kaydı bulunamadı.");
                    }
                    break;

                case 'grant_vip_7d':
                    $addSec = 7 * 86400;
                    $nPlus = max($now, (int)($pRow['plus'] ?? 0)) + $addSec;
                    $nRes = max($now, (int)($pRow['resBonus'] ?? 0)) + $addSec;
                    $nCrop = max($now, (int)($pRow['cropBonus'] ?? 0)) + $addSec;
                    query("UPDATE `{$prefix}user` SET `plus`=?, `resBonus`=?, `cropBonus`=? WHERE `uid`=?", [(string)$nPlus, (string)$nRes, (string)$nCrop, $uid]);
                    adminSyncPlayerState($prefix, $uid);
                    flashMsg('success', "<b>{$uname}</b> (#{$uid}) oyuncusuna +7 Gün Plus, +%25 Hammadde ve +%25 Tahıl Bonusu tanımlandı.");
                    break;

                case 'remove_vip':
                    query("UPDATE `{$prefix}user` SET `plus`='0', `resBonus`='0', `cropBonus`='0' WHERE `uid`=?", [$uid]);
                    adminSyncPlayerState($prefix, $uid);
                    flashMsg('warning', "<b>{$uname}</b> (#{$uid}) oyuncusunun Plus ve üretim bonusları kaldırıldı.");
                    break;

                case 'add_cp_2000':
                    query("UPDATE `{$prefix}user` SET `cp`=`cp`+2000 WHERE `uid`=?", [$uid]);
                    flashMsg('success', "<b>{$uname}</b> (#{$uid}) oyuncusuna +2.000 Kültür Puanı (KP) eklendi.");
                    break;

        default:
                    flashMsg('warning', "Bilinmeyen hızlı oyuncu işlemi.");
                    break;
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'player_quick_action', ?, ?)", [$sid, "Quick action '{$qType}' on #{$uid} ({$pRow['username']})", $now]); } catch (Throwable $e) {}
            $searchRet = !empty($_POST['return_search']) ? '&search=' . urlencode($_POST['return_search']) : '';
            $filterRet = !empty($_POST['return_filter']) ? '&pfilter=' . urlencode($_POST['return_filter']) : '';
            $redirect = "index.php?sid={$sid}&tab=players{$searchRet}{$filterRet}" . ($inGame ? "&in_game=1" : "");
            break;

        case 'spawn_robber':
            $uid = (int)$_POST['uid'];
            $pUser = query("SELECT `uid`, `kingdom` FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
            if ($pUser) {
                $kdId = !empty($pUser['kingdom']) ? (int)$pUser['kingdom'] : 0;
                $expire = time() + 86400 * 2;
                query("INSERT INTO `{$prefix}robber` (`owner`, `kingdom`, `wood`, `clay`, `iron`, `crop`, `treasure`, `troop`, `expire`) VALUES (?, ?, 5000, 5000, 5000, 5000, 25, '1:50,2:30', ?)", [
                    $uid, $kdId, $expire
                ]);
                flashMsg('success', "Oyuncunun haritasına 25 Hazineli Haydut Sığınağı (Robber Hideout) başarıyla gönderildi!");
            }
            $redirect .= "&tab=players";
            break;

        case 'save_lobby_menu':
            $settingsFile = dirname(__FILE__) . '/../site_settings.json';
            $siteSettings = file_exists($settingsFile) ? json_decode(file_get_contents($settingsFile), true) : [];
            if (!is_array($siteSettings)) $siteSettings = [];

            $titlesTr = $_POST['menu_title_tr'] ?? [];
            $titlesEn = $_POST['menu_title_en'] ?? [];
            $urls = $_POST['menu_url'] ?? [];
            $targets = $_POST['menu_target'] ?? [];
            $icons = $_POST['menu_icon'] ?? [];

            $menuList = [];
            for ($i = 0; $i < count($titlesTr); $i++) {
                if (!empty(trim($titlesTr[$i]))) {
                    $menuList[] = [
                        'title_tr' => trim($titlesTr[$i]),
                        'title_en' => trim($titlesEn[$i] ?? $titlesTr[$i]),
                        'url' => trim($urls[$i] ?? '#'),
                        'target' => trim($targets[$i] ?? '_self'),
                        'icon' => trim($icons[$i] ?? 'fa-link')
                    ];
                }
            }
            $siteSettings['lobby_header_menu'] = $menuList;
            file_put_contents($settingsFile, json_encode($siteSettings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            flashMsg('success', "Lobi başlık menüleri başarıyla güncellendi.");
            $redirect .= "&tab=portal";
            break;

        case 'save_news':
            $newsId = isset($_POST['news_id']) ? (int)$_POST['news_id'] : 0;
            $title = trim($_POST['news_title'] ?? '');
            $content = trim($_POST['news_content'] ?? '');
            $lang = trim($_POST['news_lang'] ?? 'all');
            $isActive = isset($_POST['is_active']) ? 1 : 0;

            if (!empty($title) && !empty($content)) {
                if ($newsId > 0) {
                    query("UPDATE `global_news` SET `title`=?, `content`=?, `lang`=?, `is_active`=? WHERE `id`=?", [
                        $title, $content, $lang, $isActive, $newsId
                    ]);
                    flashMsg('success', "Haber başarıyla güncellendi.");
                } else {
                    query("INSERT INTO `global_news` (`title`, `content`, `lang`, `published_at`, `is_active`) VALUES (?, ?, ?, ?, ?)", [
                        $title, $content, $lang, time(), $isActive
                    ]);
                    flashMsg('success', "Yeni Kingdoms Haberi başarıyla yayınlandı.");
                }
            }
            $redirect .= "&tab=portal";
            break;

        case 'delete_news':
            $newsId = (int)$_POST['news_id'];
            if ($newsId > 0) {
                query("DELETE FROM `global_news` WHERE `id`=?", [$newsId]);
                flashMsg('warning', "Haber silindi.");
            }
            $redirect .= "&tab=portal";
            break;

        case 'save_calendar':
            $calName = trim($_POST['cal_name'] ?? '');
            $calSpeed = max(1, (int)($_POST['cal_speed'] ?? 1));
            $calRegion = trim($_POST['cal_region'] ?? 'TR');
            $calDateRaw = trim($_POST['cal_date'] ?? '');
            $calStatus = in_array($_POST['cal_status'] ?? '', ['soon', 'planned', 'active', 'ended']) ? $_POST['cal_status'] : 'soon';
            $calTs = $calDateRaw ? strtotime($calDateRaw) : time();
            if ($calTs === false) $calTs = time();
            if ($calName !== '') {
                query("INSERT INTO `global_calendar` (`name`, `speed`, `region`, `start_at`, `status`, `is_active`) VALUES (?, ?, ?, ?, ?, 1)", [
                    $calName, $calSpeed, $calRegion, $calTs, $calStatus
                ]);
                flashMsg('success', "Takvim kaydı eklendi.");
            }
            $redirect .= "&tab=portal";
            break;

        case 'delete_calendar':
            $calId = (int)($_POST['cal_id'] ?? 0);
            if ($calId > 0) {
                query("DELETE FROM `global_calendar` WHERE `id`=?", [$calId]);
                flashMsg('warning', "Takvim kaydı silindi.");
            }
            $redirect .= "&tab=portal";
            break;

        case 'toggle_admin_role':
            $uid = (int)$_REQUEST['uid'];
            $curr = query("SELECT `is_admin`, `email` FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
            if ($curr) {
                $newAdmin = $curr['is_admin'] ? 0 : 1;
                $newRole = $newAdmin ? 'admin' : 'player';
                query("UPDATE `{$prefix}user` SET `is_admin`=?, `role`=? WHERE `uid`=?", [$newAdmin, $newRole, $uid]);
                if (!empty($curr['email'])) {
                    query("UPDATE `global_user` SET `is_admin`=?, `role`=? WHERE `email`=?", [$newAdmin, $newRole, $curr['email']]);
                }
                flashMsg('success', "Oyuncu rolü güncellendi: " . ($newAdmin ? '🛡️ Yönetici (Admin)' : '👤 Normal Oyuncu'));
            }
            $redirect .= "&tab=players";
            break;

        case 'delete_player':
            $uid = (int)$_POST['uid'];
            // Delete player's villages, fields, units, hero
            $vList = query("SELECT wid FROM `{$prefix}village` WHERE `owner`=?", [$uid])->fetchAll(PDO::FETCH_COLUMN);
            foreach ($vList as $wid) {
                query("DELETE FROM `{$prefix}field` WHERE `wid`=?", [$wid]);
                query("DELETE FROM `{$prefix}building` WHERE `wid`=?", [$wid]);
                query("DELETE FROM `{$prefix}units` WHERE `wid`=?", [$wid]);
                query("DELETE FROM `{$prefix}village` WHERE `wid`=?", [$wid]);
            }
            query("DELETE FROM `{$prefix}hero` WHERE `owner`=?", [$uid]);
            query("DELETE FROM `{$prefix}user` WHERE `uid`=?", [$uid]);
            flashMsg('warning', "Oyuncu ve tüm köyleri sunucudan silindi.");
            $redirect .= "&tab=players";
            break;

        case 'reset_player':
            $uid = (int)$_POST['uid'];
            $pRow = query("SELECT `uid`, `username` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
            if ($pRow) {
                $vList = query("SELECT `wid` FROM `{$prefix}village` WHERE `owner`=?", [$uid])->fetchAll(PDO::FETCH_COLUMN);
                $tempTutWid = -10000 - $uid;
                if (!in_array($tempTutWid, $vList)) {
                    $vList[] = $tempTutWid;
                }
                foreach ($vList as $wid) {
                    foreach (['field', 'building', 'units', 'tdata', 'tqueue', 'market', 'trade_route'] as $tbl) {
                        try { query("DELETE FROM `{$prefix}{$tbl}` WHERE `wid`=?", [$wid]); } catch (Throwable $e) {}
                    }
                    try { query("DELETE FROM `{$prefix}troop_stay` WHERE `wid`=? OR `owner`=?", [$wid, $uid]); } catch (Throwable $e) {}
                    try { query("DELETE FROM `{$prefix}troop_move` WHERE `from`=? OR `to`=?", [$wid, $wid]); } catch (Throwable $e) {}
                    try {
                        $tIds = query("SELECT `id` FROM `{$prefix}train` WHERE `wid`=?", [$wid])->fetchAll(PDO::FETCH_COLUMN);
                        foreach ($tIds as $tid) {
                            query("DELETE FROM `{$prefix}train_queue` WHERE `tid`=?", [$tid]);
                        }
                        query("DELETE FROM `{$prefix}train` WHERE `wid`=?", [$wid]);
                    } catch (Throwable $e) {}
                    try { query("DELETE FROM `{$prefix}village` WHERE `wid`=?", [$wid]); } catch (Throwable $e) {}
                }

                // Clean player-scoped tables
                foreach ([
                    ['hero', 'owner'],
                    ['hero_item', 'uid'],
                    ['robber', 'owner'],
                    ['notepad', 'owner'],
                    ['notification', 'uid'],
                    ['map_marker', 'owner'],
                    ['gamecard', 'uid'],
                    ['shop_log', 'uid'],
                    ['society_member', 'playerId'],
                    ['kingdom_invite', 'uid'],
                ] as $pair) {
                    try { query("DELETE FROM `{$prefix}{$pair[0]}` WHERE `{$pair[1]}`=?", [$uid]); } catch (Throwable $e) {}
                }
                try { query("DELETE FROM `{$prefix}report_head` WHERE `owner`=?", [$uid]); } catch (Throwable $e) {}
                try { query("DELETE FROM `{$prefix}kingdom` WHERE `king`=?", [$uid]); } catch (Throwable $e) {}
                try {
                    query("UPDATE `{$prefix}kingdom` SET `duke1`=IF(`duke1`=?,0,`duke1`), `duke2`=IF(`duke2`=?,0,`duke2`), `duke3`=IF(`duke3`=?,0,`duke3`), `duke4`=IF(`duke4`=?,0,`duke4`)", [$uid, $uid, $uid, $uid]);
                } catch (Throwable $e) {}

                // Reset user row to brand-new world-start state (tutorial = 0, tribe = 0)
                query("UPDATE `{$prefix}user` SET `tribe`=0, `kingdom`=0, `silver`=0, `cp`=0, `attp`=0, `defp`=0, `protection`='0', `tutorial`=0, `quest`='', `master`=0, `spawn`='0', `plus`='0', `resBonus`='0', `cropBonus`='0', `starterPack`='0', `autoExtend`=0, `vacationState`=0, `usedVacationDays`=0, `vacationStateStart`=0, `vacationStateEnd`=0 WHERE `uid`=?", [$uid]);
                try { query("UPDATE `{$prefix}user` SET `deletionTime`=0, `buildingListUnlocked`=0 WHERE `uid`=?", [$uid]); } catch (Throwable $e) {}

                // Clear active tutorial quest session if resetting own account
                if (isset($_SESSION[$prefix . 'uid']) && (int)$_SESSION[$prefix . 'uid'] === $uid) {
                    $_SESSION[$prefix . 'tutorial'] = 0;
                    $_SESSION[$prefix . 'tribe'] = 0;
                    unset($_SESSION[$prefix . 'activated_quests']);
                }

                // Notify online client to clearCache
                try {
                    query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [
                        $uid,
                        json_encode(["event" => [["name" => "clearCache", "data" => []]], "ts" => time() * 1000])
                    ]);
                } catch (Throwable $e) {}

                flashMsg('success', "Oyuncu '{$pRow['username']}' (#{$uid}) tamamen sıfırlandı. Oyuna girdiğinde ırk seçimi ve tutorial görevlerinden baştan başlayacaktır.");
            } else {
                flashMsg('danger', "Oyuncu bulunamadı.");
            }
            $redirect .= "&tab=players";
            break;

        case 'toggle_ban':
            $uid = (int)$_POST['uid'];
            $curr = query("SELECT locked FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetchColumn();
            $newLock = $curr ? 0 : 1;
            query("UPDATE `{$prefix}user` SET `locked`=? WHERE `uid`=?", [$newLock, $uid]);
            flashMsg('info', "Oyuncu ban durumu değiştirildi: " . ($newLock ? 'Yasaklandı (Banlı)' : 'Yasak Kaldırıldı (Aktif)'));
            $redirect .= "&tab=players";
            break;

        case 'add_bots':
            require_once dirname(__FILE__) . '/../game/s1/engine/bot_ai.php';
            $botCount = max(1, min(100, (int)($_POST['bot_count'] ?? 10)));
            $chosenSector = isset($_POST['sector']) ? (int)$_POST['sector'] : 0;
            $chosenDensity = isset($_POST['density']) ? $_POST['density'] : 'random';
            $chosenTribe = isset($_POST['tribe']) ? (int)$_POST['tribe'] : 0;
            $chosenAggr = isset($_POST['bot_aggression']) ? (int)$_POST['bot_aggression'] : 2;

            // Ensure bot columns exist
            $uCols = query("SHOW COLUMNS FROM `{$prefix}user`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('is_bot', $uCols)) {
                query("ALTER TABLE `{$prefix}user` ADD COLUMN `is_bot` TINYINT(1) NOT NULL DEFAULT 0");
            }
            if (!in_array('bot_aggression', $uCols)) {
                query("ALTER TABLE `{$prefix}user` ADD COLUMN `bot_aggression` TINYINT(1) NOT NULL DEFAULT 2");
            }
            if (!in_array('bot_last_tick', $uCols)) {
                query("ALTER TABLE `{$prefix}user` ADD COLUMN `bot_last_tick` INT NOT NULL DEFAULT 0");
            }

            $names = ['Maximus', 'Aurelius', 'Caesar', 'Tiberius', 'Claudius', 'Arminius', 'Vercingetorix', 'Boudicca', 'Alaric', 'Theodoric', 'Spartacus', 'Leonidas', 'Brennus', 'Crixus', 'Oenomaus', 'Gannicus', 'Agrippa', 'Germanicus', 'Scipio', 'Trajan', 'Attila', 'Alexander', 'Pericles', 'Hannibal', 'Pyrrhus', 'Pompey', 'Crassus', 'Octavian', 'Nero', 'Marcus'];
            $added = 0;

            for ($i = 0; $i < $botCount; $i++) {
                $botName = 'Bot_' . $names[array_rand($names)] . '_' . rand(100, 999);
                $tribe = ($chosenTribe >= 1 && $chosenTribe <= 3) ? $chosenTribe : rand(1, 3);
                $aggr = ($chosenAggr === -1) ? rand(1, 4) : max(0, min(4, $chosenAggr));
                $uid = 90000 + rand(1000, 99999);

                // Ensure unique UID
                while (query("SELECT uid FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch()) {
                    $uid = 90000 + rand(1000, 99999);
                }

                query("INSERT INTO `{$prefix}user` (`uid`, `username`, `email`, `tribe`, `gold`, `silver`, `plus`, `tutorial`, `lastLogin`, `role`, `is_admin`, `is_bot`, `bot_aggression`, `bot_last_tick`) VALUES (?, ?, ?, ?, '500', 1000, ?, 100, ?, 'player', 0, 1, ?, 0)", [
                    $uid, $botName, strtolower($botName) . '@bot.local', $tribe, (string)(time() + 86400 * 30), time(), $aggr
                ]);

                // Determine sector for this bot: if 0, randomly distribute across all 4 sectors!
                $botSector = ($chosenSector >= 1 && $chosenSector <= 4) ? $chosenSector : ($i % 4 + 1);

                // Create village scattered across the sector/density
                $wid = getBestPosition($prefix, $botSector, $chosenDensity);
                createVillageComplete($prefix, $uid, $botName, $wid, $botName . "'ın Kalesi", rand(20, 80));

                // Boost village resources & capacity
                query("UPDATE `{$prefix}village` SET `wood`=5000, `clay`=5000, `iron`=5000, `crop`=5000, `maxstore`=10000, `maxcrop`=10000 WHERE `wid`=?", [$wid]);

                // Upgrade resource fields
                query("UPDATE `{$prefix}field` SET `level`=? WHERE `wid`=? AND `location`<=18", [rand(3, 6), $wid]);

                // Upgrade main building and add infrastructure (including Rally Point at 32)
                query("UPDATE `{$prefix}field` SET `type`=15, `level`=5 WHERE `wid`=? AND `location`=19", [$wid]);
                query("UPDATE `{$prefix}field` SET `type`=10, `level`=5 WHERE `wid`=? AND `location`=20", [$wid]);
                query("UPDATE `{$prefix}field` SET `type`=11, `level`=5 WHERE `wid`=? AND `location`=21", [$wid]);
                query("UPDATE `{$prefix}field` SET `type`=19, `level`=3 WHERE `wid`=? AND `location`=22", [$wid]);
                query("UPDATE `{$prefix}field` SET `type`=16, `level`=2 WHERE `wid`=? AND `location`=32", [$wid]);

                // Appropriate wall for tribe
                $wallType = ($tribe == 1) ? 31 : (($tribe == 2) ? 32 : 33);
                query("UPDATE `{$prefix}field` SET `type`=?, `level`=3 WHERE `wid`=? AND `location`=33", [$wallType, $wid]);

                // Properly add stationed troops in BOTH units and troop_stay tables
                $u1 = rand(40, 120) + ($aggr * 20);
                $u2 = rand(25, 70) + ($aggr * 10);
                $u3 = rand(10, 40) + ($aggr * 15);
                query("INSERT INTO `{$prefix}units` (`wid`, `u1`, `u2`, `u3`, `u4`, `u5`, `u6`, `u7`, `u8`, `u9`, `u10`, `u11`) VALUES (?, ?, ?, ?, 0, 0, 0, 0, 0, 0, 0, 0)", [
                    $wid, $u1, $u2, $u3
                ]);
                $unitRowId = $engine->sql->lastInsertId();
                query("INSERT INTO `{$prefix}troop_stay` (`wid`, `owner`, `unit`) VALUES (?, ?, ?)", [$wid, $uid, $unitRowId]);

                $added++;
            }
            $aggrLabels = BotAI::getAggressionLabels();
            $aggrText = ($chosenAggr === -1) ? 'Karma Saldırganlık' : ($aggrLabels[$chosenAggr] ?? 'Dengeli');
            flashMsg('success', "{$added} adet akıllı bot ({$aggrText}) oluşturuldu, haritaya dağıtıldı ve orduları konuşlandırıldı.");
            $redirect .= "&tab=bots";
            break;

        case 'save_bot_ai_config':
            require_once dirname(__FILE__) . '/../game/s1/engine/bot_ai.php';
            $cfg = [
                'bot_ai_enabled' => isset($_POST['bot_ai_enabled']),
                'bot_tick_interval' => max(10, min(600, (int)($_POST['bot_tick_interval'] ?? 30))),
                'default_aggression' => max(0, min(4, (int)($_POST['default_aggression'] ?? 2))),
                'bots_attack_players' => isset($_POST['bots_attack_players']),
                'bots_auto_build' => isset($_POST['bots_auto_build']),
                'bots_auto_train' => isset($_POST['bots_auto_train']),
                'bots_auto_raid' => isset($_POST['bots_auto_raid']),
                'bots_auto_expand' => isset($_POST['bots_auto_expand']),
                'auto_robber_enabled' => isset($_POST['auto_robber_enabled']),
                'auto_robber_target' => max(1, min(100, (int)($_POST['auto_robber_target'] ?? 10))),
                'auto_robber_interval' => max(30, min(3600, (int)($_POST['auto_robber_interval'] ?? 180))),
                'auto_oasis_animals_enabled' => isset($_POST['auto_oasis_animals_enabled']),
                'auto_oasis_interval' => max(60, min(3600, (int)($_POST['auto_oasis_interval'] ?? 300))),
                'auto_natar_enabled' => isset($_POST['auto_natar_enabled']),
                'auto_natar_target' => max(1, min(50, (int)($_POST['auto_natar_target'] ?? 5))),
                'auto_natar_interval' => max(60, min(3600, (int)($_POST['auto_natar_interval'] ?? 300))),
            ];
            BotAI::saveConfig($prefix, $cfg);
            flashMsg('success', "Yapay Zeka (Bot AI) ve Dünya NPC Otomatik Ekleme ayarları kaydedildi!");
            $redirect .= "&tab=bots";
            break;

        case 'set_bot_aggression':
            $botUid = (int)($_POST['bot_uid'] ?? 0);
            $aggr = max(0, min(4, (int)($_POST['bot_aggression'] ?? 2)));
            if ($botUid > 0) {
                query("UPDATE `{$prefix}user` SET `bot_aggression`=? WHERE `uid`=? AND `is_bot`=1", [$aggr, $botUid]);
                flashMsg('success', "Bot #{$botUid} saldırganlık derecesi güncellendi.");
            }
            $redirect .= "&tab=bots";
            break;

        case 'bulk_bot_aggression':
            $aggr = (int)($_POST['bot_aggression'] ?? 2);
            if ($aggr === -1) {
                $botIds = query("SELECT `uid` FROM `{$prefix}user` WHERE `is_bot`=1")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($botIds as $bId) {
                    query("UPDATE `{$prefix}user` SET `bot_aggression`=? WHERE `uid`=?", [rand(1, 4), $bId]);
                }
                flashMsg('success', count($botIds) . " botun saldırganlık derecesi karma (1-4) olarak ayarlandı.");
            } else {
                $aggr = max(0, min(4, $aggr));
                $cnt = query("UPDATE `{$prefix}user` SET `bot_aggression`=? WHERE `is_bot`=1", [$aggr])->rowCount();
                flashMsg('success', "Tüm botların ({$cnt}) saldırganlık derecesi güncellendi.");
            }
            $redirect .= "&tab=bots";
            break;

        case 'delete_bot':
            $botUid = (int)($_POST['bot_uid'] ?? 0);
            if ($botUid === -1) {
                $botIds = query("SELECT `uid` FROM `{$prefix}user` WHERE `is_bot`=1")->fetchAll(PDO::FETCH_COLUMN);
            } else {
                $botIds = $botUid > 0 ? [$botUid] : [];
            }
            foreach ($botIds as $bId) {
                $vList = query("SELECT wid FROM `{$prefix}village` WHERE `owner`=?", [$bId])->fetchAll(PDO::FETCH_COLUMN);
                foreach ($vList as $vwid) {
                    query("DELETE FROM `{$prefix}field` WHERE `wid`=?", [$vwid]);
                    query("DELETE FROM `{$prefix}building` WHERE `wid`=?", [$vwid]);
                    query("DELETE FROM `{$prefix}troop_stay` WHERE `wid`=?", [$vwid]);
                    query("DELETE FROM `{$prefix}units` WHERE `wid`=?", [$vwid]);
                    query("DELETE FROM `{$prefix}village` WHERE `wid`=?", [$vwid]);
                }
                query("DELETE FROM `{$prefix}troop_move` WHERE `owner`=?", [$bId]);
                query("DELETE FROM `{$prefix}hero` WHERE `owner`=?", [$bId]);
                query("DELETE FROM `{$prefix}user` WHERE `uid`=? AND `is_bot`=1", [$bId]);
            }
            flashMsg('warning', count($botIds) . " adet bot ve tüm köyleri silindi.");
            $redirect .= "&tab=bots";
            break;

        case 'spawn_world_npcs':
            $npcType = $_POST['npc_type'] ?? 'robbers';
            $spawnCount = max(1, min(50, (int)($_POST['spawn_count'] ?? 5)));
            // Use lightweight standalone spawn logic directly with admin PDO
            if ($npcType === 'robbers') {
                $exists = query("SELECT uid FROM `{$prefix}user` WHERE `uid`=2")->fetchColumn();
                if (!$exists) {
                    query("INSERT INTO `{$prefix}user` (`uid`, `username`, `email`, `tribe`, `gold`, `silver`, `plus`, `tutorial`, `lastLogin`, `role`, `is_admin`) VALUES (2, 'Haydutlar', 'robber@npc.local', 2, '0', 0, '0', 100, ?, 'npc', 0)", [time()]);
                }
                $campNames = ['Haydut Kampı', 'Haydut Sığınağı', 'Karanlık İni', 'Soyguncu Karargahı', 'Eşkıya Kampı'];
                $spawned = 0;
                for ($i = 0; $i < $spawnCount; $i++) {
                    $tile = query("SELECT w.id FROM `{$prefix}world` w LEFT JOIN `{$prefix}village` v ON v.wid = w.id WHERE w.fieldtype > 0 AND w.oasistype = 0 AND v.wid IS NULL AND ABS(w.x) <= 40 AND ABS(w.y) <= 40 ORDER BY RAND() LIMIT 1")->fetchColumn();
                    if (!$tile) continue;
                    $loot = rand(3000, 12000);
                    createVillageComplete($prefix, 2, 'Haydutlar', $tile, $campNames[array_rand($campNames)] . ' #' . rand(10, 99), rand(15, 45));
                    query("UPDATE `{$prefix}village` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `maxstore`=25000, `maxcrop`=25000, `capitel`=0 WHERE `wid`=?", [$loot, $loot, $loot, $loot, $tile]);
                    query("INSERT INTO `{$prefix}units` (`wid`, `u1`, `u2`, `u3`, `u4`, `u5`, `u6`, `u7`, `u8`, `u9`, `u10`, `u11`) VALUES (?, ?, ?, ?, 0, 0, 0, 0, 0, 0, 0, 0)", [$tile, rand(15, 65), rand(10, 40), rand(5, 25)]);
                    $uidRow = $engine->sql->lastInsertId();
                    query("INSERT INTO `{$prefix}troop_stay` (`wid`, `owner`, `unit`) VALUES (?, 2, ?)", [$tile, $uidRow]);
                    $spawned++;
                }
                flashMsg('success', "{$spawned} adet Haydut Kampı (ganimet ve haydut ordusuyla birlikte) haritaya eklendi!");
            } elseif ($npcType === 'oases') {
                $oases = query("SELECT w.id, w.oasistype, w.bonus FROM `{$prefix}world` w LEFT JOIN `{$prefix}troop_stay` ts ON ts.wid = w.id WHERE w.oasistype > 0 AND ts.id IS NULL ORDER BY RAND() LIMIT " . (int)$spawnCount)->fetchAll(PDO::FETCH_ASSOC);
                $filled = 0;
                foreach ($oases as $o) {
                    $mult = ($o['bonus'] == '50') ? 2 : 1;
                    $u = array_fill(1, 11, 0);
                    $ot = (int)$o['oasistype'];
                    if ($ot == 1) { $u[1] = rand(8, 20) * $mult; $u[5] = rand(4, 12) * $mult; $u[6] = rand(2, 8) * $mult; }
                    elseif ($ot == 2) { $u[2] = rand(8, 18) * $mult; $u[5] = rand(4, 10) * $mult; $u[7] = rand(1, 5) * $mult; }
                    elseif ($ot == 3) { $u[1] = rand(6, 15) * $mult; $u[4] = rand(5, 14) * $mult; $u[6] = rand(3, 8) * $mult; }
                    else { $u[3] = rand(6, 16) * $mult; $u[8] = rand(2, 6) * $mult; if ($mult > 1) $u[9] = rand(1, 4); }
                    query("INSERT INTO `{$prefix}units` (`wid`,`u1`,`u2`,`u3`,`u4`,`u5`,`u6`,`u7`,`u8`,`u9`,`u10`,`u11`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)", [$o['id'], $u[1], $u[2], $u[3], $u[4], $u[5], $u[6], $u[7], $u[8], $u[9], $u[10], $u[11]]);
                    $uidRow = $engine->sql->lastInsertId();
                    query("INSERT INTO `{$prefix}troop_stay` (`wid`, `owner`, `unit`) VALUES (?, 0, ?)", [$o['id'], $uidRow]);
                    $filled++;
                }
                flashMsg('success', "{$filled} adet boş vaha yabani doğa hayvanlarıyla yeniden dolduruldu!");
            } elseif ($npcType === 'natars') {
                $exists = query("SELECT uid FROM `{$prefix}user` WHERE `uid`=3")->fetchColumn();
                if (!$exists) {
                    query("INSERT INTO `{$prefix}user` (`uid`, `username`, `email`, `tribe`, `gold`, `silver`, `plus`, `tutorial`, `lastLogin`, `role`, `is_admin`) VALUES (3, 'Natarlar', 'natar@npc.local', 5, '0', 0, '0', 100, ?, 'npc', 0)", [time()]);
                }
                $natarNames = ['Natar Kalesi', 'Kadim Natar Şehri', 'Natar Sığınağı', 'Natar Garnizonu', 'Natar Tapınağı'];
                $spawned = 0;
                for ($i = 0; $i < $spawnCount; $i++) {
                    $tile = query("SELECT w.id FROM `{$prefix}world` w LEFT JOIN `{$prefix}village` v ON v.wid = w.id WHERE w.fieldtype > 0 AND w.oasistype = 0 AND v.wid IS NULL AND ABS(w.x) <= 50 AND ABS(w.y) <= 50 ORDER BY RAND() LIMIT 1")->fetchColumn();
                    if (!$tile) continue;
                    $loot = rand(12000, 35000);
                    createVillageComplete($prefix, 3, 'Natarlar', $tile, $natarNames[array_rand($natarNames)] . ' #' . rand(10, 99), rand(80, 180));
                    query("UPDATE `{$prefix}village` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `maxstore`=50000, `maxcrop`=50000, `capitel`=0 WHERE `wid`=?", [$loot, $loot, $loot, $loot, $tile]);
                    query("UPDATE `{$prefix}field` SET `level`=? WHERE `wid`=? AND `location`<=18", [rand(5, 8), $tile]);
                    query("UPDATE `{$prefix}field` SET `type`=31, `level`=10 WHERE `wid`=? AND `location`=33", [$tile]);
                    query("INSERT INTO `{$prefix}units` (`wid`, `u1`, `u2`, `u3`, `u4`, `u5`, `u6`, `u7`, `u8`, `u9`, `u10`, `u11`) VALUES (?, ?, ?, ?, 0, ?, 0, 0, 0, 0, 0, 0)", [$tile, rand(80, 200), rand(60, 150), rand(40, 100), rand(20, 60)]);
                    $uidRow = $engine->sql->lastInsertId();
                    query("INSERT INTO `{$prefix}troop_stay` (`wid`, `owner`, `unit`) VALUES (?, 3, ?)", [$tile, $uidRow]);
                    $spawned++;
                }
                flashMsg('success', "{$spawned} adet Natar Köyü (garnizon ve ganimetle birlikte) haritaya eklendi!");
            }
            $redirect .= "&tab=bots";
            break;

        case 'update_resources':
            $wid = (int)$_POST['wid'];
            $wood = max(0, (float)$_POST['wood']);
            $clay = max(0, (float)$_POST['clay']);
            $iron = max(0, (float)$_POST['iron']);
            $crop = max(0, (float)$_POST['crop']);
            $maxstore = max(800, (float)$_POST['maxstore']);
            $maxcrop = max(800, (float)$_POST['maxcrop']);
            $maxstore = max($maxstore, $wood, $clay, $iron);
            $maxcrop = max($maxcrop, $crop);
            $pop = max(1, (int)$_POST['pop']);
            $cp = max(0, (float)$_POST['cp']);

            query("UPDATE `{$prefix}village` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `maxstore`=?, `maxcrop`=?, `pop`=?, `cp`=?, `lastupdate`=? WHERE `wid`=?", [
                $wood, $clay, $iron, $crop, $maxstore, $maxcrop, $pop, $cp, microtime(true), $wid
            ]);

            // Real-time notify via nodejs
            $v = query("SELECT * FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
            if ($v) {
                $cacheData = [
                    "name" => "Village:" . $wid,
                    "data" => [
                        "villageId" => (string)$wid,
                        "storage" => [
                            1 => (float)$wood,
                            2 => (float)$clay,
                            3 => (float)$iron,
                            4 => (float)$crop
                        ],
                        "storageCapacity" => [
                            1 => (float)$maxstore,
                            2 => (float)$maxstore,
                            3 => (float)$maxstore,
                            4 => (float)$maxcrop
                        ],
                        "population" => (int)$pop,
                    ]
                ];
                $msg = [
                    "cache" => [$cacheData],
                    "response" => [],
                    "serial" => time(),
                    "serialNo" => time(),
                    "ts" => round(microtime(true) * 1000),
                ];
                query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$v['owner'], json_encode($msg)]);
            }

            // Also update Gold & Silver if provided
            if (isset($_POST['gold']) || isset($_POST['silver'])) {
                $vOwner = query("SELECT `owner` FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetchColumn();
                if ($vOwner) {
                    $setClauses = [];
                    $setParams = [];
                    if (isset($_POST['gold'])) {
                        $setClauses[] = "`gold`=?";
                        $setParams[] = (string)max(0, (int)$_POST['gold']);
                    }
                    if (isset($_POST['silver'])) {
                        $setClauses[] = "`silver`=?";
                        $setParams[] = max(0, (int)$_POST['silver']);
                    }
                    if (!empty($setClauses)) {
                        $setParams[] = $vOwner;
                        query("UPDATE `{$prefix}user` SET " . implode(', ', $setClauses) . " WHERE `uid`=?", $setParams);

                        $pRow = query("SELECT `gold`, `silver` FROM `{$prefix}user` WHERE `uid`=?", [$vOwner])->fetch(PDO::FETCH_ASSOC);
                        $pMsg = [
                            "cache" => [[
                                "name" => "Player:" . $vOwner,
                                "data" => [
                                    "playerId" => (string)$vOwner,
                                    "gold" => (string)$pRow['gold'],
                                    "silver" => (int)$pRow['silver'],
                                ]
                            ]],
                            "response" => [],
                            "serial" => time(),
                            "serialNo" => time(),
                            "ts" => round(microtime(true) * 1000),
                        ];
                        query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$vOwner, json_encode($pMsg)]);
                    }
                }
            }

            flashMsg('success', "Köy kaynakları ve depo limitleri başarıyla güncellendi.");
            $redirect = "index.php?sid=" . $sid . "&tab=resources&wid=" . $wid . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'fill_resources':
            $wid = (int)$_POST['wid'];
            $v = query("SELECT maxstore, maxcrop, owner FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
            if ($v) {
                query("UPDATE `{$prefix}village` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `lastupdate`=? WHERE `wid`=?", [
                    $v['maxstore'], $v['maxstore'], $v['maxstore'], $v['maxcrop'], microtime(true), $wid
                ]);
                $cacheData = [
                    "name" => "Village:" . $wid,
                    "data" => [
                        "villageId" => (string)$wid,
                        "storage" => [
                            1 => (float)$v['maxstore'],
                            2 => (float)$v['maxstore'],
                            3 => (float)$v['maxstore'],
                            4 => (float)$v['maxcrop']
                        ],
                    ]
                ];
                $msg = [
                    "cache" => [$cacheData],
                    "response" => [],
                    "serial" => time(),
                    "serialNo" => time(),
                    "ts" => round(microtime(true) * 1000),
                ];
                query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$v['owner'], json_encode($msg)]);
                flashMsg('success', "Köyün tüm depoları maksimum seviyeye dolduruldu!");
            }
            $redirect = "index.php?sid=" . $sid . "&tab=resources&wid=" . $wid . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_super_pack':
            $wid = (int)$_POST['wid'];
            $targetRes = 100000;
            $targetCap = 150000;
            $v = query("SELECT * FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
            if ($v) {
                $newStore = max((float)$v['maxstore'], $targetCap);
                $newCrop = max((float)$v['maxcrop'], $targetCap);
                query("UPDATE `{$prefix}village` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `maxstore`=?, `maxcrop`=?, `lastupdate`=? WHERE `wid`=?", [
                    $targetRes, $targetRes, $targetRes, $targetRes, $newStore, $newCrop, microtime(true), $wid
                ]);
                $cacheData = [
                    "name" => "Village:" . $wid,
                    "data" => [
                        "villageId" => (string)$wid,
                        "storage" => [
                            1 => (float)$targetRes,
                            2 => (float)$targetRes,
                            3 => (float)$targetRes,
                            4 => (float)$targetRes
                        ],
                        "storageCapacity" => [
                            1 => (float)$newStore,
                            2 => (float)$newStore,
                            3 => (float)$newStore,
                            4 => (float)$newCrop
                        ]
                    ]
                ];
                $msg = [
                    "cache" => [$cacheData],
                    "response" => [],
                    "serial" => time(),
                    "serialNo" => time(),
                    "ts" => round(microtime(true) * 1000),
                ];
                query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$v['owner'], json_encode($msg)]);
                flashMsg('success', "🚀 Süper Admin Paketi uygulandı: 100.000 Her Kaynak yüklendi ve depolar 150.000 kapasiteye çıkarıldı!");
            }
            $redirect = "index.php?sid=" . $sid . "&tab=resources&wid=" . $wid . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_god_pack':
            $wid = (int)$_POST['wid'];
            $targetRes = 10000000; // 10 Million
            $targetCap = 20000000; // 20 Million
            $v = query("SELECT * FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
            if ($v) {
                query("UPDATE `{$prefix}village` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `maxstore`=?, `maxcrop`=?, `lastupdate`=? WHERE `wid`=?", [
                    $targetRes, $targetRes, $targetRes, $targetRes, $targetCap, $targetCap, microtime(true), $wid
                ]);

                // Also grant 50,000 Gold + 100,000 Silver + Plus account to the owner
                $ownerUid = $v['owner'];
                query("UPDATE `{$prefix}user` SET `gold`=`gold`+50000, `silver`=`silver`+100000, `plus`=?, `resBonus`=?, `cropBonus`=? WHERE `uid`=?", [
                    (string)(time() + 86400 * 365), (string)(time() + 86400 * 365), (string)(time() + 86400 * 365), $ownerUid
                ]);

                $pRow = query("SELECT `gold`, `silver` FROM `{$prefix}user` WHERE `uid`=?", [$ownerUid])->fetch(PDO::FETCH_ASSOC);

                $cacheVillage = [
                    "name" => "Village:" . $wid,
                    "data" => [
                        "villageId" => (string)$wid,
                        "storage" => [
                            1 => (float)$targetRes,
                            2 => (float)$targetRes,
                            3 => (float)$targetRes,
                            4 => (float)$targetRes
                        ],
                        "storageCapacity" => [
                            1 => (float)$targetCap,
                            2 => (float)$targetCap,
                            3 => (float)$targetCap,
                            4 => (float)$targetCap
                        ]
                    ]
                ];
                $cachePlayer = [
                    "name" => "Player:" . $ownerUid,
                    "data" => [
                        "playerId" => (string)$ownerUid,
                        "gold" => (string)$pRow['gold'],
                        "silver" => (int)$pRow['silver'],
                    ]
                ];
                $msg = [
                    "cache" => [$cacheVillage, $cachePlayer],
                    "response" => [],
                    "serial" => time(),
                    "serialNo" => time(),
                    "ts" => round(microtime(true) * 1000),
                ];
                query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$ownerUid, json_encode($msg)]);
                flashMsg('success', "👑 ADMIN MEGA GOD PAKETİ UYGULANDI! 10.000.000 Her Kaynak, 20.000.000 Depo, +50.000 Altın, +100.000 Gümüş ve 1 Yıllık Plus/Üretim Bonusu aktif edildi!");
            }
            $redirect = "index.php?sid=" . $sid . "&tab=resources&wid=" . $wid . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_add_gold':
            $wid = (int)$_POST['wid'];
            $addGold = max(0, (int)$_POST['add_gold']);
            $addSilver = max(0, (int)$_POST['add_silver']);
            $vOwner = query("SELECT `owner` FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetchColumn();
            if ($vOwner) {
                query("UPDATE `{$prefix}user` SET `gold`=`gold`+?, `silver`=`silver`+? WHERE `uid`=?", [$addGold, $addSilver, $vOwner]);
                $pRow = query("SELECT `gold`, `silver` FROM `{$prefix}user` WHERE `uid`=?", [$vOwner])->fetch(PDO::FETCH_ASSOC);
                $msg = [
                    "cache" => [[
                        "name" => "Player:" . $vOwner,
                        "data" => [
                            "playerId" => (string)$vOwner,
                            "gold" => (string)$pRow['gold'],
                            "silver" => (int)$pRow['silver'],
                        ]
                    ]],
                    "response" => [],
                    "serial" => time(),
                    "serialNo" => time(),
                    "ts" => round(microtime(true) * 1000),
                ];
                query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$vOwner, json_encode($msg)]);
                flashMsg('success', "💰 Hesaba +{$addGold} Altın ve +{$addSilver} Gümüş başarıyla eklendi!");
            }
            $redirect = "index.php?sid=" . $sid . "&tab=resources&wid=" . $wid . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'update_single_building':
            $wid = (int)$_POST['wid'];
            $location = (int)$_POST['location'];
            $type = (int)$_POST['type'];
            $vCapRow = query("SELECT `capitel` FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
            $isCap = !empty($vCapRow['capitel']);
            if ($type === 0) {
                $limitMax = 0;
            } elseif ($type <= 4) {
                $limitMax = $isCap ? 20 : 10;
            } elseif (in_array($type, [5, 6, 7, 8, 9], true)) {
                $limitMax = 5;
            } elseif ($type === 23) {
                $limitMax = 10;
            } elseif ($type === 40) {
                $limitMax = 100;
            } else {
                $limitMax = 20;
            }
            $level = min($limitMax, max(0, (int)$_POST['level']));

            query("UPDATE `{$prefix}field` SET `type`=?, `level`=?, `rubble`=0 WHERE `wid`=? AND `location`=?", [
                $type, $level, $wid, $location
            ]);
            flashMsg('success', "Konum {$location} binası güncellendi (Tür: {$type}, Seviye: {$level}).");
            $redirect .= "&tab=buildings&wid=" . $wid;
            break;

        case 'max_all_buildings':
            $wid = (int)$_POST['wid'];
            $vCapRow = query("SELECT `capitel` FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
            $isCap = !empty($vCapRow['capitel']);
            $maxResLvl = $isCap ? 20 : 10;
            query("UPDATE `{$prefix}field` SET `level`=?, `rubble`=0 WHERE `wid`=? AND `location`<=18", [$maxResLvl, $wid]);
            $interiorFields = query("SELECT `id`, `location`, `type` FROM `{$prefix}field` WHERE `wid`=? AND `location`>18 AND `type`>0", [$wid])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($interiorFields as $inf) {
                $t = (int)$inf['type'];
                if (in_array($t, [5, 6, 7, 8, 9], true)) $maxLvl = 5;
                elseif ($t === 23) $maxLvl = 10;
                elseif ($t === 40) $maxLvl = 100;
                else $maxLvl = 20;
                query("UPDATE `{$prefix}field` SET `level`=?, `rubble`=0 WHERE `id`=?", [$maxLvl, $inf['id']]);
            }
            flashMsg('success', "Köyün tüm kaynak alanları (Max {$maxResLvl}) ve merkez binaları köy statüsüne ve bina türünün azami seviyesine yükseltildi!");
            $redirect .= "&tab=buildings&wid=" . $wid;
            break;

        case 'finish_building_queue':
            $wid = (int)$_POST['wid'];
            $queues = query("SELECT * FROM `{$prefix}building` WHERE `wid`=?", [$wid])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($queues as $q) {
                query("UPDATE `{$prefix}field` SET `level`=`level`+1, `type`=? WHERE `wid`=? AND `location`=?", [
                    $q['type'], $wid, $q['location']
                ]);
            }
            query("DELETE FROM `{$prefix}building` WHERE `wid`=?", [$wid]);
            flashMsg('success', "Köydeki tüm devam eden inşaat kuyrukları anında tamamlandı!");
            $redirect .= "&tab=buildings&wid=" . $wid;
            break;

        case 'clear_rubble':
            $wid = (int)$_POST['wid'];
            query("UPDATE `{$prefix}field` SET `rubble`=0 WHERE `wid`=?", [$wid]);
            flashMsg('success', "Köydeki tüm molozlar temizlendi.");
            $redirect .= "&tab=buildings&wid=" . $wid;
            break;

        case 'update_troops':
            $wid = (int)$_POST['wid'];
            $u = [];
            for ($i = 1; $i <= 10; $i++) {
                $u["u{$i}"] = max(0, (int)($_POST["u{$i}"] ?? 0));
            }
            $exists = query("SELECT wid FROM `{$prefix}units` WHERE `wid`=?", [$wid])->fetch();
            if ($exists) {
                query("UPDATE `{$prefix}units` SET 
                    `u1`=?, `u2`=?, `u3`=?, `u4`=?, `u5`=?, 
                    `u6`=?, `u7`=?, `u8`=?, `u9`=?, `u10`=? WHERE `wid`=?", [
                    $u['u1'], $u['u2'], $u['u3'], $u['u4'], $u['u5'],
                    $u['u6'], $u['u7'], $u['u8'], $u['u9'], $u['u10'], $wid
                ]);
            } else {
                query("INSERT INTO `{$prefix}units` (`wid`, `u1`, `u2`, `u3`, `u4`, `u5`, `u6`, `u7`, `u8`, `u9`, `u10`) VALUES (?,?,?,?,?,?,?,?,?,?,?)", [
                    $wid, $u['u1'], $u['u2'], $u['u3'], $u['u4'], $u['u5'], $u['u6'], $u['u7'], $u['u8'], $u['u9'], $u['u10']
                ]);
            }
            flashMsg('success', "Köydeki konuşlu askeri birlikler güncellendi.");
            $redirect .= "&tab=troops&wid=" . $wid;
            break;

        case 'add_troops_pack':
            $wid = (int)$_POST['wid'];
            $amount = max(100, (int)$_POST['pack_amount']);
            $exists = query("SELECT wid FROM `{$prefix}units` WHERE `wid`=?", [$wid])->fetch();
            if ($exists) {
                query("UPDATE `{$prefix}units` SET `u1`=`u1`+?, `u2`=`u2`+?, `u3`=`u3`+?, `u4`=`u4`+?, `u5`=`u5`+? WHERE `wid`=?", [
                    $amount, $amount, round($amount/2), round($amount/3), round($amount/4), $wid
                ]);
            } else {
                query("INSERT INTO `{$prefix}units` (`wid`, `u1`, `u2`, `u3`, `u4`, `u5`, `u6`, `u7`, `u8`, `u9`, `u10`) VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, 0, 0)", [
                    $wid, $amount, $amount, round($amount/2), round($amount/3), round($amount/4)
                ]);
            }
            flashMsg('success', "+{$amount} ordu takviyesi başarıyla konuşlandırıldı!");
            $redirect .= "&tab=troops&wid=" . $wid;
            break;

        case 'check_coordinates':
            header('Content-Type: application/json; charset=utf-8');
            $targetX = isset($_REQUEST['x']) ? (int)$_REQUEST['x'] : null;
            $targetY = isset($_REQUEST['y']) ? (int)$_REQUEST['y'] : null;
            if ($targetX === null || $targetY === null || abs($targetX) > 70 || abs($targetY) > 70) {
                echo json_encode(['valid' => false, 'message' => 'Koordinatlar harita sınırları (-70 ile 70 arası) dışında!']);
                exit;
            }
            $targetWid = $targetX + 16384 + 32768 * ($targetY + 16384);
            $tile = query("SELECT * FROM `{$prefix}world` WHERE `id`=?", [$targetWid])->fetch(PDO::FETCH_ASSOC);
            if (!$tile) {
                echo json_encode(['valid' => false, 'message' => 'Bu koordinatta bir harita karesi bulunamadı.']);
                exit;
            }
            if (!empty($tile['oasistype'])) {
                echo json_encode(['valid' => false, 'is_oasis' => true, 'message' => "Bu koordinat bir VAHA karesidir (Tip: {$tile['oasistype']}). Köy ışınlanamaz."]);
                exit;
            }
            if ($tile['fieldtype'] === '0' || $tile['fieldtype'] === '') {
                echo json_encode(['valid' => false, 'message' => 'Bu koordinat yerleşilebilir bir vadi değildir (göl/dağ/boş).']);
                exit;
            }
            $occupant = query("SELECT v.wid, v.vname, v.town, v.capitel, u.username FROM `{$prefix}village` v LEFT JOIN `{$prefix}user` u ON v.owner=u.uid WHERE v.wid=?", [$targetWid])->fetch(PDO::FETCH_ASSOC);
            if ($occupant) {
                $occType = !empty($occupant['town']) ? 'Şehir' : 'Köy';
                echo json_encode([
                    'valid' => false,
                    'is_occupied' => true,
                    'occupant' => $occupant['username'],
                    'vname' => $occupant['vname'],
                    'message' => "DOLU! Bu koordinatta '{$occupant['username']}' oyuncusunun '{$occupant['vname']}' {$occType}i bulunuyor."
                ]);
                exit;
            }
            echo json_encode([
                'valid' => true,
                'wid' => $targetWid,
                'x' => $targetX,
                'y' => $targetY,
                'fieldtype' => $tile['fieldtype'],
                'message' => "Koordinat UYGUN! Boş vadi (Tarla tipi: {$tile['fieldtype']})."
            ]);
            exit;

        case 'teleport_village':
            $wid = (int)$_POST['wid'];
            $mode = isset($_POST['mode']) ? trim($_POST['mode']) : 'auto';
            $syncWorld = !empty($_POST['sync_world']);

            if ($wid === 0) {
                throw new Exception("Geçersiz köy seçimi!");
            }

            // Check existing village
            $village = query("SELECT v.*, u.username, u.uid FROM `{$prefix}village` v LEFT JOIN `{$prefix}user` u ON v.owner = u.uid WHERE v.wid = ?", [$wid])->fetch(PDO::FETCH_ASSOC);
            if (!$village) {
                throw new Exception("Köy bulunamadı (WID: {$wid})!");
            }

            $oldTile = query("SELECT * FROM `{$prefix}world` WHERE `id` = ?", [$wid])->fetch(PDO::FETCH_ASSOC);
            $oldXY = $engine->world->id2xy($wid);
            $oldX = $oldTile ? (int)$oldTile['x'] : (int)$oldXY[0];
            $oldY = $oldTile ? (int)$oldTile['y'] : (int)$oldXY[1];
            $oldFieldtype = ($oldTile && !empty($oldTile['fieldtype'])) ? $oldTile['fieldtype'] : '4446';

            $targetWid = 0;
            $targetX = 0;
            $targetY = 0;
            $targetFieldtype = '';

            if ($mode === 'manual') {
                if (!isset($_POST['target_x']) || !isset($_POST['target_y']) || $_POST['target_x'] === '' || $_POST['target_y'] === '') {
                    throw new Exception("Lütfen hedef X ve Y koordinatlarını eksiksiz giriniz!");
                }
                $targetX = (int)$_POST['target_x'];
                $targetY = (int)$_POST['target_y'];

                if (abs($targetX) > 70 || abs($targetY) > 70) {
                    throw new Exception("Koordinatlar harita sınırları (-70 ile 70 arası) dışında!");
                }

                $targetWid = $targetX + 16384 + 32768 * ($targetY + 16384);

                if ($targetWid === $wid) {
                    throw new Exception("Köy zaten şu anda bu koordinatta ({$targetX} | {$targetY}) bulunuyor!");
                }

                // Verify target tile in world table
                $targetTile = query("SELECT * FROM `{$prefix}world` WHERE `id` = ?", [$targetWid])->fetch(PDO::FETCH_ASSOC);
                if (!$targetTile) {
                    throw new Exception("Hedef koordinat ({$targetX} | {$targetY}) haritada mevcut değil veya sınır dışı!");
                }

                if (!empty($targetTile['oasistype'])) {
                    throw new Exception("Hedef koordinat ({$targetX} | {$targetY}) bir VAHA karesidir! Köy vahaya ışınlanamaz.");
                }

                if ($targetTile['fieldtype'] === '0' || $targetTile['fieldtype'] === '') {
                    throw new Exception("Hedef koordinat ({$targetX} | {$targetY}) yerleşilebilir bir vadi değildir (çöl/dağ/su).");
                }

                // Check if tile is already occupied
                $occupant = query("SELECT v.wid, v.vname, v.town, u.username FROM `{$prefix}village` v LEFT JOIN `{$prefix}user` u ON v.owner = u.uid WHERE v.wid = ?", [$targetWid])->fetch(PDO::FETCH_ASSOC);
                if ($occupant) {
                    $occType = !empty($occupant['town']) ? 'Şehir' : 'Köy';
                    throw new Exception("Hedef koordinat ({$targetX} | {$targetY}) DOLU! Bu koordinatta '{$occupant['username']}' oyuncusunun '{$occupant['vname']}' {$occType}i bulunuyor.");
                }

                $targetFieldtype = $targetTile['fieldtype'];

            } else {
                // Automatic mode
                $sector = isset($_POST['auto_sector']) ? (int)$_POST['auto_sector'] : 0;
                $ftFilter = isset($_POST['auto_fieldtype']) ? trim($_POST['auto_fieldtype']) : 'same';

                $conditions = [
                    "`oasistype` = '0'",
                    "`fieldtype` != '0'",
                    "`fieldtype` != ''",
                    "`id` NOT IN (SELECT `wid` FROM `{$prefix}village`)",
                    "`id` != " . (int)$wid
                ];

                if ($ftFilter === 'same') {
                    if ($oldFieldtype) {
                        $conditions[] = "`fieldtype` = " . $engine->sql->quote($oldFieldtype);
                    }
                } elseif ($ftFilter !== 'any' && !empty($ftFilter)) {
                    $conditions[] = "`fieldtype` = " . $engine->sql->quote($ftFilter);
                }

                switch ($sector) {
                    case 1: $conditions[] = "(`x` < 0 AND `y` > 0)"; break; // NW (-|+)
                    case 2: $conditions[] = "(`x` > 0 AND `y` > 0)"; break; // NE (+|+)
                    case 3: $conditions[] = "(`x` > 0 AND `y` < 0)"; break; // SE (+|-)
                    case 4: $conditions[] = "(`x` < 0 AND `y` < 0)"; break; // SW (-|-)
                    case 5: $conditions[] = "(ABS(`x`) <= 25 AND ABS(`y`) <= 25)"; break; // Center
                    case 6: $conditions[] = "(ABS(`x`) > 40 OR ABS(`y`) > 40)"; break; // Outer ring
                }

                $whereSql = implode(' AND ', $conditions);
                $targetTile = query("SELECT * FROM `{$prefix}world` WHERE {$whereSql} ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);

                // Fallback without sector constraint if no tile found
                if (!$targetTile && ($sector > 0 || $ftFilter !== 'any')) {
                    $fallbackCond = [
                        "`oasistype` = '0'",
                        "`fieldtype` != '0'",
                        "`fieldtype` != ''",
                        "`id` NOT IN (SELECT `wid` FROM `{$prefix}village`)",
                        "`id` != " . (int)$wid
                    ];
                    $fallbackWhere = implode(' AND ', $fallbackCond);
                    $targetTile = query("SELECT * FROM `{$prefix}world` WHERE {$fallbackWhere} ORDER BY RAND() LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                }

                if (!$targetTile) {
                    throw new Exception("Haritada uygun boş vadi bulunamadı!");
                }

                $targetWid = (int)$targetTile['id'];
                $targetX = (int)$targetTile['x'];
                $targetY = (int)$targetTile['y'];
                $targetFieldtype = $targetTile['fieldtype'];
            }

            // Atomic database update
            $engine->sql->beginTransaction();
            try {
                // 1. Village main table
                query("UPDATE `{$prefix}village` SET `wid` = ? WHERE `wid` = ?", [$targetWid, $wid]);

                // 2. Expanded from relations
                query("UPDATE `{$prefix}village` SET `expandedfrom` = ? WHERE `expandedfrom` = ?", [$targetWid, $wid]);

                // 3. Resource fields and interior locations
                query("UPDATE `{$prefix}field` SET `wid` = ? WHERE `wid` = ?", [$targetWid, $wid]);

                // 4. Buildings
                query("UPDATE `{$prefix}building` SET `wid` = ? WHERE `wid` = ?", [$targetWid, $wid]);

                // 5. Units
                query("UPDATE `{$prefix}units` SET `wid` = ? WHERE `wid` = ?", [$targetWid, $wid]);

                // 6. Hero village assignment
                query("UPDATE `{$prefix}hero` SET `village` = ? WHERE `village` = ?", [$targetWid, $wid]);

                // 7. Stationed troops
                query("UPDATE `{$prefix}troop_stay` SET `wid` = ? WHERE `wid` = ?", [$targetWid, $wid]);

                // 8. Troop movements
                query("UPDATE `{$prefix}troop_move` SET `from` = ? WHERE `from` = ?", [$targetWid, $wid]);
                query("UPDATE `{$prefix}troop_move` SET `to` = ? WHERE `to` = ?", [$targetWid, $wid]);

                // 9. Training & queues
                query("UPDATE `{$prefix}tdata` SET `wid` = ? WHERE `wid` = ?", [$targetWid, $wid]);
                query("UPDATE `{$prefix}tqueue` SET `wid` = ? WHERE `wid` = ?", [$targetWid, $wid]);
                query("UPDATE `{$prefix}train` SET `wid` = ? WHERE `wid` = ?", [$targetWid, $wid]);

                // 10. Marketplace offers
                query("UPDATE `{$prefix}market` SET `wid` = ? WHERE `wid` = ?", [$targetWid, $wid]);

                // 11. Oasis assignments
                query("UPDATE `{$prefix}oasis_rank` SET `village` = ? WHERE `village` = ?", [$targetWid, $wid]);

                // 12. Sync world fieldtype if requested
                if ($syncWorld && !empty($oldFieldtype)) {
                    query("UPDATE `{$prefix}world` SET `fieldtype` = ? WHERE `id` = ?", [$oldFieldtype, $targetWid]);
                }

                // 13. Clean influence on old tile
                query("DELETE FROM `{$prefix}influence` WHERE `wid` = ?", [$wid]);

                $engine->sql->commit();
            } catch (Exception $dbEx) {
                $engine->sql->rollBack();
                throw new Exception("Işınlama sırasında veritabanı işlemi başarısız oldu: " . $dbEx->getMessage());
            }

            // Real-time update via nodejs
            $vOwner = (int)($village['owner'] ?? $village['uid'] ?? 0);
            if ($vOwner > 0) {
                $finalFt = ($syncWorld && !empty($oldFieldtype)) ? $oldFieldtype : ($targetFieldtype ?: $oldFieldtype);
                $msg = [
                    "cache" => [
                        [
                            "name" => "MapDetails:{$targetWid}",
                            "data" => ["resType" => $finalFt]
                        ],
                        [
                            "name" => "MapDetails:{$wid}",
                            "data" => ["resType" => $oldFieldtype]
                        ]
                    ],
                    "response" => [],
                    "serial" => time(),
                    "serialNo" => time(),
                    "ts" => round(microtime(true) * 1000),
                ];
                query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$vOwner, json_encode($msg)]);
            }

            $typeName = !empty($village['town']) ? 'Şehir' : 'Köy';
            $capSign = !empty($village['capitel']) ? ' [👑 Başkent]' : '';
            flashMsg('success', "🚀 <strong>" . htmlspecialchars($village['vname']) . "</strong> ({$typeName}{$capSign}) başarıyla <strong>({$oldX} | {$oldY})</strong> koordinatından <strong>({$targetX} | {$targetY})</strong> koordinatına ışınlandı!");
            $redirect = "index.php?sid=" . $sid . "&tab=teleport&wid=" . $targetWid . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_shop_general':
            include_once __DIR__ . '/../shop_config_helper.php';
            $shopCfg = loadShopConfig();
            $shopCfg['currency'] = trim($_POST['currency'] ?? 'TRY') ?: 'TRY';
            $shopCfg['currencyFormat'] = trim($_POST['currencyFormat'] ?? 'x ₺') ?: 'x ₺';
            $shopCfg['testMode'] = !empty($_POST['testMode']);
            saveShopConfig($shopCfg);
            flashMsg('success', 'Mağaza genel ayarları kaydedildi.');
            $redirect = "index.php?sid={$sid}&tab=shop&stab=providers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_shop_packages':
            include_once __DIR__ . '/../shop_config_helper.php';
            $shopCfg = loadShopConfig();
            $cdnBase = 'http://cdn.localtest.me/0.120.30/layout/images/payment';
            $pkgs = [];
            $names = $_POST['pkg_name'] ?? [];
            $namesI18n = $_POST['pkg_name_i18n'] ?? [];
            $golds = $_POST['pkg_gold'] ?? [];
            $origGolds = $_POST['pkg_orig_gold'] ?? [];
            $prices = $_POST['pkg_price'] ?? [];
            $savings = $_POST['pkg_savings'] ?? [];
            $tagsArr = $_POST['pkg_tag'] ?? [];
            $icons = $_POST['pkg_icon'] ?? [];
            $actives = $_POST['pkg_active'] ?? [];
            $keys = $_POST['pkg_key'] ?? [];
            $deletes = $_POST['pkg_delete'] ?? [];

            foreach ($names as $i => $nm) {
                if (!empty($deletes[$i])) continue;
                $i18nMap = [];
                if (isset($namesI18n[$i]) && is_array($namesI18n[$i])) {
                    foreach ($namesI18n[$i] as $lc => $lv) {
                        $lv = trim($lv);
                        if ($lv !== '') $i18nMap[$lc] = $lv;
                    }
                }
                $nm = $i18nMap['tr'] ?? ($i18nMap['en'] ?? trim($nm));
                if ($nm === '') continue;
                $gVal = max(1, (int)($golds[$i] ?? 100));
                $tag = trim($tagsArr[$i] ?? '');
                $icon = trim($icons[$i] ?? "{$cdnBase}/package_1.svg");
                $pkgs[] = [
                    'productId' => 1001 + count($pkgs),
                    'productKey' => trim($keys[$i] ?? '') ?: ('gold_' . (count($pkgs) + 1)),
                    'name' => $nm,
                    'name_i18n' => $i18nMap,
                    'gold' => $gVal,
                    'originalGold' => max(0, (int)($origGolds[$i] ?? 0)),
                    'price' => trim($prices[$i] ?? '49.99'),
                    'priceCurrency' => $shopCfg['currency'] ?? 'TRY',
                    'currencyFormat' => $shopCfg['currencyFormat'] ?? 'x ₺',
                    'goldSavingsPercent' => max(0, min(95, (int)($savings[$i] ?? 0))),
                    'tags' => $tag !== '' ? [$tag] : [],
                    'iconUrl' => $icon,
                    'bgUrl' => "{$cdnBase}/package_bg.svg",
                    'active' => !empty($actives[$i]),
                ];
            }
            // Optional new package
            if (!empty(trim($_POST['new_pkg_name'] ?? ''))) {
                $nTag = trim($_POST['new_pkg_tag'] ?? '');
                $pkgs[] = [
                    'productId' => 1001 + count($pkgs),
                    'productKey' => 'gold_' . (count($pkgs) + 1) . '_' . time(),
                    'name' => trim($_POST['new_pkg_name']),
                    'gold' => max(1, (int)($_POST['new_pkg_gold'] ?? 500)),
                    'originalGold' => max(0, (int)($_POST['new_pkg_orig_gold'] ?? 0)),
                    'price' => trim($_POST['new_pkg_price'] ?? '149.99'),
                    'priceCurrency' => $shopCfg['currency'] ?? 'TRY',
                    'currencyFormat' => $shopCfg['currencyFormat'] ?? 'x ₺',
                    'goldSavingsPercent' => max(0, min(95, (int)($_POST['new_pkg_savings'] ?? 0))),
                    'tags' => $nTag !== '' ? [$nTag] : [],
                    'iconUrl' => trim($_POST['new_pkg_icon'] ?? "{$cdnBase}/package_3.svg"),
                    'bgUrl' => "{$cdnBase}/package_bg.svg",
                    'active' => true,
                ];
            }
            $shopCfg['creditPackages'] = $pkgs;
            saveShopConfig($shopCfg);
            flashMsg('success', 'Altın paketleri başarıyla güncellendi.');
            $redirect = "index.php?sid={$sid}&tab=shop&stab=packages" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_shop_boosts':
            include_once __DIR__ . '/../shop_config_helper.php';
            $shopCfg = loadShopConfig();
            $bLocas = $_POST['boost_loca'] ?? [];
            $bLocasI18n = $_POST['boost_loca_i18n'] ?? [];
            $bPrices = $_POST['boost_price'] ?? [];
            $bDays = $_POST['boost_days'] ?? [];
            $bDiscounts = $_POST['boost_discount'] ?? [];
            $bActives = $_POST['boost_active'] ?? [];

            foreach ($shopCfg['boosts'] as $idx => &$b) {
                $k = $b['name'];
                if (isset($bPrices[$k])) {
                    $i18nMap = [];
                    if (isset($bLocasI18n[$k]) && is_array($bLocasI18n[$k])) {
                        foreach ($bLocasI18n[$k] as $lc => $lv) {
                            $lv = trim($lv);
                            if ($lv !== '') $i18nMap[$lc] = $lv;
                        }
                    }
                    if (!empty($i18nMap)) {
                        $b['nameLoca_i18n'] = $i18nMap;
                        $b['nameLoca'] = $i18nMap['tr'] ?? ($i18nMap['en'] ?? reset($i18nMap));
                    } elseif (isset($bLocas[$k])) {
                        $b['nameLoca'] = trim($bLocas[$k]);
                    }
                    $b['price'] = max(1, (int)$bPrices[$k]);
                    $b['durationDays'] = max(1, (int)($bDays[$k] ?? 7));
                    $b['priceDiscount'] = max(0, min(90, (int)($bDiscounts[$k] ?? 0)));
                    $b['active'] = !empty($bActives[$k]);
                }
            }
            unset($b);
            saveShopConfig($shopCfg);
            flashMsg('success', 'Güçlendirme (Boost) ayarları başarıyla güncellendi.');
            $redirect = "index.php?sid={$sid}&tab=shop&stab=boosts" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_shop_deals':
            include_once __DIR__ . '/../shop_config_helper.php';
            $shopCfg = loadShopConfig();
            $cdnBase = 'http://cdn.localtest.me/0.120.30/layout/images/payment';
            $dKeys = $_POST['deal_key'] ?? [];
            $dNames = $_POST['deal_name'] ?? [];
            $dNamesI18n = $_POST['deal_name_i18n'] ?? [];
            $dPrices = $_POST['deal_price'] ?? [];
            $dCurrs = $_POST['deal_currency'] ?? [];
            $dDiscounts = $_POST['deal_discount'] ?? [];
            $dLimits = $_POST['deal_limit'] ?? [];
            $dTags = $_POST['deal_tag'] ?? [];
            $dIcons = $_POST['deal_icon'] ?? [];
            $dActives = $_POST['deal_active'] ?? [];
            $dDeletes = $_POST['deal_delete'] ?? [];
            $dItemsJson = $_POST['deal_items_json'] ?? [];

            $existingByKey = [];
            foreach ($shopCfg['deals'] as $ed) {
                $existingByKey[$ed['productKey']] = $ed;
            }

            $dealsOut = [];
            foreach ($dKeys as $i => $dk) {
                if (!empty($dDeletes[$i])) continue;
                $dk = trim($dk);
                $i18nMap = [];
                if (isset($dNamesI18n[$i]) && is_array($dNamesI18n[$i])) {
                    foreach ($dNamesI18n[$i] as $lc => $lv) {
                        $lv = trim($lv);
                        if ($lv !== '') $i18nMap[$lc] = $lv;
                    }
                }
                $nm = $i18nMap['tr'] ?? ($i18nMap['en'] ?? trim($dNames[$i] ?? ''));
                if ($dk === '' || $nm === '') continue;
                $curr = ($dCurrs[$i] ?? 'Gold') === 'Gold' ? 'Gold' : ($shopCfg['currency'] ?? 'TRY');
                $tag = trim($dTags[$i] ?? '');
                $parsedItems = json_decode($dItemsJson[$i] ?? '', true);
                if (!is_array($parsedItems)) {
                    $parsedItems = $existingByKey[$dk]['items'] ?? [];
                }
                $dealRow = [
                    'productKey' => $dk,
                    'name' => $dk,
                    'nameLoca' => $nm,
                    'nameLoca_i18n' => $i18nMap,
                    'price' => $curr === 'Gold' ? max(1, (int)($dPrices[$i] ?? 50)) : trim($dPrices[$i] ?? '99.99'),
                    'priceCurrency' => $curr,
                    'currencyFormat' => $shopCfg['currencyFormat'] ?? 'x ₺',
                    'priceDiscount' => max(0, min(95, (int)($dDiscounts[$i] ?? 0))),
                    'limitation' => max(0, (int)($dLimits[$i] ?? 3)),
                    'tags' => $tag !== '' ? [$tag] : [],
                    'iconUrl' => trim($dIcons[$i] ?? "{$cdnBase}/deal_starter.svg"),
                    'bgUrl' => "{$cdnBase}/package_bg.svg",
                    'active' => !empty($dActives[$i]),
                    'items' => $parsedItems,
                ];
                foreach (['unlockCosmetics', 'randomCosmeticFrom', 'grantHalloweenBoostDays'] as $metaKey) {
                    if (!empty($existingByKey[$dk][$metaKey])) {
                        $dealRow[$metaKey] = $existingByKey[$dk][$metaKey];
                    }
                }
                $dealsOut[] = $dealRow;
            }

            // Optional new deal
            if (!empty(trim($_POST['new_deal_name'] ?? ''))) {
                $nCurr = ($_POST['new_deal_currency'] ?? 'Gold') === 'Gold' ? 'Gold' : ($shopCfg['currency'] ?? 'TRY');
                $nKey = 'deal_' . time();
                $nItems = [];
                if ((int)($_POST['new_deal_gold'] ?? 0) > 0) $nItems[] = ['key' => 'TK_I_GOLD', 'amount' => (int)$_POST['new_deal_gold']];
                if ((int)($_POST['new_deal_silver'] ?? 0) > 0) $nItems[] = ['key' => 'TK_I_SILVER', 'amount' => (int)$_POST['new_deal_silver']];
                if ((int)($_POST['new_deal_rolls'] ?? 0) > 0) $nItems[] = ['key' => 'TK_I_CARD_ROLLS', 'amount' => (int)$_POST['new_deal_rolls']];
                if ((int)($_POST['new_deal_finish'] ?? 0) > 0) $nItems[] = ['heroItemType' => 138, 'amount' => (int)$_POST['new_deal_finish']];
                if ((int)($_POST['new_deal_npc'] ?? 0) > 0) $nItems[] = ['heroItemType' => 139, 'amount' => (int)$_POST['new_deal_npc']];
                if ((int)($_POST['new_deal_ointment'] ?? 0) > 0) $nItems[] = ['heroItemType' => 112, 'amount' => (int)$_POST['new_deal_ointment']];
                if ((int)($_POST['new_deal_cage'] ?? 0) > 0) $nItems[] = ['heroItemType' => 119, 'amount' => (int)$_POST['new_deal_cage']];
                if (empty($nItems)) $nItems[] = ['key' => 'TK_I_SILVER', 'amount' => 2500];
                $nTag = trim($_POST['new_deal_tag'] ?? '');
                $dealsOut[] = [
                    'productKey' => $nKey,
                    'name' => $nKey,
                    'nameLoca' => trim($_POST['new_deal_name']),
                    'price' => $nCurr === 'Gold' ? max(1, (int)($_POST['new_deal_price'] ?? 60)) : trim($_POST['new_deal_price'] ?? '129.99'),
                    'priceCurrency' => $nCurr,
                    'currencyFormat' => $shopCfg['currencyFormat'] ?? 'x ₺',
                    'priceDiscount' => max(0, min(95, (int)($_POST['new_deal_discount'] ?? 25))),
                    'limitation' => max(0, (int)($_POST['new_deal_limit'] ?? 3)),
                    'tags' => $nTag !== '' ? [$nTag] : [],
                    'iconUrl' => trim($_POST['new_deal_icon'] ?? "{$cdnBase}/deal_starter.svg"),
                    'bgUrl' => "{$cdnBase}/package_bg.svg",
                    'active' => true,
                    'items' => $nItems,
                ];
            }

            $shopCfg['deals'] = $dealsOut;
            saveShopConfig($shopCfg);
            flashMsg('success', 'Muhteşem Teklifler başarıyla güncellendi.');
            $redirect = "index.php?sid={$sid}&tab=shop&stab=deals" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_shop_vip':
            include_once __DIR__ . '/../shop_config_helper.php';
            $shopCfg = loadShopConfig();
            $vipPresetMap = [
                'silver' => ['icon' => 'shop_feature_silver_large_illu', 'rewardType' => 'silver', 'heroItemType' => 0],
                'gold' => ['icon' => 'shop_feature_gold_large_illu', 'rewardType' => 'gold', 'heroItemType' => 0],
                'finishImmediately' => ['icon' => 'shop_feature_item138_large_illu', 'rewardType' => 'heroItem', 'heroItemType' => 138],
                'npcTrader' => ['icon' => 'shop_feature_item139_large_illu', 'rewardType' => 'heroItem', 'heroItemType' => 139],
                'ointment' => ['icon' => 'shop_feature_item112_large_illu', 'rewardType' => 'heroItem', 'heroItemType' => 112],
                'cage' => ['icon' => 'shop_feature_item119_large_illu', 'rewardType' => 'heroItem', 'heroItemType' => 119],
                'small_bandage' => ['icon' => 'shop_feature_item117_large_illu', 'rewardType' => 'heroItem', 'heroItemType' => 117],
                'book' => ['icon' => 'shop_feature_item115_large_illu', 'rewardType' => 'heroItem', 'heroItemType' => 115],
                'water_bucket' => ['icon' => 'shop_feature_item114_large_illu', 'rewardType' => 'heroItem', 'heroItemType' => 114],
            ];

            $vIds = $_POST['vip_id'] ?? [];
            $vNames = $_POST['vip_name'] ?? [];
            $vLabels = $_POST['vip_label'] ?? [];
            $vCurrs = $_POST['vip_currency'] ?? [];
            $vPrices = $_POST['vip_price'] ?? [];
            $vAmounts = $_POST['vip_amount'] ?? [];
            $vLimits = $_POST['vip_limit'] ?? [];
            $vPrests = $_POST['vip_prestige'] ?? [];
            $vFeats = $_POST['vip_featured'] ?? [];
            $vActives = $_POST['vip_active'] ?? [];
            $vDeletes = $_POST['vip_delete'] ?? [];

            $vipOut = [];
            foreach ($vIds as $i => $vid) {
                if (!empty($vDeletes[$i])) continue;
                $vType = $vNames[$i] ?? 'silver';
                $preset = $vipPresetMap[$vType] ?? $vipPresetMap['silver'];
                $curr = in_array($vCurrs[$i] ?? 'gold', ['gold', 'silver', 'free']) ? $vCurrs[$i] : 'gold';
                $vipOut[] = [
                    'id' => trim($vid) ?: ('vip_' . $i . '_' . time()),
                    'name' => $vType,
                    'label' => trim($vLabels[$i] ?? $vType),
                    'featured' => !empty($vFeats[$i]),
                    'currency' => $curr,
                    'price' => $curr === 'free' ? 0 : max(0, (int)($vPrices[$i] ?? 0)),
                    'limitation' => max(1, (int)($vLimits[$i] ?? 5)),
                    'minPrestigeLvl' => max(0, (int)($vPrests[$i] ?? 0)),
                    'minPrestige' => max(0, (int)($vPrests[$i] ?? 0)) * 25,
                    'icon' => $preset['icon'],
                    'rewardType' => $preset['rewardType'],
                    'heroItemType' => $preset['heroItemType'],
                    'amount' => max(1, (int)($vAmounts[$i] ?? 1)),
                    'active' => !empty($vActives[$i]),
                ];
            }

            // Optional new VIP offer
            if (!empty(trim($_POST['new_vip_label'] ?? ''))) {
                $nt = $_POST['new_vip_name'] ?? 'silver';
                $preset = $vipPresetMap[$nt] ?? $vipPresetMap['silver'];
                $nc = in_array($_POST['new_vip_currency'] ?? 'gold', ['gold', 'silver', 'free']) ? $_POST['new_vip_currency'] : 'gold';
                $vipOut[] = [
                    'id' => 'vip_' . time(),
                    'name' => $nt,
                    'label' => trim($_POST['new_vip_label']),
                    'featured' => !empty($_POST['new_vip_featured']),
                    'currency' => $nc,
                    'price' => $nc === 'free' ? 0 : max(0, (int)($_POST['new_vip_price'] ?? 15)),
                    'limitation' => max(1, (int)($_POST['new_vip_limit'] ?? 5)),
                    'minPrestigeLvl' => max(0, (int)($_POST['new_vip_prestige'] ?? 0)),
                    'minPrestige' => max(0, (int)($_POST['new_vip_prestige'] ?? 0)) * 25,
                    'icon' => $preset['icon'],
                    'rewardType' => $preset['rewardType'],
                    'heroItemType' => $preset['heroItemType'],
                    'amount' => max(1, (int)($_POST['new_vip_amount'] ?? 5)),
                    'active' => true,
                ];
            }

            $shopCfg['vipOffers'] = $vipOut;
            saveShopConfig($shopCfg);
            flashMsg('success', 'VIP Mağaza teklifleri başarıyla güncellendi.');
            $redirect = "index.php?sid={$sid}&tab=shop&stab=vip" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_shop_providers':
            include_once __DIR__ . '/../shop_config_helper.php';
            $shopCfg = loadShopConfig();
            $cdnBase = 'http://cdn.localtest.me/0.120.30/layout/images/payment';
            $pCodes = $_POST['prov_code'] ?? [];
            $pNames = $_POST['prov_name'] ?? [];
            $pIcons = $_POST['prov_icon'] ?? [];
            $pStats = $_POST['prov_status'] ?? [];
            $pDurs = $_POST['prov_duration'] ?? [];
            $pActives = $_POST['prov_active'] ?? [];
            $pDeletes = $_POST['prov_delete'] ?? [];

            $provs = [];
            foreach ($pCodes as $i => $pc) {
                if (!empty($pDeletes[$i])) continue;
                $pc = trim($pc);
                $pn = trim($pNames[$i] ?? '');
                if ($pc === '' || $pn === '') continue;
                $provs[] = [
                    'code' => $pc,
                    'name' => $pn,
                    'icon' => trim($pIcons[$i] ?? "{$cdnBase}/creditcard.svg"),
                    'status' => ($pStats[$i] ?? 'online') === 'online' ? 'online' : 'maintenance',
                    'transactionDuration' => trim($pDurs[$i] ?? 'Anında'),
                    'active' => !empty($pActives[$i]),
                ];
            }
            if (!empty(trim($_POST['new_prov_name'] ?? ''))) {
                $ncode = preg_replace('/[^a-z0-9_]/i', '', strtolower(trim($_POST['new_prov_code'] ?? 'custom_' . time())));
                $provs[] = [
                    'code' => $ncode ?: ('prov_' . time()),
                    'name' => trim($_POST['new_prov_name']),
                    'icon' => trim($_POST['new_prov_icon'] ?? "{$cdnBase}/creditcard.svg"),
                    'status' => 'online',
                    'transactionDuration' => trim($_POST['new_prov_duration'] ?? 'Anında'),
                    'active' => true,
                ];
            }
            $shopCfg['providers'] = $provs;
            saveShopConfig($shopCfg);
            flashMsg('success', 'Ödeme yöntemleri başarıyla güncellendi.');
            $redirect = "index.php?sid={$sid}&tab=shop&stab=providers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_shop_vouchers':
            include_once __DIR__ . '/../shop_config_helper.php';
            $shopCfg = loadShopConfig();
            $vCodes = $_POST['v_code'] ?? [];
            $vGolds = $_POST['v_gold'] ?? [];
            $vSilvers = $_POST['v_silver'] ?? [];
            $vActives = $_POST['v_active'] ?? [];
            $vDeletes = $_POST['v_delete'] ?? [];

            $vouchers = [];
            foreach ($vCodes as $i => $vc) {
                if (!empty($vDeletes[$i])) continue;
                $vc = strtoupper(trim($vc));
                if ($vc === '') continue;
                $vouchers[] = [
                    'code' => $vc,
                    'gold' => max(0, (int)($vGolds[$i] ?? 0)),
                    'silver' => max(0, (int)($vSilvers[$i] ?? 0)),
                    'maxUses' => 100,
                    'active' => !empty($vActives[$i]),
                ];
            }
            if (!empty(trim($_POST['new_v_code'] ?? ''))) {
                $vouchers[] = [
                    'code' => strtoupper(trim($_POST['new_v_code'])),
                    'gold' => max(0, (int)($_POST['new_v_gold'] ?? 50)),
                    'silver' => max(0, (int)($_POST['new_v_silver'] ?? 0)),
                    'maxUses' => 100,
                    'active' => true,
                ];
            }
            $shopCfg['vouchers'] = $vouchers;
            saveShopConfig($shopCfg);
            flashMsg('success', 'Kupon kodları başarıyla güncellendi.');
            $redirect = "index.php?sid={$sid}&tab=shop&stab=providers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'reset_shop_defaults':
            include_once __DIR__ . '/../shop_config_helper.php';
            saveShopConfig(getDefaultShopConfig());
            flashMsg('info', 'Mağaza ayarları varsayılan paketlere sıfırlandı.');
            $redirect = "index.php?sid={$sid}&tab=shop&stab=deals" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_bank_accounts':
            include_once __DIR__ . '/../shop_config_helper.php';
            $shopCfg = loadShopConfig();
            $bNames = $_POST['bank_name'] ?? [];
            $bHolders = $_POST['bank_holder'] ?? [];
            $bIbans = $_POST['bank_iban'] ?? [];
            $bBranches = $_POST['bank_branch'] ?? [];
            $bActives = $_POST['bank_active'] ?? [];
            $bDeletes = $_POST['bank_delete'] ?? [];
            $accounts = [];
            foreach ($bNames as $i => $bn) {
                if (!empty($bDeletes[$i])) continue;
                $bn = trim((string)$bn);
                $ib = trim((string)($bIbans[$i] ?? ''));
                $ah = trim((string)($bHolders[$i] ?? ''));
                if ($bn === '' || $ib === '') continue;
                $accounts[] = [
                    'id' => 'bank_' . (count($accounts) + 1),
                    'bankName' => $bn,
                    'accountHolder' => $ah,
                    'iban' => $ib,
                    'branch' => trim((string)($bBranches[$i] ?? '')),
                    'active' => !empty($bActives[$i]),
                ];
            }
            $newBn = trim((string)($_POST['new_bank_name'] ?? ''));
            $newIb = trim((string)($_POST['new_bank_iban'] ?? ''));
            if ($newBn !== '' && $newIb !== '') {
                $accounts[] = [
                    'id' => 'bank_' . (count($accounts) + 1),
                    'bankName' => $newBn,
                    'accountHolder' => trim((string)($_POST['new_bank_holder'] ?? '')),
                    'iban' => $newIb,
                    'branch' => trim((string)($_POST['new_bank_branch'] ?? '')),
                    'active' => true,
                ];
            }
            $shopCfg['bankAccounts'] = $accounts;
            saveShopConfig($shopCfg);
            flashMsg('success', 'Banka hesapları başarıyla kaydedildi.');
            $redirect = "index.php?sid={$sid}&tab=shop&stab=providers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'approve_bank_transfer':
            include_once __DIR__ . '/../shop_config_helper.php';
            ensureBankTransferTable();
            $btId = (int)($_POST['transfer_id'] ?? 0);
            $adminNote = trim((string)($_POST['admin_note'] ?? ''));
            if ($btId > 0) {
                $btRow = query("SELECT * FROM `global_bank_transfers` WHERE `id`=? LIMIT 1", [$btId])->fetch(PDO::FETCH_ASSOC);
                if ($btRow && ($btRow['status'] ?? '') === 'pending') {
                    $adminUser = $_SESSION['admin_username'] ?? ($_SESSION['lobby_username'] ?? 'Admin');
                    $now = time();
                    $upd = query("UPDATE `global_bank_transfers` SET `status`='approved', `admin_note`=?, `processed_at`=?, `processed_by`=? WHERE `id`=? AND `status`='pending'", [
                        $adminNote, $now, $adminUser, $btId
                    ]);
                    if ($upd->rowCount() > 0) {
                        $tPrefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($btRow['prefix'] ?? $prefix));
                        $srvRow = query("SELECT `prefix` FROM `global_server_data` WHERE `sid`=? LIMIT 1", [(int)$btRow['sid']])->fetch(PDO::FETCH_ASSOC);
                        if ($srvRow && !empty($srvRow['prefix'])) {
                            $tPrefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$srvRow['prefix']);
                        }
                        $tUid = (int)$btRow['uid'];
                        $goldAdd = max(0, (int)$btRow['gold_amount']);
                        $uCur = query("SELECT `gold`, `silver` FROM `{$tPrefix}user` WHERE `uid`=? LIMIT 1", [$tUid])->fetch(PDO::FETCH_ASSOC);
                        if ($uCur) {
                            $newGold = (int)$uCur['gold'] + $goldAdd;
                            query("UPDATE `{$tPrefix}user` SET `gold`=? WHERE `uid`=?", [(string)$newGold, $tUid]);
                            recordShopPurchase($tPrefix, $tUid, 'banktransfer', $btRow['product_key'], $btRow['price'], $btRow['currency']);
                            $pMsg = [
                                "cache" => [[
                                    "name" => "Player:" . $tUid,
                                    "data" => ["playerId" => (string)$tUid, "gold" => (string)$newGold, "silver" => (int)$uCur['silver']]
                                ]],
                                "response" => [],
                                "ignoreSerial" => 1,
                                "serialNo" => $now,
                                "ts" => round(microtime(true) * 1000),
                            ];
                            @query("INSERT INTO `{$tPrefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$tUid, json_encode($pMsg)]);
                        }
                        try {
                            query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'approve_bank_transfer', ?, ?)", [
                                (int)$btRow['sid'], "Approved #{$btId}: UID {$tUid} ({$btRow['username']}) +{$goldAdd} Gold ({$btRow['price']} {$btRow['currency']})", $now
                            ]);
                        } catch (Throwable $e) {}
                        flashMsg('success', "Havale bildirimi #{$btId} onaylandı! <b>" . htmlspecialchars($btRow['username']) . "</b> hesabına <b>+{$goldAdd} Altın</b> yüklendi.");
                    }
                } else {
                    flashMsg('warning', "Havale bildirimi #{$btId} zaten işlenmiş veya bulunamadı.");
                }
            }
            $redirect = "index.php?sid={$sid}&tab=shop&stab=bank_transfers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'reject_bank_transfer':
            include_once __DIR__ . '/../shop_config_helper.php';
            ensureBankTransferTable();
            $btId = (int)($_POST['transfer_id'] ?? 0);
            $adminNote = trim((string)($_POST['admin_note'] ?? ''));
            if ($btId > 0) {
                $adminUser = $_SESSION['admin_username'] ?? ($_SESSION['lobby_username'] ?? 'Admin');
                $now = time();
                $upd = query("UPDATE `global_bank_transfers` SET `status`='rejected', `admin_note`=?, `processed_at`=?, `processed_by`=? WHERE `id`=? AND `status`='pending'", [
                    $adminNote, $now, $adminUser, $btId
                ]);
                if ($upd->rowCount() > 0) {
                    try {
                        query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'reject_bank_transfer', ?, ?)", [
                            $sid, "Rejected #{$btId}: {$adminNote}", $now
                        ]);
                    } catch (Throwable $e) {}
                    flashMsg('warning', "Havale bildirimi #{$btId} reddedildi.");
                } else {
                    flashMsg('warning', "Havale bildirimi #{$btId} zaten işlenmiş veya bulunamadı.");
                }
            }
            $redirect = "index.php?sid={$sid}&tab=shop&stab=bank_transfers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'save_announcement':
            $annId = isset($_POST['ann_id']) ? (int)$_POST['ann_id'] : 0;
            $title = trim($_POST['title']);
            $content = trim($_POST['content']);
            $active = isset($_POST['active']) ? 1 : 0;

            if ($annId > 0) {
                query("UPDATE `global_announcements` SET `title`=?, `content`=?, `active`=? WHERE `id`=?", [$title, $content, $active, $annId]);
                flashMsg('success', "Duyuru başarıyla güncellendi.");
            } else {
                query("INSERT INTO `global_announcements` (`title`, `content`, `active`, `created_at`) VALUES (?, ?, ?, ?)", [
                    $title, $content, $active, time()
                ]);
                flashMsg('success', "Yeni duyuru yayınlandı.");
            }
            $redirect .= "&tab=announcements";
            break;

        case 'toggle_announcement':
            $annId = (int)$_POST['ann_id'];
            $cur = query("SELECT active FROM `global_announcements` WHERE `id`=?", [$annId])->fetchColumn();
            $newAct = $cur ? 0 : 1;
            query("UPDATE `global_announcements` SET `active`=? WHERE `id`=?", [$newAct, $annId]);
            flashMsg('info', "Duyuru aktiflik durumu güncellendi: " . ($newAct ? 'Aktif' : 'Pasif'));
            $redirect .= "&tab=announcements";
            break;

        case 'delete_announcement':
            $annId = (int)$_POST['ann_id'];
            query("DELETE FROM `global_announcements` WHERE `id`=?", [$annId]);
            flashMsg('warning', "Duyuru silindi.");
            $redirect .= "&tab=announcements";
            break;

        case 'save_server':
            tk_ensure_server_country_columns($engine->sql);
            $newSid = isset($_POST['server_sid']) ? (int)$_POST['server_sid'] : 0;
            $name = trim($_POST['name'] ?? '');
            $tag = trim($_POST['tag'] ?? '');
            $country = tk_normalize_server_country($_POST['country'] ?? 'en');
            $regionRaw = trim((string)($_POST['region'] ?? ''));
            $region = $regionRaw !== '' ? preg_replace('/[^a-zA-Z0-9_-]/', '', $regionRaw) : tk_default_region_for_country($country);
            $folder = trim($_POST['folder'] ?? '');
            $prefixNew = trim($_POST['prefix'] ?? '');

            if ($prefixNew === '') {
                $nextNum = (int)query("SELECT COALESCE(MAX(sid), 0) + 1 FROM `global_server_data`")->fetchColumn();
                $prefixNew = 's' . max(2, $nextNum) . '_';
            }
            if (substr($prefixNew, -1) !== '_') {
                $prefixNew .= '_';
            }
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $prefixNew)) {
                throw new Exception("Geçersiz tablo öneki (Prefix)! Yalnızca harf, rakam ve alt çizgi (_) kullanın.");
            }
            $dirKey = rtrim($prefixNew, '_');
            if ($folder === '') {
                $folder = 'http://k' . $dirKey . '.localtest.me';
            }

            $speedWorld = max(1, (int)($_POST['speed_world'] ?? 10));
            $speedUnit = max(1, (int)($_POST['speed_unit'] ?? 10));
            $start = trim($_POST['start'] ?? '');
            $allowSignup = isset($_POST['allow_signup']) ? 1 : 0;
            $recommended = isset($_POST['recommended']) ? 1 : 0;

            $syncEngineTag = function($targetDirKey, $newTagVal) {
                $engPath = dirname(__FILE__) . '/../game/' . $targetDirKey . '/engine/engine.php';
                if (file_exists($engPath)) {
                    $engContent = file_get_contents($engPath);
                    $safeTag = str_replace(["'", "\\"], ["\\'", "\\\\"], $newTagVal);
                    $engContent = preg_replace("/define\s*\(\s*['\"]SERVER_TAG['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SERVER_TAG', '{$safeTag}');", $engContent);
                    @file_put_contents($engPath, $engContent);
                }
            };

            if ($newSid > 0) {
                query("UPDATE `global_server_data` SET `name`=?, `tag`=?, `country`=?, `region`=?, `folder`=?, `prefix`=?, `speed_world`=?, `speed_unit`=?, `start`=?, `allow_signup`=?, `recommended`=? WHERE `sid`=?", [
                    $name, $tag, $country, $region, $folder, $prefixNew, $speedWorld, $speedUnit, $start ?: time(), $allowSignup, $recommended, $newSid
                ]);
                $syncEngineTag($dirKey, $tag);
                flashMsg('success', "✅ <strong>" . htmlspecialchars($name) . "</strong> (#{$newSid}) sunucu bilgileri güncellendi.");
            } else {
                $wwPos = '[[0,0],[22,45],[50,0],[22,-45],[-22,45],[-50,0],[-22,-45]]';
                query("INSERT INTO `global_server_data` (`name`, `tag`, `country`, `region`, `folder`, `prefix`, `speed_world`, `speed_unit`, `multiple_hero_item`, `multiple_hero_resource`, `multiple_hero_speed`, `multiple_hero_power`, `multiple_storage`, `base_storage`, `plus_time`, `protection`, `start`, `natar`, `wwvillage`, `peace`, `genmap`, `maintenance`, `recommended`, `installed`, `ww_position`, `allow_signup`, `ended`, `end_time`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 1, 1, 1, 1, 800, '2592000', '259200', ?, 0, 1, '0', '0', 0, ?, 0, ?, 1, 0, 0)", [
                    $name, $tag, $country, $region, $folder, $prefixNew, $speedWorld, $speedUnit, $start ?: time(), $recommended, $wwPos
                ]);
                $createdSid = $engine->sql->lastInsertId();

                // Automatically create game/<dirKey> folder from game/s1 if missing
                $srcGameDir = dirname(__FILE__) . '/../game/s1';
                $dstGameDir = dirname(__FILE__) . '/../game/' . $dirKey;
                $folderCreated = false;
                if (is_dir($srcGameDir) && !is_dir($dstGameDir)) {
                    $copyRec = function($src, $dst) use (&$copyRec) {
                        @mkdir($dst, 0777, true);
                        $items = @scandir($src);
                        if (!$items) return;
                        foreach ($items as $item) {
                            if ($item === '.' || $item === '..') continue;
                            $sPath = $src . DIRECTORY_SEPARATOR . $item;
                            $dPath = $dst . DIRECTORY_SEPARATOR . $item;
                            if (is_dir($sPath)) {
                                $copyRec($sPath, $dPath);
                            } else {
                                @copy($sPath, $dPath);
                            }
                        }
                    };
                    $copyRec($srcGameDir, $dstGameDir);
                    $folderCreated = is_dir($dstGameDir);
                }
                $syncEngineTag($dirKey, $tag);

                $extraInfo = $folderCreated ? " Klasör (<code>game/{$dirKey}</code>) otomatik oluşturuldu." : "";
                flashMsg('success', "🌍 Yeni sunucu dünyası <strong>" . htmlspecialchars($name) . "</strong> (#{$createdSid}, önek: <code>{$prefixNew}</code>) eklendi!{$extraInfo} Şimdi 'Kur' butonuna basarak veritabanı tablolarını ve haritayı oluşturabilirsiniz.");
            }
            $redirect = "index.php?sid={$sid}&tab=servers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'close_server':
            $tSid = (int)($_POST['target_sid'] ?? 0);
            $srvRow = query("SELECT * FROM `global_server_data` WHERE `sid`=?", [$tSid])->fetch(PDO::FETCH_ASSOC);
            if (!$srvRow) throw new Exception("Sunucu bulunamadı!");
            query("UPDATE `global_server_data` SET `maintenance`=1, `allow_signup`=0 WHERE `sid`=?", [$tSid]);
            flashMsg('warning', "🔒 <strong>" . htmlspecialchars($srvRow['name']) . "</strong> (#{$tSid}) dünyası KAPATILDI (Bakım modu açık, yeni kayıtlar kapalı).");
            $redirect = "index.php?sid={$sid}&tab=servers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'open_server':
            $tSid = (int)($_POST['target_sid'] ?? 0);
            $srvRow = query("SELECT * FROM `global_server_data` WHERE `sid`=?", [$tSid])->fetch(PDO::FETCH_ASSOC);
            if (!$srvRow) throw new Exception("Sunucu bulunamadı!");
            query("UPDATE `global_server_data` SET `maintenance`=0, `ended`=0, `end_time`=0, `allow_signup`=1 WHERE `sid`=?", [$tSid]);
            flashMsg('success', "🟢 <strong>" . htmlspecialchars($srvRow['name']) . "</strong> (#{$tSid}) dünyası tekrar AÇILDI (Aktif & Kayıtlara Açık).");
            $redirect = "index.php?sid={$sid}&tab=servers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'end_server':
            $tSid = (int)($_POST['target_sid'] ?? 0);
            $srvRow = query("SELECT * FROM `global_server_data` WHERE `sid`=?", [$tSid])->fetch(PDO::FETCH_ASSOC);
            if (!$srvRow) throw new Exception("Sunucu bulunamadı!");
            $now = time();
            query("UPDATE `global_server_data` SET `ended`=1, `end_time`=?, `allow_signup`=0, `maintenance`=0 WHERE `sid`=?", [$now, $tSid]);

            // Notify online players in that world if nodejs table exists
            $tPrefix = $srvRow['prefix'];
            $hasNode = query("SHOW TABLES LIKE '{$tPrefix}nodejs'")->fetch();
            if ($hasNode) {
                $gwMsg = [
                    "cache" => [[
                        "name" => "Gameworld:",
                        "data" => [
                            "status" => 2,
                            "data" => [],
                            "messageTitle" => "Oyun Dünyası Sona Erdi",
                            "messageText" => "Bu oyun dünyası yönetici tarafından sonlandırılmıştır.",
                            "startTime" => (string)($srvRow['start'] ?: $now),
                            "worldWonderActivated" => 1,
                            "maintenance" => false,
                        ]
                    ]],
                    "response" => [],
                    "serial" => $now,
                    "serialNo" => $now,
                    "ts" => round(microtime(true) * 1000),
                ];
                query("INSERT INTO `{$tPrefix}nodejs` (`uid`, `data`) VALUES ('', ?)", [json_encode($gwMsg)]);
            }

            flashMsg('info', "🏁 <strong>" . htmlspecialchars($srvRow['name']) . "</strong> (#{$tSid}) dünyası BİTİRİLDİ! Kayıtlar kapatıldı ve dünya sonlandırıldı olarak işaretlendi.");
            $redirect = "index.php?sid={$sid}&tab=servers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'delete_server':
            $delSid = (int)($_POST['del_sid'] ?? 0);
            $dropTables = !empty($_POST['drop_tables']);
            if ($delSid == 1) {
                throw new Exception("Varsayılan ana sunucu (Server 1) silinemez! Sıfırlamak için 'Oyunu Sıfırla' sekmesini kullanın.");
            }
            $srvRow = query("SELECT * FROM `global_server_data` WHERE `sid`=?", [$delSid])->fetch(PDO::FETCH_ASSOC);
            if (!$srvRow) {
                throw new Exception("Silinecek sunucu bulunamadı!");
            }

            $delPrefix = trim($srvRow['prefix'] ?? '');
            $droppedCount = 0;

            if ($dropTables && $delPrefix !== '') {
                // Strict safety checks before dropping tables
                if (!preg_match('/^[a-zA-Z0-9_]+$/', $delPrefix)) {
                    throw new Exception("Güvenlik uyarısı: Geçersiz tablo öneki ({$delPrefix})!");
                }
                if (stripos($delPrefix, 'global') === 0 || stripos($delPrefix, 'admin') === 0) {
                    throw new Exception("Güvenlik uyarısı: Sistem tabloları (global_/admin_) silinemez!");
                }
                $sharedCount = (int)query("SELECT COUNT(*) FROM `global_server_data` WHERE `prefix`=? AND `sid`<>?", [$delPrefix, $delSid])->fetchColumn();
                if ($sharedCount > 0) {
                    throw new Exception("Güvenlik uyarısı: '{$delPrefix}' öneki başka bir sunucu tarafından da kullanılıyor, tablolar silinmedi!");
                }

                $likePattern = str_replace('_', '\\_', $delPrefix) . '%';
                $tables = query("SHOW TABLES LIKE '{$likePattern}'")->fetchAll(PDO::FETCH_COLUMN);
                $engine->sql->exec("SET FOREIGN_KEY_CHECKS = 0");
                foreach ($tables as $tbl) {
                    if (strpos($tbl, $delPrefix) === 0) {
                        $engine->sql->exec("DROP TABLE IF EXISTS `{$tbl}`");
                        $droppedCount++;
                    }
                }
                $engine->sql->exec("SET FOREIGN_KEY_CHECKS = 1");
            }

            query("DELETE FROM `global_server_data` WHERE `sid`=?", [$delSid]);

            $folderDeleted = false;
            if (!empty($_POST['drop_folder']) && $delPrefix !== '') {
                $dirKey = rtrim($delPrefix, '_');
                if ($dirKey !== '' && $dirKey !== 's1' && preg_match('/^[a-zA-Z0-9_-]+$/', $dirKey)) {
                    $targetDir = dirname(__FILE__) . '/../game/' . $dirKey;
                    if (is_dir($targetDir)) {
                        $delRec = function($dir) use (&$delRec) {
                            $items = @scandir($dir);
                            if (!$items) return;
                            foreach ($items as $item) {
                                if ($item === '.' || $item === '..') continue;
                                $p = $dir . DIRECTORY_SEPARATOR . $item;
                                is_dir($p) ? $delRec($p) : @unlink($p);
                            }
                            @rmdir($dir);
                        };
                        $delRec($targetDir);
                        $folderDeleted = !is_dir($targetDir);
                    }
                }
            }

            if ($dropTables) {
                $fNote = $folderDeleted ? " ve dünya klasörü" : "";
                flashMsg('warning', "🗑️ <strong>" . htmlspecialchars($srvRow['name']) . "</strong> (#{$delSid}) dünyası, veritabanındaki <strong>{$droppedCount} adet</strong> (<code>{$delPrefix}*</code>) tablo{$fNote} tamamen silindi!");
            } else {
                flashMsg('warning', "Sunucu kaydı (#{$delSid}) listeden silindi (veritabanı tabloları korundu).");
            }
            $redirect = "index.php?sid=1&tab=servers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'drop_orphan_prefix':
            $orphanPrefix = trim($_POST['orphan_prefix'] ?? '');
            if (!preg_match('/^s[0-9]+_$/', $orphanPrefix) || $orphanPrefix === 's1_') {
                throw new Exception("Geçersiz veya korumalı tablo öneki!");
            }
            $inUse = (int)query("SELECT COUNT(*) FROM `global_server_data` WHERE `prefix`=?", [$orphanPrefix])->fetchColumn();
            if ($inUse > 0) {
                throw new Exception("Bu önek hala aktif bir sunucu tarafından kullanılıyor!");
            }
            $likePattern = str_replace('_', '\\_', $orphanPrefix) . '%';
            $tables = query("SHOW TABLES LIKE '{$likePattern}'")->fetchAll(PDO::FETCH_COLUMN);
            $droppedCount = 0;
            $engine->sql->exec("SET FOREIGN_KEY_CHECKS = 0");
            foreach ($tables as $tbl) {
                if (strpos($tbl, $orphanPrefix) === 0) {
                    $engine->sql->exec("DROP TABLE IF EXISTS `{$tbl}`");
                    $droppedCount++;
                }
            }
            $engine->sql->exec("SET FOREIGN_KEY_CHECKS = 1");

            $dirKey = rtrim($orphanPrefix, '_');
            $targetDir = dirname(__FILE__) . '/../game/' . $dirKey;
            if (is_dir($targetDir) && $dirKey !== 's1') {
                $delRec = function($dir) use (&$delRec) {
                    $items = @scandir($dir);
                    if (!$items) return;
                    foreach ($items as $item) {
                        if ($item === '.' || $item === '..') continue;
                        $p = $dir . DIRECTORY_SEPARATOR . $item;
                        is_dir($p) ? $delRec($p) : @unlink($p);
                    }
                    @rmdir($dir);
                };
                $delRec($targetDir);
            }
            flashMsg('warning', "🗑️ Yetim kalan <code>{$orphanPrefix}*</code> önekli <strong>{$droppedCount} adet</strong> tablo ve klasörü temizlendi.");
            $redirect = "index.php?sid=1&tab=servers" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        // ==================== WORLD WONDER SCHEDULE & SPAWN ====================
        case 'save_ww_schedule':
            $targetSid = (int)($_POST['target_sid'] ?? 0);
            $wwMode = $_POST['ww_mode'] ?? 'days_from_start';
            $srvRow = query("SELECT * FROM `global_server_data` WHERE `sid`=?", [$targetSid])->fetch(PDO::FETCH_ASSOC);
            if ($srvRow) {
                $now = time();
                $srvStart = !empty($srvRow['start']) && is_numeric($srvRow['start']) ? (int)$srvRow['start'] : $now;
                if ($wwMode === 'exact_date') {
                    $dtStr = trim($_POST['ww_exact_date'] ?? '');
                    $ts = strtotime($dtStr);
                    if ($ts === false || $ts <= 0) {
                        throw new Exception("Geçersiz tarih/saat formatı!");
                    }
                    $daysCalc = max(0, (int)round(($ts - $srvStart) / 86400));
                    query("UPDATE `global_server_data` SET `ww_spawn_days`=?, `ww_spawn_at`=?, `ww_spawned`=0 WHERE `sid`=?", [$daysCalc, $ts, $targetSid]);
                    flashMsg('success', "🏛️ <strong>" . htmlspecialchars($srvRow['name']) . "</strong> Dünya Harikası çıkış tarihi <strong>" . date('d.m.Y H:i', $ts) . "</strong> olarak ayarlandı!");
                } elseif ($wwMode === 'days_from_now') {
                    $days = max(0, (int)($_POST['ww_days'] ?? 30));
                    $ts = $now + ($days * 86400);
                    $daysFromStart = max(0, (int)round(($ts - $srvStart) / 86400));
                    query("UPDATE `global_server_data` SET `ww_spawn_days`=?, `ww_spawn_at`=?, `ww_spawned`=0 WHERE `sid`=?", [$daysFromStart, $ts, $targetSid]);
                    flashMsg('success', "🏛️ <strong>" . htmlspecialchars($srvRow['name']) . "</strong> Dünya Harikası bugünden <strong>{$days} gün sonra</strong> (" . date('d.m.Y H:i', $ts) . ") çıkacak şekilde ayarlandı!");
                } else {
                    $days = max(1, (int)($_POST['ww_days'] ?? 111));
                    $ts = $srvStart + ($days * 86400);
                    query("UPDATE `global_server_data` SET `ww_spawn_days`=?, `ww_spawn_at`=?, `ww_spawned`=0 WHERE `sid`=?", [$days, $ts, $targetSid]);
                    flashMsg('success', "🏛️ <strong>" . htmlspecialchars($srvRow['name']) . "</strong> Dünya Harikası sunucu açılışından <strong>{$days} gün sonra</strong> (" . date('d.m.Y H:i', $ts) . ") çıkacak şekilde ayarlandı!");
                }
            }
            $redirect .= "&tab=servers";
            break;

        case 'spawn_ww_now':
            $targetSid = (int)($_POST['target_sid'] ?? 0);
            $srvRow = query("SELECT * FROM `global_server_data` WHERE `sid`=?", [$targetSid])->fetch(PDO::FETCH_ASSOC);
            if (!$srvRow) {
                throw new Exception("Sunucu bulunamadı!");
            }
            $tPref = $srvRow['prefix'];
            $hasTables = count(query("SHOW TABLES LIKE '" . str_replace('_', '\\_', $tPref) . "village'")->fetchAll(PDO::FETCH_COLUMN)) > 0;
            if (!$hasTables) {
                throw new Exception("Önce bu sunucu dünyasını kurmalısınız!");
            }
            // Ensure Natar NPC user (uid=3)
            $natarExists = query("SELECT `uid` FROM `{$tPref}user` WHERE `uid`=3")->fetchColumn();
            if (!$natarExists) {
                query("INSERT INTO `{$tPref}user` (`uid`, `username`, `email`, `tribe`, `gold`, `silver`, `plus`, `tutorial`, `lastLogin`, `role`, `is_admin`) VALUES (3, 'Natarlar', 'natar@npc.local', 5, '0', 0, '0', 100, ?, 'npc', 0)", [time()]);
            }
            $positions = json_decode($srvRow['ww_position'] ?? '[]', true);
            if (!is_array($positions) || empty($positions)) {
                $positions = [[0, 0], [22, 45], [50, 0], [22, -45], [-22, 45], [-50, 0], [-22, -45]];
            }
            $spawned = 0;
            foreach ($positions as $idx => $pos) {
                $x = (int)$pos[0];
                $y = (int)$pos[1];
                $wid = ($x + 16384) + 32768 * ($y + 16384);
                $exists = query("SELECT `wid` FROM `{$tPref}village` WHERE `wid`=?", [$wid])->fetchColumn();
                if ($exists) {
                    query("UPDATE `{$tPref}field` SET `type`=40, `level`=0 WHERE `wid`=? AND `location`=26", [$wid]);
                    $spawned++;
                    continue;
                }
                $wwName = 'Dünya Harikası #' . ($idx + 1);
                createVillageComplete($tPref, 3, 'Natarlar', $wid, $wwName, 250);
                query("UPDATE `{$tPref}village` SET `wood`=50000, `clay`=50000, `iron`=50000, `crop`=50000, `maxstore`=100000, `maxcrop`=100000, `capitel`=0 WHERE `wid`=?", [$wid]);
                query("UPDATE `{$tPref}field` SET `level`=8 WHERE `wid`=? AND `location`<=18", [$wid]);
                query("UPDATE `{$tPref}field` SET `type`=15, `level`=15 WHERE `wid`=? AND `location`=19", [$wid]);
                query("UPDATE `{$tPref}field` SET `type`=10, `level`=15 WHERE `wid`=? AND `location`=20", [$wid]);
                query("UPDATE `{$tPref}field` SET `type`=11, `level`=15 WHERE `wid`=? AND `location`=21", [$wid]);
                query("UPDATE `{$tPref}field` SET `type`=40, `level`=0 WHERE `wid`=? AND `location`=26", [$wid]);
                query("UPDATE `{$tPref}field` SET `type`=31, `level`=15 WHERE `wid`=? AND `location`=33", [$wid]);
                query("INSERT INTO `{$tPref}units` (`wid`, `u1`, `u2`, `u3`, `u4`, `u5`, `u6`, `u7`, `u8`, `u9`, `u10`, `u11`) VALUES (?, ?, ?, ?, 0, ?, 0, 0, 0, 0, 0, 0)", [
                    $wid, rand(300, 600), rand(250, 500), rand(150, 350), rand(100, 250)
                ]);
                $unitRowId = $engine->sql->lastInsertId();
                query("INSERT INTO `{$tPref}troop_stay` (`wid`, `owner`, `unit`) VALUES (?, 3, ?)", [$wid, $unitRowId]);
                $spawned++;
            }
            query("UPDATE `global_server_data` SET `ww_spawned`=1, `ww_spawn_at`=? WHERE `sid`=?", [time(), $targetSid]);
            // Broadcast activation event to online players
            try {
                $onlineUids = query("SELECT `uid` FROM `{$tPref}user` WHERE `online`=1")->fetchAll(PDO::FETCH_COLUMN);
                $payload = json_encode([
                    "event" => [],
                    "cache" => [["name" => "Gameworld:", "data" => ["status" => 0, "worldWonderActivated" => 1, "ended" => false]]],
                    "response" => [],
                    "ignoreSerial" => 1,
                    "ts" => time() * 1000
                ]);
                foreach ($onlineUids as $ouid) {
                    query("INSERT INTO `{$tPref}nodejs` (`uid`, `data`) VALUES (?, ?)", [$ouid, $payload]);
                }
            } catch (Throwable $e) {}

            flashMsg('success', "🏛️ <strong>" . htmlspecialchars($srvRow['name']) . "</strong> haritasına <strong>{$spawned} adet Dünya Harikası köyü</strong> (Natar garnizonları ile birlikte) HEMEN çıkarıldı!");
            $redirect .= "&tab=servers";
            break;

        // ==================== LIVE MOVEMENTS ====================
        case 'instant_movement':
            $moveId = (int)($_POST['move_id'] ?? 0);
            if ($moveId > 0) {
                query("UPDATE `{$prefix}troop_move` SET `end`=? WHERE `id`=?", [time() - 1, $moveId]);
                flashMsg('success', "Hareket #{$moveId} anında tamamlanacak şekilde zamanlandı.");
            }
            $redirect .= "&tab=movements";
            break;

        case 'cancel_movement':
            $moveId = (int)($_POST['move_id'] ?? 0);
            $mv = query("SELECT * FROM `{$prefix}troop_move` WHERE `id`=?", [$moveId])->fetch(PDO::FETCH_ASSOC);
            if ($mv) {
                if (in_array((int)$mv['type'], [3, 4, 5, 47])) {
                    query("UPDATE `{$prefix}troop_move` SET `from`=?, `to`=?, `type`=9, `start`=?, `end`=? WHERE `id`=?", [
                        $mv['to'], $mv['from'], time(), time() + 5, $moveId
                    ]);
                    flashMsg('info', "Hareket #{$moveId} iptal edilip 5 saniye içinde geri dönüşe alındı.");
                } else {
                    query("DELETE FROM `{$prefix}troop_move` WHERE `id`=?", [$moveId]);
                    flashMsg('warning', "Hareket #{$moveId} silindi.");
                }
            }
            $redirect .= "&tab=movements";
            break;

        // ==================== KINGDOMS ====================
        case 'update_kingdom':
            $kid = (int)($_POST['kid'] ?? 0);
            $tag = trim($_POST['tag'] ?? '');
            if ($kid > 0 && $tag !== '') {
                query("UPDATE `{$prefix}kingdom` SET `tag`=? WHERE `id`=?", [$tag, $kid]);
                flashMsg('success', "Krallık #{$kid} etiketi '{$tag}' olarak güncellendi.");
            }
            $redirect .= "&tab=kingdoms";
            break;

        case 'disband_kingdom':
            $kid = (int)($_POST['kid'] ?? 0);
            if ($kid > 0) {
                query("UPDATE `{$prefix}user` SET `kingdom`=0 WHERE `kingdom`=?", [$kid]);
                query("DELETE FROM `{$prefix}kingdom` WHERE `id`=?", [$kid]);
                flashMsg('warning', "Krallık #{$kid} dağıtıldı ve üyeleri serbest bırakıldı.");
            }
            $redirect .= "&tab=kingdoms";
            break;

        case 'assign_kingdom_member':
            $uid = (int)($_POST['uid'] ?? 0);
            $kid = (int)($_POST['kid'] ?? 0);
            if ($uid > 0) {
                query("UPDATE `{$prefix}user` SET `kingdom`=? WHERE `uid`=?", [$kid, $uid]);
                flashMsg('success', $kid > 0 ? "Oyuncu #{$uid} Krallık #{$kid}'e atandı." : "Oyuncu #{$uid} krallıktan çıkarıldı.");
            }
            $redirect .= "&tab=kingdoms";
            break;

        // ==================== AUCTIONS ====================
        case 'spawn_system_auctions':
            $count = max(1, min(30, (int)($_POST['spawn_count'] ?? 10)));
            // Popular Travian Kingdoms hero items (ointments, cages, scrolls, bandages, weapons/armor, champion tablets)
            $itemPool = [
                '4:1', '7:1', '16:1', '19:1', '22:1',
                '82:1', '85:1', '88:1', '112:20', '113:15', '114:1', '115:1', '116:1', '117:25', '118:15', '119:20',
                '162:5', '163:1', '164:1', '165:1'
            ];
            $now = time();
            for ($i = 0; $i < $count; $i++) {
                $itemSpec = $itemPool[array_rand($itemPool)];
                $startPrice = rand(100, 800);
                $endTime = $now + rand(1800, 21600);
                query("INSERT INTO `{$prefix}auction` (`owner`, `item`, `price`, `bid`, `bidder`, `start`, `end`) VALUES ('0', ?, ?, ?, 0, ?, ?)", [
                    $itemSpec, $startPrice, $startPrice, (string)$now, (string)$endTime
                ]);
            }
            flashMsg('success', "{$count} adet sistem kahraman eşyası Açık Artırma evine eklendi!");
            $redirect .= "&tab=auctions";
            break;

        case 'create_custom_auction':
            $itemType = max(1, (int)($_POST['item_type'] ?? 112));
            $itemAmount = max(1, min(1000, (int)($_POST['item_amount'] ?? 1)));
            $startPrice = max(10, (int)($_POST['start_price'] ?? 150));
            $durationHours = max(1, min(168, (int)($_POST['duration_hours'] ?? 6)));
            $now = time();
            $endTime = $now + ($durationHours * 3600);
            $itemSpec = $itemType . ':' . $itemAmount;
            query("INSERT INTO `{$prefix}auction` (`owner`, `item`, `price`, `bid`, `bidder`, `start`, `end`) VALUES ('0', ?, ?, ?, 0, ?, ?)", [
                $itemSpec, $startPrice, $startPrice, (string)$now, (string)$endTime
            ]);
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'create_custom_auction', ?, ?)", [$sid, "Created auction {$itemSpec} @ {$startPrice} silver for {$durationHours}h", $now]); } catch (Throwable $e) {}
            flashMsg('success', "Özel sistem müzayedesi oluşturuldu ({$itemSpec}, Başlangıç: {$startPrice} Gümüş, {$durationHours} saat)!");
            $redirect .= "&tab=auctions";
            break;

        case 'delete_auction':
            $aid = (int)($_POST['auction_id'] ?? 0);
            if ($aid > 0) {
                query("DELETE FROM `{$prefix}auction` WHERE `id`=?", [$aid]);
                flashMsg('warning', "Açık artırma #{$aid} silindi.");
            }
            $redirect .= "&tab=auctions";
            break;

        // ==================== SYSTEM & MAINTENANCE ====================
        case 'give_all_reward':
            $addGold = max(0, (int)($_POST['gold'] ?? 0));
            $addSilver = max(0, (int)($_POST['silver'] ?? 0));
            $addPlusDays = max(0, (int)($_POST['plus_days'] ?? 0));
            $excludeBots = isset($_POST['exclude_bots']);
            $where = $excludeBots ? "WHERE `uid` > 10 AND (`email` NOT LIKE '%@bot.local' AND `username` NOT LIKE 'Bot_%')" : "WHERE `uid` > 10";
            $users = query("SELECT `uid`, `gold`, `plus` FROM `{$prefix}user` {$where}")->fetchAll(PDO::FETCH_ASSOC);
            $now = time();
            foreach ($users as $u) {
                $newGold = (int)$u['gold'] + $addGold;
                $curPlus = (int)$u['plus'];
                $newPlus = $addPlusDays > 0 ? (max($now, $curPlus) + $addPlusDays * 86400) : $curPlus;
                query("UPDATE `{$prefix}user` SET `gold`=?, `silver`=`silver`+?, `plus`=? WHERE `uid`=?", [
                    (string)$newGold, $addSilver, (string)$newPlus, $u['uid']
                ]);
            }
            flashMsg('success', count($users) . " oyuncuya toplu ödül gönderildi (+{$addGold} Altın, +{$addSilver} Gümüş, +{$addPlusDays} gün Plus)!");
            $redirect .= "&tab=system";
            break;

        case 'system_maintenance_op':
            $op = $_POST['op'] ?? '';
            if ($op === 'clear_nodejs') {
                $c = query("DELETE FROM `{$prefix}nodejs`")->rowCount();
                flashMsg('success', "NodeJS bildirim kuyruğundan {$c} bekleyen kayıt temizlendi.");
            } elseif ($op === 'heal_heroes') {
                $c = query("UPDATE `{$prefix}hero` SET `dead`=0, `health`=100, `revive`=0")->rowCount();
                flashMsg('success', "{$c} kahraman diriltildi ve canları %100 yapıldı!");
            } elseif ($op === 'finish_builds') {
                $c = query("UPDATE `{$prefix}building` SET `timestamp`=? WHERE `queue` IN (1, 2)", [time() - 1])->rowCount();
                flashMsg('success', "Aktif {$c} inşaat emri anında tamamlanacak şekilde güncellendi!");
            } elseif ($op === 'flush_robbers') {
                $c = query("DELETE FROM `{$prefix}robber` WHERE `expire` > 0 AND `expire` < ?", [time()])->rowCount();
                flashMsg('success', "Süresi dolmuş {$c} haydut kaydı temizlendi.");
            }
            $redirect .= "&tab=system";
            break;

        // ==================== COMMUNITY PORTALS (FORUM / BLOG / WIKI / HELP) ====================
        case 'save_portal_modes':
            $settingsFile = dirname(__FILE__) . '/../site_settings.json';
            $siteSettings = file_exists($settingsFile) ? (json_decode(file_get_contents($settingsFile), true) ?: []) : [];
            $siteSettings['portal_modes'] = [
                'forum' => ($_POST['mode_forum'] ?? 'internal') === 'external' ? 'external' : 'internal',
                'blog' => ($_POST['mode_blog'] ?? 'internal') === 'external' ? 'external' : 'internal',
                'wiki' => ($_POST['mode_wiki'] ?? 'internal') === 'external' ? 'external' : 'internal',
                'help' => ($_POST['mode_help'] ?? 'internal') === 'external' ? 'external' : 'internal',
            ];
            if (isset($_POST['forum_url'])) $siteSettings['forum_url'] = trim($_POST['forum_url']);
            if (isset($_POST['social_blog'])) $siteSettings['social_blog'] = trim($_POST['social_blog']);
            if (isset($_POST['wiki_url'])) $siteSettings['wiki_url'] = trim($_POST['wiki_url']);
            if (isset($_POST['help_center_url'])) $siteSettings['help_center_url'] = trim($_POST['help_center_url']);
            file_put_contents($settingsFile, json_encode($siteSettings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            flashMsg('success', "Lobi Forum, Blog, Wiki ve Yardım Merkezi mod ve bağlantıları kaydedildi!");
            $redirect .= "&tab=community&sub=modes";
            break;

        case 'admin_chat_report_action':
            $rid = (int)($_POST['report_id'] ?? 0);
            $op = trim($_POST['op'] ?? '');
            $adminNote = trim($_POST['admin_note'] ?? '');
            if ($rid > 0) {
                if ($op === 'resolve') {
                    query("UPDATE `global_chat_reports` SET `status`='resolved', `admin_note`=?, `resolved_at`=? WHERE `id`=?", [$adminNote, time(), $rid]);
                    flashMsg('success', "Sohbet bildirimi #{$rid} çözüldü olarak işaretlendi.");
                } elseif ($op === 'dismiss') {
                    query("UPDATE `global_chat_reports` SET `status`='dismissed', `admin_note`=?, `resolved_at`=? WHERE `id`=?", [$adminNote, time(), $rid]);
                    flashMsg('info', "Sohbet bildirimi #{$rid} reddedildi / kapatıldı.");
                } elseif ($op === 'reopen') {
                    query("UPDATE `global_chat_reports` SET `status`='open', `resolved_at`=0 WHERE `id`=?", [$rid]);
                    flashMsg('warning', "Sohbet bildirimi #{$rid} tekrar açıldı.");
                } elseif ($op === 'delete') {
                    query("DELETE FROM `global_chat_reports` WHERE `id`=?", [$rid]);
                    flashMsg('warning', "Sohbet bildirimi #{$rid} silindi.");
                }
            }
            $redirect .= "&tab=chat_reports";
            break;

        case 'admin_forum_cat_save':
            $cid = (int)($_POST['cat_id'] ?? 0);
            $name = trim($_POST['name'] ?? '');
            $slugRaw = trim($_POST['slug'] ?? '');
            $desc = trim($_POST['description'] ?? '');
            $sortOrder = (int)($_POST['sort_order'] ?? 0);
            $adminOnly = isset($_POST['admin_only']) ? 1 : 0;
            $trMap = ['ç'=>'c','Ç'=>'c','ğ'=>'g','Ğ'=>'g','ı'=>'i','İ'=>'i','ö'=>'o','Ö'=>'o','ş'=>'s','Ş'=>'s','ü'=>'u','Ü'=>'u'];
            $slugBase = $slugRaw !== '' ? $slugRaw : $name;
            $slug = strtolower(preg_replace('/[^a-z0-9_-]+/i', '-', strtr($slugBase, $trMap)));
            $slug = trim($slug, '-');
            if ($name === '' || $slug === '') {
                flashMsg('danger', "Kategori adı boş olamaz.");
            } else {
                try {
                    if ($cid > 0) {
                        $oldRow = query("SELECT `slug` FROM `global_forum_categories` WHERE `id`=?", [$cid])->fetch(PDO::FETCH_ASSOC);
                        query(
                            "UPDATE `global_forum_categories` SET `slug`=?, `name`=?, `description`=?, `admin_only`=?, `sort_order`=? WHERE `id`=?",
                            [$slug, $name, $desc, $adminOnly, $sortOrder, $cid]
                        );
                        if ($oldRow && $oldRow['slug'] !== $slug) {
                            query("UPDATE `global_forum_topics` SET `category`=? WHERE `category`=?", [$slug, $oldRow['slug']]);
                        }
                        flashMsg('success', "Forum kategorisi \"{$name}\" güncellendi.");
                    } else {
                        query(
                            "INSERT INTO `global_forum_categories` (`slug`, `name`, `description`, `admin_only`, `sort_order`) VALUES (?, ?, ?, ?, ?)",
                            [$slug, $name, $desc, $adminOnly, $sortOrder]
                        );
                        flashMsg('success', "Yeni forum kategorisi \"{$name}\" eklendi.");
                    }
                } catch (Exception $e) {
                    flashMsg('danger', "Kategori kaydedilemedi (aynı slug/kod zaten mevcut olabilir): " . $e->getMessage());
                }
            }
            $redirect .= "&tab=community&sub=forum";
            break;

        case 'admin_forum_cat_delete':
            $cid = (int)($_POST['cat_id'] ?? 0);
            if ($cid > 0) {
                $totalCats = (int)query("SELECT COUNT(*) FROM `global_forum_categories`")->fetchColumn();
                if ($totalCats <= 1) {
                    flashMsg('danger', "En az 1 forum kategorisi bulunmalıdır, son kategori silinemez.");
                } else {
                    $delRow = query("SELECT `slug`, `name` FROM `global_forum_categories` WHERE `id`=?", [$cid])->fetch(PDO::FETCH_ASSOC);
                    if ($delRow) {
                        $fallback = query("SELECT `slug` FROM `global_forum_categories` WHERE `id`!=? ORDER BY `sort_order` ASC, `id` ASC LIMIT 1", [$cid])->fetch(PDO::FETCH_ASSOC);
                        $fallbackSlug = $fallback ? $fallback['slug'] : 'genel';
                        query("UPDATE `global_forum_topics` SET `category`=? WHERE `category`=?", [$fallbackSlug, $delRow['slug']]);
                        query("DELETE FROM `global_forum_categories` WHERE `id`=?", [$cid]);
                        flashMsg('warning', "Forum kategorisi \"{$delRow['name']}\" silindi. Bu kategorideki konular \"{$fallbackSlug}\" kategorisine taşındı.");
                    }
                }
            }
            $redirect .= "&tab=community&sub=forum";
            break;

        case 'admin_forum_save':
            $tid = (int)($_POST['topic_id'] ?? 0);
            $cat = trim($_POST['category'] ?? 'duyuru');
            $title = trim($_POST['title'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $pinned = isset($_POST['is_pinned']) ? 1 : 0;
            $imageUrl = trim($_POST['image_url'] ?? '');
            if (!empty($_FILES['image_file']['name']) && ($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                    $uploadDir = dirname(__DIR__) . '/lobby/uploads/forum';
                    if (!is_dir($uploadDir)) {
                        @mkdir($uploadDir, 0775, true);
                    }
                    $fname = 'forum_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
                    if (@move_uploaded_file($_FILES['image_file']['tmp_name'], $uploadDir . '/' . $fname)) {
                        $imageUrl = 'http://lobby.localtest.me/uploads/forum/' . $fname;
                    }
                }
            }
            if ($title !== '' && $content !== '') {
                $now = time();
                if ($tid > 0) {
                    query(
                        "UPDATE `global_forum_topics` SET `category`=?, `title`=?, `content`=?, `image_url`=?, `is_pinned`=?, `updated_at`=? WHERE `id`=?",
                        [$cat, $title, $content, $imageUrl !== '' ? $imageUrl : null, $pinned, $now, $tid]
                    );
                    flashMsg('success', "Forum konusu #{$tid} güncellendi.");
                } else {
                    query(
                        "INSERT INTO `global_forum_topics` (`category`, `title`, `content`, `image_url`, `author_uid`, `author_name`, `is_pinned`, `is_locked`, `views`, `created_at`, `updated_at`)
                         VALUES (?, ?, ?, ?, 1, 'Admin', ?, 0, 1, ?, ?)",
                        [$cat, $title, $content, $imageUrl !== '' ? $imageUrl : null, $pinned, $now, $now]
                    );
                    flashMsg('success', "Yeni forum konusu yayınlandı.");
                }
            }
            $redirect .= "&tab=community&sub=forum";
            break;

        case 'admin_forum_toggle':
            $tid = (int)($_POST['topic_id'] ?? 0);
            $field = ($_POST['field'] ?? '') === 'is_locked' ? 'is_locked' : 'is_pinned';
            if ($tid > 0) {
                query("UPDATE `global_forum_topics` SET `{$field}` = IF(`{$field}`=1, 0, 1) WHERE `id`=?", [$tid]);
                flashMsg('info', "Konu #{$tid} durumu güncellendi.");
            }
            $redirect .= "&tab=community&sub=forum";
            break;

        case 'admin_forum_delete':
            $tid = (int)($_POST['topic_id'] ?? 0);
            if ($tid > 0) {
                query("DELETE FROM `global_forum_replies` WHERE `topic_id`=?", [$tid]);
                query("DELETE FROM `global_forum_topics` WHERE `id`=?", [$tid]);
                flashMsg('warning', "Forum konusu #{$tid} ve yanıtları silindi.");
            }
            $redirect .= "&tab=community&sub=forum";
            break;

        case 'admin_blog_save':
            $bid = (int)($_POST['blog_id'] ?? 0);
            $title = trim($_POST['title'] ?? '');
            $summary = trim($_POST['summary'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $tag = trim($_POST['tag'] ?? 'Güncelleme');
            $active = isset($_POST['is_active']) ? 1 : 0;
            $imageUrl = trim($_POST['image_url'] ?? '');
            if (!empty($_FILES['image_file']['name']) && ($_FILES['image_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['image_file']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
                    $uploadDir = dirname(__DIR__) . '/lobby/uploads/blog';
                    if (!is_dir($uploadDir)) {
                        @mkdir($uploadDir, 0775, true);
                    }
                    $fname = 'blog_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
                    if (@move_uploaded_file($_FILES['image_file']['tmp_name'], $uploadDir . '/' . $fname)) {
                        $imageUrl = 'http://lobby.localtest.me/uploads/blog/' . $fname;
                    }
                }
            }
            if ($title !== '' && $content !== '') {
                if ($bid > 0) {
                    query("UPDATE `global_blog_posts` SET `title`=?, `summary`=?, `image_url`=?, `content`=?, `tag`=?, `is_active`=? WHERE `id`=?", [$title, $summary, $imageUrl !== '' ? $imageUrl : null, $content, $tag, $active, $bid]);
                    flashMsg('success', "Blog yazısı güncellendi.");
                } else {
                    query("INSERT INTO `global_blog_posts` (`title`, `summary`, `image_url`, `content`, `tag`, `author_name`, `is_active`, `published_at`) VALUES (?, ?, ?, ?, ?, 'Travian Ekibi', ?, ?)", [$title, $summary, $imageUrl !== '' ? $imageUrl : null, $content, $tag, $active, time()]);
                    flashMsg('success', "Yeni blog yazısı yayınlandı.");
                }
            }
            $redirect .= "&tab=community&sub=blog";
            break;

        case 'admin_blog_delete':
            $bid = (int)($_POST['blog_id'] ?? 0);
            if ($bid > 0) {
                query("DELETE FROM `global_blog_posts` WHERE `id`=?", [$bid]);
                flashMsg('warning', "Blog yazısı silindi.");
            }
            $redirect .= "&tab=community&sub=blog";
            break;

        case 'admin_wiki_save':
            $widArt = (int)($_POST['wiki_id'] ?? 0);
            $cat = trim($_POST['category'] ?? 'Başlangıç');
            $title = trim($_POST['title'] ?? '');
            $content = trim($_POST['content'] ?? '');
            $sort = (int)($_POST['sort_order'] ?? 0);
            if ($title !== '' && $content !== '') {
                if ($widArt > 0) {
                    query("UPDATE `global_wiki_articles` SET `category`=?, `title`=?, `content`=?, `sort_order`=?, `updated_at`=? WHERE `id`=?", [$cat, $title, $content, $sort, time(), $widArt]);
                    flashMsg('success', "Wiki makalesi güncellendi.");
                } else {
                    query("INSERT INTO `global_wiki_articles` (`category`, `title`, `content`, `sort_order`, `updated_at`) VALUES (?, ?, ?, ?, ?)", [$cat, $title, $content, $sort, time()]);
                    flashMsg('success', "Yeni Wiki makalesi eklendi.");
                }
            }
            $redirect .= "&tab=community&sub=wiki";
            break;

        case 'admin_wiki_delete':
            $widArt = (int)($_POST['wiki_id'] ?? 0);
            if ($widArt > 0) {
                query("DELETE FROM `global_wiki_articles` WHERE `id`=?", [$widArt]);
                flashMsg('warning', "Wiki makalesi silindi.");
            }
            $redirect .= "&tab=community&sub=wiki";
            break;

        case 'admin_help_save':
            $hid = (int)($_POST['help_id'] ?? 0);
            $cat = trim($_POST['category'] ?? 'Genel');
            $qText = trim($_POST['question'] ?? '');
            $aText = trim($_POST['answer'] ?? '');
            $sort = (int)($_POST['sort_order'] ?? 0);
            if ($qText !== '' && $aText !== '') {
                if ($hid > 0) {
                    query("UPDATE `global_help_articles` SET `category`=?, `question`=?, `answer`=?, `sort_order`=? WHERE `id`=?", [$cat, $qText, $aText, $sort, $hid]);
                    flashMsg('success', "SSS maddesi güncellendi.");
                } else {
                    query("INSERT INTO `global_help_articles` (`category`, `question`, `answer`, `sort_order`) VALUES (?, ?, ?, ?)", [$cat, $qText, $aText, $sort]);
                    flashMsg('success', "Yeni SSS maddesi eklendi.");
                }
            }
            $redirect .= "&tab=community&sub=help";
            break;

        case 'admin_help_delete':
            $hid = (int)($_POST['help_id'] ?? 0);
            if ($hid > 0) {
                query("DELETE FROM `global_help_articles` WHERE `id`=?", [$hid]);
                flashMsg('warning', "SSS maddesi silindi.");
            }
            $redirect .= "&tab=community&sub=help";
            break;

        case 'admin_ticket_reply':
            $tkId = (int)($_POST['ticket_id'] ?? 0);
            $reply = trim($_POST['admin_reply'] ?? '');
            $status = in_array($_POST['status'] ?? '', ['open', 'answered', 'closed']) ? $_POST['status'] : 'answered';
            if ($tkId > 0) {
                query("UPDATE `global_help_tickets` SET `admin_reply`=?, `status`=?, `replied_at`=? WHERE `id`=?", [$reply, $status, time(), $tkId]);
                flashMsg('success', "Destek talebi #{$tkId} yanıtlandı ({$status}).");
            }
            $redirect .= "&tab=community&sub=help";
            break;

        case 'admin_transfer_village':
            $wid = (int)($_POST['wid'] ?? 0);
            $newOwner = (int)($_POST['new_owner_uid'] ?? 0);
            if ($wid === 0 || $newOwner <= 0) throw new Exception("Geçersiz köy veya oyuncu seçimi!");
            $vRow = query("SELECT `wid`, `vname`, `owner` FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
            $uRow = query("SELECT `uid`, `username` FROM `{$prefix}user` WHERE `uid`=?", [$newOwner])->fetch(PDO::FETCH_ASSOC);
            if (!$vRow || !$uRow) throw new Exception("Köy veya hedef oyuncu bulunamadı!");
            query("UPDATE `{$prefix}village` SET `owner`=?, `capitel`=0 WHERE `wid`=?", [$newOwner, $wid]);
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'transfer_village', ?, ?)", [$sid, "WID {$wid} ({$vRow['vname']}) -> UID {$newOwner} ({$uRow['username']})", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Köy <b>" . htmlspecialchars($vRow['vname']) . "</b> artık <b>" . htmlspecialchars($uRow['username']) . "</b> adlı oyuncuya ait!");
            $redirect .= "&tab=villages&wid=" . $wid;
            break;

        case 'admin_delete_village':
            $wid = (int)($_POST['wid'] ?? 0);
            if ($wid === 0) throw new Exception("Geçersiz köy!");
            $vRow = query("SELECT `wid`, `vname`, `owner`, `capitel` FROM `{$prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
            if (!$vRow) throw new Exception("Köy bulunamadı!");
            $cnt = (int)query("SELECT COUNT(*) FROM `{$prefix}village` WHERE `owner`=?", [$vRow['owner']])->fetchColumn();
            if ($cnt <= 1) throw new Exception("Oyuncunun son köyü silinemez! Oyuncuyu silmek için Oyuncular sekmesini kullanın.");
            query("DELETE FROM `{$prefix}field` WHERE `wid`=?", [$wid]);
            query("DELETE FROM `{$prefix}building` WHERE `wid`=?", [$wid]);
            query("DELETE FROM `{$prefix}village` WHERE `wid`=?", [$wid]);
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'delete_village', ?, ?)", [$sid, "Deleted WID {$wid} ({$vRow['vname']})", time()]); } catch (Throwable $e) {}
            flashMsg('warning', "Köy <b>" . htmlspecialchars($vRow['vname']) . "</b> (#{$wid}) silindi.");
            $redirect .= "&tab=villages";
            break;

        case 'admin_reset_oasis':
            $owid = (int)($_POST['oasis_wid'] ?? 0);
            if ($owid !== 0) {
                query("UPDATE `{$prefix}oasis` SET `owner`=-1, `loyalty`=100 WHERE `wid`=?", [$owid]);
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'reset_oasis', ?, ?)", [$sid, "Reset Oasis WID {$owid}", time()]); } catch (Throwable $e) {}
                flashMsg('info', "Vaha (#{$owid}) serbest bırakıldı ve sadakati %100 yapıldı.");
            }
            $redirect .= "&tab=villages";
            break;

        case 'admin_edit_hero':
            $uid = (int)($_POST['uid'] ?? 0);
            $lvl = max(0, (int)($_POST['level'] ?? 0));
            $pts = max(0, (int)($_POST['point'] ?? 0));
            $hp = max(0, min(100, (float)($_POST['health'] ?? 100)));
            $dead = isset($_POST['dead']) ? 1 : 0;
            $pwr = max(0, (int)($_POST['power'] ?? 0));
            $atk = max(0, (int)($_POST['atkBonus'] ?? 0));
            $def = max(0, (int)($_POST['defBonus'] ?? 0));
            $resB = max(0, (int)($_POST['resBonus'] ?? 0));
            $adv = max(0, (int)($_POST['advPoint'] ?? 0));
            if ($uid > 0) {
                query("UPDATE `{$prefix}hero` SET `level`=?, `point`=?, `health`=?, `dead`=?, `power`=?, `atkBonus`=?, `defBonus`=?, `resBonus`=?, `advPoint`=? WHERE `owner`=?", [
                    $lvl, $pts, $hp, $dead, $pwr, $atk, $def, $resB, $adv, $uid
                ]);
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'edit_hero', ?, ?)", [$sid, "Edited Hero UID {$uid}: Lvl {$lvl}, HP {$hp}, Adv {$adv}", time()]); } catch (Throwable $e) {}
                flashMsg('success', "Oyuncu #{$uid} kahraman bilgileri güncellendi!");
            }
            $redirect .= "&tab=hero_items&hero_uid=" . $uid;
            break;

        case 'admin_give_hero_item':
            $uid = (int)($_POST['uid'] ?? 0);
            $itemType = (int)($_POST['item_type'] ?? 112);
            $amount = max(1, (int)($_POST['amount'] ?? 1));
            $validItems = [
                4 => 1, 7 => 1, 16 => 1, 19 => 1, 22 => 1,
                82 => 1, 85 => 1, 88 => 1,
                112 => 0, 113 => 0, 114 => 0, 115 => 0, 116 => 0, 117 => 0, 118 => 0, 119 => 0,
                130 => 0, 131 => 0, 132 => 0, 133 => 0, 134 => 0, 135 => 0, 138 => 0, 139 => 0,
                162 => 0, 163 => 0, 164 => 0, 165 => 0
            ];
            if ($uid > 0 && isset($validItems[$itemType])) {
                $slot = $validItems[$itemType];
                query("INSERT INTO `{$prefix}hero_item` (`owner`, `type`, `amount`, `slot`, `quality`, `tier`, `level`, `bonus`, `upgrade`, `equip`, `lastChange`, `previousOwners`) VALUES (?, ?, ?, ?, 1, 1, 1, '{}', '{}', 0, ?, '')", [
                    $uid, (string)$itemType, $amount, $slot, (string)time()
                ]);
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'give_hero_item', ?, ?)", [$sid, "Gave item {$itemType} x{$amount} to UID {$uid}", time()]); } catch (Throwable $e) {}
                flashMsg('success', "Oyuncu #{$uid} çantasına eşya (#{$itemType} x{$amount}) eklendi!");
            }
            $redirect .= "&tab=hero_items&hero_uid=" . $uid;
            break;

        case 'admin_manage_champion':
            $uid = (int)($_POST['uid'] ?? 0);
            $cType = max(0, min(11, (int)($_POST['champ_type'] ?? 0)));
            $cLevel = max(0, min(3, (int)($_POST['champ_level'] ?? 0)));
            $cWid = max(0, (int)($_POST['champ_wid'] ?? 0));
            if ($uid > 0) {
                query("CREATE TABLE IF NOT EXISTS `{$prefix}champion` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `uid` INT NOT NULL,
                    `type` INT NOT NULL DEFAULT 0,
                    `level` INT NOT NULL DEFAULT 0,
                    `villageId` INT NOT NULL DEFAULT 0,
                    `slot` INT NOT NULL DEFAULT 0,
                    KEY `idx_uid` (`uid`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                $exists = query("SELECT `id` FROM `{$prefix}champion` WHERE `uid`=? AND `type`=? LIMIT 1", [$uid, $cType])->fetch(PDO::FETCH_ASSOC);
                $cSlot = $cWid > 0 ? 1 : 0;
                if ($exists) {
                    query("UPDATE `{$prefix}champion` SET `level`=?, `villageId`=?, `slot`=? WHERE `id`=?", [$cLevel, $cWid, $cSlot, $exists['id']]);
                } else {
                    query("INSERT INTO `{$prefix}champion` (`uid`, `type`, `level`, `villageId`, `slot`) VALUES (?, ?, ?, ?, ?)", [$uid, $cType, $cLevel, $cWid, $cSlot]);
                }
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'manage_champion', ?, ?)", [$sid, "UID {$uid} champ {$cType}: lvl={$cLevel}, wid={$cWid}", time()]); } catch (Throwable $e) {}
                flashMsg('success', "Oyuncu #{$uid} için Şampiyon #{$cType} güncellendi (Seviye {$cLevel})!");
            }
            $redirect .= "&tab=hero_items&hero_uid=" . $uid;
            break;

        case 'admin_daily_quest_op':
            $uid = (int)($_POST['uid'] ?? 0);
            $op = trim($_POST['op'] ?? '');
            if ($uid > 0) {
                $period = (int)(floor(time() / 43200) * 43200);
                if ($op === 'complete_all') {
                    query("UPDATE `{$prefix}daily_quest` SET `progress`=`finalStep`, `status`=4, `updatedAt`=? WHERE `uid`=? AND `periodStart`=? AND `status`=3", [time(), $uid, $period]);
                    flashMsg('success', "Oyuncu #{$uid} aktif günlük görevleri tamamlandı olarak işaretlendi!");
                } elseif ($op === 'reset') {
                    query("DELETE FROM `{$prefix}daily_quest` WHERE `uid`=? AND `periodStart`=?", [$uid, $period]);
                    try { query("DELETE FROM `{$prefix}player_meta` WHERE `uid`=? AND `meta_key`=?", [$uid, "daily_ex_" . $period]); } catch (Throwable $e) {}
                    flashMsg('info', "Oyuncu #{$uid} günlük görevleri sıfırlandı (oyuna girince yeni 3 görev verilecek).");
                }
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'daily_quest_op', ?, ?)", [$sid, "UID {$uid} op={$op}", time()]); } catch (Throwable $e) {}
            }
            $redirect .= "&tab=hero_items&hero_uid=" . $uid;
            break;

        case 'rebuild_map_cache':
            $gameFolder = !empty($srv['folder']) ? $srv['folder'] : 's1';
            $cacheDir = dirname(__DIR__) . "/game/{$gameFolder}/engine/cache_data";
            $removed = 0;
            if (is_dir($cacheDir)) {
                foreach (glob($cacheDir . '/world_*.bin') ?: [] as $bf) {
                    if (@unlink($bf)) $removed++;
                }
            }
            flashMsg('success', "Harita ikili önbelleği ({$removed} dosya) temizlendi; sonraki yüklemede yeniden oluşturulacak.");
            $redirect .= "&tab=settings";
            break;

        case 'online_happy_hour':
            $addGold = max(0, (int)($_POST['hh_gold'] ?? 0));
            $addSilver = max(0, (int)($_POST['hh_silver'] ?? 0));
            $addRes = max(0, (int)($_POST['hh_res'] ?? 0));
            $addAdv = max(0, (int)($_POST['hh_adv'] ?? 0));
            $onlineUsers = query("SELECT `uid` FROM `{$prefix}user` WHERE `online`=1 AND `uid`>10")->fetchAll(PDO::FETCH_ASSOC);
            $cnt = 0;
            foreach ($onlineUsers as $ou) {
                $ouid = (int)$ou['uid'];
                if ($addGold > 0 || $addSilver > 0) {
                    query("UPDATE `{$prefix}user` SET `gold`=`gold`+?, `silver`=`silver`+? WHERE `uid`=?", [$addGold, $addSilver, $ouid]);
                }
                if ($addAdv > 0) {
                    query("UPDATE `{$prefix}hero` SET `advPoint`=`advPoint`+? WHERE `owner`=?", [$addAdv, $ouid]);
                }
                if ($addRes > 0) {
                    query("UPDATE `{$prefix}village` SET `wood`=LEAST(`maxstore`, `wood`+?), `clay`=LEAST(`maxstore`, `clay`+?), `iron`=LEAST(`maxstore`, `iron`+?), `crop`=LEAST(`maxcrop`, `crop`+?) WHERE `owner`=?", [$addRes, $addRes, $addRes, $addRes, $ouid]);
                }
                $cnt++;
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'online_happy_hour', ?, ?)", [$sid, "Online ({$cnt}): +{$addGold}G, +{$addSilver}S, +{$addRes}R, +{$addAdv}Adv", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Mutlu Saat Bonusu {$cnt} çevrimiçi oyuncuya dağıtıldı!");
            $redirect .= "&tab=settings";
            break;

        case 'admin_give_adventures':
            $advAdd = max(0, (int)($_POST['adv_points'] ?? 0));
            $rollsAdd = max(0, (int)($_POST['card_rolls'] ?? 0));
            $targetUid = (int)($_POST['uid'] ?? 0);
            if ($targetUid > 0) {
                if ($advAdd > 0) query("UPDATE `{$prefix}hero` SET `advPoint`=`advPoint`+? WHERE `owner`=?", [$advAdd, $targetUid]);
                if ($rollsAdd > 0) query("UPDATE `{$prefix}user` SET `cardgameRolls`=`cardgameRolls`+? WHERE `uid`=?", [$rollsAdd, $targetUid]);
                flashMsg('success', "Oyuncu #{$targetUid} hesabına +{$advAdd} Macera ve +{$rollsAdd} Kart Hakkı eklendi.");
            } else {
                if ($advAdd > 0) query("UPDATE `{$prefix}hero` SET `advPoint`=`advPoint`+? WHERE `owner`>100", [$advAdd]);
                if ($rollsAdd > 0) query("UPDATE `{$prefix}user` SET `cardgameRolls`=`cardgameRolls`+? WHERE `uid`>100", [$rollsAdd]);
                flashMsg('success', "Tüm aktif oyunculara +{$advAdd} Macera ve +{$rollsAdd} Kart Hakkı dağıtıldı!");
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'give_adventures', ?, ?)", [$sid, "UID {$targetUid}: +{$advAdd} adv, +{$rollsAdd} rolls", time()]); } catch (Throwable $e) {}
            $redirect .= "&tab=hero_items";
            break;

        case 'admin_save_event_multipliers':
            $sw = max(1, (int)($_POST['speed_world'] ?? 1));
            $su = max(1, (int)($_POST['speed_unit'] ?? 1));
            $hr = max(1, (int)($_POST['multiple_hero_resource'] ?? 1));
            $hp = max(1, (int)($_POST['multiple_hero_power'] ?? 1));
            $hs = max(1, (int)($_POST['multiple_hero_speed'] ?? 1));
            query("UPDATE `global_server_data` SET `speed_world`=?, `speed_unit`=?, `multiple_hero_resource`=?, `multiple_hero_power`=?, `multiple_hero_speed`=? WHERE `sid`=?", [
                $sw, $su, $hr, $hp, $hs, $sid
            ]);
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'event_multipliers', ?, ?)", [$sid, "World:{$sw}x, Unit:{$su}x, HeroRes:{$hr}x, HeroPwr:{$hp}x, HeroSpd:{$hs}x", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Etkinlik çarpanları güncellendi (Dünya: {$sw}x, Asker: {$su}x)!");
            $redirect .= "&tab=system";
            break;

        case 'admin_backup_sql':
            $tables = query("SHOW TABLES LIKE '" . str_replace('_', '\\_', $prefix) . "%'")->fetchAll(PDO::FETCH_COLUMN);
            $sqlOut = "-- Travian Kingdoms Backup ({$prefix}) - " . date('Y-m-d H:i:s') . "\nSET FOREIGN_KEY_CHECKS=0;\n\n";
            foreach ($tables as $tbl) {
                $createRow = query("SHOW CREATE TABLE `{$tbl}`")->fetch(PDO::FETCH_NUM);
                if ($createRow && isset($createRow[1])) {
                    $sqlOut .= "DROP TABLE IF EXISTS `{$tbl}`;\n" . $createRow[1] . ";\n\n";
                }
                $rows = query("SELECT * FROM `{$tbl}`")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $r) {
                    $cols = array_map(function($c) { return "`{$c}`"; }, array_keys($r));
                    $vals = array_map(function($v) use ($engine) {
                        return $v === null ? "NULL" : $engine->sql->quote((string)$v);
                    }, array_values($r));
                    $sqlOut .= "INSERT INTO `{$tbl}` (" . implode(',', $cols) . ") VALUES (" . implode(',', $vals) . ");\n";
                }
                $sqlOut .= "\n";
            }
            $sqlOut .= "SET FOREIGN_KEY_CHECKS=1;\n";
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'backup_sql', ?, ?)", [$sid, "Downloaded SQL backup (" . count($tables) . " tables)", time()]); } catch (Throwable $e) {}
            header('Content-Type: application/sql; charset=utf-8');
            header('Content-Disposition: attachment; filename="backup_' . rtrim($prefix, '_') . '_' . date('Ymd_His') . '.sql"');
            echo $sqlOut;
            exit;

        case 'admin_impersonate':
            $uid = (int)($_POST['uid'] ?? 0);
            $pRow = query("SELECT `uid`, `username`, `email` FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
            if (!$pRow || empty($pRow['email'])) throw new Exception("Oyuncu veya e-postası bulunamadı!");
            $token = substr(hash('crc32b', time() . $pRow['email'] . rand(1000, 9999)) . hash('crc32', $pRow['email'] . rand(1, 999)), 0, 16);
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            query("DELETE FROM `global_msid` WHERE `email`=? AND `ip`=?", [$pRow['email'], $ip]);
            query("INSERT INTO `global_msid` (`token`, `email`, `ip`) VALUES (?, ?, ?)", [$token, $pRow['email'], $ip]);
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'impersonate', ?, ?)", [$sid, "Impersonated UID {$uid} ({$pRow['username']})", time()]); } catch (Throwable $e) {}
            $gameBase = !empty($s['folder']) ? rtrim($s['folder'], '/') : 'http://ks1.localtest.me';
            header("Location: {$gameBase}/api/login.php?msid={$token}");
            exit;

        case 'admin_reset_password':
            $uid = (int)($_POST['uid'] ?? 0);
            $newEmail = trim($_POST['email'] ?? '');
            $newPass = trim($_POST['new_password'] ?? '');
            $pRow = query("SELECT `uid`, `username`, `email` FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
            if (!$pRow) throw new Exception("Oyuncu bulunamadı!");
            if ($newEmail !== '' && $newEmail !== $pRow['email']) {
                query("UPDATE `{$prefix}user` SET `email`=? WHERE `uid`=?", [$newEmail, $uid]);
                query("UPDATE `global_user` SET `email`=? WHERE `email`=?", [$newEmail, $pRow['email']]);
            }
            if ($newPass !== '') {
                $hash = password_hash($newPass, PASSWORD_BCRYPT);
                $targetEmail = $newEmail !== '' ? $newEmail : $pRow['email'];
                query("UPDATE `global_user` SET `password`=? WHERE `email`=?", [$hash, $targetEmail]);
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'reset_password', ?, ?)", [$sid, "Updated credentials for UID {$uid}", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Oyuncu <b>" . htmlspecialchars($pRow['username']) . "</b> giriş bilgileri güncellendi.");
            $redirect .= "&tab=players";
            break;

        case 'admin_send_igm':
            $targetUid = (int)($_POST['target_uid'] ?? 0);
            $msgTitle = trim($_POST['title'] ?? 'Sistem Mesajı');
            $msgBody = trim($_POST['message'] ?? '');
            if ($msgBody === '') throw new Exception("Mesaj içeriği boş olamaz!");
            $now = time();
            $payload = json_encode([
                "cache" => [[
                    "name" => "Gameworld:",
                    "data" => [
                        "status" => !empty($s['ended']) ? 2 : (!empty($s['maintenance']) ? 1 : 0),
                        "messageTitle" => $msgTitle,
                        "messageText" => $msgBody,
                        "worldWonderActivated" => !empty($s['ww_spawned']) ? 1 : 0,
                        "maintenance" => !empty($s['maintenance']),
                    ]
                ]],
                "response" => [],
                "ignoreSerial" => 1,
                "ts" => $now * 1000
            ]);
            if ($targetUid > 0) {
                query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$targetUid, $payload]);
                flashMsg('success', "Oyuncu #{$targetUid} hesabına sistem mesajı gönderildi.");
            } else {
                $onlineUids = query("SELECT `uid` FROM `{$prefix}user` WHERE `uid`>10")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($onlineUids as $ouid) {
                    query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$ouid, $payload]);
                }
                flashMsg('success', count($onlineUids) . " oyuncuya toplu sistem mesajı gönderildi.");
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'send_igm', ?, ?)", [$sid, "Target UID {$targetUid}: {$msgTitle}", $now]); } catch (Throwable $e) {}
            $redirect .= "&tab=announcements";
            break;

        case 'admin_cancel_market_offer':
            $offerId = (int)($_POST['offer_id'] ?? 0);
            if ($offerId > 0) {
                query("DELETE FROM `{$prefix}market` WHERE `id`=?", [$offerId]);
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'cancel_market_offer', ?, ?)", [$sid, "Deleted market offer #{$offerId}", time()]); } catch (Throwable $e) {}
                flashMsg('warning', "Pazar teklifi #{$offerId} iptal edildi.");
            }
            $redirect .= "&tab=economy";
            break;

        case 'admin_process_ended_auctions':
            $now = time();
            $endedAuctions = query("SELECT * FROM `{$prefix}auction` WHERE `end`<=?", [$now])->fetchAll(PDO::FETCH_ASSOC);
            $delivered = 0;
            $cleaned = 0;
            foreach ($endedAuctions as $au) {
                $bidder = (int)($au['bidder'] ?? 0);
                $finalBid = (int)($au['bid'] ?? 0);
                if ($bidder > 0) {
                    try {
                        $maxRow = query("SELECT `uid`, `maxBid` FROM `{$prefix}auction_bid` WHERE `auctionId`=? AND `uid`=? ORDER BY `maxBid` DESC LIMIT 1", [$au['id'], $bidder])->fetch(PDO::FETCH_ASSOC);
                        if ($maxRow && (int)$maxRow['maxBid'] > $finalBid) {
                            $refund = (int)$maxRow['maxBid'] - $finalBid;
                            query("UPDATE `{$prefix}user` SET `silver`=`silver`+? WHERE `uid`=?", [$refund, $bidder]);
                        }
                        if ($finalBid > 0) {
                            query("INSERT INTO `{$prefix}shop_log` (`uid`, `category`, `item_key`, `price`, `currency`, `created_at`) VALUES (?, 'auction_win', ?, ?, 'silver', ?)", [$bidder, (string)($au['item'] ?? 'auction'), -$finalBid, $now]);
                        }
                    } catch (Throwable $e) {}
                    $parts = explode(':', (string)$au['item']);
                    $itemType = (int)($parts[0] ?? 112);
                    $amount = max(1, (int)($parts[1] ?? 1));
                    $slot = ($itemType < 100) ? 1 : 0;
                    query("INSERT INTO `{$prefix}hero_item` (`owner`, `type`, `amount`, `slot`, `quality`, `tier`, `level`, `bonus`, `upgrade`, `equip`, `lastChange`, `previousOwners`) VALUES (?, ?, ?, ?, 1, 1, 1, '{}', '{}', 0, ?, '')", [
                        $bidder, (string)$itemType, $amount, $slot, (string)$now
                    ]);
                    $delivered++;
                } else {
                    $cleaned++;
                }
                try { query("DELETE FROM `{$prefix}auction_bid` WHERE `auctionId`=?", [$au['id']]); } catch (Throwable $e) {}
                query("DELETE FROM `{$prefix}auction` WHERE `id`=?", [$au['id']]);
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'process_auctions', ?, ?)", [$sid, "Delivered {$delivered}, cleaned {$cleaned}", $now]); } catch (Throwable $e) {}
            flashMsg('success', "Süresi dolan müzayedeler işlendi: {$delivered} eşya kazananlara teslim edildi, {$cleaned} teklifsiz kayıt temizlendi.");
            $redirect .= "&tab=auctions";
            break;

        case 'admin_edit_world_tile':
            $tx = (int)($_POST['x'] ?? 0);
            $ty = (int)($_POST['y'] ?? 0);
            $fieldtype = trim($_POST['fieldtype'] ?? '');
            $oasistype = trim($_POST['oasistype'] ?? '0');
            $bonus = (int)($_POST['bonus'] ?? 0);
            $widTile = ($tx + 16384) + 32768 * ($ty + 16384);
            $exists = query("SELECT `id` FROM `{$prefix}world` WHERE `id`=?", [$widTile])->fetchColumn();
            if (!$exists) throw new Exception("({$tx}|{$ty}) koordinatında harita karesi bulunamadı!");
            query("UPDATE `{$prefix}world` SET `fieldtype`=?, `oasistype`=?, `bonus`=? WHERE `id`=?", [$fieldtype, $oasistype, $bonus, $widTile]);
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'edit_world_tile', ?, ?)", [$sid, "Tile ({$tx}|{$ty}) ft={$fieldtype}, ot={$oasistype}", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Harita karesi ({$tx}|{$ty}) güncellendi.");
            $redirect .= "&tab=map_tools&mx={$tx}&my={$ty}";
            break;

        case 'admin_award_top10_medals':
            $bonusGold = max(0, (int)($_POST['bonus_gold'] ?? 50));
            $topUsers = query("SELECT u.`uid`, u.`username`, COALESCE(SUM(v.`pop`), 0) AS total_pop FROM `{$prefix}user` u LEFT JOIN `{$prefix}village` v ON u.`uid`=v.`owner` WHERE u.`uid`>10 GROUP BY u.`uid` ORDER BY total_pop DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
            $cnt = 0;
            foreach ($topUsers as $tu) {
                if ($bonusGold > 0) {
                    query("UPDATE `{$prefix}user` SET `gold`=`gold`+? WHERE `uid`=?", [$bonusGold, $tu['uid']]);
                }
                $cnt++;
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'award_top10', ?, ?)", [$sid, "Awarded {$bonusGold} gold to top {$cnt} players", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Haftalık Top {$cnt} oyuncuya +{$bonusGold} Altın ödülü dağıtıldı!");
            $redirect .= "&tab=economy";
            break;

        case 'admin_save_peace_schedule':
            $pStart = trim($_POST['peace_start'] ?? '');
            $pEnd = trim($_POST['peace_end'] ?? '');
            $applyNow = isset($_POST['apply_now']) ? 1 : 0;
            $settingsFile = dirname(__FILE__) . '/../site_settings.json';
            $siteSettings = file_exists($settingsFile) ? (json_decode(file_get_contents($settingsFile), true) ?: []) : [];
            $siteSettings['peace_schedule'][$sid] = [
                'start' => $pStart ? strtotime($pStart) : 0,
                'end' => $pEnd ? strtotime($pEnd) : 0,
                'start_str' => $pStart,
                'end_str' => $pEnd,
            ];
            file_put_contents($settingsFile, json_encode($siteSettings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            if ($applyNow) {
                query("UPDATE `global_server_data` SET `peace`=1 WHERE `sid`=?", [$sid]);
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'peace_schedule', ?, ?)", [$sid, "Peace {$pStart} - {$pEnd} (now={$applyNow})", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Barış modu takvimi kaydedildi.");
            $redirect .= "&tab=map_tools";
            break;

        case 'admin_restore_sql':
            if (empty($_FILES['sql_file']['tmp_name']) || $_FILES['sql_file']['error'] !== UPLOAD_ERR_OK) {
                throw new Exception("Geçerli bir .sql yedek dosyası seçilmedi!");
            }
            $sqlRaw = file_get_contents($_FILES['sql_file']['tmp_name']);
            if ($sqlRaw === false || trim($sqlRaw) === '') throw new Exception("SQL dosyası boş!");
            $stmts = preg_split('/;\s*[\r\n]+/', $sqlRaw);
            $execCount = 0;
            $engine->sql->exec("SET FOREIGN_KEY_CHECKS=0");
            foreach ($stmts as $st) {
                $st = trim($st);
                if ($st === '' || strpos($st, '--') === 0) continue;
                $engine->sql->exec($st);
                $execCount++;
            }
            $engine->sql->exec("SET FOREIGN_KEY_CHECKS=1");
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'restore_sql', ?, ?)", [$sid, "Restored {$execCount} SQL statements", time()]); } catch (Throwable $e) {}
            flashMsg('success', "SQL yedeği başarıyla geri yüklendi ({$execCount} sorgu çalıştırıldı).");
            $redirect .= "&tab=system";
            break;

        case 'admin_cleanup_orphans':
            $c1 = query("DELETE FROM `{$prefix}building` WHERE `wid` NOT IN (SELECT `wid` FROM `{$prefix}village`)")->rowCount();
            $c2 = query("DELETE FROM `{$prefix}field` WHERE `wid` NOT IN (SELECT `wid` FROM `{$prefix}village`)")->rowCount();
            $c3 = query("DELETE FROM `global_msid` WHERE `email`=''")->rowCount();
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'cleanup_orphans', ?, ?)", [$sid, "Cleaned building:{$c1}, field:{$c2}, msid:{$c3}", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Yetim kayıt temizliği tamamlandı: {$c1} bina, {$c2} alan, {$c3} oturum kaydı temizlendi.");
            $redirect .= "&tab=system";
            break;

        case 'admin_delete_chat_line':
            $lineId = (int)($_POST['line_id'] ?? 0);
            if ($lineId > 0) {
                query("DELETE FROM `{$prefix}chat_line` WHERE `id`=?", [$lineId]);
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'delete_chat_line', ?, ?)", [$sid, "Deleted chat_line #{$lineId}", time()]); } catch (Throwable $e) {}
                flashMsg('warning', "Sohbet mesajı #{$lineId} silindi.");
            }
            $redirect .= "&tab=chat_monitor";
            break;

        case 'admin_mute_player':
            $uid = (int)($_POST['uid'] ?? 0);
            if ($uid > 10) {
                $cur = query("SELECT `locked`, `username` FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
                if ($cur) {
                    $newLock = empty($cur['locked']) ? 1 : 0;
                    query("UPDATE `{$prefix}user` SET `locked`=? WHERE `uid`=?", [$newLock, $uid]);
                    try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'mute_ban_player', ?, ?)", [$sid, "UID {$uid} ({$cur['username']}) locked={$newLock}", time()]); } catch (Throwable $e) {}
                    flashMsg('info', "Oyuncu <b>" . htmlspecialchars($cur['username']) . "</b> durumu güncellendi: " . ($newLock ? 'Kilitli/Susturuldu' : 'Aktif'));
                }
            }
            $redirect .= "&tab=chat_monitor";
            break;

        case 'admin_send_template_igm':
            $tpl = trim($_POST['template_key'] ?? '');
            $tplMap = [
                'maintenance' => ['Planlı Bakım Duyurusu', 'Sunucumuz kısa süreli bakıma alınacaktır. Lütfen birlik ve ticaret hareketlerinizi buna göre planlayın.'],
                'happy_hour' => ['Mutlu Saatler (Happy Hour) Başladı!', 'Etkinlik boyunca hız ve kahraman bonusları artırılmıştır. İyi oyunlar!'],
                'ww_soon' => ['Dünya Harikası Yaklaşıyor!', 'Natar Dünya Harikası köyleri yakında haritada belirecektir. Krallıklarınızı hazırlayın!'],
                'season_end' => ['Sezon Sonu Yaklaşıyor', 'Oyun dünyasının sonuna yaklaşıyoruz. Sıralama ve Zafer Puanları için son mücadele!'],
            ];
            $chosen = $tplMap[$tpl] ?? ['Sistem Duyurusu', trim($_POST['custom_text'] ?? 'Yönetim bildirimi.')];
            $now = time();
            $payload = json_encode([
                "cache" => [[
                    "name" => "Gameworld:",
                    "data" => [
                        "status" => !empty($s['ended']) ? 2 : (!empty($s['maintenance']) ? 1 : 0),
                        "messageTitle" => $chosen[0],
                        "messageText" => $chosen[1],
                        "worldWonderActivated" => !empty($s['ww_spawned']) ? 1 : 0,
                        "maintenance" => !empty($s['maintenance']),
                    ]
                ]],
                "response" => [],
                "ignoreSerial" => 1,
                "ts" => $now * 1000
            ]);
            $uList = query("SELECT `uid` FROM `{$prefix}user` WHERE `uid`>10")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($uList as $ouid) {
                query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$ouid, $payload]);
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'send_template_igm', ?, ?)", [$sid, "Template {$tpl} sent to " . count($uList) . " users", $now]); } catch (Throwable $e) {}
            flashMsg('success', "Hazır şablon (<b>{$chosen[0]}</b>) " . count($uList) . " oyuncuya gönderildi.");
            $redirect .= "&tab=announcements";
            break;

        case 'admin_update_kingdom_vp':
            $kid = (int)($_POST['kid'] ?? 0);
            $vca = max(0, (int)($_POST['vca'] ?? 0));
            $vcw = max(0, (int)($_POST['vcw'] ?? 0));
            $pubdesc = trim($_POST['pubdesc'] ?? '');
            if ($kid > 0) {
                query("UPDATE `{$prefix}kingdom` SET `vca`=?, `vcw`=?, `pubdesc`=? WHERE `id`=?", [$vca, $vcw, $pubdesc, $kid]);
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'update_kingdom_vp', ?, ?)", [$sid, "Kingdom #{$kid} vca={$vca}, vcw={$vcw}", time()]); } catch (Throwable $e) {}
                flashMsg('success', "Krallık #{$kid} Zafer Puanları (VP: {$vca}) ve açıklaması güncellendi.");
            }
            $redirect .= "&tab=kingdoms";
            break;

        case 'admin_clone_server_template':
            $srcSid = (int)($_POST['source_sid'] ?? 1);
            $newName = trim($_POST['new_name'] ?? '');
            $newTag = trim($_POST['new_tag'] ?? '');
            if ($newName === '' || $newTag === '') throw new Exception("Yeni dünya adı ve kısa ad (tag) zorunludur!");
            $src = query("SELECT * FROM `global_server_data` WHERE `sid`=?", [$srcSid])->fetch(PDO::FETCH_ASSOC);
            if (!$src) throw new Exception("Kaynak sunucu bulunamadı!");
            $nextNum = (int)query("SELECT COALESCE(MAX(sid), 0) + 1 FROM `global_server_data`")->fetchColumn();
            $dirKey = 's' . max(2, $nextNum);
            $newPref = $dirKey . '_';
            $newFolder = 'http://k' . $dirKey . '.localtest.me';
            query("INSERT INTO `global_server_data` (`name`, `tag`, `folder`, `prefix`, `speed_world`, `speed_unit`, `multiple_hero_item`, `multiple_hero_resource`, `multiple_hero_speed`, `multiple_hero_power`, `multiple_storage`, `base_storage`, `plus_time`, `protection`, `start`, `natar`, `wwvillage`, `peace`, `genmap`, `maintenance`, `recommended`, `installed`, `ww_position`, `allow_signup`, `ended`, `end_time`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1, '0', '0', 0, 0, 0, ?, 1, 0, 0)", [
                $newName, $newTag, $newFolder, $newPref, $src['speed_world'], $src['speed_unit'],
                $src['multiple_hero_item'], $src['multiple_hero_resource'], $src['multiple_hero_speed'], $src['multiple_hero_power'],
                $src['multiple_storage'], $src['base_storage'], $src['plus_time'], $src['protection'], time(), $src['ww_position']
            ]);
            $srcDir = dirname(__FILE__) . '/../game/s1';
            $dstDir = dirname(__FILE__) . '/../game/' . $dirKey;
            if (is_dir($srcDir) && !is_dir($dstDir)) {
                $copyRec = function($srcP, $dstP) use (&$copyRec) {
                    @mkdir($dstP, 0777, true);
                    foreach (@scandir($srcP) ?: [] as $it) {
                        if ($it === '.' || $it === '..') continue;
                        $sp = $srcP . DIRECTORY_SEPARATOR . $it;
                        $dp = $dstP . DIRECTORY_SEPARATOR . $it;
                        is_dir($sp) ? $copyRec($sp, $dp) : @copy($sp, $dp);
                    }
                };
                $copyRec($srcDir, $dstDir);
                $engPath = $dstDir . '/engine/engine.php';
                if (file_exists($engPath)) {
                    $ec = preg_replace("/define\s*\(\s*['\"]SERVER_TAG['\"]\s*,\s*['\"][^'\"]*['\"]\s*\);/", "define('SERVER_TAG', '" . addslashes($newTag) . "');", file_get_contents($engPath));
                    @file_put_contents($engPath, $ec);
                }
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'clone_server', ?, ?)", [$sid, "Cloned SID {$srcSid} -> {$newName} ({$newPref})", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Sunucu #{$srcSid} ayarları klonlanarak <b>" . htmlspecialchars($newName) . "</b> (<code>{$newPref}</code>) oluşturuldu! Şimdi 'Kur' butonuna basabilirsiniz.");
            $redirect .= "&tab=servers";
            break;

        case 'admin_save_cron_rules':
            $settingsFile = dirname(__FILE__) . '/../site_settings.json';
            $siteSettings = file_exists($settingsFile) ? (json_decode(file_get_contents($settingsFile), true) ?: []) : [];
            $siteSettings['admin_cron'][$sid] = [
                'auto_auctions' => !empty($_POST['auto_auctions']),
                'auto_flush_robbers' => !empty($_POST['auto_flush_robbers']),
                'auto_top10' => !empty($_POST['auto_top10']),
                'updated_at' => time(),
            ];
            file_put_contents($settingsFile, json_encode($siteSettings, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            if (!empty($_POST['run_now'])) {
                $now = time();
                if (!empty($_POST['auto_flush_robbers'])) {
                    query("DELETE FROM `{$prefix}robber` WHERE `expire`>0 AND `expire`<?", [$now]);
                }
                if (!empty($_POST['auto_auctions'])) {
                    $endedAu = query("SELECT * FROM `{$prefix}auction` WHERE `end`<=?", [$now])->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($endedAu as $au) {
                        if ((int)$au['bidder'] > 0) {
                            $pts = explode(':', (string)$au['item']);
                            $it = (int)($pts[0] ?? 112); $am = max(1, (int)($pts[1] ?? 1));
                            query("INSERT INTO `{$prefix}hero_item` (`owner`, `type`, `amount`, `slot`, `quality`, `tier`, `level`, `bonus`, `upgrade`, `equip`, `lastChange`, `previousOwners`) VALUES (?, ?, ?, ?, 1, 1, 1, '{}', '{}', 0, ?, '')", [
                                (int)$au['bidder'], (string)$it, $am, ($it < 100 ? 1 : 0), (string)$now
                            ]);
                        }
                        query("DELETE FROM `{$prefix}auction` WHERE `id`=?", [$au['id']]);
                    }
                }
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'save_cron_rules', ?, ?)", [$sid, "Saved cron rules for SID {$sid}", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Otomatik zamanlayıcı (Cron) kuralları kaydedildi" . (!empty($_POST['run_now']) ? " ve hemen çalıştırıldı!" : "."));
            $redirect .= "&tab=admin_security";
            break;

        case 'admin_save_access_control':
            $accFile = dirname(__FILE__) . '/admin_access.json';
            $ipsRaw = trim($_POST['ip_whitelist'] ?? '');
            $ips = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $ipsRaw))));
            $accData = [
                'ip_whitelist_enabled' => !empty($_POST['ip_whitelist_enabled']),
                'ip_whitelist' => $ips,
                'pin_enabled' => !empty($_POST['pin_enabled']),
                'pin_hash' => !empty($_POST['admin_pin']) ? password_hash(trim($_POST['admin_pin']), PASSWORD_BCRYPT) : (file_exists($accFile) ? (json_decode(file_get_contents($accFile), true)['pin_hash'] ?? '') : ''),
                'mod_allowed_tabs' => $_POST['mod_tabs'] ?? ['dashboard', 'players', 'chat_monitor', 'community', 'announcements'],
            ];
            file_put_contents($accFile, json_encode($accData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'save_access_control', ?, ?)", [$sid, "Updated admin access control", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Admin güvenlik, rol yetki matrisi ve IP kısıtlama ayarları kaydedildi.");
            $redirect .= "&tab=admin_security";
            break;

        case 'admin_updater_save':
            require_once __DIR__ . '/updater.php';
            SancakUpdater::saveConfig(
                trim($_POST['updater_repo'] ?? 'sm0w/travian-kingdoms-gift'),
                trim($_POST['updater_branch'] ?? 'main'),
                trim($_POST['updater_token'] ?? ''),
                trim($_POST['check_mode'] ?? 'manual'),
                trim($_POST['install_mode'] ?? 'manual'),
                (int)($_POST['check_interval'] ?? 1800)
            );
            flashMsg('success', "Güncelleme (GitHub) ayarları kaydedildi.");
            $redirect .= "&tab=system";
            break;

        case 'admin_updater_check':
            require_once __DIR__ . '/updater.php';
            $chk = SancakUpdater::checkRemoteUpdate();
            $_SESSION['updater_check_result'] = $chk;
            if (!empty($chk['ok'])) {
                if (!empty($chk['has_update'])) {
                    flashMsg('info', "Yeni güncelleme mevcut! Son sürüm: {$chk['remote_short']} ({$chk['remote_message']})");
                } else {
                    flashMsg('success', "Sistem güncel! ({$chk['remote_short']})");
                }
            } else {
                flashMsg('danger', $chk['error'] ?? 'Güncelleme kontrolü başarısız.');
            }
            $redirect .= "&tab=system";
            break;

        case 'admin_updater_apply':
            require_once __DIR__ . '/updater.php';
            $res = SancakUpdater::applyUpdate();
            if (!empty($_POST['ajax'])) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($res, JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!empty($res['ok'])) {
                if (!empty($res['already_up_to_date'])) {
                    flashMsg('success', "Sistem güncel! Aynı güncelleme tekrar yüklenmedi ({$res['commit']}).");
                } else {
                    flashMsg('success', "Güncelleme başarıyla kuruldu! ({$res['copied']} dosya güncellendi, Sürüm: {$res['commit']})");
                }
            } else {
                flashMsg('danger', $res['error'] ?? 'Güncelleme uygulanamadı.');
            }
            $redirect .= "&tab=system";
            break;

        case 'import_seasonal_bundles':
            include_once __DIR__ . '/../shop_config_helper.php';
            $shopCfg = loadShopConfig();
            $tpls = getSeasonalBundleTemplates();
            $pick = trim((string)($_POST['bundle_key'] ?? 'all'));
            $existingIdx = [];
            foreach (($shopCfg['deals'] ?? []) as $idx => $ed) {
                $existingIdx[$ed['productKey'] ?? $ed['name']] = $idx;
            }
            $added = 0;
            foreach ($tpls as $tpl) {
                if ($pick !== 'all' && $tpl['productKey'] !== $pick) continue;
                if (isset($existingIdx[$tpl['productKey']])) {
                    $shopCfg['deals'][$existingIdx[$tpl['productKey']]]['active'] = true;
                    foreach (['unlockCosmetics', 'randomCosmeticFrom', 'grantHalloweenBoostDays', 'items'] as $fk) {
                        if (isset($tpl[$fk])) $shopCfg['deals'][$existingIdx[$tpl['productKey']]][$fk] = $tpl[$fk];
                    }
                } else {
                    $shopCfg['deals'][] = $tpl;
                }
                $added++;
            }
            saveShopConfig($shopCfg);
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'import_seasonal_bundles', ?, ?)", [$sid, "Imported/activated {$added} seasonal bundle(s) [pick={$pick}]", time()]); } catch (Throwable $e) {}
            flashMsg('success', "{$added} adet özel gün paketi Muhteşem Teklifler mağazasına eklendi ve aktifleştirildi!");
            $redirect = "index.php?sid={$sid}&tab=shop&stab=deals" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_grant_seasonal_gift':
            $targetScope = $_POST['gift_scope'] ?? 'single';
            $targetUid = (int)($_POST['gift_uid'] ?? 0);
            $giftItem = (int)($_POST['gift_item_type'] ?? 0);
            $giftAmount = max(1, min(10000, (int)($_POST['gift_amount'] ?? 1)));
            $giftCosmetic = trim((string)($_POST['gift_cosmetic'] ?? ''));

            if ($targetScope === 'all') {
                $uids = query("SELECT `uid` FROM `{$prefix}user` WHERE `uid` > 10 AND (`is_bot`=0 OR `is_bot` IS NULL)")->fetchAll(PDO::FETCH_COLUMN);
            } else {
                $uids = $targetUid > 0 ? [$targetUid] : [];
            }
            $cntU = 0;
            foreach ($uids as $guid) {
                $guid = (int)$guid;
                if ($giftItem > 0) {
                    $ex = query("SELECT `id` FROM `{$prefix}hero_item` WHERE `owner`=? AND `type`=? AND `slot`<=0 LIMIT 1", [$guid, (string)$giftItem])->fetchColumn();
                    if ($ex) {
                        query("UPDATE `{$prefix}hero_item` SET `amount`=`amount`+?, `lastChange`=? WHERE `id`=?", [$giftAmount, time(), (int)$ex]);
                    } else {
                        $slotMap = [112 => -1, 114 => -1, 115 => -1, 119 => -1, 136 => -1, 137 => -1, 138 => -1, 139 => -1, 155 => -1, 156 => -1, 157 => -1, 162 => -1];
                        $sl = $slotMap[$giftItem] ?? -1;
                        query("INSERT INTO `{$prefix}hero_item` (`owner`,`type`,`amount`,`slot`,`quality`,`tier`,`bonus`,`upgrade`,`lastChange`) VALUES (?,?,?,?,1,1,'',0,?)", [$guid, (string)$giftItem, $giftAmount, $sl, time()]);
                    }
                }
                if ($giftCosmetic !== '' && is_numeric($giftCosmetic)) {
                    query("CREATE TABLE IF NOT EXISTS `{$prefix}player_meta` (`id` INT AUTO_INCREMENT PRIMARY KEY, `uid` INT NOT NULL, `meta_key` VARCHAR(100) NOT NULL, `meta_val` VARCHAR(255) NOT NULL DEFAULT '', `created_at` INT NOT NULL DEFAULT 0, KEY `idx_uid_key` (`uid`, `meta_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                    $rawC = query("SELECT `meta_val` FROM `{$prefix}player_meta` WHERE `uid`=? AND `meta_key`='unlocked_cosmetics' LIMIT 1", [$guid])->fetchColumn();
                    $arrC = $rawC ? (json_decode((string)$rawC, true) ?: []) : [];
                    $arrC[] = (int)$giftCosmetic;
                    $arrC = array_values(array_unique(array_map('intval', $arrC)));
                    $metaId = query("SELECT `id` FROM `{$prefix}player_meta` WHERE `uid`=? AND `meta_key`='unlocked_cosmetics' LIMIT 1", [$guid])->fetchColumn();
                    if ($metaId) {
                        query("UPDATE `{$prefix}player_meta` SET `meta_val`=? WHERE `id`=?", [json_encode($arrC), (int)$metaId]);
                    } else {
                        query("INSERT INTO `{$prefix}player_meta` (`uid`, `meta_key`, `meta_val`, `created_at`) VALUES (?, 'unlocked_cosmetics', ?, ?)", [$guid, json_encode($arrC), time()]);
                    }
                }
                $cntU++;
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'grant_seasonal_gift', ?, ?)", [$sid, "Granted item={$giftItem}x{$giftAmount} cos='{$giftCosmetic}' to {$cntU} player(s)", time()]); } catch (Throwable $e) {}
            flashMsg('success', "{$cntU} oyuncuya özel etkinlik ödülü/kozmetiği başarıyla gönderildi!");
            $redirect = "index.php?sid={$sid}&tab=seasons_events" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_save_game_rules':
            $rules = GameRulesConfig::get($prefix, true);
            $sec = $_POST['save_section'] ?? 'all';
            $retTab = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($_POST['ret_tab'] ?? 'game_rules')) ?: 'game_rules';

            if ($sec === 'all' || $sec === 'season') {
                $seasonVal = (string)($_POST['season'] ?? 'none');
                if (!in_array($seasonVal, ['none', 'winter', 'halloween'], true)) $seasonVal = 'none';
                $specVal = (string)($_POST['special_world'] ?? 'none');
                if (!in_array($specVal, ['none', 'halloween', 'birthday', 'mayhem', 'dynasty'], true)) $specVal = 'none';
                if ($seasonVal === 'halloween') {
                    $specVal = 'halloween';
                    $seasonVal = 'none';
                }
                $rules['season'] = $seasonVal;
                $rules['snowfall'] = !empty($_POST['snowfall']);
                $rules['special_world'] = $specVal;
                $rules['challenge_enabled'] = !empty($_POST['challenge_enabled']);
                $rules['cosmetics_locked_by_default'] = !empty($_POST['cosmetics_locked_by_default']);
                $rules['halloween_boost_bonus_pct'] = max(0, min(200, (int)($_POST['halloween_boost_bonus_pct'] ?? 25)));
            }
            if ($sec === 'all' || $sec === 'tier_adventure') {
                $rules['tier2_days'] = max(0, (int)($_POST['tier2_days'] ?? 0));
                $rules['tier3_days'] = max(0, (int)($_POST['tier3_days'] ?? 0));
                $ftu = (int)($_POST['force_tier_unlocked'] ?? 1);
                $rules['force_tier_unlocked'] = max(1, min(3, $ftu));
                $rules['adventure']['res_weight'] = max(0, (int)($_POST['adv_res_weight'] ?? 2));
                $rules['adventure']['item_weight'] = max(0, (int)($_POST['adv_item_weight'] ?? 3));
                $rules['adventure']['nothing_weight'] = max(0, (int)($_POST['adv_nothing_weight'] ?? 1));
                $rules['adventure']['xp_mult'] = max(0.1, min(50.0, (float)($_POST['adv_xp_mult'] ?? 1.0)));
                $rules['adventure']['hp_loss_mult'] = max(0.0, min(10.0, (float)($_POST['adv_hp_loss_mult'] ?? 1.0)));
                $rules['adventure']['res_mult'] = max(0.1, min(100.0, (float)($_POST['adv_res_mult'] ?? 1.0)));
            }
            if ($sec === 'all' || $sec === 'cardgame') {
                $gMin = max(1, (int)($_POST['cg_gold_min'] ?? 3));
                $gMax = max($gMin, (int)($_POST['cg_gold_max'] ?? 10));
                $sMin = max(50, (int)($_POST['cg_silver_min'] ?? 250));
                $sMax = max($sMin, (int)($_POST['cg_silver_max'] ?? 1000));
                $rules['cardgame']['daily_free_rolls'] = max(0, min(20, (int)($_POST['cg_daily_free_rolls'] ?? 1)));
                $rules['cardgame']['single_gold'] = max(0, (int)($_POST['cg_single_gold'] ?? 5));
                $rules['cardgame']['four_of_five_gold'] = max(0, (int)($_POST['cg_four_of_five_gold'] ?? 20));
                $rules['cardgame']['gold_min'] = $gMin;
                $rules['cardgame']['gold_max'] = $gMax;
                $rules['cardgame']['silver_min'] = $sMin;
                $rules['cardgame']['silver_max'] = $sMax;
                $rules['cardgame']['item_x2_chance'] = max(0, min(100, (int)($_POST['cg_item_x2_chance'] ?? 30)));
            }
            if ($sec === 'all' || $sec === 'balancing') {
                $vMin = max(1, min(60, (int)($_POST['bal_vacation_min_days'] ?? 2)));
                $vMax = max($vMin, min(90, (int)($_POST['bal_vacation_days'] ?? 14)));
                $rules['balancing']['tribute_percent'] = max(0, min(50, (int)($_POST['bal_tribute_percent'] ?? 20)));
                $rules['balancing']['treasury_transform_time'] = max(60, (int)($_POST['bal_treasury_transform_time'] ?? 86400));
                $rules['balancing']['kingdom_union_enabled'] = !empty($_POST['bal_kingdom_union_enabled']);
                $rules['balancing']['vacation_min_days'] = $vMin;
                $rules['balancing']['vacation_days'] = $vMax;
                $rules['balancing']['vacation_activation_time'] = max(60, (int)($_POST['bal_vacation_activation_time'] ?? 172800));
                $rules['balancing']['farmlist_default_limit'] = max(1, min(500, (int)($_POST['bal_farmlist_default_limit'] ?? 10)));
                $rules['balancing']['farmlist_village_limit'] = max(1, min(1000, (int)($_POST['bal_farmlist_village_limit'] ?? 100)));
                $rules['balancing']['farmlist_max_lists'] = max(1, min(500, (int)($_POST['bal_farmlist_max_lists'] ?? 100)));
                $rules['balancing']['oasis_bonus_pct'] = max(0, min(100, (int)($_POST['bal_oasis_bonus_pct'] ?? 25)));
                $rules['balancing']['ww_min_attack_units'] = max(1, min(10000, (int)($_POST['bal_ww_min_attack_units'] ?? 50)));
                $rules['balancing']['loot_limit_enabled'] = !empty($_POST['bal_loot_limit_enabled']);
                $rules['balancing']['crop_diet'] = !empty($_POST['bal_crop_diet']);
            }
            if ($sec === 'all' || $sec === 'robber') {
                $rules['robber']['loot_mult'] = max(0.1, min(50.0, (float)($_POST['rob_loot_mult'] ?? 1.0)));
                $rules['robber']['treasure_mult'] = max(0.1, min(50.0, (float)($_POST['rob_treasure_mult'] ?? 1.0)));
                $rules['robber']['troop_mult'] = max(0.1, min(50.0, (float)($_POST['rob_troop_mult'] ?? 1.0)));
            }

            if (GameRulesConfig::save($prefix, $rules)) {
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'save_game_rules', ?, ?)", [$sid, "Saved GameRulesConfig section '{$sec}'", time()]); } catch (Throwable $e) {}
                flashMsg('success', "Oyun kuralları & denge ayarları ({$sec}) başarıyla kaydedildi.");
            } else {
                flashMsg('danger', "Oyun kuralları dosyasına yazılırken hata oluştu.");
            }
            $redirect = "index.php?sid={$sid}&tab={$retTab}" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_save_live_event':
            $rules = GameRulesConfig::get($prefix, true);
            $evId = trim((string)($_POST['event_id'] ?? ''));
            $title = trim((string)($_POST['ev_title'] ?? ''));
            if ($title === '') $title = 'Özel Canlı Etkinlik';
            $startRaw = trim((string)($_POST['ev_start_at'] ?? ''));
            $endRaw = trim((string)($_POST['ev_end_at'] ?? ''));
            $evData = [
                'id' => $evId !== '' ? $evId : uniqid('ev_'),
                'title' => $title,
                'enabled' => !empty($_POST['ev_enabled']),
                'start_at' => $startRaw !== '' ? (int)@strtotime($startRaw) : 0,
                'end_at' => $endRaw !== '' ? (int)@strtotime($endRaw) : 0,
                'prod_mult' => max(0.1, min(20.0, (float)($_POST['ev_prod_mult'] ?? 1.0))),
                'cp_mult' => max(0.1, min(20.0, (float)($_POST['ev_cp_mult'] ?? 1.0))),
                'train_speed_mult' => max(0.1, min(20.0, (float)($_POST['ev_train_speed_mult'] ?? 1.0))),
                'build_speed_mult' => max(0.1, min(20.0, (float)($_POST['ev_build_speed_mult'] ?? 1.0))),
                'adv_xp_mult' => max(0.1, min(20.0, (float)($_POST['ev_adv_xp_mult'] ?? 1.0))),
                'extra_daily_cards' => max(0, min(10, (int)($_POST['ev_extra_daily_cards'] ?? 0))),
            ];
            $events = is_array($rules['live_events'] ?? null) ? $rules['live_events'] : [];
            $replaced = false;
            foreach ($events as $idx => $eItem) {
                if (($eItem['id'] ?? '') === $evData['id']) {
                    $events[$idx] = $evData;
                    $replaced = true;
                    break;
                }
            }
            if (!$replaced) $events[] = $evData;
            $rules['live_events'] = array_values($events);
            GameRulesConfig::save($prefix, $rules);
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'save_live_event', ?, ?)", [$sid, "Saved live event '{$title}'", time()]); } catch (Throwable $e) {}
            flashMsg('success', "Canlı etkinlik '{$title}' kaydedildi.");
            $redirect = "index.php?sid={$sid}&tab=seasons_events" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_toggle_live_event':
            $rules = GameRulesConfig::get($prefix, true);
            $evId = trim((string)($_POST['event_id'] ?? ''));
            $events = is_array($rules['live_events'] ?? null) ? $rules['live_events'] : [];
            foreach ($events as &$eItem) {
                if (($eItem['id'] ?? '') === $evId) {
                    $eItem['enabled'] = empty($eItem['enabled']);
                    break;
                }
            }
            unset($eItem);
            $rules['live_events'] = array_values($events);
            GameRulesConfig::save($prefix, $rules);
            flashMsg('info', "Etkinlik durumu güncellendi.");
            $redirect = "index.php?sid={$sid}&tab=seasons_events" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_delete_live_event':
            $rules = GameRulesConfig::get($prefix, true);
            $evId = trim((string)($_POST['event_id'] ?? ''));
            $events = array_values(array_filter($rules['live_events'] ?? [], function($eItem) use ($evId) {
                return ($eItem['id'] ?? '') !== $evId;
            }));
            $rules['live_events'] = $events;
            GameRulesConfig::save($prefix, $rules);
            flashMsg('warning', "Canlı etkinlik silindi.");
            $redirect = "index.php?sid={$sid}&tab=seasons_events" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_robber_op':
            $op = $_POST['op'] ?? '';
            if ($op === 'delete_camp') {
                $rWid = (int)($_POST['wid'] ?? 0);
                $chk = query("SELECT `wid` FROM `{$prefix}village` WHERE `wid`=? AND `owner`=2 LIMIT 1", [$rWid])->fetchColumn();
                if ($chk) {
                    query("DELETE FROM `{$prefix}field` WHERE `wid`=?", [$rWid]);
                    query("DELETE FROM `{$prefix}building` WHERE `wid`=?", [$rWid]);
                    query("DELETE FROM `{$prefix}troop_stay` WHERE `wid`=?", [$rWid]);
                    query("DELETE FROM `{$prefix}units` WHERE `wid`=?", [$rWid]);
                    query("DELETE FROM `{$prefix}troop_move` WHERE `from`=? OR `to`=?", [$rWid, $rWid]);
                    query("DELETE FROM `{$prefix}village` WHERE `wid`=?", [$rWid]);
                    try { query("DELETE FROM `{$prefix}robber` WHERE `wid`=?", [$rWid]); } catch (Throwable $e) {}
                    try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'delete_robber_camp', ?, ?)", [$sid, "Deleted robber camp WID {$rWid}", time()]); } catch (Throwable $e) {}
                    flashMsg('warning', "Haydut Kampı (#{$rWid}) haritadan temizlendi.");
                } else {
                    flashMsg('danger', "Geçerli bir haydut kampı bulunamadı.");
                }
            } elseif ($op === 'delete_hideout') {
                $hid = (int)($_POST['hideout_id'] ?? 0);
                query("DELETE FROM `{$prefix}robber` WHERE `id`=?", [$hid]);
                flashMsg('warning', "Haydut Sığınağı (#{$hid}) silindi.");
            } elseif ($op === 'flush_all_camps') {
                $campWids = query("SELECT `wid` FROM `{$prefix}village` WHERE `owner`=2")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($campWids as $rWid) {
                    query("DELETE FROM `{$prefix}field` WHERE `wid`=?", [$rWid]);
                    query("DELETE FROM `{$prefix}building` WHERE `wid`=?", [$rWid]);
                    query("DELETE FROM `{$prefix}troop_stay` WHERE `wid`=?", [$rWid]);
                    query("DELETE FROM `{$prefix}units` WHERE `wid`=?", [$rWid]);
                    query("DELETE FROM `{$prefix}troop_move` WHERE `from`=? OR `to`=?", [$rWid, $rWid]);
                    query("DELETE FROM `{$prefix}village` WHERE `wid`=?", [$rWid]);
                }
                if (!empty($_POST['flush_hideouts'])) {
                    query("DELETE FROM `{$prefix}robber`");
                } else {
                    query("DELETE FROM `{$prefix}robber` WHERE `expire` < ?", [time()]);
                }
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'flush_robber_camps', ?, ?)", [$sid, "Flushed " . count($campWids) . " robber camps", time()]); } catch (Throwable $e) {}
                flashMsg('warning', count($campWids) . " adet Haydut Kampı ve süresi dolan sığınaklar temizlendi.");
            } elseif ($op === 'spawn_wave') {
                $spawnCount = max(1, min(30, (int)($_POST['spawn_count'] ?? 5)));
                $robCfg = GameRulesConfig::get($prefix, true)['robber'] ?? [];
                $lootMult = max(0.1, (float)($robCfg['loot_mult'] ?? 1.0));
                $troopMult = max(0.1, (float)($robCfg['troop_mult'] ?? 1.0));
                $treasureMult = max(0.1, (float)($robCfg['treasure_mult'] ?? 1.0));
                $exists = query("SELECT `uid` FROM `{$prefix}user` WHERE `uid`=2")->fetchColumn();
                if (!$exists) {
                    query("INSERT INTO `{$prefix}user` (`uid`, `username`, `email`, `tribe`, `gold`, `silver`, `plus`, `tutorial`, `lastLogin`, `role`, `is_admin`) VALUES (2, 'Haydutlar', 'robber@npc.local', 2, '0', 0, '0', 100, ?, 'npc', 0)", [time()]);
                }
                $campNames = ['Haydut Kampı', 'Haydut Sığınağı', 'Karanlık İni', 'Soyguncu Karargahı', 'Eşkıya Kampı'];
                $anchors = query("SELECT `uid`, `kingdom` FROM `{$prefix}user` WHERE `uid` > 10 AND (`is_bot`=0 OR `is_bot` IS NULL) ORDER BY RAND() LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
                $spawned = 0;
                for ($i = 0; $i < $spawnCount; $i++) {
                    $tile = query("SELECT w.id FROM `{$prefix}world` w LEFT JOIN `{$prefix}village` v ON v.wid = w.id WHERE w.fieldtype > 0 AND w.oasistype = 0 AND v.wid IS NULL AND ABS(w.x) <= 45 AND ABS(w.y) <= 45 ORDER BY RAND() LIMIT 1")->fetchColumn();
                    if (!$tile) continue;
                    $loot = (int)round(rand(3000, 12000) * $lootMult);
                    createVillageComplete($prefix, 2, 'Haydutlar', $tile, $campNames[array_rand($campNames)] . ' #' . rand(10, 99), rand(15, 45));
                    query("UPDATE `{$prefix}village` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `maxstore`=?, `maxcrop`=?, `capitel`=0 WHERE `wid`=?", [$loot, $loot, $loot, $loot, max(25000, $loot + 5000), max(25000, $loot + 5000), $tile]);
                    $u1 = max(1, (int)round(rand(15, 65) * $troopMult));
                    $u2 = max(1, (int)round(rand(10, 40) * $troopMult));
                    $u3 = max(0, (int)round(rand(5, 25) * $troopMult));
                    query("INSERT INTO `{$prefix}units` (`wid`, `u1`, `u2`, `u3`, `u4`, `u5`, `u6`, `u7`, `u8`, `u9`, `u10`, `u11`) VALUES (?, ?, ?, ?, 0, 0, 0, 0, 0, 0, 0, 0)", [$tile, $u1, $u2, $u3]);
                    $uidRow = $engine->sql->lastInsertId();
                    query("INSERT INTO `{$prefix}troop_stay` (`wid`, `owner`, `unit`) VALUES (?, 2, ?)", [$tile, $uidRow]);
                    if (!empty($anchors)) {
                        $anc = $anchors[$i % count($anchors)];
                        try {
                            query("INSERT INTO `{$prefix}robber` (`owner`, `kingdom`, `wood`, `clay`, `iron`, `crop`, `treasure`, `troop`, `expire`, `wid`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)", [
                                (int)$anc['uid'], (int)($anc['kingdom'] ?? 0), $loot, $loot, $loot, $loot, max(1, (int)round(rand(5, 30) * $treasureMult)), "1:{$u1},2:{$u2},3:{$u3}", time() + 86400 * 2, $tile
                            ]);
                        } catch (Throwable $e) {}
                    }
                    $spawned++;
                }
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'spawn_robber_wave', ?, ?)", [$sid, "Spawned {$spawned} robber camps", time()]); } catch (Throwable $e) {}
                flashMsg('success', "{$spawned} adet Haydut Kampı (aktif çarpanlarla) haritaya eklendi!");
            }
            $redirect = "index.php?sid={$sid}&tab=robbers_oases" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_respawn_oasis_animals':
            $limit = max(1, min(200, (int)($_POST['oasis_limit'] ?? 30)));
            $oases = query("SELECT w.id, w.oasistype, w.bonus FROM `{$prefix}world` w LEFT JOIN `{$prefix}troop_stay` ts ON ts.wid = w.id WHERE w.oasistype > 0 AND ts.id IS NULL ORDER BY RAND() LIMIT " . (int)$limit)->fetchAll(PDO::FETCH_ASSOC);
            $filled = 0;
            foreach ($oases as $o) {
                $mult = ($o['bonus'] == '50') ? 2 : 1;
                $u = array_fill(1, 11, 0);
                $ot = (int)$o['oasistype'];
                if ($ot == 1) { $u[1] = rand(8, 20) * $mult; $u[5] = rand(4, 12) * $mult; $u[6] = rand(2, 8) * $mult; }
                elseif ($ot == 2) { $u[2] = rand(8, 18) * $mult; $u[5] = rand(4, 10) * $mult; $u[7] = rand(1, 5) * $mult; }
                elseif ($ot == 3) { $u[1] = rand(6, 15) * $mult; $u[4] = rand(5, 14) * $mult; $u[6] = rand(3, 8) * $mult; }
                else { $u[3] = rand(6, 16) * $mult; $u[8] = rand(2, 6) * $mult; if ($mult > 1) $u[9] = rand(1, 4); }
                query("INSERT INTO `{$prefix}units` (`wid`,`u1`,`u2`,`u3`,`u4`,`u5`,`u6`,`u7`,`u8`,`u9`,`u10`,`u11`) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)", [$o['id'], $u[1], $u[2], $u[3], $u[4], $u[5], $u[6], $u[7], $u[8], $u[9], $u[10], $u[11]]);
                $uidRow = $engine->sql->lastInsertId();
                query("INSERT INTO `{$prefix}troop_stay` (`wid`, `owner`, `unit`) VALUES (?, 0, ?)", [$o['id'], $uidRow]);
                $filled++;
            }
            try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'respawn_oasis_animals', ?, ?)", [$sid, "Respawned animals in {$filled} empty oases", time()]); } catch (Throwable $e) {}
            flashMsg('success', "{$filled} adet boş vaha doğa hayvanlarıyla yeniden dolduruldu!");
            $redirect = "index.php?sid={$sid}&tab=robbers_oases" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_diplomacy_op':
            try {
                query("CREATE TABLE IF NOT EXISTS `{$prefix}kingdom_treaty` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `fromKingdomId` INT NOT NULL,
                    `toKingdomId` INT NOT NULL,
                    `type` INT NOT NULL DEFAULT 1,
                    `status` TINYINT NOT NULL DEFAULT 0,
                    `createdAt` INT NOT NULL DEFAULT 0
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                query("CREATE TABLE IF NOT EXISTS `{$prefix}society` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `name` VARCHAR(120) NOT NULL,
                    `description` TEXT NULL,
                    `attitude` INT NOT NULL DEFAULT 0,
                    `sharedInformations` INT NOT NULL DEFAULT 0,
                    `founderId` INT NOT NULL,
                    `createdAt` INT NOT NULL DEFAULT 0
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                query("CREATE TABLE IF NOT EXISTS `{$prefix}society_member` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `societyId` INT NOT NULL,
                    `playerId` INT NOT NULL,
                    `role` TINYINT NOT NULL DEFAULT 0,
                    UNIQUE KEY `uniq_soc_player` (`societyId`, `playerId`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            } catch (Throwable $e) {}

            $op = $_POST['op'] ?? '';
            if ($op === 'create_treaty') {
                $fromKid = (int)($_POST['from_kid'] ?? 0);
                $toKid = (int)($_POST['to_kid'] ?? 0);
                $tType = max(1, min(4, (int)($_POST['treaty_type'] ?? 1)));
                $tStatus = !empty($_POST['treaty_status']) ? 1 : 0;
                if ($fromKid > 0 && $toKid > 0 && $fromKid !== $toKid) {
                    $existing = query("SELECT `id` FROM `{$prefix}kingdom_treaty` WHERE (`fromKingdomId`=? AND `toKingdomId`=?) OR (`fromKingdomId`=? AND `toKingdomId`=?) LIMIT 1", [$fromKid, $toKid, $toKid, $fromKid])->fetchColumn();
                    if ($existing) {
                        query("UPDATE `{$prefix}kingdom_treaty` SET `fromKingdomId`=?, `toKingdomId`=?, `type`=?, `status`=?, `createdAt`=? WHERE `id`=?", [$fromKid, $toKid, $tType, $tStatus, time(), $existing]);
                    } else {
                        query("INSERT INTO `{$prefix}kingdom_treaty` (`fromKingdomId`, `toKingdomId`, `type`, `status`, `createdAt`) VALUES (?, ?, ?, ?, ?)", [$fromKid, $toKid, $tType, $tStatus, time()]);
                    }
                    try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'create_treaty', ?, ?)", [$sid, "Treaty {$fromKid} <-> {$toKid} type={$tType} status={$tStatus}", time()]); } catch (Throwable $e) {}
                    flashMsg('success', "Krallık antlaşması oluşturuldu / güncellendi (#{$fromKid} <-> #{$toKid}).");
                } else {
                    flashMsg('danger', "İki farklı geçerli krallık seçmelisiniz.");
                }
            } elseif ($op === 'approve_treaty') {
                $tid = (int)($_POST['treaty_id'] ?? 0);
                query("UPDATE `{$prefix}kingdom_treaty` SET `status`=1 WHERE `id`=?", [$tid]);
                flashMsg('success', "Antlaşma (#{$tid}) onaylandı ve aktif hale getirildi.");
            } elseif ($op === 'cancel_treaty') {
                $tid = (int)($_POST['treaty_id'] ?? 0);
                query("DELETE FROM `{$prefix}kingdom_treaty` WHERE `id`=?", [$tid]);
                flashMsg('warning', "Antlaşma (#{$tid}) iptal edildi / silindi.");
            } elseif ($op === 'close_society') {
                $socId = (int)($_POST['society_id'] ?? 0);
                query("DELETE FROM `{$prefix}society_member` WHERE `societyId`=?", [$socId]);
                query("DELETE FROM `{$prefix}society` WHERE `id`=?", [$socId]);
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'close_society', ?, ?)", [$sid, "Closed secret society #{$socId}", time()]); } catch (Throwable $e) {}
                flashMsg('warning', "Gizli Cemiyet (#{$socId}) kapatıldı.");
            }
            $redirect = "index.php?sid={$sid}&tab=kingdoms" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_report_detail':
            $rid = (int)($_REQUEST['report_id'] ?? 0);
            $head = query("SELECT * FROM `{$prefix}report_head` WHERE `id`=? LIMIT 1", [$rid])->fetch(PDO::FETCH_ASSOC);
            $body = $head ? query("SELECT * FROM `{$prefix}report_body` WHERE `ref`=? LIMIT 1", [$head['body']])->fetch(PDO::FETCH_ASSOC) : null;
            $appliedScopes = [];
            try {
                query("CREATE TABLE IF NOT EXISTS `global_report_rollbacks` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `sid` INT NOT NULL DEFAULT 1,
                    `report_head_id` INT NOT NULL,
                    `report_ref` VARCHAR(64) NOT NULL,
                    `scope` VARCHAR(48) NOT NULL,
                    `details` TEXT NULL,
                    `created_at` INT NOT NULL DEFAULT 0,
                    UNIQUE KEY `uniq_rb` (`sid`, `report_head_id`, `scope`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                $appliedScopes = query("SELECT `scope`, `details`, `created_at` FROM `global_report_rollbacks` WHERE `sid`=? AND `report_head_id`=?", [$sid, $rid])->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {}
            header('Content-Type: application/json; charset=utf-8');
            if (!$head || !$body) {
                echo json_encode(['ok' => false, 'error' => 'Rapor bulunamadı']);
                exit;
            }
            echo json_encode([
                'ok' => true,
                'head' => $head,
                'source_data' => json_decode($body['source_data'] ?? '{}', true) ?: [],
                'target_data' => json_decode($body['target_data'] ?? '{}', true) ?: [],
                'detail_data' => json_decode($body['detail_data'] ?? '{}', true) ?: [],
                'module_source' => json_decode($body['module_source'] ?? '{}', true) ?: [],
                'module_target' => json_decode($body['module_target'] ?? '{}', true) ?: [],
                'rollbacks' => $appliedScopes,
            ], JSON_UNESCAPED_UNICODE);
            exit;

        case 'admin_rollback_battle_report':
            $rid = (int)($_POST['report_id'] ?? 0);
            $scopes = isset($_POST['rb_scopes']) && is_array($_POST['rb_scopes']) ? $_POST['rb_scopes'] : [];
            if (empty($scopes)) {
                flashMsg('warning', 'İade / telafi için en az bir kapsam seçmelisiniz.');
                $redirect = "index.php?sid={$sid}&tab=battle_reports" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
                break;
            }
            try {
                query("CREATE TABLE IF NOT EXISTS `global_report_rollbacks` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `sid` INT NOT NULL DEFAULT 1,
                    `report_head_id` INT NOT NULL,
                    `report_ref` VARCHAR(64) NOT NULL,
                    `scope` VARCHAR(48) NOT NULL,
                    `details` TEXT NULL,
                    `created_at` INT NOT NULL DEFAULT 0,
                    UNIQUE KEY `uniq_rb` (`sid`, `report_head_id`, `scope`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            } catch (Throwable $e) {}

            $head = query("SELECT * FROM `{$prefix}report_head` WHERE `id`=? LIMIT 1", [$rid])->fetch(PDO::FETCH_ASSOC);
            $body = $head ? query("SELECT * FROM `{$prefix}report_body` WHERE `ref`=? LIMIT 1", [$head['body']])->fetch(PDO::FETCH_ASSOC) : null;
            if (!$head || !$body) {
                flashMsg('danger', 'Savaş raporu bulunamadı.');
                $redirect = "index.php?sid={$sid}&tab=battle_reports" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
                break;
            }

            $srcData = json_decode($body['source_data'] ?? '{}', true) ?: [];
            $tgtData = json_decode($body['target_data'] ?? '{}', true) ?: [];
            $detData = json_decode($body['detail_data'] ?? '{}', true) ?: [];
            $modSrc = json_decode($body['module_source'] ?? '{}', true) ?: [];
            $modTgt = json_decode($body['module_target'] ?? '{}', true) ?: [];

            $restoreUnitsHelper = function($targetWid, $targetPid, $lostTroops) use ($prefix, $engine) {
                if ($targetWid <= 0 || !is_array($lostTroops)) return 0;
                $vExists = query("SELECT `wid` FROM `{$prefix}village` WHERE `wid`=? LIMIT 1", [$targetWid])->fetchColumn();
                if (!$vExists) return 0;
                $stayRow = query("SELECT `id`, `unit` FROM `{$prefix}troop_stay` WHERE `wid`=? AND `owner`=? LIMIT 1", [$targetWid, $targetPid])->fetch(PDO::FETCH_ASSOC);
                if (!$stayRow) {
                    query("INSERT INTO `{$prefix}units` (`wid`,`u1`,`u2`,`u3`,`u4`,`u5`,`u6`,`u7`,`u8`,`u9`,`u10`,`u11`) VALUES (?,0,0,0,0,0,0,0,0,0,0,0)", [$targetWid]);
                    $unitId = (int)$engine->sql->lastInsertId();
                    query("INSERT INTO `{$prefix}troop_stay` (`wid`,`owner`,`unit`) VALUES (?,?,?)", [$targetWid, $targetPid, $unitId]);
                } else {
                    $unitId = (int)$stayRow['unit'];
                }
                $restoredSum = 0;
                for ($slot = 1; $slot <= 11; $slot++) {
                    $qty = max(0, (int)($lostTroops[(string)$slot] ?? ($lostTroops[$slot] ?? 0)));
                    if ($qty > 0) {
                        query("UPDATE `{$prefix}units` SET `u{$slot}`=`u{$slot}`+? WHERE `id`=?", [$qty, $unitId]);
                        $restoredSum += $qty;
                        if ($slot === 11 && $targetPid > 0) {
                            query("UPDATE `{$prefix}hero` SET `dead`=0, `health`=GREATEST(`health`, 100) WHERE `owner`=?", [$targetPid]);
                        }
                    }
                }
                return $restoredSum;
            };

            $didMsgs = [];
            $now = time();
            foreach ($scopes as $sc) {
                if (!in_array($sc, ['attacker_troops', 'defender_troops', 'loot', 'buildings'], true)) continue;
                $already = query("SELECT `id` FROM `global_report_rollbacks` WHERE `sid`=? AND `report_head_id`=? AND `scope`=? LIMIT 1", [$sid, $rid, $sc])->fetchColumn();
                if ($already) {
                    $didMsgs[] = "{$sc}: zaten iade edilmiş (atlandı)";
                    continue;
                }
                $desc = '';
                if ($sc === 'attacker_troops') {
                    $aBody = $modSrc['body'] ?? [];
                    $aWid = (int)($aBody['wid'] ?? ($srcData['villageId'] ?? 0));
                    $aPid = (int)($aBody['playerId'] ?? ($srcData['playerId'] ?? 0));
                    $cnt = $restoreUnitsHelper($aWid, $aPid, $aBody['lostTroops'] ?? []);
                    $desc = "Restored {$cnt} attacker units to WID {$aWid}";
                } elseif ($sc === 'defender_troops') {
                    $dBody = $modTgt['body'] ?? [];
                    $dWid = (int)($dBody['wid'] ?? ($tgtData['villageId'] ?? 0));
                    $dPid = (int)($dBody['playerId'] ?? ($tgtData['playerId'] ?? 0));
                    $cnt = $restoreUnitsHelper($dWid, $dPid, $dBody['lostTroops'] ?? []);
                    $desc = "Restored {$cnt} defender units to WID {$dWid}";
                } elseif ($sc === 'loot') {
                    $dWid = (int)($tgtData['villageId'] ?? 0);
                    $bounty = $detData['bounty'] ?? [];
                    $w = max(0, (int)($bounty['wood'] ?? 0));
                    $c = max(0, (int)($bounty['clay'] ?? 0));
                    $i = max(0, (int)($bounty['iron'] ?? 0));
                    $cr = max(0, (int)($bounty['crop'] ?? 0));
                    if ($dWid > 0 && ($w + $c + $i + $cr) > 0) {
                        query("UPDATE `{$prefix}village` SET `wood`=LEAST(`maxstore`, `wood`+?), `clay`=LEAST(`maxstore`, `clay`+?), `iron`=LEAST(`maxstore`, `iron`+?), `crop`=LEAST(`maxcrop`, `crop`+?) WHERE `wid`=?", [$w, $c, $i, $cr, $dWid]);
                    }
                    $desc = "Restored loot ({$w}/{$c}/{$i}/{$cr}) to WID {$dWid}";
                } elseif ($sc === 'buildings') {
                    $dWid = (int)($tgtData['villageId'] ?? 0);
                    $mods = $detData['extraModules'] ?? [];
                    $fixed = 0;
                    if ($dWid > 0 && is_array($mods)) {
                        foreach ($mods as $em) {
                            if (($em['name'] ?? '') !== 'damage') continue;
                            $eb = $em['body'] ?? [];
                            $bt = (int)($eb['buildingType'] ?? 0);
                            $origLvl = (int)($eb['buildingOriginalLevel'] ?? 0);
                            $finLvl = (int)($eb['buildingFinalLevel'] ?? 0);
                            if ($bt > 0 && $origLvl > $finLvl) {
                                $fRow = query("SELECT `id`, `level` FROM `{$prefix}field` WHERE `wid`=? AND (`type`=? OR (`type`=0 AND `level`=0)) ORDER BY (`type`=?) DESC, `level` ASC LIMIT 1", [$dWid, $bt, $bt])->fetch(PDO::FETCH_ASSOC);
                                if ($fRow) {
                                    query("UPDATE `{$prefix}field` SET `type`=?, `level`=GREATEST(`level`, ?) WHERE `id`=?", [$bt, $origLvl, (int)$fRow['id']]);
                                    $fixed++;
                                }
                            }
                        }
                    }
                    $desc = "Restored {$fixed} damaged building(s) on WID {$dWid}";
                }

                query("INSERT INTO `global_report_rollbacks` (`sid`, `report_head_id`, `report_ref`, `scope`, `details`, `created_at`) VALUES (?, ?, ?, ?, ?, ?)", [
                    $sid, $rid, (string)$body['ref'], $sc, $desc, $now
                ]);
                try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'rollback_battle_report', ?, ?)", [$sid, "Report #{$rid} [{$sc}]: {$desc}", $now]); } catch (Throwable $e) {}
                $didMsgs[] = $desc;
            }
            flashMsg('success', "Rapor #{$rid} telafi işlemi tamamlandı: " . implode(' | ', $didMsgs));
            $redirect = "index.php?sid={$sid}&tab=battle_reports" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        case 'admin_update_prestige':
            $targetUid = (int)($_POST['uid'] ?? 0);
            $mode = ($_POST['prestige_mode'] ?? 'add') === 'set' ? 'set' : 'add';
            $amount = (int)($_POST['prestige_amount'] ?? 0);
            $pUser = $targetUid > 0 ? query("SELECT `uid`, `username`, `email` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$targetUid])->fetch(PDO::FETCH_ASSOC) : null;
            if ($pUser) {
                $gRow = query("SELECT `uid`, `prestige` FROM `global_user` WHERE `email`=? OR `username`=? LIMIT 1", [$pUser['email'], $pUser['username']])->fetch(PDO::FETCH_ASSOC);
                if ($gRow) {
                    $newP = ($mode === 'set') ? max(0, $amount) : max(0, (int)$gRow['prestige'] + $amount);
                    query("UPDATE `global_user` SET `prestige`=? WHERE `uid`=?", [$newP, (int)$gRow['uid']]);
                    try { query("INSERT INTO `global_admin_logs` (`sid`, `action`, `details`, `created_at`) VALUES (?, 'update_prestige', ?, ?)", [$sid, "Set prestige of {$pUser['username']} (global #{$gRow['uid']}) -> {$newP}", time()]); } catch (Throwable $e) {}
                    flashMsg('success', "{$pUser['username']} adlı oyuncunun Prestij puanı {$newP} olarak güncellendi.");
                } else {
                    flashMsg('warning', "Bu sunucu hesabına bağlı global_user kaydı bulunamadı ({$pUser['email']}).");
                }
            } else {
                flashMsg('danger', "Oyuncu bulunamadı.");
            }
            $retTabP = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($_POST['ret_tab'] ?? 'game_rules')) ?: 'game_rules';
            $redirect = "index.php?sid={$sid}&tab={$retTabP}" . ($inGame ? "&in_game=1" : "") . ($adminLang ? "&admin_lang=" . urlencode($adminLang) : "");
            break;

        default:
            flashMsg('warning', 'Geçersiz işlem isteği.');
            break;
    }
} catch (Exception $e) {
    flashMsg('danger', 'Hata: ' . $e->getMessage());
}

header("Location: " . $redirect);
exit;
