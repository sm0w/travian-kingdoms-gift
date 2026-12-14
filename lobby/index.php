<?php
include_once __DIR__ . '/engine/session.php';
require_once dirname(__DIR__) . '/cdn/lang_helper.php';
if (isset($_GET['g_msid'])) {
    if ($_GET['g_msid'] == md5($_GET['gl5SessionKey'])) {
        header("Location: index.php#msid=" . $_GET['gl5SessionKey']);
        exit();
    } else {
        header("Location: ../");
        exit();
    }
}
if (!$engine->session->data->islogin) {
    header("Location: " . $index_url . "#logout");
    exit();
}

$settingsFile = dirname(__FILE__) . '/../site_settings.json';
$siteSettings = [];
if (file_exists($settingsFile)) {
    $siteSettings = json_decode(file_get_contents($settingsFile), true) ?: [];
}

$langConfigFile = dirname(__FILE__) . '/../languages.json';
$langConfig = file_exists($langConfigFile) ? json_decode(file_get_contents($langConfigFile), true) : [];
$defaultLang = $langConfig['default_language'] ?? 'tr';
$adminLanguages = $langConfig['languages'] ?? [
    'tr' => ['name' => 'Türkçe', 'enabled' => true],
    'en' => ['name' => 'English', 'enabled' => true],
    'de' => ['name' => 'Deutsch', 'enabled' => true]
];

$enabledLangs = [];
$adminLangNames = [];
foreach ($adminLanguages as $code => $info) {
    if (!empty($info['enabled'])) {
        $enabledLangs[] = $code;
        $adminLangNames[$code] = !empty($info['name']) ? $info['name'] : strtoupper($code);
    }
}
if (empty($enabledLangs)) {
    $enabledLangs = ['tr', 'en'];
    $adminLangNames = ['tr' => 'Türkçe', 'en' => 'English'];
}

$langCode = $defaultLang;
if (isset($_GET['lang']) && preg_match('/^[a-z]{2,5}$/', $_GET['lang'])) {
    $langCode = strtolower($_GET['lang']);
} elseif (isset($_COOKIE['lobby_lang']) && preg_match('/^[a-z]{2,5}$/', $_COOKIE['lobby_lang'])) {
    $langCode = strtolower($_COOKIE['lobby_lang']);
} elseif (isset($_COOKIE['language']) && preg_match('/^[a-z]{2,5}$/', $_COOKIE['language'])) {
    $langCode = strtolower($_COOKIE['language']);
} elseif (isset($_COOKIE['s1_lang']) && preg_match('/^[a-z]{2,5}$/', $_COOKIE['s1_lang'])) {
    $langCode = strtolower($_COOKIE['s1_lang']);
} elseif (isset($_COOKIE['lang']) && preg_match('/^[a-z]{2,5}$/', $_COOKIE['lang'])) {
    $langCode = strtolower($_COOKIE['lang']);
} elseif (defined('LANGUAGE')) {
    $langCode = LANGUAGE;
}

if (!in_array($langCode, $enabledLangs) && !empty($enabledLangs)) {
    $langCode = in_array($defaultLang, $enabledLangs) ? $defaultLang : $enabledLangs[0];
}
tk_set_lang_cookies($langCode, 's1_');

if (file_exists(__DIR__ . "/lang/{$langCode}.php")) {
    include_once __DIR__ . "/lang/{$langCode}.php";
} else {
    include_once __DIR__ . '/lang/en.php';
}

$currUid = isset($_SESSION['lobby_uid']) ? intval($_SESSION['lobby_uid']) : 1;
$u = query("SELECT * FROM `global_user` WHERE `uid`=?", [$currUid])->fetch(PDO::FETCH_ASSOC);
$currUser = $u ? $u['username'] : (isset($_SESSION['lobby_username']) ? $_SESSION['lobby_username'] : 'Player');
$currEmail = $u ? $u['email'] : (isset($_SESSION['lobby_email']) ? $_SESSION['lobby_email'] : '');
$currSignup = ($u && !empty($u['timed'])) ? date('d.m.Y H:i', intval($u['timed'])) : '---';
$isLobbyAdmin = ($u && (!empty($u['is_admin']) || (isset($u['role']) && $u['role'] === 'admin')));
if (!$isLobbyAdmin && !empty($currEmail)) {
    try {
        $gAdmin = query("SELECT `is_admin`, `role` FROM `s1_user` WHERE `email`=? LIMIT 1", [$currEmail])->fetch(PDO::FETCH_ASSOC);
        if ($gAdmin && (!empty($gAdmin['is_admin']) || ($gAdmin['role'] ?? '') === 'admin')) {
            $isLobbyAdmin = true;
        }
    } catch (Exception $e) {}
}

