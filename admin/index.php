<?php
include_once __DIR__ . '/engine/engine.php';
require_once dirname(__DIR__) . '/cdn/lang_helper.php';
require_once dirname(__DIR__) . '/game/s1/engine/game_rules_helper.php';
tk_ensure_server_country_columns($engine->sql);
$serverFlagOpts = tk_server_flag_options();
$serverRegionOpts = [
    '' => 'Bayrağa Göre Otomatik',
    'international' => 'Uluslararası (international)',
    'turkey' => 'Türkiye (turkey)',
    'europe' => 'Avrupa (europe)',
    'america' => 'Amerika (america)',
    'russia' => 'Rusya (russia)',
    'arabia' => 'Arapça / MENA (arabia)',
    'regional' => 'Bölgesel (regional)',
];

// Optional Admin Access Control (IP Whitelist & PIN Lock - disabled by default)
$accFile = __DIR__ . '/admin_access.json';
$adminAccessCfg = file_exists($accFile) ? (json_decode(file_get_contents($accFile), true) ?: []) : [];
if (!empty($adminAccessCfg['ip_whitelist_enabled']) && !empty($adminAccessCfg['ip_whitelist'])) {
    $clientIp = $_SERVER['REMOTE_ADDR'] ?? '';
    if (!in_array($clientIp, $adminAccessCfg['ip_whitelist'], true) && $clientIp !== '127.0.0.1' && $clientIp !== '::1') {
        http_response_code(403);
        die('Access Denied: IP (' . htmlspecialchars($clientIp) . ') is not whitelisted.');
    }
}
if (!empty($adminAccessCfg['pin_enabled']) && !empty($adminAccessCfg['pin_hash']) && empty($_SESSION['admin_pin_ok'])) {
    if (isset($_POST['unlock_admin_pin']) && password_verify(trim($_POST['unlock_admin_pin']), $adminAccessCfg['pin_hash'])) {
        $_SESSION['admin_pin_ok'] = true;
    } else {
        echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>Admin Giriş</title><link href="http://cdn.localtest.me/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet"></head><body class="bg-dark text-light d-flex align-items-center justify-content-center" style="min-height:100vh"><form method="POST" class="p-4 border border-warning rounded bg-black" style="width:320px"><h5 class="text-warning mb-3">Admin Paneli Kilidi</h5><input type="password" name="unlock_admin_pin" class="form-control mb-3" placeholder="Admin PIN / Şifre" required autofocus><button class="btn btn-warning w-100 fw-bold">Giriş Yap</button></form></body></html>';
        exit;
    }
}

$sid = isset($_GET['sid']) ? (int)$_GET['sid'] : 1;
$s = $engine->database->getServer($sid);
$servers = $engine->database->listServer();
if (!$s && !empty($servers)) {
    $s = $servers[0];
    $sid = (int)$s['sid'];
}
$engine->server = (object) $s;
$prefix = $engine->server->prefix;

// Multi-language detection synced with Game & Lobby
$langConfigFile = dirname(__DIR__) . '/languages.json';
$langConfig = file_exists($langConfigFile) ? (json_decode(file_get_contents($langConfigFile), true) ?: []) : [];
$availableLangs = $langConfig['languages'] ?? [
    'tr' => ['name' => 'Türkçe', 'enabled' => true],
    'en' => ['name' => 'English', 'enabled' => true],
    'de' => ['name' => 'Deutsch', 'enabled' => true],
    'th' => ['name' => 'ภาษาไทย', 'enabled' => true]
];
$adminLang = $langConfig['default_language'] ?? 'tr';
if (!empty($_GET['lang']) && isset($availableLangs[$_GET['lang']]) && !empty($availableLangs[$_GET['lang']]['enabled'])) {
    $adminLang = $_GET['lang'];
    tk_set_lang_cookies($adminLang, $prefix);
} elseif (!empty($_COOKIE[$prefix . 'lang']) && isset($availableLangs[$_COOKIE[$prefix . 'lang']]) && !empty($availableLangs[$_COOKIE[$prefix . 'lang']]['enabled'])) {
    $adminLang = $_COOKIE[$prefix . 'lang'];
} elseif (!empty($_COOKIE['language']) && isset($availableLangs[$_COOKIE['language']]) && !empty($availableLangs[$_COOKIE['language']]['enabled'])) {
    $adminLang = $_COOKIE['language'];
} elseif (!empty($_COOKIE['lobby_lang']) && isset($availableLangs[$_COOKIE['lobby_lang']]) && !empty($availableLangs[$_COOKIE['lobby_lang']]['enabled'])) {
    $adminLang = $_COOKIE['lobby_lang'];
} elseif (!empty($_COOKIE['lang']) && isset($availableLangs[$_COOKIE['lang']]) && !empty($availableLangs[$_COOKIE['lang']]['enabled'])) {
    $adminLang = $_COOKIE['lang'];
}
require_once __DIR__ . '/i18n.php';
$adminDict = $ADMIN_I18N[$adminLang] ?? [];
$adminSiteCfgFile = dirname(__DIR__) . '/site_settings.json';
$adminSiteCfg = file_exists($adminSiteCfgFile) ? (json_decode(file_get_contents($adminSiteCfgFile), true) ?: []) : [];
$adminSiteTitle = trim((string)($adminSiteCfg['site_title'] ?? 'Travian Kingdoms')) ?: 'Travian Kingdoms';

// Live Ticket & Chat Report Notification Counts
$openTicketCount = 0;
$latestTicketId = 0;
$openReportCount = 0;
$latestReportId = 0;
try {
    $tkStat = query("SELECT COUNT(*) AS cnt, COALESCE(MAX(id),0) AS max_id FROM `global_help_tickets` WHERE `status`='open'")->fetch(PDO::FETCH_ASSOC);
    if ($tkStat) { $openTicketCount = (int)$tkStat['cnt']; $latestTicketId = (int)$tkStat['max_id']; }
} catch (Throwable $e) {}
try {
    $rpStat = query("SELECT COUNT(*) AS cnt, COALESCE(MAX(id),0) AS max_id FROM `global_chat_reports` WHERE `status`='open'")->fetch(PDO::FETCH_ASSOC);
    if ($rpStat) { $openReportCount = (int)$rpStat['cnt']; $latestReportId = (int)$rpStat['max_id']; }
} catch (Throwable $e) {}
if (isset($_GET['ajax_notif'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'open_tickets' => $openTicketCount,
        'latest_ticket_id' => $latestTicketId,
        'open_reports' => $openReportCount,
        'latest_report_id' => $latestReportId
    ]);
    exit;
}

$tab = isset($_GET['tab']) ? $_GET['tab'] : 'dashboard';
$flash = $_SESSION['flash_msg'] ?? null;
unset($_SESSION['flash_msg']);

// Common queries
$totalPlayers = query("SELECT COUNT(*) FROM `{$prefix}user`")->fetchColumn();
$totalVillages = query("SELECT COUNT(*) FROM `{$prefix}village`")->fetchColumn();
$onlinePlayers = query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `online`=1 OR `lastLogin` > ?", [time() - 900])->fetchColumn();
$recentPlayers = query("SELECT * FROM `{$prefix}user` ORDER BY `lastLogin` DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);

// For player tab
if (!function_exists('adminFmtDuration')) {
    function adminFmtDuration($sec) {
        $sec = max(0, (int)$sec);
        $d = intdiv($sec, 86400);
        $h = intdiv($sec % 86400, 3600);
        $m = intdiv($sec % 3600, 60);
        if ($d > 0) return "{$d}g {$h}s";
        if ($h > 0) return "{$h}s {$m}dk";
        return max(1, $m) . "dk";
    }
}
$nowAdminTs = time();
$protectedPlayersCount = (int)query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `uid` > 4 AND CAST(`protection` AS UNSIGNED) > ?", [$nowAdminTs])->fetchColumn();
$vacationPlayersCount = (int)query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `uid` > 4 AND `vacationState` = 1 AND (`vacationStateEnd` = 0 OR `vacationStateEnd` > ?)", [$nowAdminTs])->fetchColumn();
$bannedPlayersCount = (int)query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `uid` > 4 AND `locked` = 1")->fetchColumn();

$search = trim($_GET['search'] ?? '');
$pfilter = trim($_GET['pfilter'] ?? 'all');
$playerWhere = ["1=1"];
$playerParams = [];
if (!empty($search)) {
    $playerWhere[] = "(`username` LIKE ? OR `email` LIKE ? OR `uid`=?)";
    $playerParams[] = "%{$search}%";
    $playerParams[] = "%{$search}%";
    $playerParams[] = $search;
}
switch ($pfilter) {
    case 'protected':
        $playerWhere[] = "`uid` > 4 AND CAST(`protection` AS UNSIGNED) > ?";
        $playerParams[] = $nowAdminTs;
        break;
    case 'unprotected':
        $playerWhere[] = "`uid` > 4 AND CAST(`protection` AS UNSIGNED) <= ?";
        $playerParams[] = $nowAdminTs;
        break;
    case 'vacation':
        $playerWhere[] = "`uid` > 4 AND `vacationState` = 1 AND (`vacationStateEnd` = 0 OR `vacationStateEnd` > ?)";
        $playerParams[] = $nowAdminTs;
        break;
    case 'banned':
        $playerWhere[] = "`locked` = 1";
        break;
    case 'real':
        $playerWhere[] = "`uid` > 4 AND COALESCE(`is_bot`, 0) = 0";
        break;
    case 'bots':
        $playerWhere[] = "COALESCE(`is_bot`, 0) = 1";
        break;
}
$playersList = query("SELECT u.*, (SELECT COUNT(*) FROM `{$prefix}village` v WHERE v.owner=u.uid) AS village_count FROM `{$prefix}user` u WHERE " . implode(' AND ', $playerWhere) . " ORDER BY u.`uid` ASC LIMIT 100", $playerParams)->fetchAll(PDO::FETCH_ASSOC);

// For village-specific tabs
$selectedWid = isset($_GET['wid']) ? (int)$_GET['wid'] : 0;
$villagesList = query("SELECT v.*, u.username FROM `{$prefix}village` v LEFT JOIN `{$prefix}user` u ON v.owner=u.uid ORDER BY v.wid ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
if ($selectedWid == 0 && !empty($villagesList)) {
    $selectedWid = (int)$villagesList[0]['wid'];
}
$selectedVillage = null;
$selectedFields = [];
$selectedTroops = null;
if ($selectedWid > 0) {
    $selectedVillage = query("SELECT v.*, u.username, u.tribe FROM `{$prefix}village` v LEFT JOIN `{$prefix}user` u ON v.owner=u.uid WHERE v.wid=?", [$selectedWid])->fetch(PDO::FETCH_ASSOC);
    $selectedFields = query("SELECT * FROM `{$prefix}field` WHERE `wid`=? ORDER BY `location` ASC", [$selectedWid])->fetchAll(PDO::FETCH_ASSOC);
    $selectedTroops = query("SELECT * FROM `{$prefix}units` WHERE `wid`=?", [$selectedWid])->fetch(PDO::FETCH_ASSOC);
}

// Announcements
$announcements = query("SELECT * FROM `global_announcements` ORDER BY `id` DESC")->fetchAll(PDO::FETCH_ASSOC);

$buildingNames = [
    0 => 'Boş Alan', 1 => 'Oduncu', 2 => 'Tuğla Ocağı', 3 => 'Demir Madeni', 4 => 'Tarla',
    5 => 'Hızarhane', 6 => 'Tuğla Fabrikası', 7 => 'Demir Dökümhanesi', 8 => 'Değirmen', 9 => 'Ekmek Fırını',
    10 => 'Depo', 11 => 'Tahıl Ambarı', 13 => 'Demirci', 14 => 'Turnuva Yeri', 15 => 'Merkez Binası',
    16 => 'Askeri Üs', 17 => 'Pazar Yeri', 18 => 'Elçilik', 19 => 'Kışla', 20 => 'Ahır',
    21 => 'Tamirhane', 22 => 'Akademi', 23 => 'Sığınak', 24 => 'Belediye Binası', 25 => 'Saray',
    26 => 'Köşk', 27 => 'Hazine', 28 => 'Ticaret Ofisi', 29 => 'Büyük Kışla', 30 => 'Büyük Ahır',
    31 => 'Şehir Duvarı', 32 => 'Toprak Siper', 33 => 'Çit', 34 => 'Taşçı', 35 => 'Bira Fabrikası',
    36 => 'Tuzakçı', 38 => 'Büyük Depo', 39 => 'Büyük Tahıl Ambarı', 40 => 'Dünya Harikası',
    41 => 'Yalak', 42 => 'Su Kemeri', 45 => 'Gizli Hazine'
];
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($adminLang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($adminSiteTitle) ?> - Yönetim Paneli</title>
    <!-- Bootstrap 5 CSS -->
    <link href="http://cdn.localtest.me/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 -->
    <link href="http://cdn.localtest.me/vendor/fontawesome65/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --lobby-bg-green: #638932;
            --lobby-panel: #f7f5f2;
            --lobby-panel-alt: #ebe7e0;
            --lobby-ink: #463f39;
            --lobby-ink-muted: #766a5c;
            --lobby-border: #b8b2a9;
            --lobby-border-dark: #9a9389;
            --lobby-green: #a5c400;
            --lobby-green-dark: #799000;
            --lobby-gold: #d99b1e;
        }
        body {
            background-color: var(--lobby-bg-green);
            background-image: url('http://lobby.localtest.me/static/media/top_image_background_1366_1.be2896df.jpg');
            background-repeat: no-repeat;
            background-position: center top;
            background-size: cover;
            background-attachment: fixed;
            color: var(--lobby-ink);
            font-family: 'Roboto', 'Segoe UI', system-ui, -apple-system, sans-serif;
            font-size: 13px;
            min-height: 100vh;
        }
        .tk-navbar {
            background: linear-gradient(180deg, #ffffff 0%, #ebe8e3 70%, #d8d3cb 100%) !important;
            border-bottom: 1px solid var(--lobby-border) !important;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.18);
            min-height: 62px;
        }
        .navbar-brand {
            font-weight: 800;
            color: var(--lobby-ink) !important;
            text-shadow: 0 1px 0 #fff;
            letter-spacing: 0.2px;
        }
        .tk-navbar .small {
            color: var(--lobby-ink-muted) !important;
            font-weight: 600;
        }
        .tk-navbar .form-select {
            background-color: #fff !important;
            color: var(--lobby-ink) !important;
            border: 1px solid var(--lobby-border-dark) !important;
            font-weight: 600;
        }
        .sidebar {
            background: hsla(40, 14%, 95%, 0.90);
            backdrop-filter: blur(4px);
            border-right: 1px solid #ffffff;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.12);
            min-height: calc(100vh - 62px);
            padding: 10px 8px !important;
        }
        .sidebar-cat {
            color: var(--lobby-ink-muted);
            font-size: 10.5px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.7px;
            padding: 10px 8px 4px;
            border-top: 1px solid #dad5cd;
            margin-top: 6px;
        }
        .sidebar-cat:first-child {
            border-top: none;
            margin-top: 0;
        }
        .sidebar .nav-link {
            color: var(--lobby-ink);
            padding: 5px 10px;
            margin: 3px 0;
            font-size: 12.5px;
            font-weight: 700;
            border: 1px solid var(--lobby-border-dark);
            border-radius: 2px;
            background-image: linear-gradient(180deg, #ffffff 0%, #e8e5e1 50%, #c8c2b9 100%);
            box-shadow: inset 0 0 0 1px #ffffff, 0 0 0 2px rgba(255, 255, 255, 0.55);
            text-shadow: 0 1px 0 #ffffff;
            transition: all 0.15s ease;
            display: flex;
            align-items: center;
        }
        .sidebar .nav-link:hover:not(.active) {
            background: hsla(0, 0%, 100%, 0.85) none;
            color: var(--lobby-ink);
        }
        .sidebar .nav-link.active {
            color: #ffffff !important;
            background: linear-gradient(180deg, #b0cf00 0%, #8ea900 100%) !important;
            border-color: var(--lobby-green-dark) !important;
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.35), 0 0 0 2px rgba(255, 255, 255, 0.55);
            text-shadow: 0 1px 1px rgba(0,0,0,0.25);
        }
        .sidebar .nav-link i {
            width: 20px;
            color: #5c4126;
            text-align: center;
            margin-right: 6px;
            font-size: 13px;
        }
        .sidebar .nav-link:hover:not(.active) i {
            color: #7b9e28;
        }
        .sidebar .nav-link.active i {
            color: #ffffff !important;
        }
        .card {
            background: #ffffff;
            border: 1px solid var(--lobby-border);
            border-radius: 3px;
            color: var(--lobby-ink);
            box-shadow: 0 0 0 5px rgba(255, 255, 255, 0.35), 0 4px 14px rgba(0, 0, 0, 0.20);
            margin-bottom: 18px;
        }
        .card-header {
            background: linear-gradient(180deg, #ffffff 0%, #ebe7e0 100%) !important;
            border-bottom: 1px solid var(--lobby-border) !important;
            border-left: 4px solid var(--lobby-green) !important;
            font-weight: 800;
            color: var(--lobby-ink) !important;
            text-shadow: 0 1px 0 #ffffff;
            padding: 10px 14px;
        }
        .card-header .text-secondary, .card-header small {
            color: var(--lobby-ink-muted) !important;
        }
        .stat-card {
            padding: 16px 18px;
            border-radius: 3px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border: 1px solid var(--lobby-border);
            box-shadow: 0 0 0 4px rgba(255, 255, 255, 0.35), 0 4px 12px rgba(0,0,0,0.18);
            color: #ffffff;
        }
        .stat-card .text-secondary {
            color: rgba(255,255,255,0.88) !important;
        }
        .stat-icon {
            font-size: 32px;
            opacity: 0.92;
        }
        .table, .table-dark {
            color: var(--lobby-ink);
            border-color: #e2ddd5;
            --bs-table-bg: #ffffff;
            --bs-table-striped-bg: #f7f5f2;
            --bs-table-color: #463f39;
            --bs-table-border-color: #e2ddd5;
            --bs-table-hover-color: #2d2723;
            --bs-table-hover-bg: #eef4d6;
        }
        .table thead th, .table-dark thead th {
            background: linear-gradient(180deg, #f5f2ed 0%, #e4dfd7 100%) !important;
            color: var(--lobby-ink) !important;
            border-bottom: 2px solid var(--lobby-border-dark) !important;
            border-color: #d6d0c6 !important;
            font-weight: 800;
            text-shadow: 0 1px 0 #fff;
        }
        .form-control, .form-select {
            background-color: #ffffff;
            border: 1px solid var(--lobby-border-dark);
            color: var(--lobby-ink);
            border-radius: 2px;
        }
        .form-control::placeholder {
            color: #9a9389;
        }
        .form-control:focus, .form-select:focus {
            background-color: #ffffff;
            border-color: var(--lobby-green-dark);
            color: var(--lobby-ink);
            box-shadow: 0 0 0 0.2rem rgba(165, 196, 0, 0.25);
        }
        .text-secondary {
            color: var(--lobby-ink-muted) !important;
        }
        .text-warning {
            color: #a86c00 !important;
        }
        .card-header .text-warning, .modal-title.text-warning, .tk-navbar .text-warning {
            color: #996200 !important;
        }
        .border-secondary {
            border-color: var(--lobby-border) !important;
        }
        .btn-gold, .btn-warning {
            background: linear-gradient(180deg, #ffd15c 0%, #d99b1e 100%) !important;
            border: 1px solid #9c6808 !important;
            color: #3b2817 !important;
            font-weight: 700;
            text-shadow: 0 1px 0 rgba(255,255,255,0.45);
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.45), 0 1px 3px rgba(0,0,0,0.16);
        }
        .btn-gold:hover, .btn-warning:hover {
            filter: brightness(1.06);
            color: #2b1c0e !important;
        }
        .btn-success, .btn-primary {
            background: linear-gradient(180deg, #b0cf00 0%, #7d9600 100%) !important;
            border: 1px solid #5e7000 !important;
            color: #ffffff !important;
            font-weight: 700;
            text-shadow: 0 1px 1px rgba(0,0,0,0.3);
            box-shadow: inset 0 1px 0 rgba(255,255,255,0.35), 0 1px 3px rgba(0,0,0,0.16);
        }
        .btn-secondary, .btn-light, .btn-outline-secondary {
            background: linear-gradient(180deg, #ffffff 0%, #e8e5e1 50%, #c8c2b9 100%) !important;
            border: 1px solid var(--lobby-border-dark) !important;
            color: var(--lobby-ink) !important;
            font-weight: 700;
            text-shadow: 0 1px 0 #ffffff;
        }
        .btn-danger {
            background: linear-gradient(180deg, #c93b32 0%, #961e17 100%) !important;
            border: 1px solid #6b110c !important;
            color: #ffffff !important;
            font-weight: 700;
            text-shadow: 0 1px 1px rgba(0,0,0,0.35);
        }
        .btn-outline-light {
            background: linear-gradient(180deg, #ffffff 0%, #e8e5e1 50%, #c8c2b9 100%) !important;
            color: var(--lobby-ink) !important;
            border: 1px solid var(--lobby-border-dark) !important;
            font-weight: 700;
        }
        .btn-outline-light:hover {
            background: #ffffff !important;
            color: #000000 !important;
        }
        .modal-content.bg-dark {
            background: #faf8f5 !important;
            border: 2px solid var(--lobby-border) !important;
            color: var(--lobby-ink) !important;
            box-shadow: 0 8px 28px rgba(0,0,0,0.35);
        }
        .modal-content.bg-dark .modal-header {
            background: linear-gradient(180deg, #ffffff 0%, #ebe7e0 100%);
            border-bottom: 1px solid var(--lobby-border);
        }
        .modal-content.bg-dark .form-control, .modal-content.bg-dark .form-select {
            background-color: #ffffff;
            border-color: var(--lobby-border-dark);
            color: var(--lobby-ink);
        }
        .badge-status {
            font-size: 12px;
            padding: 5px 11px;
            border-radius: 3px;
            font-weight: 700;
        }
        @media (max-width: 767px) {
            .tk-navbar .ms-auto { flex-wrap: wrap; gap: 8px !important; margin-top: 6px; }
            .sidebar { min-height: auto !important; border-right: none; border-bottom: 2px solid var(--lobby-border); }
            .card-body { overflow-x: auto; -webkit-overflow-scrolling: touch; }
            .table { min-width: 540px; }
        }
    </style>
</head>
<body>

<!-- Top Navigation -->
<nav class="navbar navbar-expand-lg navbar-light tk-navbar sticky-top px-3">
    <a class="navbar-brand d-flex align-items-center gap-2" href="index.php?sid=<?= $sid ?>">
        <img src="http://cdn.localtest.me/0.66/layout/images/illustration/chat/logoTK.png" alt="TK" style="height:34px;width:auto;" onerror="this.style.display='none'">
        <span><?= htmlspecialchars($adminSiteTitle) ?> - Yönetim Paneli</span>
    </a>
    <div class="d-flex align-items-center ms-auto gap-3">
        <!-- Live Notifications (Tickets & Chat Reports) -->
        <div class="d-flex align-items-center gap-2">
            <a href="index.php?sid=<?= $sid ?>&tab=community&sub=help" class="btn btn-sm btn-secondary position-relative" title="Açık Destek Talepleri">
                <i class="fa-solid fa-headset"></i>
                <span id="navTicketBadge" class="badge bg-danger ms-1 <?= $openTicketCount > 0 ? '' : 'd-none' ?>"><?= $openTicketCount ?></span>
            </a>
            <a href="index.php?sid=<?= $sid ?>&tab=community&sub=reports" class="btn btn-sm btn-secondary position-relative" title="Açık Sohbet Bildirimleri">
                <i class="fa-solid fa-flag"></i>
                <span id="navReportBadge" class="badge bg-danger ms-1 <?= $openReportCount > 0 ? '' : 'd-none' ?>"><?= $openReportCount ?></span>
            </a>
        </div>
        <!-- Language Switcher -->
        <div class="d-flex align-items-center gap-2">
            <span class="small">Dil:</span>
            <select class="form-select form-select-sm" style="width: 120px;" onchange="(function(v){var s=location.search.replace(/([?&])lang=[^&]*/,'$1').replace(/&&+/,'&').replace(/[?&]$/,'');location.href=location.pathname+(s?(s+'&'):'?')+'lang='+encodeURIComponent(v)+location.hash;})(this.value);">
                <?php foreach ($availableLangs as $lCode => $lInfo): if (empty($lInfo['enabled'])) continue; ?>
                    <option value="<?= htmlspecialchars($lCode) ?>" <?= $lCode === $adminLang ? 'selected' : '' ?>>
                        <?= htmlspecialchars($lInfo['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <!-- Server Switcher -->
        <div class="d-flex align-items-center gap-2">
            <span class="small">Sunucu:</span>
            <select class="form-select form-select-sm" style="width: 190px;" onchange="location.href='index.php?sid=' + this.value;">
                <?php foreach ($servers as $srv): ?>
                    <option value="<?= $srv['sid'] ?>" <?= $srv['sid'] == $sid ? 'selected' : '' ?>>
                        <?= htmlspecialchars($srv['name']) ?> (<?= htmlspecialchars($srv['tag']) ?>)
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <a href="<?= htmlspecialchars(!empty($s['folder']) ? $s['folder'] : 'http://ks1.localtest.me/') ?>" target="_blank" class="btn btn-gold btn-sm">
            <i class="fa-solid fa-gamepad me-1"></i> Oyuna Git
        </a>
        <a href="http://lobby.localtest.me/" target="_blank" class="btn btn-outline-light btn-sm">
            <i class="fa-solid fa-door-open me-1"></i> Lobiye Git
        </a>
    </div>
</nav>

<div class="container-fluid">
    <div class="row">
        <!-- Sidebar Menu -->
        <div class="col-md-2 p-0 sidebar">
            <ul class="nav flex-column py-2">
                <li class="sidebar-cat"><i class="fa-solid fa-compass me-1"></i> Genel &amp; Sunucu</li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'dashboard' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=dashboard">
                        <i class="fa-solid fa-gauge"></i> Genel Bakış
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'servers' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=servers">
                        <i class="fa-solid fa-server"></i> Sunucu Yönetimi
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'settings' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=settings">
                        <i class="fa-solid fa-sliders"></i> Oyun &amp; Hız Ayarları
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'game_rules' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=game_rules">
                        <i class="fa-solid fa-wand-magic-sparkles"></i> Kurallar, Tier, Kart &amp; Prestij
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'seasons_events' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=seasons_events">
                        <i class="fa-solid fa-snowflake"></i> Sezon &amp; Canlı Etkinlikler
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'system' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=system">
                        <i class="fa-solid fa-gears"></i> Sistem, Servis &amp; Yedek
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'security' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=security">
                        <i class="fa-solid fa-shield-halved"></i> Güvenlik, Rapor &amp; Loglar
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'analytics' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=analytics">
                        <i class="fa-solid fa-chart-line"></i> İstatistik &amp; Anomali Radarı
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'admin_security' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=admin_security">
                        <i class="fa-solid fa-user-lock"></i> Zamanlayıcı, Roller &amp; Kilit
                    </a>
                </li>

                <li class="sidebar-cat"><i class="fa-solid fa-users-gear me-1"></i> Oyuncu &amp; Botlar</li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'players' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=players">
                        <i class="fa-solid fa-users"></i> Oyuncu Yönetimi
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'hero_items' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=hero_items">
                        <i class="fa-solid fa-user-astronaut"></i> Kahraman &amp; Eşya Editörü
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'bots' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=bots">
                        <i class="fa-solid fa-robot"></i> Bot AI &amp; NPC
                    </a>
                </li>

                <li class="sidebar-cat"><i class="fa-solid fa-fort-awesome me-1"></i> Köy &amp; Ordu</li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'villages' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=villages&wid=<?= $selectedWid ?>">
                        <i class="fa-solid fa-city"></i> Köy &amp; Vaha Yönetimi
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'resources' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=resources&wid=<?= $selectedWid ?>">
                        <i class="fa-solid fa-wheat-awn"></i> Kaynaklar &amp; Paketler
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'buildings' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=buildings&wid=<?= $selectedWid ?>">
                        <i class="fa-solid fa-landmark"></i> Bina Yönetimi
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'troops' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=troops&wid=<?= $selectedWid ?>">
                        <i class="fa-solid fa-shield-halved"></i> Askeri Birlikler
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'teleport' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=teleport&wid=<?= $selectedWid ?>">
                        <i class="fa-solid fa-location-crosshairs"></i> Köy Taşıma (Işınla)
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'movements' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=movements">
                        <i class="fa-solid fa-person-running"></i> Asker Hareketleri
                    </a>
                </li>

                <li class="sidebar-cat"><i class="fa-solid fa-coins me-1"></i> Dünya &amp; Ekonomi</li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'ww' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=ww">
                        <i class="fa-solid fa-monument"></i> Dünya Harikası (WW)
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'kingdoms' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=kingdoms">
                        <i class="fa-solid fa-crown"></i> Krallıklar
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'auctions' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=auctions">
                        <i class="fa-solid fa-gavel"></i> Müzayedeler
                    </a>
                </li>
                <li class="nav-item">
                    <?php
                    $pendingBtSide = 0;
                    try {
                        $pendingBtSide = (int)query("SELECT COUNT(*) FROM `global_bank_transfers` WHERE `status`='pending'")->fetchColumn();
                    } catch (Throwable $e) {}
                    ?>
                    <a class="nav-link <?= $tab === 'shop' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=shop">
                        <i class="fa-solid fa-store"></i> Altın Mağazası<?php if ($pendingBtSide > 0): ?> <span class="badge bg-danger ms-1"><?= $pendingBtSide ?></span><?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'economy' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=economy">
                        <i class="fa-solid fa-scale-balanced"></i> Pazar, Top 10 &amp; Log
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'map_tools' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=map_tools">
                        <i class="fa-solid fa-map-location-dot"></i> Harita &amp; Barış Takvimi
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'robbers_oases' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=robbers_oases">
                        <i class="fa-solid fa-skull-crossbones"></i> Haydutlar &amp; Vaha Canlandırma
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'battle_reports' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=battle_reports">
                        <i class="fa-solid fa-file-shield"></i> Savaş Raporları &amp; Telafi
                    </a>
                </li>

                <li class="sidebar-cat"><i class="fa-solid fa-newspaper me-1"></i> Portal &amp; Topluluk</li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'portal' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=portal">
                        <i class="fa-solid fa-newspaper"></i> Portal, Haberler &amp; Takvim
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'announcements' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=announcements">
                        <i class="fa-solid fa-bullhorn"></i> Duyurular
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'community' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=community">
                        <i class="fa-solid fa-comments"></i> Topluluk &amp; Destek
                        <?php if ($openTicketCount + $openReportCount > 0): ?>
                            <span id="sideCommBadge" class="badge bg-danger ms-auto"><?= $openTicketCount + $openReportCount ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'chat_monitor' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=chat_monitor">
                        <i class="fa-solid fa-eye"></i> Canlı Sohbet İzleyici
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= $tab === 'languages' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=languages">
                        <i class="fa-solid fa-language"></i> Dil Yönetimi
                    </a>
                </li>

                <li class="sidebar-cat text-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i> Tehlikeli Bölge</li>
                <li class="nav-item">
                    <a class="nav-link text-danger <?= $tab === 'reset' ? 'active' : '' ?>" href="index.php?sid=<?= $sid ?>&tab=reset">
                        <i class="fa-solid fa-trash-can"></i> Oyunu Sıfırla
                    </a>
                </li>
            </ul>
        </div>

        <!-- Main Content Area -->
        <div class="col-md-10 p-4">
            <?php if ($flash): ?>
                <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show" role="alert">
                    <?= $flash['text'] ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <!-- TAB: DASHBOARD -->
            <?php if ($tab === 'dashboard'): ?>
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h3 class="fw-bold mb-1"><i class="fa-solid fa-gauge text-warning me-2"></i><?= htmlspecialchars($s['name']) ?> - Genel Durum</h3>
                        <p class="text-secondary mb-0">Sunucu Özeti, Canlı İstatistikler ve Hızlı Kontroller</p>
                    </div>
                    <div class="d-flex gap-2">
                        <form method="POST" action="actions.php" class="d-inline">
                            <input type="hidden" name="sid" value="<?= $sid ?>">
                            <input type="hidden" name="action" value="toggle_maintenance">
                            <button type="submit" class="btn <?= $s['maintenance'] ? 'btn-danger' : 'btn-success' ?> btn-sm">
                                <i class="fa-solid fa-screwdriver-wrench me-1"></i> Bakım: <?= $s['maintenance'] ? 'AÇIK' : 'KAPALI' ?>
                            </button>
                        </form>
                        <form method="POST" action="actions.php" class="d-inline">
                            <input type="hidden" name="sid" value="<?= $sid ?>">
                            <input type="hidden" name="action" value="toggle_peace">
                            <button type="submit" class="btn <?= $s['peace'] ? 'btn-info' : 'btn-secondary' ?> btn-sm">
                                <i class="fa-solid fa-dove me-1"></i> Barış: <?= $s['peace'] ? 'AÇIK' : 'KAPALI' ?>
                            </button>
                        </form>
                        <form method="POST" action="actions.php" class="d-inline">
                            <input type="hidden" name="sid" value="<?= $sid ?>">
                            <input type="hidden" name="action" value="toggle_signup">
                            <button type="submit" class="btn <?= ($s['allow_signup'] ?? 1) ? 'btn-primary' : 'btn-warning' ?> btn-sm">
                                <i class="fa-solid fa-user-plus me-1"></i> Kayıt: <?= ($s['allow_signup'] ?? 1) ? 'AÇIK' : 'KAPALI' ?>
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Stats Cards -->
                <div class="row g-3 mb-4">
                    <div class="col-md-3">
                        <div class="stat-card" style="background: linear-gradient(135deg, #1e3a8a, #0f172a);">
                            <div>
                                <div class="text-secondary text-uppercase small fw-bold">Toplam Oyuncu</div>
                                <h2 class="fw-bold mb-0 text-white"><?= $totalPlayers ?></h2>
                                <small class="text-info"><?= $onlinePlayers ?> çevrimiçi / aktif</small>
                            </div>
                            <i class="fa-solid fa-users stat-icon text-info"></i>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card" style="background: linear-gradient(135deg, #065f46, #064e3b);">
                            <div>
                                <div class="text-secondary text-uppercase small fw-bold">Toplam Köy</div>
                                <h2 class="fw-bold mb-0 text-white"><?= $totalVillages ?></h2>
                                <small class="text-success">Haritada aktif</small>
                            </div>
                            <i class="fa-solid fa-map-location-dot stat-icon text-success"></i>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card" style="background: linear-gradient(135deg, #854d0e, #713f12);">
                            <div>
                                <div class="text-secondary text-uppercase small fw-bold">Dünya Hızı</div>
                                <h2 class="fw-bold mb-0 text-warning"><?= $s['speed_world'] ?>x</h2>
                                <small class="text-warning">Üretim & İnşaat Çarpanı</small>
                            </div>
                            <i class="fa-solid fa-bolt stat-icon text-warning"></i>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card" style="background: linear-gradient(135deg, #991b1b, #7f1d1d);">
                            <div>
                                <div class="text-secondary text-uppercase small fw-bold">Asker Hızı</div>
                                <h2 class="fw-bold mb-0 text-danger"><?= $s['speed_unit'] ?>x</h2>
                                <small class="text-danger">Birlik Yürüyüş Hızı</small>
                            </div>
                            <i class="fa-solid fa-person-running stat-icon text-danger"></i>
                        </div>
                    </div>
                </div>

                <!-- Recent Players -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="fa-solid fa-clock-rotate-left me-2"></i>Son Giriş Yapan Oyuncular</span>
                        <a href="index.php?sid=<?= $sid ?>&tab=players" class="btn btn-sm btn-outline-warning">Tüm Oyuncuları Gör</a>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>UID</th>
                                        <th>Kullanıcı Adı</th>
                                        <th>E-posta</th>
                                        <th>Irk</th>
                                        <th>Altın</th>
                                        <th>Gümüş</th>
                                        <th>Plus</th>
                                        <th>Son Giriş</th>
                                        <th>İşlem</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recentPlayers)): ?>
                                        <tr><td colspan="9" class="text-center py-4 text-secondary">Henüz kayıtlı oyuncu yok.</td></tr>
                                    <?php else: foreach ($recentPlayers as $p): ?>
                                        <tr>
                                            <td><b>#<?= $p['uid'] ?></b></td>
                                            <td>
                                                <i class="fa-solid fa-user me-1 text-secondary"></i>
                                                <b><?= htmlspecialchars($p['username']) ?></b>
                                                <?php if (!empty($p['locked'])): ?>
                                                    <span class="badge bg-danger ms-1">BANLI</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($p['email']) ?></td>
                                            <td>
                                                <?php 
                                                    $tribes = [1 => 'Romalı', 2 => 'Cermen', 3 => 'Galya'];
                                                    $tribeDirs = [1 => 'roman', 2 => 'teuton', 3 => 'gaul'];
                                                    $tId = (int)($p['tribe'] ?? 0);
                                                    $tDir = $tribeDirs[$tId] ?? '';
                                                ?>
                                                <div class="d-flex align-items-center gap-2">
                                                    <?php if ($tDir): ?>
                                                        <img src="http://cdn.localtest.me/0.120.30/layout/images/unit/full/<?= $tDir ?>/<?= $tDir ?>_u1.png" alt="" style="width:26px;height:26px;object-fit:contain;background:#f7f5f2;border:1px solid #b8b2a9;border-radius:3px;padding:1px;">
                                                    <?php endif; ?>
                                                    <span><?= $tribes[$tId] ?? 'Bilinmiyor' ?></span>
                                                </div>
                                            </td>
                                            <td class="text-warning fw-bold">
                                                <div class="d-flex align-items-center gap-1">
                                                    <img src="http://cdn.localtest.me/0.120.30/layout/images/payment/package_1.png" alt="Gold" style="width:20px;height:20px;object-fit:contain;">
                                                    <span><?= $p['gold'] ?></span>
                                                </div>
                                            </td>
                                            <td class="text-secondary fw-bold">
                                                <div class="d-flex align-items-center gap-1">
                                                    <span style="display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:50%;background:radial-gradient(circle at 35% 35%,#ffffff,#d1d5db 60%,#8b939e);border:1px solid #6b7280;box-shadow:inset 0 1px 1px #fff, 0 1px 2px rgba(0,0,0,0.18);font-size:10px;font-weight:800;color:#4b5563;">S</span>
                                                    <span><?= $p['silver'] ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <?= ($p['plus'] > time()) ? '<span class="badge bg-success">Plus Aktif</span>' : '<span class="badge bg-secondary">Standart</span>' ?>
                                            </td>
                                            <td>
                                                <?= is_numeric($p['lastLogin']) ? date('d.m.Y H:i', (int)$p['lastLogin']) : '-' ?>
                                            </td>
                                            <td>
                                                <a href="index.php?sid=<?= $sid ?>&tab=resources&wid=<?= query("SELECT wid FROM `{$prefix}village` WHERE `owner`=? LIMIT 1", [$p['uid']])->fetchColumn() ?>" class="btn btn-sm btn-outline-info" title="Kaynakları Düzenle">
                                                    <i class="fa-solid fa-wheat-awn"></i>
                                                </a>
                                                <a href="index.php?sid=<?= $sid ?>&tab=players&search=<?= urlencode($p['username']) ?>" class="btn btn-sm btn-outline-warning" title="Oyuncuyu Düzenle">
                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <!-- TAB: SETTINGS -->
            <?php elseif ($tab === 'settings'): ?>
                <div class="card">
                    <div class="card-header">
                        <i class="fa-solid fa-sliders me-2"></i><?= htmlspecialchars($s['name']) ?> - Oyun & Hız Ayarları
                    </div>
                    <div class="card-body">
                        <form method="POST" action="actions.php">
                            <input type="hidden" name="sid" value="<?= $sid ?>">
                            <input type="hidden" name="action" value="save_settings">

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold text-warning">Dünya Hızı (speed_world)</label>
                                    <input type="number" name="speed_world" class="form-control" value="<?= $s['speed_world'] ?>" min="1" max="10000" required>
                                    <div class="form-text text-secondary">Hammadde üretimi ve bina inşaat sürelerini etkiler (Örn: 1 = normal, 10 = 10 kat hızlı).</div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label fw-bold text-danger">Asker Hızı (speed_unit)</label>
                                    <input type="number" name="speed_unit" class="form-control" value="<?= $s['speed_unit'] ?>" min="1" max="10000" required>
                                    <div class="form-text text-secondary">Birliklerin haritadaki yürüyüş ve saldırı hızını etkiler.</div>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Depo Kapasitesi Çarpanı</label>
                                    <input type="number" name="multiple_storage" class="form-control" value="<?= $s['multiple_storage'] ?? 1 ?>" min="1" max="1000">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Kahraman Eşya Çarpanı</label>
                                    <input type="number" name="multiple_hero_item" class="form-control" value="<?= $s['multiple_hero_item'] ?? 1 ?>" min="1" max="1000">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Kahraman Hammadde Çarpanı</label>
                                    <input type="number" name="multiple_hero_resource" class="form-control" value="<?= $s['multiple_hero_resource'] ?? 1 ?>" min="1" max="1000">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Kahraman Hız Çarpanı</label>
                                    <input type="number" name="multiple_hero_speed" class="form-control" value="<?= $s['multiple_hero_speed'] ?? 1 ?>" min="1" max="1000">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Kahraman Güç Çarpanı</label>
                                    <input type="number" name="multiple_hero_power" class="form-control" value="<?= $s['multiple_hero_power'] ?? 1 ?>" min="1" max="1000">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Plus Hesabı Süresi (saniye)</label>
                                    <input type="number" name="plus_time" class="form-control" value="<?= $s['plus_time'] ?: 2592000 ?>">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Varsayılan Başlangıç Koruması (Saat)</label>
                                    <input type="number" name="protection_hours" class="form-control" value="<?= max(0, (int)round(((int)($s['protection'] ?? 259200)) / 3600)) ?>" min="0" max="720">
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold text-info"><i class="fa-solid fa-flag me-1"></i>Sunucu Bayrağı / Ülke (Lobby)</label>
                                    <?php $curSrvCountry = tk_normalize_server_country($s['country'] ?? 'en'); ?>
                                    <select name="country" class="form-select">
                                        <?php foreach ($serverFlagOpts as $fCode => $fMeta): ?>
                                            <option value="<?= htmlspecialchars($fCode) ?>" <?= $curSrvCountry === $fCode ? 'selected' : '' ?>><?= $fMeta['emoji'] ?> <?= htmlspecialchars($fMeta['label']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text text-secondary">Lobide sunucu kartında görünen bayrağı belirler.</div>
                                </div>

                                <div class="col-md-4">
                                    <label class="form-label fw-bold">Sunucu Bölgesi (Region)</label>
                                    <?php $curSrvRegion = trim((string)($s['region'] ?? '')); ?>
                                    <select name="region" class="form-select">
                                        <?php foreach ($serverRegionOpts as $rKey => $rLbl): ?>
                                            <option value="<?= htmlspecialchars($rKey) ?>" <?= $curSrvRegion === $rKey ? 'selected' : '' ?>><?= htmlspecialchars($rLbl) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div class="form-text text-secondary">Bölge etiketi / Altın transfer kapsamı.</div>
                                </div>

                                <div class="col-12 mt-4">
                                    <div class="form-check form-switch fs-5">
                                        <input class="form-check-input" type="checkbox" name="allow_signup" id="signupSwitch" <?= ($s['allow_signup'] ?? 1) ? 'checked' : '' ?>>
                                        <label class="form-check-label fs-6 fw-bold" for="signupSwitch">Yeni Oyuncu Kayıtlarına İzin Ver (Açık/Kapalı)</label>
                                    </div>
                                    <small class="text-secondary d-block">Kapalı olduğunda lobi üzerinden bu sunucuya yeni hesap açılamaz.</small>
                                </div>

                                <div class="col-12 mt-4">
                                    <button type="submit" class="btn btn-gold px-4 py-2">
                                        <i class="fa-solid fa-floppy-disk me-1"></i> Ayarları Kaydet
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <?php $hdrSettings = file_exists(__DIR__ . '/../site_settings.json') ? (json_decode(file_get_contents(__DIR__ . '/../site_settings.json'), true) ?: []) : []; ?>
                <div class="card mt-4">
                    <div class="card-header">
                        <i class="fa-solid fa-link me-2"></i>Oyun İçi Üst Menü (Header) Bağlantıları
                    </div>
                    <div class="card-body">
                        <form method="POST" action="actions.php" class="row g-3">
                            <input type="hidden" name="sid" value="<?= $sid ?>">
                            <input type="hidden" name="action" value="save_header_links">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Yardım Merkezi URL</label>
                                <input type="text" name="help_center_url" class="form-control" value="<?= htmlspecialchars($hdrSettings['help_center_url'] ?? '') ?>" placeholder="https://...">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Discord Davet URL</label>
                                <input type="text" name="social_discord" class="form-control" value="<?= htmlspecialchars($hdrSettings['social_discord'] ?? '') ?>" placeholder="https://discord.gg/...">
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-outline-warning btn-sm"><i class="fa-solid fa-save me-1"></i>Bağlantıları Kaydet</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card mt-4">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span><i class="fa-solid fa-bolt me-2"></i>Mutlu Saat Bonusu &amp; Hızlı Önbellek Araçları</span>
                        <form method="POST" action="actions.php" class="d-inline">
                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="rebuild_map_cache">
                            <button type="submit" class="btn btn-sm btn-outline-info"><i class="fa-solid fa-rotate me-1"></i>Harita İkili Önbelleğini Yenile</button>
                        </form>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="actions.php" class="row g-2 align-items-end">
                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="online_happy_hour">
                            <div class="col-md-2"><label class="form-label small fw-bold">+Altın</label><input type="number" name="hh_gold" class="form-control form-control-sm" value="50" min="0"></div>
                            <div class="col-md-2"><label class="form-label small fw-bold">+Gümüş</label><input type="number" name="hh_silver" class="form-control form-control-sm" value="250" min="0"></div>
                            <div class="col-md-3"><label class="form-label small fw-bold">+Hammadde (Her Tür)</label><input type="number" name="hh_res" class="form-control form-control-sm" value="2000" min="0"></div>
                            <div class="col-md-2"><label class="form-label small fw-bold">+Macera Puanı</label><input type="number" name="hh_adv" class="form-control form-control-sm" value="2" min="0"></div>
                            <div class="col-md-3"><button type="submit" class="btn btn-gold btn-sm w-100"><i class="fa-solid fa-gift me-1"></i>Çevrimiçi Oyunculara Dağıt</button></div>
                        </form>
                    </div>
                </div>

            <!-- TAB: PLAYERS -->
            <?php elseif ($tab === 'players'): ?>
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="d-flex align-items-center flex-wrap gap-2">
                            <span><i class="fa-solid fa-users me-2"></i>Oyuncu Yönetimi &amp; Listesi</span>
                            <a href="index.php?sid=<?= $sid ?>&tab=players&pfilter=protected" class="badge bg-success text-decoration-none" title="Başlangıç koruması aktif olan oyuncuları filtrele">
                                <i class="fa-solid fa-shield-halved me-1"></i>Korumada: <?= $protectedPlayersCount ?>
                            </a>
                            <?php if ($vacationPlayersCount > 0): ?>
                                <a href="index.php?sid=<?= $sid ?>&tab=players&pfilter=vacation" class="badge bg-info text-dark text-decoration-none">
                                    <i class="fa-solid fa-umbrella-beach me-1"></i>Tatilde: <?= $vacationPlayersCount ?>
                                </a>
                            <?php endif; ?>
                            <?php if ($bannedPlayersCount > 0): ?>
                                <a href="index.php?sid=<?= $sid ?>&tab=players&pfilter=banned" class="badge bg-danger text-decoration-none">
                                    <i class="fa-solid fa-ban me-1"></i>Banlı: <?= $bannedPlayersCount ?>
                                </a>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-outline-light btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#bulkProtectionPanel">
                                <i class="fa-solid fa-shield-halved me-1 text-success"></i> Toplu Koruma İşlemleri
                            </button>
                            <button class="btn btn-gold btn-sm" data-bs-toggle="modal" data-bs-target="#newPlayerModal">
                                <i class="fa-solid fa-user-plus me-1"></i> Yeni Oyuncu Oluştur
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <!-- Collapsible Bulk Beginner Protection Toolbar -->
                        <div class="collapse mb-3" id="bulkProtectionPanel">
                            <div class="p-3 rounded border" style="background: var(--lobby-panel-alt); border-color: var(--lobby-border-dark) !important;">
                                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                    <div class="fw-bold"><i class="fa-solid fa-shield-heart text-success me-1"></i>Toplu Başlangıç Koruması Yönetimi</div>
                                    <small class="text-secondary">Seçili oyuncu grubunun başlangıç korumasını tek tıkla uzatabilir, yeniden tanımlayabilir veya tamamen kaldırabilirsiniz.</small>
                                </div>
                                <div class="row g-2 align-items-end">
                                    <div class="col-lg-7">
                                        <form method="POST" action="actions.php" class="row g-2 align-items-end">
                                            <input type="hidden" name="sid" value="<?= $sid ?>">
                                            <input type="hidden" name="action" value="bulk_player_protection">
                                            <div class="col-sm-4">
                                                <label class="form-label small fw-bold mb-1">Hedef Kitle</label>
                                                <select name="scope" class="form-select form-select-sm">
                                                    <option value="real_players">Gerçek Oyuncular (Bot Hariç)</option>
                                                    <option value="all_players">Tüm Oyuncular (Botlar Dahil)</option>
                                                </select>
                                            </div>
                                            <div class="col-sm-4">
                                                <label class="form-label small fw-bold mb-1">Uygulama Modu</label>
                                                <select name="bulk_op" class="form-select form-select-sm">
                                                    <option value="extend">Mevcut Sürenin Üzerine Ekle</option>
                                                    <option value="from_now">Şu Andan İtibaren Sabitle</option>
                                                </select>
                                            </div>
                                            <div class="col-sm-4">
                                                <label class="form-label small fw-bold mb-1">Süre (Saat)</label>
                                                <div class="input-group input-group-sm">
                                                    <input type="number" name="hours" class="form-control" value="24" min="1" max="720" required>
                                                    <button type="submit" class="btn btn-success"><i class="fa-solid fa-plus me-1"></i>Uygula</button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                    <div class="col-lg-5 d-flex flex-wrap gap-1 justify-content-lg-end">
                                        <form method="POST" action="actions.php" class="d-inline">
                                            <input type="hidden" name="sid" value="<?= $sid ?>">
                                            <input type="hidden" name="action" value="bulk_player_protection">
                                            <input type="hidden" name="scope" value="real_players">
                                            <input type="hidden" name="bulk_op" value="extend">
                                            <input type="hidden" name="hours" value="24">
                                            <button type="submit" class="btn btn-sm btn-outline-success" title="Gerçek oyunculara +24 Saat başlangıç koruması ekle">+24 Saat Herkese</button>
                                        </form>
                                        <form method="POST" action="actions.php" class="d-inline">
                                            <input type="hidden" name="sid" value="<?= $sid ?>">
                                            <input type="hidden" name="action" value="bulk_player_protection">
                                            <input type="hidden" name="scope" value="real_players">
                                            <input type="hidden" name="bulk_op" value="extend">
                                            <input type="hidden" name="hours" value="72">
                                            <button type="submit" class="btn btn-sm btn-outline-success" title="Gerçek oyunculara +3 Gün başlangıç koruması ekle">+3 Gün Herkese</button>
                                        </form>
                                        <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Sunucudaki TÜM oyuncuların başlangıç korumasını kaldırmak istediğinize emin misiniz?');">
                                            <input type="hidden" name="sid" value="<?= $sid ?>">
                                            <input type="hidden" name="action" value="bulk_player_protection">
                                            <input type="hidden" name="scope" value="all_players">
                                            <input type="hidden" name="bulk_op" value="remove_all">
                                            <button type="submit" class="btn btn-sm btn-danger"><i class="fa-solid fa-shield-virus me-1"></i>Tüm Korumaları Kaldır</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Search & Filter Box -->
                        <form method="GET" class="row g-2 mb-3">
                            <input type="hidden" name="sid" value="<?= $sid ?>">
                            <input type="hidden" name="tab" value="players">
                            <div class="col-md-4">
                                <input type="text" name="search" class="form-control" placeholder="Kullanıcı adı, e-posta veya UID ile ara..." value="<?= htmlspecialchars($search) ?>">
                            </div>
                            <div class="col-md-3">
                                <select name="pfilter" class="form-select" onchange="this.form.submit()">
                                    <option value="all" <?= $pfilter === 'all' ? 'selected' : '' ?>>Tüm Hesaplar</option>
                                    <option value="protected" <?= $pfilter === 'protected' ? 'selected' : '' ?>>Başlangıç Korumasında Olanlar</option>
                                    <option value="unprotected" <?= $pfilter === 'unprotected' ? 'selected' : '' ?>>Korumasız Oyuncular</option>
                                    <option value="real" <?= $pfilter === 'real' ? 'selected' : '' ?>>Sadece Gerçek Oyuncular</option>
                                    <option value="bots" <?= $pfilter === 'bots' ? 'selected' : '' ?>>Sadece Botlar</option>
                                    <option value="vacation" <?= $pfilter === 'vacation' ? 'selected' : '' ?>>Tatil Modunda Olanlar</option>
                                    <option value="banned" <?= $pfilter === 'banned' ? 'selected' : '' ?>>Banlı Hesaplar</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-outline-warning w-100">
                                    <i class="fa-solid fa-magnifying-glass me-1"></i> Ara / Filtrele
                                </button>
                            </div>
                            <?php if (!empty($search) || ($pfilter !== '' && $pfilter !== 'all')): ?>
                                <div class="col-md-2">
                                    <a href="index.php?sid=<?= $sid ?>&tab=players" class="btn btn-outline-secondary w-100">Filtreyi Temizle</a>
                                </div>
                            <?php endif; ?>
                        </form>

                        <div class="table-responsive" style="overflow: visible;">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>UID</th>
                                        <th>Kullanıcı Adı / E-posta</th>
                                        <th>Irk &amp; Köy</th>
                                        <th>Altın / Gümüş</th>
                                        <th>Plus &amp; Bonus</th>
                                        <th>Başlangıç Koruması</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($playersList)): ?>
                                        <tr><td colspan="8" class="text-center py-4 text-secondary">Eşleşen oyuncu bulunamadı.</td></tr>
                                    <?php else: foreach ($playersList as $p):
                                        $pUid = (int)$p['uid'];
                                        $isSystemNpc = ($pUid <= 4);
                                        $pProtTs = (int)($p['protection'] ?? 0);
                                        $hasActiveProt = (!$isSystemNpc && $pProtTs > $nowAdminTs);
                                        $protRemainSec = $hasActiveProt ? ($pProtTs - $nowAdminTs) : 0;
                                        $isOnVacation = ((int)($p['vacationState'] ?? 0) === 1 && ((int)($p['vacationStateEnd'] ?? 0) === 0 || (int)($p['vacationStateEnd'] ?? 0) > $nowAdminTs));
                                        $isDeleting = ((int)($p['deletionTime'] ?? 0) > $nowAdminTs);
                                        $inTutorial = (!$isSystemNpc && empty($p['is_bot']) && (int)($p['tutorial'] ?? 0) < 100);
                                        $hasPlusRow = ((int)($p['plus'] ?? 0) > $nowAdminTs || (int)($p['plus'] ?? 0) === -1);
                                        $hasResBonusRow = ((int)($p['resBonus'] ?? 0) > $nowAdminTs);
                                        $hasCropBonusRow = ((int)($p['cropBonus'] ?? 0) > $nowAdminTs);
                                    ?>
                                        <tr>
                                            <td><b>#<?= $pUid ?></b></td>
                                            <td>
                                                <div class="d-flex align-items-center gap-1 flex-wrap">
                                                    <b><?= htmlspecialchars($p['username']) ?></b>
                                                    <?php if (!empty($p['is_admin']) || ($p['role'] ?? '') === 'admin'): ?>
                                                        <span class="badge bg-primary" style="font-size:10px;">ADMIN</span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($p['is_bot'])): ?>
                                                        <span class="badge bg-secondary" style="font-size:10px;">BOT</span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($p['locked'])): ?>
                                                        <span class="badge bg-danger" style="font-size:10px;">BANLI</span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="small text-secondary"><?= htmlspecialchars($p['email']) ?></div>
                                            </td>
                                            <td>
                                                <?php
                                                    $ptId = (int)($p['tribe'] ?? 0);
                                                    $ptDir = [1=>'roman', 2=>'teuton', 3=>'gaul', 4=>'nature', 5=>'natar'][$ptId] ?? '';
                                                    $ptName = [1=>'Romalı', 2=>'Cermen', 3=>'Galya', 4=>'Doğa', 5=>'Natar'][$ptId] ?? '-';
                                                ?>
                                                <div class="d-flex align-items-center gap-2">
                                                    <?php if (in_array($ptDir, ['roman', 'teuton', 'gaul'], true)): ?>
                                                        <img src="http://cdn.localtest.me/0.120.30/layout/images/unit/full/<?= $ptDir ?>/<?= $ptDir ?>_u1.png" alt="" style="width:26px;height:26px;object-fit:contain;background:#f7f5f2;border:1px solid #b8b2a9;border-radius:3px;padding:1px;">
                                                    <?php endif; ?>
                                                    <div>
                                                        <div class="fw-semibold"><?= $ptName ?></div>
                                                        <div class="small text-secondary"><?= (int)($p['village_count'] ?? 0) ?> köy · <?= number_format((float)($p['cp'] ?? 0), 0, ',', '.') ?> KP</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center gap-1 text-warning fw-bold">
                                                    <img src="http://cdn.localtest.me/0.120.30/layout/images/payment/package_1.png" alt="Gold" style="width:18px;height:18px;object-fit:contain;">
                                                    <span><?= number_format((int)$p['gold'], 0, ',', '.') ?></span>
                                                </div>
                                                <div class="d-flex align-items-center gap-1 text-secondary small fw-bold">
                                                    <span style="display:inline-flex;align-items:center;justify-content:center;width:15px;height:15px;border-radius:50%;background:radial-gradient(circle at 35% 35%,#ffffff,#d1d5db 60%,#8b939e);border:1px solid #6b7280;font-size:9px;font-weight:800;color:#4b5563;">S</span>
                                                    <span><?= number_format((int)$p['silver'], 0, ',', '.') ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="d-flex flex-wrap gap-1">
                                                    <?= $hasPlusRow ? '<span class="badge bg-success" title="Bitiş: ' . ((int)$p['plus'] > 0 ? date('d.m.Y H:i', (int)$p['plus']) : 'Süresiz') . '">Plus</span>' : '<span class="badge bg-secondary">-</span>' ?>
                                                    <?php if ($hasResBonusRow): ?>
                                                        <span class="badge bg-warning text-dark" title="+25% Hammadde Bonusu (<?= date('d.m.Y H:i', (int)$p['resBonus']) ?>)">+25% Ham</span>
                                                    <?php endif; ?>
                                                    <?php if ($hasCropBonusRow): ?>
                                                        <span class="badge bg-info text-dark" title="+25% Tahıl Bonusu (<?= date('d.m.Y H:i', (int)$p['cropBonus']) ?>)">+25% Tahıl</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if ($isSystemNpc): ?>
                                                    <span class="badge bg-secondary">Sistem / NPC</span>
                                                <?php else: ?>
                                                    <div class="d-flex align-items-center gap-1 flex-wrap">
                                                        <?php if ($hasActiveProt): ?>
                                                            <span class="badge bg-success" title="Koruma Bitişi: <?= date('d.m.Y H:i:s', $pProtTs) ?>">
                                                                <i class="fa-solid fa-shield-halved me-1"></i><?= adminFmtDuration($protRemainSec) ?>
                                                            </span>
                                                        <?php else: ?>
                                                            <span class="badge bg-secondary">Korumasız</span>
                                                        <?php endif; ?>

                                                        <!-- 1-Click Extend +24h -->
                                                        <form method="POST" action="actions.php" class="d-inline">
                                                            <input type="hidden" name="sid" value="<?= $sid ?>">
                                                            <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                            <input type="hidden" name="action" value="player_extend_protection">
                                                            <input type="hidden" name="hours" value="24">
                                                            <input type="hidden" name="mode" value="extend">
                                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                            <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-success py-0 px-1" style="font-size:11px;" title="Başlangıç Korumasını +24 Saat Uzat / Ver">+24s</button>
                                                        </form>

                                                        <?php if ($hasActiveProt): ?>
                                                            <!-- 1-Click Remove Beginner Protection -->
                                                            <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('<?= htmlspecialchars(addslashes($p['username'])) ?> oyuncusunun başlangıç korumasını hemen kaldırmak istediğinize emin misiniz?');">
                                                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                <input type="hidden" name="action" value="player_remove_protection">
                                                                <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1" style="font-size:11px;" title="Başlangıç Korumasını Kaldır">
                                                                    <i class="fa-solid fa-shield-virus"></i> Kaldır
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>

                                                        <!-- Detailed Protection Dropdown -->
                                                        <div class="dropdown d-inline">
                                                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle py-0 px-1" style="font-size:11px;" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Koruma Süresi Seçenekleri">
                                                                <i class="fa-solid fa-clock"></i>
                                                            </button>
                                                            <div class="dropdown-menu p-2 shadow" style="min-width: 250px; z-index: 1060;">
                                                                <div class="small fw-bold mb-1 px-1 text-dark">
                                                                    <i class="fa-solid fa-shield-halved text-success me-1"></i>Başlangıç Koruması
                                                                </div>
                                                                <?php if ($hasActiveProt): ?>
                                                                    <div class="small text-secondary px-1 mb-2">Bitiş: <?= date('d.m.Y H:i', $pProtTs) ?></div>
                                                                <?php else: ?>
                                                                    <div class="small text-secondary px-1 mb-2">Şu an aktif koruma yok</div>
                                                                <?php endif; ?>
                                                                <div class="d-grid gap-1 mb-2">
                                                                    <div class="btn-group btn-group-sm">
                                                                        <?php foreach ([6 => '+6s', 12 => '+12s', 24 => '+1g', 72 => '+3g', 168 => '+7g'] as $hVal => $hLbl): ?>
                                                                            <form method="POST" action="actions.php" class="d-inline flex-fill">
                                                                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                                <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                                <input type="hidden" name="action" value="player_extend_protection">
                                                                                <input type="hidden" name="hours" value="<?= $hVal ?>">
                                                                                <input type="hidden" name="mode" value="extend">
                                                                                <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                                <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                                <button type="submit" class="btn btn-outline-success btn-sm w-100 px-1" style="font-size:11px;"><?= $hLbl ?></button>
                                                                            </form>
                                                                        <?php endforeach; ?>
                                                                    </div>
                                                                    <?php if ($hasActiveProt): ?>
                                                                        <div class="btn-group btn-group-sm">
                                                                            <?php foreach ([-6 => '-6s', -12 => '-12s', -24 => '-1g'] as $shVal => $shLbl): ?>
                                                                                <form method="POST" action="actions.php" class="d-inline flex-fill">
                                                                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                                    <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                                    <input type="hidden" name="action" value="player_extend_protection">
                                                                                    <input type="hidden" name="hours" value="<?= $shVal ?>">
                                                                                    <input type="hidden" name="mode" value="extend">
                                                                                    <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                                    <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                                    <button type="submit" class="btn btn-outline-warning btn-sm w-100 px-1" style="font-size:11px;" title="Korumayı Kısalt"><?= $shLbl ?></button>
                                                                                </form>
                                                                            <?php endforeach; ?>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                </div>
                                                                <form method="POST" action="actions.php" onclick="event.stopPropagation();" class="border-top pt-2 mt-1">
                                                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                    <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                    <input type="hidden" name="action" value="player_extend_protection">
                                                                    <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                    <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                    <label class="small fw-bold text-dark mb-1 d-block">Özel Süre (Saat)</label>
                                                                    <div class="input-group input-group-sm mb-1">
                                                                        <input type="number" step="1" name="hours" class="form-control" value="48" placeholder="Saat">
                                                                        <select name="mode" class="form-select" style="max-width:110px;">
                                                                            <option value="extend">+ Ekle</option>
                                                                            <option value="from_now">Sabitle</option>
                                                                        </select>
                                                                    </div>
                                                                    <button type="submit" class="btn btn-sm btn-gold w-100">Süreyi Kaydet</button>
                                                                </form>
                                                                <?php if ($hasActiveProt): ?>
                                                                    <form method="POST" action="actions.php" class="mt-1">
                                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                        <input type="hidden" name="action" value="player_remove_protection">
                                                                        <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                        <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                        <button type="submit" class="btn btn-sm btn-danger w-100">
                                                                            <i class="fa-solid fa-shield-virus me-1"></i>Başlangıç Korumasını Kaldır
                                                                        </button>
                                                                    </form>
                                                                <?php endif; ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <?php if ($hasActiveProt): ?>
                                                        <div class="small text-secondary mt-1" style="font-size:11px;">Bitiş: <?= date('d.m H:i', $pProtTs) ?></div>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="d-flex flex-column gap-1 align-items-start">
                                                    <?= !empty($p['locked']) ? '<span class="badge bg-danger">Banlı</span>' : '<span class="badge bg-success">Aktif</span>' ?>
                                                    <?php if ($isOnVacation): ?>
                                                        <span class="badge bg-info text-dark" title="Bitiş: <?= !empty($p['vacationStateEnd']) ? date('d.m.Y H:i', (int)$p['vacationStateEnd']) : '-' ?>"><i class="fa-solid fa-umbrella-beach me-1"></i>Tatilde</span>
                                                    <?php endif; ?>
                                                    <?php if ($isDeleting): ?>
                                                        <span class="badge bg-warning text-dark" title="Silinme Zamanı: <?= date('d.m.Y H:i', (int)$p['deletionTime']) ?>">Siliniyor</span>
                                                    <?php endif; ?>
                                                    <?php if ($inTutorial): ?>
                                                        <span class="badge bg-secondary" title="Tutorial Adımı: <?= (int)$p['tutorial'] ?>">Tutorial</span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center gap-1 flex-wrap">
                                                    <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#editPlayerModal<?= $pUid ?>" title="Düzenle">
                                                        <i class="fa-solid fa-pen-to-square"></i>
                                                    </button>
                                                    <form method="POST" action="actions.php" target="_blank" class="d-inline" title="Bu Oyuncu Gibi Oyuna Gir">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                        <input type="hidden" name="action" value="admin_impersonate">
                                                        <button type="submit" class="btn btn-sm btn-outline-success" title="Hesaba Gir (Impersonate)">
                                                            <i class="fa-solid fa-right-to-bracket"></i>
                                                        </button>
                                                    </form>

                                                    <!-- Quick Companion Actions Dropdown -->
                                                    <?php if (!$isSystemNpc): ?>
                                                        <div class="dropdown d-inline">
                                                            <button class="btn btn-sm btn-outline-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" title="Hızlı Oyuncu İşlemleri">
                                                                <i class="fa-solid fa-bolt"></i>
                                                            </button>
                                                            <ul class="dropdown-menu dropdown-menu-end shadow" style="z-index: 1060;">
                                                                <li><h6 class="dropdown-header">Hızlı Oyuncu Araçları</h6></li>
                                                                <li>
                                                                    <form method="POST" action="actions.php">
                                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                        <input type="hidden" name="action" value="player_quick_action">
                                                                        <input type="hidden" name="quick_type" value="heal_hero">
                                                                        <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                        <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                        <button type="submit" class="dropdown-item"><i class="fa-solid fa-heart-pulse text-danger me-2"></i>Kahramanı Dirilt &amp; %100 İyileştir</button>
                                                                    </form>
                                                                </li>
                                                                <li>
                                                                    <form method="POST" action="actions.php">
                                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                        <input type="hidden" name="action" value="player_quick_action">
                                                                        <input type="hidden" name="quick_type" value="grant_vip_7d">
                                                                        <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                        <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                        <button type="submit" class="dropdown-item"><i class="fa-solid fa-crown text-warning me-2"></i>+7 Gün Plus &amp; %25 Bonuslar Ver</button>
                                                                    </form>
                                                                </li>
                                                                <li>
                                                                    <form method="POST" action="actions.php">
                                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                        <input type="hidden" name="action" value="player_quick_action">
                                                                        <input type="hidden" name="quick_type" value="add_cp_2000">
                                                                        <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                        <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                        <button type="submit" class="dropdown-item"><i class="fa-solid fa-landmark text-primary me-2"></i>+2.000 Kültür Puanı Ekle</button>
                                                                    </form>
                                                                </li>
                                                                <?php if ($isOnVacation): ?>
                                                                    <li>
                                                                        <form method="POST" action="actions.php">
                                                                            <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                            <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                            <input type="hidden" name="action" value="player_quick_action">
                                                                            <input type="hidden" name="quick_type" value="end_vacation">
                                                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                            <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                            <button type="submit" class="dropdown-item"><i class="fa-solid fa-plane-arrival text-success me-2"></i>Tatil Modunu Sonlandır</button>
                                                                        </form>
                                                                    </li>
                                                                <?php else: ?>
                                                                    <li>
                                                                        <form method="POST" action="actions.php">
                                                                            <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                            <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                            <input type="hidden" name="action" value="player_quick_action">
                                                                            <input type="hidden" name="quick_type" value="start_vacation_3d">
                                                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                            <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                            <button type="submit" class="dropdown-item"><i class="fa-solid fa-umbrella-beach text-info me-2"></i>3 Gün Tatil Moduna Al</button>
                                                                        </form>
                                                                    </li>
                                                                <?php endif; ?>
                                                                <?php if ($inTutorial): ?>
                                                                    <li>
                                                                        <form method="POST" action="actions.php">
                                                                            <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                            <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                            <input type="hidden" name="action" value="player_quick_action">
                                                                            <input type="hidden" name="quick_type" value="complete_tutorial">
                                                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                            <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                            <button type="submit" class="dropdown-item"><i class="fa-solid fa-forward-fast text-success me-2"></i>Öğreticiyi (Tutorial) Tamamla</button>
                                                                        </form>
                                                                    </li>
                                                                <?php endif; ?>
                                                                <?php if ($isDeleting): ?>
                                                                    <li>
                                                                        <form method="POST" action="actions.php">
                                                                            <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                            <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                            <input type="hidden" name="action" value="player_quick_action">
                                                                            <input type="hidden" name="quick_type" value="cancel_deletion">
                                                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                            <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                            <button type="submit" class="dropdown-item"><i class="fa-solid fa-life-ring text-warning me-2"></i>Hesap Silme Süresini İptal Et</button>
                                                                        </form>
                                                                    </li>
                                                                <?php endif; ?>
                                                                <li><hr class="dropdown-divider"></li>
                                                                <li>
                                                                    <form method="POST" action="actions.php">
                                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                        <input type="hidden" name="action" value="spawn_robber">
                                                                        <button type="submit" class="dropdown-item"><i class="fa-solid fa-skull-crossbones text-secondary me-2"></i>Haritasına Haydut Sığınağı Gönder</button>
                                                                    </form>
                                                                </li>
                                                                <?php if ($hasPlusRow || $hasResBonusRow || $hasCropBonusRow): ?>
                                                                    <li>
                                                                        <form method="POST" action="actions.php">
                                                                            <input type="hidden" name="sid" value="<?= $sid ?>">
                                                                            <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                                            <input type="hidden" name="action" value="player_quick_action">
                                                                            <input type="hidden" name="quick_type" value="remove_vip">
                                                                            <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                                            <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                                            <button type="submit" class="dropdown-item text-danger"><i class="fa-solid fa-xmark me-2"></i>Plus &amp; Üretim Bonuslarını Kaldır</button>
                                                                        </form>
                                                                    </li>
                                                                <?php endif; ?>
                                                            </ul>
                                                        </div>
                                                    <?php endif; ?>

                                                    <form method="POST" action="actions.php" class="d-inline">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                        <input type="hidden" name="action" value="toggle_admin_role">
                                                        <button type="submit" class="btn btn-sm btn-outline-info" title="Admin Yetkisi Değiştir">
                                                            <i class="fa-solid fa-user-shield"></i>
                                                        </button>
                                                    </form>
                                                    <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Bu oyuncunun ban durumunu değiştirmek istediğinize emin misiniz?');">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                        <input type="hidden" name="action" value="toggle_ban">
                                                        <button type="submit" class="btn btn-sm <?= empty($p['locked']) ? 'btn-outline-danger' : 'btn-outline-success' ?>" title="<?= empty($p['locked']) ? 'Banla' : 'Banı Kaldır' ?>">
                                                            <i class="fa-solid <?= empty($p['locked']) ? 'fa-ban' : 'fa-lock-open' ?>"></i>
                                                        </button>
                                                    </form>
                                                    <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Bu oyuncunun tüm köyleri, askerleri, kahramanı, kaynakları ve görevleri dünya sıfırlanmış gibi tamamen sıfırlanacak ve tutorial en baştan başlayacak. Emin misiniz?');">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                        <input type="hidden" name="action" value="reset_player">
                                                        <button type="submit" class="btn btn-sm btn-outline-warning" title="Oyuncuyu Sıfırla (Tutorial Dahil)">
                                                            <i class="fa-solid fa-rotate-left"></i>
                                                        </button>
                                                    </form>
                                                    <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('UYARI: Bu oyuncuyu ve tüm köylerini silmek istediğinize emin misiniz? Bu işlem geri alınamaz!');">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                        <input type="hidden" name="action" value="delete_player">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Oyuncuyu Sil">
                                                            <i class="fa-solid fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>

                                        <!-- Edit Player Modal -->
                                        <div class="modal fade" id="editPlayerModal<?= $pUid ?>" tabindex="-1">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content bg-dark border-secondary text-light">
                                                    <form method="POST" action="actions.php">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                        <input type="hidden" name="action" value="edit_player">
                                                        <input type="hidden" name="return_search" value="<?= htmlspecialchars($search) ?>">
                                                        <input type="hidden" name="return_filter" value="<?= htmlspecialchars($pfilter) ?>">
                                                        <div class="modal-header border-secondary">
                                                            <h5 class="modal-title text-warning"><i class="fa-solid fa-user-pen me-2"></i>Oyuncuyu Düzenle: <?= htmlspecialchars($p['username']) ?> (#<?= $pUid ?>)</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <div class="row g-3">
                                                                <div class="col-md-4">
                                                                    <label class="form-label fw-bold">Altın Miktarı</label>
                                                                    <input type="number" name="gold" class="form-control" value="<?= (int)$p['gold'] ?>" required>
                                                                </div>
                                                                <div class="col-md-4">
                                                                    <label class="form-label fw-bold">Gümüş Miktarı</label>
                                                                    <input type="number" name="silver" class="form-control" value="<?= (int)$p['silver'] ?>" required>
                                                                </div>
                                                                <div class="col-md-4">
                                                                    <label class="form-label fw-bold">Kültür Puanı (KP)</label>
                                                                    <input type="number" step="1" name="cp" class="form-control" value="<?= (int)round((float)($p['cp'] ?? 0)) ?>">
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <label class="form-label fw-bold">Irk</label>
                                                                    <select name="tribe" class="form-select">
                                                                        <option value="1" <?= $p['tribe'] == 1 ? 'selected' : '' ?>>Romalı</option>
                                                                        <option value="2" <?= $p['tribe'] == 2 ? 'selected' : '' ?>>Cermen</option>
                                                                        <option value="3" <?= $p['tribe'] == 3 ? 'selected' : '' ?>>Galya</option>
                                                                    </select>
                                                                </div>
                                                                <div class="col-md-6">
                                                                    <label class="form-label fw-bold">Rol</label>
                                                                    <?php $isAdmRow = (!empty($p['is_admin']) || ($p['role'] ?? '') === 'admin'); ?>
                                                                    <select name="role" class="form-select">
                                                                        <option value="player" <?= !$isAdmRow ? 'selected' : '' ?>>Oyuncu (Player)</option>
                                                                        <option value="admin" <?= $isAdmRow ? 'selected' : '' ?>>Admin</option>
                                                                    </select>
                                                                </div>

                                                                <!-- Beginner Protection Section inside Modal -->
                                                                <div class="col-12">
                                                                    <div class="p-3 rounded border" style="background: var(--lobby-panel-alt); border-color: var(--lobby-border-dark) !important;">
                                                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                                                            <span class="fw-bold"><i class="fa-solid fa-shield-halved text-success me-1"></i>Başlangıç Koruması Ayarı</span>
                                                                            <?php if ($hasActiveProt): ?>
                                                                                <span class="badge bg-success">Aktif: <?= adminFmtDuration($protRemainSec) ?> kaldı (<?= date('d.m.Y H:i', $pProtTs) ?>)</span>
                                                                            <?php else: ?>
                                                                                <span class="badge bg-secondary">Şu an korumasız</span>
                                                                            <?php endif; ?>
                                                                        </div>
                                                                        <div class="row g-2 align-items-end">
                                                                            <div class="col-md-7">
                                                                                <label class="form-label small mb-1">İşlem</label>
                                                                                <select name="protection_mode" id="protMode<?= $pUid ?>" class="form-select form-select-sm" onchange="document.getElementById('protHoursWrap<?= $pUid ?>').style.opacity = (this.value === 'keep' || this.value === 'remove') ? '0.45' : '1';">
                                                                                    <option value="keep">Mevcut Koruma Durumunu Koru</option>
                                                                                    <option value="extend">Başlangıç Korumasını Uzat / Ekle (+Saat)</option>
                                                                                    <option value="set_from_now">Şu Andan İtibaren Süre Belirle (Saat)</option>
                                                                                    <option value="remove">Başlangıç Korumasını Kaldır (Sıfırla)</option>
                                                                                </select>
                                                                            </div>
                                                                            <div class="col-md-5" id="protHoursWrap<?= $pUid ?>" style="opacity:0.45;">
                                                                                <label class="form-label small mb-1">Süre (Saat)</label>
                                                                                <div class="input-group input-group-sm">
                                                                                    <input type="number" step="1" name="protection_hours" id="protHoursInput<?= $pUid ?>" class="form-control" value="24">
                                                                                    <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('protMode<?= $pUid ?>').value='extend';document.getElementById('protHoursWrap<?= $pUid ?>').style.opacity='1';document.getElementById('protHoursInput<?= $pUid ?>').value=24;">24s</button>
                                                                                    <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('protMode<?= $pUid ?>').value='extend';document.getElementById('protHoursWrap<?= $pUid ?>').style.opacity='1';document.getElementById('protHoursInput<?= $pUid ?>').value=72;">3g</button>
                                                                                    <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('protMode<?= $pUid ?>').value='extend';document.getElementById('protHoursWrap<?= $pUid ?>').style.opacity='1';document.getElementById('protHoursInput<?= $pUid ?>').value=168;">7g</button>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>

                                                                <!-- Plus, Bonuses & Account Flags -->
                                                                <div class="col-md-6">
                                                                    <div class="fw-bold small mb-2">Plus &amp; Üretim Bonusları</div>
                                                                    <div class="form-check mb-1">
                                                                        <input class="form-check-input" type="checkbox" name="plus" id="p_plus_<?= $pUid ?>" <?= $hasPlusRow ? 'checked' : '' ?>>
                                                                        <label class="form-check-label" for="p_plus_<?= $pUid ?>">Plus Hesabı Aktif</label>
                                                                    </div>
                                                                    <div class="form-check mb-1">
                                                                        <input class="form-check-input" type="checkbox" name="resBonus" id="p_res_<?= $pUid ?>" <?= $hasResBonusRow ? 'checked' : '' ?>>
                                                                        <label class="form-check-label" for="p_res_<?= $pUid ?>">+25% Hammadde Üretim Bonusu</label>
                                                                    </div>
                                                                    <div class="form-check mb-2">
                                                                        <input class="form-check-input" type="checkbox" name="cropBonus" id="p_crop_<?= $pUid ?>" <?= $hasCropBonusRow ? 'checked' : '' ?>>
                                                                        <label class="form-check-label" for="p_crop_<?= $pUid ?>">+25% Tahıl Üretim Bonusu</label>
                                                                    </div>
                                                                    <div class="input-group input-group-sm">
                                                                        <span class="input-group-text">Seçili Bonuslara Ek Gün</span>
                                                                        <input type="number" name="bonus_add_days" class="form-control" value="0" min="0" max="365">
                                                                    </div>
                                                                </div>

                                                                <div class="col-md-6">
                                                                    <div class="fw-bold small mb-2">Hesap Durumu &amp; Kontroller</div>
                                                                    <?php if ($isOnVacation): ?>
                                                                        <div class="form-check mb-1">
                                                                            <input class="form-check-input" type="checkbox" name="end_vacation" value="1" id="p_endvac_<?= $pUid ?>">
                                                                            <label class="form-check-label text-info fw-bold" for="p_endvac_<?= $pUid ?>">Aktif Tatil Modunu Sonlandır</label>
                                                                        </div>
                                                                    <?php else: ?>
                                                                        <div class="input-group input-group-sm mb-2">
                                                                            <span class="input-group-text">Tatil Modu Başlat (Gün)</span>
                                                                            <input type="number" name="start_vacation_days" class="form-control" value="0" min="0" max="30">
                                                                        </div>
                                                                    <?php endif; ?>
                                                                    <?php if ($inTutorial): ?>
                                                                        <div class="form-check mb-1">
                                                                            <input class="form-check-input" type="checkbox" name="complete_tutorial" value="1" id="p_tut_<?= $pUid ?>">
                                                                            <label class="form-check-label" for="p_tut_<?= $pUid ?>">Öğreticiyi (Tutorial) Tamamla</label>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                    <?php if ($isDeleting): ?>
                                                                        <div class="form-check mb-1">
                                                                            <input class="form-check-input" type="checkbox" name="cancel_deletion" value="1" id="p_cdel_<?= $pUid ?>">
                                                                            <label class="form-check-label text-warning fw-bold" for="p_cdel_<?= $pUid ?>">Hesap Silme Süresini İptal Et</label>
                                                                        </div>
                                                                    <?php endif; ?>
                                                                    <div class="form-check mt-2">
                                                                        <input class="form-check-input" type="checkbox" name="locked" id="p_lock_<?= $pUid ?>" <?= !empty($p['locked']) ? 'checked' : '' ?>>
                                                                        <label class="form-check-label text-danger fw-bold" for="p_lock_<?= $pUid ?>">Hesabı Kilitle / Banla</label>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="modal-footer border-secondary">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                                                            <button type="submit" class="btn btn-gold"><i class="fa-solid fa-floppy-disk me-1"></i>Değişiklikleri Kaydet</button>
                                                        </div>
                                                    </form>
                                                    <form method="POST" action="actions.php" class="border-top border-secondary p-3">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="uid" value="<?= $pUid ?>">
                                                        <input type="hidden" name="action" value="admin_reset_password">
                                                        <div class="small fw-bold text-info mb-2"><i class="fa-solid fa-key me-1"></i>E-posta &amp; Şifre Sıfırla</div>
                                                        <div class="row g-2">
                                                            <div class="col-6"><input type="email" name="email" class="form-control form-control-sm" value="<?= htmlspecialchars($p['email']) ?>" placeholder="Yeni E-posta"></div>
                                                            <div class="col-4"><input type="text" name="new_password" class="form-control form-control-sm" placeholder="Yeni Şifre"></div>
                                                            <div class="col-2"><button type="submit" class="btn btn-sm btn-outline-info w-100">Güncelle</button></div>
                                                        </div>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Create Player Modal -->
                <div class="modal fade" id="newPlayerModal" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content bg-dark border-secondary text-light">
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="create_player">
                                <div class="modal-header border-secondary">
                                    <h5 class="modal-title text-warning"><i class="fa-solid fa-user-plus me-2"></i>Yeni Oyuncu Ekle</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label">Kullanıcı Adı *</label>
                                        <input type="text" name="username" class="form-control" placeholder="Örn: KralAhmet" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">E-posta</label>
                                        <input type="email" name="email" class="form-control" placeholder="Örn: ahmet@localtest.me">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Şifre</label>
                                        <input type="password" name="password" class="form-control" placeholder="Varsayılan: 123456">
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="form-label">Irk</label>
                                            <select name="tribe" class="form-select">
                                                <option value="1">Romalılar (Dengeli)</option>
                                                <option value="2">Cermenler (Yağmacı)</option>
                                                <option value="3">Galyalılar (Savunmacı)</option>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label">Başlangıç Koruması</label>
                                            <select name="protection_hours" class="form-select">
                                                <option value="0">Korumasız (0 Saat)</option>
                                                <option value="24">24 Saat (1 Gün)</option>
                                                <option value="72">72 Saat (3 Gün)</option>
                                                <option value="168" selected>168 Saat (7 Gün)</option>
                                                <option value="336">336 Saat (14 Gün)</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="form-label">Başlangıç Altını</label>
                                            <input type="number" name="gold" class="form-control" value="500">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label">Başlangıç Gümüşü</label>
                                            <input type="number" name="silver" class="form-control" value="1000">
                                        </div>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="plus" id="newPlus" checked>
                                        <label class="form-check-label" for="newPlus">30 Günlük Plus Hesabı Aktif Olsun</label>
                                    </div>
                                </div>
                                <div class="modal-footer border-secondary">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                                    <button type="submit" class="btn btn-gold">Oyuncuyu ve Köyünü Oluştur</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

            <!-- TAB: BOTS -->
            <?php elseif ($tab === 'bots'): ?>
                <?php
                require_once dirname(__FILE__) . '/../game/s1/engine/bot_ai.php';
                $botCfg = BotAI::getConfig($prefix);
                $aggrLabels = BotAI::getAggressionLabels();
                $botUsers = query("SELECT u.*, (SELECT COUNT(*) FROM `{$prefix}village` v WHERE v.owner=u.uid) AS vcnt FROM `{$prefix}user` u WHERE u.`is_bot`=1 ORDER BY u.`uid` DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
                ?>
                <div class="row g-4 mb-4">
                    <div class="col-lg-6">
                        <div class="card h-100">
                            <div class="card-header"><i class="fa-solid fa-robot me-2"></i>Yapay Zeka (Bot) Oyuncu Oluşturucu</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" class="row g-3 align-items-end">
                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                    <input type="hidden" name="action" value="add_bots">
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold">Eklenecek Bot Sayısı</label>
                                        <select name="bot_count" class="form-select">
                                            <option value="1">1 Bot Oyuncu</option>
                                            <option value="5" selected>5 Bot Oyuncu</option>
                                            <option value="10">10 Bot Oyuncu</option>
                                            <option value="25">25 Bot Oyuncu</option>
                                            <option value="50">50 Bot Oyuncu</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-bold">Saldırganlık</label>
                                        <select name="aggression" class="form-select">
                                            <option value="-1">Karma</option>
                                            <?php foreach ($aggrLabels as $ak => $al): ?>
                                                <option value="<?= $ak ?>"><?= htmlspecialchars($al) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <button type="submit" class="btn btn-gold w-100"><i class="fa-solid fa-wand-magic-sparkles me-1"></i> Botları Üret ve Yerleştir</button>
                                    </div>
                                </form>
                                <hr>
                                <div class="d-flex flex-wrap gap-2">
                                    <form method="POST" action="actions.php" class="d-inline">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="spawn_world_npcs"><input type="hidden" name="npc_type" value="robbers">
                                        <button type="submit" class="btn btn-outline-warning btn-sm"><i class="fa-solid fa-skull me-1"></i>Haydut Kampı Üret</button>
                                    </form>
                                    <form method="POST" action="actions.php" class="d-inline">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="spawn_world_npcs"><input type="hidden" name="npc_type" value="oases">
                                        <button type="submit" class="btn btn-outline-success btn-sm"><i class="fa-solid fa-paw me-1"></i>Vaha Hayvanı Üret</button>
                                    </form>
                                    <form method="POST" action="actions.php" class="d-inline">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="spawn_world_npcs"><input type="hidden" name="npc_type" value="natars">
                                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fa-solid fa-dungeon me-1"></i>Natar Köyü Üret</button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card h-100">
                            <div class="card-header"><i class="fa-solid fa-sliders me-2"></i>Bot AI &amp; Otomatik NPC Ayarları</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" class="row g-2">
                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                    <input type="hidden" name="action" value="save_bot_ai_config">
                                    <div class="col-6 form-check ms-2"><input class="form-check-input" type="checkbox" name="bot_ai_enabled" id="cfg_ai" <?= !empty($botCfg['bot_ai_enabled']) ? 'checked' : '' ?>><label class="form-check-label" for="cfg_ai">Bot AI Aktif</label></div>
                                    <div class="col-5 form-check"><input class="form-check-input" type="checkbox" name="bots_attack_players" id="cfg_ap" <?= !empty($botCfg['bots_attack_players']) ? 'checked' : '' ?>><label class="form-check-label" for="cfg_ap">Oyunculara Saldır</label></div>
                                    <div class="col-6 form-check ms-2"><input class="form-check-input" type="checkbox" name="bots_auto_build" id="cfg_ab" <?= !empty($botCfg['bots_auto_build']) ? 'checked' : '' ?>><label class="form-check-label" for="cfg_ab">Otomatik İnşaat</label></div>
                                    <div class="col-5 form-check"><input class="form-check-input" type="checkbox" name="bots_auto_train" id="cfg_at" <?= !empty($botCfg['bots_auto_train']) ? 'checked' : '' ?>><label class="form-check-label" for="cfg_at">Otomatik Asker</label></div>
                                    <div class="col-6 form-check ms-2"><input class="form-check-input" type="checkbox" name="bots_auto_raid" id="cfg_ar" <?= !empty($botCfg['bots_auto_raid']) ? 'checked' : '' ?>><label class="form-check-label" for="cfg_ar">Otomatik Yağma</label></div>
                                    <div class="col-5 form-check"><input class="form-check-input" type="checkbox" name="bots_auto_expand" id="cfg_ae" <?= !empty($botCfg['bots_auto_expand']) ? 'checked' : '' ?>><label class="form-check-label" for="cfg_ae">Yeni Köy Kurma</label></div>
                                    <hr class="my-2">
                                    <div class="col-12 form-check ms-2"><input class="form-check-input" type="checkbox" name="auto_robber_enabled" id="cfg_rob" <?= !empty($botCfg['auto_robber_enabled']) ? 'checked' : '' ?>><label class="form-check-label fw-bold" for="cfg_rob">Otomatik Haydut Kampı (Hedef / Aralık sn)</label></div>
                                    <div class="col-6"><input type="number" name="auto_robber_target" class="form-control form-control-sm" value="<?= (int)$botCfg['auto_robber_target'] ?>" min="1" max="100"></div>
                                    <div class="col-6"><input type="number" name="auto_robber_interval" class="form-control form-control-sm" value="<?= (int)$botCfg['auto_robber_interval'] ?>" min="30" max="3600"></div>
                                    <div class="col-6 form-check ms-2 mt-2"><input class="form-check-input" type="checkbox" name="auto_oasis_animals_enabled" id="cfg_oas" <?= !empty($botCfg['auto_oasis_animals_enabled']) ? 'checked' : '' ?>><label class="form-check-label" for="cfg_oas">Otomatik Vaha Hayvanı</label></div>
                                    <div class="col-5 mt-2"><input type="number" name="auto_oasis_interval" class="form-control form-control-sm" value="<?= (int)$botCfg['auto_oasis_interval'] ?>" min="60" max="3600"></div>
                                    <div class="col-12 form-check ms-2 mt-2"><input class="form-check-input" type="checkbox" name="auto_natar_enabled" id="cfg_nat" <?= !empty($botCfg['auto_natar_enabled']) ? 'checked' : '' ?>><label class="form-check-label" for="cfg_nat">Otomatik Natar (Hedef / Aralık sn)</label></div>
                                    <div class="col-6"><input type="number" name="auto_natar_target" class="form-control form-control-sm" value="<?= (int)$botCfg['auto_natar_target'] ?>" min="1" max="50"></div>
                                    <div class="col-6"><input type="number" name="auto_natar_interval" class="form-control form-control-sm" value="<?= (int)$botCfg['auto_natar_interval'] ?>" min="60" max="3600"></div>
                                    <input type="hidden" name="bot_tick_interval" value="<?= (int)$botCfg['bot_tick_interval'] ?>">
                                    <input type="hidden" name="default_aggression" value="<?= (int)$botCfg['default_aggression'] ?>">
                                    <div class="col-12 mt-2"><button type="submit" class="btn btn-primary btn-sm w-100">Bot AI Ayarlarını Kaydet</button></div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span>Mevcut Bot Oyuncular (<?= count($botUsers) ?>)</span>
                        <form method="POST" action="actions.php" class="d-flex gap-2 align-items-center">
                            <input type="hidden" name="sid" value="<?= $sid ?>">
                            <input type="hidden" name="action" value="bulk_bot_aggression">
                            <select name="aggression" class="form-select form-select-sm" style="width:auto">
                                <?php foreach ($aggrLabels as $ak => $al): ?>
                                    <option value="<?= $ak ?>" <?= $ak === 2 ? 'selected' : '' ?>><?= htmlspecialchars($al) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-sm btn-outline-warning">Tümüne Uygula</button>
                        </form>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-sm table-hover align-middle mb-0">
                                <thead><tr><th>UID</th><th>Ad</th><th>Irk</th><th>Köy</th><th>Saldırganlık</th><th>İşlem</th></tr></thead>
                                <tbody>
                                    <?php foreach ($botUsers as $bu): ?>
                                    <tr>
                                        <td><?= (int)$bu['uid'] ?></td>
                                        <td><?= htmlspecialchars($bu['username']) ?></td>
                                        <td><?= (int)$bu['tribe'] ?></td>
                                        <td><?= (int)$bu['vcnt'] ?></td>
                                        <td>
                                            <form method="POST" action="actions.php" class="d-flex gap-1">
                                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="set_bot_aggression"><input type="hidden" name="uid" value="<?= (int)$bu['uid'] ?>">
                                                <select name="aggression" class="form-select form-select-sm" style="width:120px" onchange="this.form.submit()">
                                                    <?php foreach ($aggrLabels as $ak => $al): ?>
                                                        <option value="<?= $ak ?>" <?= ((int)($bu['bot_aggression'] ?? 2) === $ak) ? 'selected' : '' ?>><?= htmlspecialchars($al) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </form>
                                        </td>
                                        <td>
                                            <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Bot silinsin mi?');">
                                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="delete_bot"><input type="hidden" name="uid" value="<?= (int)$bu['uid'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <!-- TAB: RESOURCES -->
            <?php elseif ($tab === 'resources'):
                $resTribe = $selectedVillage ? (int)($selectedVillage['tribe'] ?? 1) : 1;
                $resTribeMap = [1 => 'roman', 2 => 'teuton', 3 => 'gaul'];
                $resTribeDir = $resTribeMap[$resTribe] ?? 'general';
                $resTribeLabels = [1 => 'Romalı', 2 => 'Cermen', 3 => 'Galya', 5 => 'Natarlar'];
                $cdnFull = 'http://cdn.localtest.me/0.120.30/layout/images/building/full/';
                $resTribeMainImg = file_exists(dirname(__DIR__) . "/cdn/0.120.30/layout/images/building/full/{$resTribeDir}/g15.png")
                    ? $cdnFull . $resTribeDir . '/g15.png'
                    : $cdnFull . 'general/g15.png';
                $resTribeTownImg = file_exists(dirname(__DIR__) . "/cdn/0.120.30/layout/images/building/full/{$resTribeDir}/g24.png")
                    ? $cdnFull . $resTribeDir . '/g24.png'
                    : $cdnFull . 'general/g24.png';
            ?>
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span class="d-flex align-items-center gap-2">
                            <img src="<?= htmlspecialchars($resTribeMainImg) ?>" alt="" style="width:28px;height:28px;object-fit:contain;background:#fff;border:1px solid #b8b2a9;border-radius:3px;padding:1px;">
                            <span>Oyuncu Kaynakları & Depo Kapasitesi</span>
                            <?php if ($selectedVillage): ?>
                                <span class="badge bg-info text-dark">Irk: <?= $resTribeLabels[$resTribe] ?? 'Bilinmiyor' ?></span>
                            <?php endif; ?>
                        </span>
                        <?php if ($selectedVillage): ?>
                            <div class="d-flex gap-2 flex-wrap">
                                <form method="POST" action="actions.php" class="d-inline">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="wid" value="<?= $selectedWid ?>"><input type="hidden" name="action" value="fill_resources">
                                    <button type="submit" class="btn btn-success btn-sm"><i class="fa-solid fa-battery-full me-1"></i> Depoları Doldur</button>
                                </form>
                                <form method="POST" action="actions.php" class="d-inline">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="wid" value="<?= $selectedWid ?>"><input type="hidden" name="action" value="admin_super_pack">
                                    <button type="submit" class="btn btn-info btn-sm text-dark fw-bold"><i class="fa-solid fa-rocket me-1"></i> Süper Paket (100K)</button>
                                </form>
                                <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('10M Kaynak, 20M Depo, +50.000 Altın, +100.000 Gümüş ve 1 Yıllık Plus verilsin mi?');">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="wid" value="<?= $selectedWid ?>"><input type="hidden" name="action" value="admin_god_pack">
                                    <button type="submit" class="btn btn-warning btn-sm text-dark fw-bold"><i class="fa-solid fa-crown me-1"></i> Mega God Paketi</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <!-- Village Selector -->
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Düzenlenecek Köyü Seçin:</label>
                                <select class="form-select" onchange="location.href='index.php?sid=<?= $sid ?>&tab=resources&wid=' + this.value;">
                                    <?php foreach ($villagesList as $vl): ?>
                                        <option value="<?= $vl['wid'] ?>" <?= $vl['wid'] == $selectedWid ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($vl['username'] ?? 'Bilinmiyor') ?> - <?= htmlspecialchars($vl['vname']) ?> (ID: <?= $vl['wid'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <?php if ($selectedVillage): ?>
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="wid" value="<?= $selectedWid ?>">
                                <input type="hidden" name="action" value="update_resources">

                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label fw-bold text-success d-flex align-items-center gap-2"><img src="<?= $cdnFull ?>general/g1.png" alt="" style="width:26px;height:26px;object-fit:contain;"> Odun (Wood)</label>
                                        <input type="number" name="wood" class="form-control" value="<?= round($selectedVillage['wood']) ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-bold text-warning d-flex align-items-center gap-2"><img src="<?= $cdnFull ?>general/g2.png" alt="" style="width:26px;height:26px;object-fit:contain;"> Tuğla (Clay)</label>
                                        <input type="number" name="clay" class="form-control" value="<?= round($selectedVillage['clay']) ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-bold text-info d-flex align-items-center gap-2"><img src="<?= $cdnFull ?>general/g3.png" alt="" style="width:26px;height:26px;object-fit:contain;"> Demir (Iron)</label>
                                        <input type="number" name="iron" class="form-control" value="<?= round($selectedVillage['iron']) ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-bold text-warning d-flex align-items-center gap-2"><img src="<?= $cdnFull ?>general/g4.png" alt="" style="width:26px;height:26px;object-fit:contain;"> Tahıl (Crop)</label>
                                        <input type="number" name="crop" class="form-control" value="<?= round($selectedVillage['crop']) ?>" required>
                                    </div>

                                    <div class="col-md-3">
                                        <label class="form-label fw-bold d-flex align-items-center gap-2"><img src="<?= $cdnFull ?>general/g10.png" alt="" style="width:26px;height:26px;object-fit:contain;"> Depo Kapasitesi (maxstore)</label>
                                        <input type="number" name="maxstore" class="form-control" value="<?= round($selectedVillage['maxstore']) ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-bold d-flex align-items-center gap-2"><img src="<?= $cdnFull ?>general/g11.png" alt="" style="width:26px;height:26px;object-fit:contain;"> Ambar Kapasitesi (maxcrop)</label>
                                        <input type="number" name="maxcrop" class="form-control" value="<?= round($selectedVillage['maxcrop']) ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-bold d-flex align-items-center gap-2"><img src="<?= htmlspecialchars($resTribeMainImg) ?>" alt="" style="width:26px;height:26px;object-fit:contain;"> Köy Nüfusu (pop)</label>
                                        <input type="number" name="pop" class="form-control" value="<?= (int)$selectedVillage['pop'] ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label fw-bold d-flex align-items-center gap-2"><img src="<?= htmlspecialchars($resTribeTownImg) ?>" alt="" style="width:26px;height:26px;object-fit:contain;"> Kültür Puanı (cp)</label>
                                        <input type="number" name="cp" class="form-control" value="<?= round($selectedVillage['cp']) ?>" required>
                                    </div>

                                    <div class="col-12 mt-4">
                                        <button type="submit" class="btn btn-gold px-4">
                                            <i class="fa-solid fa-floppy-disk me-1"></i> Kaynak Değerlerini Kaydet
                                        </button>
                                    </div>
                                </div>
                            </form>

                            <hr class="border-secondary my-4">
                            <form method="POST" action="actions.php" class="row g-2 align-items-end">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="wid" value="<?= $selectedWid ?>">
                                <input type="hidden" name="action" value="admin_add_gold">
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-warning">Köy Sahibine Altın Ekle (+)</label>
                                    <input type="number" name="add_gold" class="form-control form-control-sm" value="1000" min="0">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small fw-bold text-secondary">Gümüş Ekle (+)</label>
                                    <input type="number" name="add_silver" class="form-control form-control-sm" value="2500" min="0">
                                </div>
                                <div class="col-md-3">
                                    <button type="submit" class="btn btn-sm btn-outline-warning w-100"><i class="fa-solid fa-coins me-1"></i>Altın &amp; Gümüş Gönder</button>
                                </div>
                            </form>
                        <?php endif; ?>

                    </div>
                </div>

            <!-- TAB: BUILDINGS -->
            <?php elseif ($tab === 'buildings'):
                $vTribe = 1;
                $vIsCapital = false;
                if ($selectedVillage) {
                    $vOwnerRow = query("SELECT `tribe` FROM `{$prefix}user` WHERE `uid`=?", [$selectedVillage['owner']])->fetch(PDO::FETCH_ASSOC);
                    $vTribe = $vOwnerRow ? (int)$vOwnerRow['tribe'] : 1;
                    $vIsCapital = !empty($selectedVillage['capitel']);
                }
                $tribeLabels = [1 => 'Romalı', 2 => 'Cermen', 3 => 'Galya', 5 => 'Natarlar'];
                // Tribe-restricted building IDs:
                // 31=City Wall (Roman 1), 32=Earth Wall (Teuton 2), 33=Palisade (Gaul 3)
                // 35=Brewery (Teuton 2), 36=Trapper (Gaul 3), 41=Horse Drinking Trough (Roman 1)
                $tribeAllowedMap = [
                    31 => [1, 5], 32 => [2, 5], 33 => [3, 5],
                    35 => [2], 36 => [3], 41 => [1], 40 => [1, 2, 3, 5]
                ];
                $getBuildingMax = function($btId, $isCap) {
                    $btId = (int)$btId;
                    if ($btId === 0) return 0;
                    if ($btId <= 4) return $isCap ? 20 : 10;
                    if (in_array($btId, [5, 6, 7, 8, 9], true)) return 5;
                    if ($btId === 23) return 10;
                    if ($btId === 40) return 100;
                    return 20;
                };
                $bMaxMap = [];
                foreach ($buildingNames as $btId => $btName) {
                    $bMaxMap[$btId] = $getBuildingMax($btId, $vIsCapital);
                }
                $tribeDirMap = [1 => 'roman', 2 => 'teuton', 3 => 'gaul'];
                $getBuildingImg = function($btId, $tribe) use ($tribeDirMap) {
                    $btId = (int)$btId;
                    if ($btId <= 0) return '';
                    $tDir = $tribeDirMap[(int)$tribe] ?? 'general';
                    $cdnBase = dirname(__DIR__) . '/cdn/0.120.30/layout/images/building/full/';
                    if (file_exists($cdnBase . $tDir . '/g' . $btId . '.png')) {
                        return 'http://cdn.localtest.me/0.120.30/layout/images/building/full/' . $tDir . '/g' . $btId . '.png';
                    }
                    if (file_exists($cdnBase . 'general/g' . $btId . '.png')) {
                        return 'http://cdn.localtest.me/0.120.30/layout/images/building/full/general/g' . $btId . '.png';
                    }
                    return '';
                };
            ?>
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span>
                            <i class="fa-solid fa-landmark me-2"></i>Köy Binaları Yönetimi
                            <?php if ($selectedVillage): ?>
                                <span class="badge bg-info text-dark ms-2">Irk: <?= $tribeLabels[$vTribe] ?? 'Bilinmiyor' ?></span>
                                <span class="badge <?= $vIsCapital ? 'bg-warning text-dark' : 'bg-secondary' ?> ms-1"><?= $vIsCapital ? 'Başkent (Kaynak Max 20)' : 'Normal Köy (Kaynak Max 10)' ?></span>
                            <?php endif; ?>
                        </span>
                        <?php if ($selectedVillage): ?>
                            <div class="d-flex gap-2">
                                <form method="POST" action="actions.php" class="d-inline">
                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                    <input type="hidden" name="wid" value="<?= $selectedWid ?>">
                                    <input type="hidden" name="action" value="max_all_buildings">
                                    <button type="submit" class="btn btn-warning btn-sm" onclick="return confirm('Tüm kaynak alanları ve binalar bu köyün ırkına/statüsüne göre azami seviyelerine yükseltilsin mi?');">
                                        <i class="fa-solid fa-angles-up me-1"></i> Tümünü Maksimum Seviyeye Çıkar
                                    </button>
                                </form>
                                <form method="POST" action="actions.php" class="d-inline">
                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                    <input type="hidden" name="wid" value="<?= $selectedWid ?>">
                                    <input type="hidden" name="action" value="finish_building_queue">
                                    <button type="submit" class="btn btn-success btn-sm">
                                        <i class="fa-solid fa-forward-fast me-1"></i> İnşaat Kuyruğunu Anında Bitir
                                    </button>
                                </form>
                                <form method="POST" action="actions.php" class="d-inline">
                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                    <input type="hidden" name="wid" value="<?= $selectedWid ?>">
                                    <input type="hidden" name="action" value="clear_rubble">
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <i class="fa-solid fa-broom me-1"></i> Molozları Temizle
                                    </button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <!-- Village Selector -->
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Düzenlenecek Köyü Seçin:</label>
                                <select class="form-select" onchange="location.href='index.php?sid=<?= $sid ?>&tab=buildings&wid=' + this.value;">
                                    <?php foreach ($villagesList as $vl): ?>
                                        <option value="<?= $vl['wid'] ?>" <?= $vl['wid'] == $selectedWid ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($vl['username'] ?? 'Bilinmiyor') ?> - <?= htmlspecialchars($vl['vname']) ?> (ID: <?= $vl['wid'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <?php if ($selectedVillage): ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-dark">
                                        <tr>
                                            <th>Konum</th>
                                            <th>Bölge</th>
                                            <th>Bina Türü</th>
                                            <th>Mevcut Seviye</th>
                                            <th>Moloz Durumu</th>
                                            <th>Seviye Güncelle</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($selectedFields as $f): ?>
                                            <tr>
                                                <td><b>#<?= $f['location'] ?></b></td>
                                                <td>
                                                    <?= $f['location'] <= 18 ? '<span class="badge bg-success">Hammadde Alanı</span>' : '<span class="badge bg-primary">Köy Merkezi</span>' ?>
                                                </td>
                                                <td>
                                                    <?php $bImg = $getBuildingImg($f['type'], $vTribe); ?>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <?php if ($bImg): ?>
                                                            <img src="<?= htmlspecialchars($bImg) ?>" alt="" class="bimg-preview" style="width:40px;height:40px;object-fit:contain;background:#f7f5f2;border:1px solid #b8b2a9;border-radius:3px;padding:2px;">
                                                        <?php else: ?>
                                                            <span class="bimg-empty d-inline-flex align-items-center justify-content-center" style="width:40px;height:40px;background:#f7f5f2;border:1px dashed #b8b2a9;border-radius:3px;color:#9a9389;"><i class="fa-regular fa-square"></i></span>
                                                        <?php endif; ?>
                                                        <b><?= $buildingNames[$f['type']] ?? 'Bilinmiyor (' . $f['type'] . ')' ?></b>
                                                    </div>
                                                </td>
                                                <td>
                                                    <span class="badge bg-warning text-dark fs-6">Lvl <?= $f['level'] ?></span>
                                                </td>
                                                <td>
                                                    <?= !empty($f['rubble']) ? '<span class="badge bg-danger">Moloz Var</span>' : '<span class="badge bg-secondary">Temiz</span>' ?>
                                                </td>
                                                <td>
                                                    <form method="POST" action="actions.php" class="d-flex gap-2">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="wid" value="<?= $selectedWid ?>">
                                                        <input type="hidden" name="location" value="<?= $f['location'] ?>">
                                                        <input type="hidden" name="action" value="update_single_building">
                                                        
                                                        <?php
                                                        $curMax = $bMaxMap[$f['type']] ?? ($f['location'] <= 18 ? ($vIsCapital ? 20 : 10) : 20);
                                                        if ($f['location'] > 18): ?>
                                                            <select name="type" class="form-select form-select-sm" style="width: 175px;" onchange="var opt=this.options[this.selectedIndex]; var m=opt.getAttribute('data-max')||20; var inp=this.form.querySelector('input[name=level]'); inp.max=m; if(parseInt(inp.value)>parseInt(m)) inp.value=m; var sp=this.form.querySelector('.bmax-hint'); if(sp) sp.textContent='Max '+m; var tr=this.closest('tr'); if(tr){ var imgUrl=opt.getAttribute('data-img')||''; var im=tr.querySelector('.bimg-preview'); if(im && imgUrl){ im.src=imgUrl; } }">
                                                                <?php foreach ($buildingNames as $btId => $btName):
                                                                    if ($btId > 4 || $btId == 0):
                                                                        if (isset($tribeAllowedMap[$btId]) && !in_array($vTribe, $tribeAllowedMap[$btId], true) && $btId != $f['type']) continue;
                                                                ?>
                                                                        <option value="<?= $btId ?>" data-max="<?= $bMaxMap[$btId] ?? 20 ?>" data-img="<?= htmlspecialchars($getBuildingImg($btId, $vTribe)) ?>" <?= $btId == $f['type'] ? 'selected' : '' ?>><?= $btName ?> (Max <?= $bMaxMap[$btId] ?? 20 ?>)</option>
                                                                <?php endif; endforeach; ?>
                                                            </select>
                                                        <?php else: ?>
                                                            <input type="hidden" name="type" value="<?= $f['type'] ?>">
                                                        <?php endif; ?>

                                                        <input type="number" name="level" class="form-control form-control-sm" style="width: 75px;" value="<?= $f['level'] ?>" min="0" max="<?= $curMax ?>" required>
                                                        <small class="text-secondary align-self-center bmax-hint" style="min-width:46px;">Max <?= $curMax ?></small>
                                                        <button type="submit" class="btn btn-outline-warning btn-sm">
                                                            <i class="fa-solid fa-check"></i>
                                                        </button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>

            <!-- TAB: TROOPS -->
            <?php elseif ($tab === 'troops'):
                $tTribe = $selectedVillage ? (int)($selectedVillage['tribe'] ?? 1) : 1;
                $tTribeMap = [1 => 'roman', 2 => 'teuton', 3 => 'gaul'];
                $tTribeDir = $tTribeMap[$tTribe] ?? 'roman';
                $tTribeLabels = [1 => 'Romalı', 2 => 'Cermen', 3 => 'Galya', 5 => 'Natarlar'];
                $tUnitNames = [
                    1 => [1=>'Lejyoner', 2=>'Pretoryan', 3=>'Emperyan', 4=>'Equites Legati', 5=>'Equites Imperatoris', 6=>'Equites Caesaris', 7=>'Koçbaşı', 8=>'Ateş Mancınığı', 9=>'Senatör', 10=>'Göçmen'],
                    2 => [1=>'Tokmak Sallayan', 2=>'Mızrakçı', 3=>'Baltacı', 4=>'Casus', 5=>'Paladin', 6=>'Toyton', 7=>'Koçbaşı', 8=>'Mancınık', 9=>'Reis', 10=>'Göçmen'],
                    3 => [1=>'Phalanx', 2=>'Kılıçlı', 3=>'Casus', 4=>'Toytat Şimşeği', 5=>'Druid', 6=>'Haeduan', 7=>'Koçbaşı', 8=>'Mancınık', 9=>'Kabile Reisi', 10=>'Göçmen'],
                ];
                $curUnitNames = $tUnitNames[$tTribe] ?? $tUnitNames[1];
                $unitCdnBase = 'http://cdn.localtest.me/0.120.30/layout/images/unit/full/' . $tTribeDir . '/' . $tTribeDir . '_u';
            ?>
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span class="d-flex align-items-center gap-2">
                            <img src="<?= $unitCdnBase ?>1.png" alt="" style="width:28px;height:28px;object-fit:contain;background:#fff;border:1px solid #b8b2a9;border-radius:3px;padding:1px;">
                            <span>Askeri Birlik Yönetimi</span>
                            <?php if ($selectedVillage): ?>
                                <span class="badge bg-info text-dark">Irk: <?= $tTribeLabels[$tTribe] ?? 'Bilinmiyor' ?></span>
                            <?php endif; ?>
                        </span>
                        <?php if ($selectedVillage): ?>
                            <form method="POST" action="actions.php" class="d-inline">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="wid" value="<?= $selectedWid ?>">
                                <input type="hidden" name="action" value="add_troops_pack">
                                <input type="hidden" name="pack_amount" value="500">
                                <button type="submit" class="btn btn-warning btn-sm">
                                    <i class="fa-solid fa-plus me-1"></i> +500 Asker Takviyesi Ekle
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <!-- Village Selector -->
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label fw-bold">Düzenlenecek Köyü Seçin:</label>
                                <select class="form-select" onchange="location.href='index.php?sid=<?= $sid ?>&tab=troops&wid=' + this.value;">
                                    <?php foreach ($villagesList as $vl): ?>
                                        <option value="<?= $vl['wid'] ?>" <?= $vl['wid'] == $selectedWid ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($vl['username'] ?? 'Bilinmiyor') ?> - <?= htmlspecialchars($vl['vname']) ?> (ID: <?= $vl['wid'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <?php if ($selectedVillage): ?>
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="wid" value="<?= $selectedWid ?>">
                                <input type="hidden" name="action" value="update_troops">

                                <div class="row g-3">
                                    <?php for ($i = 1; $i <= 10; $i++): ?>
                                        <div class="col-md-3">
                                            <label class="form-label fw-bold d-flex align-items-center gap-2">
                                                <img src="<?= $unitCdnBase . $i ?>.png" alt="" style="width:34px;height:34px;object-fit:contain;background:#f7f5f2;border:1px solid #b8b2a9;border-radius:3px;padding:2px;">
                                                <span><?= htmlspecialchars($curUnitNames[$i] ?? ("Birlik {$i}")) ?> <small class="text-secondary">(u<?= $i ?>)</small></span>
                                            </label>
                                            <input type="number" name="u<?= $i ?>" class="form-control" value="<?= (int)($selectedTroops["u{$i}"] ?? 0) ?>" min="0">
                                        </div>
                                    <?php endfor; ?>

                                    <div class="col-12 mt-4">
                                        <button type="submit" class="btn btn-gold px-4">
                                            <i class="fa-solid fa-floppy-disk me-1"></i> Asker Sayılarını Kaydet
                                        </button>
                                    </div>
                                </div>
                            </form>
                        <?php endif; ?>

                    </div>
                </div>

            <!-- TAB: ANNOUNCEMENTS -->
            <?php elseif ($tab === 'announcements'): ?>
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="fa-solid fa-bullhorn me-2"></i>Duyurular & Önemli Sistem Mesajları</span>
                        <button class="btn btn-gold btn-sm" data-bs-toggle="modal" data-bs-target="#newAnnModal">
                            <i class="fa-solid fa-plus me-1"></i> Yeni Duyuru Ekle
                        </button>
                    </div>
                    <div class="card-body">
                        <p class="text-secondary small">
                            Buradaki aktif duyurular, oyunun sol alt köşesindeki "Önemli Sistem Mesajı" ikonuna tıklandığında oyunculara açılan pencerede görüntülenir.
                        </p>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>ID</th>
                                        <th>Başlık</th>
                                        <th>İçerik Özeti</th>
                                        <th>Durum</th>
                                        <th>Tarih</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($announcements)): ?>
                                        <tr><td colspan="6" class="text-center py-4 text-secondary">Henüz yayınlanmış bir duyuru bulunmuyor.</td></tr>
                                    <?php else: foreach ($announcements as $ann): ?>
                                        <tr>
                                            <td><b>#<?= $ann['id'] ?></b></td>
                                            <td class="fw-bold text-warning"><?= htmlspecialchars($ann['title']) ?></td>
                                            <td style="max-width: 350px;" class="text-truncate"><?= strip_tags($ann['content']) ?></td>
                                            <td>
                                                <?= $ann['active'] ? '<span class="badge bg-success">Aktif (Yayında)</span>' : '<span class="badge bg-secondary">Pasif</span>' ?>
                                            </td>
                                            <td><?= date('d.m.Y H:i', $ann['created_at']) ?></td>
                                            <td>
                                                <form method="POST" action="actions.php" class="d-inline">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                                    <input type="hidden" name="ann_id" value="<?= $ann['id'] ?>">
                                                    <input type="hidden" name="action" value="toggle_announcement">
                                                    <button type="submit" class="btn btn-sm <?= $ann['active'] ? 'btn-outline-warning' : 'btn-outline-success' ?>">
                                                        <i class="fa-solid <?= $ann['active'] ? 'fa-eye-slash' : 'fa-eye' ?>"></i>
                                                    </button>
                                                </form>
                                                <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Bu duyuruyu silmek istediğinize emin misiniz?');">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                                    <input type="hidden" name="ann_id" value="<?= $ann['id'] ?>">
                                                    <input type="hidden" name="action" value="delete_announcement">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header"><i class="fa-solid fa-envelope me-2"></i>Oyun İçi Sistem Mesajı (IGM / Bildirim) Gönder</div>
                    <div class="card-body">
                        <form method="POST" action="actions.php" class="row g-2 mb-3">
                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_send_igm">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Hedef Oyuncu UID (0 = Tümü)</label>
                                <input type="number" name="target_uid" class="form-control form-control-sm" value="0" min="0">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Mesaj Başlığı</label>
                                <input type="text" name="title" class="form-control form-control-sm" value="Yönetici Duyurusu" required>
                            </div>
                            <div class="col-md-5">
                                <label class="form-label small fw-bold">Mesaj İçeriği *</label>
                                <div class="input-group input-group-sm">
                                    <input type="text" name="message" class="form-control" placeholder="Oyunculara anlık mesaj..." required>
                                    <button type="submit" class="btn btn-gold">Gönder</button>
                                </div>
                            </div>
                        </form>
                        <div class="border-top border-secondary pt-2 d-flex flex-wrap gap-2 align-items-center">
                            <span class="small fw-bold text-secondary">Hazır Şablonlar:</span>
                            <?php foreach (['maintenance'=>'Planlı Bakım','happy_hour'=>'Happy Hour','ww_soon'=>'WW Yaklaşıyor','season_end'=>'Sezon Sonu'] as $tk => $tl): ?>
                            <form method="POST" action="actions.php" class="d-inline">
                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_send_template_igm"><input type="hidden" name="template_key" value="<?= $tk ?>">
                                <button type="submit" class="btn btn-sm btn-outline-warning py-0 px-2"><?= $tl ?></button>
                            </form>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- New Announcement Modal -->
                <div class="modal fade" id="newAnnModal" tabindex="-1">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content bg-dark border-secondary text-light">
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="save_announcement">
                                <div class="modal-header border-secondary">
                                    <h5 class="modal-title text-warning"><i class="fa-solid fa-bullhorn me-2"></i>Yeni Sistem Duyurusu Oluştur</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label">Duyuru Başlığı *</label>
                                        <input type="text" name="title" class="form-control" placeholder="Örn: Sunucu Güncellemesi ve Bakım Bilgisi" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Duyuru Metni (HTML Destekli) *</label>
                                        <textarea name="content" class="form-control" rows="6" placeholder="<p>Duyuru detayları buraya gelecektir...</p>" required></textarea>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="active" id="annActive" checked>
                                        <label class="form-check-label" for="annActive">Hemen Yayına Al (Aktif)</label>
                                    </div>
                                </div>
                                <div class="modal-footer border-secondary">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                                    <button type="submit" class="btn btn-gold">Duyuruyu Yayınla</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

            <!-- TAB: SERVERS -->
            <?php elseif ($tab === 'servers'): ?>
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="fa-solid fa-server me-2"></i>Sunucu Dünyaları Yönetimi</span>
                        <button class="btn btn-gold btn-sm" data-bs-toggle="modal" data-bs-target="#newServerModal">
                            <i class="fa-solid fa-plus me-1"></i> Yeni Oyun Dünyası Ekle
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th>SID</th>
                                        <th>Sunucu Adı</th>
                                        <th>Bayrak</th>
                                        <th>Etiket</th>
                                        <th>Dizin</th>
                                        <th>Önek (Prefix)</th>
                                        <th>Dünya Hızı</th>
                                        <th>Asker Hızı</th>
                                        <th>Durum</th>
                                        <th>İşlemler</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($servers as $srv): ?>
                                        <tr>
                                            <td><b>#<?= $srv['sid'] ?></b></td>
                                            <td class="fw-bold text-warning"><?= htmlspecialchars($srv['name']) ?></td>
                                            <?php $rowFlag = tk_normalize_server_country($srv['country'] ?? 'en'); $rowFlagMeta = $serverFlagOpts[$rowFlag] ?? $serverFlagOpts['en']; ?>
                                            <td><span class="badge bg-dark border border-secondary"><?= $rowFlagMeta['emoji'] ?> <?= strtoupper($rowFlag) ?></span></td>
                                            <td><span class="badge bg-secondary"><?= htmlspecialchars($srv['tag']) ?></span></td>
                                            <td><code><?= htmlspecialchars($srv['folder']) ?></code></td>
                                            <td><code><?= htmlspecialchars($srv['prefix']) ?></code></td>
                                            <td class="text-warning"><?= $srv['speed_world'] ?>x</td>
                                            <td class="text-danger"><?= $srv['speed_unit'] ?>x</td>
                                            <td>
                                                <?php if (!empty($srv['ended'])): ?>
                                                    <span class="badge bg-secondary">Bitti</span>
                                                <?php elseif (!empty($srv['maintenance'])): ?>
                                                    <span class="badge bg-danger">Bakımda</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">Aktif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="index.php?sid=<?= $srv['sid'] ?>" class="btn btn-sm btn-outline-warning" title="Bu Sunucuyu Yönet">
                                                    <i class="fa-solid fa-sliders"></i>
                                                </a>
                                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editServerModal<?= $srv['sid'] ?>" title="Oyun Dünyasını Düzenle">
                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="modal" data-bs-target="#installServerModal<?= $srv['sid'] ?>" title="Dünyayı Kur / Haritayı Başlat">
                                                    <i class="fa-solid fa-download"></i>
                                                </button>
                                                <?php if (empty($srv['maintenance']) && empty($srv['ended'])): ?>
                                                    <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Sunucu bakıma alınıp kapatılsın mı?');">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="target_sid" value="<?= $srv['sid'] ?>"><input type="hidden" name="action" value="close_server">
                                                        <button type="submit" class="btn btn-sm btn-outline-secondary" title="Kapat (Bakım)"><i class="fa-solid fa-lock"></i></button>
                                                    </form>
                                                <?php else: ?>
                                                    <form method="POST" action="actions.php" class="d-inline">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="target_sid" value="<?= $srv['sid'] ?>"><input type="hidden" name="action" value="open_server">
                                                        <button type="submit" class="btn btn-sm btn-outline-success" title="Sunucuyu Aç"><i class="fa-solid fa-lock-open"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if (empty($srv['ended'])): ?>
                                                    <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Bu oyun dünyası BİTİRİLDİ olarak işaretlensin mi?');">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="target_sid" value="<?= $srv['sid'] ?>"><input type="hidden" name="action" value="end_server">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Dünyayı Bitir"><i class="fa-solid fa-flag-checkered"></i></button>
                                                    </form>
                                                <?php endif; ?>
                                                <?php if ($srv['sid'] != 1): ?>
                                                    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteServerModal<?= $srv['sid'] ?>" title="Sunucuyu Sil">
                                                        <i class="fa-solid fa-trash"></i>
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <?php
                        $activePrefixes = array_map(function($sv) { return $sv['prefix']; }, $servers);
                        $allDbTables = query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                        $orphanPrefixes = [];
                        foreach ($allDbTables as $tblName) {
                            if (preg_match('/^(s[0-9]+_)/', $tblName, $m)) {
                                $p = $m[1];
                                if ($p !== 's1_' && !in_array($p, $activePrefixes, true)) {
                                    $orphanPrefixes[$p] = ($orphanPrefixes[$p] ?? 0) + 1;
                                }
                            }
                        }
                        if (!empty($orphanPrefixes)):
                        ?>
                        <div class="alert alert-warning mt-3 mb-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
                            <div>
                                <strong><i class="fa-solid fa-database me-1"></i>Silinmiş Sunuculardan Kalan Yetim Tablolar:</strong>
                                <?php foreach ($orphanPrefixes as $opPref => $opCnt): ?>
                                    <span class="badge bg-dark text-warning ms-1"><?= htmlspecialchars($opPref) ?>* (<?= $opCnt ?> tablo)</span>
                                <?php endforeach; ?>
                            </div>
                            <div class="d-flex gap-2">
                                <?php foreach ($orphanPrefixes as $opPref => $opCnt): ?>
                                <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('<?= htmlspecialchars($opPref) ?>* önekli <?= $opCnt ?> tablo ve klasörü kalıcı olarak silinsin mi?');">
                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                    <input type="hidden" name="action" value="drop_orphan_prefix">
                                    <input type="hidden" name="orphan_prefix" value="<?= htmlspecialchars($opPref) ?>">
                                    <button type="submit" class="btn btn-sm btn-danger"><i class="fa-solid fa-trash me-1"></i><?= htmlspecialchars($opPref) ?>* Temizle</button>
                                </form>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>

                        <form method="POST" action="actions.php" class="row g-2 align-items-end border-top border-secondary pt-3 mt-3">
                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_clone_server_template">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold"><i class="fa-solid fa-clone me-1"></i>Ayarları Klonlanacak Sunucu</label>
                                <select name="source_sid" class="form-select form-select-sm">
                                    <?php foreach ($servers as $sv): ?><option value="<?= (int)$sv['sid'] ?>">#<?= (int)$sv['sid'] ?> <?= htmlspecialchars($sv['name']) ?> (<?= (int)$sv['speed_world'] ?>x)</option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4"><label class="form-label small fw-bold">Yeni Dünya Adı</label><input type="text" name="new_name" class="form-control form-control-sm" placeholder="Örn: Sancak Speed 2" required></div>
                            <div class="col-md-2"><label class="form-label small fw-bold">Kısa Ad (Tag)</label><input type="text" name="new_tag" class="form-control form-control-sm" placeholder="Örn: s2" required></div>
                            <div class="col-md-3"><button type="submit" class="btn btn-sm btn-outline-info w-100"><i class="fa-solid fa-copy me-1"></i>Şablondan Klonla</button></div>
                        </form>
                    </div>
                </div>

                <?php foreach ($servers as $srv): if ($srv['sid'] != 1): ?>
                <!-- Delete Server Modal #<?= $srv['sid'] ?> -->
                <div class="modal fade" id="deleteServerModal<?= $srv['sid'] ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content bg-dark border-secondary text-light">
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="del_sid" value="<?= $srv['sid'] ?>">
                                <input type="hidden" name="action" value="delete_server">
                                <div class="modal-header border-secondary">
                                    <h5 class="modal-title text-danger"><i class="fa-solid fa-trash-can me-2"></i>Sunucuyu Sil: <?= htmlspecialchars($srv['name']) ?></h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <p><strong>#<?= $srv['sid'] ?> <?= htmlspecialchars($srv['name']) ?></strong> sunucusunu silmek üzeresiniz.</p>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" name="drop_tables" value="1" id="delTbl<?= $srv['sid'] ?>" checked>
                                        <label class="form-check-label text-warning fw-bold" for="delTbl<?= $srv['sid'] ?>">
                                            Veritabanı tablolarını da kalıcı olarak sil (<code><?= htmlspecialchars($srv['prefix']) ?>*</code>)
                                        </label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="drop_folder" value="1" id="delDir<?= $srv['sid'] ?>" checked>
                                        <label class="form-check-label" for="delDir<?= $srv['sid'] ?>">
                                            Dünya klasörünü de sil (<code>game/<?= htmlspecialchars(rtrim($srv['prefix'], '_')) ?></code>)
                                        </label>
                                    </div>
                                </div>
                                <div class="modal-footer border-secondary">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                                    <button type="submit" class="btn btn-danger"><i class="fa-solid fa-trash me-1"></i>Sunucuyu Sil</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endif; endforeach; ?>

                <?php foreach ($servers as $srv): ?>
                <!-- Install/Refresh Server Modal #<?= $srv['sid'] ?> -->
                <div class="modal fade" id="installServerModal<?= $srv['sid'] ?>" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content bg-dark">
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $srv['sid'] ?>">
                                <input type="hidden" name="action" value="install_server">
                                <div class="modal-header">
                                    <h5 class="modal-title text-warning"><i class="fa-solid fa-download me-2"></i>Dünyayı Kur / Haritayı Yenile (#<?= $srv['sid'] ?>)</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <p class="mb-2 fw-bold">Bu sunucunun tabloları ve haritası kurulsun/yenilensin mi?</p>
                                    <div class="small text-secondary">
                                        <b>Sunucu:</b> <?= htmlspecialchars($srv['name']) ?> (<code><?= htmlspecialchars($srv['prefix']) ?>*</code>)
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">İptal</button>
                                    <button type="submit" class="btn btn-gold btn-sm"><i class="fa-solid fa-download me-1"></i>Evet, Kur / Yenile</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <!-- Edit Server Modal #<?= $srv['sid'] ?> -->
                <div class="modal fade" id="editServerModal<?= $srv['sid'] ?>" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content bg-dark border-secondary text-light">
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="server_sid" value="<?= $srv['sid'] ?>">
                                <input type="hidden" name="action" value="save_server">
                                <div class="modal-header border-secondary">
                                    <h5 class="modal-title text-warning"><i class="fa-solid fa-pen-to-square me-2"></i>Oyun Dünyasını Düzenle (#<?= $srv['sid'] ?>)</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label">Sunucu Adı *</label>
                                        <input type="text" name="name" class="form-control" value="<?= htmlspecialchars($srv['name']) ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Kısa Ad / Etiket (Tag) *</label>
                                        <input type="text" name="tag" class="form-control" value="<?= htmlspecialchars($srv['tag']) ?>" required>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="form-label"><i class="fa-solid fa-flag me-1 text-info"></i>Bayrak / Ülke</label>
                                            <?php $mCountry = tk_normalize_server_country($srv['country'] ?? 'en'); ?>
                                            <select name="country" class="form-select">
                                                <?php foreach ($serverFlagOpts as $fCode => $fMeta): ?>
                                                    <option value="<?= htmlspecialchars($fCode) ?>" <?= $mCountry === $fCode ? 'selected' : '' ?>><?= $fMeta['emoji'] ?> <?= htmlspecialchars($fMeta['label']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label">Bölge (Region)</label>
                                            <?php $mRegion = trim((string)($srv['region'] ?? '')); ?>
                                            <select name="region" class="form-select">
                                                <?php foreach ($serverRegionOpts as $rKey => $rLbl): ?>
                                                    <option value="<?= htmlspecialchars($rKey) ?>" <?= $mRegion === $rKey ? 'selected' : '' ?>><?= htmlspecialchars($rLbl) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Klasör / URL *</label>
                                        <input type="text" name="folder" class="form-control" value="<?= htmlspecialchars($srv['folder']) ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Tablo Öneki (Prefix) *</label>
                                        <input type="text" name="prefix" class="form-control" value="<?= htmlspecialchars($srv['prefix']) ?>" required>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="form-label">Dünya Hızı</label>
                                            <input type="number" name="speed_world" class="form-control" value="<?= (int)$srv['speed_world'] ?>" min="1" required>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label">Asker Hızı</label>
                                            <input type="number" name="speed_unit" class="form-control" value="<?= (int)$srv['speed_unit'] ?>" min="1" required>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Açılış Zamanı (Unix Timestamp)</label>
                                        <input type="text" name="start" class="form-control" value="<?= htmlspecialchars((string)($srv['start'] ?? time())) ?>">
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" name="allow_signup" id="srvSignup<?= $srv['sid'] ?>" <?= !empty($srv['allow_signup']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="srvSignup<?= $srv['sid'] ?>">Kayıtlara Açık</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="recommended" id="srvRec<?= $srv['sid'] ?>" <?= !empty($srv['recommended']) ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="srvRec<?= $srv['sid'] ?>">Önerilen Dünya</label>
                                    </div>
                                </div>
                                <div class="modal-footer border-secondary">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                                    <button type="submit" class="btn btn-gold">Değişiklikleri Kaydet</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>

                <!-- New Server Modal -->
                <div class="modal fade" id="newServerModal" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content bg-dark border-secondary text-light">
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="save_server">
                                <div class="modal-header border-secondary">
                                    <h5 class="modal-title text-warning"><i class="fa-solid fa-server me-2"></i>Yeni Sunucu Dünyası Ekle</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label">Sunucu Adı *</label>
                                        <input type="text" name="name" class="form-control" placeholder="Örn: Speed World x100" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Etiket (Tag) *</label>
                                        <input type="text" name="tag" class="form-control" placeholder="Örn: s2" required>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="form-label"><i class="fa-solid fa-flag me-1 text-info"></i>Bayrak / Ülke</label>
                                            <select name="country" class="form-select">
                                                <?php foreach ($serverFlagOpts as $fCode => $fMeta): ?>
                                                    <option value="<?= htmlspecialchars($fCode) ?>" <?= $fCode === 'tr' ? 'selected' : '' ?>><?= $fMeta['emoji'] ?> <?= htmlspecialchars($fMeta['label']) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label">Bölge (Region)</label>
                                            <select name="region" class="form-select">
                                                <?php foreach ($serverRegionOpts as $rKey => $rLbl): ?>
                                                    <option value="<?= htmlspecialchars($rKey) ?>"><?= htmlspecialchars($rLbl) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Klasör / URL (Otomatik oluşturulur)</label>
                                        <input type="text" name="folder" class="form-control" placeholder="Boş bırakılırsa otomatik (örn: http://ks2.localtest.me)">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Tablo Öneki / Prefix (Otomatik)</label>
                                        <input type="text" name="prefix" class="form-control" placeholder="Boş bırakılırsa otomatik (örn: s2_)">
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="form-label">Dünya Hızı</label>
                                            <input type="number" name="speed_world" class="form-control" value="10" required>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label">Asker Hızı</label>
                                            <input type="number" name="speed_unit" class="form-control" value="10" required>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Açılış Zamanı (Unix Timestamp veya Boş)</label>
                                        <input type="text" name="start" class="form-control" placeholder="Örn: <?= time() ?>">
                                    </div>
                                </div>
                                <div class="modal-footer border-secondary">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                                    <button type="submit" class="btn btn-gold">Sunucuyu Oluştur</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

            <!-- TAB: PORTAL (NEWS & CALENDAR) -->
            <?php elseif ($tab === 'portal'): ?>
                <div class="row g-4">
                    <!-- Kingdoms News CMS -->
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-0 fw-bold text-warning"><i class="fa-solid fa-bullhorn me-2 text-warning"></i>Kingdoms Haberleri Yönetimi</h6>
                                    <small class="text-secondary">Lobide sol panelde görünen Kingdoms haberlerini yönetin</small>
                                </div>
                                <button type="button" class="btn btn-sm btn-gold" data-bs-toggle="modal" data-bs-target="#newNewsModal">
                                    <i class="fa-solid fa-plus me-1"></i> Yeni Haber
                                </button>
                            </div>
                            <div class="card-body p-3">
                                <?php
                                $adminNews = [];
                                try {
                                    $adminNews = query("SELECT * FROM `global_news` ORDER BY `published_at` DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
                                } catch (Throwable $e) {}
                                ?>
                                <?php if (!empty($adminNews)): ?>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle mb-0">
                                        <thead class="table-dark">
                                            <tr>
                                                <th>Başlık</th>
                                                <th>Tarih</th>
                                                <th>Durum</th>
                                                <th class="text-center">İşlemler</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($adminNews as $an): ?>
                                            <tr>
                                                <td><b><?= htmlspecialchars($an['title']) ?></b></td>
                                                <td><small class="text-secondary"><?= date('d.m.Y H:i', (int)$an['published_at']) ?></small></td>
                                                <td><?= !empty($an['is_active']) ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Pasif</span>' ?></td>
                                                <td class="text-center">
                                                    <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Bu haberi silmek istediğinize emin misiniz?');">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="action" value="delete_news">
                                                        <input type="hidden" name="news_id" value="<?= (int)$an['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Sil"><i class="fa-solid fa-trash"></i></button>
                                                    </form>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php else: ?>
                                <div class="text-center text-secondary py-3">Kayıtlı haber bulunmuyor.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Game World Calendar CMS -->
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header py-3 d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-0 fw-bold text-warning"><i class="fa-solid fa-calendar-days me-2 text-primary"></i>Oyun Dünyası Takvimi Yönetimi</h6>
                                    <small class="text-secondary">Lobide görünen gerçek oyun dünyalarına ek takvim duyurularını yönetin</small>
                                </div>
                                <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#newCalendarModal">
                                    <i class="fa-solid fa-plus me-1"></i> Yeni Takvim Kaydı
                                </button>
                            </div>
                            <div class="card-body p-3">
                                <?php
                                $adminCalEvents = [];
                                try {
                                    $adminCalEvents = query("SELECT * FROM `global_calendar` ORDER BY `start_at` ASC")->fetchAll(PDO::FETCH_ASSOC);
                                } catch (Throwable $e) {}
                                ?>
                                <?php if (!empty($adminCalEvents)): ?>
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered align-middle mb-0">
                                        <thead class="table-dark">
                                            <tr>
                                                <th>Dünya Adı</th>
                                                <th>Hız / Bölge</th>
                                                <th>Tarih</th>
                                                <th>Durum</th>
                                                <th class="text-center">İşlemler</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($adminCalEvents as $ce): ?>
                                            <tr>
                                                <td><b><?= htmlspecialchars($ce['name']) ?></b></td>
                                                <td><?= (int)$ce['speed'] ?>x (<?= htmlspecialchars($ce['region']) ?>)</td>
                                                <td><small class="text-secondary"><?= date('d.m.Y H:i', (int)$ce['start_at']) ?></small></td>
                                                <td><span class="badge bg-info text-dark"><?= htmlspecialchars($ce['status']) ?></span></td>
                                                <td class="text-center">
                                                    <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Bu takvim kaydını silmek istediğinize emin misiniz?');">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="action" value="delete_calendar">
                                                        <input type="hidden" name="cal_id" value="<?= (int)$ce['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Sil"><i class="fa-solid fa-trash"></i></button>
                                                    </form>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php else: ?>
                                <div class="text-center text-secondary py-3">Ek takvim kaydı yok; lobide yalnızca kurulu gerçek oyun dünyaları gösteriliyor.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <?php
                    $portalSiteSettings = file_exists(__DIR__ . '/../site_settings.json') ? (json_decode(file_get_contents(__DIR__ . '/../site_settings.json'), true) ?: []) : [];
                    $portalBranding = file_exists(__DIR__ . '/../branding.json') ? (json_decode(file_get_contents(__DIR__ . '/../branding.json'), true) ?: []) : [];
                    $lobbyHeaderMenu = $portalSiteSettings['lobby_header_menu'] ?? [];
                    ?>
                    <!-- Portal Meta & Links -->
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header py-3">
                                <h6 class="mb-0 fw-bold text-warning"><i class="fa-solid fa-globe me-2 text-success"></i>Portal Site &amp; Topluluk Bağlantıları</h6>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" enctype="multipart/form-data">
                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                    <input type="hidden" name="action" value="save_portal_settings">
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Site Başlığı</label>
                                            <input type="text" name="site_title" class="form-control form-control-sm" value="<?= htmlspecialchars($portalSiteSettings['site_title'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Hero Başlık</label>
                                            <input type="text" name="hero_title" class="form-control form-control-sm" value="<?= htmlspecialchars($portalSiteSettings['hero_title'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-bold">Site Açıklaması</label>
                                        <input type="text" name="site_description" class="form-control form-control-sm" value="<?= htmlspecialchars($portalSiteSettings['site_description'] ?? '') ?>">
                                    </div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">Yardım Merkezi URL</label>
                                            <input type="text" name="help_center_url" class="form-control form-control-sm" value="<?= htmlspecialchars($portalSiteSettings['help_center_url'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">Forum URL</label>
                                            <input type="text" name="forum_url" class="form-control form-control-sm" value="<?= htmlspecialchars($portalSiteSettings['forum_url'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">Discord URL</label>
                                            <input type="text" name="social_discord" class="form-control form-control-sm" value="<?= htmlspecialchars($portalSiteSettings['social_discord'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Ana Sayfa Logo URL</label>
                                            <input type="text" name="homepage_logo_url" class="form-control form-control-sm" value="<?= htmlspecialchars($portalSiteSettings['homepage_logo'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Lobi Logo URL</label>
                                            <input type="text" name="lobby_logo_url" class="form-control form-control-sm" value="<?= htmlspecialchars($portalSiteSettings['lobby_logo'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <hr class="my-3">
                                    <h6 class="fw-bold text-info mb-2"><i class="fa-solid fa-file-contract me-1"></i>Kayıt Sonrası Kullanım Koşulları Modalı (mellon c-account-terms)</h6>
                                    <input type="hidden" name="account_terms_present" value="1">
                                    <div class="form-check form-switch mb-2">
                                        <?php $atEnabled = !isset($portalSiteSettings['account_terms_enabled']) || !empty($portalSiteSettings['account_terms_enabled']); ?>
                                        <input class="form-check-input" type="checkbox" id="accountTermsEnabledSwitch" name="account_terms_enabled" value="1" <?= $atEnabled ? 'checked' : '' ?>>
                                        <label class="form-check-label small fw-bold" for="accountTermsEnabledSwitch">Kayıt sonrası kullanım koşulları modalını göster</label>
                                    </div>
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Modal Başlığı</label>
                                            <input type="text" name="account_terms_title" class="form-control form-control-sm" placeholder="Sancak Savaşları kullanım koşullarını güncelledi" value="<?= htmlspecialchars($portalSiteSettings['account_terms_title'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small fw-bold">İptal Butonu Metni</label>
                                            <input type="text" name="account_terms_cancel_text" class="form-control form-control-sm" placeholder="İPTAL ET" value="<?= htmlspecialchars($portalSiteSettings['account_terms_cancel_text'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small fw-bold">Kabul Butonu Metni</label>
                                            <input type="text" name="account_terms_accept_text" class="form-control form-control-sm" placeholder="KABUL ET" value="<?= htmlspecialchars($portalSiteSettings['account_terms_accept_text'] ?? '') ?>">
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">Koşullar İçeriği (HTML destekli)</label>
                                        <textarea name="account_terms_content" rows="6" class="form-control form-control-sm" placeholder="Merhaba oyuncu... (<p>, <ul>, <li>, <a> etiketleri desteklenir)"><?= htmlspecialchars($portalSiteSettings['account_terms_content'] ?? '') ?></textarea>
                                    </div>
                                    <hr class="my-3">
                                    <h6 class="fw-bold text-info mb-2"><i class="fa-solid fa-scale-balanced me-1"></i>Kayıt Ol Sayfası Sözleşmeleri (Modal İçerikleri)</h6>
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Genel Şartlar &amp; Koşullar Başlığı</label>
                                            <input type="text" name="register_terms_title" class="form-control form-control-sm" placeholder="Genel Şartlar ve Koşullar" value="<?= htmlspecialchars($portalSiteSettings['register_terms_title'] ?? '') ?>">
                                            <label class="form-label small fw-bold mt-2">Genel Şartlar &amp; Koşullar İçeriği (HTML)</label>
                                            <textarea name="register_terms_content" rows="4" class="form-control form-control-sm" placeholder="Kayıt olarak kabul edilen genel şartlar..."><?= htmlspecialchars($portalSiteSettings['register_terms_content'] ?? '') ?></textarea>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Gizlilik Politikası Başlığı</label>
                                            <input type="text" name="register_privacy_title" class="form-control form-control-sm" placeholder="Gizlilik Politikası" value="<?= htmlspecialchars($portalSiteSettings['register_privacy_title'] ?? '') ?>">
                                            <label class="form-label small fw-bold mt-2">Gizlilik Politikası İçeriği (HTML)</label>
                                            <textarea name="register_privacy_content" rows="4" class="form-control form-control-sm" placeholder="Kişisel verilerin korunması ve gizlilik politikası..."><?= htmlspecialchars($portalSiteSettings['register_privacy_content'] ?? '') ?></textarea>
                                        </div>
                                    </div>
                                    <hr class="my-3">
                                    <h6 class="fw-bold text-info mb-2"><i class="fa-solid fa-share-nodes me-1"></i>Sosyal Medya ile Giriş Ayarları (Aktif olanlar giriş/kayıt ekranında görünür)</h6>
                                    <input type="hidden" name="social_oauth_present" value="1">
                                    <?php
                                        $oauthCfg = $portalSiteSettings['social_oauth'] ?? [];
                                        $oauthMeta = [
                                            'google'    => ['label' => 'Google',    'icon' => 'fa-brands fa-google text-danger'],
                                            'facebook'  => ['label' => 'Facebook',  'icon' => 'fa-brands fa-facebook text-primary'],
                                            'instagram' => ['label' => 'Instagram', 'icon' => 'fa-brands fa-instagram text-danger'],
                                            'github'    => ['label' => 'GitHub',    'icon' => 'fa-brands fa-github text-light'],
                                            'apple'     => ['label' => 'Apple',     'icon' => 'fa-brands fa-apple text-light'],
                                        ];
                                    ?>
                                    <div class="table-responsive mb-3">
                                        <table class="table table-sm table-bordered align-middle mb-0" style="font-size:12px;">
                                            <thead>
                                                <tr>
                                                    <th style="width:130px;">Platform</th>
                                                    <th style="width:80px;" class="text-center">Durum</th>
                                                    <th>Client ID / App ID</th>
                                                    <th>Client Secret</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($oauthMeta as $ok => $om):
                                                    $oc = $oauthCfg[$ok] ?? [];
                                                    $isOn = !empty($oc['enabled']);
                                                ?>
                                                <tr>
                                                    <td class="fw-bold"><i class="<?= $om['icon'] ?> me-1"></i><?= $om['label'] ?></td>
                                                    <td class="text-center">
                                                        <div class="form-check form-switch d-inline-block mb-0">
                                                            <input class="form-check-input" type="checkbox" name="oauth_<?= $ok ?>_enabled" value="1" <?= $isOn ? 'checked' : '' ?>>
                                                        </div>
                                                    </td>
                                                    <td><input type="text" name="oauth_<?= $ok ?>_client_id" class="form-control form-control-sm" placeholder="<?= $om['label'] ?> Client ID" value="<?= htmlspecialchars($oc['client_id'] ?? '') ?>"></td>
                                                    <td><input type="text" name="oauth_<?= $ok ?>_client_secret" class="form-control form-control-sm" placeholder="<?= $om['label'] ?> Client Secret" value="<?= htmlspecialchars($oc['client_secret'] ?? '') ?>"></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        <div class="form-text small">Callback URL: <code>http://mellon.localtest.me/oauth/callback/{platform}</code> (google, facebook, instagram, github, apple)</div>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-gold"><i class="fa-solid fa-save me-1"></i>Portal Ayarlarını Kaydet</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Branding & Loading Screen -->
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header py-3">
                                <h6 class="mb-0 fw-bold text-warning"><i class="fa-solid fa-palette me-2 text-info"></i>Marka &amp; Yükleme Ekranı (Branding)</h6>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" enctype="multipart/form-data">
                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                    <input type="hidden" name="action" value="save_branding">
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Yükleme Logosu URL / Dosya</label>
                                            <input type="text" name="loading_logo_url" class="form-control form-control-sm mb-1" value="<?= htmlspecialchars($portalBranding['loading_logo'] ?? '') ?>">
                                            <input type="file" name="loading_logo_file" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Oyun İçi Logo URL / Dosya</label>
                                            <input type="text" name="game_logo_url" class="form-control form-control-sm mb-1" value="<?= htmlspecialchars($portalBranding['game_logo'] ?? '') ?>">
                                            <input type="file" name="game_logo_file" class="form-control form-control-sm">
                                        </div>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Yükleme Arka Plan URL</label>
                                            <input type="text" name="loading_bg_url" class="form-control form-control-sm" value="<?= htmlspecialchars($portalBranding['loading_bg'] ?? '') ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small fw-bold">Arka Plan Rengi</label>
                                            <input type="color" name="loading_bg_color" class="form-control form-control-color form-control-sm w-100" value="<?= htmlspecialchars($portalBranding['loading_bg_color'] ?? '#9CA55B') ?>">
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-primary me-2"><i class="fa-solid fa-save me-1"></i>Branding Kaydet</button>
                                    <button type="submit" name="reset_all" value="1" class="btn btn-sm btn-outline-danger" onclick="return confirm('Varsayılan logolara dönülsün mü?')">Varsayılana Sıfırla</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Lobby Header Menu -->
                    <div class="col-12">
                        <div class="card border-0 shadow-sm">
                            <div class="card-header py-3">
                                <h6 class="mb-0 fw-bold text-warning"><i class="fa-solid fa-bars me-2 text-primary"></i>Lobi Üst Menü Bağlantıları</h6>
                            </div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>">
                                    <input type="hidden" name="action" value="save_lobby_menu">
                                    <div class="table-responsive">
                                        <table class="table table-sm table-bordered align-middle">
                                            <thead class="table-dark">
                                                <tr>
                                                    <th>Başlık (TR)</th>
                                                    <th>Başlık (EN)</th>
                                                    <th>URL</th>
                                                    <th>Hedef</th>
                                                    <th>İkon</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php
                                                $menuRows = $lobbyHeaderMenu;
                                                $menuRows[] = ['title_tr' => '', 'title_en' => '', 'url' => '', 'target' => '_self', 'icon' => 'fa-link'];
                                                foreach ($menuRows as $mr):
                                                ?>
                                                <tr>
                                                    <td><input type="text" name="menu_title_tr[]" class="form-control form-control-sm" value="<?= htmlspecialchars($mr['title_tr'] ?? '') ?>" placeholder="Yeni menü (TR)"></td>
                                                    <td><input type="text" name="menu_title_en[]" class="form-control form-control-sm" value="<?= htmlspecialchars($mr['title_en'] ?? '') ?>" placeholder="Title (EN)"></td>
                                                    <td><input type="text" name="menu_url[]" class="form-control form-control-sm" value="<?= htmlspecialchars($mr['url'] ?? '') ?>" placeholder="https://..."></td>
                                                    <td>
                                                        <select name="menu_target[]" class="form-select form-select-sm">
                                                            <option value="_self" <?= ($mr['target'] ?? '') === '_self' ? 'selected' : '' ?>>Aynı Sekme</option>
                                                            <option value="_blank" <?= ($mr['target'] ?? '') === '_blank' ? 'selected' : '' ?>>Yeni Sekme</option>
                                                        </select>
                                                    </td>
                                                    <td><input type="text" name="menu_icon[]" class="form-control form-control-sm" value="<?= htmlspecialchars($mr['icon'] ?? 'fa-link') ?>"></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-gold"><i class="fa-solid fa-save me-1"></i>Lobi Menüsünü Kaydet</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Create News Modal -->
                <div class="modal fade" id="newNewsModal" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content bg-dark border-secondary text-light">
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="save_news">
                                <div class="modal-header border-secondary">
                                    <h5 class="modal-title fw-bold text-warning"><i class="fa-solid fa-bullhorn me-2"></i>Yeni Kingdoms Haberi Ekle</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Haber Başlığı *</label>
                                        <input type="text" name="news_title" class="form-control" placeholder="Örn: Yeni Sezon Başlıyor!" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Haber İçeriği *</label>
                                        <textarea name="news_content" class="form-control" rows="4" placeholder="Haberin detaylarını buraya yazın..." required></textarea>
                                    </div>
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" name="is_active" id="news_active" checked>
                                        <label class="form-check-label" for="news_active">Haberi hemen lobide yayına al</label>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                                    <button type="submit" class="btn btn-gold">Haberi Yayınla</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Create Calendar Modal -->
                <div class="modal fade" id="newCalendarModal" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content bg-dark border-secondary text-light">
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="save_calendar">
                                <div class="modal-header border-secondary">
                                    <h5 class="modal-title fw-bold text-warning"><i class="fa-solid fa-calendar-days me-2"></i>Yeni Takvim Kaydı Ekle</h5>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label fw-bold">Dünya Adı *</label>
                                        <input type="text" name="cal_name" class="form-control" placeholder="Örn: Speed 3x" required>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Hız (x)</label>
                                            <input type="number" name="cal_speed" class="form-control" min="1" value="3">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Bölge</label>
                                            <input type="text" name="cal_region" class="form-control" value="TR">
                                        </div>
                                    </div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Başlangıç Tarihi *</label>
                                            <input type="datetime-local" name="cal_date" class="form-control" required>
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label fw-bold">Durum</label>
                                            <select name="cal_status" class="form-select">
                                                <option value="soon">Yakında</option>
                                                <option value="planned">Planlanan</option>
                                                <option value="active">Etkin</option>
                                                <option value="ended">Bitti</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                                    <button type="submit" class="btn btn-primary">Kaydet</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

            <!-- TAB: SHOP -->
            <?php elseif ($tab === 'shop'):
                include_once __DIR__ . '/../shop_config_helper.php';
                ensureBankTransferTable();
                $shopCfg = loadShopConfig();
                $stab = $_GET['stab'] ?? 'packages';
                $pendingBtCnt = 0;
                try {
                    $pendingBtCnt = (int)query("SELECT COUNT(*) FROM `global_bank_transfers` WHERE `status`='pending'")->fetchColumn();
                } catch (Throwable $e) {}
            ?>
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span><i class="fa-solid fa-store me-2"></i>Altın Mağazası Yönetimi</span>
                        <div class="d-flex gap-2 flex-wrap">
                            <a href="index.php?sid=<?= $sid ?>&tab=shop&stab=packages" class="btn btn-sm <?= $stab === 'packages' ? 'btn-gold' : 'btn-outline-light' ?>">Altın Paketleri</a>
                            <a href="index.php?sid=<?= $sid ?>&tab=shop&stab=boosts" class="btn btn-sm <?= $stab === 'boosts' ? 'btn-gold' : 'btn-outline-light' ?>">Güçlendirmeler</a>
                            <a href="index.php?sid=<?= $sid ?>&tab=shop&stab=deals" class="btn btn-sm <?= $stab === 'deals' ? 'btn-gold' : 'btn-outline-light' ?>">Muhteşem Teklifler</a>
                            <a href="index.php?sid=<?= $sid ?>&tab=shop&stab=vip" class="btn btn-sm <?= $stab === 'vip' ? 'btn-gold' : 'btn-outline-light' ?>">VIP Mağaza</a>
                            <a href="index.php?sid=<?= $sid ?>&tab=shop&stab=bank_transfers" class="btn btn-sm <?= $stab === 'bank_transfers' ? 'btn-gold' : 'btn-outline-light' ?>">
                                Havale Bildirimleri<?php if ($pendingBtCnt > 0): ?> <span class="badge bg-danger ms-1"><?= $pendingBtCnt ?></span><?php endif; ?>
                            </a>
                            <a href="index.php?sid=<?= $sid ?>&tab=shop&stab=providers" class="btn btn-sm <?= $stab === 'providers' ? 'btn-gold' : 'btn-outline-light' ?>">Genel &amp; Ödeme &amp; Kupon</a>
                            <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Tüm mağaza ayarları varsayılana sıfırlansın mı?');">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="reset_shop_defaults">
                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-rotate-left me-1"></i>Varsayılana Sıfırla</button>
                            </form>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if ($stab === 'packages'): ?>
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="save_shop_packages">
                                <div class="table-responsive">
                                    <table class="table table-dark table-hover table-sm align-middle">
                                        <thead>
                                            <tr><th>Key</th><th>Paket Adı</th><th>Altın</th><th>Eski Altın</th><th>Fiyat</th><th>% İndirim</th><th>Etiket</th><th>Aktif</th><th>Sil</th></tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach (($shopCfg['creditPackages'] ?? []) as $i => $pkg): ?>
                                            <tr>
                                                <td><input type="text" name="pkg_key[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($pkg['productKey'] ?? '') ?>"></td>
                                                <td>
                                                    <input type="text" name="pkg_name[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($pkg['name'] ?? '') ?>">
                                                    <input type="hidden" name="pkg_icon[<?= $i ?>]" value="<?= htmlspecialchars($pkg['iconUrl'] ?? '') ?>">
                                                </td>
                                                <td><input type="number" name="pkg_gold[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($pkg['gold'] ?? 100) ?>"></td>
                                                <td><input type="number" name="pkg_orig_gold[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($pkg['originalGold'] ?? 0) ?>"></td>
                                                <td><input type="text" name="pkg_price[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($pkg['price'] ?? '49.99') ?>"></td>
                                                <td><input type="number" name="pkg_savings[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($pkg['goldSavingsPercent'] ?? 0) ?>"></td>
                                                <td><input type="text" name="pkg_tag[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($pkg['tags'][0] ?? '') ?>"></td>
                                                <td><input type="checkbox" name="pkg_active[<?= $i ?>]" value="1" class="form-check-input" <?= !empty($pkg['active']) ? 'checked' : '' ?>></td>
                                                <td><input type="checkbox" name="pkg_delete[<?= $i ?>]" value="1" class="form-check-input"></td>
                                            </tr>
                                            <?php endforeach; ?>
                                            <tr class="table-secondary text-dark">
                                                <td><span class="badge bg-success">Yeni</span></td>
                                                <td><input type="text" name="new_pkg_name" class="form-control form-control-sm" placeholder="Yeni Paket Adı"></td>
                                                <td><input type="number" name="new_pkg_gold" class="form-control form-control-sm" placeholder="500"></td>
                                                <td><input type="number" name="new_pkg_orig_gold" class="form-control form-control-sm" placeholder="0"></td>
                                                <td><input type="text" name="new_pkg_price" class="form-control form-control-sm" placeholder="149.99"></td>
                                                <td><input type="number" name="new_pkg_savings" class="form-control form-control-sm" placeholder="0"></td>
                                                <td><input type="text" name="new_pkg_tag" class="form-control form-control-sm" placeholder="popular"></td>
                                                <td colspan="2"><small>Otomatik aktif</small></td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <button type="submit" class="btn btn-gold"><i class="fa-solid fa-save me-1"></i>Altın Paketlerini Kaydet</button>
                            </form>

                        <?php elseif ($stab === 'boosts'): ?>
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="save_shop_boosts">
                                <div class="table-responsive">
                                    <table class="table table-dark table-hover table-sm align-middle">
                                        <thead><tr><th>Kod</th><th>Görünen Ad</th><th>Fiyat (Altın)</th><th>Süre (Gün)</th><th>% İndirim</th><th>Aktif</th></tr></thead>
                                        <tbody>
                                            <?php foreach (($shopCfg['boosts'] ?? []) as $b): $bk = htmlspecialchars($b['name']); ?>
                                            <tr>
                                                <td><code><?= $bk ?></code></td>
                                                <td><input type="text" name="boost_loca[<?= $bk ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($b['nameLoca'] ?? $bk) ?>"></td>
                                                <td><input type="number" name="boost_price[<?= $bk ?>]" class="form-control form-control-sm" value="<?= (int)($b['price'] ?? 10) ?>"></td>
                                                <td><input type="number" name="boost_days[<?= $bk ?>]" class="form-control form-control-sm" value="<?= (int)($b['durationDays'] ?? 7) ?>"></td>
                                                <td><input type="number" name="boost_discount[<?= $bk ?>]" class="form-control form-control-sm" value="<?= (int)($b['priceDiscount'] ?? 0) ?>"></td>
                                                <td><input type="checkbox" name="boost_active[<?= $bk ?>]" value="1" class="form-check-input" <?= !empty($b['active']) ? 'checked' : '' ?>></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <button type="submit" class="btn btn-gold"><i class="fa-solid fa-save me-1"></i>Güçlendirmeleri Kaydet</button>
                            </form>

                        <?php elseif ($stab === 'deals'): ?>
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="save_shop_deals">
                                <div class="table-responsive">
                                    <table class="table table-dark table-hover table-sm align-middle">
                                        <thead><tr><th>Key</th><th>Teklif Adı</th><th>Para Birimi</th><th>Fiyat</th><th>% İndirim</th><th>Limit</th><th>Etiket</th><th>Aktif</th><th>Sil</th></tr></thead>
                                        <tbody>
                                            <?php foreach (($shopCfg['deals'] ?? []) as $i => $d): ?>
                                            <tr>
                                                <td>
                                                    <input type="text" name="deal_key[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($d['productKey'] ?? '') ?>">
                                                    <input type="hidden" name="deal_icon[<?= $i ?>]" value="<?= htmlspecialchars($d['iconUrl'] ?? '') ?>">
                                                    <input type="hidden" name="deal_items_json[<?= $i ?>]" value="<?= htmlspecialchars(json_encode($d['items'] ?? [])) ?>">
                                                </td>
                                                <td><input type="text" name="deal_name[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($d['nameLoca'] ?? '') ?>"></td>
                                                <td>
                                                    <select name="deal_currency[<?= $i ?>]" class="form-select form-select-sm">
                                                        <option value="Gold" <?= ($d['priceCurrency'] ?? '') === 'Gold' ? 'selected' : '' ?>>Gold</option>
                                                        <option value="TRY" <?= ($d['priceCurrency'] ?? '') !== 'Gold' ? 'selected' : '' ?>>Gerçek Para</option>
                                                    </select>
                                                </td>
                                                <td><input type="text" name="deal_price[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($d['price'] ?? '50')) ?>"></td>
                                                <td><input type="number" name="deal_discount[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($d['priceDiscount'] ?? 0) ?>"></td>
                                                <td><input type="number" name="deal_limit[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($d['limitation'] ?? 3) ?>"></td>
                                                <td><input type="text" name="deal_tag[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($d['tags'][0] ?? '') ?>"></td>
                                                <td><input type="checkbox" name="deal_active[<?= $i ?>]" value="1" class="form-check-input" <?= !empty($d['active']) ? 'checked' : '' ?>></td>
                                                <td><input type="checkbox" name="deal_delete[<?= $i ?>]" value="1" class="form-check-input"></td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <div class="border border-secondary rounded p-3 mb-3">
                                    <h6 class="text-warning mb-2">Yeni Teklif Ekle (Opsiyonel)</h6>
                                    <div class="row g-2">
                                        <div class="col-md-3"><input type="text" name="new_deal_name" class="form-control form-control-sm" placeholder="Teklif Adı"></div>
                                        <div class="col-md-2"><select name="new_deal_currency" class="form-select form-select-sm"><option value="Gold">Gold</option><option value="TRY">Gerçek Para</option></select></div>
                                        <div class="col-md-2"><input type="text" name="new_deal_price" class="form-control form-control-sm" placeholder="Fiyat (60)"></div>
                                        <div class="col-md-1"><input type="number" name="new_deal_gold" class="form-control form-control-sm" placeholder="Altın"></div>
                                        <div class="col-md-1"><input type="number" name="new_deal_silver" class="form-control form-control-sm" placeholder="Gümüş"></div>
                                        <div class="col-md-1"><input type="number" name="new_deal_rolls" class="form-control form-control-sm" placeholder="Kart"></div>
                                        <div class="col-md-2"><input type="number" name="new_deal_limit" class="form-control form-control-sm" placeholder="Limit (3)"></div>
                                    </div>
                                </div>
                                <button type="submit" class="btn btn-gold"><i class="fa-solid fa-save me-1"></i>Teklifleri Kaydet</button>
                            </form>

                            <?php $sbTpls = getSeasonalBundleTemplates(); ?>
                            <hr class="border-secondary my-4">
                            <div class="border border-secondary rounded p-3">
                                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                                    <div>
                                        <h6 class="text-warning mb-0"><i class="fa-solid fa-gift me-2"></i>Resmi Özel Gün Paketleri (Blog Special Bundles)</h6>
                                        <small class="text-secondary">Winter, Wiesn, Summer, Easter, Valentine, Spring, Halloween Hunt ve Birthday Bash paketlerini tek tıkla mağazaya ekleyin/aktifleştirin.</small>
                                    </div>
                                    <form method="POST" action="actions.php">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="import_seasonal_bundles"><input type="hidden" name="bundle_key" value="all">
                                        <button type="submit" class="btn btn-success btn-sm"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>Tüm Özel Gün Paketlerini Ekle / Aktifleştir</button>
                                    </form>
                                </div>
                                <div class="row g-2">
                                    <?php foreach ($sbTpls as $stpl):
                                        $isAlready = false;
                                        foreach (($shopCfg['deals'] ?? []) as $ed) {
                                            if (($ed['productKey'] ?? '') === $stpl['productKey'] && !empty($ed['active'])) { $isAlready = true; break; }
                                        }
                                    ?>
                                    <div class="col-md-4 col-lg-3">
                                        <div class="p-2 border rounded bg-white h-100 d-flex flex-column justify-content-between">
                                            <div>
                                                <div class="fw-bold small"><?= htmlspecialchars($stpl['nameLoca']) ?></div>
                                                <div class="text-secondary" style="font-size:11px;"><?= (int)$stpl['price'] ?> Altın | Limit: <?= (int)$stpl['limitation'] ?> | <?= count($stpl['items']) ?> eşya<?= !empty($stpl['unlockCosmetics']) || !empty($stpl['randomCosmeticFrom']) ? ' + Kozmetik' : '' ?><?= !empty($stpl['grantHalloweenBoostDays']) ? ' + 7g Boost' : '' ?></div>
                                            </div>
                                            <form method="POST" action="actions.php" class="mt-2">
                                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="import_seasonal_bundles"><input type="hidden" name="bundle_key" value="<?= htmlspecialchars($stpl['productKey']) ?>">
                                                <button type="submit" class="btn btn-sm w-100 <?= $isAlready ? 'btn-outline-success' : 'btn-gold' ?>"><?= $isAlready ? 'Güncelle (Aktif)' : 'Mağazaya Ekle' ?></button>
                                            </form>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                        <?php elseif ($stab === 'vip'): ?>
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="save_shop_vip">
                                <div class="table-responsive">
                                    <table class="table table-dark table-hover table-sm align-middle">
                                        <thead><tr><th>Tip</th><th>Etiket</th><th>Birim</th><th>Fiyat</th><th>Miktar</th><th>Limit</th><th>Min Prestij</th><th>Öne Çıkan</th><th>Aktif</th><th>Sil</th></tr></thead>
                                        <tbody>
                                            <?php foreach (($shopCfg['vipOffers'] ?? []) as $i => $v): ?>
                                            <tr>
                                                <td>
                                                    <input type="hidden" name="vip_id[<?= $i ?>]" value="<?= htmlspecialchars($v['id'] ?? '') ?>">
                                                    <select name="vip_name[<?= $i ?>]" class="form-select form-select-sm">
                                                        <?php foreach (['silver','gold','finishImmediately','npcTrader','ointment','cage','small_bandage','book','water_bucket'] as $vt): ?>
                                                            <option value="<?= $vt ?>" <?= ($v['name'] ?? '') === $vt ? 'selected' : '' ?>><?= $vt ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </td>
                                                <td><input type="text" name="vip_label[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($v['label'] ?? '') ?>"></td>
                                                <td>
                                                    <select name="vip_currency[<?= $i ?>]" class="form-select form-select-sm">
                                                        <option value="gold" <?= ($v['currency'] ?? '') === 'gold' ? 'selected' : '' ?>>Gold</option>
                                                        <option value="silver" <?= ($v['currency'] ?? '') === 'silver' ? 'selected' : '' ?>>Silver</option>
                                                        <option value="free" <?= ($v['currency'] ?? '') === 'free' ? 'selected' : '' ?>>Ücretsiz</option>
                                                    </select>
                                                </td>
                                                <td><input type="number" name="vip_price[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($v['price'] ?? 0) ?>"></td>
                                                <td><input type="number" name="vip_amount[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($v['amount'] ?? 1) ?>"></td>
                                                <td><input type="number" name="vip_limit[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($v['limitation'] ?? 5) ?>"></td>
                                                <td><input type="number" name="vip_prestige[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($v['minPrestigeLvl'] ?? 0) ?>"></td>
                                                <td><input type="checkbox" name="vip_featured[<?= $i ?>]" value="1" class="form-check-input" <?= !empty($v['featured']) ? 'checked' : '' ?>></td>
                                                <td><input type="checkbox" name="vip_active[<?= $i ?>]" value="1" class="form-check-input" <?= !empty($v['active']) ? 'checked' : '' ?>></td>
                                                <td><input type="checkbox" name="vip_delete[<?= $i ?>]" value="1" class="form-check-input"></td>
                                            </tr>
                                            <?php endforeach; ?>
                                            <tr class="table-secondary text-dark">
                                                <td>
                                                    <select name="new_vip_name" class="form-select form-select-sm">
                                                        <option value="silver">silver</option><option value="gold">gold</option><option value="finishImmediately">finishImmediately</option><option value="npcTrader">npcTrader</option><option value="ointment">ointment</option><option value="cage">cage</option>
                                                    </select>
                                                </td>
                                                <td><input type="text" name="new_vip_label" class="form-control form-control-sm" placeholder="Yeni VIP Teklif"></td>
                                                <td><select name="new_vip_currency" class="form-select form-select-sm"><option value="gold">Gold</option><option value="silver">Silver</option><option value="free">Ücretsiz</option></select></td>
                                                <td><input type="number" name="new_vip_price" class="form-control form-control-sm" placeholder="15"></td>
                                                <td><input type="number" name="new_vip_amount" class="form-control form-control-sm" placeholder="5"></td>
                                                <td><input type="number" name="new_vip_limit" class="form-control form-control-sm" placeholder="5"></td>
                                                <td><input type="number" name="new_vip_prestige" class="form-control form-control-sm" placeholder="0"></td>
                                                <td colspan="3"><input type="checkbox" name="new_vip_featured" value="1" class="form-check-input"> Öne Çıkan</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                                <button type="submit" class="btn btn-gold"><i class="fa-solid fa-save me-1"></i>VIP Teklifleri Kaydet</button>
                            </form>

                        <?php elseif ($stab === 'bank_transfers'):
                            $btFilter = $_GET['bt_status'] ?? 'all';
                            if (in_array($btFilter, ['pending', 'approved', 'rejected'], true)) {
                                $btRows = query("SELECT * FROM `global_bank_transfers` WHERE `status`=? ORDER BY `id` DESC LIMIT 150", [$btFilter])->fetchAll(PDO::FETCH_ASSOC);
                            } else {
                                $btRows = query("SELECT * FROM `global_bank_transfers` ORDER BY FIELD(`status`, 'pending', 'approved', 'rejected'), `id` DESC LIMIT 150")->fetchAll(PDO::FETCH_ASSOC);
                            }
                        ?>
                            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                                <h6 class="text-warning mb-0"><i class="fa-solid fa-money-check-dollar me-2"></i>Banka Havale Bildirimleri &amp; Fatura Onayı</h6>
                                <div class="d-flex gap-2">
                                    <a href="index.php?sid=<?= $sid ?>&tab=shop&stab=bank_transfers&bt_status=all" class="btn btn-sm <?= $btFilter === 'all' ? 'btn-gold' : 'btn-outline-secondary' ?>">Tümü</a>
                                    <a href="index.php?sid=<?= $sid ?>&tab=shop&stab=bank_transfers&bt_status=pending" class="btn btn-sm <?= $btFilter === 'pending' ? 'btn-warning' : 'btn-outline-warning' ?>">Bekleyenler (<?= $pendingBtCnt ?>)</a>
                                    <a href="index.php?sid=<?= $sid ?>&tab=shop&stab=bank_transfers&bt_status=approved" class="btn btn-sm <?= $btFilter === 'approved' ? 'btn-success' : 'btn-outline-success' ?>">Onaylananlar</a>
                                    <a href="index.php?sid=<?= $sid ?>&tab=shop&stab=bank_transfers&bt_status=rejected" class="btn btn-sm <?= $btFilter === 'rejected' ? 'btn-danger' : 'btn-outline-danger' ?>">Reddedilenler</a>
                                </div>
                            </div>
                            <div class="table-responsive">
                                <table class="table table-dark table-hover table-sm align-middle">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Tarih</th>
                                            <th>Oyuncu (Hesap &amp; E-posta)</th>
                                            <th>Fatura Bilgileri (Ad Soyad / T.C. No / Banka)</th>
                                            <th>Paket &amp; Tutar</th>
                                            <th>Durum</th>
                                            <th style="min-width:220px;">Kontrol / Onayla / Reddet</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (empty($btRows)): ?>
                                            <tr><td colspan="7" class="text-center text-secondary py-4">Kayıtlı havale bildirimi bulunamadı.</td></tr>
                                        <?php else: foreach ($btRows as $bt): ?>
                                        <tr>
                                            <td>#<?= (int)$bt['id'] ?></td>
                                            <td class="small"><?= date('d.m.Y H:i', (int)$bt['created_at']) ?><br><span class="text-secondary">SID: <?= (int)$bt['sid'] ?></span></td>
                                            <td>
                                                <div class="fw-bold"><?= htmlspecialchars($bt['username']) ?> <span class="text-secondary small">(UID #<?= (int)$bt['uid'] ?>)</span></div>
                                                <div class="small text-info"><?= htmlspecialchars($bt['email']) ?></div>
                                            </td>
                                            <td>
                                                <div class="fw-bold text-warning"><?= htmlspecialchars($bt['full_name']) ?></div>
                                                <div class="small">T.C.: <code><?= htmlspecialchars($bt['tc_no']) ?></code></div>
                                                <div class="small text-secondary"><?= htmlspecialchars($bt['bank_name']) ?></div>
                                                <?php if (!empty($bt['reference_code'])): ?>
                                                    <div class="small">Ref: <code><?= htmlspecialchars($bt['reference_code']) ?></code></div>
                                                <?php endif; ?>
                                                <?php if (!empty($bt['note'])): ?>
                                                    <div class="small text-muted">Not: <?= htmlspecialchars($bt['note']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div><?= htmlspecialchars($bt['product_name']) ?></div>
                                                <div class="fw-bold text-warning">+<?= (int)$bt['gold_amount'] ?> Altın</div>
                                                <div class="small text-success"><?= htmlspecialchars($bt['price'] . ' ' . $bt['currency']) ?></div>
                                            </td>
                                            <td>
                                                <?php if ($bt['status'] === 'approved'): ?>
                                                    <span class="badge bg-success">Onaylandı</span>
                                                <?php elseif ($bt['status'] === 'rejected'): ?>
                                                    <span class="badge bg-danger">Reddedildi</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning text-dark">Beklemede</span>
                                                <?php endif; ?>
                                                <?php if (!empty($bt['processed_by'])): ?>
                                                    <div class="small text-secondary mt-1"><?= htmlspecialchars($bt['processed_by']) ?></div>
                                                <?php endif; ?>
                                                <?php if (!empty($bt['admin_note'])): ?>
                                                    <div class="small text-info"><?= htmlspecialchars($bt['admin_note']) ?></div>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($bt['status'] === 'pending'): ?>
                                                    <form method="POST" action="actions.php" class="d-flex flex-column gap-1">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                                        <input type="hidden" name="transfer_id" value="<?= (int)$bt['id'] ?>">
                                                        <input type="text" name="admin_note" class="form-control form-control-sm" placeholder="Yönetici notu (opsiyonel)">
                                                        <div class="d-flex gap-1">
                                                            <button type="submit" name="action" value="approve_bank_transfer" class="btn btn-sm btn-success flex-fill" onclick="return confirm('Havale onaylanıp oyuncuya altın tanımlansın mı?');">
                                                                <i class="fa-solid fa-check me-1"></i>Onayla
                                                            </button>
                                                            <button type="submit" name="action" value="reject_bank_transfer" class="btn btn-sm btn-danger flex-fill" onclick="return confirm('Havale bildirimi reddedilsin mi?');">
                                                                <i class="fa-solid fa-xmark me-1"></i>Reddet
                                                            </button>
                                                        </div>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="small text-secondary"><?= !empty($bt['processed_at']) ? date('d.m.Y H:i', (int)$bt['processed_at']) : '-' ?></span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>

                        <?php else: ?>
                            <div class="row g-4">
                                <div class="col-md-5">
                                    <form method="POST" action="actions.php" class="border border-secondary rounded p-3">
                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                        <input type="hidden" name="action" value="save_shop_general">
                                        <h6 class="text-warning mb-3">Genel Mağaza Ayarları</h6>
                                        <div class="mb-2">
                                            <label class="form-label small">Para Birimi Kodu</label>
                                            <input type="text" name="currency" class="form-control form-control-sm" value="<?= htmlspecialchars($shopCfg['currency'] ?? 'TRY') ?>">
                                        </div>
                                        <div class="mb-2">
                                            <label class="form-label small">Para Formatı</label>
                                            <input type="text" name="currencyFormat" class="form-control form-control-sm" value="<?= htmlspecialchars($shopCfg['currencyFormat'] ?? 'x ₺') ?>">
                                        </div>
                                        <div class="form-check mb-3">
                                            <input type="checkbox" name="testMode" value="1" class="form-check-input" id="shopTestMode" <?= !empty($shopCfg['testMode']) ? 'checked' : '' ?>>
                                            <label class="form-check-label" for="shopTestMode">Test Modu (Gerçek ödeme olmadan anında altın ver)</label>
                                        </div>
                                        <button type="submit" class="btn btn-sm btn-gold">Genel Ayarları Kaydet</button>
                                    </form>
                                </div>
                                <div class="col-md-7">
                                    <form method="POST" action="actions.php" class="border border-secondary rounded p-3">
                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                        <input type="hidden" name="action" value="save_shop_vouchers">
                                        <h6 class="text-warning mb-3">Kupon Kodları (Vouchers)</h6>
                                        <table class="table table-dark table-sm align-middle">
                                            <thead><tr><th>Kod</th><th>Altın</th><th>Gümüş</th><th>Aktif</th><th>Sil</th></tr></thead>
                                            <tbody>
                                                <?php foreach (($shopCfg['vouchers'] ?? []) as $i => $vc): ?>
                                                <tr>
                                                    <td><input type="text" name="v_code[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($vc['code'] ?? '') ?>"></td>
                                                    <td><input type="number" name="v_gold[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($vc['gold'] ?? 0) ?>"></td>
                                                    <td><input type="number" name="v_silver[<?= $i ?>]" class="form-control form-control-sm" value="<?= (int)($vc['silver'] ?? 0) ?>"></td>
                                                    <td><input type="checkbox" name="v_active[<?= $i ?>]" value="1" class="form-check-input" <?= !empty($vc['active']) ? 'checked' : '' ?>></td>
                                                    <td><input type="checkbox" name="v_delete[<?= $i ?>]" value="1" class="form-check-input"></td>
                                                </tr>
                                                <?php endforeach; ?>
                                                <tr>
                                                    <td><input type="text" name="new_v_code" class="form-control form-control-sm" placeholder="YENI_KOD"></td>
                                                    <td><input type="number" name="new_v_gold" class="form-control form-control-sm" placeholder="50"></td>
                                                    <td><input type="number" name="new_v_silver" class="form-control form-control-sm" placeholder="0"></td>
                                                    <td colspan="2"><small>Yeni ekle</small></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <button type="submit" class="btn btn-sm btn-gold">Kuponları Kaydet</button>
                                    </form>
                                </div>
                                <div class="col-12">
                                    <form method="POST" action="actions.php" class="border border-secondary rounded p-3">
                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                        <input type="hidden" name="action" value="save_shop_providers">
                                        <h6 class="text-warning mb-3">Ödeme Sağlayıcıları</h6>
                                        <table class="table table-dark table-sm align-middle">
                                            <thead><tr><th>Kod</th><th>Ad</th><th>Durum</th><th>Süre</th><th>Aktif</th><th>Sil</th></tr></thead>
                                            <tbody>
                                                <?php foreach (($shopCfg['providers'] ?? []) as $i => $pr): ?>
                                                <tr>
                                                    <td><input type="text" name="prov_code[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($pr['code'] ?? '') ?>"><input type="hidden" name="prov_icon[<?= $i ?>]" value="<?= htmlspecialchars($pr['icon'] ?? '') ?>"></td>
                                                    <td><input type="text" name="prov_name[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($pr['name'] ?? '') ?>"></td>
                                                    <td><select name="prov_status[<?= $i ?>]" class="form-select form-select-sm"><option value="online" <?= ($pr['status'] ?? '') === 'online' ? 'selected' : '' ?>>Online</option><option value="maintenance" <?= ($pr['status'] ?? '') !== 'online' ? 'selected' : '' ?>>Bakım</option></select></td>
                                                    <td><input type="text" name="prov_duration[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($pr['transactionDuration'] ?? 'Anında') ?>"></td>
                                                    <td><input type="checkbox" name="prov_active[<?= $i ?>]" value="1" class="form-check-input" <?= !empty($pr['active']) ? 'checked' : '' ?>></td>
                                                    <td><input type="checkbox" name="prov_delete[<?= $i ?>]" value="1" class="form-check-input"></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                        <button type="submit" class="btn btn-sm btn-gold">Ödeme Sağlayıcılarını Kaydet</button>
                                    </form>
                                </div>
                                <div class="col-12">
                                    <form method="POST" action="actions.php" class="border border-secondary rounded p-3">
                                        <input type="hidden" name="sid" value="<?= $sid ?>">
                                        <input type="hidden" name="action" value="save_bank_accounts">
                                        <h6 class="text-warning mb-3"><i class="fa-solid fa-building-columns me-2"></i>Banka Hesapları (Havale / EFT IBAN Bilgileri)</h6>
                                        <table class="table table-dark table-sm align-middle">
                                            <thead><tr><th>Banka Adı</th><th>Hesap Sahibi</th><th>IBAN</th><th>Şube</th><th>Aktif</th><th>Sil</th></tr></thead>
                                            <tbody>
                                                <?php foreach (($shopCfg['bankAccounts'] ?? []) as $i => $ba): ?>
                                                <tr>
                                                    <td><input type="text" name="bank_name[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($ba['bankName'] ?? '') ?>"></td>
                                                    <td><input type="text" name="bank_holder[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($ba['accountHolder'] ?? '') ?>"></td>
                                                    <td><input type="text" name="bank_iban[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($ba['iban'] ?? '') ?>"></td>
                                                    <td><input type="text" name="bank_branch[<?= $i ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($ba['branch'] ?? '') ?>"></td>
                                                    <td><input type="checkbox" name="bank_active[<?= $i ?>]" value="1" class="form-check-input" <?= !isset($ba['active']) || !empty($ba['active']) ? 'checked' : '' ?>></td>
                                                    <td><input type="checkbox" name="bank_delete[<?= $i ?>]" value="1" class="form-check-input"></td>
                                                </tr>
                                                <?php endforeach; ?>
                                                <tr>
                                                    <td><input type="text" name="new_bank_name" class="form-control form-control-sm" placeholder="Yeni Banka Adı"></td>
                                                    <td><input type="text" name="new_bank_holder" class="form-control form-control-sm" placeholder="Hesap Sahibi"></td>
                                                    <td><input type="text" name="new_bank_iban" class="form-control form-control-sm" placeholder="TR00 ..."></td>
                                                    <td><input type="text" name="new_bank_branch" class="form-control form-control-sm" placeholder="Şube"></td>
                                                    <td colspan="2"><small>Yeni hesap ekle</small></td>
                                                </tr>
                                            </tbody>
                                        </table>
                                        <button type="submit" class="btn btn-sm btn-gold">Banka Hesaplarını Kaydet</button>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>

                    </div>
                </div>

            <!-- TAB: LANGUAGES -->
            <?php elseif ($tab === 'languages'):
                $langFile = __DIR__ . '/../languages.json';
                $langData = file_exists($langFile) ? (json_decode(file_get_contents($langFile), true) ?: []) : [];
                $langs = $langData['languages'] ?? [];
                $defLang = $langData['default_language'] ?? 'tr';
                $flagCss = '';
                $lobbyCssPath = dirname(__DIR__) . '/lobby/static/css/main.css';
                if (file_exists($lobbyCssPath)) {
                    $lCss = file_get_contents($lobbyCssPath);
                    if (preg_match_all('/\.flag(?:\s*\.[a-zA-Z0-9_-]+(?:\s*,\s*\.flag\.[a-zA-Z0-9_-]+)*)?\s*\{[^}]+\}/', $lCss, $fm)) {
                        $flagCss = str_replace('/static/media/flags.8550caa1.png', 'http://lobby.localtest.me/static/media/flags.8550caa1.png', implode("\n", $fm[0]));
                    }
                }
            ?>
                <?php if ($flagCss): ?>
                <style>
                    <?= $flagCss ?>
                    .flag {
                        float: none !important;
                        display: inline-block !important;
                        vertical-align: middle;
                        border: 1px solid #b8b2a9;
                        border-radius: 2px;
                        box-shadow: 0 1px 2px rgba(0,0,0,0.15);
                    }
                </style>
                <?php endif; ?>
                <div class="row g-4">
                    <div class="col-lg-7">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-language me-2"></i>Yüklü Diller (Varsayılan: <?= htmlspecialchars(strtoupper($defLang)) ?>)</div>
                            <div class="card-body p-0">
                                <table class="table table-dark table-hover mb-0 align-middle">
                                    <thead><tr><th>Kod</th><th>Dil Adı</th><th>Durum</th><th>İşlemler</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($langs as $lc => $li): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <span class="flag <?= htmlspecialchars(strtolower($lc)) ?>"></span>
                                                    <code><?= htmlspecialchars($lc) ?></code>
                                                    <?= $lc === $defLang ? '<span class="badge bg-warning text-dark">Varsayılan</span>' : '' ?>
                                                </div>
                                            </td>
                                            <td><?= htmlspecialchars($li['name'] ?? $lc) ?></td>
                                            <td><?= !empty($li['enabled']) ? '<span class="badge bg-success">Aktif</span>' : '<span class="badge bg-secondary">Pasif</span>' ?></td>
                                            <td>
                                                <?php if ($lc !== $defLang): ?>
                                                <form method="POST" action="actions.php" class="d-inline">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="set_default_language"><input type="hidden" name="lang_code" value="<?= htmlspecialchars($lc) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning">Varsayılan Yap</button>
                                                </form>
                                                <?php endif; ?>
                                                <form method="POST" action="actions.php" class="d-inline">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="toggle_language"><input type="hidden" name="lang_code" value="<?= htmlspecialchars($lc) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-info">Aç/Kapat</button>
                                                </form>
                                                <?php if ($lc !== $defLang): ?>
                                                <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Silinsin mi?');">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="delete_language"><input type="hidden" name="lang_code" value="<?= htmlspecialchars($lc) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                                </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-plus me-2"></i>Dil Ekle / Güncelle</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" enctype="multipart/form-data">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="save_language">
                                    <div class="row g-2 mb-2">
                                        <div class="col-4"><label class="form-label small">Kod *</label><input type="text" name="lang_code" class="form-control form-control-sm" placeholder="tr" required></div>
                                        <div class="col-8"><label class="form-label small">Dil Adı *</label><input type="text" name="lang_name" class="form-control form-control-sm" placeholder="Türkçe" required></div>
                                    </div>
                                    <div class="mb-2"><label class="form-label small">Ana Dil JS Dosyası</label><input type="file" name="main_file" class="form-control form-control-sm"></div>
                                    <div class="mb-2"><label class="form-label small">Ana Dil URL (Opsiyonel)</label><input type="text" name="main_file_url" class="form-control form-control-sm"></div>
                                    <div class="mb-2"><label class="form-label small">Görevler JS Dosyası</label><input type="file" name="quests_file" class="form-control form-control-sm"></div>
                                    <div class="mb-2"><label class="form-label small">Görevler URL (Opsiyonel)</label><input type="text" name="quests_file_url" class="form-control form-control-sm"></div>
                                    <div class="form-check mb-2"><input type="checkbox" name="is_enabled" value="1" class="form-check-input" checked id="langEn"><label class="form-check-label" for="langEn">Aktif</label></div>
                                    <div class="form-check mb-3"><input type="checkbox" name="set_default" value="1" class="form-check-input" id="langDef"><label class="form-check-label" for="langDef">Varsayılan Dil Yap</label></div>
                                    <button type="submit" class="btn btn-gold w-100"><i class="fa-solid fa-save me-1"></i>Dili Kaydet</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <?php
                    $editorLangs = array_keys($langs);
                    foreach (glob(dirname(__DIR__) . '/cdn/0.120.30/lang/*.js') ?: [] as $lfPath) {
                        $bn = basename($lfPath, '.js');
                        if (preg_match('/^[a-z]{2,5}$/', $bn) && !in_array($bn, $editorLangs, true)) {
                            $editorLangs[] = $bn;
                        }
                    }
                    $editLang = isset($_GET['edit_lang']) && preg_match('/^[a-z]{2,5}$/', $_GET['edit_lang']) ? strtolower($_GET['edit_lang']) : $defLang;
                    $keyScope = isset($_GET['key_scope']) && in_array($_GET['key_scope'], ['custom', 'all'], true) ? $_GET['key_scope'] : 'custom';
                    $keyQ = trim($_GET['key_q'] ?? '');
                    if ($keyQ !== '') $keyScope = $_GET['key_scope'] ?? 'all';
                    $curDict = tk_parse_cdn_lang($editLang);
                    $enDictRef = tk_parse_cdn_lang('en');
                    $allKeyNames = array_values(array_unique(array_merge(array_keys($enDictRef), array_keys($curDict))));
                    $filteredKeys = [];
                    foreach ($allKeyNames as $kn) {
                        if ($keyScope === 'custom' && stripos($kn, 'Custom.') !== 0) {
                            continue;
                        }
                        $valStr = $curDict[$kn] ?? '';
                        if ($keyQ !== '' && stripos($kn, $keyQ) === false && stripos($valStr, $keyQ) === false && stripos($enDictRef[$kn] ?? '', $keyQ) === false) {
                            continue;
                        }
                        $filteredKeys[] = $kn;
                    }
                    $perPageKeys = 40;
                    $totalFilteredKeys = count($filteredKeys);
                    $totalPagesKeys = max(1, (int)ceil($totalFilteredKeys / $perPageKeys));
                    $kp = max(1, min($totalPagesKeys, (int)($_GET['kp'] ?? 1)));
                    $pageKeys = array_slice($filteredKeys, ($kp - 1) * $perPageKeys, $perPageKeys);
                ?>
                <div class="card mt-4">
                    <div class="card-header"><i class="fa-solid fa-key me-2"></i>Yeni Anahtar Kelime &amp; Çoklu Çeviri Ekle</div>
                    <div class="card-body">
                        <form method="POST" action="actions.php" class="row g-2">
                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="add_lang_key"><input type="hidden" name="edit_lang" value="<?= htmlspecialchars($editLang) ?>">
                            <div class="col-md-12 mb-1">
                                <label class="form-label small fw-bold">Anahtar Adı (cdn/0.120.30/lang/*.js içine Travian.txt anahtarı olarak eklenir)</label>
                                <input type="text" name="new_key" class="form-control form-control-sm" placeholder="Custom.YeniMetin veya Building_Custom" required pattern="[a-zA-Z0-9_.\-]+">
                            </div>
                            <?php foreach ($editorLangs as $elc): ?>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold"><?= htmlspecialchars(strtoupper($elc)) ?> (<?= htmlspecialchars($langs[$elc]['name'] ?? strtoupper($elc)) ?>)</label>
                                <input type="text" name="translations[<?= htmlspecialchars($elc) ?>]" class="form-control form-control-sm" placeholder="<?= htmlspecialchars(strtoupper($elc)) ?> çevirisi...">
                            </div>
                            <?php endforeach; ?>
                            <div class="col-12 mt-2">
                                <button type="submit" class="btn btn-gold btn-sm"><i class="fa-solid fa-plus me-1"></i>Anahtarı Tüm Seçili Dillere Ekle</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="card mt-4">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span><i class="fa-solid fa-spell-check me-2"></i>Anahtar Kelime &amp; Çeviri Düzenleyici (<code>cdn/0.120.30/lang/<?= htmlspecialchars($editLang) ?>.js</code> - <?= count($curDict) ?> anahtar)</span>
                        <form method="GET" action="index.php" class="d-flex gap-2 align-items-center flex-wrap">
                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="tab" value="languages">
                            <?php if (!empty($_GET['in_game'])): ?><input type="hidden" name="in_game" value="1"><?php endif; ?>
                            <select name="edit_lang" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                                <?php foreach ($editorLangs as $elc): ?>
                                    <option value="<?= htmlspecialchars($elc) ?>" <?= $elc === $editLang ? 'selected' : '' ?>><?= htmlspecialchars(strtoupper($elc)) ?> - <?= htmlspecialchars($langs[$elc]['name'] ?? strtoupper($elc)) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <select name="key_scope" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                                <option value="custom" <?= $keyScope === 'custom' ? 'selected' : '' ?>>Özel Anahtarlar (Custom.*)</option>
                                <option value="all" <?= $keyScope === 'all' ? 'selected' : '' ?>>Tüm Oyun Anahtarları</option>
                            </select>
                            <input type="text" name="key_q" class="form-control form-control-sm" style="width:200px" value="<?= htmlspecialchars($keyQ) ?>" placeholder="Anahtar veya metin ara...">
                            <button type="submit" class="btn btn-sm btn-outline-warning">Ara</button>
                        </form>
                    </div>
                    <div class="card-body p-0">
                        <form method="POST" action="actions.php">
                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="save_lang_translations">
                            <input type="hidden" name="edit_lang" value="<?= htmlspecialchars($editLang) ?>"><input type="hidden" name="key_scope" value="<?= htmlspecialchars($keyScope) ?>">
                            <input type="hidden" name="key_q" value="<?= htmlspecialchars($keyQ) ?>"><input type="hidden" name="kp" value="<?= $kp ?>">
                            <div class="p-2 d-flex justify-content-between align-items-center border-bottom border-secondary">
                                <span class="small text-secondary">Gösterilen: <?= count($pageKeys) ?> / <?= $totalFilteredKeys ?> anahtar (Sayfa <?= $kp ?> / <?= $totalPagesKeys ?>)</span>
                                <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-save me-1"></i>Sayfadaki Çevirileri Kaydet</button>
                            </div>
                            <table class="table table-dark table-hover table-sm mb-0 align-middle">
                                <thead><tr><th style="width:28%">Anahtar</th><th style="width:24%">İngilizce (EN)</th><th><?= htmlspecialchars(strtoupper($editLang)) ?> Çevirisi</th><th style="width:60px">Sil</th></tr></thead>
                                <tbody>
                                    <?php if (empty($pageKeys)): ?>
                                        <tr><td colspan="4" class="text-center text-secondary py-3">Eşleşen anahtar bulunamadı.</td></tr>
                                    <?php else: foreach ($pageKeys as $pk): ?>
                                    <tr>
                                        <td><code class="small"><?= htmlspecialchars($pk) ?></code></td>
                                        <td class="small text-secondary"><?= htmlspecialchars($enDictRef[$pk] ?? '') ?></td>
                                        <td><input type="text" name="entries[<?= htmlspecialchars($pk) ?>]" class="form-control form-control-sm" value="<?= htmlspecialchars($curDict[$pk] ?? '') ?>"></td>
                                        <td class="text-center">
                                            <button type="submit" form="delKeyForm_<?= md5($pk) ?>" class="btn btn-xs btn-outline-danger btn-sm" title="Sil"><i class="fa-solid fa-trash"></i></button>
                                        </td>
                                    </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                            <?php if ($totalPagesKeys > 1): ?>
                            <div class="p-2 d-flex gap-1 flex-wrap border-top border-secondary">
                                <?php for ($pi = 1; $pi <= min(20, $totalPagesKeys); $pi++): ?>
                                    <a class="btn btn-sm <?= $pi === $kp ? 'btn-gold' : 'btn-outline-secondary' ?>" href="index.php?sid=<?= $sid ?>&tab=languages&edit_lang=<?= urlencode($editLang) ?>&key_scope=<?= urlencode($keyScope) ?>&key_q=<?= urlencode($keyQ) ?>&kp=<?= $pi ?>"><?= $pi ?></a>
                                <?php endfor; ?>
                            </div>
                            <?php endif; ?>
                        </form>
                        <?php foreach ($pageKeys as $pk): ?>
                            <form id="delKeyForm_<?= md5($pk) ?>" method="POST" action="actions.php" class="d-none" onsubmit="return confirm('Bu anahtarı silmek istiyor musunuz?');">
                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="delete_lang_key">
                                <input type="hidden" name="edit_lang" value="<?= htmlspecialchars($editLang) ?>"><input type="hidden" name="del_key" value="<?= htmlspecialchars($pk) ?>">
                                <input type="hidden" name="key_scope" value="<?= htmlspecialchars($keyScope) ?>"><input type="hidden" name="key_q" value="<?= htmlspecialchars($keyQ) ?>">
                            </form>
                        <?php endforeach; ?>
                    </div>
                </div>

            <!-- TAB: TELEPORT -->
            <?php elseif ($tab === 'teleport'):
                $tpVillages = query("SELECT v.wid, v.vname, v.owner, u.username FROM `{$prefix}village` v LEFT JOIN `{$prefix}user` u ON v.owner=u.uid ORDER BY v.wid ASC LIMIT 300")->fetchAll(PDO::FETCH_ASSOC);
            ?>
                <div class="card">
                    <div class="card-header"><i class="fa-solid fa-location-crosshairs me-2"></i>Köy Taşıma (Haritada Işınlama)</div>
                    <div class="card-body">
                        <form method="POST" action="actions.php">
                            <input type="hidden" name="sid" value="<?= $sid ?>">
                            <input type="hidden" name="action" value="teleport_village">
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label class="form-label">Taşınacak Köy</label>
                                    <select name="wid" class="form-select" required>
                                        <?php foreach ($tpVillages as $tv): ?>
                                            <option value="<?= (int)$tv['wid'] ?>" <?= (int)$tv['wid'] === (int)$selectedWid ? 'selected' : '' ?>>
                                                #<?= (int)$tv['wid'] ?> - <?= htmlspecialchars($tv['vname']) ?> (<?= htmlspecialchars($tv['username'] ?? 'NPC') ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Taşıma Modu</label>
                                    <select name="mode" class="form-select">
                                        <option value="manual">Manuel Koordinat (X | Y)</option>
                                        <option value="auto">Otomatik Boş Alan</option>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Hedef X (-70..70)</label>
                                    <input type="number" name="target_x" id="tpTargetX" class="form-control" min="-70" max="70" value="0">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label">Hedef Y (-70..70)</label>
                                    <input type="number" name="target_y" id="tpTargetY" class="form-control" min="-70" max="70" value="0">
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-3 my-3">
                                <div class="form-check mb-0">
                                    <input type="checkbox" name="sync_world" value="1" class="form-check-input" id="tpSync" checked>
                                    <label class="form-check-label" for="tpSync">Harita (world) ve çevrimiçi oyuncu önbelleğini senkronize et</label>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-info" onclick="checkTpCoords()">
                                    <i class="fa-solid fa-magnifying-glass-location me-1"></i>Koordinatı Kontrol Et
                                </button>
                                <span id="tpCoordStatus" class="small"></span>
                            </div>
                            <button type="submit" class="btn btn-gold"><i class="fa-solid fa-paper-plane me-1"></i>Köyü Taşı</button>
                        </form>
                        <script>
                        function checkTpCoords() {
                            var x = document.getElementById('tpTargetX').value;
                            var y = document.getElementById('tpTargetY').value;
                            var st = document.getElementById('tpCoordStatus');
                            st.textContent = 'Kontrol ediliyor...';
                            var fd = new FormData();
                            fd.append('sid', '<?= $sid ?>');
                            fd.append('action', 'check_coordinates');
                            fd.append('x', x);
                            fd.append('y', y);
                            fetch('actions.php', { method: 'POST', body: fd })
                                .then(r => r.json())
                                .then(d => {
                                    st.className = 'small fw-bold ' + (d.available ? 'text-success' : 'text-danger');
                                    st.textContent = d.message || (d.available ? 'Uygun' : 'Dolu');
                                }).catch(() => { st.textContent = 'Kontrol edilemedi.'; });
                        }
                        </script>
                    </div>
                </div>

            <!-- TAB: WW (WORLD WONDER) -->
            <?php elseif ($tab === 'ww'):
                $wwServers = query("SELECT * FROM `global_server_data` ORDER BY `sid` ASC")->fetchAll(PDO::FETCH_ASSOC);
            ?>
                <div class="card">
                    <div class="card-header"><i class="fa-solid fa-monument me-2"></i>Dünya Harikası (World Wonder) Zamanlama ve Çıkarma</div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-dark table-hover align-middle">
                                <thead><tr><th>Sunucu</th><th>Durum</th><th>Planlanan Çıkış</th><th>Zamanla</th><th>Anında Çıkar</th></tr></thead>
                                <tbody>
                                    <?php foreach ($wwServers as $ws): ?>
                                    <tr>
                                        <td><b><?= htmlspecialchars($ws['name']) ?></b> (<?= htmlspecialchars($ws['prefix']) ?>)</td>
                                        <td><?= !empty($ws['ww_spawned']) ? '<span class="badge bg-success">Çıkarıldı</span>' : '<span class="badge bg-warning text-dark">Bekliyor</span>' ?></td>
                                        <td><?= !empty($ws['ww_spawn_at']) ? date('d.m.Y H:i', (int)$ws['ww_spawn_at']) : (($ws['ww_spawn_days'] ?? 111) . ' gün') ?></td>
                                        <td>
                                            <form method="POST" action="actions.php" class="d-flex gap-1 align-items-center">
                                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                                <input type="hidden" name="action" value="save_ww_schedule">
                                                <input type="hidden" name="target_sid" value="<?= (int)$ws['sid'] ?>">
                                                <select name="ww_mode" class="form-select form-select-sm" style="width:auto">
                                                    <option value="days_from_now">Bugünden +Gün</option>
                                                    <option value="days_from_start">Açılıştan +Gün</option>
                                                    <option value="exact_date">Tam Tarih</option>
                                                </select>
                                                <input type="number" name="ww_days" class="form-control form-control-sm" style="width:70px" value="30">
                                                <input type="datetime-local" name="ww_exact_date" class="form-control form-control-sm" style="width:170px">
                                                <button type="submit" class="btn btn-sm btn-outline-warning">Kaydet</button>
                                            </form>
                                        </td>
                                        <td>
                                            <form method="POST" action="actions.php" onsubmit="return confirm('Dünya Harikası köyleri hemen haritaya çıkarılsın mı?');">
                                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                                <input type="hidden" name="action" value="spawn_ww_now">
                                                <input type="hidden" name="target_sid" value="<?= (int)$ws['sid'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger"><i class="fa-solid fa-bolt me-1"></i>Şimdi Çıkar</button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <!-- TAB: MOVEMENTS -->
            <?php elseif ($tab === 'movements'):
                $moves = query("SELECT m.*, v1.vname AS from_name, v2.vname AS to_name FROM `{$prefix}troop_move` m LEFT JOIN `{$prefix}village` v1 ON m.`from`=v1.wid LEFT JOIN `{$prefix}village` v2 ON m.`to`=v2.wid ORDER BY m.`end` ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
            ?>
                <div class="card">
                    <div class="card-header"><i class="fa-solid fa-person-running me-2"></i>Canlı Asker Hareketleri (<?= count($moves) ?>)</div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-dark table-hover mb-0 align-middle">
                                <thead><tr><th>ID</th><th>Tür</th><th>Çıkış</th><th>Hedef</th><th>Varış</th><th>İşlem</th></tr></thead>
                                <tbody>
                                    <?php if (empty($moves)): ?>
                                        <tr><td colspan="6" class="text-center text-secondary py-4">Şu anda aktif asker hareketi yok.</td></tr>
                                    <?php else: foreach ($moves as $mv): ?>
                                    <tr>
                                        <td>#<?= (int)$mv['id'] ?></td>
                                        <td><span class="badge bg-info text-dark">Tip <?= (int)$mv['type'] ?></span></td>
                                        <td><?= htmlspecialchars($mv['from_name'] ?? ('WID:' . $mv['from'])) ?></td>
                                        <td><?= htmlspecialchars($mv['to_name'] ?? ('WID:' . $mv['to'])) ?></td>
                                        <td><?= date('d.m.Y H:i:s', (int)$mv['end']) ?></td>
                                        <td>
                                            <form method="POST" action="actions.php" class="d-inline">
                                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="instant_movement"><input type="hidden" name="move_id" value="<?= (int)$mv['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-success">Anında Tamamla</button>
                                            </form>
                                            <form method="POST" action="actions.php" class="d-inline">
                                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="cancel_movement"><input type="hidden" name="move_id" value="<?= (int)$mv['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">İptal / Geri Döndür</button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            <!-- TAB: KINGDOMS -->
            <?php elseif ($tab === 'kingdoms'):
                $kds = query("SELECT k.*, (SELECT COUNT(*) FROM `{$prefix}user` u WHERE u.kingdom=k.id) AS member_count FROM `{$prefix}kingdom` k ORDER BY k.id ASC")->fetchAll(PDO::FETCH_ASSOC);
                $kdUsers = query("SELECT uid, username, kingdom FROM `{$prefix}user` WHERE uid > 10 ORDER BY uid ASC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
            ?>
                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-crown me-2"></i>Krallıklar (<?= count($kds) ?>)</div>
                            <div class="card-body p-0">
                                <table class="table table-dark table-hover mb-0 align-middle">
                                    <thead><tr><th>ID</th><th>Etiket (Tag)</th><th>Üye Sayısı</th><th>İşlem</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($kds)): ?>
                                            <tr><td colspan="4" class="text-center text-secondary py-4">Henüz kurulmuş krallık yok.</td></tr>
                                        <?php else: foreach ($kds as $k): ?>
                                        <tr>
                                            <td>#<?= (int)$k['id'] ?></td>
                                            <td>
                                                <form method="POST" action="actions.php" class="d-flex gap-1 align-items-center mb-1">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="update_kingdom"><input type="hidden" name="kid" value="<?= (int)$k['id'] ?>">
                                                    <input type="text" name="tag" class="form-control form-control-sm" value="<?= htmlspecialchars($k['tag'] ?? '') ?>" style="max-width:130px">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning">Etiket</button>
                                                </form>
                                                <form method="POST" action="actions.php" class="d-flex gap-1 align-items-center">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_update_kingdom_vp"><input type="hidden" name="kid" value="<?= (int)$k['id'] ?>">
                                                    <input type="number" name="vca" class="form-control form-control-sm" value="<?= (int)($k['vca'] ?? 0) ?>" style="max-width:80px" title="Zafer Puanı">
                                                    <input type="hidden" name="vcw" value="<?= (int)($k['vcw'] ?? 0) ?>">
                                                    <input type="text" name="pubdesc" class="form-control form-control-sm" value="<?= htmlspecialchars($k['pubdesc'] ?? '') ?>" placeholder="Açıklama" style="max-width:130px">
                                                    <button type="submit" class="btn btn-sm btn-outline-info">VP</button>
                                                </form>
                                            </td>
                                            <td><?= (int)$k['member_count'] ?></td>
                                            <td>
                                                <form method="POST" action="actions.php" onsubmit="return confirm('Krallık dağıtılsın mı?');">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="disband_kingdom"><input type="hidden" name="kid" value="<?= (int)$k['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Dağıt</button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-user-tag me-2"></i>Oyuncuyu Krallığa Ata</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="assign_kingdom_member">
                                    <div class="mb-2">
                                        <label class="form-label small">Oyuncu</label>
                                        <select name="uid" class="form-select form-select-sm">
                                            <?php foreach ($kdUsers as $ku): ?>
                                                <option value="<?= (int)$ku['uid'] ?>">#<?= (int)$ku['uid'] ?> - <?= htmlspecialchars($ku['username']) ?> (K:<?= (int)$ku['kingdom'] ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small">Krallık ID (0 = Çıkar)</label>
                                        <input type="number" name="kid" class="form-control form-control-sm" value="0" min="0">
                                    </div>
                                    <button type="submit" class="btn btn-gold btn-sm w-100">Atamayı Uygula</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <?php
                    $treaties = [];
                    $societies = [];
                    $kdNameMap = [];
                    foreach ($kds as $kr) { $kdNameMap[(int)$kr['id']] = $kr['tag'] ?? ('#' . $kr['id']); }
                    try {
                        $treaties = query("SELECT * FROM `{$prefix}kingdom_treaty` ORDER BY `id` DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
                    } catch (Throwable $e) {}
                    try {
                        $societies = query("SELECT s.*, u.username AS founder_name, (SELECT COUNT(*) FROM `{$prefix}society_member` m WHERE m.societyId=s.id) AS member_cnt FROM `{$prefix}society` s LEFT JOIN `{$prefix}user` u ON u.uid=s.founderId ORDER BY s.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
                    } catch (Throwable $e) {}
                    $treatyTypes = [1 => 'Saldırmazlık (NAP)', 2 => 'Konfederasyon / İttifak', 3 => 'Savaş İlanı', 4 => 'Krallık Birliği (Union)'];
                    $kdRulesDip = GameRulesConfig::get($prefix);
                ?>
                <div class="row g-4 mt-1">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span><i class="fa-solid fa-handshake me-2"></i>Krallık Diplomasi &amp; Antlaşmaları (<?= count($treaties) ?>)</span>
                                <span class="badge bg-secondary">Haraç: %<?= (int)($kdRulesDip['balancing']['tribute_percent'] ?? 20) ?> | Union: <?= !empty($kdRulesDip['balancing']['kingdom_union_enabled']) ? 'Açık' : 'Kapalı' ?></span>
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-dark table-hover mb-0 align-middle">
                                    <thead><tr><th>ID</th><th>Taraflar</th><th>Tür</th><th>Durum</th><th>İşlem</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($treaties)): ?>
                                            <tr><td colspan="5" class="text-center text-secondary py-3">Kayıtlı krallık antlaşması yok.</td></tr>
                                        <?php else: foreach ($treaties as $tr): ?>
                                        <tr>
                                            <td>#<?= (int)$tr['id'] ?></td>
                                            <td>
                                                <span class="fw-bold"><?= htmlspecialchars($kdNameMap[(int)$tr['fromKingdomId']] ?? ('K#' . $tr['fromKingdomId'])) ?></span>
                                                <i class="fa-solid fa-arrows-left-right mx-1 text-secondary"></i>
                                                <span class="fw-bold"><?= htmlspecialchars($kdNameMap[(int)$tr['toKingdomId']] ?? ('K#' . $tr['toKingdomId'])) ?></span>
                                            </td>
                                            <td><?= htmlspecialchars($treatyTypes[(int)$tr['type']] ?? ('Tip #' . $tr['type'])) ?></td>
                                            <td>
                                                <?php if ((int)$tr['status'] === 1): ?>
                                                    <span class="badge bg-success">Aktif</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning text-dark">Beklemede</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="d-flex gap-1">
                                                <?php if ((int)$tr['status'] !== 1): ?>
                                                <form method="POST" action="actions.php">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_diplomacy_op"><input type="hidden" name="op" value="approve_treaty"><input type="hidden" name="treaty_id" value="<?= (int)$tr['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-success">Onayla</button>
                                                </form>
                                                <?php endif; ?>
                                                <form method="POST" action="actions.php" onsubmit="return confirm('Antlaşma iptal edilsin mi?');">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_diplomacy_op"><input type="hidden" name="op" value="cancel_treaty"><input type="hidden" name="treaty_id" value="<?= (int)$tr['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-danger">İptal Et</button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-scroll me-2"></i>Antlaşma Oluştur</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_diplomacy_op"><input type="hidden" name="op" value="create_treaty">
                                    <div class="mb-2">
                                        <label class="form-label small">1. Krallık</label>
                                        <select name="from_kid" class="form-select form-select-sm" required>
                                            <?php foreach ($kds as $kr): ?>
                                                <option value="<?= (int)$kr['id'] ?>">#<?= (int)$kr['id'] ?> - <?= htmlspecialchars($kr['tag'] ?? '') ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small">2. Krallık</label>
                                        <select name="to_kid" class="form-select form-select-sm" required>
                                            <?php foreach ($kds as $kr): ?>
                                                <option value="<?= (int)$kr['id'] ?>">#<?= (int)$kr['id'] ?> - <?= htmlspecialchars($kr['tag'] ?? '') ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small">Antlaşma Türü</label>
                                        <select name="treaty_type" class="form-select form-select-sm">
                                            <?php foreach ($treatyTypes as $ttVal => $ttLbl): ?>
                                                <option value="<?= $ttVal ?>"><?= htmlspecialchars($ttLbl) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" name="treaty_status" value="1" id="treatyActiveChk" checked>
                                        <label class="form-check-label small" for="treatyActiveChk">Doğrudan Aktif Olarak Başlat</label>
                                    </div>
                                    <button type="submit" class="btn btn-gold btn-sm w-100" <?= count($kds) < 2 ? 'disabled' : '' ?>>Antlaşmayı Kaydet</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mt-4">
                    <div class="card-header"><i class="fa-solid fa-mask me-2"></i>Gizli Cemiyetler / Secret Societies (<?= count($societies) ?>)</div>
                    <div class="card-body p-0">
                        <table class="table table-dark table-hover mb-0 align-middle">
                            <thead><tr><th>ID</th><th>Cemiyet Adı</th><th>Kurucu</th><th>Üye</th><th>Açıklama</th><th>İşlem</th></tr></thead>
                            <tbody>
                                <?php if (empty($societies)): ?>
                                    <tr><td colspan="6" class="text-center text-secondary py-3">Kurulmuş gizli cemiyet bulunmuyor.</td></tr>
                                <?php else: foreach ($societies as $soc): ?>
                                <tr>
                                    <td>#<?= (int)$soc['id'] ?></td>
                                    <td class="fw-bold"><?= htmlspecialchars($soc['name'] ?? '') ?></td>
                                    <td><?= htmlspecialchars($soc['founder_name'] ?? ('UID #' . $soc['founderId'])) ?></td>
                                    <td><span class="badge bg-info text-dark"><?= (int)$soc['member_cnt'] ?> üye</span></td>
                                    <td class="small text-secondary"><?= htmlspecialchars(mb_strimwidth((string)($soc['description'] ?? ''), 0, 80, '...')) ?></td>
                                    <td>
                                        <form method="POST" action="actions.php" onsubmit="return confirm('Bu gizli cemiyet kapatılsın mı?');">
                                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_diplomacy_op"><input type="hidden" name="op" value="close_society"><input type="hidden" name="society_id" value="<?= (int)$soc['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Kapat</button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <!-- TAB: AUCTIONS -->
            <?php elseif ($tab === 'auctions'):
                $auctions = query("SELECT * FROM `{$prefix}auction` ORDER BY `id` DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
                $heroItemImgMap = [];
                $gameIdxPath = dirname(__DIR__) . '/game/s1/index.php';
                if (file_exists($gameIdxPath)) {
                    $gSrc = file_get_contents($gameIdxPath);
                    if (preg_match('/"heroItems":\s*(\{.*?\}),\s*"maxUpgrades"/s', $gSrc, $hm)) {
                        $hiDecoded = json_decode($hm[1] . '}', true);
                        if (is_array($hiDecoded)) {
                            foreach ($hiDecoded as $hId => $hCfg) {
                                if (!empty($hCfg['images'][0])) {
                                    $heroItemImgMap[(int)$hId] = $hCfg['images'][0];
                                }
                            }
                        }
                    }
                }
                $heroSpriteCss = '';
                $ltrPath = dirname(__DIR__) . '/cdn/0.120.30/layout/css/ltr.css';
                if (file_exists($ltrPath)) {
                    $ltrSrc = file_get_contents($ltrPath);
                    if (preg_match_all('/(?:\.halloweenWorld\s+)?\.heroItem_[a-zA-Z0-9_]+_large_illu(?:\.(?:male|female))?\{[^}]+\}/', $ltrSrc, $cm)) {
                        $heroSpriteCss = str_replace('../images/', 'http://cdn.localtest.me/0.120.30/layout/images/', implode("\n", $cm[0]));
                    }
                }
            ?>
                <?php if ($heroSpriteCss): ?>
                <style>
                    <?= $heroSpriteCss ?>
                    .admin-item-box {
                        width: 42px;
                        height: 42px;
                        background: #f7f5f2;
                        border: 1px solid #b8b2a9;
                        border-radius: 3px;
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        overflow: hidden;
                        flex-shrink: 0;
                    }
                    .admin-item-box > i {
                        display: block;
                        transform: scale(0.66);
                        transform-origin: center center;
                        flex-shrink: 0;
                    }
                </style>
                <?php endif; ?>
                <div class="card mb-4">
                    <div class="card-header"><i class="fa-solid fa-wand-magic-sparkles me-2"></i>Özel Sistem Müzayedesi Oluştur</div>
                    <div class="card-body">
                        <form method="POST" action="actions.php" class="row g-2 align-items-end">
                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="create_custom_auction">
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Eşya</label>
                                <select name="item_type" class="form-select form-select-sm">
                                    <option value="163">Kil Şampiyon Tableti (163)</option>
                                    <option value="164">Ahşap Şampiyon Tableti (164)</option>
                                    <option value="165">Bronz Şampiyon Tableti (165)</option>
                                    <option value="162">Havai Fişek (162)</option>
                                    <option value="112">Merhem (112)</option>
                                    <option value="113">Parşömen (113)</option>
                                    <option value="114">Su Kovası (114)</option>
                                    <option value="115">Bilgelik Kitabı (115)</option>
                                    <option value="116">Sanat Eseri (116)</option>
                                    <option value="117">Küçük Sargı (117)</option>
                                    <option value="118">Büyük Sargı (118)</option>
                                    <option value="119">Kafes (119)</option>
                                    <option value="4">Miğfer #4</option>
                                    <option value="7">Miğfer #7</option>
                                    <option value="16">Silah #16</option>
                                    <option value="19">Silah #19</option>
                                    <option value="82">Zırh #82</option>
                                </select>
                            </div>
                            <div class="col-md-2"><label class="form-label small fw-bold">Adet</label><input type="number" name="item_amount" class="form-control form-control-sm" value="1" min="1" max="1000"></div>
                            <div class="col-md-2"><label class="form-label small fw-bold">Başlangıç (Gümüş)</label><input type="number" name="start_price" class="form-control form-control-sm" value="250" min="10"></div>
                            <div class="col-md-2"><label class="form-label small fw-bold">Süre (Saat)</label><input type="number" name="duration_hours" class="form-control form-control-sm" value="6" min="1" max="168"></div>
                            <div class="col-md-2"><button type="submit" class="btn btn-gold btn-sm w-100"><i class="fa-solid fa-plus me-1"></i>Oluştur</button></div>
                        </form>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span><i class="fa-solid fa-gavel me-2"></i>Müzayede Evi Yönetimi</span>
                        <div class="d-flex gap-2 align-items-center">
                            <form method="POST" action="actions.php" class="d-inline">
                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_process_ended_auctions">
                                <button type="submit" class="btn btn-sm btn-success"><i class="fa-solid fa-box-open me-1"></i>Bitenleri Teslim Et</button>
                            </form>
                            <form method="POST" action="actions.php" class="d-flex gap-2 align-items-center">
                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="spawn_system_auctions">
                                <input type="number" name="spawn_count" class="form-control form-control-sm" style="width:70px" value="10" min="1" max="30">
                                <button type="submit" class="btn btn-sm btn-gold"><i class="fa-solid fa-plus me-1"></i>Sistem Eşyası Ekle</button>
                            </form>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-dark table-hover mb-0 align-middle">
                            <thead><tr><th>ID</th><th>Eşya (tip:adet)</th><th>Güncel Teklif</th><th>Bitiş</th><th>Sil</th></tr></thead>
                            <tbody>
                                <?php if (empty($auctions)): ?>
                                    <tr><td colspan="5" class="text-center text-secondary py-4">Aktif müzayede yok.</td></tr>
                                <?php else: foreach ($auctions as $au):
                                    $auParts = explode(':', (string)($au['item'] ?? ''));
                                    $auItemType = (int)($auParts[0] ?? 0);
                                    $auItemAmt = (int)($auParts[1] ?? 1);
                                    $auImgKey = $heroItemImgMap[$auItemType] ?? '';
                                ?>
                                <tr>
                                    <td>#<?= (int)$au['id'] ?></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <?php if ($auImgKey): ?>
                                                <span class="admin-item-box"><i class="heroItem_<?= htmlspecialchars($auImgKey) ?>_large_illu male"></i></span>
                                            <?php else: ?>
                                                <span class="admin-item-box text-secondary"><i class="fa-solid fa-box"></i></span>
                                            <?php endif; ?>
                                            <div>
                                                <code><?= htmlspecialchars($au['item'] ?? '') ?></code>
                                                <div class="small text-secondary">Tip #<?= $auItemType ?> &times; <?= $auItemAmt ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-warning fw-bold"><?= (int)$au['bid'] ?> Gümüş</td>
                                    <td><?= date('d.m.Y H:i', (int)$au['end']) ?></td>
                                    <td>
                                        <form method="POST" action="actions.php">
                                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="delete_auction"><input type="hidden" name="auction_id" value="<?= (int)$au['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <!-- TAB: COMMUNITY -->
            <?php elseif ($tab === 'community' || $tab === 'chat_reports'):
                $sub = ($tab === 'chat_reports') ? 'reports' : ($_GET['sub'] ?? 'modes');
                $cSettings = file_exists(__DIR__ . '/../site_settings.json') ? (json_decode(file_get_contents(__DIR__ . '/../site_settings.json'), true) ?: []) : [];
                $pModes = $cSettings['portal_modes'] ?? ['forum'=>'internal','blog'=>'internal','wiki'=>'internal','help'=>'internal'];
            ?>
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span><i class="fa-solid fa-comments me-2"></i>Topluluk, İçerik &amp; Destek Yönetimi</span>
                        <div class="d-flex gap-2">
                            <a href="index.php?sid=<?= $sid ?>&tab=community&sub=modes" class="btn btn-sm <?= $sub === 'modes' ? 'btn-gold' : 'btn-outline-light' ?>">Portal Modları</a>
                            <a href="index.php?sid=<?= $sid ?>&tab=community&sub=forum" class="btn btn-sm <?= $sub === 'forum' ? 'btn-gold' : 'btn-outline-light' ?>">Forum</a>
                            <a href="index.php?sid=<?= $sid ?>&tab=community&sub=blog" class="btn btn-sm <?= $sub === 'blog' ? 'btn-gold' : 'btn-outline-light' ?>">Blog</a>
                            <a href="index.php?sid=<?= $sid ?>&tab=community&sub=wiki" class="btn btn-sm <?= $sub === 'wiki' ? 'btn-gold' : 'btn-outline-light' ?>">Wiki</a>
                            <a href="index.php?sid=<?= $sid ?>&tab=community&sub=help" class="btn btn-sm <?= $sub === 'help' ? 'btn-gold' : 'btn-outline-light' ?>">Yardım &amp; Ticket</a>
                            <a href="index.php?sid=<?= $sid ?>&tab=community&sub=reports" class="btn btn-sm <?= $sub === 'reports' ? 'btn-gold' : 'btn-outline-light' ?>">Sohbet Bildirimleri</a>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if ($sub === 'modes'): ?>
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="save_portal_modes">
                                <div class="row g-3">
                                    <?php foreach (['forum'=>['Forum','forum_url'],'blog'=>['Blog','social_blog'],'wiki'=>['Wiki','wiki_url'],'help'=>['Yardım Merkezi','help_center_url']] as $mk => [$ml, $murl]): ?>
                                    <div class="col-md-6">
                                        <div class="border border-secondary rounded p-3">
                                            <label class="form-label fw-bold"><?= $ml ?> Modu</label>
                                            <select name="mode_<?= $mk ?>" class="form-select form-select-sm mb-2">
                                                <option value="internal" <?= ($pModes[$mk] ?? 'internal') === 'internal' ? 'selected' : '' ?>>Dahili (Lobi İçi)</option>
                                                <option value="external" <?= ($pModes[$mk] ?? '') === 'external' ? 'selected' : '' ?>>Harici URL</option>
                                            </select>
                                            <input type="text" name="<?= $murl ?>" class="form-control form-control-sm" value="<?= htmlspecialchars($cSettings[$murl] ?? '') ?>" placeholder="Harici URL">
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="submit" class="btn btn-gold mt-3">Modları Kaydet</button>
                            </form>

                        <?php elseif ($sub === 'forum'):
                            $fCats = query("SELECT * FROM `global_forum_categories` ORDER BY `sort_order` ASC, `id` ASC")->fetchAll(PDO::FETCH_ASSOC);
                            $fTopics = query("SELECT * FROM `global_forum_topics` ORDER BY `created_at` DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
                        ?>
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <form method="POST" action="actions.php" enctype="multipart/form-data" class="border border-secondary rounded p-3 mb-3">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_forum_save">
                                        <h6 class="text-warning">Yeni Forum Konusu Aç</h6>
                                        <select name="category" class="form-select form-select-sm mb-2">
                                            <?php foreach ($fCats as $fc): ?><option value="<?= htmlspecialchars($fc['slug']) ?>"><?= htmlspecialchars($fc['name']) ?></option><?php endforeach; ?>
                                        </select>
                                        <input type="text" name="title" class="form-control form-control-sm mb-2" placeholder="Başlık" required>
                                        <div class="mb-2">
                                            <label class="form-label small fw-bold mb-1">Görsel Yükle (PNG/JPG/WebP)</label>
                                            <input type="file" name="image_file" accept="image/*" class="form-control form-control-sm mb-1">
                                            <input type="text" name="image_url" class="form-control form-control-sm" placeholder="veya Görsel URL (opsiyonel)">
                                        </div>
                                        <textarea name="content" class="form-control form-control-sm mb-2" rows="3" placeholder="İçerik" required></textarea>
                                        <div class="form-check mb-2"><input type="checkbox" name="is_pinned" value="1" class="form-check-input" id="fPin"><label class="form-check-label" for="fPin">Sabitle</label></div>
                                        <button type="submit" class="btn btn-sm btn-gold">Konuyu Yayınla</button>
                                    </form>
                                    <form method="POST" action="actions.php" class="border border-secondary rounded p-3 mb-3">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_forum_cat_save">
                                        <h6 class="text-info">Yeni Kategori Ekle</h6>
                                        <input type="text" name="name" class="form-control form-control-sm mb-2" placeholder="Kategori Adı" required>
                                        <input type="text" name="slug" class="form-control form-control-sm mb-2" placeholder="slug (opsiyonel)">
                                        <button type="submit" class="btn btn-sm btn-outline-info">Kategori Ekle</button>
                                    </form>
                                    <div class="border border-secondary rounded p-2">
                                        <small class="text-secondary d-block mb-1 fw-bold">Kategoriler</small>
                                        <?php foreach ($fCats as $fc): ?>
                                        <div class="d-flex justify-content-between align-items-center py-1 border-bottom border-secondary">
                                            <span><?= htmlspecialchars($fc['name']) ?> <code class="small"><?= htmlspecialchars($fc['slug']) ?></code></span>
                                            <form method="POST" action="actions.php" class="d-inline" onsubmit="return confirm('Kategori silinsin mi?');">
                                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_forum_cat_delete"><input type="hidden" name="cat_id" value="<?= (int)$fc['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1"><i class="fa-solid fa-trash"></i></button>
                                            </form>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <div class="col-md-7">
                                    <table class="table table-dark table-sm align-middle">
                                        <thead><tr><th>Konu</th><th>Kategori</th><th>İşlem</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($fTopics as $ft): ?>
                                            <tr>
                                                <td><b><?= htmlspecialchars($ft['title']) ?></b> <?= $ft['is_pinned'] ? '<span class="badge bg-warning text-dark">Sabit</span>' : '' ?> <?= $ft['is_locked'] ? '<span class="badge bg-danger">Kilitli</span>' : '' ?></td>
                                                <td><code><?= htmlspecialchars($ft['category']) ?></code></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="modal" data-bs-target="#editForumModal<?= (int)$ft['id'] ?>" title="Düzenle"><i class="fa-solid fa-pen-to-square"></i></button>
                                                    <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_forum_toggle"><input type="hidden" name="topic_id" value="<?= (int)$ft['id'] ?>"><input type="hidden" name="field" value="is_pinned"><button class="btn btn-sm btn-outline-warning">Sabitle</button></form>
                                                    <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_forum_toggle"><input type="hidden" name="topic_id" value="<?= (int)$ft['id'] ?>"><input type="hidden" name="field" value="is_locked"><button class="btn btn-sm btn-outline-secondary">Kilitle</button></form>
                                                    <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_forum_delete"><input type="hidden" name="topic_id" value="<?= (int)$ft['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button></form>
                                                </td>
                                            </tr>
                                            <div class="modal fade" id="editForumModal<?= (int)$ft['id'] ?>" tabindex="-1">
                                                <div class="modal-dialog modal-lg">
                                                    <div class="modal-content bg-dark">
                                                        <form method="POST" action="actions.php" enctype="multipart/form-data">
                                                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_forum_save"><input type="hidden" name="topic_id" value="<?= (int)$ft['id'] ?>">
                                                            <div class="modal-header"><h5 class="modal-title text-warning">Forum Konusunu Düzenle (#<?= (int)$ft['id'] ?>)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                                            <div class="modal-body">
                                                                <div class="mb-2"><label class="form-label small fw-bold">Kategori</label><select name="category" class="form-select form-select-sm"><?php foreach ($fCats as $fc): ?><option value="<?= htmlspecialchars($fc['slug']) ?>" <?= $fc['slug']===$ft['category']?'selected':'' ?>><?= htmlspecialchars($fc['name']) ?></option><?php endforeach; ?></select></div>
                                                                <div class="mb-2"><label class="form-label small fw-bold">Başlık</label><input type="text" name="title" class="form-control form-control-sm" value="<?= htmlspecialchars($ft['title']) ?>" required></div>
                                                                <div class="mb-2"><label class="form-label small fw-bold">Görsel Yükle (opsiyonel)</label><input type="file" name="image_file" accept="image/*" class="form-control form-control-sm mb-1"><input type="text" name="image_url" class="form-control form-control-sm" value="<?= htmlspecialchars($ft['image_url'] ?? '') ?>" placeholder="Görsel URL"></div>
                                                                <div class="mb-2"><label class="form-label small fw-bold">İçerik</label><textarea name="content" class="form-control form-control-sm" rows="5" required><?= htmlspecialchars($ft['content']) ?></textarea></div>
                                                                <div class="form-check"><input type="checkbox" name="is_pinned" value="1" class="form-check-input" id="fPinEd<?= (int)$ft['id'] ?>" <?= !empty($ft['is_pinned'])?'checked':'' ?>><label class="form-check-label" for="fPinEd<?= (int)$ft['id'] ?>">Sabitle</label></div>
                                                            </div>
                                                            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">İptal</button><button type="submit" class="btn btn-gold btn-sm">Güncelle</button></div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                        <?php elseif ($sub === 'blog'):
                            $bPosts = query("SELECT * FROM `global_blog_posts` ORDER BY `published_at` DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
                        ?>
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <form method="POST" action="actions.php" enctype="multipart/form-data" class="border border-secondary rounded p-3">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_blog_save">
                                        <h6 class="text-warning">Yeni Blog Yazısı</h6>
                                        <input type="text" name="title" class="form-control form-control-sm mb-2" placeholder="Başlık" required>
                                        <input type="text" name="tag" class="form-control form-control-sm mb-2" value="Güncelleme" placeholder="Etiket">
                                        <input type="text" name="summary" class="form-control form-control-sm mb-2" placeholder="Kısa özet">
                                        <div class="mb-2">
                                            <label class="form-label small fw-bold mb-1">Görsel Yükle (PNG/JPG/WebP)</label>
                                            <input type="file" name="image_file" accept="image/*" class="form-control form-control-sm mb-1">
                                            <input type="text" name="image_url" class="form-control form-control-sm" placeholder="veya Görsel URL (opsiyonel)">
                                        </div>
                                        <textarea name="content" class="form-control form-control-sm mb-2" rows="4" placeholder="İçerik" required></textarea>
                                        <div class="form-check mb-2"><input type="checkbox" name="is_active" value="1" class="form-check-input" checked id="blAct"><label class="form-check-label" for="blAct">Yayında</label></div>
                                        <button type="submit" class="btn btn-sm btn-gold">Yayınla</button>
                                    </form>
                                </div>
                                <div class="col-md-7">
                                    <table class="table table-dark table-sm align-middle">
                                        <thead><tr><th>Başlık</th><th>Etiket</th><th>Sil</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($bPosts as $bp): ?>
                                            <tr>
                                                <td>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <?php if (!empty($bp['image_url'])): ?>
                                                            <img src="<?= htmlspecialchars($bp['image_url']) ?>" alt="" style="width:36px;height:36px;object-fit:cover;border:1px solid #b8b2a9;border-radius:3px;">
                                                        <?php endif; ?>
                                                        <span><?= htmlspecialchars($bp['title']) ?></span>
                                                    </div>
                                                </td>
                                                <td><span class="badge bg-info text-dark"><?= htmlspecialchars($bp['tag']) ?></span></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="modal" data-bs-target="#editBlogModal<?= (int)$bp['id'] ?>" title="Düzenle"><i class="fa-solid fa-pen-to-square"></i></button>
                                                    <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_blog_delete"><input type="hidden" name="blog_id" value="<?= (int)$bp['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button></form>
                                                </td>
                                            </tr>
                                            <div class="modal fade" id="editBlogModal<?= (int)$bp['id'] ?>" tabindex="-1">
                                                <div class="modal-dialog modal-lg">
                                                    <div class="modal-content bg-dark">
                                                        <form method="POST" action="actions.php" enctype="multipart/form-data">
                                                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_blog_save"><input type="hidden" name="blog_id" value="<?= (int)$bp['id'] ?>">
                                                            <div class="modal-header"><h5 class="modal-title text-warning">Blog Yazısını Düzenle (#<?= (int)$bp['id'] ?>)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                                            <div class="modal-body">
                                                                <div class="row g-2 mb-2">
                                                                    <div class="col-8"><label class="form-label small fw-bold">Başlık</label><input type="text" name="title" class="form-control form-control-sm" value="<?= htmlspecialchars($bp['title']) ?>" required></div>
                                                                    <div class="col-4"><label class="form-label small fw-bold">Etiket</label><input type="text" name="tag" class="form-control form-control-sm" value="<?= htmlspecialchars($bp['tag']) ?>"></div>
                                                                </div>
                                                                <div class="mb-2"><label class="form-label small fw-bold">Kısa Özet</label><input type="text" name="summary" class="form-control form-control-sm" value="<?= htmlspecialchars($bp['summary'] ?? '') ?>"></div>
                                                                <div class="mb-2"><label class="form-label small fw-bold">Görsel Yükle (opsiyonel)</label><input type="file" name="image_file" accept="image/*" class="form-control form-control-sm mb-1"><input type="text" name="image_url" class="form-control form-control-sm" value="<?= htmlspecialchars($bp['image_url'] ?? '') ?>" placeholder="Görsel URL"></div>
                                                                <div class="mb-2"><label class="form-label small fw-bold">İçerik</label><textarea name="content" class="form-control form-control-sm" rows="5" required><?= htmlspecialchars($bp['content']) ?></textarea></div>
                                                                <div class="form-check"><input type="checkbox" name="is_active" value="1" class="form-check-input" id="blActEd<?= (int)$bp['id'] ?>" <?= !empty($bp['is_active'])?'checked':'' ?>><label class="form-check-label" for="blActEd<?= (int)$bp['id'] ?>">Yayında</label></div>
                                                            </div>
                                                            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">İptal</button><button type="submit" class="btn btn-gold btn-sm">Güncelle</button></div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                        <?php elseif ($sub === 'wiki'):
                            $wArts = query("SELECT * FROM `global_wiki_articles` ORDER BY `sort_order` ASC, `id` DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
                        ?>
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <form method="POST" action="actions.php" class="border border-secondary rounded p-3">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_wiki_save">
                                        <h6 class="text-warning">Yeni Wiki Makalesi</h6>
                                        <input type="text" name="category" class="form-control form-control-sm mb-2" value="Başlangıç" placeholder="Kategori">
                                        <input type="text" name="title" class="form-control form-control-sm mb-2" placeholder="Makale Başlığı" required>
                                        <textarea name="content" class="form-control form-control-sm mb-2" rows="4" placeholder="İçerik" required></textarea>
                                        <input type="number" name="sort_order" class="form-control form-control-sm mb-2" value="0" placeholder="Sıra">
                                        <button type="submit" class="btn btn-sm btn-gold">Makale Ekle</button>
                                    </form>
                                </div>
                                <div class="col-md-7">
                                    <table class="table table-dark table-sm align-middle">
                                        <thead><tr><th>Kategori</th><th>Başlık</th><th>Sil</th></tr></thead>
                                        <tbody>
                                            <?php foreach ($wArts as $wa): ?>
                                            <tr>
                                                <td><code><?= htmlspecialchars($wa['category']) ?></code></td>
                                                <td><?= htmlspecialchars($wa['title']) ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="modal" data-bs-target="#editWikiModal<?= (int)$wa['id'] ?>" title="Düzenle"><i class="fa-solid fa-pen-to-square"></i></button>
                                                    <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_wiki_delete"><input type="hidden" name="wiki_id" value="<?= (int)$wa['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button></form>
                                                </td>
                                            </tr>
                                            <div class="modal fade" id="editWikiModal<?= (int)$wa['id'] ?>" tabindex="-1">
                                                <div class="modal-dialog modal-lg">
                                                    <div class="modal-content bg-dark">
                                                        <form method="POST" action="actions.php">
                                                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_wiki_save"><input type="hidden" name="wiki_id" value="<?= (int)$wa['id'] ?>">
                                                            <div class="modal-header"><h5 class="modal-title text-warning">Wiki Makalesini Düzenle (#<?= (int)$wa['id'] ?>)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                                            <div class="modal-body">
                                                                <div class="row g-2 mb-2">
                                                                    <div class="col-6"><label class="form-label small fw-bold">Kategori</label><input type="text" name="category" class="form-control form-control-sm" value="<?= htmlspecialchars($wa['category']) ?>"></div>
                                                                    <div class="col-6"><label class="form-label small fw-bold">Sıra</label><input type="number" name="sort_order" class="form-control form-control-sm" value="<?= (int)($wa['sort_order'] ?? 0) ?>"></div>
                                                                </div>
                                                                <div class="mb-2"><label class="form-label small fw-bold">Makale Başlığı</label><input type="text" name="title" class="form-control form-control-sm" value="<?= htmlspecialchars($wa['title']) ?>" required></div>
                                                                <div class="mb-2"><label class="form-label small fw-bold">İçerik</label><textarea name="content" class="form-control form-control-sm" rows="6" required><?= htmlspecialchars($wa['content']) ?></textarea></div>
                                                            </div>
                                                            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">İptal</button><button type="submit" class="btn btn-gold btn-sm">Güncelle</button></div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                        <?php elseif ($sub === 'help'):
                            $hArts = query("SELECT * FROM `global_help_articles` ORDER BY `sort_order` ASC, `id` DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
                            $hTickets = query("SELECT * FROM `global_help_tickets` ORDER BY `id` DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
                        ?>
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <form method="POST" action="actions.php" class="border border-secondary rounded p-3 mb-3">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_help_save">
                                        <h6 class="text-warning">Yeni SSS Maddesi</h6>
                                        <input type="text" name="category" class="form-control form-control-sm mb-2" value="Genel">
                                        <input type="text" name="question" class="form-control form-control-sm mb-2" placeholder="Soru" required>
                                        <textarea name="answer" class="form-control form-control-sm mb-2" rows="3" placeholder="Cevap" required></textarea>
                                        <button type="submit" class="btn btn-sm btn-gold">SSS Ekle</button>
                                    </form>
                                    <table class="table table-dark table-sm align-middle">
                                        <tbody><?php foreach ($hArts as $ha): ?>
                                            <tr>
                                                <td><small class="text-secondary d-block"><?= htmlspecialchars($ha['category'] ?? 'Genel') ?></small><?= htmlspecialchars($ha['question']) ?></td>
                                                <td class="text-end" style="white-space:nowrap;">
                                                    <button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="modal" data-bs-target="#editHelpModal<?= (int)$ha['id'] ?>" title="Düzenle"><i class="fa-solid fa-pen-to-square"></i></button>
                                                    <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_help_delete"><input type="hidden" name="help_id" value="<?= (int)$ha['id'] ?>"><button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button></form>
                                                </td>
                                            </tr>
                                            <div class="modal fade" id="editHelpModal<?= (int)$ha['id'] ?>" tabindex="-1">
                                                <div class="modal-dialog modal-lg">
                                                    <div class="modal-content bg-dark">
                                                        <form method="POST" action="actions.php">
                                                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_help_save"><input type="hidden" name="help_id" value="<?= (int)$ha['id'] ?>">
                                                            <div class="modal-header"><h5 class="modal-title text-warning">SSS Maddesini Düzenle (#<?= (int)$ha['id'] ?>)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                                            <div class="modal-body">
                                                                <div class="row g-2 mb-2">
                                                                    <div class="col-6"><label class="form-label small fw-bold">Kategori</label><input type="text" name="category" class="form-control form-control-sm" value="<?= htmlspecialchars($ha['category'] ?? 'Genel') ?>"></div>
                                                                    <div class="col-6"><label class="form-label small fw-bold">Sıra</label><input type="number" name="sort_order" class="form-control form-control-sm" value="<?= (int)($ha['sort_order'] ?? 0) ?>"></div>
                                                                </div>
                                                                <div class="mb-2"><label class="form-label small fw-bold">Soru</label><input type="text" name="question" class="form-control form-control-sm" value="<?= htmlspecialchars($ha['question']) ?>" required></div>
                                                                <div class="mb-2"><label class="form-label small fw-bold">Cevap</label><textarea name="answer" class="form-control form-control-sm" rows="5" required><?= htmlspecialchars($ha['answer']) ?></textarea></div>
                                                            </div>
                                                            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">İptal</button><button type="submit" class="btn btn-gold btn-sm">Güncelle</button></div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?></tbody>
                                    </table>
                                </div>
                                <div class="col-md-7">
                                    <h6 class="text-info">Destek Talepleri (Tickets)</h6>
                                    <?php foreach ($hTickets as $tk): ?>
                                    <form method="POST" action="actions.php" class="border border-secondary rounded p-2 mb-2">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_ticket_reply"><input type="hidden" name="ticket_id" value="<?= (int)$tk['id'] ?>">
                                        <div class="d-flex justify-content-between"><b>#<?= (int)$tk['id'] ?> <?= htmlspecialchars($tk['subject'] ?? '') ?></b><span class="badge bg-secondary"><?= htmlspecialchars($tk['status']) ?></span></div>
                                        <small class="text-secondary d-block mb-1"><?= htmlspecialchars($tk['message'] ?? '') ?></small>
                                        <div class="input-group input-group-sm">
                                            <input type="text" name="admin_reply" class="form-control" value="<?= htmlspecialchars($tk['admin_reply'] ?? '') ?>" placeholder="Yanıt yaz...">
                                            <select name="status" class="form-select" style="max-width:110px"><option value="answered" <?= $tk['status']==='answered'?'selected':'' ?>>Yanıtlandı</option><option value="closed" <?= $tk['status']==='closed'?'selected':'' ?>>Kapalı</option><option value="open" <?= $tk['status']==='open'?'selected':'' ?>>Açık</option></select>
                                            <button class="btn btn-outline-success">Gönder</button>
                                        </div>
                                    </form>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                        <?php else:
                            $cReports = [];
                            try { $cReports = query("SELECT * FROM `global_chat_reports` ORDER BY `id` DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
                        ?>
                            <table class="table table-dark table-sm align-middle">
                                <thead><tr><th>ID</th><th>Bildiren</th><th>Hedef</th><th>Sebep</th><th>Durum</th><th>İşlem</th></tr></thead>
                                <tbody>
                                    <?php if (empty($cReports)): ?>
                                        <tr><td colspan="6" class="text-center text-secondary py-3">Sohbet bildirimi bulunmuyor.</td></tr>
                                    <?php else: foreach ($cReports as $cr): ?>
                                    <tr>
                                        <td>#<?= (int)$cr['id'] ?></td>
                                        <td><?= htmlspecialchars($cr['reporter_name'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($cr['target_name'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($cr['reason'] ?? '') ?></td>
                                        <td><span class="badge bg-info text-dark"><?= htmlspecialchars($cr['status'] ?? 'open') ?></span></td>
                                        <td>
                                            <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_chat_report_action"><input type="hidden" name="report_id" value="<?= (int)$cr['id'] ?>"><input type="hidden" name="op" value="resolve"><button class="btn btn-sm btn-outline-success">Çöz</button></form>
                                            <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_chat_report_action"><input type="hidden" name="report_id" value="<?= (int)$cr['id'] ?>"><input type="hidden" name="op" value="dismiss"><button class="btn btn-sm btn-outline-secondary">Reddet</button></form>
                                            <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_chat_report_action"><input type="hidden" name="report_id" value="<?= (int)$cr['id'] ?>"><input type="hidden" name="op" value="delete"><button class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button></form>
                                        </td>
                                    </tr>
                                    <?php endforeach; endif; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>

                    </div>
                </div>

            <!-- TAB: SYSTEM -->
            <?php elseif ($tab === 'system'): ?>
                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-gift me-2"></i>Tüm Oyunculara Toplu Ödül Dağıt</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="give_all_reward">
                                    <div class="row g-2 mb-3">
                                        <div class="col-4"><label class="form-label small">Altın</label><input type="number" name="gold" class="form-control" value="100" min="0"></div>
                                        <div class="col-4"><label class="form-label small">Gümüş</label><input type="number" name="silver" class="form-control" value="500" min="0"></div>
                                        <div class="col-4"><label class="form-label small">Plus (Gün)</label><input type="number" name="plus_days" class="form-control" value="3" min="0"></div>
                                    </div>
                                    <div class="form-check mb-3">
                                        <input type="checkbox" name="exclude_bots" value="1" class="form-check-input" id="exclBots" checked>
                                        <label class="form-check-label" for="exclBots">Botları hariç tut</label>
                                    </div>
                                    <button type="submit" class="btn btn-gold"><i class="fa-solid fa-paper-plane me-1"></i>Toplu Ödülü Gönder</button>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-screwdriver-wrench me-2"></i>Sistem Bakım Araçları</div>
                            <div class="card-body d-grid gap-2">
                                <form method="POST" action="actions.php"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="system_maintenance_op"><input type="hidden" name="op" value="clear_nodejs"><button class="btn btn-outline-warning w-100 text-start"><i class="fa-solid fa-broom me-2"></i>NodeJS Bildirim Kuyruğunu Temizle</button></form>
                                <form method="POST" action="actions.php"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="system_maintenance_op"><input type="hidden" name="op" value="heal_heroes"><button class="btn btn-outline-success w-100 text-start"><i class="fa-solid fa-heart-pulse me-2"></i>Tüm Kahramanları Dirilt &amp; Canları %100 Yap</button></form>
                                <form method="POST" action="actions.php"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="system_maintenance_op"><input type="hidden" name="op" value="finish_builds"><button class="btn btn-outline-info w-100 text-start"><i class="fa-solid fa-hammer me-2"></i>Aktif Tüm İnşaatları Anında Bitir</button></form>
                                <form method="POST" action="actions.php"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="system_maintenance_op"><input type="hidden" name="op" value="flush_robbers"><button class="btn btn-outline-secondary w-100 text-start"><i class="fa-solid fa-skull me-2"></i>Süresi Dolmuş Haydut Kayıtlarını Temizle</button></form>
                                <form method="POST" action="actions.php"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_cleanup_orphans"><button class="btn btn-outline-danger w-100 text-start"><i class="fa-solid fa-eraser me-2"></i>Yetim Kayıtları &amp; Boş Oturumları Temizle</button></form>
                                <form method="POST" action="actions.php"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_backup_sql"><button class="btn btn-gold w-100 text-start"><i class="fa-solid fa-database me-2"></i>Seçili Dünyanın .SQL Yedeğini İndir (<?= htmlspecialchars($prefix) ?>*)</button></form>
                                <form method="POST" action="actions.php" enctype="multipart/form-data" class="border border-secondary rounded p-2 mt-1" onsubmit="return confirm('Seçili SQL dosyası veritabanına yüklensin mi?');">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_restore_sql">
                                    <label class="form-label small fw-bold mb-1"><i class="fa-solid fa-upload me-1"></i>SQL Yedek Geri Yükle (.sql)</label>
                                    <div class="input-group input-group-sm">
                                        <input type="file" name="sql_file" class="form-control" accept=".sql" required>
                                        <button type="submit" class="btn btn-danger">Geri Yükle</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Event Multipliers / Happy Hour -->
                    <div class="col-md-6">
                        <?php
                            require_once __DIR__ . '/updater.php';
                            SancakUpdater::runAutoTick();
                            $updCfg = SancakUpdater::getConfig();
                            $updVer = SancakUpdater::getLocalVersion();
                            $updHist = SancakUpdater::getHistory();
                            $updCheck = $_SESSION['updater_check_result'] ?? ($updCfg['last_check_result'] ?? null);
                            unset($_SESSION['updater_check_result']);
                            $hasUpdate = !empty($updCheck['ok']) && !empty($updCheck['has_update']);
                        ?>
                        <div class="card mb-4">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span><i class="fa-brands fa-github me-2"></i>Sistem Güncelleme (GitHub Auto-Updater)</span>
                                <?php if ($hasUpdate): ?>
                                    <span class="badge bg-warning text-dark">Güncelleme Mevcut</span>
                                <?php else: ?>
                                    <span class="badge bg-success">Sistem Güncel</span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body">
                                <div class="small text-secondary mb-2">
                                    <b>Repo:</b> <code><?= htmlspecialchars($updCfg['repo']) ?></code> (<code><?= htmlspecialchars($updCfg['branch']) ?></code>) &bull;
                                    <b>Yerel Commit:</b> <code><?= !empty($updVer['commit']) ? htmlspecialchars(substr($updVer['commit'], 0, 7)) : 'Bilinmiyor' ?></code><br>
                                    <b>Son Güncelleme:</b> <?= htmlspecialchars($updVer['updated_at'] ?? '-') ?> &bull;
                                    <b>Son Kontrol:</b> <?= !empty($updCfg['last_checked_at']) ? date('d.m.Y H:i', (int)$updCfg['last_checked_at']) : 'Henüz yapılmadı' ?>
                                </div>
                                <?php if ($updCheck && !empty($updCheck['ok'])): ?>
                                    <div class="alert <?= $hasUpdate ? 'alert-warning' : 'alert-success' ?> py-2 px-3 small mb-2">
                                        <?php if ($hasUpdate): ?>
                                            <b>Yeni Güncelleme Mevcut!</b> (<code><?= htmlspecialchars($updCheck['remote_short']) ?></code>)<br>
                                            <?= htmlspecialchars($updCheck['remote_message'] ?? '') ?>
                                        <?php else: ?>
                                            <b>Sistem Güncel</b> — Yeni güncelleme yok. (<code><?= htmlspecialchars($updCheck['remote_short']) ?></code>)
                                        <?php endif; ?>
                                    </div>
                                <?php elseif ($updCheck && empty($updCheck['ok'])): ?>
                                    <div class="alert alert-danger py-2 px-3 small mb-2">
                                        <?= htmlspecialchars($updCheck['error'] ?? 'Kontrol hatası') ?>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-success py-2 px-3 small mb-2">
                                        <b>Sistem Güncel</b> (v<?= htmlspecialchars($updVer['version'] ?? '1.0.0') ?>)
                                    </div>
                                <?php endif; ?>
                                <div class="d-flex gap-2 mb-3 flex-wrap">
                                    <form method="POST" action="actions.php" class="d-inline">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_updater_check">
                                        <button type="submit" class="btn btn-sm btn-secondary"><i class="fa-solid fa-rotate me-1"></i>Güncellemeleri Kontrol Et</button>
                                    </form>
                                    <button type="button" class="btn btn-sm btn-gold" data-bs-toggle="modal" data-bs-target="#updaterConfirmModal" <?= (!$hasUpdate && !empty($updCheck['ok'])) ? 'disabled' : '' ?>>
                                        <i class="fa-solid fa-cloud-arrow-down me-1"></i><?= (!$hasUpdate && !empty($updCheck['ok'])) ? 'Sistem Güncel' : 'Güncellemeyi İndir ve Kur' ?>
                                    </button>
                                </div>
                                <div class="modal fade" id="updaterConfirmModal" tabindex="-1" data-bs-backdrop="static">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content bg-dark">
                                            <form id="updaterApplyForm" method="POST" action="actions.php">
                                                <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_updater_apply">
                                                <div class="modal-header">
                                                    <h5 class="modal-title text-warning"><i class="fa-brands fa-github me-2"></i>Güncellemeyi Onayla</h5>
                                                    <button type="button" class="btn-close" id="updaterCloseX" data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body">
                                                    <div id="updaterConfirmInfo">
                                                        <p class="mb-2 fw-bold">GitHub üzerinden en son sürüm indirilip kurulsun mu?</p>
                                                        <div class="small text-secondary mb-2">
                                                            <b>Repo:</b> <code><?= htmlspecialchars($updCfg['repo']) ?></code> (<code><?= htmlspecialchars($updCfg['branch']) ?></code>)
                                                            <?php if (!empty($updCheck['remote_short'])): ?>
                                                                &bull; <b>Hedef Commit:</b> <code><?= htmlspecialchars($updCheck['remote_short']) ?></code>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="alert alert-success py-2 px-3 small mb-0">
                                                            <i class="fa-solid fa-shield-halved me-1"></i>
                                                            <b>Korunan Dosyalar:</b> <code>config.php</code>, <code>site_settings.json</code>, <code>languages.json</code>, <code>updater_config.json</code> ve yüklenen görseller (<code>lobby/uploads/</code>) korunur.
                                                        </div>
                                                    </div>
                                                    <div id="updaterProgressBox" class="d-none text-center py-2">
                                                        <div id="updaterStatusIcon" class="mb-2"><i class="fa-solid fa-spinner fa-spin fa-2x text-warning"></i></div>
                                                        <h5 id="updaterStatusText" class="fw-bold mb-1">Güncelleme Başlıyor...</h5>
                                                        <div id="updaterSubText" class="small text-secondary mb-3">GitHub ile bağlantı kuruluyor...</div>
                                                        <div class="progress" style="height: 10px;">
                                                            <div id="updaterProgressBar" class="progress-bar progress-bar-striped progress-bar-animated bg-success" style="width: 25%;"></div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" id="updaterCancelBtn" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">İptal</button>
                                                    <button type="submit" id="updaterSubmitBtn" class="btn btn-gold btn-sm"><i class="fa-solid fa-cloud-arrow-down me-1"></i>Evet, İndir ve Kur</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                                <script>
                                (function() {
                                    var form = document.getElementById('updaterApplyForm');
                                    if (!form) return;
                                    form.addEventListener('submit', function(e) {
                                        e.preventDefault();
                                        var infoBox = document.getElementById('updaterConfirmInfo');
                                        var progBox = document.getElementById('updaterProgressBox');
                                        var stIcon = document.getElementById('updaterStatusIcon');
                                        var stText = document.getElementById('updaterStatusText');
                                        var subText = document.getElementById('updaterSubText');
                                        var pBar = document.getElementById('updaterProgressBar');
                                        var btnSub = document.getElementById('updaterSubmitBtn');
                                        var btnCan = document.getElementById('updaterCancelBtn');
                                        var btnX = document.getElementById('updaterCloseX');

                                        infoBox.classList.add('d-none');
                                        progBox.classList.remove('d-none');
                                        btnSub.disabled = true;
                                        btnCan.disabled = true;
                                        if (btnX) btnX.style.display = 'none';

                                        stIcon.innerHTML = '<i class="fa-solid fa-spinner fa-spin fa-2x text-warning"></i>';
                                        stText.textContent = 'Güncelleme Başlıyor...';
                                        subText.textContent = 'GitHub üzerinden paket hazırlanıyor...';
                                        pBar.style.width = '25%';

                                        var stepTimer = setTimeout(function() {
                                            stText.textContent = 'Güncelleme Kuruluyor...';
                                            subText.textContent = 'Dosyalar indiriliyor ve uygulanıyor, lütfen bekleyin...';
                                            pBar.style.width = '68%';
                                        }, 500);

                                        var fd = new FormData(form);
                                        fd.append('ajax', '1');
                                        fetch('actions.php', { method: 'POST', body: fd })
                                            .then(function(r) { return r.json(); })
                                            .then(function(res) {
                                                clearTimeout(stepTimer);
                                                if (res && res.ok) {
                                                    stText.textContent = 'Güncelleme Kuruluyor...';
                                                    pBar.style.width = '90%';
                                                    setTimeout(function() {
                                                        stIcon.innerHTML = '<i class="fa-solid fa-circle-check fa-2x text-success"></i>';
                                                        stText.textContent = 'Güncelleme Bitti — Artık Sisteminiz Güncel';
                                                        stText.className = 'fw-bold mb-1 text-success';
                                                        subText.textContent = res.already_up_to_date
                                                            ? ('Sistem zaten güncel (' + (res.commit || '') + ').')
                                                            : ((res.copied || 0) + ' dosya güncellendi (' + (res.commit || '') + ').');
                                                        pBar.classList.remove('progress-bar-animated', 'progress-bar-striped');
                                                        pBar.style.width = '100%';
                                                        btnCan.disabled = false;
                                                        btnCan.textContent = 'Kapat ve Yenile';
                                                        btnCan.onclick = function() { location.href = 'index.php?sid=<?= (int)$sid ?>&tab=system'; };
                                                    }, 450);
                                                } else {
                                                    stIcon.innerHTML = '<i class="fa-solid fa-circle-xmark fa-2x text-danger"></i>';
                                                    stText.textContent = 'Güncelleme Başarısız';
                                                    stText.className = 'fw-bold mb-1 text-danger';
                                                    subText.textContent = (res && res.error) ? res.error : 'Bilinmeyen bir hata oluştu.';
                                                    pBar.className = 'progress-bar bg-danger';
                                                    pBar.style.width = '100%';
                                                    btnCan.disabled = false;
                                                    btnSub.disabled = false;
                                                    if (btnX) btnX.style.display = '';
                                                }
                                            }).catch(function(err) {
                                                clearTimeout(stepTimer);
                                                stIcon.innerHTML = '<i class="fa-solid fa-circle-xmark fa-2x text-danger"></i>';
                                                stText.textContent = 'Bağlantı Hatası';
                                                subText.textContent = String(err || 'Sunucuya ulaşılamadı.');
                                                btnCan.disabled = false;
                                                btnSub.disabled = false;
                                                if (btnX) btnX.style.display = '';
                                            });
                                    });
                                })();
                                </script>
                                <form method="POST" action="actions.php" class="border border-secondary rounded p-2 mb-3">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_updater_save">
                                    <div class="row g-2">
                                        <div class="col-7">
                                            <label class="form-label small fw-bold mb-0">GitHub Repo (kullanıcı/repo)</label>
                                            <input type="text" name="updater_repo" class="form-control form-control-sm" value="<?= htmlspecialchars($updCfg['repo']) ?>" required>
                                        </div>
                                        <div class="col-5">
                                            <label class="form-label small fw-bold mb-0">Dal (Branch)</label>
                                            <input type="text" name="updater_branch" class="form-control form-control-sm" value="<?= htmlspecialchars($updCfg['branch']) ?>" required>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label small fw-bold mb-0">Kontrol Modu</label>
                                            <select name="check_mode" class="form-select form-select-sm">
                                                <option value="manual" <?= ($updCfg['check_mode'] ?? 'manual') === 'manual' ? 'selected' : '' ?>>Manuel Kontrol</option>
                                                <option value="auto" <?= ($updCfg['check_mode'] ?? '') === 'auto' ? 'selected' : '' ?>>Otomatik Kontrol</option>
                                            </select>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label small fw-bold mb-0">Yükleme Modu</label>
                                            <select name="install_mode" class="form-select form-select-sm">
                                                <option value="manual" <?= ($updCfg['install_mode'] ?? 'manual') === 'manual' ? 'selected' : '' ?>>Manuel Yükle</option>
                                                <option value="auto" <?= ($updCfg['install_mode'] ?? '') === 'auto' ? 'selected' : '' ?>>Otomatik Yükle</option>
                                            </select>
                                        </div>
                                        <div class="col-4">
                                            <label class="form-label small fw-bold mb-0">Kontrol Aralığı</label>
                                            <select name="check_interval" class="form-select form-select-sm">
                                                <option value="900" <?= (int)($updCfg['check_interval'] ?? 1800) === 900 ? 'selected' : '' ?>>15 Dakika</option>
                                                <option value="1800" <?= (int)($updCfg['check_interval'] ?? 1800) === 1800 ? 'selected' : '' ?>>30 Dakika</option>
                                                <option value="3600" <?= (int)($updCfg['check_interval'] ?? 1800) === 3600 ? 'selected' : '' ?>>1 Saat</option>
                                                <option value="21600" <?= (int)($updCfg['check_interval'] ?? 1800) === 21600 ? 'selected' : '' ?>>6 Saat</option>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label small fw-bold mb-0">GitHub Token (Gizli Repo için PAT - isteğe bağlı)</label>
                                            <input type="password" name="updater_token" class="form-control form-control-sm" placeholder="<?= !empty($updCfg['token']) ? '•••••••• (Kayıtlı - değiştirmek için yeni token girin)' : 'ghp_...' ?>">
                                        </div>
                                        <div class="col-12 text-end">
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Ayarları Kaydet</button>
                                        </div>
                                    </div>
                                </form>
                                <div class="small fw-bold mb-1"><i class="fa-solid fa-clock-rotate-left me-1"></i>Güncelleme Geçmişi (<?= count($updHist) ?>)</div>
                                <div style="max-height:150px;overflow-y:auto;">
                                    <?php if (empty($updHist)): ?>
                                        <div class="small text-secondary">Henüz panel üzerinden güncelleme kaydı yok.</div>
                                    <?php else: ?>
                                        <table class="table table-sm mb-0" style="font-size:11.5px;">
                                            <thead><tr><th>Commit</th><th>Not</th><th>Dosya</th><th>Tarih</th></tr></thead>
                                            <tbody>
                                                <?php foreach (array_slice($updHist, 0, 10) as $uh): ?>
                                                <tr>
                                                    <td><code><?= htmlspecialchars($uh['short'] ?? '') ?></code></td>
                                                    <td><?= htmlspecialchars($uh['message'] ?? '') ?></td>
                                                    <td><?= (int)($uh['copied'] ?? 0) ?></td>
                                                    <td><?= htmlspecialchars($uh['applied_at'] ?? '') ?></td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-bolt me-2"></i>Etkinlik &amp; Hız Çarpanları (Happy Hour)</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" class="row g-2">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_save_event_multipliers">
                                    <div class="col-6"><label class="form-label small fw-bold">Dünya Hızı (x)</label><input type="number" name="speed_world" class="form-control form-control-sm" value="<?= (int)$s['speed_world'] ?>" min="1"></div>
                                    <div class="col-6"><label class="form-label small fw-bold">Asker Hızı (x)</label><input type="number" name="speed_unit" class="form-control form-control-sm" value="<?= (int)$s['speed_unit'] ?>" min="1"></div>
                                    <div class="col-4"><label class="form-label small fw-bold">Kahraman Kaynak (x)</label><input type="number" name="multiple_hero_resource" class="form-control form-control-sm" value="<?= (int)($s['multiple_hero_resource'] ?? 1) ?>" min="1"></div>
                                    <div class="col-4"><label class="form-label small fw-bold">Kahraman Güç (x)</label><input type="number" name="multiple_hero_power" class="form-control form-control-sm" value="<?= (int)($s['multiple_hero_power'] ?? 1) ?>" min="1"></div>
                                    <div class="col-4"><label class="form-label small fw-bold">Kahraman Hız (x)</label><input type="number" name="multiple_hero_speed" class="form-control form-control-sm" value="<?= (int)($s['multiple_hero_speed'] ?? 1) ?>" min="1"></div>
                                    <div class="col-12 mt-2"><button type="submit" class="btn btn-success btn-sm"><i class="fa-solid fa-check me-1"></i>Çarpanları Uygula</button></div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- Live Service Health Check -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-heart-pulse me-2"></i>Canlı Servis Durumu (Health Check)</div>
                            <div class="card-body p-0">
                                <?php
                                $checkPort = function($port) {
                                    $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.4);
                                    if ($fp) { fclose($fp); return true; }
                                    return false;
                                };
                                $svcList = [
                                    ['name' => 'MySQL Veritabanı (3306)', 'ok' => $checkPort(3306)],
                                    ['name' => 'Apache Web Sunucusu (80)', 'ok' => $checkPort(80)],
                                    ['name' => 'NodeJS Oyun Chat & Push (8081)', 'ok' => $checkPort(8081)],
                                    ['name' => 'NodeJS Lobi Chat (8082)', 'ok' => $checkPort(8082)],
                                ];
                                ?>
                                <table class="table table-hover mb-0 align-middle">
                                    <tbody>
                                        <?php foreach ($svcList as $sv): ?>
                                        <tr>
                                            <td><b><?= htmlspecialchars($sv['name']) ?></b></td>
                                            <td class="text-end"><?= $sv['ok'] ? '<span class="badge bg-success">Çalışıyor</span>' : '<span class="badge bg-danger">Kapalı</span>' ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- TAB: VILLAGES & OASES -->
            <?php elseif ($tab === 'villages'):
                $allPlayersForV = query("SELECT `uid`, `username` FROM `{$prefix}user` WHERE `uid`>10 ORDER BY `uid` ASC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
                $oasesList = query("SELECT o.*, u.username AS owner_name FROM `{$prefix}oasis` o LEFT JOIN `{$prefix}user` u ON o.owner=u.uid ORDER BY (o.owner > 0) DESC, o.id ASC LIMIT 80")->fetchAll(PDO::FETCH_ASSOC);
            ?>
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-city me-2"></i>Köy Devretme &amp; Silme</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" class="mb-4 border-bottom border-secondary pb-3">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_transfer_village">
                                    <h6 class="fw-bold mb-2">Köy Sahibini Değiştir</h6>
                                    <div class="mb-2">
                                        <label class="form-label small">Köy Seçin</label>
                                        <select name="wid" class="form-select form-select-sm">
                                            <?php foreach ($villagesList as $vl): ?>
                                                <option value="<?= (int)$vl['wid'] ?>" <?= (int)$vl['wid'] === (int)$selectedWid ? 'selected' : '' ?>>#<?= (int)$vl['wid'] ?> - <?= htmlspecialchars($vl['vname']) ?> (<?= htmlspecialchars($vl['username'] ?? 'NPC') ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small">Yeni Sahip (Oyuncu)</label>
                                        <select name="new_owner_uid" class="form-select form-select-sm">
                                            <?php foreach ($allPlayersForV as $ap): ?>
                                                <option value="<?= (int)$ap['uid'] ?>">#<?= (int)$ap['uid'] ?> - <?= htmlspecialchars($ap['username']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <button type="submit" class="btn btn-gold btn-sm"><i class="fa-solid fa-right-left me-1"></i>Köyü Devret</button>
                                </form>
                                <form method="POST" action="actions.php" onsubmit="return confirm('Bu köy kalıcı olarak silinsin mi?');">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_delete_village">
                                    <h6 class="fw-bold text-danger mb-2">Ek Köyü Sil</h6>
                                    <div class="input-group input-group-sm">
                                        <select name="wid" class="form-select">
                                            <?php foreach ($villagesList as $vl): ?>
                                                <option value="<?= (int)$vl['wid'] ?>">#<?= (int)$vl['wid'] ?> - <?= htmlspecialchars($vl['vname']) ?> (<?= htmlspecialchars($vl['username'] ?? 'NPC') ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" class="btn btn-danger">Köyü Sil</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-tree me-2"></i>Vaha Yönetimi (İlk 80)</div>
                            <div class="card-body p-0" style="max-height:420px;overflow-y:auto;">
                                <table class="table table-sm table-hover mb-0 align-middle">
                                    <thead class="table-dark"><tr><th>WID</th><th>Tür</th><th>Sahip</th><th>Sadakat</th><th>İşlem</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($oasesList as $oa): ?>
                                        <tr>
                                            <td><code><?= (int)$oa['wid'] ?></code></td>
                                            <td>Tip <?= (int)$oa['type'] ?></td>
                                            <td><?= (int)$oa['owner'] > 0 ? htmlspecialchars($oa['owner_name'] ?: ('UID:' . $oa['owner'])) : '<span class="badge bg-secondary">Serbest</span>' ?></td>
                                            <td><?= (int)$oa['loyalty'] ?>%</td>
                                            <td>
                                                <?php if ((int)$oa['owner'] > 0): ?>
                                                <form method="POST" action="actions.php" class="d-inline">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_reset_oasis"><input type="hidden" name="oasis_wid" value="<?= (int)$oa['wid'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning py-0 px-2">Serbest Bırak</button>
                                                </form>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- TAB: HERO & ITEMS -->
            <?php elseif ($tab === 'hero_items'):
                $heroUid = isset($_GET['hero_uid']) ? (int)$_GET['hero_uid'] : 0;
                $heroPlayers = query("SELECT u.uid, u.username, h.level, h.point, h.health, h.dead, h.power, h.atkBonus, h.defBonus, h.resBonus, h.advPoint FROM `{$prefix}user` u INNER JOIN `{$prefix}hero` h ON u.uid=h.owner WHERE u.uid>10 ORDER BY u.uid ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
                if ($heroUid === 0 && !empty($heroPlayers)) $heroUid = (int)$heroPlayers[0]['uid'];
                $selHero = null;
                foreach ($heroPlayers as $hp) { if ((int)$hp['uid'] === $heroUid) { $selHero = $hp; break; } }
            ?>
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-user-astronaut me-2"></i>Kahraman Düzenleyici</div>
                            <div class="card-body">
                                <div class="mb-3">
                                    <label class="form-label small fw-bold">Oyuncu Seçin</label>
                                    <select class="form-select form-select-sm" onchange="location.href='index.php?sid=<?= $sid ?>&tab=hero_items&hero_uid=' + this.value;">
                                        <?php foreach ($heroPlayers as $hp): ?>
                                            <option value="<?= (int)$hp['uid'] ?>" <?= (int)$hp['uid'] === $heroUid ? 'selected' : '' ?>>#<?= (int)$hp['uid'] ?> - <?= htmlspecialchars($hp['username']) ?> (Lvl <?= (int)$hp['level'] ?>)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <?php if ($selHero): ?>
                                <form method="POST" action="actions.php" class="row g-2">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_edit_hero"><input type="hidden" name="uid" value="<?= $heroUid ?>">
                                    <div class="col-4"><label class="form-label small">Seviye</label><input type="number" name="level" class="form-control form-control-sm" value="<?= (int)$selHero['level'] ?>" min="0"></div>
                                    <div class="col-4"><label class="form-label small">Serbest Puan</label><input type="number" name="point" class="form-control form-control-sm" value="<?= (int)$selHero['point'] ?>" min="0"></div>
                                    <div class="col-4"><label class="form-label small">Can (%)</label><input type="number" name="health" class="form-control form-control-sm" value="<?= round((float)$selHero['health']) ?>" min="0" max="100"></div>
                                    <div class="col-3"><label class="form-label small">Savaş Gücü</label><input type="number" name="power" class="form-control form-control-sm" value="<?= (int)$selHero['power'] ?>" min="0"></div>
                                    <div class="col-3"><label class="form-label small">Saldırı B.</label><input type="number" name="atkBonus" class="form-control form-control-sm" value="<?= (int)$selHero['atkBonus'] ?>" min="0"></div>
                                    <div class="col-3"><label class="form-label small">Savunma B.</label><input type="number" name="defBonus" class="form-control form-control-sm" value="<?= (int)$selHero['defBonus'] ?>" min="0"></div>
                                    <div class="col-3"><label class="form-label small">Kaynak B.</label><input type="number" name="resBonus" class="form-control form-control-sm" value="<?= (int)$selHero['resBonus'] ?>" min="0"></div>
                                    <div class="col-6"><label class="form-label small">Macera Puanı</label><input type="number" name="advPoint" class="form-control form-control-sm" value="<?= (int)$selHero['advPoint'] ?>" min="0"></div>
                                    <div class="col-6 d-flex align-items-end"><div class="form-check"><input type="checkbox" name="dead" class="form-check-input" id="hDead" <?= !empty($selHero['dead']) ? 'checked' : '' ?>><label class="form-check-label text-danger" for="hDead">Kahraman Ölü</label></div></div>
                                    <div class="col-12 mt-2"><button type="submit" class="btn btn-gold btn-sm"><i class="fa-solid fa-save me-1"></i>Kahramanı Kaydet</button></div>
                                </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="card mb-4">
                            <div class="card-header"><i class="fa-solid fa-suitcase me-2"></i>Kahraman Çantasına Eşya Gönder</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" class="row g-2 align-items-end">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_give_hero_item"><input type="hidden" name="uid" value="<?= $heroUid ?>">
                                    <div class="col-7">
                                        <label class="form-label small">Eşya</label>
                                        <select name="item_type" class="form-select form-select-sm">
                                            <option value="112">Merhem (112)</option>
                                            <option value="113">Parşömen (113)</option>
                                            <option value="114">Su Kovası (114)</option>
                                            <option value="115">Bilgelik Kitabı (115)</option>
                                            <option value="116">Sanat Eseri (116)</option>
                                            <option value="117">Küçük Sargı (117)</option>
                                            <option value="118">Büyük Sargı (118)</option>
                                            <option value="119">Kafes (119)</option>
                                            <option value="138">Anında Tamamla (138)</option>
                                            <option value="139">NPC Tüccar (139)</option>
                                            <option value="162">Havai Fişek (162)</option>
                                            <option value="163">Kil Şampiyon Tableti (163)</option>
                                            <option value="164">Ahşap Şampiyon Tableti (164)</option>
                                            <option value="165">Bronz Şampiyon Tableti (165)</option>
                                            <option value="4">Miğfer #4</option>
                                            <option value="16">Silah #16</option>
                                            <option value="82">Zırh #82</option>
                                        </select>
                                    </div>
                                    <div class="col-2"><label class="form-label small">Adet</label><input type="number" name="amount" class="form-control form-control-sm" value="10" min="1"></div>
                                    <div class="col-3"><button type="submit" class="btn btn-success btn-sm w-100">Gönder</button></div>
                                </form>
                            </div>
                        </div>
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-compass me-2"></i>Macera &amp; Kart Hakkı Dağıt</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" class="row g-2 align-items-end">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_give_adventures">
                                    <div class="col-4"><label class="form-label small">Hedef (0 = Tümü)</label><input type="number" name="uid" class="form-control form-control-sm" value="<?= $heroUid ?>" min="0"></div>
                                    <div class="col-3"><label class="form-label small">+Macera</label><input type="number" name="adv_points" class="form-control form-control-sm" value="5" min="0"></div>
                                    <div class="col-3"><label class="form-label small">+Kart</label><input type="number" name="card_rolls" class="form-control form-control-sm" value="3" min="0"></div>
                                    <div class="col-2"><button type="submit" class="btn btn-gold btn-sm w-100">Ver</button></div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <?php if ($heroUid > 0):
                    $champNamesAdmin = [
                        0 => 'Sezar (Caesar)', 1 => 'Kleopatra (Cleopatra)', 2 => 'Hadrianus (Hadrian)',
                        3 => 'Edithe', 4 => 'Incitatus', 5 => 'Arleno',
                        6 => 'Agrippa', 7 => 'Cornelia', 8 => 'Nero',
                        9 => 'Peccia', 10 => 'Agrippina', 11 => 'Mucit Üçüzler (Tinkerer Triplets)'
                    ];
                    $champRowsAdmin = [];
                    try {
                        $cRes = query("SELECT * FROM `{$prefix}champion` WHERE `uid`=?", [$heroUid])->fetchAll(PDO::FETCH_ASSOC);
                        foreach ($cRes as $cr) $champRowsAdmin[(int)$cr['type']] = $cr;
                    } catch (Throwable $e) {}
                    $pVillagesAdmin = query("SELECT `wid`, `vname` FROM `{$prefix}village` WHERE `owner`=? ORDER BY `capitel` DESC, `wid` ASC", [$heroUid])->fetchAll(PDO::FETCH_ASSOC);
                    $dailyRowsAdmin = [];
                    try {
                        $dPer = (int)(floor(time() / 43200) * 43200);
                        $dailyRowsAdmin = query("SELECT * FROM `{$prefix}daily_quest` WHERE `uid`=? AND `periodStart`=? ORDER BY `slot` ASC", [$heroUid, $dPer])->fetchAll(PDO::FETCH_ASSOC);
                    } catch (Throwable $e) {}
                ?>
                <div class="row g-4 mt-1">
                    <div class="col-lg-7">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-crown me-2"></i>Şampiyon Galerisi Yönetimi</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" class="row g-2 align-items-end mb-3">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_manage_champion"><input type="hidden" name="uid" value="<?= $heroUid ?>">
                                    <div class="col-md-5">
                                        <label class="form-label small fw-bold">Şampiyon Seç</label>
                                        <select name="champ_type" class="form-select form-select-sm">
                                            <?php foreach ($champNamesAdmin as $ctId => $ctName):
                                                $curLvl = isset($champRowsAdmin[$ctId]) ? (int)$champRowsAdmin[$ctId]['level'] : 0;
                                            ?>
                                                <option value="<?= $ctId ?>">#<?= $ctId ?> <?= htmlspecialchars($ctName) ?> (Seviye <?= $curLvl ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label small fw-bold">Seviye</label>
                                        <select name="champ_level" class="form-select form-select-sm">
                                            <option value="0">0</option><option value="1" selected>1</option><option value="2">2</option><option value="3">3</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small fw-bold">Köy Ata</label>
                                        <select name="champ_wid" class="form-select form-select-sm">
                                            <option value="0">Atanmamış</option>
                                            <?php foreach ($pVillagesAdmin as $pv): ?>
                                                <option value="<?= (int)$pv['wid'] ?>"><?= htmlspecialchars($pv['vname']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-2"><button type="submit" class="btn btn-gold btn-sm w-100">Güncelle</button></div>
                                </form>
                                <div class="d-flex flex-wrap gap-2">
                                    <?php foreach ($champNamesAdmin as $ctId => $ctName):
                                        $cr = $champRowsAdmin[$ctId] ?? null;
                                        $clvl = $cr ? (int)$cr['level'] : 0;
                                        $cwid = $cr ? (int)$cr['villageId'] : 0;
                                    ?>
                                        <span class="badge <?= $clvl > 0 ? 'bg-warning text-dark' : 'bg-secondary' ?> p-2">
                                            <?= htmlspecialchars($ctName) ?>: L<?= $clvl ?><?= $cwid > 0 ? " (WID {$cwid})" : '' ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span><i class="fa-solid fa-list-check me-2"></i>Günlük Görevler Yönetimi</span>
                                <div class="d-flex gap-1">
                                    <form method="POST" action="actions.php" class="d-inline">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_daily_quest_op"><input type="hidden" name="uid" value="<?= $heroUid ?>"><input type="hidden" name="op" value="complete_all">
                                        <button type="submit" class="btn btn-xs btn-success btn-sm">Tümünü Tamamla</button>
                                    </form>
                                    <form method="POST" action="actions.php" class="d-inline">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_daily_quest_op"><input type="hidden" name="uid" value="<?= $heroUid ?>"><input type="hidden" name="op" value="reset">
                                        <button type="submit" class="btn btn-xs btn-outline-warning btn-sm">Sıfırla</button>
                                    </form>
                                </div>
                            </div>
                            <div class="card-body">
                                <?php if (empty($dailyRowsAdmin)): ?>
                                    <div class="text-secondary small">Aktif 12 saatlik dönem için henüz günlük görev oluşturulmamış.</div>
                                <?php else: foreach ($dailyRowsAdmin as $dr): ?>
                                    <div class="d-flex justify-content-between align-items-center border-bottom border-secondary py-1">
                                        <span class="small fw-bold">Slot #<?= (int)$dr['slot'] + 1 ?> (Quest <?= (int)$dr['questId'] ?>)</span>
                                        <span class="badge <?= (int)$dr['status'] >= 4 ? 'bg-success' : 'bg-info text-dark' ?>">
                                            <?= (int)$dr['progress'] ?> / <?= (int)$dr['finalStep'] ?> (S:<?= (int)$dr['status'] ?>)
                                        </span>
                                    </div>
                                <?php endforeach; endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

            <!-- TAB: SECURITY, REPORTS & LOGS -->
            <?php elseif ($tab === 'security'):
                $multiIps = query("SELECT `ip`, COUNT(DISTINCT `email`) AS `email_cnt`, GROUP_CONCAT(DISTINCT `email` SEPARATOR ', ') AS `emails` FROM `global_msid` GROUP BY `ip` HAVING `email_cnt` > 1 ORDER BY `email_cnt` DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
                $recentReports = query("SELECT r.`id`, r.`type`, r.`owner`, r.`time`, u.`username` FROM `{$prefix}report_head` r LEFT JOIN `{$prefix}user` u ON r.`owner`=u.`uid` ORDER BY r.`id` DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
                $adminLogs = [];
                try { $adminLogs = query("SELECT * FROM `global_admin_logs` ORDER BY `id` DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
            ?>
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-user-secret me-2"></i>Çoklu Hesap (Multi-Account) IP Tespiti</div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-hover mb-0 align-middle">
                                    <thead class="table-dark"><tr><th>IP Adresi</th><th>Hesap Sayısı</th><th>E-postalar</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($multiIps)): ?>
                                            <tr><td colspan="3" class="text-center text-secondary py-3">Aynı IP'den çoklu hesap tespit edilmedi.</td></tr>
                                        <?php else: foreach ($multiIps as $mi): ?>
                                            <tr><td><code><?= htmlspecialchars($mi['ip']) ?></code></td><td><span class="badge bg-danger"><?= (int)$mi['email_cnt'] ?></span></td><td><small><?= htmlspecialchars($mi['emails']) ?></small></td></tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-scroll me-2"></i>Son Savaş &amp; Keşif Raporları</div>
                            <div class="card-body p-0" style="max-height:300px;overflow-y:auto;">
                                <table class="table table-sm table-hover mb-0 align-middle">
                                    <thead class="table-dark"><tr><th>ID</th><th>Oyuncu</th><th>Tür</th><th>Tarih</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($recentReports)): ?>
                                            <tr><td colspan="4" class="text-center text-secondary py-3">Rapor bulunmuyor.</td></tr>
                                        <?php else: foreach ($recentReports as $rp): ?>
                                            <tr><td>#<?= (int)$rp['id'] ?></td><td><?= htmlspecialchars($rp['username'] ?: ('UID:' . $rp['owner'])) ?></td><td>Tip <?= (int)$rp['type'] ?></td><td><small><?= is_numeric($rp['time']) ? date('d.m.Y H:i', (int)$rp['time']) : '-' ?></small></td></tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-clipboard-list me-2"></i>Admin İşlem Geçmişi (Audit Log)</div>
                            <div class="card-body p-0" style="max-height:300px;overflow-y:auto;">
                                <table class="table table-sm table-hover mb-0 align-middle">
                                    <thead class="table-dark"><tr><th>ID</th><th>Sunucu</th><th>İşlem</th><th>Detay</th><th>Tarih</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($adminLogs)): ?>
                                            <tr><td colspan="5" class="text-center text-secondary py-3">Henüz admin işlem kaydı yok.</td></tr>
                                        <?php else: foreach ($adminLogs as $al): ?>
                                            <tr><td>#<?= (int)$al['id'] ?></td><td>#<?= (int)$al['sid'] ?></td><td><code><?= htmlspecialchars($al['action']) ?></code></td><td><?= htmlspecialchars($al['details'] ?? '') ?></td><td><small><?= date('d.m.Y H:i:s', (int)$al['created_at']) ?></small></td></tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- TAB: ECONOMY (MARKET, TOP 10 & SHOP LOGS) -->
            <?php elseif ($tab === 'economy'):
                $marketOffers = query("SELECT m.*, v.vname, u.username FROM `{$prefix}market` m LEFT JOIN `{$prefix}village` v ON m.wid=v.wid LEFT JOIN `{$prefix}user` u ON v.owner=u.uid ORDER BY m.id DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
                $topPopPlayers = query("SELECT u.`uid`, u.`username`, COALESCE(SUM(v.`pop`), 0) AS `total_pop`, u.`attp`, u.`defp` FROM `{$prefix}user` u LEFT JOIN `{$prefix}village` v ON u.`uid`=v.`owner` WHERE u.`uid`>10 GROUP BY u.`uid` ORDER BY `total_pop` DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
                $resNames = [1=>'Odun', 2=>'Tuğla', 3=>'Demir', 4=>'Tahıl'];
                $resImgBase = 'http://cdn.localtest.me/0.120.30/layout/images/building/full/general/g';
            ?>
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header d-flex align-items-center gap-2">
                                <img src="<?= $resImgBase ?>17.png" alt="" style="width:24px;height:24px;object-fit:contain;background:#fff;border:1px solid #b8b2a9;border-radius:3px;padding:1px;">
                                <span>Aktif Pazar Teklifleri (<?= count($marketOffers) ?>)</span>
                            </div>
                            <div class="card-body p-0" style="max-height:380px;overflow-y:auto;">
                                <table class="table table-sm table-hover mb-0 align-middle">
                                    <thead class="table-dark"><tr><th>ID</th><th>Oyuncu / Köy</th><th>Teklif</th><th>İstenen</th><th>İptal</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($marketOffers)): ?>
                                            <tr><td colspan="5" class="text-center text-secondary py-3">Aktif pazar teklifi yok.</td></tr>
                                        <?php else: foreach ($marketOffers as $mo):
                                            $gt = (int)($mo['gtype'] ?? 0);
                                            $wt = (int)($mo['wtype'] ?? 0);
                                        ?>
                                            <tr>
                                                <td>#<?= (int)$mo['id'] ?></td>
                                                <td><?= htmlspecialchars($mo['username'] ?? 'NPC') ?> <small class="text-secondary">(<?= htmlspecialchars($mo['vname'] ?? '') ?>)</small></td>
                                                <td>
                                                    <div class="d-flex align-items-center gap-1">
                                                        <?php if ($gt >= 1 && $gt <= 4): ?>
                                                            <img src="<?= $resImgBase . $gt ?>.png" alt="" style="width:20px;height:20px;object-fit:contain;">
                                                        <?php endif; ?>
                                                        <span><?= (int)$mo['gamt'] ?> <?= $resNames[$gt] ?? $gt ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <div class="d-flex align-items-center gap-1">
                                                        <?php if ($wt >= 1 && $wt <= 4): ?>
                                                            <img src="<?= $resImgBase . $wt ?>.png" alt="" style="width:20px;height:20px;object-fit:contain;">
                                                        <?php endif; ?>
                                                        <span><?= (int)$mo['wamt'] ?> <?= $resNames[$wt] ?? $wt ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <form method="POST" action="actions.php">
                                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_cancel_market_offer"><input type="hidden" name="offer_id" value="<?= (int)$mo['id'] ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2"><i class="fa-solid fa-xmark"></i></button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span><i class="fa-solid fa-trophy me-2"></i>Top 10 &amp; Ödül Dağıtımı</span>
                                <form method="POST" action="actions.php" class="d-flex gap-1 align-items-center">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_award_top10_medals">
                                    <input type="number" name="bonus_gold" class="form-control form-control-sm" style="width:70px" value="50" min="1">
                                    <button type="submit" class="btn btn-sm btn-gold">Top 10'a Altın Ver</button>
                                </form>
                            </div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-hover mb-0 align-middle">
                                    <thead class="table-dark"><tr><th>#</th><th>Oyuncu</th><th>Nüfus</th><th>Saldırı</th><th>Savunma</th></tr></thead>
                                    <tbody>
                                        <?php $rk=1; foreach ($topPopPlayers as $tp): ?>
                                        <tr>
                                            <td><b><?= $rk++ ?></b></td>
                                            <td><?= htmlspecialchars($tp['username']) ?></td>
                                            <td class="text-warning fw-bold"><?= (int)$tp['total_pop'] ?></td>
                                            <td><?= (int)$tp['attp'] ?></td>
                                            <td><?= (int)$tp['defp'] ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- TAB: MAP TOOLS & PEACE SCHEDULE -->
            <?php elseif ($tab === 'map_tools'):
                $mx = isset($_GET['mx']) ? (int)$_GET['mx'] : 0;
                $my = isset($_GET['my']) ? (int)$_GET['my'] : 0;
                $inspectWid = ($mx + 16384) + 32768 * ($my + 16384);
                $tileRow = query("SELECT * FROM `{$prefix}world` WHERE `id`=?", [$inspectWid])->fetch(PDO::FETCH_ASSOC);
                $tileVillage = query("SELECT v.wid, v.vname, u.username FROM `{$prefix}village` v LEFT JOIN `{$prefix}user` u ON v.owner=u.uid WHERE v.wid=?", [$inspectWid])->fetch(PDO::FETCH_ASSOC);
                $tileOasis = query("SELECT * FROM `{$prefix}oasis` WHERE `wid`=?", [$inspectWid])->fetch(PDO::FETCH_ASSOC);
                $mSettings = file_exists(__DIR__ . '/../site_settings.json') ? (json_decode(file_get_contents(__DIR__ . '/../site_settings.json'), true) ?: []) : [];
                $peaceCfg = $mSettings['peace_schedule'][$sid] ?? ['start_str' => '', 'end_str' => ''];
            ?>
                <div class="row g-4">
                    <div class="col-lg-7">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-map-location-dot me-2"></i>Harita Kare İnceleyici &amp; Düzenleyici</div>
                            <div class="card-body">
                                <form method="GET" class="row g-2 mb-3 align-items-end">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="tab" value="map_tools">
                                    <div class="col-4"><label class="form-label small fw-bold">X Koordinatı</label><input type="number" name="mx" class="form-control form-control-sm" value="<?= $mx ?>"></div>
                                    <div class="col-4"><label class="form-label small fw-bold">Y Koordinatı</label><input type="number" name="my" class="form-control form-control-sm" value="<?= $my ?>"></div>
                                    <div class="col-4"><button type="submit" class="btn btn-sm btn-gold w-100">Kareyi İncele</button></div>
                                </form>
                                <?php if ($tileRow): ?>
                                    <div class="alert alert-info py-2 small">
                                        <b>WID:</b> <?= (int)$tileRow['id'] ?> |
                                        <b>Köy:</b> <?= $tileVillage ? htmlspecialchars($tileVillage['vname'] . ' (' . ($tileVillage['username'] ?? 'NPC') . ')') : 'Yok' ?> |
                                        <b>Vaha:</b> <?= $tileOasis ? ('Tip ' . (int)$tileOasis['type']) : 'Yok' ?>
                                    </div>
                                    <form method="POST" action="actions.php" class="row g-2">
                                        <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_edit_world_tile">
                                        <input type="hidden" name="x" value="<?= $mx ?>"><input type="hidden" name="y" value="<?= $my ?>">
                                        <div class="col-4"><label class="form-label small">Fieldtype</label><input type="text" name="fieldtype" class="form-control form-control-sm" value="<?= htmlspecialchars($tileRow['fieldtype']) ?>"></div>
                                        <div class="col-4"><label class="form-label small">Oasistype</label><input type="text" name="oasistype" class="form-control form-control-sm" value="<?= htmlspecialchars($tileRow['oasistype']) ?>"></div>
                                        <div class="col-4"><label class="form-label small">Bonus</label><input type="number" name="bonus" class="form-control form-control-sm" value="<?= (int)$tileRow['bonus'] ?>"></div>
                                        <div class="col-12 mt-2"><button type="submit" class="btn btn-sm btn-success">Harita Karesini Kaydet</button></div>
                                    </form>
                                <?php else: ?>
                                    <div class="text-secondary small">Bu koordinatta harita verisi bulunamadı.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-5">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-dove me-2"></i>Otomatik Barış Modu (Ateşkes) Takvimi</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_save_peace_schedule">
                                    <div class="mb-2"><label class="form-label small fw-bold">Başlangıç Tarih/Saat</label><input type="datetime-local" name="peace_start" class="form-control form-control-sm" value="<?= htmlspecialchars($peaceCfg['start_str'] ?? '') ?>"></div>
                                    <div class="mb-2"><label class="form-label small fw-bold">Bitiş Tarih/Saat</label><input type="datetime-local" name="peace_end" class="form-control form-control-sm" value="<?= htmlspecialchars($peaceCfg['end_str'] ?? '') ?>"></div>
                                    <div class="form-check mb-3"><input type="checkbox" name="apply_now" class="form-check-input" id="peaceNow"><label class="form-check-label" for="peaceNow">Barış modunu hemen aktif et</label></div>
                                    <button type="submit" class="btn btn-sm btn-gold w-100">Barış Takvimini Kaydet</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- TAB: ANALYTICS & ANOMALY RADAR -->
            <?php elseif ($tab === 'analytics'):
                $ecoRow = query("SELECT COALESCE(SUM(CAST(`gold` AS UNSIGNED)),0) AS tot_gold, COALESCE(SUM(`silver`),0) AS tot_silver, COUNT(*) AS tot_users FROM `{$prefix}user` WHERE `uid`>10")->fetch(PDO::FETCH_ASSOC);
                $totPopAll = (int)query("SELECT COALESCE(SUM(`pop`),0) FROM `{$prefix}village`")->fetchColumn();
                $tribeCounts = query("SELECT `tribe`, COUNT(*) AS c FROM `{$prefix}user` WHERE `uid`>10 GROUP BY `tribe`")->fetchAll(PDO::FETCH_KEY_PAIR);
                $anomalyUsers = query("SELECT u.`uid`, u.`username`, CAST(u.`gold` AS UNSIGNED) AS `g`, u.`silver`, COALESCE(SUM(v.`pop`),0) AS `pop`, COUNT(v.`wid`) AS `vcnt` FROM `{$prefix}user` u LEFT JOIN `{$prefix}village` v ON u.`uid`=v.`owner` WHERE u.`uid`>10 GROUP BY u.`uid` HAVING `g`>=10000 OR `silver`>=50000 OR `pop`>=5000 ORDER BY `g` DESC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
                $shopLogs = [];
                try { $shopLogs = query("SELECT l.*, u.username FROM `{$prefix}shop_log` l LEFT JOIN `{$prefix}user` u ON l.uid=u.uid ORDER BY l.id DESC LIMIT 25")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
            ?>
                <div class="row g-4 mb-4">
                    <div class="col-md-3"><div class="stat-card" style="background:linear-gradient(135deg,#854d0e,#523b26);"><div><div class="small fw-bold">Toplam Altın</div><h3 class="mb-0 fw-bold"><?= number_format((int)$ecoRow['tot_gold']) ?></h3></div><i class="fa-solid fa-coins stat-icon"></i></div></div>
                    <div class="col-md-3"><div class="stat-card" style="background:linear-gradient(135deg,#4b5563,#374151);"><div><div class="small fw-bold">Toplam Gümüş</div><h3 class="mb-0 fw-bold"><?= number_format((int)$ecoRow['tot_silver']) ?></h3></div><i class="fa-solid fa-circle-dollar-to-slot stat-icon"></i></div></div>
                    <div class="col-md-3"><div class="stat-card" style="background:linear-gradient(135deg,#166534,#14532d);"><div><div class="small fw-bold">Toplam Nüfus</div><h3 class="mb-0 fw-bold"><?= number_format($totPopAll) ?></h3></div><i class="fa-solid fa-users stat-icon"></i></div></div>
                    <div class="col-md-3"><div class="stat-card" style="background:linear-gradient(135deg,#1e3a8a,#1e40af);"><div><div class="small fw-bold">Irk Dağılımı (R/C/G)</div><h3 class="mb-0 fw-bold"><?= (int)($tribeCounts[1]??0) ?> / <?= (int)($tribeCounts[2]??0) ?> / <?= (int)($tribeCounts[3]??0) ?></h3></div><i class="fa-solid fa-chart-pie stat-icon"></i></div></div>
                </div>
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-radar me-2"></i>Ekonomi &amp; Nüfus Anomali Radarı</div>
                            <div class="card-body p-0">
                                <table class="table table-sm table-hover mb-0 align-middle">
                                    <thead class="table-dark"><tr><th>Oyuncu</th><th>Altın</th><th>Gümüş</th><th>Nüfus</th><th>Köy</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($anomalyUsers)): ?>
                                            <tr><td colspan="5" class="text-center text-secondary py-3">Yüksek anomali tespit edilmedi.</td></tr>
                                        <?php else: foreach ($anomalyUsers as $au): ?>
                                            <tr><td><b><?= htmlspecialchars($au['username']) ?></b></td><td class="text-warning fw-bold"><?= number_format((int)$au['g']) ?></td><td><?= number_format((int)$au['silver']) ?></td><td><?= number_format((int)$au['pop']) ?></td><td><?= (int)$au['vcnt'] ?></td></tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-receipt me-2"></i>Mağaza Satın Alma Kayıtları (Shop Log)</div>
                            <div class="card-body p-0" style="max-height:320px;overflow-y:auto;">
                                <table class="table table-sm table-hover mb-0 align-middle">
                                    <thead class="table-dark"><tr><th>Oyuncu</th><th>Kategori</th><th>Ürün</th><th>Fiyat</th><th>Tarih</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($shopLogs)): ?>
                                            <tr><td colspan="5" class="text-center text-secondary py-3">Henüz mağaza işlemi yok.</td></tr>
                                        <?php else: foreach ($shopLogs as $sl): ?>
                                            <tr><td><?= htmlspecialchars($sl['username'] ?: ('UID:' . $sl['uid'])) ?></td><td><?= htmlspecialchars($sl['category']) ?></td><td><code><?= htmlspecialchars($sl['item_key']) ?></code></td><td><?= htmlspecialchars($sl['price'] . ' ' . $sl['currency']) ?></td><td><small><?= date('d.m H:i', (int)$sl['created_at']) ?></small></td></tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- TAB: LIVE CHAT MONITOR -->
            <?php elseif ($tab === 'chat_monitor'):
                $chatLines = query("SELECT c.`id`, c.`room`, c.`from`, c.`text`, c.`time`, u.`username`, u.`locked` FROM `{$prefix}chat_line` c LEFT JOIN `{$prefix}user` u ON c.`from`=u.`uid` ORDER BY c.`id` DESC LIMIT 60")->fetchAll(PDO::FETCH_ASSOC);
            ?>
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="fa-solid fa-eye me-2"></i>Canlı Sohbet İzleyici (Son 60 Mesaj)</span>
                        <a href="index.php?sid=<?= $sid ?>&tab=chat_monitor" class="btn btn-sm btn-outline-light"><i class="fa-solid fa-rotate me-1"></i>Yenile</a>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-sm table-hover mb-0 align-middle">
                            <thead class="table-dark"><tr><th>ID</th><th>Oda</th><th>Gönderen</th><th>Mesaj</th><th>Zaman</th><th>İşlem</th></tr></thead>
                            <tbody>
                                <?php if (empty($chatLines)): ?>
                                    <tr><td colspan="6" class="text-center text-secondary py-4">Henüz sohbet mesajı bulunmuyor.</td></tr>
                                <?php else: foreach ($chatLines as $cl): ?>
                                    <tr>
                                        <td>#<?= (int)$cl['id'] ?></td>
                                        <td><code><?= htmlspecialchars($cl['room']) ?></code></td>
                                        <td><b><?= htmlspecialchars($cl['username'] ?: ('UID:' . $cl['from'])) ?></b> <?= !empty($cl['locked']) ? '<span class="badge bg-danger">Kilitli</span>' : '' ?></td>
                                        <td><?= htmlspecialchars($cl['text']) ?></td>
                                        <td><small><?= is_numeric($cl['time']) ? date('d.m H:i:s', (int)($cl['time'] > 9999999999 ? $cl['time'] / 1000 : $cl['time'])) : '-' ?></small></td>
                                        <td>
                                            <?php if ((int)$cl['from'] > 10): ?>
                                            <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_mute_player"><input type="hidden" name="uid" value="<?= (int)$cl['from'] ?>"><button class="btn btn-sm btn-outline-warning py-0 px-2" title="Kilitle/Aç"><i class="fa-solid fa-user-slash"></i></button></form>
                                            <?php endif; ?>
                                            <form method="POST" action="actions.php" class="d-inline"><input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_delete_chat_line"><input type="hidden" name="line_id" value="<?= (int)$cl['id'] ?>"><button class="btn btn-sm btn-outline-danger py-0 px-2" title="Mesajı Sil"><i class="fa-solid fa-trash"></i></button></form>
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            <!-- TAB: ADMIN SECURITY, CRON & ROLES -->
            <?php elseif ($tab === 'admin_security'):
                $cronSettings = file_exists(__DIR__ . '/../site_settings.json') ? (json_decode(file_get_contents(__DIR__ . '/../site_settings.json'), true) ?: []) : [];
                $cronRule = $cronSettings['admin_cron'][$sid] ?? ['auto_auctions' => false, 'auto_flush_robbers' => false, 'auto_top10' => false];
                $accCfg = file_exists(__DIR__ . '/admin_access.json') ? (json_decode(file_get_contents(__DIR__ . '/admin_access.json'), true) ?: []) : [];
                $modTabs = $accCfg['mod_allowed_tabs'] ?? ['dashboard', 'players', 'chat_monitor', 'community', 'announcements'];
            ?>
                <div class="row g-4">
                    <div class="col-lg-5">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-clock-rotate-left me-2"></i>Otomatik Görev Zamanlayıcı (Admin Cron)</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_save_cron_rules">
                                    <div class="form-check mb-2"><input type="checkbox" name="auto_auctions" value="1" class="form-check-input" id="crAu" <?= !empty($cronRule['auto_auctions']) ? 'checked' : '' ?>><label class="form-check-label" for="crAu">Süresi dolan müzayedeleri otomatik teslim et</label></div>
                                    <div class="form-check mb-2"><input type="checkbox" name="auto_flush_robbers" value="1" class="form-check-input" id="crRb" <?= !empty($cronRule['auto_flush_robbers']) ? 'checked' : '' ?>><label class="form-check-label" for="crRb">Süresi dolmuş haydut kayıtlarını temizle</label></div>
                                    <div class="form-check mb-3"><input type="checkbox" name="auto_top10" value="1" class="form-check-input" id="crT10" <?= !empty($cronRule['auto_top10']) ? 'checked' : '' ?>><label class="form-check-label" for="crT10">Haftalık Top 10 ödül zamanlayıcısını etkinleştir</label></div>
                                    <div class="d-flex gap-2">
                                        <button type="submit" class="btn btn-sm btn-gold">Kuralları Kaydet</button>
                                        <button type="submit" name="run_now" value="1" class="btn btn-sm btn-success">Kaydet &amp; Şimdi Çalıştır</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-7">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-user-lock me-2"></i>Admin Güvenlik, IP Kısıtlama &amp; Moderatör Yetki Matrisi</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_save_access_control">
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-6">
                                            <div class="form-check mb-1"><input type="checkbox" name="ip_whitelist_enabled" value="1" class="form-check-input" id="ipWlEn" <?= !empty($accCfg['ip_whitelist_enabled']) ? 'checked' : '' ?>><label class="form-check-label fw-bold" for="ipWlEn">IP Kısıtlamasını Etkinleştir</label></div>
                                            <textarea name="ip_whitelist" class="form-control form-control-sm" rows="3" placeholder="Her satıra bir IP (127.0.0.1 her zaman izinli)"><?= htmlspecialchars(implode("\n", $accCfg['ip_whitelist'] ?? ['127.0.0.1'])) ?></textarea>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-check mb-1"><input type="checkbox" name="pin_enabled" value="1" class="form-check-input" id="pinEn" <?= !empty($accCfg['pin_enabled']) ? 'checked' : '' ?>><label class="form-check-label fw-bold" for="pinEn">Ek Admin PIN / Şifre Kilidi</label></div>
                                            <input type="password" name="admin_pin" class="form-control form-control-sm" placeholder="Değiştirmek için yeni PIN yazın">
                                            <small class="text-secondary">Mevcut IP: <code><?= htmlspecialchars($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1') ?></code></small>
                                        </div>
                                    </div>
                                    <label class="form-label small fw-bold">Moderatör Rolünün Görebileceği Sekmeler:</label>
                                    <div class="d-flex flex-wrap gap-3 mb-3">
                                        <?php foreach (['dashboard'=>'Genel Bakış','players'=>'Oyuncular','chat_monitor'=>'Sohbet İzleyici','community'=>'Topluluk & Destek','announcements'=>'Duyurular','security'=>'Güvenlik & Raporlar','economy'=>'Pazar & Top 10'] as $mt => $ml): ?>
                                        <div class="form-check">
                                            <input type="checkbox" name="mod_tabs[]" value="<?= $mt ?>" class="form-check-input" id="mt_<?= $mt ?>" <?= in_array($mt, $modTabs, true) ? 'checked' : '' ?>>
                                            <label class="form-check-label small" for="mt_<?= $mt ?>"><?= $ml ?></label>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <button type="submit" class="btn btn-sm btn-gold">Güvenlik Ayarlarını Kaydet</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- TAB: GAME RULES, TIER, CARD GAME & PRESTIGE -->
            <?php elseif ($tab === 'game_rules'):
                $gr = GameRulesConfig::get($prefix, true);
                $grUsers = query("SELECT u.uid, u.username, u.email, u.tribe, COALESCE(h.level,0) AS hero_lvl, (SELECT COALESCE(SUM(v.pop),0) FROM `{$prefix}village` v WHERE v.owner=u.uid) AS pop, (SELECT COUNT(*) FROM `{$prefix}village` v2 WHERE v2.owner=u.uid) AS vil_cnt FROM `{$prefix}user` u LEFT JOIN `{$prefix}hero` h ON h.owner=u.uid WHERE u.uid > 10 AND (u.is_bot=0 OR u.is_bot IS NULL) ORDER BY u.uid ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
                $guPrestigeByEmail = [];
                $guPrestigeByName = [];
                try {
                    foreach (query("SELECT `email`, `username`, `prestige` FROM `global_user`")->fetchAll(PDO::FETCH_ASSOC) as $gRow) {
                        if (!empty($gRow['email'])) $guPrestigeByEmail[strtolower($gRow['email'])] = (int)$gRow['prestige'];
                        if (!empty($gRow['username'])) $guPrestigeByName[strtolower($gRow['username'])] = (int)$gRow['prestige'];
                    }
                } catch (Throwable $e) {}
                foreach ($grUsers as &$gru) {
                    $em = strtolower((string)($gru['email'] ?? ''));
                    $un = strtolower((string)($gru['username'] ?? ''));
                    $gru['prestige'] = $guPrestigeByEmail[$em] ?? ($guPrestigeByName[$un] ?? 0);
                }
                unset($gru);
            ?>
                <div class="row g-4">
                    <div class="col-lg-6">
                        <div class="card h-100">
                            <div class="card-header"><i class="fa-solid fa-shield-halved me-2"></i>Tier 2 / Tier 3 Ekipman &amp; Macera Dengesi</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_save_game_rules"><input type="hidden" name="save_section" value="tier_adventure"><input type="hidden" name="ret_tab" value="game_rules">
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">Tier 2 Açılış (Gün)</label>
                                            <input type="number" name="tier2_days" class="form-control form-control-sm" value="<?= (int)($gr['tier2_days'] ?? 0) ?>" min="0">
                                            <div class="form-text small">0 = Otomatik hız hesabı</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">Tier 3 Açılış (Gün)</label>
                                            <input type="number" name="tier3_days" class="form-control form-control-sm" value="<?= (int)($gr['tier3_days'] ?? 0) ?>" min="0">
                                            <div class="form-text small">0 = Otomatik hız hesabı</div>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">Anlık Tier Zorla Aç</label>
                                            <select name="force_tier_unlocked" class="form-select form-select-sm">
                                                <option value="1" <?= (int)($gr['force_tier_unlocked'] ?? 1) === 1 ? 'selected' : '' ?>>Normal (Tier 1)</option>
                                                <option value="2" <?= (int)($gr['force_tier_unlocked'] ?? 1) === 2 ? 'selected' : '' ?>>Tier 2 Açık</option>
                                                <option value="3" <?= (int)($gr['force_tier_unlocked'] ?? 1) === 3 ? 'selected' : '' ?>>Tier 3 Açık</option>
                                            </select>
                                        </div>
                                    </div>
                                    <hr class="border-secondary">
                                    <div class="small fw-bold mb-2">Macera Ödül Ağırlıkları &amp; Çarpanları</div>
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4">
                                            <label class="form-label small">Kaynak Ağırlığı</label>
                                            <input type="number" name="adv_res_weight" class="form-control form-control-sm" value="<?= (int)($gr['adventure']['res_weight'] ?? 2) ?>" min="0">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Eşya Ağırlığı</label>
                                            <input type="number" name="adv_item_weight" class="form-control form-control-sm" value="<?= (int)($gr['adventure']['item_weight'] ?? 3) ?>" min="0">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Boş / Gümüş Ağırlığı</label>
                                            <input type="number" name="adv_nothing_weight" class="form-control form-control-sm" value="<?= (int)($gr['adventure']['nothing_weight'] ?? 1) ?>" min="0">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Macera XP Çarpanı</label>
                                            <input type="number" step="0.1" name="adv_xp_mult" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($gr['adventure']['xp_mult'] ?? 1.0)) ?>" min="0.1">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Can Kaybı Çarpanı</label>
                                            <input type="number" step="0.1" name="adv_hp_loss_mult" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($gr['adventure']['hp_loss_mult'] ?? 1.0)) ?>" min="0">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Hammadde Çarpanı</label>
                                            <input type="number" step="0.1" name="adv_res_mult" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($gr['adventure']['res_mult'] ?? 1.0)) ?>" min="0.1">
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-gold btn-sm w-100">Tier &amp; Macera Ayarlarını Kaydet</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card h-100">
                            <div class="card-header"><i class="fa-solid fa-cards-blank me-2"></i>Kart Oyunu (Card Game) Ayarları</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_save_game_rules"><input type="hidden" name="save_section" value="cardgame"><input type="hidden" name="ret_tab" value="game_rules">
                                    <div class="row g-2 mb-3">
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">Günlük Ücretsiz Hak</label>
                                            <input type="number" name="cg_daily_free_rolls" class="form-control form-control-sm" value="<?= (int)($gr['cardgame']['daily_free_rolls'] ?? 1) ?>" min="0" max="20">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">Tekli Açma (Altın)</label>
                                            <input type="number" name="cg_single_gold" class="form-control form-control-sm" value="<?= (int)($gr['cardgame']['single_gold'] ?? 5) ?>" min="0">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small fw-bold">4/5 Açma (Altın)</label>
                                            <input type="number" name="cg_four_of_five_gold" class="form-control form-control-sm" value="<?= (int)($gr['cardgame']['four_of_five_gold'] ?? 20) ?>" min="0">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Min Altın Sandığı</label>
                                            <input type="number" name="cg_gold_min" class="form-control form-control-sm" value="<?= (int)($gr['cardgame']['gold_min'] ?? 3) ?>" min="1">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Max Altın Sandığı</label>
                                            <input type="number" name="cg_gold_max" class="form-control form-control-sm" value="<?= (int)($gr['cardgame']['gold_max'] ?? 10) ?>" min="1">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">x2 Eşya Şansı (%)</label>
                                            <input type="number" name="cg_item_x2_chance" class="form-control form-control-sm" value="<?= (int)($gr['cardgame']['item_x2_chance'] ?? 30) ?>" min="0" max="100">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small">Min Gümüş Sandığı</label>
                                            <input type="number" name="cg_silver_min" class="form-control form-control-sm" value="<?= (int)($gr['cardgame']['silver_min'] ?? 250) ?>" min="50">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small">Max Gümüş Sandığı</label>
                                            <input type="number" name="cg_silver_max" class="form-control form-control-sm" value="<?= (int)($gr['cardgame']['silver_max'] ?? 1000) ?>" min="50">
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-gold btn-sm w-100 mt-2">Kart Oyunu Ayarlarını Kaydet</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-scale-balanced me-2"></i>Krallık, Tatil, Yağma Listesi, Vaha &amp; WW Dengeleme Kuralları</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_save_game_rules"><input type="hidden" name="save_section" value="balancing"><input type="hidden" name="ret_tab" value="game_rules">
                                    <div class="row g-3">
                                        <div class="col-md-2">
                                            <label class="form-label small fw-bold">Haraç Yüzdesi (%)</label>
                                            <input type="number" name="bal_tribute_percent" class="form-control form-control-sm" value="<?= (int)($gr['balancing']['tribute_percent'] ?? 20) ?>" min="0" max="50">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small fw-bold">Hazine Dönüşüm (sn)</label>
                                            <input type="number" name="bal_treasury_transform_time" class="form-control form-control-sm" value="<?= (int)($gr['balancing']['treasury_transform_time'] ?? 86400) ?>" min="60">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small fw-bold">Tatil Min Gün</label>
                                            <input type="number" name="bal_vacation_min_days" class="form-control form-control-sm" value="<?= (int)($gr['balancing']['vacation_min_days'] ?? 2) ?>" min="1" max="60">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small fw-bold">Tatil Max Gün</label>
                                            <input type="number" name="bal_vacation_days" class="form-control form-control-sm" value="<?= (int)($gr['balancing']['vacation_days'] ?? 14) ?>" min="1" max="90">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small fw-bold">Tatil Aktivasyon (sn)</label>
                                            <input type="number" name="bal_vacation_activation_time" class="form-control form-control-sm" value="<?= (int)($gr['balancing']['vacation_activation_time'] ?? 172800) ?>" min="60">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small fw-bold">Vaha Bonusu (%)</label>
                                            <input type="number" name="bal_oasis_bonus_pct" class="form-control form-control-sm" value="<?= (int)($gr['balancing']['oasis_bonus_pct'] ?? 25) ?>" min="0" max="100">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small">Varsayılan Yağma Limiti</label>
                                            <input type="number" name="bal_farmlist_default_limit" class="form-control form-control-sm" value="<?= (int)($gr['balancing']['farmlist_default_limit'] ?? 10) ?>" min="1">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small">Liste Köy Limiti</label>
                                            <input type="number" name="bal_farmlist_village_limit" class="form-control form-control-sm" value="<?= (int)($gr['balancing']['farmlist_village_limit'] ?? 100) ?>" min="1">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small">Max Liste Sayısı</label>
                                            <input type="number" name="bal_farmlist_max_lists" class="form-control form-control-sm" value="<?= (int)($gr['balancing']['farmlist_max_lists'] ?? 100) ?>" min="1">
                                        </div>
                                        <div class="col-md-2">
                                            <label class="form-label small">WW Min Saldırı Askeri</label>
                                            <input type="number" name="bal_ww_min_attack_units" class="form-control form-control-sm" value="<?= (int)($gr['balancing']['ww_min_attack_units'] ?? 50) ?>" min="1">
                                        </div>
                                        <div class="col-md-4 d-flex flex-column justify-content-end gap-1">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="bal_kingdom_union_enabled" value="1" id="chkKdUnion" <?= !empty($gr['balancing']['kingdom_union_enabled']) ? 'checked' : '' ?>>
                                                <label class="form-check-label small" for="chkKdUnion">Krallık Birliği (Kingdom Union) Aktif</label>
                                            </div>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="bal_loot_limit_enabled" value="1" id="chkLootLim" <?= !empty($gr['balancing']['loot_limit_enabled']) ? 'checked' : '' ?>>
                                                <label class="form-check-label small" for="chkLootLim">Ganimet Limiti (Loot Limit) Kuralı</label>
                                            </div>
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" name="bal_crop_diet" value="1" id="chkCropDiet" <?= !empty($gr['balancing']['crop_diet']) ? 'checked' : '' ?>>
                                                <label class="form-check-label small" for="chkCropDiet">Tahıl Diyeti (Özel Kural)</label>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mt-3 text-end">
                                        <button type="submit" class="btn btn-gold btn-sm px-4">Dengeleme Kurallarını Kaydet</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-star me-2"></i>Prestij (Prestige) &amp; Hesap İlerleme Editörü</div>
                            <div class="card-body p-0">
                                <table class="table table-dark table-hover mb-0 align-middle">
                                    <thead><tr><th>UID</th><th>Oyuncu</th><th>Köy</th><th>Nüfus</th><th>Kahraman Lvl</th><th>Global Prestij</th><th>Prestij İşlemi</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($grUsers as $gu): ?>
                                        <tr>
                                            <td>#<?= (int)$gu['uid'] ?></td>
                                            <td class="fw-bold"><?= htmlspecialchars($gu['username']) ?></td>
                                            <td><?= (int)$gu['vil_cnt'] ?></td>
                                            <td><?= number_format((int)$gu['pop']) ?></td>
                                            <td>Lvl <?= (int)$gu['hero_lvl'] ?></td>
                                            <td><span class="badge bg-warning text-dark fs-6"><?= number_format((int)$gu['prestige']) ?></span></td>
                                            <td>
                                                <form method="POST" action="actions.php" class="d-flex gap-1 align-items-center">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_update_prestige"><input type="hidden" name="ret_tab" value="game_rules"><input type="hidden" name="uid" value="<?= (int)$gu['uid'] ?>">
                                                    <select name="prestige_mode" class="form-select form-select-sm" style="max-width:95px">
                                                        <option value="add">Ekle (+)</option>
                                                        <option value="set">Ayarla (=)</option>
                                                    </select>
                                                    <input type="number" name="prestige_amount" class="form-control form-control-sm" value="100" style="max-width:100px" required>
                                                    <button type="submit" class="btn btn-sm btn-gold">Uygula</button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- TAB: SEASONS & LIVE EVENTS -->
            <?php elseif ($tab === 'seasons_events'):
                $gr = GameRulesConfig::get($prefix, true);
                $evMults = GameRulesConfig::getActiveMultipliers($prefix);
                $liveEvents = is_array($gr['live_events'] ?? null) ? $gr['live_events'] : [];
                $curSeason = $gr['season'] ?? 'none';
                $curSpec = $gr['special_world'] ?? ($curSeason === 'halloween' ? 'halloween' : 'none');
                if ($curSeason === 'halloween') $curSeason = 'none';
                $giftUsers = query("SELECT `uid`, `username` FROM `{$prefix}user` WHERE `uid` > 10 AND (`is_bot`=0 OR `is_bot` IS NULL) ORDER BY `uid` ASC LIMIT 150")->fetchAll(PDO::FETCH_ASSOC);
            ?>
                <div class="row g-4">
                    <div class="col-lg-5">
                        <div class="card h-100">
                            <div class="card-header"><i class="fa-solid fa-snowflake me-2"></i>Sezon, Özel Dünya &amp; Kozmetik Ayarları</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_save_game_rules"><input type="hidden" name="save_section" value="season"><input type="hidden" name="ret_tab" value="seasons_events">
                                    <div class="mb-2">
                                        <label class="form-label small fw-bold">Mevsim Harita / Köy Görünümü</label>
                                        <select name="season" class="form-select form-select-sm">
                                            <option value="none" <?= $curSeason === 'none' ? 'selected' : '' ?>>Normal (Mevsim Yok)</option>
                                            <option value="winter" <?= $curSeason === 'winter' ? 'selected' : '' ?>>Kış Teması (Winter / Karlı Harita &amp; Köy)</option>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-bold">Özel Dünya Etkinlik Modu</label>
                                        <select name="special_world" class="form-select form-select-sm">
                                            <option value="none" <?= $curSpec === 'none' ? 'selected' : '' ?>>Normal Dünya (Özel Etkinlik Yok)</option>
                                            <option value="halloween" <?= $curSpec === 'halloween' ? 'selected' : '' ?>>Cadılar Bayramı (Halloween Hunt: Şeker, Boost, Hayalet Binalar)</option>
                                            <option value="birthday" <?= $curSpec === 'birthday' ? 'selected' : '' ?>>Doğum Günü (Birthday Bash: Pasta WW, Havai Fişek &amp; Top 10)</option>
                                            <option value="mayhem" <?= $curSpec === 'mayhem' ? 'selected' : '' ?>>Mayhem Özel Dünyası</option>
                                            <option value="dynasty" <?= $curSpec === 'dynasty' ? 'selected' : '' ?>>Dynasty Özel Dünyası</option>
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-bold">Halloween Boost Üretim Bonusu (%)</label>
                                        <input type="number" name="halloween_boost_bonus_pct" class="form-control form-control-sm" value="<?= (int)($gr['halloween_boost_bonus_pct'] ?? 25) ?>" min="0" max="200">
                                    </div>
                                    <div class="form-check form-switch mb-1">
                                        <input class="form-check-input" type="checkbox" name="snowfall" value="1" id="chkSnowfall" <?= !empty($gr['snowfall']) ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="chkSnowfall">Kar Yağışı Animasyonu (Snowfall)</label>
                                    </div>
                                    <div class="form-check form-switch mb-1">
                                        <input class="form-check-input" type="checkbox" name="challenge_enabled" value="1" id="chkChall" <?= !empty($gr['challenge_enabled']) || $curSpec === 'halloween' || $curSpec === 'birthday' ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="chkChall">Challenge Görev Barları &amp; Ödülleri Aktif</label>
                                    </div>
                                    <div class="form-check form-switch mb-3">
                                        <input class="form-check-input" type="checkbox" name="cosmetics_locked_by_default" value="1" id="chkCosLock" <?= !empty($gr['cosmetics_locked_by_default']) ? 'checked' : '' ?>>
                                        <label class="form-check-label small" for="chkCosLock">Özel Kozmetikleri Kilitle (Paket / Candy / Altın ile Aç)</label>
                                    </div>
                                    <button type="submit" class="btn btn-gold btn-sm w-100">Tema &amp; Özel Dünya Ayarlarını Kaydet</button>
                                </form>

                                <hr class="border-secondary my-3">
                                <div class="small fw-bold mb-2">Şu An Geçerli Etkinlik Çarpanları</div>
                                <div class="row g-2 text-center small">
                                    <div class="col-4"><div class="p-2 border rounded bg-white">Üretim<br><strong><?= number_format($evMults['prod_mult'], 2) ?>x</strong></div></div>
                                    <div class="col-4"><div class="p-2 border rounded bg-white">Kültür P.<br><strong><?= number_format($evMults['cp_mult'], 2) ?>x</strong></div></div>
                                    <div class="col-4"><div class="p-2 border rounded bg-white">Eğitim Hızı<br><strong><?= number_format($evMults['train_speed_mult'], 2) ?>x</strong></div></div>
                                    <div class="col-4"><div class="p-2 border rounded bg-white">İnşa Hızı<br><strong><?= number_format($evMults['build_speed_mult'], 2) ?>x</strong></div></div>
                                    <div class="col-4"><div class="p-2 border rounded bg-white">Macera XP<br><strong><?= number_format($evMults['adv_xp_mult'], 2) ?>x</strong></div></div>
                                    <div class="col-4"><div class="p-2 border rounded bg-white">Ekstra Kart<br><strong>+<?= (int)$evMults['extra_daily_cards'] ?></strong></div></div>
                                </div>
                                <?php if (!empty($evMults['active_events'])): ?>
                                    <div class="mt-2 small text-success fw-bold">Aktif Etkinlikler: <?= htmlspecialchars(implode(', ', $evMults['active_events'])) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-7">
                        <div class="card mb-4">
                            <div class="card-header"><i class="fa-solid fa-gift me-2"></i>Özel Gün Eşyası &amp; Kozmetik Dağıtıcı (Candy / Havai Fişek / Bina Alanı)</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" class="row g-2 align-items-end">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_grant_seasonal_gift">
                                    <div class="col-md-3">
                                        <label class="form-label small fw-bold">Hedef</label>
                                        <select name="gift_scope" class="form-select form-select-sm" onchange="document.getElementById('giftUidCol').style.display=this.value==='single'?'block':'none';">
                                            <option value="single">Tek Oyuncu</option>
                                            <option value="all">Tüm Gerçek Oyuncular</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3" id="giftUidCol">
                                        <label class="form-label small">Oyuncu</label>
                                        <select name="gift_uid" class="form-select form-select-sm">
                                            <?php foreach ($giftUsers as $gu): ?>
                                                <option value="<?= (int)$gu['uid'] ?>">#<?= (int)$gu['uid'] ?> - <?= htmlspecialchars($gu['username']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small">Özel Eşya</label>
                                        <select name="gift_item_type" class="form-select form-select-sm">
                                            <option value="0">-- Eşya Verme --</option>
                                            <option value="162">Şeker / Candy (162)</option>
                                            <option value="155">Havai Fişek / Fireworks (155)</option>
                                            <option value="156">Süper Havai Fişek (156)</option>
                                            <option value="157">Kara Barut / Black Powder (157)</option>
                                            <option value="137">Ekstra Bina Alanı / Building Ground (137)</option>
                                            <option value="136">Gizli Macera / Secret Adventure (136)</option>
                                            <option value="114">Su Kovası / Water Bucket (114)</option>
                                            <option value="115">Bilgelik Kitabı / Book of Wisdom (115)</option>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label small">Adet</label>
                                        <input type="number" name="gift_amount" class="form-control form-control-sm" value="10" min="1" max="10000">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small">Opsiyonel Kozmetik Kilidi Aç (0..104 ID — Örn: 80 Kış, 92 Yaz, 87 Doğum Günü)</label>
                                        <input type="number" name="gift_cosmetic" class="form-control form-control-sm" placeholder="Boş bırakılabilir (0-104)" min="0" max="104">
                                    </div>
                                    <div class="col-md-6">
                                        <button type="submit" class="btn btn-gold btn-sm w-100"><i class="fa-solid fa-paper-plane me-1"></i>Özel Ödülü / Kozmetiği Gönder</button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-calendar-plus me-2"></i>Yeni Zamanlanmış Canlı Etkinlik Oluştur</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_save_live_event">
                                    <div class="row g-2 mb-2">
                                        <div class="col-md-8">
                                            <label class="form-label small fw-bold">Etkinlik Adı</label>
                                            <input type="text" name="ev_title" class="form-control form-control-sm" placeholder="Örn: Hafta Sonu 2x Üretim Şöleni" required>
                                        </div>
                                        <div class="col-md-4 d-flex align-items-end">
                                            <div class="form-check form-switch mb-1">
                                                <input class="form-check-input" type="checkbox" name="ev_enabled" value="1" id="chkEvEn" checked>
                                                <label class="form-check-label small fw-bold" for="chkEvEn">Etkinliği Aç</label>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small">Başlangıç Tarihi (Boş = Hemen)</label>
                                            <input type="datetime-local" name="ev_start_at" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label small">Bitiş Tarihi (Boş = Süresiz)</label>
                                            <input type="datetime-local" name="ev_end_at" class="form-control form-control-sm">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Üretim Çarpanı</label>
                                            <input type="number" step="0.1" name="ev_prod_mult" class="form-control form-control-sm" value="1.0" min="0.1">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Kültür Puanı Çarpanı</label>
                                            <input type="number" step="0.1" name="ev_cp_mult" class="form-control form-control-sm" value="1.0" min="0.1">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Asker Eğitim Hızı</label>
                                            <input type="number" step="0.1" name="ev_train_speed_mult" class="form-control form-control-sm" value="1.0" min="0.1">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Bina İnşa Hızı</label>
                                            <input type="number" step="0.1" name="ev_build_speed_mult" class="form-control form-control-sm" value="1.0" min="0.1">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Macera XP Çarpanı</label>
                                            <input type="number" step="0.1" name="ev_adv_xp_mult" class="form-control form-control-sm" value="1.0" min="0.1">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Ekstra Günlük Kart</label>
                                            <input type="number" name="ev_extra_daily_cards" class="form-control form-control-sm" value="0" min="0" max="10">
                                        </div>
                                    </div>
                                    <button type="submit" class="btn btn-success btn-sm w-100 mt-2"><i class="fa-solid fa-plus me-1"></i>Canlı Etkinliği Kaydet</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-bolt me-2"></i>Kayıtlı Canlı Etkinlikler (<?= count($liveEvents) ?>)</div>
                            <div class="card-body p-0">
                                <table class="table table-dark table-hover mb-0 align-middle">
                                    <thead><tr><th>Etkinlik</th><th>Zaman Penceresi</th><th>Çarpanlar</th><th>Durum</th><th>İşlem</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($liveEvents)): ?>
                                            <tr><td colspan="5" class="text-center text-secondary py-3">Henüz planlanmış canlı etkinlik yok.</td></tr>
                                        <?php else: $nowTsEv = time(); foreach ($liveEvents as $ev):
                                            $sAt = (int)($ev['start_at'] ?? 0);
                                            $eAt = (int)($ev['end_at'] ?? 0);
                                            $isLive = !empty($ev['enabled']) && ($sAt === 0 || $nowTsEv >= $sAt) && ($eAt === 0 || $nowTsEv <= $eAt);
                                        ?>
                                        <tr>
                                            <td class="fw-bold"><?= htmlspecialchars($ev['title'] ?? '') ?></td>
                                            <td class="small">
                                                <?= $sAt > 0 ? date('d.m.Y H:i', $sAt) : 'Hemen' ?> &rarr; <?= $eAt > 0 ? date('d.m.Y H:i', $eAt) : 'Süresiz' ?>
                                            </td>
                                            <td class="small">
                                                Üretim: <?= $ev['prod_mult'] ?? 1 ?>x | KP: <?= $ev['cp_mult'] ?? 1 ?>x | Eğitim: <?= $ev['train_speed_mult'] ?? 1 ?>x | İnşa: <?= $ev['build_speed_mult'] ?? 1 ?>x | XP: <?= $ev['adv_xp_mult'] ?? 1 ?>x | +<?= (int)($ev['extra_daily_cards'] ?? 0) ?> Kart
                                            </td>
                                            <td>
                                                <?php if ($isLive): ?>
                                                    <span class="badge bg-success">Şu An Aktif</span>
                                                <?php elseif (!empty($ev['enabled'])): ?>
                                                    <span class="badge bg-info text-dark">Zamanlanmış</span>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Pasif</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="d-flex gap-1">
                                                <form method="POST" action="actions.php">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_toggle_live_event"><input type="hidden" name="event_id" value="<?= htmlspecialchars($ev['id'] ?? '') ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-warning"><?= !empty($ev['enabled']) ? 'Durdur' : 'Başlat' ?></button>
                                                </form>
                                                <form method="POST" action="actions.php" onsubmit="return confirm('Etkinlik silinsin mi?');">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_delete_live_event"><input type="hidden" name="event_id" value="<?= htmlspecialchars($ev['id'] ?? '') ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Sil</button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- TAB: ROBBER CAMPS & OASIS RESPAWN -->
            <?php elseif ($tab === 'robbers_oases'):
                $gr = GameRulesConfig::get($prefix, true);
                $robCamps = query("SELECT v.wid, v.vname, v.wood, v.clay, v.iron, v.crop, v.pop, w.x, w.y FROM `{$prefix}village` v LEFT JOIN `{$prefix}world` w ON w.id=v.wid WHERE v.owner=2 ORDER BY v.wid DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
                $robHideouts = [];
                try {
                    $robHideouts = query("SELECT r.*, u.username FROM `{$prefix}robber` r LEFT JOIN `{$prefix}user` u ON u.uid=r.owner ORDER BY r.id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
                } catch (Throwable $e) {}
                $totalOasis = (int)query("SELECT COUNT(*) FROM `{$prefix}world` WHERE `oasistype` > 0")->fetchColumn();
                $emptyOasis = (int)query("SELECT COUNT(*) FROM `{$prefix}world` w LEFT JOIN `{$prefix}troop_stay` ts ON ts.wid=w.id WHERE w.oasistype > 0 AND ts.id IS NULL")->fetchColumn();
            ?>
                <div class="row g-4">
                    <div class="col-lg-4">
                        <div class="card h-100">
                            <div class="card-header"><i class="fa-solid fa-sliders me-2"></i>Haydut Ölçekleme Çarpanları</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_save_game_rules"><input type="hidden" name="save_section" value="robber"><input type="hidden" name="ret_tab" value="robbers_oases">
                                    <div class="mb-2">
                                        <label class="form-label small fw-bold">Ganimet Çarpanı</label>
                                        <input type="number" step="0.1" name="rob_loot_mult" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($gr['robber']['loot_mult'] ?? 1.0)) ?>" min="0.1">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small fw-bold">Hazine (Treasure) Çarpanı</label>
                                        <input type="number" step="0.1" name="rob_treasure_mult" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($gr['robber']['treasure_mult'] ?? 1.0)) ?>" min="0.1">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold">Garnizon Asker Çarpanı</label>
                                        <input type="number" step="0.1" name="rob_troop_mult" class="form-control form-control-sm" value="<?= htmlspecialchars((string)($gr['robber']['troop_mult'] ?? 1.0)) ?>" min="0.1">
                                    </div>
                                    <button type="submit" class="btn btn-gold btn-sm w-100">Haydut Çarpanlarını Kaydet</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="card h-100">
                            <div class="card-header"><i class="fa-solid fa-skull-crossbones me-2"></i>Haydut Dalgası Yönetimi</div>
                            <div class="card-body">
                                <form method="POST" action="actions.php" class="mb-3">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_robber_op"><input type="hidden" name="op" value="spawn_wave">
                                    <label class="form-label small fw-bold">Eklenecek Haydut Kampı Sayısı</label>
                                    <div class="d-flex gap-2">
                                        <input type="number" name="spawn_count" class="form-control form-control-sm" value="5" min="1" max="30">
                                        <button type="submit" class="btn btn-success btn-sm text-nowrap"><i class="fa-solid fa-plus me-1"></i>Dalga Üret</button>
                                    </div>
                                </form>
                                <hr class="border-secondary">
                                <form method="POST" action="actions.php" onsubmit="return confirm('Tüm haydut kampları silinsin mi?');">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_robber_op"><input type="hidden" name="op" value="flush_all_camps">
                                    <div class="form-check mb-2">
                                        <input class="form-check-input" type="checkbox" name="flush_hideouts" value="1" id="chkFlushHide">
                                        <label class="form-check-label small" for="chkFlushHide">Aktif oyuncu sığınaklarını (s1_robber) da temizle</label>
                                    </div>
                                    <button type="submit" class="btn btn-danger btn-sm w-100"><i class="fa-solid fa-broom me-1"></i>Tüm Haydut Kamplarını Temizle</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="card h-100">
                            <div class="card-header"><i class="fa-solid fa-paw me-2"></i>Vaha Hayvanları Canlandırma</div>
                            <div class="card-body">
                                <div class="mb-3 small">
                                    Haritadaki Toplam Vaha: <strong><?= number_format($totalOasis) ?></strong><br>
                                    Hayvansız (Boş) Vaha: <strong class="text-warning"><?= number_format($emptyOasis) ?></strong>
                                </div>
                                <form method="POST" action="actions.php">
                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_respawn_oasis_animals">
                                    <label class="form-label small fw-bold">Canlandırılacak Vaha Limiti</label>
                                    <input type="number" name="oasis_limit" class="form-control form-control-sm mb-3" value="50" min="1" max="200">
                                    <button type="submit" class="btn btn-gold btn-sm w-100"><i class="fa-solid fa-dragon me-1"></i>Boş Vahalara Hayvan Gönder</button>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-campground me-2"></i>Aktif Haydut Kampları (<?= count($robCamps) ?>)</div>
                            <div class="card-body p-0">
                                <table class="table table-dark table-hover mb-0 align-middle">
                                    <thead><tr><th>WID</th><th>Kamp</th><th>Koord</th><th>Ganimet (O/T/D/H)</th><th>İşlem</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($robCamps)): ?>
                                            <tr><td colspan="5" class="text-center text-secondary py-3">Aktif haydut kampı yok.</td></tr>
                                        <?php else: foreach ($robCamps as $rc): ?>
                                        <tr>
                                            <td>#<?= (int)$rc['wid'] ?></td>
                                            <td class="fw-bold"><?= htmlspecialchars($rc['vname']) ?></td>
                                            <td>(<?= (int)$rc['x'] ?>|<?= (int)$rc['y'] ?>)</td>
                                            <td class="small"><?= (int)$rc['wood'] ?>/<?= (int)$rc['clay'] ?>/<?= (int)$rc['iron'] ?>/<?= (int)$rc['crop'] ?></td>
                                            <td>
                                                <form method="POST" action="actions.php">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_robber_op"><input type="hidden" name="op" value="delete_camp"><input type="hidden" name="wid" value="<?= (int)$rc['wid'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Kaldır</button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <div class="card">
                            <div class="card-header"><i class="fa-solid fa-treasure-chest me-2"></i>Haydut Sığınakları (<?= count($robHideouts) ?>)</div>
                            <div class="card-body p-0">
                                <table class="table table-dark table-hover mb-0 align-middle">
                                    <thead><tr><th>ID</th><th>Hedef Oyuncu</th><th>Hazine</th><th>Garnizon</th><th>Bitiş</th><th>İşlem</th></tr></thead>
                                    <tbody>
                                        <?php if (empty($robHideouts)): ?>
                                            <tr><td colspan="6" class="text-center text-secondary py-3">Kayıtlı haydut sığınağı yok.</td></tr>
                                        <?php else: foreach ($robHideouts as $rh): ?>
                                        <tr>
                                            <td>#<?= (int)$rh['id'] ?></td>
                                            <td><?= htmlspecialchars($rh['username'] ?? ('UID #' . $rh['owner'])) ?></td>
                                            <td><span class="badge bg-warning text-dark"><?= (int)$rh['treasure'] ?></span></td>
                                            <td class="small"><?= htmlspecialchars($rh['troop'] ?? '') ?></td>
                                            <td class="small"><?= !empty($rh['expire']) ? date('d.m H:i', (int)$rh['expire']) : '-' ?></td>
                                            <td>
                                                <form method="POST" action="actions.php">
                                                    <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="action" value="admin_robber_op"><input type="hidden" name="op" value="delete_hideout"><input type="hidden" name="hideout_id" value="<?= (int)$rh['id'] ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Sil</button>
                                                </form>
                                            </td>
                                        </tr>
                                        <?php endforeach; endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

            <!-- TAB: BATTLE REPORT INSPECTOR & ROLLBACK -->
            <?php elseif ($tab === 'battle_reports'):
                $rSearch = trim((string)($_GET['rq'] ?? ''));
                $rSql = "SELECT h.id, h.ref, h.owner, h.type, h.time, b.source_data, b.target_data, b.detail_data FROM `{$prefix}report_head` h INNER JOIN `{$prefix}report_body` b ON b.ref=h.body WHERE h.type IN (4,5)";
                $rParams = [];
                if ($rSearch !== '') {
                    $rSql .= " AND (b.source_data LIKE ? OR b.target_data LIKE ?)";
                    $rParams[] = '%' . $rSearch . '%';
                    $rParams[] = '%' . $rSearch . '%';
                }
                $rSql .= " ORDER BY h.id DESC LIMIT 80";
                $bReports = query($rSql, $rParams)->fetchAll(PDO::FETCH_ASSOC);
                $rbMap = [];
                try {
                    $rbRows = query("SELECT `report_head_id`, `scope` FROM `global_report_rollbacks` WHERE `sid`=?", [$sid])->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($rbRows as $rbr) {
                        $rbMap[(int)$rbr['report_head_id']][] = $rbr['scope'];
                    }
                } catch (Throwable $e) {}
            ?>
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <span><i class="fa-solid fa-file-shield me-2"></i>Savaş Raporu İnceleme &amp; Telafi / Geri Alma (Rollback)</span>
                        <form method="GET" action="index.php" class="d-flex gap-2">
                            <input type="hidden" name="sid" value="<?= $sid ?>"><input type="hidden" name="tab" value="battle_reports">
                            <input type="text" name="rq" class="form-control form-control-sm" value="<?= htmlspecialchars($rSearch) ?>" placeholder="Oyuncu veya köy ara...">
                            <button type="submit" class="btn btn-sm btn-gold">Ara</button>
                        </form>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-dark table-hover mb-0 align-middle">
                            <thead><tr><th>ID</th><th>Tarih</th><th>Saldıran</th><th>Savunan</th><th>Özet Kayıp</th><th>Telafi Durumu</th><th>İşlem</th></tr></thead>
                            <tbody>
                                <?php if (empty($bReports)): ?>
                                    <tr><td colspan="7" class="text-center text-secondary py-4">Eşleşen savaş raporu bulunamadı.</td></tr>
                                <?php else: foreach ($bReports as $br):
                                    $sD = json_decode($br['source_data'] ?? '{}', true) ?: [];
                                    $tD = json_decode($br['target_data'] ?? '{}', true) ?: [];
                                    $dD = json_decode($br['detail_data'] ?? '{}', true) ?: [];
                                    $rbs = $rbMap[(int)$br['id']] ?? [];
                                ?>
                                <tr>
                                    <td>#<?= (int)$br['id'] ?></td>
                                    <td class="small"><?= date('d.m.Y H:i', (int)$br['time']) ?></td>
                                    <td>
                                        <div class="fw-bold"><?= htmlspecialchars($sD['playerName'] ?? '?') ?></div>
                                        <div class="small text-secondary"><?= htmlspecialchars($sD['villageName'] ?? '') ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-bold"><?= htmlspecialchars($tD['playerName'] ?? '?') ?></div>
                                        <div class="small text-secondary"><?= htmlspecialchars($tD['villageName'] ?? '') ?></div>
                                    </td>
                                    <td class="small">
                                        Sald: -<?= (int)($dD['final']['attacker']['loss'] ?? 0) ?> | Sav: -<?= (int)($dD['final']['defender']['loss'] ?? 0) ?>
                                    </td>
                                    <td>
                                        <?php if (empty($rbs)): ?>
                                            <span class="badge bg-secondary">İşlem Yok</span>
                                        <?php else: foreach ($rbs as $rbsc): ?>
                                            <span class="badge bg-success me-1"><?= htmlspecialchars($rbsc) ?></span>
                                        <?php endforeach; endif; ?>
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-sm btn-gold" onclick="openBattleReportModal(<?= (int)$br['id'] ?>)">
                                            <i class="fa-solid fa-magnifying-glass me-1"></i>İncele / Telafi
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="modal fade" id="battleReportModal" tabindex="-1">
                    <div class="modal-dialog modal-lg modal-dialog-centered">
                        <div class="modal-content bg-dark">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold"><i class="fa-solid fa-file-shield me-2"></i>Savaş Raporu Detayı &amp; Telafi</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <form method="POST" action="actions.php">
                                <input type="hidden" name="sid" value="<?= $sid ?>">
                                <input type="hidden" name="action" value="admin_rollback_battle_report">
                                <input type="hidden" name="report_id" id="brModalReportId" value="0">
                                <div class="modal-body" id="brModalBody">
                                    <div class="text-center py-4 text-secondary">Yükleniyor...</div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Kapat</button>
                                    <button type="submit" class="btn btn-gold btn-sm fw-bold" id="brModalSubmit" onclick="return confirm('Seçilen kayıp telafileri köylere geri yüklensin mi?');">Seçilenleri Telafi Et (İade)</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <script>
                function openBattleReportModal(rid) {
                    document.getElementById('brModalReportId').value = rid;
                    var bodyEl = document.getElementById('brModalBody');
                    bodyEl.innerHTML = '<div class="text-center py-4 text-secondary">Rapor #'+rid+' yükleniyor...</div>';
                    new bootstrap.Modal(document.getElementById('battleReportModal')).show();
                    fetch('actions.php?sid=<?= (int)$sid ?>&action=admin_report_detail&report_id=' + encodeURIComponent(rid))
                        .then(function(r){ return r.json(); })
                        .then(function(d){
                            if (!d || !d.ok) {
                                bodyEl.innerHTML = '<div class="alert alert-danger">Rapor okunamadı.</div>';
                                return;
                            }
                            var sd = d.source_data || {}, td = d.target_data || {}, dd = d.detail_data || {};
                            var ms = (d.module_source && d.module_source.body) ? d.module_source.body : {};
                            var mt = (d.module_target && d.module_target.body) ? d.module_target.body : {};
                            var done = {};
                            (d.rollbacks || []).forEach(function(r){ done[r.scope] = r; });

                            function escHtml(s) {
                                return String(s === undefined || s === null ? '' : s)
                                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
                            }
                            function fmtTroops(lost) {
                                if (!lost) return 'Kayıp yok';
                                var parts = [];
                                Object.keys(lost).forEach(function(k){
                                    if (parseInt(lost[k], 10) > 0) parts.push((k === '11' ? 'Kahraman' : 'Slot ' + escHtml(k)) + ': ' + parseInt(lost[k], 10));
                                });
                                return parts.length ? parts.join(', ') : 'Kayıp yok';
                            }
                            var bounty = dd.bounty || {};
                            var bountyTxt = parseInt(bounty.wood||0,10) + ' Odun, ' + parseInt(bounty.clay||0,10) + ' Tuğla, ' + parseInt(bounty.iron||0,10) + ' Demir, ' + parseInt(bounty.crop||0,10) + ' Tahıl';
                            var dmgList = [];
                            if (Array.isArray(dd.extraModules)) {
                                dd.extraModules.forEach(function(em){
                                    if (em.name === 'damage' && em.body) {
                                        dmgList.push('Bina #' + escHtml(em.body.buildingType||'?') + ': Seviye ' + escHtml(em.body.buildingOriginalLevel||'?') + ' &rarr; ' + escHtml(em.body.buildingFinalLevel||'?'));
                                    }
                                });
                            }
                            bodyEl.innerHTML =
                                '<div class="row g-3 mb-3">' +
                                  '<div class="col-md-6"><div class="p-2 border rounded bg-white"><strong>Saldıran:</strong> ' + escHtml(sd.playerName||'?') + ' (' + escHtml(sd.villageName||'') + ')<br><span class="small text-secondary">Kayıp: ' + fmtTroops(ms.lostTroops) + '</span></div></div>' +
                                  '<div class="col-md-6"><div class="p-2 border rounded bg-white"><strong>Savunan:</strong> ' + escHtml(td.playerName||'?') + ' (' + escHtml(td.villageName||'') + ')<br><span class="small text-secondary">Kayıp: ' + fmtTroops(mt.lostTroops) + '</span></div></div>' +
                                '</div>' +
                                '<div class="p-2 border rounded bg-white mb-3 small"><strong>Yağma:</strong> ' + bountyTxt + '<br><strong>Bina Hasarı:</strong> ' + (dmgList.length ? dmgList.join(' | ') : 'Yok') + '</div>' +
                                '<div class="fw-bold small mb-2">İade / Telafi Seçenekleri (Çift işlem korumalı)</div>' +
                                '<div class="form-check"><input class="form-check-input" type="checkbox" name="rb_scopes[]" value="attacker_troops" id="rbScAtk" '+(done.attacker_troops?'disabled':'')+'><label class="form-check-label small" for="rbScAtk">Saldıran kayıp askerlerini geri ver '+(done.attacker_troops?'<span class="badge bg-success">İade Edildi</span>':'')+'</label></div>' +
                                '<div class="form-check"><input class="form-check-input" type="checkbox" name="rb_scopes[]" value="defender_troops" id="rbScDef" '+(done.defender_troops?'disabled':'')+'><label class="form-check-label small" for="rbScDef">Savunan kayıp askerlerini geri ver '+(done.defender_troops?'<span class="badge bg-success">İade Edildi</span>':'')+'</label></div>' +
                                '<div class="form-check"><input class="form-check-input" type="checkbox" name="rb_scopes[]" value="loot" id="rbScLoot" '+(done.loot?'disabled':'')+'><label class="form-check-label small" for="rbScLoot">Yağmalanan hammaddeyi savunan köye iade et '+(done.loot?'<span class="badge bg-success">İade Edildi</span>':'')+'</label></div>' +
                                '<div class="form-check"><input class="form-check-input" type="checkbox" name="rb_scopes[]" value="buildings" id="rbScBld" '+(done.buildings?'disabled':'')+'><label class="form-check-label small" for="rbScBld">Yıkılan / hasar gören bina seviyelerini geri yükle '+(done.buildings?'<span class="badge bg-success">İade Edildi</span>':'')+'</label></div>';
                        }).catch(function(){
                            bodyEl.innerHTML = '<div class="alert alert-danger">İstek sırasında hata oluştu.</div>';
                        });
                }
                </script>

            <!-- TAB: RESET -->
            <?php elseif ($tab === 'reset'): ?>
                <div class="card border-danger">
                    <div class="card-header bg-danger text-white">
                        <i class="fa-solid fa-triangle-exclamation me-2"></i>TEHLİKELİ BÖLGE: Oyun Dünyasını Sıfırlama
                    </div>
                    <div class="card-body">
                        <h4 class="text-danger fw-bold">Dikkat: Bu işlem geri alınamaz!</h4>
                        <p class="text-secondary">
                            Oyun dünyasını sıfırladığınızda şu işlemler gerçekleşir:
                        </p>
                        <ul class="text-secondary">
                            <li>Bu sunucuya ait tüm oyuncular, köyler, binalar, inşaat/asker kuyrukları, birlikler, kahramanlar ve eşyalar silinir.</li>
                            <li>Krallıklar, diplomasi, açık artırmalar, raporlar, mesajlar/sohbet odaları, görevler, etkinlik ilerlemeleri ve bu dünyaya ait ortak/temsilci (dual/sitter) bağları temizlenir.</li>
                            <li>Dünya haritası, vahalar ve Dünya Harikası alanları sıfırdan yeniden üretilir; bitiş (`ended`), WW çıkış (`ww_spawned`), Natar ve bakım/barış bayrakları sıfırlanır.</li>
                            <li>Sunucu başlangıç tarihi şimdiki zamana ayarlanır. <strong class="text-light">Lobi hesapları, Altın bakiyeleri, Şöhretler Salonu ve havale kayıtları korunur.</strong></li>
                        </ul>

                        <hr class="border-secondary my-4">

                        <form id="resetWorldForm" method="POST" action="actions.php">
                            <input type="hidden" name="sid" value="<?= $sid ?>">
                            <input type="hidden" name="action" value="reset_world">
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" id="confirmReset" required>
                                <label class="form-check-label fw-bold text-danger" for="confirmReset">
                                    Tüm verilerin kalıcı olarak silineceğini ve haritanın yeniden kurulacağını onaylıyorum.
                                </label>
                            </div>
                            <button type="button" class="btn btn-danger px-4 py-2 fw-bold" onclick="var cb=document.getElementById('confirmReset'); if(!cb.checked){ cb.reportValidity(); return; } new bootstrap.Modal(document.getElementById('resetWorldConfirmModal')).show();">
                                <i class="fa-solid fa-trash-can me-2"></i>Dünyayı Sıfırla ve Haritayı Baştan Üret
                            </button>
                        </form>
                        <div class="modal fade" id="resetWorldConfirmModal" tabindex="-1">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content bg-dark">
                                    <div class="modal-header">
                                        <h5 class="modal-title text-danger fw-bold"><i class="fa-solid fa-triangle-exclamation me-2"></i>SON UYARI</h5>
                                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <p class="fw-bold text-danger mb-2">SON UYARI: Bu oyun dünyasındaki HER ŞEY silinecek ve harita yeniden üretilecektir. Onaylıyor musunuz?</p>
                                        <div class="small text-secondary">Bu işlem geri alınamaz. Tüm köyler, oyuncular, birlikler ve harita verileri sıfırlanacaktır.</div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">İptal</button>
                                        <button type="button" class="btn btn-danger btn-sm fw-bold" onclick="document.getElementById('resetWorldForm').submit();"><i class="fa-solid fa-trash-can me-1"></i>Evet, Her Şeyi Sil ve Sıfırla</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Bootstrap 5 JS Bundle -->
<script src="http://cdn.localtest.me/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<div id="adminNotifToasts" style="position:fixed;bottom:18px;right:18px;z-index:9999;display:flex;flex-direction:column;gap:8px;max-width:340px;"></div>
<script>
(function() {
    var lastTkId = <?= (int)$latestTicketId ?>;
    var lastRpId = <?= (int)$latestReportId ?>;
    function showAdminToast(title, msg, url) {
        var box = document.getElementById('adminNotifToasts');
        if (!box) return;
        var el = document.createElement('div');
        el.style.cssText = 'background:#ffffff;border:1px solid #b8b2a9;border-left:4px solid #a5c400;border-radius:3px;padding:10px 14px;box-shadow:0 4px 16px rgba(0,0,0,0.25);color:#463f39;font-size:12.5px;cursor:pointer;';
        el.innerHTML = '<div style="font-weight:800;margin-bottom:3px;"><i class="fa-solid fa-bell" style="color:#799000;margin-right:6px;"></i>' + title + '</div><div>' + msg + '</div>';
        el.onclick = function() { location.href = url; };
        box.appendChild(el);
        setTimeout(function() { if (el.parentNode) el.parentNode.removeChild(el); }, 8000);
    }
    setInterval(function() {
        fetch('index.php?sid=<?= (int)$sid ?>&ajax_notif=1')
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (!d) return;
                var tb = document.getElementById('navTicketBadge');
                if (tb) { tb.textContent = d.open_tickets; tb.classList.toggle('d-none', !(d.open_tickets > 0)); }
                var rb = document.getElementById('navReportBadge');
                if (rb) { rb.textContent = d.open_reports; rb.classList.toggle('d-none', !(d.open_reports > 0)); }
                if (d.latest_ticket_id > lastTkId) {
                    lastTkId = d.latest_ticket_id;
                    showAdminToast('Yeni Destek Talebi!', 'Yeni bir ticket (# ' + d.latest_ticket_id + ') geldi. Görüntülemek için tıklayın.', 'index.php?sid=<?= (int)$sid ?>&tab=community&sub=help');
                }
                if (d.latest_report_id > lastRpId) {
                    lastRpId = d.latest_report_id;
                    showAdminToast('Yeni Sohbet Bildirimi!', 'Yeni bir sohbet şikayeti (# ' + d.latest_report_id + ') geldi. Görüntülemek için tıklayın.', 'index.php?sid=<?= (int)$sid ?>&tab=community&sub=reports');
                }
            }).catch(function() {});
    }, 15000);
})();
</script>
<?php if ($adminLang !== 'tr' && !empty($adminDict)): ?>
<script>
(function() {
    var dict = <?php echo json_encode($adminDict, JSON_UNESCAPED_UNICODE); ?>;
    if (!dict) return;
    if (dict[document.title]) document.title = dict[document.title];

    var keys = Object.keys(dict).sort(function(a, b) { return b.length - a.length; });
    function translateText(str) {
        if (!str || !str.trim()) return str;
        var trimmed = str.trim();
        if (Object.prototype.hasOwnProperty.call(dict, trimmed)) {
            return str.replace(trimmed, dict[trimmed]);
        }
        var out = str;
        for (var i = 0; i < keys.length; i++) {
            var k = keys[i];
            if (k.length >= 6 && out.indexOf(k) !== -1) {
                out = out.split(k).join(dict[k]);
            }
        }
        return out;
    }

    var skipTags = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1, CODE: 1, PRE: 1 };
    var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, {
        acceptNode: function(node) {
            var p = node.parentNode;
            while (p && p !== document.body) {
                if (skipTags[p.tagName]) return NodeFilter.FILTER_REJECT;
                p = p.parentNode;
            }
            return node.nodeValue && node.nodeValue.trim() ? NodeFilter.FILTER_ACCEPT : NodeFilter.FILTER_SKIP;
        }
    });
    var nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach(function(n) {
        var next = translateText(n.nodeValue);
        if (next !== n.nodeValue) n.nodeValue = next;
    });

    document.querySelectorAll('[placeholder], [title]').forEach(function(el) {
        var ph = el.getAttribute('placeholder');
        if (ph && dict[ph.trim()]) el.setAttribute('placeholder', dict[ph.trim()]);
        var ti = el.getAttribute('title');
        if (ti && dict[ti.trim()]) el.setAttribute('title', dict[ti.trim()]);
    });
})();
</script>
<?php endif; ?>
</body>
</html>