$calendarServers = [];
$calendarEvents = [];
try {
    $calendarServers = query("SELECT * FROM `global_server_data` WHERE `installed`=1 ORDER BY `sid` ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}
try {
    $calendarEvents = query("SELECT * FROM `global_calendar` WHERE `is_active`=1 ORDER BY `start_at` ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$avatarId = ($u && !empty($u['avatar_id'])) ? intval($u['avatar_id']) : 0;
$avt = null;
if ($avatarId > 0) {
    $avt = query("SELECT * FROM `global_avatar` WHERE `id`=?", [$avatarId])->fetch(PDO::FETCH_ASSOC);
}
if (!$avt && !empty($currEmail)) {
    $avt = query("SELECT * FROM `global_avatar` WHERE `email`=? ORDER BY `id` ASC LIMIT 1", [$currEmail])->fetch(PDO::FETCH_ASSOC);
    if ($avt) {
        $avatarId = intval($avt['id']);
        query("UPDATE `global_user` SET `avatar_id`=? WHERE `uid`=?", [$avatarId, $currUid]);
    }
}
if (!$avt) {
    query("INSERT INTO `global_avatar` (`email`,`gender`,`hairColor`,`beard`,`ear`,`eye`,`eyebrow`,`hair`,`mouth`,`nose`) VALUES (?,0,1,0,0,0,0,0,0,0)", [$currEmail]);
    $avatarId = $engine->sql->lastInsertId();
    $avt = query("SELECT * FROM `global_avatar` WHERE `id`=?", [$avatarId])->fetch(PDO::FETCH_ASSOC);
    query("UPDATE `global_user` SET `avatar_id`=? WHERE `uid`=?", [$avatarId, $currUid]);
}

if (!isset($_COOKIE['gl5PlayerId']) || $_COOKIE['gl5PlayerId'] != $currUid) {
    setcookie("gl5PlayerId", $currUid, time() + 1209600, "/");
}

// Build initial cache
$initialCache = [
    'Session:' . (isset($_SESSION['mellon_msid']) ? $_SESSION['mellon_msid'] : 'default') => [
        'name' => 'Session:' . (isset($_SESSION['mellon_msid']) ? $_SESSION['mellon_msid'] : 'default'),
        'data' => [
            "sessionId" => isset($_SESSION['mellon_msid']) ? $_SESSION['mellon_msid'] : 'default',
            "type" => 0,
            "country" => $langCode
        ]
    ],
    'Player:' . $currUid => [
        'name' => 'Player:' . $currUid,
        'data' => [
            "playerId" => (string)$currUid,
            "avatarName" => (string)$currUser,
            "userAccountIdentifier" => (string)$currUid,
            "isInstantAccount" => 0,
            "isActivated" => 1,
            "signupTime" => (string)$currSignup
        ]
    ],
    'UserAccountImage:' . $currUid => [
        'name' => 'UserAccountImage:' . $currUid,
        'data' => [
            "avatarIdentifier" => $avatarId,
            "userAccountIdentifier" => $currUid,
            "gender" => intval($avt['gender']),
            "hairColor" => intval($avt['hairColor']),
            "face" => [
                "beard" => intval($avt['beard']),
                "ear" => intval($avt['ear']),
                "eye" => intval($avt['eye']),
                "eyebrow" => intval($avt['eyebrow']),
                "hair" => intval($avt['hair']),
                "mouth" => intval($avt['mouth']),
                "nose" => intval($avt['nose'])
            ]
        ]
    ],
    'AvatarImage:' . $avatarId => [
        'name' => 'AvatarImage:' . $avatarId,
        'data' => [
            "avatarIdentifier" => $avatarId,
            "gender" => intval($avt['gender']),
            "hairColor" => intval($avt['hairColor']),
            "face" => [
                "beard" => intval($avt['beard']),
                "ear" => intval($avt['ear']),
                "eye" => intval($avt['eye']),
                "eyebrow" => intval($avt['eyebrow']),
                "hair" => intval($avt['hair']),
                "mouth" => intval($avt['mouth']),
                "nose" => intval($avt['nose'])
            ]
        ]
    ]
];

$avtList = $engine->avatar->getAll();
foreach ($avtList as $item) {
    if (strpos($item['name'], 'Collection:') === 0) {
        $initialCache[$item['name']] = [
            'name' => $item['name'],
            'items' => isset($item['data']['cache']) ? $item['data']['cache'] : []
        ];
    } else {
        $initialCache[$item['name']] = $item;
    }
}
$achvData = $engine->achv->get();
if (!empty($achvData['data']['cache'])) {
    foreach ($achvData['data']['cache'] as $achItem) {
        $initialCache[$achItem['name']] = $achItem;
    }
    $initialCache[$achvData['name']] = [
        'name' => $achvData['name'],
        'items' => $achvData['data']['cache']
    ];
}
$imgCol = $engine->avatar->getImage();
if (!empty($imgCol['data']['cache'])) {
    foreach ($imgCol['data']['cache'] as $imgItem) {
        $initialCache[$imgItem['name']] = $imgItem;
    }
    $initialCache[$imgCol['name']] = [
        'name' => $imgCol['name'],
        'items' => $imgCol['data']['cache']
    ];
}
$initialCache['Collection:Gold:en'] = ['name' => 'Collection:Gold:en', 'items' => []];
$initialCache['Collection:Gold:us'] = ['name' => 'Collection:Gold:us', 'items' => []];

// Header menus from site_settings or default
$headerMenus = $siteSettings['lobby_header_menu'] ?? [
    ["title_tr" => "Oyun Dünyaları", "title_en" => "Game Worlds", "url" => "#/", "target" => "_self", "icon" => "fa-compass"],
    ["title_tr" => "Şöhretler Salonu", "title_en" => "Hall of Fame", "url" => "#/hall-of-fame", "target" => "_self", "icon" => "fa-trophy"],
    ["title_tr" => "Forum", "title_en" => "Forum", "url" => ($siteSettings['forum_url'] ?? "https://forum.kingdoms.com/"), "target" => "_blank", "icon" => "fa-comments"],
    ["title_tr" => "Wiki", "title_en" => "Wiki", "url" => ($siteSettings['wiki_url'] ?? "https://wiki.kingdoms.com/"), "target" => "_blank", "icon" => "fa-book"],
    ["title_tr" => "Yardım", "title_en" => "Help Center", "url" => ($siteSettings['help_center_url'] ?? "https://help.kingdoms.com/"), "target" => "_blank", "icon" => "fa-question-circle"]
];

// Hall of Fame records dynamically built from real game worlds (global_server_data)
$hofRecords = [];
$endedWorldNames = [];
try {
    // Helper closure to resolve avatar_id by email
    $avatarByEmailCache = [];
    $getAvatarIdByEmail = function($email) use (&$avatarByEmailCache) {
        $email = (string)$email;
        if ($email === '') return 18;
        if (isset($avatarByEmailCache[$email])) return $avatarByEmailCache[$email];
        try {
            $aid = (int)query("SELECT `avatar_id` FROM `global_user` WHERE `email`=? LIMIT 1", [$email])->fetchColumn();
            if ($aid <= 0) {
                $aid = (int)query("SELECT `id` FROM `global_avatar` WHERE `email`=? ORDER BY `id` ASC LIMIT 1", [$email])->fetchColumn();
            }
            $avatarByEmailCache[$email] = $aid > 0 ? $aid : 18;
        } catch (Throwable $e) {
            $avatarByEmailCache[$email] = 18;
        }
        return $avatarByEmailCache[$email];
    };

    $hofServers = query("SELECT `sid`, `name`, `tag`, `prefix`, `start`, `ended`, `end_time`, `speed_world` FROM `global_server_data` WHERE `installed`=1 ORDER BY `sid` ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($hofServers as $srv) {
        if (!empty($srv['ended']) && !empty($srv['name'])) {
            $endedWorldNames[] = trim((string)$srv['name']);
        }
        $srvPrefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$srv['prefix']);
        if ($srvPrefix === '') continue;
        $playerCnt = 0;
        $topAtt = null;
        $topDef = null;
        $topKingdom = null;
        $wwRow = null;
        $tribes = [1 => 0, 2 => 0, 3 => 0];
        $roles = ['king' => 0, 'viceking' => 0, 'duke' => 0, 'governor' => 0];
        $topKingdoms = [];
        $topWws = [];
        $topPops = [];
        $topAttackers = [];
        $topDefenders = [];
        $topHeroes = [];

        try {
            $playerCnt = (int)query("SELECT COUNT(*) FROM `{$srvPrefix}user` WHERE `uid` > 10 AND (`role` IS NULL OR `role` != 'npc')")->fetchColumn();
        } catch (Throwable $e) {
            try { $playerCnt = (int)query("SELECT COUNT(*) FROM `{$srvPrefix}user` WHERE `uid` > 10")->fetchColumn(); } catch (Throwable $e2) {}
        }
        try {
            $tRows = query("SELECT `tribe`, COUNT(*) AS cnt FROM `{$srvPrefix}user` WHERE `uid` > 10 AND (`role` IS NULL OR `role` != 'npc') GROUP BY `tribe`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($tRows as $tr) {
                $tid = (int)$tr['tribe'];
                if (isset($tribes[$tid])) $tribes[$tid] = (int)$tr['cnt'];
            }
        } catch (Throwable $e) {}
        try {
            $kRows = query("SELECT `king`, `duke1`, `duke2`, `duke3`, `duke4` FROM `{$srvPrefix}kingdom`")->fetchAll(PDO::FETCH_ASSOC);
            $kingSet = [];
            $dukeSet = [];
            foreach ($kRows as $kr) {
                if ((int)$kr['king'] > 10) $kingSet[(int)$kr['king']] = true;
                foreach (['duke1','duke2','duke3','duke4'] as $dk) {
                    if (!empty($kr[$dk]) && (int)$kr[$dk] > 10) $dukeSet[(int)$kr[$dk]] = true;
                }
            }
            $roles['king'] = count($kingSet);
            $roles['duke'] = count($dukeSet);
            $roles['governor'] = max(0, $playerCnt - $roles['king'] - $roles['viceking'] - $roles['duke']);
        } catch (Throwable $e) {}
        try {
            $rows = query("SELECT `uid`, `username`, `email`, `attp` FROM `{$srvPrefix}user` WHERE `uid` > 10 AND (`role` IS NULL OR `role` != 'npc') ORDER BY `attp` DESC, `uid` ASC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $topAttackers[] = ['name' => $r['username'], 'score' => (int)$r['attp'], 'avatarId' => $getAvatarIdByEmail($r['email'])];
            }
            if (!empty($rows) && (int)$rows[0]['attp'] > 0) $topAtt = $rows[0];
        } catch (Throwable $e) {}
        try {
            $rows = query("SELECT `uid`, `username`, `email`, `defp` FROM `{$srvPrefix}user` WHERE `uid` > 10 AND (`role` IS NULL OR `role` != 'npc') ORDER BY `defp` DESC, `uid` ASC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $topDefenders[] = ['name' => $r['username'], 'score' => (int)$r['defp'], 'avatarId' => $getAvatarIdByEmail($r['email'])];
            }
            if (!empty($rows) && (int)$rows[0]['defp'] > 0) $topDef = $rows[0];
        } catch (Throwable $e) {}
        try {
            $rows = query(
                "SELECT u.`uid`, u.`username`, u.`email`, COALESCE(SUM(v.`pop`), 0) AS total_pop
                 FROM `{$srvPrefix}user` u
                 LEFT JOIN `{$srvPrefix}village` v ON v.`owner` = u.`uid`
                 WHERE u.`uid` > 10 AND (u.`role` IS NULL OR u.`role` != 'npc')
                 GROUP BY u.`uid`
                 ORDER BY total_pop DESC, u.`uid` ASC LIMIT 3"
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $topPops[] = ['name' => $r['username'], 'score' => (int)$r['total_pop'], 'avatarId' => $getAvatarIdByEmail($r['email'])];
            }
        } catch (Throwable $e) {}
        try {
            $rows = query(
                "SELECT u.`uid`, u.`username`, u.`email`, COALESCE(h.`xp`, 0) AS hero_xp, COALESCE(h.`level`, 0) AS hero_lvl
                 FROM `{$srvPrefix}user` u
                 LEFT JOIN `{$srvPrefix}hero` h ON h.`owner` = u.`uid`
                 WHERE u.`uid` > 10 AND (u.`role` IS NULL OR u.`role` != 'npc')
                 ORDER BY hero_xp DESC, u.`uid` ASC LIMIT 3"
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $topHeroes[] = ['name' => $r['username'], 'score' => (int)$r['hero_xp'], 'level' => (int)$r['hero_lvl'], 'avatarId' => $getAvatarIdByEmail($r['email'])];
            }
        } catch (Throwable $e) {}
        try {
            $kList = query(
                "SELECT k.`id`, k.`tag`, (COALESCE(k.`vca`, 0) + COALESCE(k.`vcw`, 0)) AS vpoint, u.`username` AS king_name, u.`email` AS king_email
                 FROM `{$srvPrefix}kingdom` k
                 LEFT JOIN `{$srvPrefix}user` u ON u.`uid` = k.`king`
                 ORDER BY vpoint DESC, k.`id` ASC LIMIT 3"
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($kList as $kr) {
                $vStats = query(
                    "SELECT COUNT(v.`wid`) AS v_cnt, COALESCE(SUM(v.`pop`), 0) AS v_pop
                     FROM `{$srvPrefix}village` v
                     JOIN `{$srvPrefix}user` mu ON mu.`uid` = v.`owner`
                     WHERE mu.`kingdom` = ?",
                    [$kr['id']]
                )->fetch(PDO::FETCH_ASSOC);
                $topKingdoms[] = [
                    'name' => !empty($kr['tag']) ? $kr['tag'] : ('Krallık #' . $kr['id']),
                    'points' => (int)$kr['vpoint'],
                    'kingName' => $kr['king_name'] ?: '-',
                    'kingAvatarId' => $getAvatarIdByEmail($kr['king_email'] ?? ''),
                    'villages' => (int)($vStats['v_cnt'] ?? 0),
                    'pop' => (int)($vStats['v_pop'] ?? 0),
                ];
            }
            if (!empty($kList)) $topKingdom = $kList[0];
        } catch (Throwable $e) {}
        try {
            $wwRows = query(
                "SELECT u.`username`, u.`email`, f.`level`, k.`tag` AS k_tag
                 FROM `{$srvPrefix}field` f
                 JOIN `{$srvPrefix}village` v ON v.`wid` = f.`wid`
                 JOIN `{$srvPrefix}user` u ON u.`uid` = v.`owner`
                 LEFT JOIN `{$srvPrefix}kingdom` k ON k.`id` = u.`kingdom`
                 WHERE f.`type` = 40 AND f.`level` > 0 AND u.`uid` > 10
                 ORDER BY f.`level` DESC LIMIT 3"
            )->fetchAll(PDO::FETCH_ASSOC);
            $wwContrib = [50, 33, 25];
            foreach ($wwRows as $idx => $wr) {
                $topWws[] = [
                    'kingdom' => !empty($wr['k_tag']) ? $wr['k_tag'] : '-',
                    'level' => (int)$wr['level'],
                    'owner' => $wr['username'],
                    'avatarId' => $getAvatarIdByEmail($wr['email']),
                    'contrib' => $wwContrib[$idx] ?? 0,
                ];
            }
            if (!empty($wwRows)) $wwRow = $wwRows[0];
        } catch (Throwable $e) {}

        $wwLevel = $wwRow ? (int)$wwRow['level'] : 0;
        $isEnded = !empty($srv['ended']) || ($wwLevel >= 100);
        $speedVal = max(1, (int)($srv['speed_world'] ?? 1));
        $srvTitle = trim((string)$srv['name']);
        if (!empty($srv['tag'])) {
            $srvTitle .= ' (' . $srv['tag'] . ', ' . $speedVal . 'x)';
        }
        $endDateDisplay = $langCode == 'tr' ? 'Devam ediyor' : 'Active';
        if ($isEnded) {
            $endDateDisplay = !empty($srv['end_time'])
                ? date('d.m.Y H:i', (int)$srv['end_time'])
                : ($langCode == 'tr' ? 'Tamamlandı' : 'Finished');
        }
        $durationDays = !empty($srv['start'])
            ? max(1, (int)floor(((($isEnded && !empty($srv['end_time'])) ? (int)$srv['end_time'] : time()) - (int)$srv['start']) / 86400))
            : 1;
        $winnerKingdomLabel = '-';
        if ($topKingdom) {
            $kTag = !empty($topKingdom['tag']) ? '[' . $topKingdom['tag'] . '] ' : '';
            $kName = !empty($topKingdom['king_name']) ? $topKingdom['king_name'] : ('Krallık #' . $topKingdom['id']);
            $winnerKingdomLabel = trim($kTag . $kName);
        }

        $hofRecords[] = [
            'id' => (int)$srv['sid'],
            'name' => $srvTitle,
            'category' => 'tr',
            'image_type' => $speedVal > 1 ? 'speed' : 'standard',
            'is_ended' => $isEnded,
            'start_date' => !empty($srv['start']) ? date('d.m.Y', (int)$srv['start']) : '-',
            'ww_activation' => '-',
            'end_date' => $endDateDisplay,
            'duration_days' => $durationDays . ($langCode == 'tr' ? ' gün' : ' days'),
            'speed' => $speedVal . 'x',
            'players_count_raw' => $playerCnt,
            'players_count' => number_format($playerCnt, 0, ',', '.'),
            'winner_alliance' => $winnerKingdomLabel,
            'winner_player' => $wwRow ? ($wwRow['username'] . ($langCode == 'tr' ? ' (Seviye ' . $wwLevel . ')' : ' (Level ' . $wwLevel . ')')) : '-',
            'top_attacker' => $topAtt ? ($topAtt['username'] . ' (' . number_format((int)$topAtt['attp'], 0, ',', '.') . ')') : '-',
            'top_defender' => $topDef ? ($topDef['username'] . ' (' . number_format((int)$topDef['defp'], 0, ',', '.') . ')') : '-',
            'tribes' => $tribes,
            'roles' => $roles,
            'top_kingdoms' => $topKingdoms,
            'top_wws' => $topWws,
            'top_pops' => $topPops,
            'top_attackers' => $topAttackers,
            'top_defenders' => $topDefenders,
            'top_heroes' => $topHeroes,
        ];
    }
} catch (Throwable $e) {}

// Kingdoms News from global_news
$newsItems = [];
try {
    $newsItems = query("SELECT * FROM `global_news` WHERE `is_active`=1 ORDER BY `published_at` DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

$formattedNews = [];
foreach ($newsItems as $n) {
    $formattedNews[] = [
        'title' => $n['title'],
        'textContent' => $n['content'],
        'imageUrl' => $n['image_url'] ?: '',
        'linkUrl' => $n['link_url'] ?: '',
        'linkName' => ($langCode == 'tr' ? 'Daha Fazla Bilgi' : 'Read More'),
        'dateCreated' => intval($n['published_at'])
    ];
}

// Friends list
$friendsList = [];
try {
    $friendsList = query("SELECT f.*, u.username, u.email as user_email, u.avatar_id FROM `global_friends` f 
        JOIN `global_user` u ON (f.friend_id = u.uid AND f.user_id = ?) OR (f.user_id = u.uid AND f.friend_id = ?)
        WHERE f.user_id=? OR f.friend_id=?", [$currUid, $currUid, $currUid, $currUid])->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// === MOBILE LOBBY DATA PAYLOAD (<= 820px ONLY) ===
$mobMsid = !empty($currEmail) ? $engine->database->msid($currEmail) : '';
$mobPlayedWorlds = [];
$mobAvailableWorlds = [];
$mobRelativeTime = function($ts) use ($langCode) {
    $ts = (int)$ts;
    if ($ts <= 0) return $langCode === 'tr' ? 'Az önce' : 'Just now';
    $diff = max(0, time() - $ts);
    if ($diff < 90) return $langCode === 'tr' ? 'Az önce' : 'Just now';
    if ($diff < 3600) {
        $m = max(1, (int)floor($diff / 60));
        return $langCode === 'tr' ? ($m . ' dk. önce') : ($m . ' min ago');
    }
    if ($diff < 86400) {
        $h = max(1, (int)floor($diff / 3600));
        return $langCode === 'tr' ? ($h . ' saat önce') : ($h . 'h ago');
    }
    $d = (int)floor($diff / 86400);
    if ($d === 1) return $langCode === 'tr' ? 'Dün' : 'Yesterday';
    if ($d === 2) return $langCode === 'tr' ? 'Evvelsi gün' : '2 days ago';
    return $langCode === 'tr' ? ($d . ' gün önce') : ($d . ' days ago');
};

foreach ($calendarServers as $srv) {
    $srvPrefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($srv['prefix'] ?? ''));
    if ($srvPrefix === '') continue;
    $srvCountry = !empty($srv['country']) ? strtolower(trim((string)$srv['country'])) : 'en';
    $srvSpeed = max(1, (int)($srv['speed_world'] ?? 1));
    $srvEnded = !empty($srv['ended']);
    $srvFolder = !empty($srv['folder']) ? rtrim((string)$srv['folder'], '/') : 'http://ks1.localtest.me';
    $loginUrl = ($mobMsid !== '' && !$srvEnded)
        ? ($srvFolder . '/api/login.php?token=' . md5($mobMsid) . '&msid=' . urlencode($mobMsid) . '&msname=msid')
        : '#';
    $bannerImg = $srvSpeed > 1 ? '/static/media/apk/gameworld_speed.png' : '/static/media/apk/bg_lobby_worldselection.png';
    $daysSince = max(1, (int)round((time() - (int)($srv['start'] ?? time())) / 86400));

    $userWorldRow = null;
    if (!empty($currEmail)) {
        try {
            $userWorldRow = query("SELECT * FROM `{$srvPrefix}user` WHERE `email`=? LIMIT 1", [$currEmail])->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $userWorldRow = null;
        }
    }

    if ($userWorldRow) {
        $vInfo = ['cnt' => 1, 'pop' => 0];
        $incomingCnt = 0;
        try {
            $vr = query("SELECT COUNT(*) AS cnt, COALESCE(SUM(`pop`), 0) AS pop FROM `{$srvPrefix}village` WHERE `owner`=?", [(int)$userWorldRow['uid']])->fetch(PDO::FETCH_ASSOC);
            if ($vr) $vInfo = ['cnt' => max(1, (int)$vr['cnt']), 'pop' => (int)$vr['pop']];
            $incomingCnt = (int)query(
                "SELECT COUNT(*) FROM `{$srvPrefix}troop_move` m JOIN `{$srvPrefix}village` v ON v.`wid`=m.`to` WHERE v.`owner`=? AND m.`type` IN (3,4)",
                [(int)$userWorldRow['uid']]
            )->fetchColumn();
        } catch (Throwable $e) {}

        $mobPlayedWorlds[] = [
            'sid' => (int)$srv['sid'],
            'name' => (string)$srv['name'],
            'tag' => (string)($srv['tag'] ?? ''),
            'country' => $srvCountry,
            'speed' => $srvSpeed,
            'ended' => (bool)$srvEnded,
            'avatarId' => (int)($userWorldRow['avatar'] ?: $avatarId),
            'avatarName' => (string)$userWorldRow['username'],
            'villages' => $vInfo['cnt'],
            'pop' => $vInfo['pop'],
            'incoming' => $incomingCnt,
            'lastActionText' => $mobRelativeTime($userWorldRow['lastLogin'] ?? 0),
            'banner' => $bannerImg,
            'loginUrl' => $loginUrl,
            'days' => $daysSince,
        ];
    } elseif (!$srvEnded) {
        $regCount = 0;
        try {
            $regCount = (int)query("SELECT COUNT(*) FROM `{$srvPrefix}user` WHERE `uid` > 10")->fetchColumn();
        } catch (Throwable $e) {}
        $mobAvailableWorlds[] = [
            'sid' => (int)$srv['sid'],
            'name' => (string)$srv['name'],
            'tag' => (string)($srv['tag'] ?? ''),
            'country' => $srvCountry,
            'speed' => $srvSpeed,
            'recommended' => !empty($srv['recommended']),
            'players' => $regCount,
            'days' => $daysSince,
            'banner' => $bannerImg,
            'loginUrl' => $loginUrl,
        ];
    }
}

$mobAchvList = [];
$mobCompletedAchv = 0;
$mobCalcPrestige = 0;
if (!empty($achvData['data']['cache']) && is_array($achvData['data']['cache'])) {
    foreach ($achvData['data']['cache'] as $achEntry) {
        $ad = $achEntry['data'] ?? [];
        $aid = (int)($ad['id'] ?? 0);
        if ($aid <= 0) continue;
        $lvl = (int)($ad['level'] ?? 0);
        $maxLvl = max(1, (int)($ad['maxLevel'] ?? 1));
        $val = (int)($ad['value'] ?? 0);
        $endVal = max(1, (int)($ad['endValue'] ?? 1));
        $prest = (int)($ad['prestige'] ?? 10);
        if ($lvl > 0) {
            $mobCompletedAchv++;
            $mobCalcPrestige += $prest * $lvl;
        }
        $rawTitle = $language['Achievements.achievementName_' . $aid] ?? ('Achievement #' . $aid);
        $extraArr = is_object($ad['extraData'] ?? null) ? (array)$ad['extraData'] : (is_array($ad['extraData'] ?? null) ? $ad['extraData'] : []);
        if (!empty($extraArr['serverName'])) {
            $rawTitle = str_replace('{serverName}', (string)$extraArr['serverName'], $rawTitle);
        }
        $rawDesc = $language['Achievements.achievementText_' . $aid] ?? '';
        $fmtEnd = number_format($endVal, 0, ',', '.');
        $rawDesc = str_replace(['{x}', '{end}', '{value}'], [$fmtEnd, $fmtEnd, (string)$val], $rawDesc);

        $mobAchvList[] = [
            'id' => $aid,
            'category' => (int)($ad['category'] ?? 1),
            'title' => $rawTitle,
            'desc' => $rawDesc,
            'level' => $lvl,
            'maxLevel' => $maxLvl,
            'value' => $val,
            'endValue' => $endVal,
            'prestige' => $prest,
            'achieved' => !empty($ad['achieved']),
        ];
    }
}
$mobTotalPrestige = max((int)($u['prestige'] ?? 0), $mobCalcPrestige);
$mobPrestigeStars = min(3, max(0, (int)floor($mobTotalPrestige / 25)));
$mobPortraitUrl = '/api/public/player/getPotrait?type=account&id=' . (int)$currUid . '&size=120';
?>
<!DOCTYPE html>
<html dir="ltr">

    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="msapplication-tap-highlight" content="no" />
        <link rel="shortcut icon" href="<?php echo htmlspecialchars($siteSettings['favicon'] ?? '/favicon.ico'); ?>">
        <link rel="icon" type="image/x-icon" href="<?php echo htmlspecialchars($siteSettings['favicon'] ?? '/favicon.ico'); ?>">
        <title><?php echo htmlspecialchars($siteSettings['site_title'] ?? 'Travian Kingdoms'); ?></title>
        <link rel="stylesheet" href="<?php echo $cdn_url; ?>vendor/fontawesome/css/all.min.css">
        <?php if (!empty($siteSettings['lobby_logo'])): ?>
        <style>
            .logo-wrapper .header-logo {
                background-image: url('<?php echo htmlspecialchars($siteSettings['lobby_logo']); ?>') !important;
                background-size: contain !important;
                background-repeat: no-repeat !important;
                background-position: center !important;
                width: 170px !important;
                height: 48px !important;
            }
        </style>
        <?php endif; ?>
        <script>
            window.__INITIAL_STATE__ = {
                country: '<?php echo $langCode; ?>',
                locale: '<?php echo $langCode; ?>',
                cache: <?php echo json_encode($initialCache, JSON_UNESCAPED_UNICODE); ?>,
                newGameWorlds: {
                    recommended: <?php echo json_encode($engine->server->listServer(true), JSON_UNESCAPED_UNICODE); ?>,
                    other: []
                },
                newsFeed: <?php
                    $newsFeedMap = ['tr' => $formattedNews, 'en' => $formattedNews];
                    $newsFeedMap[$langCode] = $formattedNews;
                    echo json_encode($newsFeedMap, JSON_UNESCAPED_UNICODE);
                ?>,
                intl: {
                    messages: <?php echo json_encode($language, JSON_UNESCAPED_UNICODE); ?>
                },
                forms: {
                    changeName: {
                        value: "<?php echo addslashes($currUser); ?>",
                        errors: []
                    }
                },
                config: {
                    "backendUrl": "\/api\/index.php",
                    "redirectAfterLogout": "<?php echo $index_url; ?>#logout",
                    "environment": "live",
                    "node": {
                        "host": "<?php echo $domain; ?>",
                        "port": 8082,
                        "resource": "chat"
                    },
                    "avatar": {
                        "maxSitters": 2,
                        "maxDuals": 2
                    },
                    "links": {
                        "urlForum": "<?php echo addslashes($siteSettings['forum_url'] ?? 'https://forum.kingdoms.com/'); ?>",
                        "urlWiki": "<?php echo addslashes($siteSettings['wiki_url'] ?? '//wiki.kingdoms.com/'); ?>",
                        "urlHelpCenter": "<?php echo addslashes($siteSettings['help_center_url'] ?? '//help.kingdoms.com/'); ?>",
                        "urlPrivacy": "<?php echo addslashes(($siteSettings['legal_pages']['privacy']['mode'] ?? '') === 'custom' ? 'http://kingdoms.localtest.me/legal.php?page=privacy' : ($siteSettings['legal_pages']['privacy']['url'] ?? '//agb.traviangames.com/privacy-XX.pdf')); ?>",
                        "urlTerms": "<?php echo addslashes(($siteSettings['legal_pages']['terms']['mode'] ?? '') === 'custom' ? 'http://kingdoms.localtest.me/legal.php?page=terms' : ($siteSettings['legal_pages']['terms']['url'] ?? '//agb.traviangames.com/terms-XX.pdf')); ?>",
                        "urlGameRules": "<?php echo addslashes(($siteSettings['legal_pages']['rules']['mode'] ?? '') === 'custom' ? 'http://kingdoms.localtest.me/legal.php?page=rules' : ($siteSettings['legal_pages']['rules']['url'] ?? '//www.kingdoms.com/rules.php?lang=X')); ?>",
                        "urlBaseLink": "http://kingdoms.localtest.me/",
                        "urlImprint": "<?php echo addslashes(($siteSettings['legal_pages']['imprint']['mode'] ?? '') === 'custom' ? 'http://kingdoms.localtest.me/legal.php?page=imprint' : ($siteSettings['legal_pages']['imprint']['url'] ?? '//www.kingdoms.com/X/imprint/')); ?>"
                    },
                    "languages": {
                        "ae": "ar_AE",
                        "en": "en_US",
                        "ru": "ru_RU",
                        "cs": "cs_CZ",
                        "cz": "cs_CZ",
                        "da": "da_DK",
                        "dk": "da_DK",
                        "de": "de_DE",
                        "cl": "es_CL",
                        "es": "es_ES",
                        "et": "et_EE",
                        "ee": "et_EE",
                        "fr": "fr_FR",
                        "gb": "en_GB",
                        "hu": "hu_HU",
                        "id": "id_ID",
                        "it": "it_IT",
                        "lt": "lt_LT",
                        "lv": "lv_LV",
                        "nl": "nl_NL",
                        "pl": "pl_PL",
                        "br": "pt_BR",
                        "pt": "pt_PT",
                        "ro": "ro_RO",
                        "sk": "sk_SK",
                        "si": "sl_SI",
                        "sl": "sl_SI",
                        "tr": "tr_TR",
                        "uk": "uk_UA",
                        "us": "en_US",
                        "ua": "uk_UA",
                        "th": "th_TH"
                    },
                    "mellon": {
                        "url": "<?php echo $mellon_url; ?>",
                        "application": {
                            "countryId": false,
                            "instanceId": "gl-t5",
                            "languageId": false
                        },
                        "checkSession": "true",
                        "mellon": {
                            "cookie": {
                                "domain": ".<?php echo $domain; ?>"
                            }
                        }
                    }
                }
            };
            window.__INITIAL_STATE__.config.countries = {
                "admin": <?php echo json_encode(array_values($enabledLangs)); ?>
            };
            window.__INITIAL_STATE__.config.clusters = {};
            window.__INITIAL_STATE__.config.languageNames = <?php echo json_encode($adminLangNames, JSON_UNESCAPED_UNICODE); ?>;
            window.__INITIAL_STATE__.config.features = {
                "maxSitters": 2,
                "maxDuals": 2,
                "prestigeNeededForRename": 100,
                "enableAccountNameChange": true,
                "prestige": true,
                "achievements": true,
                "disableByTutorial": false,
                "cdnPrefix": "<?php echo $cdn_url; ?>lobby/live/",
                "goldTransferNotAllowedCountries": ["pl", "hu", "ru"]
            };
            window.__SITE_TITLE__ = "<?php echo addslashes($siteSettings['site_title'] ?? 'Travian Kingdoms'); ?>";
            window.__PORTAL_CONFIG__ = {
                forum: {
                    mode: "<?php echo addslashes($siteSettings['portal_modes']['forum'] ?? 'internal'); ?>",
                    url: "<?php echo addslashes($siteSettings['forum_url'] ?? 'https://forum.kingdoms.com/'); ?>"
                },
                blog: {
                    mode: "<?php echo addslashes($siteSettings['portal_modes']['blog'] ?? 'internal'); ?>",
                    url: "<?php echo addslashes($siteSettings['social_blog'] ?? 'https://blog.kingdoms.com/'); ?>"
                },
                wiki: {
                    mode: "<?php echo addslashes($siteSettings['portal_modes']['wiki'] ?? 'internal'); ?>",
                    url: "<?php echo addslashes($siteSettings['wiki_url'] ?? 'https://wiki.kingdoms.com/'); ?>"
                },
                help: {
                    mode: "<?php echo addslashes($siteSettings['portal_modes']['help'] ?? 'internal'); ?>",
                    url: "<?php echo addslashes($siteSettings['help_center_url'] ?? 'https://help.kingdoms.com/'); ?>"
                }
            };
        </script>
        <link href="/static/css/main.css?v=<?php echo filemtime(__DIR__ . '/static/css/main.css'); ?>" rel="stylesheet">
        <link href="/static/css/achievements-fix.css?v=<?php echo filemtime(__DIR__ . '/static/css/achievements-fix.css'); ?>" rel="stylesheet">
        
        <style>
            /* Navigation Buttons in Left Sidebar */
            #nav-sidebar .buttons {
                margin-left: 112px !important;
            }
            #hofNavBtnTablet,
            #adminNavBtnTablet {
                width: 40px;
                height: 38px;
                margin: 0;
                padding: 4px;
                box-sizing: border-box;
            }
            #hofNavBtnTablet a,
            #adminNavBtnTablet a {
                display: flex !important;
                align-items: center !important;
                justify-content: center !important;
                width: 100% !important;
                height: 28px !important;
                line-height: 26px !important;
                padding: 0 !important;
                text-align: center;
                cursor: pointer;
                text-decoration: none;
                box-sizing: border-box;
            }
            #hofNavBtnTablet a i,
            #adminNavBtnTablet a i {
                float: none !important;
                margin: 0 !important;
                padding: 0 !important;
                line-height: 1 !important;
                font-size: 14px !important;
                color: #5c4126 !important;
                display: inline-block !important;
            }
            #hofNavBtnTablet a:hover i,
            #adminNavBtnTablet a:hover i {
                color: #7b9e28 !important;
            }
            #hofNavBtnTablet a.active,
            #adminNavBtnTablet a.active {
                background: #a5c400 none !important;
                border-color: #799000 !important;
            }
            #hofNavBtnTablet a.active i,
            #adminNavBtnTablet a.active i {
                color: #ffffff !important;
            }
            #hofNavBtn a {
                display: flex;
                align-items: center;
                text-decoration: none;
                cursor: pointer;
            }
            #hofNavBtn a i {
                float: left;
                margin-left: 10px;
                margin-right: 10px;
                font-size: 14px;
                color: #5c4126;
                width: 16px;
                text-align: center;
            }
            #hofNavBtn a:hover i {
                color: #7b9e28;
            }
            #hofNavBtn a.active i {
                color: #ffffff !important;
            }
            #hofNavBtn a.active {
                color: #fff !important;
                background: #a5c400 none !important;
                text-shadow: none !important;
                border-color: #799000 !important;
            }
            #hofNavBtn a span, #adminNavBtn a span {
                font-size: 14px;
                font-weight: 700;
                overflow: hidden;
                text-overflow: ellipsis;
                white-space: nowrap;
            }

            /* Admin Panel Navigation Button (Royal Crimson & Gold) */
            #adminNavBtn a {
                display: flex;
                align-items: center;
                text-decoration: none;
                cursor: pointer;
                background: linear-gradient(180deg, #8c241d 0%, #631611 100%) !important;
                border-color: #c8963e !important;
                color: #fdecc8 !important;
                text-shadow: 0 1px 2px rgba(0,0,0,0.6) !important;
                box-shadow: inset 0 1px 0 rgba(255,220,140,0.35), 0 2px 4px rgba(0,0,0,0.25) !important;
            }
            #adminNavBtn a:hover {
                background: linear-gradient(180deg, #a62c24 0%, #7a1b15 100%) !important;
                color: #ffffff !important;
                border-color: #e6b44c !important;
            }
            #adminNavBtn a i {
                float: left;
                margin-left: 10px;
                margin-right: 10px;
                font-size: 14px;
                color: #f5c962 !important;
                width: 16px;
                text-align: center;
            }
            #adminNavBtnTablet {
                width: 40px;
                height: 38px;
                margin: 0;
            }
            #adminNavBtnTablet a {
                display: block;
                width: 40px;
                height: 38px;
                text-align: center;
                cursor: pointer;
                background: linear-gradient(180deg, #8c241d 0%, #631611 100%) !important;
                border-color: #c8963e !important;
            }
            #adminNavBtnTablet a i {
                color: #f5c962 !important;
            }

            /* Hall of Fame In-Page View — Travian Kingdoms Game Style */
            #hallOfFameCenterView {
                width: 646px;
                max-width: 96%;
                margin: 48px auto 0;
            }
            #hallOfFameCenterView .content-header {
                background: transparent !important;
                position: relative;
            }
            #hallOfFameCenterView .content-header h1 {
                min-width: 260px;
            }
            .hof-back-btn {
                position: absolute;
                left: 8px;
                top: 50%;
                transform: translateY(-50%);
                color: #463f39;
                font-size: 12px;
                font-weight: 700;
                text-decoration: none;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                gap: 4px;
                z-index: 3;
            }
            .hof-back-btn:hover { color: #799000; }
            .hof-card {
                background: linear-gradient(180deg, #fdfbf6 0%, #f5eedf 100%);
                border: 1px solid #c9b99d;
                border-radius: 5px;
                margin-bottom: 12px;
                padding: 12px 14px;
                box-shadow: inset 0 1px 0 rgba(255,255,255,0.85), 0 2px 6px rgba(55, 38, 18, 0.10);
                transition: border-color 0.15s ease, transform 0.15s ease;
                display: block;
            }
            .hof-card.hof-hidden {
                display: none !important;
            }
            .hof-card:hover {
                border-color: #b68934;
                transform: translateY(-1px);
            }
            .hof-card-thumb {
                width: 174px;
                height: 94px;
                flex-shrink: 0;
                border: 2px solid #9f8358;
                border-radius: 4px;
                overflow: hidden;
                position: relative;
                background-size: cover;
                background-position: center bottom;
                background-repeat: no-repeat;
                background-color: #ede8e1;
                box-shadow: inset 0 0 8px rgba(0,0,0,0.25);
            }
            .hof-card-thumb img {
                width: auto;
                height: 84px;
                position: absolute;
                bottom: 0;
                left: 50%;
                transform: translateX(-50%);
                object-fit: contain;
                display: block;
                filter: drop-shadow(0 2px 5px rgba(0,0,0,0.4));
            }
            .hof-details-link {
                color: #6b8714;
                font-size: 11px;
                font-weight: bold;
                text-decoration: none;
                cursor: pointer;
            }
            .hof-details-link:hover {
                color: #4d630a;
                text-decoration: underline;
            }
            .hof-detail-banner {
                width: 100%;
                height: 128px;
                border: 1px solid #c9b99d;
                border-radius: 3px;
                overflow: hidden;
                position: relative;
                background-size: cover;
                background-position: center bottom;
                margin-bottom: 12px;
            }
            .hof-detail-banner img {
                height: 124px;
                width: auto;
                position: absolute;
                bottom: 0;
                left: 50%;
                transform: translateX(-50%);
                object-fit: contain;
                filter: drop-shadow(0 2px 6px rgba(0,0,0,0.35));
            }
            .hof-section {
                margin-top: 18px;
            }
            .hof-section-title {
                font-size: 14px;
                font-weight: 700;
                color: #463f39;
                margin: 0 0 8px 0;
            }
            .hof-info-table, .hof-stat-table {
                width: 100%;
                border-collapse: collapse;
                font-size: 12px;
                color: #463f39;
            }
            .hof-info-table td {
                padding: 6px 4px;
                border-bottom: 1px solid #e4dfd7;
            }
            .hof-info-table tr:first-child td { border-top: 1px solid #e4dfd7; }
            .hof-info-table td:last-child { text-align: right; font-weight: 500; }
            .hof-stat-table th {
                font-size: 11.5px;
                font-weight: 600;
                color: #5c5349;
                padding: 6px 8px;
                border-top: 1px solid #d9d3ca;
                border-bottom: 1px solid #d9d3ca;
                text-align: left;
            }
            .hof-stat-table td {
                padding: 8px 8px;
                border-bottom: 1px solid #e4dfd7;
                vertical-align: middle;
            }
            .hof-chart-row {
                display: flex;
                align-items: center;
                gap: 18px;
                padding: 6px 0;
            }
            .hof-avatar-circle {
                width: 44px;
                height: 44px;
                border-radius: 50%;
                border: 2px solid #d2cbc0;
                background: #fff;
                object-fit: cover;
                display: inline-block;
                vertical-align: middle;
            }
            .hof-player-cell {
                display: flex;
                align-items: center;
                gap: 12px;
            }
            .hof-player-stack {
                display: flex;
                flex-direction: column;
                align-items: center;
                gap: 3px;
                font-size: 11.5px;
            }
            .hof-role-pill {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 22px;
                height: 22px;
                border-radius: 50%;
                font-size: 11px;
                color: #fff;
                margin-right: 6px;
                vertical-align: middle;
            }
            .hof-hero-podium {
                border: 1px solid #c9b99d;
                border-radius: 3px;
                overflow: hidden;
                background-image: url('/static/media/hof_heroRanking_standard.6effb7e4.png');
                background-size: 100% 100%;
                background-position: center bottom;
                background-repeat: no-repeat;
                height: 260px;
                padding: 20px 12px 12px;
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 10px;
                align-items: end;
                text-align: center;
            }
            .hof-hero-labels {
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 10px;
                text-align: center;
                padding: 8px 12px 2px;
                font-size: 12px;
                color: #463f39;
            }
            .hof-hero-slot {
                display: flex;
                flex-direction: column;
                align-items: center;
                position: relative;
            }
            .hof-hero-portrait-wrap {
                position: relative;
                width: 92px;
                height: 92px;
                margin-bottom: 6px;
            }
            .hof-hero-portrait {
                width: 86px;
                height: 86px;
                border-radius: 50%;
                border: 3px solid #fff;
                box-shadow: 0 3px 10px rgba(0,0,0,0.35);
                object-fit: cover;
                background: #f5eedf;
            }
            .hof-hero-medal-badge {
                position: absolute;
                left: -6px;
                bottom: -2px;
            }

            /* Travian Kingdoms Game-Style Sidebar Widgets */
            #nav-sidebar {
                overflow-y: auto !important;
            }
            @media (min-width: 800px) and (max-width: 1364px) {
                #nav-sidebar {
                    height: auto !important;
                    max-height: calc(100vh - 80px) !important;
                    overflow-y: visible !important;
                }
                #nav-sidebar #tablet {
                    height: auto !important;
                    gap: 4px !important;
                }
            }
            #tkLeftWidgets {
                padding: 10px 10px 28px 10px;
                clear: both;
            }
            .tk-sidebar-box {
                background: #ffffff;
                border: 1px solid #b8b2a9;
                border-radius: 2px;
                margin-top: 12px;
                padding: 0;
                box-shadow: 0 0 0 3px rgba(255,255,255,0.45), 0 2px 6px rgba(0,0,0,0.12);
                overflow: hidden;
            }
            .tk-sidebar-title {
                font-size: 12.5px;
                font-weight: 800;
                color: #463f39;
                background: linear-gradient(180deg, #ffffff 0%, #e8e5e1 65%, #d6d1ca 100%);
                border-bottom: 1px solid #b8b2a9;
                border-left: 4px solid #a5c400;
                padding: 7px 10px;
                margin: 0;
                display: flex;
                align-items: center;
                gap: 7px;
                text-shadow: 0 1px 0 #ffffff;
                letter-spacing: 0.2px;
            }
            .tk-sidebar-title i {
                color: #799000;
                font-size: 13px;
            }
            .tk-sidebar-body {
                padding: 8px;
                background: #f7f5f2;
            }
            .tk-calendar-item {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 7px 8px;
                margin-bottom: 6px;
                background: #ffffff;
                border: 1px solid #d8d3cb;
                border-left: 3px solid #a5c400;
                border-radius: 2px;
                font-size: 12px;
                box-shadow: 0 1px 2px rgba(0,0,0,0.05);
                transition: border-color 0.15s, background-color 0.15s;
            }
            .tk-calendar-item:last-child { margin-bottom: 0; }
            .tk-calendar-item:hover {
                border-color: #799000;
                background: #fafcf2;
            }
            .tk-calendar-item .world-name {
                font-weight: 700;
                color: #463f39;
                font-size: 12px;
            }
            .tk-badge {
                display: inline-block;
                padding: 2px 7px;
                border-radius: 10px;
                font-size: 10px;
                font-weight: 800;
                text-transform: uppercase;
                letter-spacing: 0.3px;
            }
            .tk-badge-success { background: linear-gradient(180deg, #88b82d, #628c19); color: #fff; border: 1px solid #4c6f12; text-shadow: 0 1px 1px rgba(0,0,0,0.3); }
            .tk-badge-warning { background: linear-gradient(180deg, #f3c146, #d18f14); color: #fff; border: 1px solid #a66f09; text-shadow: 0 1px 1px rgba(0,0,0,0.3); }
            .tk-badge-info { background: linear-gradient(180deg, #4da3e8, #2779bd); color: #fff; border: 1px solid #1c5b8f; text-shadow: 0 1px 1px rgba(0,0,0,0.3); }
            .tk-badge-dark { background: #5a4b3c; color: #f6ead6; border: 1px solid #3c3024; }

            .tk-news-item {
                padding: 7px 9px;
                margin-bottom: 6px;
                background: #ffffff;
                border: 1px solid #d8d3cb;
                border-left: 3px solid #a5c400;
                border-radius: 2px;
                font-size: 12px;
                cursor: pointer;
                transition: border-color 0.15s, background-color 0.15s;
                box-shadow: 0 1px 2px rgba(0,0,0,0.05);
            }
            .tk-news-item:last-child { margin-bottom: 0; }
            .tk-news-item:hover {
                border-color: #799000;
                background: #fafcf2;
            }
            .tk-news-title {
                font-weight: 700;
                color: #463f39;
                margin-bottom: 3px;
                line-height: 1.3;
            }
            .tk-news-date {
                font-size: 10px;
                color: #766a5c;
                display: flex;
                align-items: center;
                gap: 4px;
            }

            /* Right Sidebar Friends Widget — Native Lobby Style */
            .tk-friends-widget {
                position: fixed;
                right: 18px;
                top: 72px;
                width: 262px;
                background: #ffffff;
                border: 1px solid #b8b2a9;
                border-radius: 2px;
                padding: 0;
                box-shadow: 0 0 0 3px rgba(255,255,255,0.45), 0 4px 14px rgba(0, 0, 0, 0.16);
                z-index: 400;
                overflow: hidden;
            }
            @media (max-width: 1220px) {
                .tk-friends-widget {
                    display: none !important;
                }
            }
            .tk-friends-header {
                font-size: 12.5px;
                font-weight: 800;
                color: #463f39;
                background: linear-gradient(180deg, #ffffff 0%, #e8e5e1 65%, #d6d1ca 100%);
                border-bottom: 1px solid #b8b2a9;
                border-left: 4px solid #a5c400;
                padding: 8px 11px;
                margin: 0;
                display: flex;
                align-items: center;
                gap: 7px;
                text-shadow: 0 1px 0 #ffffff;
            }
            .tk-friends-header i {
                color: #799000 !important;
            }
            .tk-friends-body {
                padding: 11px;
                background: #f7f5f2;
            }
            .tk-friends-desc {
                font-size: 11px;
                color: #766a5c;
                margin-bottom: 10px;
                line-height: 1.45;
            }
            .tk-friend-add-form {
                display: flex;
                gap: 6px;
                margin-bottom: 11px;
            }
            .tk-friend-input {
                flex: 1;
                padding: 5px 9px;
                border: 1px solid #9a9389;
                border-radius: 2px;
                font-size: 12px;
                background: #ffffff;
                color: #463f39;
                box-shadow: inset 0 1px 2px rgba(0,0,0,0.06);
            }
            .tk-friend-input:focus {
                outline: none;
                border-color: #799000;
            }
            .tk-friend-btn {
                background: linear-gradient(180deg, #b0cf00 0%, #8ea900 100%);
                border: 1px solid #799000;
                color: #fff;
                padding: 5px 11px;
                border-radius: 2px;
                cursor: pointer;
                font-size: 12px;
                font-weight: bold;
                text-shadow: 0 1px 1px rgba(0,0,0,0.25);
            }
            .tk-friend-btn:hover {
                background: linear-gradient(180deg, #bddb00 0%, #9ab600 100%);
            }
            .tk-friend-item {
                display: flex;
                align-items: center;
                gap: 9px;
                padding: 6px 8px;
                background: #ffffff;
                border: 1px solid #d8d3cb;
                border-radius: 2px;
                margin-bottom: 6px;
                font-size: 12px;
                box-shadow: 0 1px 2px rgba(0,0,0,0.04);
            }
            .tk-friend-avatar {
                width: 30px;
                height: 30px;
                border-radius: 50%;
                background: #e8e5e1;
                border: 1px solid #9a9389;
            }

            /* Lobby Admin Modal */
            #lobbyAdminModal {
                display: none;
                position: fixed;
                inset: 0;
                background: rgba(15, 10, 5, 0.72);
                z-index: 20000;
                align-items: center;
                justify-content: center;
                padding: 12px;
            }
            #lobbyAdminModal .tk-admin-modal-box {
                width: 1520px;
                max-width: 97vw;
                height: 92vh;
                background: #ffffff;
                border: 1px solid #b8b2a9;
                border-radius: 3px;
                box-shadow: 0 0 0 4px rgba(255,255,255,0.45), 0 12px 36px rgba(0,0,0,0.35);
                display: flex;
                flex-direction: column;
                overflow: hidden;
            }
            #lobbyAdminModal .tk-admin-modal-bar {
                background: linear-gradient(180deg, #ffffff 0%, #e8e5e1 65%, #d6d1ca 100%);
                border-bottom: 1px solid #b8b2a9;
                border-left: 4px solid #a5c400;
                padding: 8px 14px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                color: #463f39;
                font-weight: 800;
                font-size: 13.5px;
                text-shadow: 0 1px 0 #ffffff;
            }
            #lobbyAdminModal iframe {
                flex: 1;
                width: 100%;
                border: none;
                background: #f7f5f2;
            }
            /* In-Lobby Portal Views (Forum, Blog, Wiki, Help Center) — Native Lobby Style */
            .tk-portal-window {
                background: #ffffff !important;
                border: 1px solid #b8b2a9 !important;
                border-radius: 0 !important;
                color: #463f39;
            }
            .tk-p-toolbar {
                display: flex;
                flex-wrap: wrap;
                justify-content: space-between;
                align-items: center;
                gap: 8px;
                padding-bottom: 10px;
                margin-bottom: 12px;
                border-bottom: 1px solid #e2ddd5;
            }
            .tk-p-card {
                background: #ffffff;
                border: 1px solid #b8b2a9;
                border-radius: 2px;
                padding: 11px 14px;
                margin-bottom: 10px;
                box-shadow: inset 0 1px 0 #ffffff, 0 1px 3px rgba(0, 0, 0, 0.06);
                transition: border-color 0.15s, background-color 0.15s;
            }
            .tk-p-clickable { cursor: pointer; }
            .tk-p-clickable:hover { border-color: #799000; background: #fafcf2; }
            .tk-p-chip {
                background-image: linear-gradient(180deg, #ffffff 0%, #e8e5e1 50%, #c8c2b9 100%);
                border: 1px solid #9a9389;
                box-shadow: inset 0 0 0 1px #ffffff;
                color: #463f39;
                padding: 4px 10px;
                border-radius: 2px;
                font-size: 11px;
                font-weight: 700;
                text-shadow: 0 1px 0 #ffffff;
                cursor: pointer;
            }
            .tk-p-chip.active, .tk-p-chip:hover {
                background: #a5c400 none;
                border-color: #799000;
                box-shadow: none;
                text-shadow: none;
                color: #ffffff;
            }
            .tk-p-btn {
                background: linear-gradient(180deg, #b0cf00 0%, #8ea900 100%);
                border: 1px solid #799000;
                color: #ffffff;
                padding: 5px 12px;
                border-radius: 2px;
                font-size: 12px;
                font-weight: 700;
                cursor: pointer;
                text-shadow: 0 1px 1px rgba(0,0,0,0.25);
            }
            .tk-p-btn:hover { background: linear-gradient(180deg, #bddb00 0%, #9ab600 100%); }
            .tk-p-btn-sec {
                background-image: linear-gradient(180deg, #ffffff 0%, #e8e5e1 50%, #c8c2b9 100%);
                border: 1px solid #9a9389;
                box-shadow: inset 0 0 0 1px #ffffff;
                color: #463f39;
                padding: 5px 11px;
                border-radius: 2px;
                font-size: 12px;
                font-weight: 700;
                text-shadow: 0 1px 0 #ffffff;
                cursor: pointer;
            }
            .tk-p-input {
                padding: 5px 9px;
                border: 1px solid #9a9389;
                border-radius: 2px;
                font-size: 12px;
                background: #ffffff;
                color: #463f39;
                box-sizing: border-box;
            }
            .tk-p-empty, .tk-p-loading {
                text-align: center;
                padding: 26px 12px;
                color: #766a5c;
                font-size: 12px;
                background: #f7f5f2;
                border: 1px dashed #b8b2a9;
                border-radius: 2px;
            }
            .tk-status-dot {
                width: 8px;
                height: 8px;
                border-radius: 50%;
                display: inline-block;
            }
            .tk-status-online { background: #62b323; }
            .tk-status-offline { background: #9c9284; }

            /* Hall of Fame Modal */
            .tk-modal-overlay {
                display: none;
                position: fixed;
                top: 0; left: 0; right: 0; bottom: 0;
                background: rgba(0,0,0,0.6);
                z-index: 10000;
                align-items: center;
                justify-content: center;
            }
            .tk-modal-box {
                background: #fbf7ee linear-gradient(to bottom, #fdfbf7, #f7efe1);
                border: 2px solid #8e734c;
                border-radius: 8px;
                width: 760px;
                max-width: 95vw;
                max-height: 85vh;
                overflow-y: auto;
                box-shadow: 0 10px 30px rgba(0,0,0,0.4);
                padding: 24px;
                position: relative;
            }
            .tk-modal-close {
                position: absolute;
                top: 14px;
                right: 16px;
                font-size: 20px;
                cursor: pointer;
                color: #634b2e;
            }
            .tk-modal-title {
                font-size: 22px;
                font-weight: bold;
                color: #4a341e;
                margin-bottom: 16px;
                border-bottom: 2px solid #dfcfb7;
                padding-bottom: 8px;
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .tk-tab-nav {
                display: flex;
                gap: 8px;
                margin-bottom: 16px;
                border-bottom: 1px solid #d4c2a8;
                padding-bottom: 8px;
            }
            .tk-tab-btn {
                padding: 8px 16px;
                border-radius: 4px;
                border: 1px solid #c9bca9;
                background: #f2e7d5;
                font-weight: bold;
                cursor: pointer;
                color: #523e27;
            }
            .tk-tab-btn.active {
                background: #7b9e28;
                color: #fff;
                border-color: #5f7a1f;
            }
            .tk-table {
                width: 100%;
                border-collapse: collapse;
                background: #fff;
                border: 1px solid #d8cbb8;
                border-radius: 4px;
                overflow: hidden;
                font-size: 12px;
            }
            .tk-table th, .tk-table td {
                padding: 10px;
                border-bottom: 1px solid #eadecb;
                text-align: left;
            }
            .tk-table th {
                background: #ebdcc6;
                color: #4a341e;
                font-weight: bold;
            }

            /* === LOBBY MOBILE & TABLET RESPONSIVE LAYER === */
            #tkMobileLobbyApp,
            #tkMobilePortalModal {
                display: none;
            }
            @media (min-width: 821px) {
                #tkMobileLobbyApp,
                #tkMobilePortalModal {
                    display: none !important;
                }
            }
            @media (min-width: 821px) and (max-width: 1220px) {
                .tk-friends-widget {
                    display: block !important;
                    position: static !important;
                    width: auto !important;
                    margin: 12px 10px 24px 10px !important;
                }
            }
            @media (max-width: 820px) {
                html, body {
                    min-width: 0 !important;
                    width: 100% !important;
                    max-width: 100% !important;
                    overflow-x: hidden !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: #1a5ba0 !important;
                }
                #root,
                #tkLeftWidgets,
                .tk-friends-widget {
                    display: none !important;
                }
                #lobbyAdminModal {
                    padding: 4px !important;
                }
                #lobbyAdminModal .tk-admin-modal-box {
                    max-width: 99vw !important;
                    height: 95dvh !important;
                }

                #tkMobileLobbyApp {
                    display: flex !important;
                    flex-direction: column;
                    min-height: 100dvh;
                    width: 100%;
                    box-sizing: border-box;
                    font-family: 'Roboto', -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif;
                    color: #26231f;
                    background-color: #1f68b5;
                    background-image: url('/static/media/apk/bg_lobby_pattern_blue.png');
                    background-size: 400px 240px;
                    background-repeat: repeat;
                    padding: 10px 10px 92px 10px;
                    position: relative;
                }

                .tkm-screen {
                    display: none;
                    flex-direction: column;
                    gap: 10px;
                    width: 100%;
                    max-width: 520px;
                    margin: 0 auto;
                }
                .tkm-screen.active {
                    display: flex;
                }

                /* Screen 1 Top Welcome + 4 Corner Circles (Official APK Assets) */
                .tkm-welcome-row {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 8px;
                    margin-top: 2px;
                }
                .tkm-corner-col {
                    display: flex;
                    flex-direction: column;
                    gap: 8px;
                    flex-shrink: 0;
                }
                .tkm-circle-btn {
                    width: 44px;
                    height: 44px;
                    border-radius: 50%;
                    border: 2px solid #f4f1eb;
                    background: radial-gradient(circle at 35% 30%, #ffffff 0%, #dedad2 65%, #c4beb2 100%);
                    box-shadow: 0 3px 7px rgba(0,0,0,0.38), inset 0 1px 0 #fff;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    position: relative;
                    cursor: pointer;
                    padding: 0;
                }
                .tkm-circle-btn img {
                    width: 30px;
                    height: 30px;
                    object-fit: contain;
                    display: block;
                    pointer-events: none;
                }
                .tkm-circle-btn:active {
                    transform: scale(0.95);
                }
                .tkm-badge {
                    position: absolute;
                    top: -4px;
                    right: -4px;
                    min-width: 18px;
                    height: 18px;
                    padding: 0 4px;
                    border-radius: 9px;
                    background: linear-gradient(180deg, #ff7b24 0%, #d94300 100%);
                    color: #fff;
                    font-size: 10px;
                    font-weight: 800;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    border: 1.5px solid #fff;
                    box-shadow: 0 1px 4px rgba(0,0,0,0.4);
                    box-sizing: border-box;
                }
                .tkm-wood-sign {
                    flex: 1;
                    min-height: 58px;
                    background: url('/static/media/apk/bg_lobby_game_worlds_tab_greeting.png') center center / 100% 100% no-repeat;
                    border: 2px solid #59330a;
                    border-radius: 7px;
                    box-shadow: 0 4px 10px rgba(0,0,0,0.42), inset 0 1px 0 rgba(255,225,175,0.35);
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    text-align: center;
                    padding: 8px 12px;
                    color: #fff8eb;
                    font-weight: 700;
                    font-size: 14px;
                    line-height: 1.25;
                    text-shadow: 0 1px 3px rgba(0,0,0,0.85);
                    position: relative;
                }
                .tkm-wood-sign::before,
                .tkm-wood-sign::after {
                    content: '';
                    position: absolute;
                    top: -6px;
                    width: 6px;
                    height: 10px;
                    background: #caa46a;
                    border: 1px solid #59330a;
                    border-radius: 2px;
                }
                .tkm-wood-sign::before { left: 14px; }
                .tkm-wood-sign::after { right: 14px; }

                .tkm-section-pill {
                    background: rgba(12, 43, 80, 0.55);
                    border: 1px solid rgba(255,255,255,0.18);
                    border-radius: 8px;
                    padding: 7px 14px;
                    text-align: center;
                    color: #ffffff;
                    font-weight: 700;
                    font-size: 15px;
                    text-shadow: 0 1px 2px rgba(0,0,0,0.5);
                }

                /* World Card */
                .tkm-world-card {
                    background: linear-gradient(180deg, #f8f7f4 0%, #e7e4dc 100%);
                    border: 1px solid #fdfcfb;
                    border-radius: 12px;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.3);
                    padding: 8px;
                    display: flex;
                    flex-direction: column;
                    gap: 6px;
                }
                .tkm-world-head {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    padding: 2px 4px;
                    gap: 8px;
                }
                .tkm-world-title {
                    display: flex;
                    align-items: center;
                    gap: 6px;
                    font-weight: 700;
                    font-size: 14px;
                    color: #24211d;
                    min-width: 0;
                }
                .tkm-world-title .flag {
                    display: inline-block;
                    flex-shrink: 0;
                    transform: scale(0.92);
                }
                .tkm-world-avatar {
                    font-size: 13px;
                    font-weight: 600;
                    color: #4a453e;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    max-width: 42%;
                }
                .tkm-world-banner {
                    width: 100%;
                    height: 98px;
                    border-radius: 7px;
                    background-size: cover;
                    background-position: center center;
                    background-repeat: no-repeat;
                    position: relative;
                    overflow: hidden;
                    border: 1px solid rgba(0,0,0,0.18);
                }
                .tkm-world-banner-badges {
                    position: absolute;
                    bottom: 6px;
                    left: 6px;
                    right: 6px;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    pointer-events: none;
                }
                .tkm-mini-chip {
                    background: rgba(20, 22, 25, 0.76);
                    color: #fff;
                    font-size: 11px;
                    font-weight: 600;
                    padding: 2px 8px;
                    border-radius: 10px;
                    backdrop-filter: blur(2px);
                }
                .tkm-mini-chip .tkIcon-ico_player_online_small {
                    filter: brightness(2.6) contrast(1.1);
                }
                .tkm-mini-chip.danger {
                    background: rgba(196, 32, 21, 0.9);
                }
                .tkm-world-meta {
                    text-align: center;
                    font-size: 12px;
                    color: #5b554d;
                    padding: 1px 0 2px;
                }
                .tkm-green-btn {
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    width: 100%;
                    min-height: 44px;
                    border-radius: 8px;
                    border: none;
                    background: url('/static/media/apk/btn_card_default.png') center center / 100% 100% no-repeat;
                    color: #1a2604 !important;
                    font-size: 14px;
                    font-weight: 700;
                    text-decoration: none !important;
                    cursor: pointer;
                    box-sizing: border-box;
                    padding: 8px 14px;
                }
                .tkm-green-btn:active {
                    background-image: url('/static/media/apk/btn_card_default_pressed.png');
                    transform: translateY(1px);
                }
                .tkm-green-btn.disabled {
                    background-image: url('/static/media/apk/btn_card_default_disabled.png');
                    color: #555 !important;
                    pointer-events: none;
                }

                /* Screen 3 Achievements (Official APK Medals + Badges) */
                .tkm-achv-summary {
                    background: linear-gradient(180deg, #f8f7f5 0%, #dcd8cf 100%);
                    border-radius: 12px;
                    padding: 11px 14px;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    font-size: 13px;
                    font-weight: 600;
                    color: #25221e;
                    box-shadow: 0 3px 9px rgba(0,0,0,0.26), inset 0 1px 0 #fff;
                }
                .tkm-filter-bar {
                    background: linear-gradient(180deg, #f5f3ef 0%, #d4cfc4 52%, #e6e3dc 100%);
                    border: 1px solid #fff;
                    border-radius: 12px;
                    padding: 10px 14px;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    font-size: 15px;
                    font-weight: 600;
                    color: #25221e;
                    box-shadow: 0 3px 9px rgba(0,0,0,0.26);
                    cursor: pointer;
                }
                .tkm-achv-card {
                    background: linear-gradient(180deg, #f6f5f2 0%, #dfdcd4 100%);
                    border: 1px solid rgba(255,255,255,0.9);
                    border-radius: 12px;
                    padding: 10px 12px;
                    display: flex;
                    align-items: center;
                    gap: 11px;
                    box-shadow: 0 3px 9px rgba(0,0,0,0.25);
                }
                .tkm-achv-icon {
                    width: 54px;
                    height: 54px;
                    flex-shrink: 0;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    position: relative;
                }
                .tkm-achv-icon .tkm-achv-bg {
                    width: 52px;
                    height: 52px;
                    object-fit: contain;
                    display: block;
                }
                .tkm-achv-icon .tkm-achv-fg {
                    position: absolute;
                    width: 34px;
                    height: 34px;
                    top: 50%;
                    left: 50%;
                    transform: translate(-50%, -48%);
                    object-fit: contain;
                    border-radius: 50%;
                    z-index: 2;
                }
                .tkm-achv-icon .tkm-achv-art {
                    position: absolute;
                    z-index: 2;
                    transform: scale(0.68);
                    transform-origin: center center;
                    border-radius: 50%;
                }
                .tkm-achv-body {
                    flex: 1;
                    min-width: 0;
                }
                .tkm-achv-title {
                    font-size: 13.5px;
                    font-weight: 700;
                    color: #201d1a;
                    margin-bottom: 3px;
                }
                .tkm-achv-desc {
                    font-size: 11.5px;
                    color: #4b463f;
                    line-height: 1.3;
                }
                .tkm-achv-right {
                    width: 108px;
                    flex-shrink: 0;
                    display: flex;
                    flex-direction: column;
                    align-items: flex-end;
                    gap: 6px;
                }
                .tkm-achv-pts {
                    font-size: 12.5px;
                    font-weight: 700;
                    color: #2c2823;
                    display: flex;
                    align-items: center;
                    gap: 3px;
                }
                .tkm-achv-claim {
                    width: 100%;
                    height: 35px;
                    border-radius: 8px;
                    border: none;
                    background: url('/static/media/apk/btn_card_default.png') center center / 100% 100% no-repeat;
                    color: #1c2705;
                    font-weight: 700;
                    font-size: 12.5px;
                    cursor: pointer;
                }
                .tkm-achv-prog {
                    width: 100%;
                    height: 21px;
                    background: linear-gradient(180deg, #98938b 0%, #b5b0a8 100%);
                    border-radius: 4px;
                    position: relative;
                    overflow: hidden;
                    box-shadow: inset 0 1px 3px rgba(0,0,0,0.35);
                }
                .tkm-achv-prog-fill {
                    position: absolute;
                    top: 0;
                    left: 0;
                    bottom: 0;
                    background: linear-gradient(180deg, #b8dc3c 0%, #88ae1d 100%);
                }
                .tkm-achv-prog-txt {
                    position: relative;
                    z-index: 1;
                    width: 100%;
                    height: 100%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 11px;
                    font-weight: 700;
                    color: #1e1c18;
                    text-shadow: 0 1px 0 rgba(255,255,255,0.45);
                }

                /* Screen 4 Profile / Shield Hub (Official APK Shield + Silver Buttons) */
                .tkm-profile-hero {
                    background: linear-gradient(180deg, #f8f7f5 0%, #dfdcd4 100%);
                    border-radius: 14px;
                    padding: 12px 16px 16px;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    gap: 8px;
                    box-shadow: 0 4px 12px rgba(0,0,0,0.28), inset 0 1px 0 #fff;
                }
                .tkm-profile-name {
                    font-size: 16px;
                    font-weight: 700;
                    color: #23201c;
                }
                .tkm-shield-frame {
                    width: 84px;
                    height: 112px;
                    background: url('/static/media/apk/bg_lobby_avatar_shield.png') center center / 100% 100% no-repeat;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    justify-content: flex-start;
                    overflow: hidden;
                    position: relative;
                    padding-top: 10px;
                    box-sizing: border-box;
                    filter: drop-shadow(0 3px 7px rgba(0,0,0,0.28));
                }
                .tkm-shield-frame img {
                    width: 62px;
                    height: 62px;
                    object-fit: cover;
                    border-radius: 8px;
                }
                .tkm-shield-stars {
                    position: absolute;
                    bottom: 12px;
                    left: 0;
                    right: 0;
                    display: flex;
                    justify-content: center;
                    gap: 2px;
                }
                .tkm-btn-grid {
                    display: grid;
                    grid-template-columns: repeat(3, 1fr);
                    gap: 8px;
                }
                .tkm-btn-grid.cols-2 {
                    grid-template-columns: repeat(2, 1fr);
                }
                .tkm-silver-btn {
                    min-height: 48px;
                    border-radius: 9px;
                    border: 1px solid #ffffff;
                    background: linear-gradient(180deg, #f5f4f0 0%, #dbd7ce 56%, #cac5ba 100%);
                    box-shadow: 0 3px 7px rgba(0,0,0,0.28), inset 0 1px 0 #fff;
                    color: #24211d;
                    font-size: 11.5px;
                    font-weight: 700;
                    line-height: 1.18;
                    text-align: center;
                    padding: 6px 5px;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    justify-content: center;
                    gap: 3px;
                    cursor: pointer;
                    text-decoration: none !important;
                    box-sizing: border-box;
                }
                .tkm-silver-btn img {
                    width: 20px;
                    height: 20px;
                    object-fit: contain;
                    display: block;
                }
                .tkm-silver-btn:active {
                    background: linear-gradient(180deg, #dad6cd 0%, #c4bfb3 100%);
                    transform: scale(0.97);
                }
                .tkm-silver-btn.admin-accent {
                    background: linear-gradient(180deg, #b93829 0%, #8c2318 100%);
                    border: 1px solid #eca39a;
                    color: #fff !important;
                }
                .tkm-divider {
                    height: 1px;
                    background: rgba(255, 255, 255, 0.32);
                    margin: 4px 2px;
                }

                /* Fixed 4-Tab Bottom Navigation Bar (Official APK Tab Icons) */
                .tkm-bottom-tabs {
                    position: fixed;
                    bottom: 0;
                    left: 0;
                    right: 0;
                    height: 74px;
                    display: grid;
                    grid-template-columns: repeat(4, 1fr);
                    gap: 2px;
                    padding: 0 2px;
                    z-index: 9500;
                    background: transparent;
                    box-sizing: border-box;
                }
                .tkm-tab-btn {
                    border: 1px solid rgba(255,255,255,0.85);
                    border-bottom: none;
                    border-radius: 12px 12px 0 0;
                    background: linear-gradient(180deg, #eceae5 0%, #d3cec4 56%, #c3bdb1 100%);
                    box-shadow: 0 -2px 8px rgba(0,0,0,0.25), inset 0 1px 0 #fff;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    justify-content: center;
                    gap: 4px;
                    padding: 4px 2px 6px;
                    color: #25221d;
                    font-size: 11.5px;
                    font-weight: 600;
                    cursor: pointer;
                    position: relative;
                }
                .tkm-tab-btn.active {
                    background: linear-gradient(180deg, #a8cb38 0%, #86a820 48%, #9cb554 100%);
                    border-color: #d9ee8a;
                    color: #1a2405;
                    font-weight: 700;
                }
                .tkm-tab-icon {
                    width: 40px;
                    height: 40px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    margin-top: -16px;
                    filter: drop-shadow(0 2px 3px rgba(0,0,0,0.38));
                }
                .tkm-tab-icon img {
                    width: 40px;
                    height: 40px;
                    object-fit: contain;
                    display: block;
                }
                .tkm-tab-shield {
                    width: 44px;
                    height: 58px;
                    background: url('/static/media/apk/bg_lobby_avatar_shield.png') center center / 100% 100% no-repeat;
                    overflow: hidden;
                    display: flex;
                    flex-direction: column;
                    align-items: center;
                    justify-content: flex-start;
                    position: relative;
                    padding-top: 5px;
                    margin-top: -6px;
                    box-sizing: border-box;
                    filter: drop-shadow(0 2px 4px rgba(0,0,0,0.3));
                }
                .tkm-tab-shield img {
                    width: 32px;
                    height: 32px;
                    object-fit: cover;
                    border-radius: 5px;
                }
                .tkm-tab-shield-stars {
                    position: absolute;
                    bottom: 6px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }

                /* Mobile Sheet Modal inside Lobby (Official APK Ribbon Header + Close Button) */
                .tkm-sheet-backdrop {
                    display: none;
                    position: fixed;
                    inset: 0;
                    z-index: 12000;
                    background: rgba(9, 25, 48, 0.72);
                    align-items: center;
                    justify-content: center;
                    padding: 12px;
                    box-sizing: border-box;
                }
                .tkm-sheet-backdrop.open {
                    display: flex;
                }
                .tkm-sheet-card {
                    width: 100%;
                    max-width: 480px;
                    max-height: 86dvh;
                    background: linear-gradient(180deg, #f9f8f5 0%, #e7e4dc 100%);
                    border-radius: 10px;
                    border: 1px solid #c9c3b8;
                    box-shadow: 0 10px 30px rgba(0,0,0,0.52);
                    display: flex;
                    flex-direction: column;
                    overflow: visible;
                }
                .tkm-sheet-head {
                    position: relative;
                    min-height: 48px;
                    padding: 10px 44px;
                    background: url('/static/media/apk/bg_card_header_main.png') center top / 100% 100% no-repeat;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-weight: 800;
                    font-size: 15px;
                    color: #1c1917;
                    text-align: center;
                    margin: -2px -6px 0 -6px;
                }
                .tkm-sheet-close {
                    position: absolute;
                    right: 12px;
                    top: 6px;
                    width: 34px;
                    height: 34px;
                    border: none;
                    background: url('/static/media/apk/btn_card_close.png') center center / contain no-repeat;
                    color: transparent;
                    font-size: 0;
                    cursor: pointer;
                }
                .tkm-sheet-body {
                    padding: 14px;
                    overflow-y: auto;
                    -webkit-overflow-scrolling: touch;
                    font-size: 13px;
                    color: #2c2823;
                }
                .tkm-input {
                    width: 100%;
                    height: 38px;
                    border-radius: 8px;
                    border: 1px solid #bab4a9;
                    padding: 0 10px;
                    font-size: 13px;
                    box-sizing: border-box;
                    background: #fff;
                    margin-bottom: 8px;
                }
                #tkMobilePortalModal {
                    position: fixed;
                    inset: 0;
                    z-index: 12500;
                    background: rgba(9, 25, 48, 0.78);
                    align-items: stretch;
                    justify-content: center;
                    padding: 8px;
                    box-sizing: border-box;
                }
                #tkMobilePortalModal .tkm-portal-box {
                    width: 100%;
                    max-width: 540px;
                    background: #f5efe4;
                    border-radius: 12px;
                    display: flex;
                    flex-direction: column;
                    overflow: hidden;
                    box-shadow: 0 10px 30px rgba(0,0,0,0.5);
                }
                #tkMobilePortalHost .content-header h1 {
                    font-size: 15px !important;
                    min-width: 0 !important;
                }
                #tkMobilePortalHost .tk-portal-window {
                    max-height: calc(100dvh - 115px) !important;
                    padding: 10px !important;
                }
            }
        </style>
    </head>

    <body>
        <div id="root"></div>
        <div id="mellonModal" class="jqFensterModal">
            <div class="jqFensterModalContent"></div>
        </div>
        <style>
            #mellonModal.jqFensterModal {
                min-width: 540px !important;
            }
            #mellonModal .jqFensterModalContent {
                min-width: 520px !important;
                background-color: #fff !important;
            }
            #mellonModal .jqFensterModalContent iframe {
                min-width: 520px !important;
                min-height: 480px !important;
            }
            @media (max-width: 767px) {
                #mellonModal.jqFensterModal,
                #mellonModal .jqFensterModalContent,
                #mellonModal .jqFensterModalContent iframe {
                    min-width: 0 !important;
                    width: 95vw !important;
                    max-width: 95vw !important;
                }
                #mellonModal .jqFensterModalContent iframe {
                    min-height: 360px !important;
                    height: 75dvh !important;
                }
            }
        </style>

        <!-- Hall of Fame Safe Template (Never destroyed when React unmounts .container-window) -->
        <template id="hofViewTemplate">
        <div id="hallOfFameCenterView" class="content-wrapper" style="display: none;">
            <div class="content-header">
                <a href="javascript:void(0)" id="hofBackBtn" class="hof-back-btn" style="display:none;" onclick="backToHofList()">&lsaquo; <?php echo $langCode == 'tr' ? 'Geri' : 'Back'; ?></a>
                <h1><?php echo $langCode == 'tr' ? 'ŞÖHRETLER SALONU' : 'HALL OF FAME'; ?></h1>
            </div>
            <div class="transparent-bg-wrapper">
                <div class="content-window" style="padding: 14px 18px; max-height: calc(100vh - 170px); min-height: 360px; overflow-y: auto;">
                    <div id="hofListView">
                    <!-- Filter Row matching user screenshot -->
                    <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #e2ddd5; padding-bottom: 8px; margin-bottom: 14px;">
                        <span id="hofFilterTitle" style="font-weight: bold; font-size: 13px; color: #463f39;"><?php echo $langCode == 'tr' ? 'TR Dünyalar' : 'TR Worlds'; ?></span>
                        <select id="hofCategorySelect" onchange="filterHofCategory(this.value)" style="
                            padding: 3px 20px 3px 8px;
                            border: 1px solid #b8b2a9;
                            border-radius: 3px;
                            background: #fff;
                            font-size: 12px;
                            color: #463f39;
                            cursor: pointer;
                            outline: none;
                        ">
                            <option value="tr"><?php echo $langCode == 'tr' ? 'TR Dünyalar' : 'TR Worlds'; ?></option>
                            <option value="com"><?php echo $langCode == 'tr' ? 'Uluslararası (COM)' : 'International (COM)'; ?></option>
                            <option value="all"><?php echo $langCode == 'tr' ? 'Tüm Dünyalar' : 'All Worlds'; ?></option>
                        </select>
                    </div>

                    <!-- Worlds Cards List -->
                    <div id="hofCardsList">
                        <?php
                        $wonderThemes = [
                            'standard' => [
                                'bg' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_normalBackground_illustration.png',
                                'ww' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_normal_illustration.png'
                            ],
                            'speed' => [
                                'bg' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_speedBackground_illustration.png',
                                'ww' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_speed_illustration.png'
                            ],
                            'night' => [
                                'bg' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_nightPeaceBackground_illustration.png',
                                'ww' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_nightPeace_illustration.png'
                            ],
                            'testserver' => [
                                'bg' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_normalBackground_illustration.png',
                                'ww' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_normal_illustration.png'
                            ]
                        ];
                        foreach ($hofRecords as $rec):
                            $theme = $wonderThemes[$rec['image_type']] ?? $wonderThemes['standard'];
                        ?>
                        <div class="hof-card" data-category="<?php echo htmlspecialchars($rec['category']); ?>">
                            <div style="display: flex; align-items: flex-start;">
                                <div class="hof-card-thumb" style="background-image: url('<?php echo $theme['bg']; ?>');">
                                    <img src="<?php echo $theme['ww']; ?>" alt="<?php echo htmlspecialchars($rec['name']); ?>">
                                </div>
                                <div style="flex: 1; margin-left: 16px; display: flex; flex-direction: column; justify-content: space-between; min-height: 94px;">
                                    <div>
                                        <div style="font-size: 13px; font-weight: bold; color: #3d3328; margin-bottom: 6px;">
                                            <?php echo htmlspecialchars($rec['name']); ?>
                                        </div>
                                        <div style="display: flex; justify-content: space-between; font-size: 11px; line-height: 1.6; color: #766a5c;">
                                            <span><?php echo $langCode == 'tr' ? 'Başladığı zaman:' : 'Started:'; ?></span>
                                            <span style="font-weight: 500; color: #43392e;"><?php echo htmlspecialchars($rec['start_date']); ?></span>
                                        </div>
                                        <div style="display: flex; justify-content: space-between; font-size: 11px; line-height: 1.6; color: #766a5c;">
                                            <span><?php echo !empty($rec['is_ended']) ? ($langCode == 'tr' ? 'Bittiği zaman:' : 'Ended:') : ($langCode == 'tr' ? 'Biteceği zaman:' : 'Ends:'); ?></span>
                                            <span style="font-weight: 500; color: #43392e;"><?php echo htmlspecialchars($rec['end_date']); ?></span>
                                        </div>
                                        <div style="display: flex; justify-content: space-between; font-size: 11px; line-height: 1.6; color: #766a5c;">
                                            <span><?php echo $langCode == 'tr' ? 'Toplam oyuncu:' : 'Total players:'; ?></span>
                                            <span style="font-weight: 500; color: #43392e;"><?php echo htmlspecialchars($rec['players_count']); ?></span>
                                        </div>
                                    </div>
                                    <div style="text-align: right; margin-top: 4px;">
                                        <a href="javascript:void(0)" onclick="openHofDetail(<?php echo $rec['id']; ?>)" class="hof-details-link"><?php echo $langCode == 'tr' ? 'Daha çok ayrıntı' : 'More details'; ?></a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    </div>
                    <div id="hofDetailView" style="display: none;"></div>
                </div>
            </div>
            <div class="footer">
                <a href="#/imprint">Imprint</a>
                <span>|</span>
                <a href="#/terms">Terms &amp; conditions</a>
                <span>|</span>
                <a href="#/privacy">Privacy policy</a>
                <span>|</span>
                <a href="#/rules">Game rules</a>
                <span>|</span>
                <span>© 2004-2026 Travian Games GmbH: All rights reserved</span>
            </div>
        </div>
        </template>

        <?php if ($isLobbyAdmin): ?>
        <!-- In-Lobby Super Admin Panel Modal -->
        <div id="lobbyAdminModal">
            <div class="tk-admin-modal-box">
                <div class="tk-admin-modal-bar">
                    <span><i class="fa-solid fa-shield-halved" style="color:#799000;margin-right:8px;"></i><?php echo htmlspecialchars($siteSettings['site_title'] ?? 'Travian Kingdoms') . ($langCode == 'tr' ? ' — Süper Admin Paneli' : ' — Super Admin Panel'); ?></span>
                    <div style="display:flex;align-items:center;gap:8px;">
                        <a href="http://admin.localtest.me/index.php?sid=1" target="_blank" style="background:linear-gradient(180deg,#b0cf00 0%,#8ea900 100%);border:1px solid #799000;color:#fff;padding:4px 10px;border-radius:2px;font-size:12px;text-decoration:none;font-weight:700;text-shadow:0 1px 1px rgba(0,0,0,0.25);">
                            <i class="fa-solid fa-up-right-from-square" style="margin-right:4px;"></i><?php echo $langCode == 'tr' ? 'Yeni Sekmede Aç' : 'Open in New Tab'; ?>
                        </a>
                        <button type="button" onclick="closeLobbyAdminModal()" style="background:linear-gradient(180deg,#ffffff 0%,#e8e5e1 50%,#c8c2b9 100%);border:1px solid #9a9389;color:#463f39;padding:4px 10px;border-radius:2px;font-size:12px;cursor:pointer;font-weight:700;text-shadow:0 1px 0 #fff;">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                </div>
                <iframe id="lobbyAdminIframe" src="about:blank"></iframe>
            </div>
        </div>
        <?php endif; ?>

        <!-- News Details Modal -->
        <div id="newsModal" class="tk-modal-overlay">
            <div class="tk-modal-box" style="width: 580px;">
                <i class="fa fa-times tk-modal-close" onclick="closeNewsModal()"></i>
                <div class="tk-modal-title" id="newsModalTitle">
                    <i class="fa fa-newspaper" style="color: #8fa734;"></i>
                    <span></span>
                </div>
                <div id="newsModalDate" style="font-size: 12px; color: #8c7f70; margin-bottom: 14px;"></div>
                <div id="newsModalContent" style="font-size: 13px; line-height: 1.6; color: #3b2817;"></div>
            </div>
        </div>

        <script type="text/javascript" src="/static/js/vendor.js"></script>
        <link rel="stylesheet" href="<?php echo $cdn_url; ?>startpage/live/css/ltr/mellonModal.css?h=21ba5197cdd21b864e49104ba38a3b9d">
        <link rel="stylesheet" href="<?php echo rtrim($mellon_url, '/'); ?>/tk/fenster-css.css">
        <script src="<?php echo rtrim($mellon_url, '/'); ?>/tk/fenster-js.js"></script>
        <script src="<?php echo rtrim($mellon_url, '/'); ?>/tk/sdk-js.js"></script>
        <script type="text/javascript" src="/static/js/main.js?v=<?php echo filemtime(__DIR__ . '/static/js/main.js'); ?>"></script>

        <!-- Injected Lobby UI Helpers: Sidebars, Header Menus, Friends & News -->
        <script>
            window.HOF_DATA = <?php echo json_encode($hofRecords, JSON_UNESCAPED_UNICODE); ?>;
            window.HOF_THEMES = <?php echo json_encode([
                'standard' => [
                    'bg' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_normalBackground_illustration.png',
                    'ww' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_normal_illustration.png'
                ],
                'speed' => [
                    'bg' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_speedBackground_illustration.png',
                    'ww' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_speed_illustration.png'
                ],
                'night' => [
                    'bg' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_nightPeaceBackground_illustration.png',
                    'ww' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_nightPeace_illustration.png'
                ],
                'testserver' => [
                    'bg' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_normalBackground_illustration.png',
                    'ww' => $cdn_url . '0.120.30/layout/images/illustration/endOfWorld/worldWonder_normal_illustration.png'
                ]
            ], JSON_UNESCAPED_UNICODE); ?>;

            function openHallOfFame() {
                window.location.hash = '#/hall-of-fame';
            }

            function openHofDetail(id) {
                window.location.hash = '#/hall-of-fame/' + id;
            }

            function backToHofList() {
                window.location.hash = '#/hall-of-fame';
            }

            function hofEsc(str) {
                return String(str == null ? '' : str).replace(/[&<>"']/g, function(m) {
                    return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
                });
            }

            function hofFmt(n) {
                return (parseInt(n, 10) || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            }

            function hofMedalSvg(rank, kind) {
                var baseIdx = {
                    attacker: 0,
                    defender: 3,
                    hero: 6,
                    kingdom: 9,
                    pop: 12,
                    ww: 15
                };
                var idx = (baseIdx[kind] !== undefined ? baseIdx[kind] : 12) + Math.max(0, Math.min(2, (rank || 1) - 1));
                var sz = 56;
                return '<div style="width:'+sz+'px;height:'+sz+'px;margin:0 auto;background-image:url(\'/static/media/hallOfFame-ltr.fa74197f.png\');background-repeat:no-repeat;background-size:'+sz+'px '+(sz*18)+'px;background-position:0 -'+(idx*sz)+'px;"></div>';
            }

            function hofPieSvg(slices) {
                var total = 0;
                slices.forEach(function(s){ total += (s.value || 0); });
                if (total <= 0) {
                    return '<svg width="110" height="110" viewBox="0 0 110 110"><circle cx="55" cy="55" r="48" fill="#e5e0d8" stroke="#fff" stroke-width="2"/></svg>';
                }
                var angle = -Math.PI / 2;
                var paths = '';
                var nonZero = slices.filter(function(s){ return s.value > 0; });
                if (nonZero.length === 1) {
                    var only = nonZero[0];
                    paths = '<circle cx="55" cy="55" r="48" fill="'+only.color+'" stroke="#fff" stroke-width="2"/>'
                        + '<text x="55" y="59" text-anchor="middle" font-size="12" font-weight="bold" fill="#fff">%100</text>';
                } else {
                    slices.forEach(function(s) {
                        if (!s.value) return;
                        var frac = s.value / total;
                        var next = angle + frac * Math.PI * 2;
                        var x1 = 55 + 48 * Math.cos(angle), y1 = 55 + 48 * Math.sin(angle);
                        var x2 = 55 + 48 * Math.cos(next), y2 = 55 + 48 * Math.sin(next);
                        var large = frac > 0.5 ? 1 : 0;
                        paths += '<path d="M55,55 L'+x1.toFixed(1)+','+y1.toFixed(1)+' A48,48 0 '+large+',1 '+x2.toFixed(1)+','+y2.toFixed(1)+' Z" fill="'+s.color+'" stroke="#fff" stroke-width="1.5"/>';
                        if (frac >= 0.12) {
                            var mid = angle + (frac * Math.PI);
                            var tx = 55 + 29 * Math.cos(mid), ty = 55 + 29 * Math.sin(mid);
                            paths += '<text x="'+tx.toFixed(1)+'" y="'+ty.toFixed(1)+'" text-anchor="middle" dominant-baseline="middle" font-size="10" font-weight="bold" fill="#fff">%'+Math.round(frac*100)+'</text>';
                        }
                        angle = next;
                    });
                }
                return '<svg width="110" height="110" viewBox="0 0 110 110" style="flex-shrink:0;">' + paths + '</svg>';
            }

            function filterHofStatSection(val) {
                var sections = document.querySelectorAll('#hofDetailView .hof-section');
                sections.forEach(function(sec) {
                    var key = sec.getAttribute('data-stat');
                    sec.style.display = (val === 'all' || val === key) ? 'block' : 'none';
                });
            }

            function renderHofDetail(id) {
                var rec = (window.HOF_DATA || []).find(function(r){ return String(r.id) === String(id); });
                var listEl = document.getElementById('hofListView');
                var detailEl = document.getElementById('hofDetailView');
                var backBtn = document.getElementById('hofBackBtn');
                if (!rec || !listEl || !detailEl) return;

                var isTr = '<?php echo $langCode; ?>' === 'tr';
                var theme = (window.HOF_THEMES && window.HOF_THEMES[rec.image_type]) ? window.HOF_THEMES[rec.image_type] : window.HOF_THEMES.standard;
                listEl.style.display = 'none';
                detailEl.style.display = 'block';
                if (backBtn) backBtn.style.display = 'inline-flex';

                var t1 = (rec.tribes && rec.tribes[1]) || 0, t2 = (rec.tribes && rec.tribes[2]) || 0, t3 = (rec.tribes && rec.tribes[3]) || 0;
                var tSum = Math.max(1, t1 + t2 + t3);
                var rK = (rec.roles && rec.roles.king) || 0, rVk = (rec.roles && rec.roles.viceking) || 0, rD = (rec.roles && rec.roles.duke) || 0, rG = (rec.roles && rec.roles.governor) || 0;
                var rSum = Math.max(1, rK + rVk + rD + rG);

                var html = ''
                    + '<div style="font-size:15px;font-weight:700;color:#463f39;margin-bottom:8px;">' + hofEsc(rec.name) + '</div>'
                    + '<div class="hof-detail-banner" style="background-image:url(\'' + theme.bg + '\');">'
                    + '  <img src="' + theme.ww + '" alt="' + hofEsc(rec.name) + '">'
                    + '</div>'
                    + '<div style="display:flex;justify-content:flex-end;margin-bottom:8px;">'
                    + '  <select onchange="filterHofStatSection(this.value)" style="padding:4px 10px;border:1px solid #b8b2a9;border-radius:3px;background:#fff;font-size:12px;color:#463f39;cursor:pointer;">'
                    + '    <option value="all">' + (isTr ? 'Tüm İstatistikler' : 'All Statistics') + '</option>'
                    + '    <option value="world">' + (isTr ? 'Oyun dünyası' : 'Game world') + '</option>'
                    + '    <option value="tribe">' + (isTr ? 'Halk' : 'Tribe') + '</option>'
                    + '    <option value="role">' + (isTr ? 'Rol' : 'Role') + '</option>'
                    + '    <option value="kingdom">' + (isTr ? 'Krallık' : 'Kingdom') + '</option>'
                    + '    <option value="ww">' + (isTr ? 'Dünya Harikaları' : 'World Wonders') + '</option>'
                    + '    <option value="pop">' + (isTr ? 'Nüfus' : 'Population') + '</option>'
                    + '    <option value="attacker">' + (isTr ? 'Saldıran' : 'Attacker') + '</option>'
                    + '    <option value="defender">' + (isTr ? 'Savunan' : 'Defender') + '</option>'
                    + '    <option value="hero">' + (isTr ? 'Kahraman' : 'Hero') + '</option>'
                    + '  </select>'
                    + '</div>';

                // 1. Oyun dünyası bilgisi
                html += '<div class="hof-section" data-stat="world">'
                    + '<h3 class="hof-section-title">' + (isTr ? 'Oyun dünyası bilgisi' : 'Game world info') + '</h3>'
                    + '<table class="hof-info-table">'
                    + '<tr><td>' + (isTr ? 'Oyun dünyası başlangıcı' : 'Game world start') + '</td><td>' + hofEsc(rec.start_date) + '</td></tr>'
                    + '<tr><td>' + (isTr ? 'Dünya Harikası etkinleştirme' : 'World Wonder activation') + '</td><td>' + hofEsc(rec.ww_activation || '-') + '</td></tr>'
                    + '<tr><td>' + (isTr ? 'Oyun dünyası sonu' : 'Game world end') + '</td><td>' + hofEsc(rec.end_date) + '</td></tr>'
                    + '<tr><td>' + (isTr ? 'Oyun dünyası süresi' : 'Game world duration') + '</td><td>' + hofEsc(rec.duration_days) + '</td></tr>'
                    + '<tr><td>' + (isTr ? 'Toplam oyuncu' : 'Total players') + '</td><td>' + hofEsc(rec.players_count) + '</td></tr>'
                    + '<tr><td>' + (isTr ? 'Oyun hızı' : 'Game speed') + '</td><td>' + hofEsc(rec.speed) + '</td></tr>'
                    + '</table></div>';

                // 2. Halk istatistikleri
                html += '<div class="hof-section" data-stat="tribe">'
                    + '<h3 class="hof-section-title">' + (isTr ? 'Halk istatistikleri' : 'Tribe statistics') + '</h3>'
                    + '<div class="hof-chart-row">'
                    + hofPieSvg([
                        {value: t1, color: '#9c5718'},
                        {value: t2, color: '#bf7328'},
                        {value: t3, color: '#d99b52'}
                    ])
                    + '<table class="hof-stat-table" style="flex:1;">'
                    + '<tr><th>' + (isTr ? 'Halk' : 'Tribe') + '</th><th style="text-align:center;">' + (isTr ? 'Oyuncu' : 'Players') + '</th><th style="text-align:right;">' + (isTr ? 'Yüzde' : 'Percent') + '</th></tr>'
                    + '<tr><td><span class="hof-role-pill" style="background:#9c5718;"><i class="fa-solid fa-shield-halved"></i></span>' + (isTr ? 'Romalı' : 'Roman') + '</td><td style="text-align:center;">' + hofFmt(t1) + '</td><td style="text-align:right;">%' + Math.round(t1*100/tSum) + '</td></tr>'
                    + '<tr><td><span class="hof-role-pill" style="background:#bf7328;"><i class="fa-solid fa-hammer"></i></span>' + (isTr ? 'Cermen' : 'Teuton') + '</td><td style="text-align:center;">' + hofFmt(t2) + '</td><td style="text-align:right;">%' + Math.round(t2*100/tSum) + '</td></tr>'
                    + '<tr><td><span class="hof-role-pill" style="background:#d99b52;"><i class="fa-solid fa-feather"></i></span>' + (isTr ? 'Galyalı' : 'Gaul') + '</td><td style="text-align:center;">' + hofFmt(t3) + '</td><td style="text-align:right;">%' + Math.round(t3*100/tSum) + '</td></tr>'
                    + '</table></div></div>';

                // 3. Rol İstatistikleri
                html += '<div class="hof-section" data-stat="role">'
                    + '<h3 class="hof-section-title">' + (isTr ? 'Rol İstatistikleri' : 'Role Statistics') + '</h3>'
                    + '<div class="hof-chart-row">'
                    + hofPieSvg([
                        {value: rK, color: '#5a7800'},
                        {value: rVk, color: '#7fa300'},
                        {value: rD, color: '#9fc419'},
                        {value: rG, color: '#c1db5e'}
                    ])
                    + '<table class="hof-stat-table" style="flex:1;">'
                    + '<tr><th>' + (isTr ? 'Rol' : 'Role') + '</th><th style="text-align:center;">' + (isTr ? 'Oyuncu' : 'Players') + '</th><th style="text-align:right;">' + (isTr ? 'Yüzde' : 'Percent') + '</th></tr>'
                    + '<tr><td><span class="hof-role-pill" style="background:#5a7800;"><i class="fa-solid fa-crown"></i></span>' + (isTr ? 'Kral' : 'King') + '</td><td style="text-align:center;">' + hofFmt(rK) + '</td><td style="text-align:right;">%' + Math.round(rK*100/rSum) + '</td></tr>'
                    + '<tr><td><span class="hof-role-pill" style="background:#7fa300;"><i class="fa-solid fa-chess-queen"></i></span>' + (isTr ? 'Kral vekili' : 'Vice King') + '</td><td style="text-align:center;">' + hofFmt(rVk) + '</td><td style="text-align:right;">%' + Math.round(rVk*100/rSum) + '</td></tr>'
                    + '<tr><td><span class="hof-role-pill" style="background:#9fc419;"><i class="fa-solid fa-chess-knight"></i></span>' + (isTr ? 'Derebeyi' : 'Duke') + '</td><td style="text-align:center;">' + hofFmt(rD) + '</td><td style="text-align:right;">%' + Math.round(rD*100/rSum) + '</td></tr>'
                    + '<tr><td><span class="hof-role-pill" style="background:#c1db5e;color:#463f39;"><i class="fa-solid fa-chess-rook"></i></span>' + (isTr ? 'Vali' : 'Governor') + '</td><td style="text-align:center;">' + hofFmt(rG) + '</td><td style="text-align:right;">%' + Math.round(rG*100/rSum) + '</td></tr>'
                    + '</table></div></div>';

                // 4. Krallık Sıralaması
                html += '<div class="hof-section" data-stat="kingdom">'
                    + '<h3 class="hof-section-title">' + (isTr ? 'Krallık Sıralaması' : 'Kingdom Ranking') + '</h3>'
                    + '<table class="hof-stat-table">'
                    + '<tr><th style="width:60px;text-align:center;">' + (isTr ? 'Sıra' : 'Rank') + '</th><th>' + (isTr ? 'Krallık' : 'Kingdom') + '</th><th style="text-align:right;">' + (isTr ? 'Puanlar' : 'Points') + '</th><th style="text-align:center;">' + (isTr ? 'Kral' : 'King') + '</th><th style="text-align:right;">' + (isTr ? 'Köyler' : 'Villages') + '</th><th style="text-align:right;">' + (isTr ? 'Nüfus' : 'Population') + '</th></tr>';
                if (rec.top_kingdoms && rec.top_kingdoms.length) {
                    rec.top_kingdoms.forEach(function(k, idx){
                        html += '<tr><td style="text-align:center;">' + hofMedalSvg(idx+1, 'kingdom') + '</td>'
                            + '<td><b>' + hofEsc(k.name) + '</b></td>'
                            + '<td style="text-align:right;"><b>' + hofFmt(k.points) + '</b></td>'
                            + '<td style="text-align:center;"><div class="hof-player-stack"><img class="hof-avatar-circle" src="/api/index.php?getPortrait=1&id=' + (k.kingAvatarId || 18) + '&size=125"><span>' + hofEsc(k.kingName) + '</span></div></td>'
                            + '<td style="text-align:right;">' + hofFmt(k.villages) + '</td>'
                            + '<td style="text-align:right;">' + hofFmt(k.pop) + '</td></tr>';
                    });
                } else {
                    html += '<tr><td colspan="6" style="text-align:center;color:#8c7f70;">-</td></tr>';
                }
                html += '</table></div>';

                // 5. Dünya Harikaları
                html += '<div class="hof-section" data-stat="ww">'
                    + '<h3 class="hof-section-title">' + (isTr ? 'Dünya Harikaları' : 'World Wonders') + '</h3>'
                    + '<table class="hof-stat-table">'
                    + '<tr><th style="width:60px;text-align:center;">' + (isTr ? 'Sıra' : 'Rank') + '</th><th>' + (isTr ? 'Krallık' : 'Kingdom') + '</th><th style="text-align:center;">' + (isTr ? 'Seviye' : 'Level') + '</th><th style="text-align:center;">' + (isTr ? 'Sahibi' : 'Owner') + '</th><th style="text-align:right;">' + (isTr ? 'Katkı' : 'Bonus') + '</th></tr>';
                if (rec.top_wws && rec.top_wws.length) {
                    rec.top_wws.forEach(function(w, idx){
                        html += '<tr><td style="text-align:center;">' + hofMedalSvg(idx+1, 'ww') + '</td>'
                            + '<td><b>' + hofEsc(w.kingdom) + '</b></td>'
                            + '<td style="text-align:center;"><b>' + hofEsc(w.level) + '</b></td>'
                            + '<td style="text-align:center;"><div class="hof-player-stack"><img class="hof-avatar-circle" src="/api/index.php?getPortrait=1&id=' + (w.avatarId || 18) + '&size=125"><span>' + hofEsc(w.owner) + '</span></div></td>'
                            + '<td style="text-align:right;">%' + hofEsc(w.contrib) + '</td></tr>';
                    });
                } else {
                    html += '<tr><td colspan="5" style="text-align:center;color:#8c7f70;">-</td></tr>';
                }
                html += '</table></div>';

                function buildTop3Table(statKey, title, scoreCol, medalKind, items) {
                    var s = '<div class="hof-section" data-stat="' + statKey + '">'
                        + '<h3 class="hof-section-title">' + title + '</h3>'
                        + '<table class="hof-stat-table">'
                        + '<tr><th style="width:60px;text-align:center;">' + (isTr ? 'Sıra' : 'Rank') + '</th><th>' + (isTr ? 'Oyuncu' : 'Player') + '</th><th style="text-align:right;">' + scoreCol + '</th></tr>';
                    if (items && items.length) {
                        items.forEach(function(it, idx){
                            s += '<tr><td style="text-align:center;">' + hofMedalSvg(idx+1, medalKind) + '</td>'
                                + '<td><div class="hof-player-cell"><img class="hof-avatar-circle" src="/api/index.php?getPortrait=1&id=' + (it.avatarId || 18) + '&size=125"><b>' + hofEsc(it.name) + '</b></div></td>'
                                + '<td style="text-align:right;"><b>' + hofFmt(it.score) + '</b></td></tr>';
                        });
                    } else {
                        s += '<tr><td colspan="3" style="text-align:center;color:#8c7f70;">-</td></tr>';
                    }
                    return s + '</table></div>';
                }

                html += buildTop3Table('pop', isTr ? 'Nüfus - En İyi 3 Oyuncu' : 'Population - Top 3 Players', isTr ? 'Nüfus' : 'Population', 'pop', rec.top_pops);
                html += buildTop3Table('attacker', isTr ? 'Saldıran - En İyi 3 Oyuncu' : 'Attacker - Top 3 Players', isTr ? 'Puanlar' : 'Points', 'attacker', rec.top_attackers);
                html += buildTop3Table('defender', isTr ? 'Savunan - En İyi 3 Oyuncu' : 'Defender - Top 3 Players', isTr ? 'Puanlar' : 'Points', 'defender', rec.top_defenders);

                // 9. Kahraman - En İyi 3 Oyuncu
                html += '<div class="hof-section" data-stat="hero">'
                    + '<h3 class="hof-section-title">' + (isTr ? 'Kahraman - En İyi 3 Oyuncu' : 'Hero - Top 3 Players') + '</h3>'
                    + '<div class="hof-hero-podium">';
                var heroes = rec.top_heroes || [];
                for (var hi = 0; hi < 3; hi++) {
                    var h = heroes[hi];
                    if (h) {
                        html += '<div class="hof-hero-slot">'
                            + '<div class="hof-hero-portrait-wrap">'
                            + '  <img class="hof-hero-portrait" src="/api/index.php?getPortrait=1&id=' + (h.avatarId || 18) + '&size=125">'
                            + '  <div class="hof-hero-medal-badge">' + hofMedalSvg(hi+1, 'hero') + '</div>'
                            + '</div></div>';
                    } else {
                        html += '<div class="hof-hero-slot"></div>';
                    }
                }
                html += '</div><div class="hof-hero-labels">';
                for (var hi = 0; hi < 3; hi++) {
                    var h = heroes[hi];
                    if (h) {
                        html += '<div><div><b>' + hofEsc(h.name) + '</b></div><div>' + hofFmt(h.score) + '</div></div>';
                    } else {
                        html += '<div>-</div>';
                    }
                }
                html += '</div></div>';

                detailEl.innerHTML = html;
            }

            function showHofList() {
                var listEl = document.getElementById('hofListView');
                var detailEl = document.getElementById('hofDetailView');
                var backBtn = document.getElementById('hofBackBtn');
                if (listEl) listEl.style.display = 'block';
                if (detailEl) detailEl.style.display = 'none';
                if (backBtn) backBtn.style.display = 'none';
            }

            function filterHofCategory(cat) {
                var cards = document.querySelectorAll('.hof-card');
                var isTr = '<?php echo $langCode; ?>' === 'tr';
                var titleEl = document.getElementById('hofFilterTitle');
                var sel = document.getElementById('hofCategorySelect');
                if (sel && sel.value !== cat) sel.value = cat;
                if (titleEl) {
                    if (cat === 'tr') titleEl.textContent = isTr ? 'TR Dünyalar' : 'TR Worlds';
                    else if (cat === 'com') titleEl.textContent = isTr ? 'Uluslararası (COM)' : 'International (COM)';
                    else titleEl.textContent = isTr ? 'Tüm Dünyalar' : 'All Worlds';
                }
                cards.forEach(function(card) {
                    var cardCat = card.getAttribute('data-category');
                    if (cat === 'all' || cardCat === cat) {
                        card.classList.remove('hof-hidden');
                        card.style.display = 'block';
                    } else {
                        card.classList.add('hof-hidden');
                        card.style.display = 'none';
                    }
                });
            }

            function showNews(title, date, content) {
                document.querySelector('#newsModalTitle span').innerText = title;
                document.getElementById('newsModalDate').innerText = date;
                document.getElementById('newsModalContent').innerText = content;
                document.getElementById('newsModal').style.display = 'flex';
            }
            function closeNewsModal() {
                document.getElementById('newsModal').style.display = 'none';
            }

            function addFriend() {
                var inp = document.getElementById('tkFriendInput');
                var val = inp ? inp.value.trim() : '';
                if (!val) return;
                fetch('/api/index.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        controller: 'friends',
                        action: 'add',
                        params: { query: val }
                    })
                }).then(function(r) { return r.json(); }).then(function(data) {
                    if (data && data.response && data.response.message) {
                        alert(data.response.message);
                        if (data.response.success) location.reload();
                    }
                }).catch(function(e) {
                    alert('Hata: ' + e);
                });
            }

            function respondFriend(friendshipId, action, confirmMsg) {
                if (confirmMsg && !window.confirm(confirmMsg)) {
                    return;
                }
                fetch('/api/index.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        controller: 'friends',
                        action: action,
                        params: { id: friendshipId }
                    })
                }).then(function(r) { return r.json(); }).then(function(data) {
                    if (data && data.response && data.response.success) {
                        location.reload();
                    }
                }).catch(function(e) {
                    alert('Hata: ' + e);
                });
            }

            var IS_LOBBY_ADMIN = <?php echo $isLobbyAdmin ? 'true' : 'false'; ?>;
            var ADMIN_BASE_URL = <?php echo json_encode(((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://') . 'admin.' . ($domain ?? 'localtest.me') . '/index.php'); ?>;

            function openLobbyAdminModal() {
                var modal = document.getElementById('lobbyAdminModal');
                var iframe = document.getElementById('lobbyAdminIframe');
                if (!modal || !iframe) {
                    window.open(ADMIN_BASE_URL + '?sid=1', '_blank');
                    return;
                }
                if (!iframe.src || iframe.src === 'about:blank') {
                    iframe.src = ADMIN_BASE_URL + '?in_game=1&sid=1';
                }
                modal.style.display = 'flex';
            }
            function closeLobbyAdminModal() {
                var modal = document.getElementById('lobbyAdminModal');
                if (modal) modal.style.display = 'none';
            }

            // Injected dynamic dom integration into React App
            (function() {
                var lastHofCat = 'tr';

                function injectCustomNavButtons() {
                    var desktopButtons = document.querySelector('#nav-sidebar #desktop .buttons');
                    if (desktopButtons) {
                        if (!document.getElementById('hofNavBtn')) {
                            var btnDiv = document.createElement('div');
                            btnDiv.className = 'navigation-button custom-nav-btn';
                            btnDiv.id = 'hofNavBtn';

                            var a = document.createElement('a');
                            a.href = '#/hall-of-fame';
                            a.innerHTML = '<i class="fa fa-trophy" style="float: left; margin-left: 10px; margin-top: 5px; margin-right: 10px; font-size: 14px; width: 16px; text-align: center;"></i><span><?php echo $langCode == 'tr' ? 'Şöhretler salonu' : 'Hall of fame'; ?></span>';

                            a.addEventListener('click', function(e) {
                                e.preventDefault();
                                if (window.location.hash !== '#/hall-of-fame') {
                                    window.location.hash = '#/hall-of-fame';
                                }
                                syncLobbyRoutes();
                            });

                            btnDiv.appendChild(a);
                            desktopButtons.appendChild(btnDiv);
                        }

                        if (IS_LOBBY_ADMIN && !document.getElementById('adminNavBtn')) {
                            var admDiv = document.createElement('div');
                            admDiv.className = 'navigation-button custom-nav-btn';
                            admDiv.id = 'adminNavBtn';

                            var admA = document.createElement('a');
                            admA.href = ADMIN_BASE_URL + '?sid=1';
                            admA.innerHTML = '<i class="fa-solid fa-shield-halved" style="float: left; margin-left: 10px; margin-top: 5px; margin-right: 10px; font-size: 14px; width: 16px; text-align: center;"></i><span><?php echo $langCode == 'tr' ? 'Admin Paneli' : 'Admin Panel'; ?></span>';

                            admA.addEventListener('click', function(e) {
                                e.preventDefault();
                                openLobbyAdminModal();
                            });

                            admDiv.appendChild(admA);
                            desktopButtons.appendChild(admDiv);
                        }
                    }

                    var tabletContainer = document.querySelector('#nav-sidebar #tablet');
                    if (tabletContainer) {
                        if (!document.getElementById('hofNavBtnTablet')) {
                            var tDiv = document.createElement('div');
                            tDiv.className = 'navigation-button custom-nav-btn';
                            tDiv.id = 'hofNavBtnTablet';

                            var tA = document.createElement('a');
                            tA.href = '#/hall-of-fame';
                            tA.title = '<?php echo $langCode == 'tr' ? 'Şöhretler salonu' : 'Hall of fame'; ?>';
                            tA.innerHTML = '<i class="fa-solid fa-trophy"></i>';

                            tA.addEventListener('click', function(e) {
                                e.preventDefault();
                                if (window.location.hash !== '#/hall-of-fame') {
                                    window.location.hash = '#/hall-of-fame';
                                }
                                syncLobbyRoutes();
                            });

                            tDiv.appendChild(tA);
                            tabletContainer.appendChild(tDiv);
                        }

                        if (IS_LOBBY_ADMIN && !document.getElementById('adminNavBtnTablet')) {
                            var taDiv = document.createElement('div');
                            taDiv.className = 'navigation-button custom-nav-btn';
                            taDiv.id = 'adminNavBtnTablet';

                            var taA = document.createElement('a');
                            taA.href = ADMIN_BASE_URL + '?sid=1';
                            taA.title = '<?php echo $langCode == 'tr' ? 'Admin Paneli' : 'Admin Panel'; ?>';
                            taA.innerHTML = '<i class="fa-solid fa-shield-halved"></i>';

                            taA.addEventListener('click', function(e) {
                                e.preventDefault();
                                openLobbyAdminModal();
                            });

                            taDiv.appendChild(taA);
                            tabletContainer.appendChild(taDiv);
                        }
                    }
                }

                function ensureHofInContainer() {
                    var containerWindow = document.querySelector('.container-window');
                    if (!containerWindow) return null;
                    var hofView = containerWindow.querySelector('#hallOfFameCenterView');
                    if (!hofView) {
                        var tpl = document.getElementById('hofViewTemplate');
                        if (tpl && tpl.content) {
                            var frag = tpl.content.cloneNode(true);
                            containerWindow.appendChild(frag);
                            hofView = containerWindow.querySelector('#hallOfFameCenterView');
                        }
                    }
                    return hofView;
                }

                function injectLeftWidgets() {
                    var leftSidebar = document.querySelector('#nav-sidebar #desktop') || document.querySelector('#nav-sidebar');
                    if (leftSidebar && !document.querySelector('#tkLeftWidgets')) {
                        var box = document.createElement('div');
                        box.id = 'tkLeftWidgets';
                        box.innerHTML = `
                            <!-- Oyun Dünyası Takvimi -->
                            <div class="tk-sidebar-box">
                                <div class="tk-sidebar-title">
                                    <i class="fa-solid fa-calendar-days"></i>
                                    <span><?php echo $langCode == 'tr' ? 'Oyun Dünyası Takvimi' : 'Game World Calendar'; ?></span>
                                </div>
                                <div class="tk-sidebar-body">
                                    <?php if (empty($calendarServers) && empty($calendarEvents)): ?>
                                        <div style="font-size:11px;color:#8c7f70;text-align:center;padding:8px 0;"><?php echo $langCode == 'tr' ? 'Kayıtlı dünya yok.' : 'No worlds yet.'; ?></div>
                                    <?php endif; ?>
                                    <?php foreach ($calendarServers as $cs):
                                        $csEnded = !empty($cs['ended']);
                                        $csMaint = !empty($cs['maintenance']);
                                        $csSoon = !$csEnded && !$csMaint && !empty($cs['start']) && (int)$cs['start'] > time();
                                        $badgeCls = $csEnded ? 'tk-badge-dark' : ($csMaint ? 'tk-badge-warning' : ($csSoon ? 'tk-badge-warning' : 'tk-badge-success'));
                                        $badgeTxt = $csEnded ? ($langCode == 'tr' ? 'Bitti' : 'Ended') : ($csMaint ? ($langCode == 'tr' ? 'Bakımda' : 'Maint.') : ($csSoon ? ($langCode == 'tr' ? 'Yakında' : 'Soon') : ($langCode == 'tr' ? 'Etkin' : 'Active')));
                                    ?>
                                    <div class="tk-calendar-item">
                                        <div>
                                            <div class="world-name"><i class="fa-solid fa-shield" style="color:#b68934;margin-right:4px;font-size:11px;"></i><?php echo htmlspecialchars($cs['name']); ?></div>
                                            <div style="font-size:10px;color:#7b6d5c;margin-top:2px;"><i class="fa-solid fa-bolt" style="color:#d48806;"></i> <?php echo (int)$cs['speed_world']; ?>x &bull; <?php echo htmlspecialchars($cs['tag']); ?><?php if (!empty($cs['start'])): ?> &bull; <?php echo date('d.m.Y', (int)$cs['start']); ?><?php endif; ?></div>
                                        </div>
                                        <span class="tk-badge <?php echo $badgeCls; ?>"><?php echo $badgeTxt; ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                    <?php foreach ($calendarEvents as $ce):
                                        $ceStatus = $ce['status'] ?? 'soon';
                                        $ceBorder = $ceStatus === 'planned' ? '#2779bd' : ($ceStatus === 'active' ? '#5c8d24' : '#d18f14');
                                        $ceBadge = $ceStatus === 'planned' ? 'tk-badge-info' : ($ceStatus === 'active' ? 'tk-badge-success' : ($ceStatus === 'ended' ? 'tk-badge-dark' : 'tk-badge-warning'));
                                        $ceText = $ceStatus === 'planned' ? ($langCode == 'tr' ? 'Planlanan' : 'Planned') : ($ceStatus === 'active' ? ($langCode == 'tr' ? 'Etkin' : 'Active') : ($ceStatus === 'ended' ? ($langCode == 'tr' ? 'Bitti' : 'Ended') : ($langCode == 'tr' ? 'Yakında' : 'Soon')));
                                    ?>
                                    <div class="tk-calendar-item" style="border-left-color:<?php echo $ceBorder; ?>;">
                                        <div>
                                            <div class="world-name"><i class="fa-solid fa-calendar-check" style="color:<?php echo $ceBorder; ?>;margin-right:4px;font-size:11px;"></i><?php echo htmlspecialchars($ce['name']); ?></div>
                                            <div style="font-size:10px;color:#7b6d5c;margin-top:2px;"><i class="fa-solid fa-bolt" style="color:#d48806;"></i> <?php echo (int)$ce['speed']; ?>x (<?php echo htmlspecialchars($ce['region']); ?>) &bull; <?php echo date('d.m.Y H:i', (int)$ce['start_at']); ?></div>
                                        </div>
                                        <span class="tk-badge <?php echo $ceBadge; ?>"><?php echo $ceText; ?></span>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <!-- Kingdoms Haberleri -->
                            <div class="tk-sidebar-box">
                                <div class="tk-sidebar-title">
                                    <i class="fa-solid fa-scroll"></i>
                                    <span><?php echo $langCode == 'tr' ? 'Kingdoms Haberleri' : 'Kingdoms News'; ?></span>
                                </div>
                                <div class="tk-sidebar-body">
                                    <?php if (!empty($newsItems)): ?>
                                        <?php foreach ($newsItems as $n): ?>
                                        <div class="tk-news-item" onclick="showNews('<?php echo addslashes($n['title']); ?>', '<?php echo date('d.m.Y H:i', $n['published_at']); ?>', '<?php echo addslashes($n['content']); ?>')">
                                            <div class="tk-news-title"><i class="fa-solid fa-feather-pointed" style="color:#c9963b;margin-right:5px;font-size:10px;"></i><?php echo htmlspecialchars($n['title']); ?></div>
                                            <div class="tk-news-date"><i class="fa-regular fa-clock"></i> <?php echo date('d.m.Y', $n['published_at']); ?></div>
                                        </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div style="font-size:11px;color:#8c7f70;text-align:center;padding:8px 0;"><?php echo $langCode == 'tr' ? 'Henüz haber yok.' : 'No news yet.'; ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        `;
                        leftSidebar.appendChild(box);
                    }
                }

                function injectFriendsWidget() {
                    if (!document.querySelector('#tkRightFriends')) {
                        var fWidget = document.createElement('div');
                        fWidget.id = 'tkRightFriends';
                        fWidget.className = 'tk-friends-widget';
                        fWidget.innerHTML = `
                            <div class="tk-friends-header">
                                <i class="fa-solid fa-user-group"></i>
                                <span><?php echo $langCode == 'tr' ? 'Listene arkadaşlarını ekle!' : 'Add your friends to your list!'; ?></span>
                            </div>
                            <div class="tk-friends-body">
                                <div class="tk-friends-desc">
                                    <?php echo $langCode == 'tr' ? 'Oynadığınız oyun dünyalarında arkadaşlarınızı ekleyip çevrimiçi durumlarını takip edin.' : 'Add your friends across game worlds and track their online status.'; ?>
                                </div>
                                <div class="tk-friend-add-form">
                                    <input type="text" id="tkFriendInput" class="tk-friend-input" placeholder="<?php echo $langCode == 'tr' ? 'Kullanıcı adı veya e-posta...' : 'Username or email...'; ?>">
                                    <button type="button" class="tk-friend-btn" onclick="addFriend()" title="<?php echo $langCode == 'tr' ? 'Arkadaş Ekle' : 'Add Friend'; ?>">
                                        <i class="fa-solid fa-user-plus"></i>
                                    </button>
                                </div>
                                <div class="tk-friends-list">
                                    <?php if (!empty($friendsList)): ?>
                                        <?php foreach ($friendsList as $fr):
                                            $frStatus = $fr['status'] ?? 'pending';
                                            $isIncoming = ($frStatus === 'pending' && (int)$fr['friend_id'] === (int)$currUid);
                                            $isOutgoing = ($frStatus === 'pending' && (int)$fr['user_id'] === (int)$currUid);
                                            $frOnline = false;
                                            if ($frStatus === 'accepted' && !empty($fr['user_email'])) {
                                                foreach ($calendarServers as $csv) {
                                                    $cpfx = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$csv['prefix']);
                                                    if ($cpfx === '') continue;
                                                    try {
                                                        if ((int)query("SELECT `online` FROM `{$cpfx}user` WHERE `email`=? LIMIT 1", [$fr['user_email']])->fetchColumn() === 1) {
                                                            $frOnline = true;
                                                            break;
                                                        }
                                                    } catch (Throwable $e) {}
                                                }
                                            }
                                        ?>
                                        <div class="tk-friend-item">
                                            <img src="/api/index.php?getPortrait=1&id=<?php echo intval($fr['avatar_id'] ?: 18); ?>&size=125" class="tk-friend-avatar">
                                            <div style="flex:1;min-width:0;">
                                                <div style="font-weight:bold;color:#3b2817;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo htmlspecialchars($fr['username']); ?></div>
                                                <?php if ($frStatus === 'accepted'): ?>
                                                    <div style="font-size:10px;color:#6b5c49;">
                                                        <span class="tk-status-dot <?php echo $frOnline ? 'tk-status-online' : ''; ?>" style="<?php echo $frOnline ? '' : 'background:#9ca3af;box-shadow:none;'; ?>"></span> <?php echo $frOnline ? ($langCode == 'tr' ? 'Çevrimiçi' : 'Online') : ($langCode == 'tr' ? 'Çevrimdışı' : 'Offline'); ?>
                                                    </div>
                                                <?php elseif ($isIncoming): ?>
                                                    <div style="font-size:10px;color:#b45309;margin-top:2px;">
                                                        <?php echo $langCode == 'tr' ? 'Arkadaşlık isteği' : 'Friend request'; ?>
                                                    </div>
                                                <?php else: ?>
                                                    <div style="font-size:10px;color:#8c7f70;">
                                                        <i class="fa-regular fa-clock"></i> <?php echo $langCode == 'tr' ? 'Onay bekliyor' : 'Pending approval'; ?>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <div style="display:flex;gap:4px;align-items:center;">
                                                <?php if ($isIncoming): ?>
                                                    <button type="button" onclick="respondFriend(<?php echo (int)$fr['id']; ?>, 'accept')" title="<?php echo $langCode == 'tr' ? 'Kabul Et' : 'Accept'; ?>" style="background:#5c8d24;color:#fff;border:none;border-radius:3px;padding:2px 6px;font-size:11px;cursor:pointer;"><i class="fa-solid fa-check"></i></button>
                                                    <button type="button" onclick="respondFriend(<?php echo (int)$fr['id']; ?>, 'decline')" title="<?php echo $langCode == 'tr' ? 'Reddet' : 'Decline'; ?>" style="background:#b91c1c;color:#fff;border:none;border-radius:3px;padding:2px 6px;font-size:11px;cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>
                                                <?php else:
                                                    $confirmText = $langCode == 'tr'
                                                        ? ($isOutgoing
                                                            ? ($fr['username'] . ' kişisine gönderilen arkadaşlık isteğini iptal etmek istiyor musunuz?')
                                                            : ($fr['username'] . ' kişisini arkadaşlıktan çıkarmak istiyor musunuz?'))
                                                        : ($isOutgoing
                                                            ? ('Cancel friend request to ' . $fr['username'] . '?')
                                                            : ('Remove ' . $fr['username'] . ' from friends?'));
                                                ?>
                                                    <button type="button" onclick="respondFriend(<?php echo (int)$fr['id']; ?>, 'remove', <?php echo htmlspecialchars(json_encode($confirmText), ENT_QUOTES, 'UTF-8'); ?>)" title="<?php echo $langCode == 'tr' ? ($isOutgoing ? 'İsteği İptal Et' : 'Arkadaşlıktan Çıkar') : ($isOutgoing ? 'Cancel Request' : 'Remove Friend'); ?>" style="background:transparent;color:#8c7f70;border:1px solid #d4c4aa;border-radius:3px;padding:1px 5px;font-size:10px;cursor:pointer;"><i class="fa-solid fa-xmark"></i></button>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div style="font-size:11px;color:#8c7f70;text-align:center;padding:10px 6px;background:rgba(255,255,255,0.55);border:1px dashed #d4c4aa;border-radius:4px;">
                                            <i class="fa-solid fa-users-slash" style="display:block;font-size:16px;color:#b8a58a;margin-bottom:4px;"></i>
                                            <?php echo $langCode == 'tr' ? 'Henüz arkadaş eklenmemiş.' : 'No friends added yet.'; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        `;
                        document.body.appendChild(fWidget);
                    }
                }

                var isSyncing = false;
                function syncLobbyRoutes() {
                    if (isSyncing) return;
                    isSyncing = true;
                    try {
                        injectCustomNavButtons();
                        injectLeftWidgets();
                        injectFriendsWidget();

                        var hofMatch = window.location.hash.match(/^#\/hall-of-fame(?:\/(\d+))?$/);
                        var isHof = !!hofMatch;
                        var hofDetailId = hofMatch && hofMatch[1] ? hofMatch[1] : null;
                        var isPortal = (['#/forum', '#/blog', '#/wiki', '#/help'].indexOf(window.location.hash) !== -1);
                        var containerWindow = document.querySelector('.container-window');
                        var hofLinks = document.querySelectorAll('#hofNavBtn a, #hofNavBtnTablet a');
                        var defaultNavLinks = document.querySelectorAll('#nav-sidebar .buttons .navigation-button:not(.custom-nav-btn) a');

                        if (isHof) {
                            var hofView = ensureHofInContainer();
                            if (containerWindow) {
                                Array.from(containerWindow.children).forEach(function(child) {
                                    if (child.id === 'hallOfFameCenterView') {
                                        child.style.display = 'block';
                                    } else {
                                        child.style.display = 'none';
                                    }
                                });
                            }
                            hofLinks.forEach(function(l) { l.classList.add('active'); });
                            defaultNavLinks.forEach(function(l) { l.classList.remove('active'); });
                            if (hofDetailId) {
                                renderHofDetail(hofDetailId);
                            } else {
                                showHofList();
                                var sel = document.getElementById('hofCategorySelect');
                                if (sel) {
                                    lastHofCat = sel.value || lastHofCat || 'tr';
                                    filterHofCategory(lastHofCat);
                                }
                            }
                        } else if (isPortal) {
                            hofLinks.forEach(function(l) { l.classList.remove('active'); });
                            defaultNavLinks.forEach(function(l) { l.classList.remove('active'); });
                            if (window.tkSyncPortalViews) window.tkSyncPortalViews();
                        } else {
                            if (containerWindow) {
                                Array.from(containerWindow.children).forEach(function(child) {
                                    if (child.id === 'hallOfFameCenterView' || child.id === 'tkPortalCenterView') {
                                        child.style.display = 'none';
                                    } else if (child.style.display === 'none') {
                                        child.style.display = '';
                                    }
                                });
                            }
                            hofLinks.forEach(function(l) { l.classList.remove('active'); });
                        }
                    } finally {
                        isSyncing = false;
                        markEndedWorlds();
                    }
                }

                var endedWorldsList = <?php echo json_encode(array_values(array_unique($endedWorldNames)), JSON_UNESCAPED_UNICODE); ?>;
                var endedBadgeText = <?php echo json_encode($langCode == 'tr' ? 'Oyun Sona Erdi' : 'World Ended'); ?>;
                function markEndedWorlds() {
                    if (!endedWorldsList || !endedWorldsList.length) return;
                    var cards = document.querySelectorAll('.game-world');
                    cards.forEach(function(card) {
                        var cardText = card.textContent || '';
                        var isEndedCard = endedWorldsList.some(function(wName) {
                            return wName && cardText.indexOf(wName) !== -1;
                        });
                        if (!isEndedCard) return;
                        var btns = card.querySelectorAll('button, a.btn, .play-button, .btn');
                        btns.forEach(function(btn) {
                            if (btn.classList.contains('delete-avatar') || btn.closest('.delete-avatar') || btn.classList.contains('tk-ended-btn')) return;
                            var txt = (btn.textContent || '').trim();
                            if (!txt) return;
                            btn.textContent = endedBadgeText;
                            btn.classList.add('tk-ended-btn');
                            btn.disabled = true;
                            btn.setAttribute('aria-disabled', 'true');
                            btn.style.opacity = '0.55';
                            btn.style.pointerEvents = 'none';
                            btn.style.filter = 'grayscale(1)';
                            btn.style.cursor = 'not-allowed';
                        });
                    });
                }

                window.addEventListener('hashchange', syncLobbyRoutes);
                window.addEventListener('popstate', syncLobbyRoutes);

                // Instant reaction whenever React re-renders #root or switches routes
                var rootEl = document.getElementById('root');
                if (rootEl && window.MutationObserver) {
                    var obsTimer = null;
                    var obs = new MutationObserver(function() {
                        if (obsTimer) return;
                        obsTimer = setTimeout(function() {
                            obsTimer = null;
                            syncLobbyRoutes();
                        }, 40);
                    });
                    obs.observe(rootEl, { childList: true, subtree: true });
                }

                // Initial mount & safety fallback (MutationObserver + hashchange handle ongoing updates)
                setTimeout(syncLobbyRoutes, 150);
                setTimeout(syncLobbyRoutes, 600);

                if (IS_LOBBY_ADMIN) {
                    var lastLobbyTk = -1, lastLobbyRp = -1;
                    function pollAdminNotifs() {
                        fetch('/api/portal.php?action=admin_notif_counts')
                            .then(function(r) { return r.json(); })
                            .then(function(d) {
                                if (!d || !d.ok) return;
                                var total = (d.open_tickets || 0) + (d.open_reports || 0);
                                var admBtn = document.querySelector('#adminNavBtn a');
                                if (admBtn) {
                                    var b = document.getElementById('lobbyAdminNotifBadge');
                                    if (!b) {
                                        b = document.createElement('span');
                                        b.id = 'lobbyAdminNotifBadge';
                                        b.style.cssText = 'margin-left:auto;margin-right:6px;background:#fff;color:#8c241d;border-radius:10px;padding:1px 6px;font-size:10px;font-weight:800;';
                                        admBtn.appendChild(b);
                                    }
                                    b.textContent = total;
                                    b.style.display = total > 0 ? 'inline-block' : 'none';
                                }
                                if (lastLobbyTk !== -1 && (d.latest_ticket_id > lastLobbyTk || d.latest_report_id > lastLobbyRp)) {
                                    var tBox = document.getElementById('lobbyAdminToastBox');
                                    if (!tBox) {
                                        tBox = document.createElement('div');
                                        tBox.id = 'lobbyAdminToastBox';
                                        tBox.style.cssText = 'position:fixed;bottom:18px;right:18px;z-index:25000;display:flex;flex-direction:column;gap:8px;max-width:320px;';
                                        document.body.appendChild(tBox);
                                    }
                                    var msg = (d.latest_ticket_id > lastLobbyTk) ? 'Yeni Destek Talebi (Ticket) geldi!' : 'Yeni Sohbet Bildirimi geldi!';
                                    var item = document.createElement('div');
                                    item.style.cssText = 'background:#ffffff;border:1px solid #b8b2a9;border-left:4px solid #a5c400;border-radius:2px;padding:10px 14px;box-shadow:0 4px 16px rgba(0,0,0,0.25);color:#463f39;font-size:12px;cursor:pointer;font-weight:700;';
                                    item.innerHTML = '<i class="fa-solid fa-bell" style="color:#799000;margin-right:6px;"></i>' + msg;
                                    item.onclick = function() { openLobbyAdminModal(); };
                                    tBox.appendChild(item);
                                    setTimeout(function() { if (item.parentNode) item.parentNode.removeChild(item); }, 8000);
                                }
                                lastLobbyTk = d.latest_ticket_id;
                                lastLobbyRp = d.latest_report_id;
                            }).catch(function() {});
                    }
                    setTimeout(pollAdminNotifs, 1200);
                    setInterval(pollAdminNotifs, 15000);
                }
            })();
        </script>
        <!-- === MOBILE LOBBY APP (<= 820px ONLY, DESKTOP UNTOUCHED) === -->
        <?php
            $tkmTr = ($langCode === 'tr');
            $tkmNewsCnt = count($formattedNews);
            $tkmCalCnt = count($calendarEvents) + count($calendarServers);
            $tkmPendingFriends = 0;
            foreach ($friendsList as $flRow) {
                if (($flRow['status'] ?? '') === 'pending' && (int)($flRow['friend_id'] ?? 0) === (int)$currUid) {
                    $tkmPendingFriends++;
                }
            }
        ?>
        <div id="tkMobileLobbyApp">
            <!-- SCREEN 1: OYUN DÜNYALARI -->
            <section id="tkmScreen-worlds" class="tkm-screen active">
                <div class="tkm-welcome-row">
                    <div class="tkm-corner-col">
                        <button type="button" class="tkm-circle-btn" onclick="window.tkMobOpenSheet('calendar')" title="<?php echo $tkmTr ? 'Oyun Dünyası Takvimi' : 'Calendar'; ?>">
                            <img src="/static/media/apk/ic_lobby_game_world_tab_calendar.png" alt="Calendar">
                            <?php if ($tkmCalCnt > 0): ?><span class="tkm-badge"><?php echo (int)$tkmCalCnt; ?></span><?php endif; ?>
                        </button>
                        <button type="button" class="tkm-circle-btn" onclick="window.tkMobOpenSheet('news')" title="<?php echo $tkmTr ? 'Haberler' : 'News'; ?>">
                            <img src="/static/media/apk/ic_lobby_game_world_tab_news.png" alt="News">
                            <?php if ($tkmNewsCnt > 0): ?><span class="tkm-badge"><?php echo (int)$tkmNewsCnt; ?></span><?php endif; ?>
                        </button>
                    </div>

                    <div class="tkm-wood-sign">
                        <?php echo $tkmTr ? 'Tekrar hoşgeldiniz, efendim!' : 'Welcome back, my liege!'; ?>
                    </div>

                    <div class="tkm-corner-col">
                        <button type="button" class="tkm-circle-btn" onclick="window.tkMobOpenSheet('notifications')" title="<?php echo $tkmTr ? 'Bildirimler' : 'Notifications'; ?>">
                            <img src="/static/media/apk/ic_lobby_game_world_tab_notifications.png" alt="Notifications">
                        </button>
                        <button type="button" class="tkm-circle-btn" onclick="window.tkMobOpenSheet('friends')" title="<?php echo $tkmTr ? 'Arkadaşlar' : 'Friends'; ?>">
                            <img src="/static/media/apk/ic_lobby_game_world_tab_friend_list.png" alt="Friends">
                            <?php if ($tkmPendingFriends > 0): ?><span class="tkm-badge" id="tkmFriendBadge"><?php echo (int)$tkmPendingFriends; ?></span><?php endif; ?>
                        </button>
                    </div>
                </div>

                <div class="tkm-section-pill">
                    <?php echo $tkmTr ? 'Oyun Dünyaların' : 'Your Game Worlds'; ?>
                </div>

                <?php if (!empty($mobPlayedWorlds)): ?>
                    <?php foreach ($mobPlayedWorlds as $pw): ?>
                        <div class="tkm-world-card">
                            <div class="tkm-world-head">
                                <div class="tkm-world-title">
                                    <span class="flag <?php echo htmlspecialchars($pw['country']); ?>"></span>
                                    <span><?php echo htmlspecialchars($pw['name']); ?></span>
                                    <?php if ($pw['speed'] > 1): ?>
                                        <span class="tkIcon tkIcon-ico_speed_black_16" title="<?php echo (int)$pw['speed']; ?>x"></span>
                                    <?php endif; ?>
                                    <span class="tkIcon tkIcon-ico_nightPeace_server_black_small" title="<?php echo $tkmTr ? 'Gece ateşkesi' : 'Night truce'; ?>"></span>
                                </div>
                                <div class="tkm-world-avatar"><?php echo htmlspecialchars($pw['avatarName']); ?></div>
                            </div>
                            <div class="tkm-world-banner" style="background-image:url('<?php echo htmlspecialchars($pw['banner']); ?>');">
                                <div class="tkm-world-banner-badges">
                                    <span class="tkm-mini-chip" style="display:inline-flex;align-items:center;gap:5px;">
                                        <span class="tkIcon tkIcon-home_small_flat_white"></span> <?php echo (int)$pw['villages']; ?>
                                        <span>&bull;</span>
                                        <span class="tkIcon tkIcon-ico_player_online_small"></span> <?php echo number_format((int)$pw['pop'], 0, ',', '.'); ?>
                                    </span>
                                    <?php if ($pw['incoming'] > 0): ?>
                                        <span class="tkm-mini-chip danger" style="display:inline-flex;align-items:center;gap:4px;">
                                            <span class="tkIcon tkIcon-ico_attack_small_flat_black" style="filter:invert(1);"></span> <?php echo (int)$pw['incoming']; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="tkm-world-meta">
                                <?php echo ($tkmTr ? 'Son eylem: ' : 'Last action: ') . htmlspecialchars($pw['lastActionText']); ?>
                            </div>
                            <?php if ($pw['ended']): ?>
                                <span class="tkm-green-btn disabled"><?php echo $tkmTr ? 'Oyun Sona Erdi' : 'World Ended'; ?></span>
                            <?php else: ?>
                                <a class="tkm-green-btn" href="<?php echo htmlspecialchars($pw['loginUrl']); ?>">
                                    <?php echo $tkmTr ? 'Oynamaya devam et' : 'Continue playing'; ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="tkm-world-card" style="text-align:center;padding:18px 12px;color:#524c44;">
                        <?php echo $tkmTr ? 'Henüz aktif bir oyun dünyasında oynamıyorsunuz.' : 'You have not joined a game world yet.'; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($mobAvailableWorlds)): ?>
                    <div class="tkm-section-pill" style="margin-top:4px;">
                        <?php echo $tkmTr ? 'Yeni Oyun Dünyaları' : 'Available Game Worlds'; ?>
                    </div>
                    <?php foreach ($mobAvailableWorlds as $aw): ?>
                        <div class="tkm-world-card">
                            <div class="tkm-world-head">
                                <div class="tkm-world-title">
                                    <span class="flag <?php echo htmlspecialchars($aw['country']); ?>"></span>
                                    <span><?php echo htmlspecialchars($aw['name']); ?></span>
                                    <?php if ($aw['speed'] > 1): ?>
                                        <span class="tkIcon tkIcon-ico_speed_black_16" title="<?php echo (int)$aw['speed']; ?>x"></span>
                                    <?php endif; ?>
                                </div>
                                <div class="tkm-world-avatar">
                                    <?php echo (int)$aw['days'] . ($tkmTr ? '. gün' : 'd'); ?>
                                </div>
                            </div>
                            <div class="tkm-world-banner" style="background-image:url('<?php echo htmlspecialchars($aw['banner']); ?>');">
                                <div class="tkm-world-banner-badges">
                                    <span class="tkm-mini-chip" style="display:inline-flex;align-items:center;gap:4px;"><span class="tkIcon tkIcon-ico_player_online_small"></span> <?php echo (int)$aw['players']; ?></span>
                                    <?php if ($aw['recommended']): ?>
                                        <span class="tkm-mini-chip" style="background:rgba(116,158,18,0.92);display:inline-flex;align-items:center;gap:4px;"><span class="tkIcon tkIcon-prestige_starGold_small_illu"></span> <?php echo $tkmTr ? 'Önerilen' : 'Recommended'; ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <a class="tkm-green-btn" href="<?php echo htmlspecialchars($aw['loginUrl']); ?>">
                                <?php echo $tkmTr ? 'Yeni dünyaya katıl' : 'Join game world'; ?>
                            </a>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <!-- SCREEN 2: ŞÖHRETLER SALONU -->
            <section id="tkmScreen-hof" class="tkm-screen">
                <div class="tkm-section-pill">
                    <?php echo $tkmTr ? 'Şöhretler Salonu' : 'Hall of Fame'; ?>
                </div>
                <?php if (!empty($hofRecords)): ?>
                    <?php foreach ($hofRecords as $hr): ?>
                        <div class="tkm-world-card">
                            <div class="tkm-world-head">
                                <div class="tkm-world-title">
                                    <span class="tkIcon tkIcon-feature_prestige_small_flat_black"></span>
                                    <span><?php echo htmlspecialchars($hr['name']); ?></span>
                                </div>
                                <span style="font-size:11px;font-weight:700;padding:2px 8px;border-radius:10px;background:<?php echo !empty($hr['is_ended']) ? '#dcfce7;color:#166534' : '#fef3c7;color:#92400e'; ?>;">
                                    <?php echo htmlspecialchars($hr['end_date']); ?>
                                </span>
                            </div>
                            <div class="tkm-world-banner" style="height:82px;background-image:url('<?php echo ($hr['image_type'] ?? '') === 'speed' ? '/static/media/apk/bg_hall_of_fame_speed.png' : '/static/media/apk/bg_hall_of_fame_standard.png'; ?>');">
                                <div class="tkm-world-banner-badges">
                                    <span class="tkm-mini-chip"><?php echo htmlspecialchars($hr['speed']); ?> &bull; <?php echo htmlspecialchars($hr['duration_days']); ?></span>
                                    <span class="tkm-mini-chip" style="display:inline-flex;align-items:center;gap:4px;"><span class="tkIcon tkIcon-ico_player_online_small"></span> <?php echo htmlspecialchars($hr['players_count']); ?></span>
                                </div>
                            </div>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;font-size:12px;background:#eeebe4;padding:8px;border-radius:8px;">
                                <div><strong style="color:#5b554d;"><?php echo $tkmTr ? 'Lider Krallık:' : 'Top Kingdom:'; ?></strong><br><?php echo htmlspecialchars($hr['winner_alliance']); ?></div>
                                <div><strong style="color:#5b554d;"><?php echo $tkmTr ? 'Dünya Harikası:' : 'World Wonder:'; ?></strong><br><?php echo htmlspecialchars($hr['winner_player']); ?></div>
                                <div><strong style="color:#5b554d;"><?php echo $tkmTr ? 'En İyi Saldırgan:' : 'Top Attacker:'; ?></strong><br><?php echo htmlspecialchars($hr['top_attacker']); ?></div>
                                <div><strong style="color:#5b554d;"><?php echo $tkmTr ? 'En İyi Savunmacı:' : 'Top Defender:'; ?></strong><br><?php echo htmlspecialchars($hr['top_defender']); ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="tkm-world-card" style="text-align:center;padding:20px;">
                        <?php echo $tkmTr ? 'Henüz kayıtlı oyun dünyası bulunmuyor.' : 'No Hall of Fame records yet.'; ?>
                    </div>
                <?php endif; ?>
            </section>

            <!-- SCREEN 3: BAŞARILAR -->
            <section id="tkmScreen-achievements" class="tkm-screen">
                <div class="tkm-achv-summary">
                    <span><?php echo ($tkmTr ? 'Tamamlanan: ' : 'Completed: ') . (int)$mobCompletedAchv . ' / ' . count($mobAchvList); ?></span>
                    <span style="display:inline-flex;align-items:center;gap:4px;"><?php echo ($tkmTr ? 'Toplam saygınlık: ' : 'Total prestige: '); ?><strong id="tkmPrestigeVal"><?php echo (int)$mobTotalPrestige; ?></strong> <span class="tkIcon tkIcon-feature_prestige_small_flat_black"></span></span>
                </div>

                <div class="tkm-filter-bar" onclick="window.tkMobCycleAchvFilter()">
                    <span style="display:inline-flex;align-items:center;gap:8px;"><span class="tkIcon tkIcon-menu_black_24px" style="transform:scale(0.8);"></span><span id="tkmAchvFilterLabel"><?php echo $tkmTr ? 'Tümü' : 'All'; ?></span></span>
                    <span class="tkIcon tkIcon-ico_arrow_down" style="transform:scale(0.75);"></span>
                </div>

                <div id="tkmAchvListWrap" style="display:flex;flex-direction:column;gap:10px;">
                    <?php
                        foreach ($mobAchvList as $ac):
                            $pct = min(100, max(0, (int)round(($ac['value'] / max(1, $ac['endValue'])) * 100)));
                            $isUnlocked = ($ac['level'] > 0);
                            $frameLvl = min(5, max(1, (int)$ac['level']));
                            $apkAchvFile = '/static/media/apk/ic_achievement' . (int)$ac['id'] . '.png';
                            $hasApkAchv = file_exists(__DIR__ . $apkAchvFile);
                    ?>
                        <div class="tkm-achv-card" data-cat="<?php echo (int)$ac['category']; ?>" data-achid="<?php echo (int)$ac['id']; ?>" data-lvl="<?php echo (int)$ac['level']; ?>">
                            <div class="tkm-achv-icon">
                                <?php if ($isUnlocked): ?>
                                    <img src="/static/media/apk/bg_achievement<?php echo (int)$frameLvl; ?>.png" class="tkm-achv-bg" alt="">
                                    <?php if ($hasApkAchv): ?>
                                        <img src="<?php echo $apkAchvFile; ?>" class="tkm-achv-fg" alt="">
                                    <?php else: ?>
                                        <span class="tkIcon tkIcon-achievements_type<?php echo (int)$ac['id']; ?>_large_illu tkm-achv-art"></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <img src="/static/media/apk/bg_achievement0.png" class="tkm-achv-bg" alt="?">
                                <?php endif; ?>
                            </div>
                            <div class="tkm-achv-body">
                                <div class="tkm-achv-title"><?php echo htmlspecialchars($ac['title']); ?></div>
                                <div class="tkm-achv-desc"><?php echo htmlspecialchars($ac['desc']); ?></div>
                            </div>
                            <div class="tkm-achv-right">
                                <div class="tkm-achv-pts"><?php echo (int)$ac['prestige']; ?> <span class="tkIcon tkIcon-feature_prestige_small_flat_black"></span></div>
                                <button type="button" class="tkm-achv-claim" style="display:none;" onclick="window.tkMobClaimAchv(<?php echo (int)$ac['id']; ?>, <?php echo (int)$ac['level']; ?>, <?php echo (int)$ac['prestige']; ?>, this)">
                                    <?php echo $tkmTr ? 'Ödülü al' : 'Claim'; ?>
                                </button>
                                <div class="tkm-achv-prog">
                                    <div class="tkm-achv-prog-fill" style="width:<?php echo $pct; ?>%;"></div>
                                    <div class="tkm-achv-prog-txt"><?php echo number_format((int)$ac['value'], 0, ',', '.') . ' / ' . number_format((int)$ac['endValue'], 0, ',', '.'); ?></div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- SCREEN 4: PROFİL / KALKAN MENÜSÜ -->
            <section id="tkmScreen-profile" class="tkm-screen">
                <div class="tkm-profile-hero">
                    <div class="tkm-profile-name" id="tkmProfileUsername"><?php echo htmlspecialchars($currUser); ?></div>
                    <div class="tkm-shield-frame">
                        <img src="<?php echo htmlspecialchars($mobPortraitUrl); ?>" alt="Avatar">
                        <div class="tkm-shield-stars">
                            <span class="tkIcon <?php echo $mobPrestigeStars >= 1 ? 'tkIcon-prestige_starBronze_small_illu' : 'tkIcon-prestige_starEmpty_small_illu'; ?>"></span>
                            <span class="tkIcon <?php echo $mobPrestigeStars >= 2 ? 'tkIcon-prestige_starBronze_small_illu' : 'tkIcon-prestige_starEmpty_small_illu'; ?>"></span>
                            <span class="tkIcon <?php echo $mobPrestigeStars >= 3 ? 'tkIcon-prestige_starBronze_small_illu' : 'tkIcon-prestige_starEmpty_small_illu'; ?>"></span>
                        </div>
                    </div>
                </div>

                <div class="tkm-btn-grid">
                    <button type="button" class="tkm-silver-btn" onclick="window.tkMobOpenSheet('account')"><img src="/static/media/apk/ic_lobby_account_details_settings.png" alt=""><span><?php echo $tkmTr ? 'Hesap ayrıntıları' : 'Account details'; ?></span></button>
                    <button type="button" class="tkm-silver-btn" onclick="window.tkMobOpenSheet('prestige')"><img src="/static/media/apk/ic_lobby_account_details_prestige.png" alt=""><span><?php echo $tkmTr ? 'Saygınlığa genel bakış' : 'Prestige overview'; ?></span></button>
                    <button type="button" class="tkm-silver-btn" onclick="window.tkMobOpenSheet('friends')"><img src="/static/media/apk/ic_lobby_account_details_friend_list.png" alt=""><span><?php echo $tkmTr ? 'Arkadaş listesi' : 'Friend list'; ?></span></button>
                </div>

                <div class="tkm-btn-grid <?php echo $isLobbyAdmin ? '' : 'cols-2'; ?>">
                    <button type="button" class="tkm-silver-btn" onclick="window.tkMobOpenSheet('language')"><img src="/static/media/apk/ic_lobby_account_details_notification_settings.png" alt=""><span><?php echo $tkmTr ? 'Dil / Bildirim ayarları' : 'Language settings'; ?></span></button>
                    <button type="button" class="tkm-silver-btn" onclick="window.tkMobLogout()"><img src="/static/media/apk/ic_lobby_account_details_logout.png" alt=""><span><?php echo $tkmTr ? 'Çıkış' : 'Logout'; ?></span></button>
                    <?php if ($isLobbyAdmin): ?>
                        <button type="button" class="tkm-silver-btn admin-accent" onclick="openLobbyAdminModal()"><span class="tkIcon tkIcon-settings_small_flat_white"></span><span><?php echo $tkmTr ? 'Admin Paneli' : 'Admin Panel'; ?></span></button>
                    <?php endif; ?>
                </div>

                <div class="tkm-divider"></div>

                <div class="tkm-btn-grid">
                    <button type="button" class="tkm-silver-btn" onclick="window.tkOpenPortal('blog')"><img src="/static/media/apk/ic_lobby_account_details_blog.png" alt=""><span>Blog</span></button>
                    <button type="button" class="tkm-silver-btn" onclick="window.tkOpenPortal('forum')"><img src="/static/media/apk/ic_lobby_game_world_tab_discord.png" alt=""><span>Forum</span></button>
                    <button type="button" class="tkm-silver-btn" onclick="window.tkOpenPortal('help')"><img src="/static/media/apk/ic_lobby_account_details_help_center.png" alt=""><span><?php echo $tkmTr ? 'Yardım Merkezi' : 'Help Center'; ?></span></button>
                </div>

                <div class="tkm-divider"></div>

                <div class="tkm-btn-grid">
                    <button type="button" class="tkm-silver-btn" onclick="window.tkOpenPortal('wiki')"><img src="/static/media/apk/ic_lobby_info.png" alt=""><span>Wiki</span></button>
                    <button type="button" class="tkm-silver-btn" onclick="window.tkMobOpenSheet('imprint')"><img src="/static/media/apk/ic_lobby_account_details_imprint.png" alt=""><span><?php echo $tkmTr ? 'Künye' : 'Imprint'; ?></span></button>
                    <button type="button" class="tkm-silver-btn" onclick="window.tkMobOpenSheet('terms')"><img src="/static/media/apk/ic_lobby_account_details_terms.png" alt=""><span><?php echo $tkmTr ? 'Şartlar & Koşullar' : 'Terms & Conditions'; ?></span></button>
                </div>

                <div class="tkm-btn-grid cols-2">
                    <button type="button" class="tkm-silver-btn" onclick="window.tkMobOpenSheet('privacy')"><img src="/static/media/apk/ic_lobby_account_details_terms.png" alt=""><span><?php echo $tkmTr ? 'Gizlilik Politikası' : 'Privacy Policy'; ?></span></button>
                    <button type="button" class="tkm-silver-btn" onclick="window.tkMobOpenSheet('rules')"><img src="/static/media/apk/ic_lobby_account_details_credits.png" alt=""><span><?php echo $tkmTr ? 'Kurallar' : 'Game Rules'; ?></span></button>
                </div>
            </section>

            <!-- FIXED 4-TAB BOTTOM BAR (OFFICIAL APK ASSETS) -->
            <nav class="tkm-bottom-tabs">
                <button type="button" class="tkm-tab-btn active" data-tab="worlds" onclick="window.tkMobSwitchTab('worlds')">
                    <span class="tkm-tab-icon"><img src="/static/media/apk/ic_lobby_tab_game_worlds.png" alt=""></span>
                    <span><?php echo $tkmTr ? 'Oyun dünyaları' : 'Game worlds'; ?></span>
                </button>
                <button type="button" class="tkm-tab-btn" data-tab="hof" onclick="window.tkMobSwitchTab('hof')">
                    <span class="tkm-tab-icon"><img src="/static/media/apk/ic_lobby_tab_hall_of_fame.png" alt=""></span>
                    <span><?php echo $tkmTr ? 'Şöhretler salonu' : 'Hall of fame'; ?></span>
                </button>
                <button type="button" class="tkm-tab-btn" data-tab="achievements" onclick="window.tkMobSwitchTab('achievements')">
                    <span class="tkm-tab-icon"><img src="/static/media/apk/ic_lobby_tab_achievements.png" alt=""></span>
                    <span><?php echo $tkmTr ? 'Başarılar' : 'Achievements'; ?></span>
                </button>
                <button type="button" class="tkm-tab-btn" data-tab="profile" onclick="window.tkMobSwitchTab('profile')">
                    <div class="tkm-tab-shield">
                        <img src="<?php echo htmlspecialchars($mobPortraitUrl); ?>" alt="Avatar">
                        <div class="tkm-tab-shield-stars">
                            <span class="tkIcon <?php echo $mobPrestigeStars >= 1 ? 'tkIcon-prestige_starBronze_small_illu' : 'tkIcon-prestige_starEmpty_small_illu'; ?>" style="transform:scale(0.66);margin:0 -2px;"></span><span class="tkIcon <?php echo $mobPrestigeStars >= 2 ? 'tkIcon-prestige_starBronze_small_illu' : 'tkIcon-prestige_starEmpty_small_illu'; ?>" style="transform:scale(0.66);margin:0 -2px;"></span><span class="tkIcon <?php echo $mobPrestigeStars >= 3 ? 'tkIcon-prestige_starBronze_small_illu' : 'tkIcon-prestige_starEmpty_small_illu'; ?>" style="transform:scale(0.66);margin:0 -2px;"></span>
                        </div>
                    </div>
                </button>
            </nav>

            <!-- MOBILE LOBBY SHEET MODAL -->
            <div id="tkMobileSheetBackdrop" class="tkm-sheet-backdrop" onclick="if(event.target===this)window.tkMobCloseSheet()">
                <div class="tkm-sheet-card">
                    <div class="tkm-sheet-head">
                        <span id="tkMobileSheetTitle"></span>
                        <button type="button" class="tkm-sheet-close" onclick="window.tkMobCloseSheet()">&times;</button>
                    </div>
                    <div id="tkMobileSheetBody" class="tkm-sheet-body"></div>
                </div>
            </div>
        </div>

        <!-- MOBILE PORTAL HOST MODAL (Forum / Blog / Wiki / Help) -->
        <div id="tkMobilePortalModal" onclick="if(event.target===this)window.tkMobClosePortal()">
            <div class="tkm-portal-box">
                <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 14px;background:#e6dccb;border-bottom:1px solid #c9bba4;">
                    <strong style="color:#423322;font-size:14px;"><?php echo htmlspecialchars($siteSettings['site_title'] ?? 'Travian Kingdoms'); ?></strong>
                    <button type="button" onclick="window.tkMobClosePortal()" style="width:30px;height:30px;border-radius:50%;border:1px solid #a89984;background:#fff;font-weight:800;cursor:pointer;">&times;</button>
                </div>
                <div id="tkMobilePortalHost" style="flex:1;overflow-y:auto;"></div>
            </div>
        </div>

        <script>
        (function() {
            var TKM_DATA = {
                uid: <?php echo (int)$currUid; ?>,
                username: <?php echo json_encode((string)$currUser, JSON_UNESCAPED_UNICODE); ?>,
                email: <?php echo json_encode((string)$currEmail, JSON_UNESCAPED_UNICODE); ?>,
                lang: <?php echo json_encode((string)$langCode, JSON_UNESCAPED_UNICODE); ?>,
                prestige: <?php echo (int)$mobTotalPrestige; ?>,
                logoutUrl: <?php echo json_encode($index_url . '#logout', JSON_UNESCAPED_UNICODE); ?>,
                langs: <?php echo json_encode($adminLangNames, JSON_UNESCAPED_UNICODE); ?>,
                news: <?php echo json_encode($formattedNews, JSON_UNESCAPED_UNICODE); ?>,
                calServers: <?php echo json_encode(array_map(function($s) {
                    return [
                        'name' => $s['name'] ?? '',
                        'speed' => max(1, (int)($s['speed_world'] ?? 1)),
                        'start' => !empty($s['start']) ? date('d.m.Y', (int)$s['start']) : '-',
                        'ended' => !empty($s['ended']),
                    ];
                }, $calendarServers), JSON_UNESCAPED_UNICODE); ?>,
                calEvents: <?php echo json_encode($calendarEvents, JSON_UNESCAPED_UNICODE); ?>,
                playedWorlds: <?php echo json_encode($mobPlayedWorlds, JSON_UNESCAPED_UNICODE); ?>,
                legal: {
                    imprint: <?php echo json_encode($siteSettings['imprint_html'] ?? ($tkmTr ? 'Travian Kingdoms Özel Oyun Sunucusu.' : 'Travian Kingdoms Game Server.'), JSON_UNESCAPED_UNICODE); ?>,
                    terms: <?php echo json_encode($siteSettings['terms_html'] ?? ($tkmTr ? 'Adil oyun kurallarına ve çoklu hesap kısıtlamalarına uymanız gerekmektedir.' : 'Please respect fair-play rules and multi-account policies.'), JSON_UNESCAPED_UNICODE); ?>,
                    privacy: <?php echo json_encode($siteSettings['privacy_html'] ?? ($tkmTr ? 'Hesap bilgileriniz yalnızca oyun oturumu ve güvenlik amacıyla saklanır.' : 'Account details are stored solely for authentication and gameplay.'), JSON_UNESCAPED_UNICODE); ?>,
                    rules: <?php echo json_encode($siteSettings['rules_html'] ?? ($tkmTr ? '1. Her oyuncu bir oyun dünyasında yalnızca tek bir hesaba sahip olabilir.\n2. Ortak kullanım için Lobi üzerinden Temsilci (Sitter) veya Dual özelliğini kullanın.\n3. Otomasyon / bot kullanımı yasaktır.' : '1. One account per player per game world.\n2. Use official Sitter/Dual features.\n3. Bots and scripts are prohibited.'), JSON_UNESCAPED_UNICODE); ?>
                }
            };
            var isTr = (TKM_DATA.lang === 'tr');
            var achvCatOrder = [0, 1, 2, 3, 4, 5];
            var achvCatIdx = 0;
            var achvCatNames = isTr
                ? { 0: 'Tümü', 1: 'Savaş', 2: 'Bina', 3: 'Kahraman', 4: 'Kaynaklar', 5: 'Güç' }
                : { 0: 'All', 1: 'Battle', 2: 'Building', 3: 'Hero', 4: 'Resources', 5: 'Power' };

            function escH(s) {
                return String(s == null ? '' : s)
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
            }

            function getClaimedMap() {
                try {
                    return JSON.parse(localStorage.getItem('tkm_achv_claimed_' + TKM_DATA.uid) || '{}') || {};
                } catch (e) { return {}; }
            }
            function syncAchievementClaimButtons() {
                var claimed = getClaimedMap();
                var cards = document.querySelectorAll('#tkmAchvListWrap .tkm-achv-card');
                cards.forEach(function(card) {
                    var aid = card.getAttribute('data-achid');
                    var lvl = parseInt(card.getAttribute('data-lvl') || '0', 10);
                    var btn = card.querySelector('.tkm-achv-claim');
                    var prog = card.querySelector('.tkm-achv-prog');
                    if (!btn || !prog) return;
                    if (lvl > 0 && (claimed[aid] || 0) < lvl) {
                        btn.style.display = 'block';
                        prog.style.display = 'none';
                    } else {
                        btn.style.display = 'none';
                        prog.style.display = 'block';
                    }
                });
            }
            syncAchievementClaimButtons();

            window.tkMobSwitchTab = function(tab) {
                document.querySelectorAll('#tkMobileLobbyApp .tkm-screen').forEach(function(sc) {
                    sc.classList.toggle('active', sc.id === 'tkmScreen-' + tab);
                });
                document.querySelectorAll('#tkMobileLobbyApp .tkm-tab-btn').forEach(function(b) {
                    b.classList.toggle('active', b.getAttribute('data-tab') === tab);
                });
                window.scrollTo(0, 0);
            };

            window.tkMobCycleAchvFilter = function() {
                achvCatIdx = (achvCatIdx + 1) % achvCatOrder.length;
                var cat = achvCatOrder[achvCatIdx];
                var lbl = document.getElementById('tkmAchvFilterLabel');
                if (lbl) lbl.textContent = achvCatNames[cat] || 'Tümü';
                document.querySelectorAll('#tkmAchvListWrap .tkm-achv-card').forEach(function(card) {
                    var c = parseInt(card.getAttribute('data-cat') || '0', 10);
                    card.style.display = (cat === 0 || c === cat) ? 'flex' : 'none';
                });
            };

            window.tkMobClaimAchv = function(achId, lvl, pts, btnEl) {
                if (btnEl) btnEl.disabled = true;
                fetch('/api/index.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ controller: 'achievements', action: 'collectReward', params: { achievementIdentifier: achId } })
                }).then(function(r) { return r.json(); }).catch(function() { return {}; }).finally(function() {
                    var claimed = getClaimedMap();
                    claimed[String(achId)] = lvl;
                    try { localStorage.setItem('tkm_achv_claimed_' + TKM_DATA.uid, JSON.stringify(claimed)); } catch (e) {}
                    TKM_DATA.prestige += (pts || 10);
                    var pv = document.getElementById('tkmPrestigeVal');
                    if (pv) pv.textContent = TKM_DATA.prestige;
                    syncAchievementClaimButtons();
                });
            };

            window.tkMobCloseSheet = function() {
                var bd = document.getElementById('tkMobileSheetBackdrop');
                if (bd) bd.classList.remove('open');
            };

            window.tkMobClosePortal = function() {
                var pm = document.getElementById('tkMobilePortalModal');
                if (pm) pm.style.display = 'none';
                if (window.location.hash && window.location.hash !== '#/') {
                    window.location.hash = '#/';
                }
            };

            window.tkMobLogout = function() {
                fetch('/api/index.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ controller: 'login', action: 'logout', params: {} })
                }).finally(function() {
                    window.location.href = TKM_DATA.logoutUrl;
                });
            };

            function renderFriendsSheet(bodyEl) {
                bodyEl.innerHTML = '<div style="text-align:center;padding:12px;">' + (isTr ? 'Yükleniyor...' : 'Loading...') + '</div>';
                fetch('/api/index.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ controller: 'friends', action: 'list', params: {} })
                }).then(function(r) { return r.json(); }).then(function(d) {
                    var list = (d && d.response && d.response.friends) ? d.response.friends : [];
                    var html = '<div style="display:flex;gap:6px;margin-bottom:12px;">' +
                        '<input type="text" id="tkmFriendInput" class="tkm-input" style="margin:0;flex:1;" placeholder="' + (isTr ? 'Oyuncu adı veya e-posta...' : 'Username or email...') + '">' +
                        '<button type="button" class="tkm-green-btn" style="width:auto;min-height:38px;padding:0 14px;" onclick="window.tkMobAddFriend()">+</button>' +
                        '</div><div id="tkmFriendMsg" style="font-size:12px;margin-bottom:8px;color:#3f6212;"></div>';
                    if (!list.length) {
                        html += '<div style="text-align:center;color:#6b655c;padding:14px 0;">' + (isTr ? 'Arkadaş listeniz henüz boş.' : 'Your friend list is empty.') + '</div>';
                    } else {
                        list.forEach(function(f) {
                            var dot = f.online ? '#16a34a' : '#9ca3af';
                            html += '<div style="display:flex;align-items:center;justify-content:space-between;padding:8px 10px;background:#fff;border-radius:8px;margin-bottom:6px;border:1px solid #dedad1;">' +
                                '<div style="display:flex;align-items:center;gap:8px;">' +
                                    '<span style="width:9px;height:9px;border-radius:50%;background:' + dot + ';display:inline-block;"></span>' +
                                    '<strong>' + escH(f.username) + '</strong>' +
                                    (f.status === 'pending' ? '<span style="font-size:11px;color:#b45309;">(' + (f.isIncoming ? (isTr ? 'İstek' : 'Incoming') : (isTr ? 'Bekliyor' : 'Pending')) + ')</span>' : '') +
                                '</div><div style="display:flex;gap:4px;">' +
                                (f.isIncoming ? '<button type="button" onclick="window.tkMobFriendAct(\'accept\',' + f.id + ')" style="background:#84cc16;color:#fff;border:none;border-radius:6px;padding:4px 8px;font-weight:700;">✓</button>' : '') +
                                '<button type="button" onclick="window.tkMobFriendAct(\'remove\',' + f.id + ')" style="background:#ef4444;color:#fff;border:none;border-radius:6px;padding:4px 8px;font-weight:700;">&times;</button>' +
                                '</div></div>';
                        });
                    }
                    bodyEl.innerHTML = html;
                });
            }

            window.tkMobAddFriend = function() {
                var inp = document.getElementById('tkmFriendInput');
                var msg = document.getElementById('tkmFriendMsg');
                if (!inp || !inp.value.trim()) return;
                fetch('/api/index.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ controller: 'friends', action: 'add', params: { query: inp.value.trim() } })
                }).then(function(r) { return r.json(); }).then(function(d) {
                    var res = (d && d.response) || {};
                    if (msg) msg.textContent = res.message || (isTr ? 'İşlem tamamlandı.' : 'Done.');
                    setTimeout(function() { renderFriendsSheet(document.getElementById('tkMobileSheetBody')); }, 700);
                });
            };

            window.tkMobFriendAct = function(act, id) {
                fetch('/api/index.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ controller: 'friends', action: act, params: { id: id } })
                }).then(function() {
                    renderFriendsSheet(document.getElementById('tkMobileSheetBody'));
                });
            };

            window.tkMobSaveAccount = function() {
                var uVal = (document.getElementById('tkmAccName') || {}).value || '';
                var eVal = (document.getElementById('tkmAccEmail') || {}).value || '';
                var pVal = (document.getElementById('tkmAccPass') || {}).value || '';
                var st = document.getElementById('tkmAccStatus');
                var reqs = [];
                if (uVal.trim() && uVal.trim() !== TKM_DATA.username) {
                    reqs.push(fetch('/api/index.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({ controller:'player', action:'saveName', params:{ accountName: uVal.trim() } }) }));
                }
                if (eVal.trim() && eVal.trim() !== TKM_DATA.email) {
                    reqs.push(fetch('/api/index.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({ controller:'player', action:'changeEmail', params:{ email: eVal.trim() } }) }));
                }
                if (pVal.trim().length >= 4) {
                    reqs.push(fetch('/api/index.php', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify({ controller:'player', action:'changePassword', params:{ password: pVal.trim() } }) }));
                }
                Promise.all(reqs).then(function() {
                    if (uVal.trim()) {
                        TKM_DATA.username = uVal.trim();
                        var pn = document.getElementById('tkmProfileUsername');
                        if (pn) pn.textContent = TKM_DATA.username;
                    }
                    if (eVal.trim()) TKM_DATA.email = eVal.trim();
                    if (st) st.textContent = isTr ? 'Değişiklikler kaydedildi!' : 'Changes saved!';
                });
            };

            window.tkMobOpenSheet = function(kind) {
                var bd = document.getElementById('tkMobileSheetBackdrop');
                var tt = document.getElementById('tkMobileSheetTitle');
                var body = document.getElementById('tkMobileSheetBody');
                if (!bd || !tt || !body) return;

                if (kind === 'calendar') {
                    tt.textContent = isTr ? 'Oyun Dünyası Takvimi' : 'Game World Calendar';
                    var h = '';
                    (TKM_DATA.calServers || []).forEach(function(s) {
                        h += '<div style="padding:9px 10px;background:#fff;border-radius:8px;margin-bottom:7px;border:1px solid #ddd7cc;display:flex;justify-content:space-between;align-items:center;">' +
                            '<div><strong>' + escH(s.name) + '</strong><div style="font-size:11px;color:#666;display:flex;align-items:center;gap:4px;"><span class="tkIcon tkIcon-ico_speed_black_16"></span> ' + s.speed + 'x &bull; ' + escH(s.start) + '</div></div>' +
                            '<span style="font-size:11px;font-weight:700;padding:3px 8px;border-radius:10px;background:' + (s.ended ? '#fee2e2;color:#991b1b' : '#dcfce7;color:#166534') + ';">' + (s.ended ? (isTr ? 'SONA ERDİ' : 'ENDED') : (isTr ? 'ETKİN' : 'ACTIVE')) + '</span></div>';
                    });
                    (TKM_DATA.calEvents || []).forEach(function(ev) {
                        h += '<div style="padding:9px 10px;background:#fffbeb;border-radius:8px;margin-bottom:7px;border:1px solid #fde68a;">' +
                            '<strong style="display:inline-flex;align-items:center;gap:5px;"><span class="tkIcon tkIcon-ico_time_small"></span> ' + escH(ev.title || ev.name || '') + '</strong>' +
                            (ev.description ? '<div style="font-size:12px;margin-top:3px;">' + escH(ev.description) + '</div>' : '') + '</div>';
                    });
                    body.innerHTML = h || ('<div style="text-align:center;padding:14px;">' + (isTr ? 'Planlanmış etkinlik yok.' : 'No scheduled events.') + '</div>');
                } else if (kind === 'news') {
                    tt.textContent = isTr ? 'Kingdoms Haberleri' : 'Kingdoms News';
                    var nh = '';
                    (TKM_DATA.news || []).forEach(function(n) {
                        var dt = n.dateCreated ? new Date(n.dateCreated * 1000).toLocaleDateString('tr-TR') : '';
                        nh += '<div style="padding:10px;background:#fff;border-radius:9px;margin-bottom:8px;border:1px solid #ddd7cc;">' +
                            '<div style="display:flex;justify-content:space-between;margin-bottom:4px;"><strong>' + escH(n.title) + '</strong><span style="font-size:11px;color:#777;">' + escH(dt) + '</span></div>' +
                            '<div style="font-size:12.5px;line-height:1.4;color:#444;">' + escH(n.textContent) + '</div></div>';
                    });
                    body.innerHTML = nh || ('<div style="text-align:center;padding:14px;">' + (isTr ? 'Henüz duyuru bulunmuyor.' : 'No news items yet.') + '</div>');
                } else if (kind === 'notifications') {
                    tt.textContent = isTr ? 'Bildirimler' : 'Notifications';
                    var notifs = [];
                    (TKM_DATA.playedWorlds || []).forEach(function(pw) {
                        if (pw.incoming > 0) {
                            notifs.push('<span class="tkIcon tkIcon-ico_attack_small_flat_black"></span> <strong>' + escH(pw.name) + ':</strong> ' + pw.incoming + (isTr ? ' gelen saldırı var!' : ' incoming attack(s)!'));
                        }
                    });
                    body.innerHTML = notifs.length
                        ? notifs.map(function(x) { return '<div style="padding:10px;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;margin-bottom:6px;">' + x + '</div>'; }).join('')
                        : '<div style="text-align:center;color:#666;padding:18px 0;">' + (isTr ? 'Yeni bildiriminiz bulunmuyor.' : 'No new notifications.') + '</div>';
                } else if (kind === 'friends') {
                    tt.textContent = isTr ? 'Arkadaş Listesi' : 'Friend List';
                    renderFriendsSheet(body);
                } else if (kind === 'account') {
                    tt.textContent = isTr ? 'Hesap Ayrıntıları' : 'Account Details';
                    body.innerHTML =
                        '<label style="font-weight:700;display:block;margin-bottom:4px;">' + (isTr ? 'Hesap Adı' : 'Account Name') + '</label>' +
                        '<input type="text" id="tkmAccName" class="tkm-input" value="' + escH(TKM_DATA.username) + '">' +
                        '<label style="font-weight:700;display:block;margin-bottom:4px;">E-posta</label>' +
                        '<input type="email" id="tkmAccEmail" class="tkm-input" value="' + escH(TKM_DATA.email) + '">' +
                        '<label style="font-weight:700;display:block;margin-bottom:4px;">' + (isTr ? 'Yeni Şifre (isteğe bağlı)' : 'New Password (optional)') + '</label>' +
                        '<input type="password" id="tkmAccPass" class="tkm-input" placeholder="••••••••">' +
                        '<div id="tkmAccStatus" style="color:#3f6212;font-weight:700;margin-bottom:8px;"></div>' +
                        '<button type="button" class="tkm-green-btn" onclick="window.tkMobSaveAccount()">' + (isTr ? 'Değişiklikleri kaydet' : 'Save changes') + '</button>';
                } else if (kind === 'prestige') {
                    tt.textContent = isTr ? 'Saygınlığa Genel Bakış' : 'Prestige Overview';
                    body.innerHTML =
                        '<div style="text-align:center;padding:12px;background:#fff;border-radius:10px;border:1px solid #ddd7cc;margin-bottom:10px;">' +
                            '<div style="font-size:26px;font-weight:800;color:#4a3f35;display:inline-flex;align-items:center;gap:6px;"><span class="tkIcon tkIcon-feature_prestige_small_flat_black" style="transform:scale(1.35);"></span> ' + TKM_DATA.prestige + '</div>' +
                            '<div style="font-size:12px;color:#666;">' + (isTr ? 'Toplam Hesap Saygınlığı' : 'Total Account Prestige') + '</div>' +
                        '</div>' +
                        (TKM_DATA.playedWorlds || []).map(function(pw) {
                            return '<div style="display:flex;justify-content:space-between;padding:9px 10px;background:#fff;border-radius:8px;margin-bottom:6px;border:1px solid #e5e0d5;">' +
                                '<strong>' + escH(pw.name) + ' (' + escH(pw.avatarName) + ')</strong>' +
                                '<span>' + (isTr ? 'Nüfus: ' : 'Pop: ') + pw.pop + '</span></div>';
                        }).join('');
                } else if (kind === 'language') {
                    tt.textContent = isTr ? 'Dil Ayarları' : 'Language Settings';
                    var lh = '';
                    Object.keys(TKM_DATA.langs || {}).forEach(function(code) {
                        var active = (code === TKM_DATA.lang);
                        lh += '<a href="?lang=' + encodeURIComponent(code) + '" class="tkm-silver-btn" style="margin-bottom:8px;justify-content:space-between;padding:0 14px;' + (active ? 'border:2px solid #84a91c;background:#eef7d2;' : '') + '">' +
                            '<span><span class="flag ' + (code === 'en' ? 'gb' : escH(code)) + '" style="margin-right:8px;"></span>' + escH(TKM_DATA.langs[code]) + '</span>' +
                            (active ? '<strong>✓</strong>' : '') + '</a>';
                    });
                    body.innerHTML = lh;
                } else if (TKM_DATA.legal[kind]) {
                    var legalTitles = isTr
                        ? { imprint: 'Künye', terms: 'Şartlar & Koşullar', privacy: 'Gizlilik Politikası', rules: 'Oyun Kuralları' }
                        : { imprint: 'Imprint', terms: 'Terms & Conditions', privacy: 'Privacy Policy', rules: 'Game Rules' };
                    tt.textContent = legalTitles[kind] || '';
                    body.innerHTML = '<div style="white-space:pre-line;line-height:1.5;">' + escH(TKM_DATA.legal[kind]) + '</div>';
                }
                bd.classList.add('open');
            };
        })();
        </script>
        <script src="/portal-views.js?v=<?php echo filemtime(__DIR__ . '/portal-views.js'); ?>"></script>
    </body>

</html>
