<?php
include_once __DIR__ . "/../config.php";
require_once __DIR__ . "/../cdn/lang_helper.php";

$settingsFile = dirname(__FILE__) . '/../site_settings.json';
$siteSettings = [];
if (file_exists($settingsFile)) {
    $siteSettings = json_decode(file_get_contents($settingsFile), true) ?: [];
}

// Multi-language support
$rawLang = '';
if (isset($_GET['lang']) && preg_match('/^[a-z]{2,5}$/', $_GET['lang'])) {
    $rawLang = strtolower($_GET['lang']);
} elseif (!empty($_SERVER['REQUEST_URI'])) {
    $path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
    if (preg_match('/^[a-z]{2,5}$/i', $path)) {
        $rawLang = strtolower($path);
    }
}
if (!$rawLang && isset($_COOKIE['lobby_lang']) && preg_match('/^[a-z]{2,5}$/', $_COOKIE['lobby_lang'])) {
    $rawLang = strtolower($_COOKIE['lobby_lang']);
} elseif (!$rawLang && isset($_COOKIE['language']) && preg_match('/^[a-z]{2,5}$/', $_COOKIE['language'])) {
    $rawLang = strtolower($_COOKIE['language']);
} elseif (!$rawLang && isset($_COOKIE['s1_lang']) && preg_match('/^[a-z]{2,5}$/', $_COOKIE['s1_lang'])) {
    $rawLang = strtolower($_COOKIE['s1_lang']);
}

$translations = [
    'tr' => [
        'browser_game' => 'TARAYICI OYUNU',
        'start_game' => 'OYUNA BAŞLA',
        'have_account' => 'Zaten bir hesabın var mı?',
        'login' => 'Giriş Yap',
        'choose_path' => 'Yolunu Seç',
        'help_center' => 'Yardım Merkezi',
        'forum' => 'Forum',
        'wiki' => 'Wiki',
        'also_from_travian' => 'Travian Games Diğer Oyunlar',
        'imprint' => 'Künye',
        'rules' => 'Oyun Kuralları',
        'terms' => 'Kullanım Koşulları',
        'privacy' => 'Gizlilik Politikası',
        'copyright' => '© ' . date('Y') . ' Travian Games GmbH. Tüm hakları saklıdır.',

        // gameDescription
        'game_desc_title_1' => 'EŞSİZ İMPARATORLUĞUNUZU',
        'game_desc_title_2' => 'KURUN',
        'game_desc_subtitle' => 'Travian Kingdoms, tarayıcınız için en iyi çok oyunculu strateji oyunlarından biridir!',
        'game_desc_bullet1' => 'Krallığınızı yönetin',
        'game_desc_bullet2' => 'Etkinizi genişletin',
        'game_desc_bullet3' => 'Diplomatik becerilerinizi kullanın',
        'game_desc_bullet4' => 'Dünya Harikasını fethedin ve kazanın',
        'learn_more' => 'Daha fazla bilgi',
        'timeline_header' => 'TRAVIAN KINGDOMS\'TA SİZİ NELERİN BEKLEDİĞİNİ GÖRÜN!',
        'timeline_desc' => '6 ay süren bir oyun turuna katılın ve elinizden gelenin en iyisini yapın – yalnızca en güçlüler zirveye ulaşabilir.',
        'step1_title' => 'Oyun başlangıcı',
        'step1_text' => 'Travian Kingdoms dünyasını keşfedin. Yolculuğunuz sizi güce ve zafere ulaştırsın!',
        'step2_title' => 'İkinci köy',
        'step2_text' => 'İkinci köyünüzü kurun ve imparatorluğunuzun ilk aşamalarında etkinizi genişletin.',
        'step3_title' => 'İlk şehir',
        'step3_text' => 'Köylerinizi güçlendirin. Seçim sizin: Onları kudretli şehirlere dönüştürün veya birçok köyle sayıca gücünüzü artırın.',
        'step4_title' => 'Mancınıklar ve fetih',
        'step4_text' => 'Savaş yaklaşıyor – birliklerinizi eğitin ve imparatorluğunuzu savunmaya hazır olun!',
        'step5_title' => 'Hazineler uğruna savaş',
        'step5_text' => 'Değerli hazineler krallığınızın yükselişine ve çöküşüne karar verecek – mümkün olduğunca çok toplayın ve onları koruyun!',
        'step6_title' => 'Natarlar ve Dünya Harikaları',
        'step6_text' => 'Gizemli Natar kabilesi ve onlarla birlikte yedi Dünya Harikası ortaya çıkacak – kazanmak için onları fethedin ve geliştirin!',
        'step7_title' => 'Oyun sonu',
        'step7_text' => 'Göreviniz Dünya Harikasını tamamlamak olacak! Yalnızca en güçlü krallıklar bunu başarabilir ve böylece Travian dünyasına hükmedebilir!',
        'timeline_protection' => 'Çaylak koruması',
        'timeline_today' => 'Bugün',
        'timeline_1week' => '1 hafta',
        'timeline_2months' => '2 ay',
        'timeline_3months' => '3 ay',
        'timeline_4months' => '4 ay',
        'timeline_5months' => '5 ay',
        'timeline_6months' => '6 ay',

        // screenshots
        'screenshots_headline' => 'KRALLIĞINIZI YÖNETİN',
        'screenshot1_headline' => 'KRALLIĞINIZI YÖNETİN',
        'screenshot1_text' => 'Hammadde toplayın, haraçları tahsil edin ve diğer oyuncularla ticaret yapın.',
        'screenshot2_headline' => 'İMPARATORLUĞUNUZU GELİŞTİRİN',
        'screenshot2_text' => 'Köylerinizi şehirlere yükseltin, ordunuzu güçlendirin ve halkınızı mutlu etmek için kutlamalar düzenleyin.',
        'screenshot3_headline' => 'ETKİNİZİ GENİŞLETİN',
        'screenshot3_text' => 'Krallıklar kurun, haydutlara saldırın ve hazineleri ele geçirin.',

        // startNow
        'startnow_header' => 'ZAFERİ YAŞAYIN',
        'startnow_p1' => 'Travian Kingdoms antik bir dünyada geçmektedir.',
        'startnow_p2' => 'Yerel bir kabilenin lideri olarak göreviniz, halkınız için daha iyi bir gelecek inşa etmektir.',
        'startnow_p3' => 'Kral veya vali olmayı seçin ve hammadde, ordu ve toprak kontrolünü sağlamak için diğer oyuncularla stratejinizi koordine edin.',
        'startnow_p4' => 'Yalnızca az sayıda kişi dünyayı yönetecek kadar hayatta kalabilir.',
        'startnow_question' => 'Onlardan biri olabilecek misiniz?',

        // tribeSelection
        'tribe_gaul' => 'Galyalılar',
        'tribe_teuton' => 'Cermenler',
        'tribe_roman' => 'Romalılar',
        'gaul_bullet1' => 'Yeni başlayanlar için çok uygundur',
        'gaul_bullet2' => 'Savunmada çok güçlüdür',
        'gaul_bullet3' => 'Hızlı ve etkili süvariler',
        'teuton_bullet1' => 'Aktif, savaşçı oyuncular için',
        'teuton_bullet2' => 'Çok güçlü saldırı gücü',
        'teuton_bullet3' => 'Ekonomik piyadeler',
        'roman_bullet1' => 'Deneyimli stratejistler için',
        'roman_bullet2' => 'Çok güçlü askeri birlikler',
        'roman_bullet3' => 'Uzun ve maliyetli eğitim',
        'select_tribe' => 'Kabile seç',
        'server_label' => 'Sunucu:',
        'gameworld_menu' => 'Oyun dünyası menüsü',
        'recommended' => 'Tavsiye Edilen',
        'other_servers' => 'Diğer oyun sunucuları',
        'days' => 'Gün',
    ],
    'en' => [
        'browser_game' => 'BROWSER GAME',
        'start_game' => 'START GAME',
        'have_account' => 'Already have an account?',
        'login' => 'Login',
        'choose_path' => 'Choose your path',
        'help_center' => 'Help Center',
        'forum' => 'Forum',
        'wiki' => 'Wiki',
        'also_from_travian' => 'Also from Travian',
        'imprint' => 'Imprint',
        'rules' => 'Game rules',
        'terms' => 'Terms and Conditions',
        'privacy' => 'Privacy Policy',
        'copyright' => '© ' . date('Y') . ' Travian Games GmbH. All rights reserved.',

        // gameDescription
        'game_desc_title_1' => 'BUILD YOUR',
        'game_desc_title_2' => 'ULTIMATE EMPIRE',
        'game_desc_subtitle' => 'Travian Kingdoms is one of the best multi-player strategy games for your browser!',
        'game_desc_bullet1' => 'Rule over your kingdom',
        'game_desc_bullet2' => 'Expand your influence',
        'game_desc_bullet3' => 'Use your diplomatic skills',
        'game_desc_bullet4' => 'Conquer the Wonder of the World and win',
        'learn_more' => 'Learn more',
        'timeline_header' => 'SEE WHAT LIES AHEAD IN TRAVIAN KINGDOMS!',
        'timeline_desc' => 'Join a game round lasting 6 months and try your best – only the strongest will make it to the top.',
        'step1_title' => 'Game start',
        'step1_text' => 'Discover the world of Travian Kingdoms. May your journey lead you to power and glory!',
        'step2_title' => 'Second village',
        'step2_text' => 'Found your second village and expand your influence in the early stages of your empire.',
        'step3_title' => 'First city',
        'step3_text' => 'Empower your villages. The choice is yours: Convert them into mighty cities or grow your strength in numbers with many villages.',
        'step4_title' => 'Catapults and conquering',
        'step4_text' => 'War is coming – train your troops and be prepared to defend your empire!',
        'step5_title' => 'War over treasures',
        'step5_text' => 'Valuable treasures will decide over the rise and fall of your kingdom – collect as many as possible and protect them!',
        'step6_title' => 'Natars and Wonders of the World',
        'step6_text' => 'The mysterious Natar tribe will appear and with them, the seven Wonders of the World – conquer and upgrade them to win!',
        'step7_title' => 'Game end',
        'step7_text' => 'Your task will be to complete the Wonder of the World! Only the most powerful kingdoms can achieve this and thereby dominate the world of Travian!',
        'timeline_protection' => 'Beginner\'s protection',
        'timeline_today' => 'Today',
        'timeline_1week' => '1 week',
        'timeline_2months' => '2 months',
        'timeline_3months' => '3 months',
        'timeline_4months' => '4 months',
        'timeline_5months' => '5 months',
        'timeline_6months' => '6 months',

        // screenshots
        'screenshots_headline' => 'RULE OVER YOUR KINGDOM',
        'screenshot1_headline' => 'RULE OVER YOUR KINGDOM',
        'screenshot1_text' => 'Gather resources, collect tributes and trade with other players.',
        'screenshot2_headline' => 'BUILD UP YOUR EMPIRE',
        'screenshot2_text' => 'Upgrade your villages to cities, improve your army and hold celebrations to keep your citizens happy.',
        'screenshot3_headline' => 'EXPAND YOUR INFLUENCE',
        'screenshot3_text' => 'Forge kingdoms, attack robbers and steal treasures.',

        // startNow
        'startnow_header' => 'EXPERIENCE THE GLORY',
        'startnow_p1' => 'Travian Kingdoms takes place in an ancient world.',
        'startnow_p2' => 'As the leader of a local tribe, your mission is to create a better future for your people.',
        'startnow_p3' => 'Choose to be either king or governor and coordinate your strategy with other players to control resources, armies and territory.',
        'startnow_p4' => 'Only few will survive long enough to rule the world.',
        'startnow_question' => 'Will you be one of them?',

        // tribeSelection
        'tribe_gaul' => 'Gaul',
        'tribe_teuton' => 'Teuton',
        'tribe_roman' => 'Roman',
        'gaul_bullet1' => 'Very suitable for beginners',
        'gaul_bullet2' => 'Very strong in defense',
        'gaul_bullet3' => 'Efficient and fast cavalry',
        'teuton_bullet1' => 'For active, warlike players',
        'teuton_bullet2' => 'Very strong attack',
        'teuton_bullet3' => 'Cheap infantry',
        'roman_bullet1' => 'For experienced strategists',
        'roman_bullet2' => 'Very strong troops',
        'roman_bullet3' => 'Long and expensive training',
        'select_tribe' => 'Select tribe',
        'server_label' => 'Server:',
        'gameworld_menu' => 'Game world menu',
        'recommended' => 'Recommended',
        'other_servers' => 'Other game servers',
        'days' => 'Days',
    ]
];

if ($rawLang === 'tr') {
    $langCode = 'tr';
} elseif (!empty($rawLang) && isset($translations[$rawLang])) {
    $langCode = $rawLang;
} elseif (!empty($rawLang)) {
    $langCode = 'en';
} else {
    $langCode = 'tr'; // default
}
tk_set_lang_cookies($rawLang ?: $langCode);

$t = $translations[$langCode] ?? $translations['en'];

$siteTitle = $siteSettings['site_title'] ?? 'Travian Kingdoms';
$siteDesc = $siteSettings['site_description'] ?? 'Play the free browser game Travian Kingdoms. Build up your village, train an army, choose your tribe and play against thousands of other players.';
$siteKeywords = $siteSettings['site_keywords'] ?? 'travian, kingdoms, strategy, free, browser, online, game, browsergame, ancient, mmo, massively multiplayer, f2p, play, team based';
$favicon = $siteSettings['favicon'] ?? '/favicon.ico';
$homepageLogo = $siteSettings['homepage_logo'] ?? '';
$heroCaption = (!empty($siteSettings['hero_caption']) && $siteSettings['hero_caption'] !== 'BROWSER GAME') ? $siteSettings['hero_caption'] : $t['browser_game'];
?>
<!DOCTYPE html>
<html class="desktop ">
    <head>
        <meta charset="UTF-8">
        <title><?= htmlspecialchars($siteTitle) ?></title>

        <meta name="viewport" content="initial-scale=1, maximum-scale=1, user-scalable=no, width=device-width">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="mobile-web-app-capable" content="yes">

        <link rel="canonical" href="<?= htmlspecialchars($index_url) ?>" />

        <link rel="stylesheet" href="<?php echo $cdn_url; ?>startpage/live/css/ltr/default.css?h=5983f3e6e809544d105622c382f084bb"/>
        <script src="<?php echo $cdn_url; ?>startpage/live/js/startpage.min.js?h=8a985fc85d058694fb730f85f5a0b302" type="text/javascript"></script>

        <!-- apple related favicons and settings -->
        <meta name="apple-mobile-web-app-capable" content="yes">
        <link rel="apple-touch-icon" sizes="57x57" href="/img/favicons/apple-touch-icon-57x57.png?v=2">
        <link rel="apple-touch-icon" sizes="60x60" href="/img/favicons/apple-touch-icon-60x60.png?v=2">
        <link rel="apple-touch-icon" sizes="72x72" href="/img/favicons/apple-touch-icon-72x72.png?v=2">
        <link rel="apple-touch-icon" sizes="76x76" href="/img/favicons/apple-touch-icon-76x76.png?v=2">
        <link rel="apple-touch-icon" sizes="114x114" href="/img/favicons/apple-touch-icon-114x114.png?v=2">
        <link rel="apple-touch-icon" sizes="120x120" href="/img/favicons/apple-touch-icon-120x120.png?v=2">
        <link rel="apple-touch-icon" sizes="144x144" href="/img/favicons/apple-touch-icon-144x144.png?v=2">
        <link rel="apple-touch-icon" sizes="152x152" href="/img/favicons/apple-touch-icon-152x152.png?v=2">
        <link rel="apple-touch-icon" sizes="180x180" href="/img/favicons/apple-touch-icon-180x180.png?v=2">
        <link rel="mask-icon" href="/img/favicons/safari-pinned-tab.svg?v=2" color="#5bbad5">

        <!-- android related favicons and settings -->
        <link rel="manifest" href="/img/favicons/manifest.json?v=2">
        <meta name="theme-color" content="#7DA100">

        <!-- windows phone related favicons and settings -->
        <meta name="msapplication-tap-highlight" content="no"/>
        <meta name="msapplication-config" content="/img/favicons/browserconfig.xml?v=2"/>
        <meta name="application-name" content="Travian Kingdoms"/>
        <meta name="msapplication-TileColor" content="#da532c"/>
        <meta name="msapplication-TileImage" content="/img/favicons/mstile-144x144.png?v=2"/>

        <!-- normal favicons -->
        <link rel="icon" type="image/x-icon" href="<?= htmlspecialchars($favicon) ?>">
        <link rel="shortcut icon" href="<?= htmlspecialchars($favicon) ?>">
        <link rel="icon" type="image/png" href="<?= htmlspecialchars($favicon) ?>" sizes="32x32">

        <?php if (!empty($homepageLogo)): ?>
        <style>
            .logoBox .tkIcon-travianKingdoms {
                background-image: url('<?= htmlspecialchars($homepageLogo) ?>') !important;
                background-position: center !important;
                background-size: contain !important;
                width: 220px !important;
                height: 65px !important;
                display: inline-block !important;
            }
            .logoBox {
                width: auto !important;
                min-width: 220px !important;
            }
        </style>
        <?php endif; ?>

        <!-- mellon -->
        <link rel="dns-prefetch" href="<?= htmlspecialchars(rtrim($mellon_url, '/')) ?>">
        <link rel="stylesheet" href="<?php echo $mellon_url; ?>tk/fenster-css.css" />
        <script src="<?php echo $mellon_url; ?>tk/fenster-js.js" type="text/javascript"></script>
        <script src="<?php echo $mellon_url; ?>tk/sdk-js.js" type="text/javascript"></script>
        <script type="text/javascript">
            var mellonStyles = {
                default: '<?php echo $cdn_url; ?>startpage/live/css/ltr/mellonDialogue.css?c1a17c184e69463ac3690af497880e83',
                signup: {
                    'A': '<?php echo $cdn_url; ?>startpage/live/css/ltr/mellonDialogueSignupA.css?5ab1d3a3e7eda3e1b17b829db285595c',
                    'B': '<?php echo $cdn_url; ?>startpage/live/css/ltr/mellonDialogueSignupB.css?87a62ddefc41b314f01cf521280685d5',
                    'C': '<?php echo $cdn_url; ?>startpage/live/css/ltr/mellonDialogueSignupC.css?975c395df6a5b0ce0a003b529ca1f80c'
                }
            };
            var mellonLangMap = {
                'tr': { country: 'tr', instance: 'portal-tr', lang: 'tr_TR' },
                'de': { country: 'de', instance: 'portal-de', lang: 'de_DE' },
                'ru': { country: 'ru', instance: 'portal-ru', lang: 'ru_RU' },
                'th': { country: 'th', instance: 'portal-th', lang: 'th_TH' },
                'en': { country: 'us', instance: 'portal-us', lang: 'en_US' }
            };
            var curMellon = mellonLangMap['<?= $langCode ?>'] || mellonLangMap['en'];
            var mellonUrl = new MellonUrl('<?php echo $mellon_url; ?>');
            var mellonConfig = {
                url: mellonUrl.getBase(),
                application: {
                    id: 'travian-ks',
                    countryId: curMellon.country,
                    instanceId: curMellon.instance,
                    languageId: curMellon.lang,
                    styles: mellonStyles['A']
                },
                mellon: {
                    cookie: {
                        domain: '.<?php echo $domain; ?>'
                    }
                }
            };

        </script>
        <!-- /mellon -->

        <script type="text/javascript">
            Startpage['lang'] = '<?= ($langCode === "tr") ? "tr" : "com" ?>';
            Startpage['direction'] = 'ltr';
            Startpage['deviceType'] = 'desktop';
            Startpage['config'] = {lobbyUrl: '<?php echo $lobby_url; ?>'};
            setHeaderVersion('4');
            setSignUpVersion('0');
            window.loggedIn = false;
        </script>
    </head>
    <body>

        <!-- mellon -->
        <div id="mellonModal" class="jqFensterModal">
            <div class="jqFensterModalContent"></div>
        </div>
        <!-- /mellon -->

        <div class="page main">
            <div class="topBarBackground"></div>
            <div class="topBar">
                <div class="topBarContent jsHeaderFullWidth">
                    <div class="languageContainer" id="languageContainer">
                        <?php
                            $langJsonFile = dirname(__FILE__) . '/../languages.json';
                            $langJsonData = file_exists($langJsonFile) ? (json_decode(@file_get_contents($langJsonFile), true) ?: []) : [];
                            $sysLangs = [];
                            foreach (($langJsonData['languages'] ?? []) as $lk => $lv) {
                                if (!empty($lv['enabled'])) {
                                    $sysLangs[$lk] = $lv['name'] ?? strtoupper($lk);
                                }
                            }
                            if (empty($sysLangs)) {
                                $sysLangs = ['tr' => 'Türkçe'];
                            }
                            $flagMap = ['en' => 'gb', 'us' => 'us', 'tr' => 'tr', 'de' => 'de', 'fr' => 'fr', 'ru' => 'ru', 'it' => 'it', 'es' => 'es', 'pt' => 'pt', 'pl' => 'pl', 'nl' => 'nl', 'cz' => 'cz', 'hu' => 'hu', 'dk' => 'dk', 'se' => 'se', 'no' => 'no', 'fi' => 'fi', 'ae' => 'ae', 'th' => 'th'];
                            $curLangName = $sysLangs[$langCode] ?? reset($sysLangs);
                            $curFlagCls = $flagMap[$langCode] ?? $langCode;
                        ?>
                        <div class="dropdown" data-track-content data-content-name="Header" data-content-piece="Language">
                            <div class="dropdownButton" data-toggle="dropdown">
                                <div class="selectedLanguage"><?= htmlspecialchars($curLangName) ?></div>
                                <i class="languageFlag <?= htmlspecialchars($curFlagCls) ?>"></i>
                                <div class="verticalDivider"></div>
                                <span class="tkIcon caret"></span>
                            </div>
                            <div class="dropdownContainer">
                                <ul class="dropdown-menu">
                                    <?php foreach ($sysLangs as $lk => $lname):
                                        $fcls = $flagMap[$lk] ?? $lk;
                                    ?>
                                    <li class="dropdownLang" data-lang="<?= htmlspecialchars($lk) ?>">
                                        <i class="languageFlag <?= htmlspecialchars($fcls) ?>"></i>
                                        <span class="dropdownLangText"><?= htmlspecialchars($lname) ?></span>
                                    </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    </div>
                    <div class="loginButtonContainer" id="loginButtonContainer" style="z-index:9999;" data-track-content data-content-name="Header" data-content-piece="Login">
                        <div class="haveAnAccountContainer"><?= htmlspecialchars($t['have_account']) ?></div>
                        <div style="display:inline-flex;align-items:center;gap:8px;white-space:nowrap;position:relative;z-index:9999;">
                            <a href="guest.php" style="display:inline-block;padding:7px 18px;background:linear-gradient(180deg,#ffffff 0%,#e8e5e1 50%,#c8c2b9 100%);border:1px solid #9a9389;border-radius:3px;color:#463f39;font-weight:700;font-size:13px;text-decoration:none;text-shadow:0 1px 0 #fff;box-shadow:inset 0 0 0 1px #fff,0 3px 8px rgba(0,0,0,0.35);cursor:pointer;pointer-events:all;position:relative;z-index:9999;">
                                <?= ($langCode ?? 'tr') === 'tr' ? 'Misafir Girişi' : 'Guest Login' ?>
                            </a>
                            <a data-mellon-iframe-url="/authentication/login" id="loginButton" data-selector="#mellonModal" class="jqFenster" style="display:inline-block;">
                                <button><span><?= htmlspecialchars($t['login']) ?></span></button>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="topCaption">
                <div class="trapezoidalOrnament onBottom"></div>
                <div class="text"><?= htmlspecialchars($heroCaption) ?></div>
            </div>
            <div class="logoContainer jsHeaderFullWidth">
                <div class="logoCaption jsHeaderFullWidth">
                    <div class="trapezoidalOrnament onBottom"></div>
                    <div class="text"><?= htmlspecialchars($heroCaption) ?></div>
                </div>
                <div class="logoBox">
                    <i class="tkIcon tkIcon-travianKingdoms"></i>
                    <div class="trapezoidalOrnament onBottom"></div>
                </div>
            </div>			<div class="header">
                <div class="topWrapper">
                    <div class="topArea jsHeaderFullWidth"></div>
                    <div class="topImage layerBack jsHeaderFullWidth"></div>
                    <div class="topImage layerMiddle"></div>
                    <div class="topImage layerFront jsHeaderFullWidth"></div>
                </div>
                <div class="headerBgVideoContainer">
                    <video class="headerBgVideo" src="<?php echo $cdn_url; ?>startpage/live/img/ltr/header_animation_1920x1080.mp4" poster="<?php echo $cdn_url; ?>startpage/live/img/ltr/header_animation_1920x1080_poster.jpg" type="video/mp4" loop autoplay muted autobuffer playsinline></video>
                </div>
                <div class="playNowContainer jsHeaderFullWidth">
                    <div class="playButtonsContainer desktop ">
                        <div class="playNowButton">
                            <div class="originalButton">
                                <div class="background"></div>
                                <div class="foreground">
                                    <div class="patternWrapper fromPatternWrapper topPatternWrapper">
                                        <div class="bgPattern">
                                            <div class="pattern"></div>
                                        </div>
                                    </div>
                                    <div class="patternWrapper toPatternWrapper topPatternWrapper">
                                        <div class="bgPattern">
                                            <div class="pattern"></div>
                                        </div>
                                    </div>
                                    <div class="patternWrapper fromPatternWrapper bottomPatternWrapper">
                                        <div class="bgPattern">
                                            <div class="pattern"></div>
                                        </div>
                                    </div>
                                    <div class="patternWrapper toPatternWrapper bottomPatternWrapper">
                                        <div class="bgPattern">
                                            <div class="pattern"></div>
                                        </div>
                                    </div>
                                    <button id="playNowButton" data-track-content data-content-name="Button" data-content-piece="PlayNow">
                                        <span><?= htmlspecialchars($t['start_game']) ?></span>
                                    </button>
                                </div>
                            </div>
                            <div class="abButton">
                                <div class="tkIcon tkIcon-kingdomsLogo kingdomsLogo"></div>
                                <div class="tkIcon buttonBackground"></div>
                                <button id="playNowButtonAb1" onclick="document.getElementById('playNowButton').click();" data-track-content data-content-name="Button" data-content-piece="PlayNow">
                                    <span><?= htmlspecialchars($t['start_game']) ?></span>
                                </button>
                                <div class="tkIcon tkIcon-playNowArrow playNowArrow"></div>
                            </div>

                        </div>
                        <a href="#play" onclick="document.getElementById('playNowButton').click();return false;" class="iosButton" data-track-content data-content-name="Button" data-content-piece="IOS">
                            <img src="/img/appStoreButtons/iOS/Download_on_the_App_Store_Badge_COM_135x40.svg">
                        </a>
                        <a class="androidButton" href="#play" onclick="document.getElementById('playNowButton').click();return false;" data-track-content data-content-name="Button" data-content-piece="Android">
                            <img alt="Get it on Google Play" src="/img/appStoreButtons/android/en-play-badge.png" />
                        </a>
                    </div>		<div class="registerNowFrame">
                        <div class="registerLogoContainer">
                            <div class="tkIcon tkIcon-kingdomsLogo kingdomsLogo"></div>
                        </div>
                        <div class="trapezoidalOrnament onTop"></div>
                        <div class="dialogueContainer">
                            <div class="kingdomEdge fromEdge"></div>
                            <div class="kingdomEdge toEdge"></div>
                            <div class="tkIcon tkIcon-registerNowBottom registerNowBottom"></div>
                        </div>
                    </div>
                </div>
                <div class="bottomBarContainer jsHeaderFullWidth">
                    <div class="bottomBar"></div>
                </div>
            </div>			<div class="bgWrapper">
                <div class="contentWrapper">
                    <div class="content">
                        <div class="contentArea gameDescription">
                            <h1><?= htmlspecialchars($t['game_desc_title_1']) ?><br> <?= htmlspecialchars($t['game_desc_title_2']) ?></h1>
                            <hr>
                            <h2><?= htmlspecialchars($t['game_desc_subtitle']) ?></h2>
                            <div data-track-content data-content-name="Content" data-content-piece="GameDescription"></div>
                            <ul>
                                <li><i class="tkIcon tkIcon-star"></i><?= htmlspecialchars($t['game_desc_bullet1']) ?></li>
                                <li><i class="tkIcon tkIcon-star"></i><?= htmlspecialchars($t['game_desc_bullet2']) ?></li>
                                <li><i class="tkIcon tkIcon-star"></i><?= htmlspecialchars($t['game_desc_bullet3']) ?></li>
                                <li><i class="tkIcon tkIcon-star"></i><?= htmlspecialchars($t['game_desc_bullet4']) ?></li>
                            </ul>
                            <i class="chieftain"></i>
                            <div id="TimeLineMoreButton" class="moreButton closed" data-track-content data-content-name="Content" data-content-piece="TimeLineMore">
                                <i class="tkIcon tkIcon-more"></i>
                                <span><?= htmlspecialchars($t['learn_more']) ?></span>
                            </div>
                            <div class="timelineContainer closed">
                                <div class="timelineHeader">
                                    <div class="headerText"><?= htmlspecialchars($t['timeline_header']) ?></div>
                                </div>
                                <div class="timelineContent">
                                    <div class="timelineDescription"><?= htmlspecialchars($t['timeline_desc']) ?></div>
                                    <div class="timelineBackground">
                                        <div class="stepCarousel">
                                            <div class="stepContainer step1 selected"><div class="stepFrame"><div class="textBox"><div class="headerContainer"><div class="headerContent"><span><?= htmlspecialchars($t['step1_title']) ?></span></div></div><div class="textContent"><?= htmlspecialchars($t['step1_text']) ?></div></div></div></div><div class="stepContainer step2"><div class="stepFrame"><div class="textBox"><div class="headerContainer"><div class="headerContent"><span><?= htmlspecialchars($t['step2_title']) ?></span></div></div><div class="textContent"><?= htmlspecialchars($t['step2_text']) ?></div></div></div></div><div class="stepContainer step3"><div class="stepFrame"><div class="textBox"><div class="headerContainer"><div class="headerContent"><span><?= htmlspecialchars($t['step3_title']) ?></span></div></div><div class="textContent"><?= htmlspecialchars($t['step3_text']) ?></div></div></div></div><div class="stepContainer step4"><div class="stepFrame"><div class="textBox"><div class="headerContainer"><div class="headerContent"><span><?= htmlspecialchars($t['step4_title']) ?></span></div></div><div class="textContent"><?= htmlspecialchars($t['step4_text']) ?></div></div></div></div><div class="stepContainer step5"><div class="stepFrame"><div class="textBox"><div class="headerContainer"><div class="headerContent"><span><?= htmlspecialchars($t['step5_title']) ?></span></div></div><div class="textContent"><?= htmlspecialchars($t['step5_text']) ?></div></div></div></div><div class="stepContainer step6"><div class="stepFrame"><div class="textBox"><div class="headerContainer"><div class="headerContent"><span><?= htmlspecialchars($t['step6_title']) ?></span></div></div><div class="textContent"><?= htmlspecialchars($t['step6_text']) ?></div></div></div></div><div class="stepContainer step7"><div class="stepFrame"><div class="textBox"><div class="headerContainer"><div class="headerContent"><span><?= htmlspecialchars($t['step7_title']) ?></span></div></div><div class="textContent"><?= htmlspecialchars($t['step7_text']) ?></div></div></div></div>			</div>
                                        <table class="stepTimeline transparent">
                                            <tr>
                                                <td>
                                                    <div class="stepButtonContainer step1 selected">
                                                        <div class="stepButton"></div>
                                                    </div>
                                                    <div class="protection">
                                                        <i class="tkIcon tkIcon-protection"></i>
                                                    </div>
                                                    <div class="tooltip"><?= htmlspecialchars($t['timeline_protection']) ?></div>
                                                </td>	<td>
                                                    <div class="stepButtonContainer step2">
                                                        <div class="stepButton"></div>
                                                    </div>
                                                </td>	<td>
                                                    <div class="stepButtonContainer step3">
                                                        <div class="stepButton"></div>
                                                    </div>
                                                </td>	<td>
                                                    <div class="stepButtonContainer step4">
                                                        <div class="stepButton"></div>
                                                    </div>
                                                </td>	<td>
                                                    <div class="stepButtonContainer step5">
                                                        <div class="stepButton"></div>
                                                    </div>
                                                </td>	<td>
                                                    <div class="stepButtonContainer step6">
                                                        <div class="stepButton"></div>
                                                    </div>
                                                </td>	<td>
                                                    <div class="stepButtonContainer step7">
                                                        <div class="stepButton"></div>
                                                    </div>
                                                </td>				</tr>
                                            <tr>
                                                <td class="step1 selected"><?= htmlspecialchars($t['timeline_today']) ?></td><td class="step2"><?= htmlspecialchars($t['timeline_1week']) ?></td><td class="step3"><?= htmlspecialchars($t['timeline_2months']) ?></td><td class="step4"><?= htmlspecialchars($t['timeline_3months']) ?></td><td class="step5"><?= htmlspecialchars($t['timeline_4months']) ?></td><td class="step6"><?= htmlspecialchars($t['timeline_5months']) ?></td><td class="step7"><?= htmlspecialchars($t['timeline_6months']) ?></td>				</tr>
                                        </table>
                                    </div>
                                </div>
                            </div>	</div>
                        <div class="contentArea screenshots">
                            <div class="contentHeader">
                                <div class="headerIcon"><i class="tkIcon tkIcon-crown"></i></div>
                                <span class="headerText jsScreenshotsHeadline"><?= htmlspecialchars($t['screenshots_headline']) ?></span>
                            </div>
                            <div class="carouselContainer">
                                <div id="screenshotCarousel" class="carousel slide" data-interval="false">
                                    <ol class="carousel-indicators">
                                        <li data-target="#screenshotCarousel" data-slide-to="0" class="active"><div class="carouselButton"></div></li><li data-target="#screenshotCarousel" data-slide-to="1" class=""><div class="carouselButton"></div></li><li data-target="#screenshotCarousel" data-slide-to="2" class=""><div class="carouselButton"></div></li>				</ol>
                                    <div class="carousel-inner" role="listbox">
                                        <div class="item active screenshot1"  data-track-content data-content-name="Screenshots" data-content-piece="Screenshot1"><span class="hiddenHeadline"><?= htmlspecialchars($t['screenshot1_headline']) ?></span><p><?= htmlspecialchars($t['screenshot1_text']) ?></p><img src="/img/screenshots/placeholder.png"/></div><div class="item  screenshot2"  data-track-content data-content-name="Screenshots" data-content-piece="Screenshot2"><span class="hiddenHeadline"><?= htmlspecialchars($t['screenshot2_headline']) ?></span><p><?= htmlspecialchars($t['screenshot2_text']) ?></p><img src="/img/screenshots/placeholder.png"/></div><div class="item  screenshot3"  data-track-content data-content-name="Screenshots" data-content-piece="Screenshot3"><span class="hiddenHeadline"><?= htmlspecialchars($t['screenshot3_headline']) ?></span><p><?= htmlspecialchars($t['screenshot3_text']) ?></p><img src="/img/screenshots/placeholder.png"/></div>				</div>
                                    <a class="left carousel-control" href="#screenshotCarousel" role="button" data-slide="prev">
                                        <span class="arrow" aria-hidden="true"></span>
                                    </a>
                                    <a class="right carousel-control" href="#screenshotCarousel" role="button" data-slide="next">
                                        <span class="arrow" aria-hidden="true"></span>
                                    </a>
                                </div>
                            </div>
                        </div>
                        <div class="contentArea startNow">
                            <div class="contentHeader">
                                <div class="headerIcon"><i class="tkIcon tkIcon-crown"></i></div>
                                <span class="headerText"><?= htmlspecialchars($t['startnow_header']) ?></span>
                            </div>
                            <div class="teaser">
                                <p><?= htmlspecialchars($t['startnow_p1']) ?></p>
                                <p><?= htmlspecialchars($t['startnow_p2']) ?></p>
                                <p><?= htmlspecialchars($t['startnow_p3']) ?></p>
                                <p>
                                    <?= htmlspecialchars($t['startnow_p4']) ?>				<span class="question"><?= htmlspecialchars($t['startnow_question']) ?></span>
                                </p>
                                <div data-track-content data-content-name="Content" data-content-piece="StartNow"></div>
                            </div>
                            <div class="playButtonsContainer desktop ">
                                <div class="playNowButton">
                                    <div class="originalButton">
                                        <div class="background"></div>
                                        <div class="foreground">
                                            <div class="patternWrapper fromPatternWrapper topPatternWrapper">
                                                <div class="bgPattern">
                                                    <div class="pattern"></div>
                                                </div>
                                            </div>
                                            <div class="patternWrapper toPatternWrapper topPatternWrapper">
                                                <div class="bgPattern">
                                                    <div class="pattern"></div>
                                                </div>
                                            </div>
                                            <div class="patternWrapper fromPatternWrapper bottomPatternWrapper">
                                                <div class="bgPattern">
                                                    <div class="pattern"></div>
                                                </div>
                                            </div>
                                            <div class="patternWrapper toPatternWrapper bottomPatternWrapper">
                                                <div class="bgPattern">
                                                    <div class="pattern"></div>
                                                </div>
                                            </div>
                                            <button id="playNowButtonBottom" onclick="document.getElementById('playNowButton').click();" data-track-content data-content-name="Button" data-content-piece="PlayNow">
                                                <span><?= htmlspecialchars($t['start_game']) ?></span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="abButton">
                                        <div class="tkIcon tkIcon-kingdomsLogo kingdomsLogo"></div>
                                        <div class="tkIcon buttonBackground"></div>
                                        <button id="playNowButtonAb2" onclick="document.getElementById('playNowButton').click();" data-track-content data-content-name="Button" data-content-piece="PlayNow">
                                            <span><?= htmlspecialchars($t['start_game']) ?></span>
                                        </button>
                                        <div class="tkIcon tkIcon-playNowArrow playNowArrow"></div>
                                    </div>

                                </div>
                                <a href="#play" onclick="document.getElementById('playNowButton').click();return false;" class="iosButton" data-track-content data-content-name="Button" data-content-piece="IOS">
                                    <img src="/img/appStoreButtons/iOS/Download_on_the_App_Store_Badge_COM_135x40.svg">
                                </a>
                                <a class="androidButton" href="#play" onclick="document.getElementById('playNowButton').click();return false;" data-track-content data-content-name="Button" data-content-piece="Android">
                                    <img alt="Get it on Google Play" src="/img/appStoreButtons/android/en-play-badge.png" />
                                </a>
                            </div>	</div>
                    </div><div class="footer">
                        <div class="socialLinks">
                            <a href="<?= htmlspecialchars($siteSettings['social_blog'] ?? $index_url) ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="Blog" id="FooterBlogLink"><i class="tkIcon tkIcon-blog"></i></a>
                            <a href="<?= htmlspecialchars($siteSettings['social_youtube'] ?? 'https://www.youtube.com/channel/UCxG9JXDenoqVlR442cuwg4Q') ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="YoutTube" id="FooterYoutubeLink"><i class="tkIcon tkIcon-youTube"></i></a>
                            <a href="<?= htmlspecialchars($siteSettings['social_facebook'] ?? 'https://www.facebook.com/TravianKingdoms') ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="Facebook" id="FooterFacebookLink"><i class="tkIcon tkIcon-facebook"></i></a>
                            <a href="<?= htmlspecialchars($siteSettings['social_twitter'] ?? 'https://twitter.com/TravianKingdoms') ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="Twitter" id="FooterTwitterLink"><i class="tkIcon tkIcon-twitter"></i></a>
                            <?php if (!empty($siteSettings['social_discord'])): ?>
                                <a href="<?= htmlspecialchars($siteSettings['social_discord']) ?>" target="_blank" title="Discord" style="display:inline-block; vertical-align:top; margin:0 5px; color:#5865F2; font-size:26px;"><i class="fa-brands fa-discord"></i></a>
                            <?php endif; ?>
                        </div>
                        <div class="supportLinks">
                            <a href="<?= htmlspecialchars($siteSettings['help_center_url'] ?? $lobby_url) ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="HelpCenter" id="FooterHelpcenterLink">
                                <?= htmlspecialchars($t['help_center']) ?></a>
                            <a href="<?= htmlspecialchars($siteSettings['forum_url'] ?? $lobby_url) ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="Forum" id="FooterForumLink">
                                <?= htmlspecialchars($t['forum']) ?></a>
                            <a href="<?= htmlspecialchars($siteSettings['wiki_url'] ?? rtrim($index_url, '/') . '/legal.php?page=rules') ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="Wiki" id="FooterWikiLink">
                                <?= htmlspecialchars($t['wiki']) ?></a>
                        </div>
                        <div class="gameLinks">
                            <div class="caption"><?= htmlspecialchars((!empty($siteSettings['also_title']) && $siteSettings['also_title'] !== 'Also from Travian') ? $siteSettings['also_title'] : $t['also_from_travian']) ?></div>
                            <?php 
                            $alsoItems = $siteSettings['also_items'] ?? [
                                ['name' => 'Travian Kingdoms', 'url' => $lobby_url, 'icon' => 'tkIcon-travianLegends'],
                            ];
                            foreach ($alsoItems as $g):
                            ?>
                                <a href="<?= htmlspecialchars($g['url']) ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="<?= htmlspecialchars($g['name']) ?>">
                                    <i class="tkIcon <?= htmlspecialchars($g['icon']) ?>"></i>
                                    <div><?= htmlspecialchars($g['name']) ?></div>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <div class="company">
                            <i class="tkIcon tkIcon-travianGames" data-track-content data-content-name="Footer" data-content-piece="Company"></i>
                            <div><?= htmlspecialchars($t['copyright']) ?></div>
                            <div class="companyLinks">
                                <?php
                                $imprintMode = $siteSettings['legal_pages']['imprint']['mode'] ?? 'custom';
                                $imprintUrl = $siteSettings['legal_pages']['imprint']['url'] ?? '';
                                $rulesMode = $siteSettings['legal_pages']['rules']['mode'] ?? 'custom';
                                $rulesUrl = $siteSettings['legal_pages']['rules']['url'] ?? '';
                                $termsMode = $siteSettings['legal_pages']['terms']['mode'] ?? 'custom';
                                $termsUrl = $siteSettings['legal_pages']['terms']['url'] ?? (rtrim($index_url, '/') . '/legal.php?page=terms');
                                $privacyMode = $siteSettings['legal_pages']['privacy']['mode'] ?? 'custom';
                                $privacyUrl = $siteSettings['legal_pages']['privacy']['url'] ?? (rtrim($index_url, '/') . '/legal.php?page=privacy');
                                ?>
                                <?php if ($imprintMode === 'url' && !empty($imprintUrl)): ?>
                                    <a href="<?= htmlspecialchars($imprintUrl) ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="Imprint" id="FooterImprintLink"><?= htmlspecialchars($t['imprint']) ?></a>
                                <?php else: ?>
                                    <a class="jsLinkLegal" data-legal-page="imprint" data-legal-title="<?= htmlspecialchars($t['imprint']) ?>" style="cursor:pointer;" data-track-content data-content-name="Footer" data-content-piece="Imprint" id="FooterImprintLink"><?= htmlspecialchars($t['imprint']) ?></a>
                                <?php endif; ?>

                                <?php if ($rulesMode === 'url' && !empty($rulesUrl)): ?>
                                    <a href="<?= htmlspecialchars($rulesUrl) ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="GameRules" id="FooterGameRulesLink"><?= htmlspecialchars($t['rules']) ?></a>
                                <?php else: ?>
                                    <a class="jsLinkLegal" data-legal-page="rules" data-legal-title="<?= htmlspecialchars($t['rules']) ?>" style="cursor:pointer;" data-track-content data-content-name="Footer" data-content-piece="GameRules" id="FooterGameRulesLink"><?= htmlspecialchars($t['rules']) ?></a>
                                <?php endif; ?>

                                <?php if ($termsMode === 'url' && !empty($termsUrl)): ?>
                                    <a href="<?= htmlspecialchars($termsUrl) ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="Terms" id="FooterTermsLink"><?= htmlspecialchars($t['terms']) ?></a>
                                <?php else: ?>
                                    <a class="jsLinkLegal" data-legal-page="terms" data-legal-title="<?= htmlspecialchars($t['terms']) ?>" style="cursor:pointer;" data-track-content data-content-name="Footer" data-content-piece="Terms" id="FooterTermsLink"><?= htmlspecialchars($t['terms']) ?></a>
                                <?php endif; ?>

                                <?php if ($privacyMode === 'url' && !empty($privacyUrl)): ?>
                                    <a href="<?= htmlspecialchars($privacyUrl) ?>" target="_blank" data-track-content data-content-name="Footer" data-content-piece="Privacy" id="FooterPrivacyLink"><?= htmlspecialchars($t['privacy']) ?></a>
                                <?php else: ?>
                                    <a class="jsLinkLegal" data-legal-page="privacy" data-legal-title="<?= htmlspecialchars($t['privacy']) ?>" style="cursor:pointer;" data-track-content data-content-name="Footer" data-content-piece="Privacy" id="FooterPrivacyLink"><?= htmlspecialchars($t['privacy']) ?></a>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="preloadImage tribes"></div>
                    </div>				</div>
            </div>
        </div>
        <div class="overlay tribeSelection">
            <div class="selectionHeaderContainer">
                <div class="trapezoidalOrnament onTop"></div>
                <div class="selectionHeader">
                    <div class="fromEnding"></div>
                    <div class="content"><?= htmlspecialchars($t['choose_path']) ?></div>
                    <div class="toEnding"></div>
                </div>
            </div>
            <div class="closeOverlay">
                <i class="tkIcon"></i>
            </div>
            <div class="tribeCarouselContainer">
                <div class="tribeSpotlight"></div>
                <div class="carouselArrow fromArrow"></div>
                <div class="carouselArrow toArrow"></div>
                <div class="tribeCarousel moveDirectionTo">
                    <div class="carouselItem gaul position0">
                        <i class="tribeImage gaul"></i>
                        <div class="hoverLighting"></div>
                    </div>
                    <div class="carouselItem teuton position1">
                        <i class="tribeImage teuton"></i>
                        <div class="hoverLighting"></div>
                    </div>
                    <div class="carouselItem roman position2">
                        <i class="tribeImage roman"></i>
                        <div class="hoverLighting"></div>
                    </div>
                </div>
            </div>
            <div class="tribeSelectionContainer tkDialogue">
                <div class="trapezoidalOrnament onTop"></div>
                <div class="selectionContainer dialogueContent tribeInfo">
                    <div class="infoHeader gaul" data-track-content data-content-name="TribeSelection" data-content-piece="Gaul"><?= htmlspecialchars($t['tribe_gaul']) ?></div>
                    <div class="infoHeader teuton" data-track-content data-content-name="TribeSelection" data-content-piece="Teuton"><?= htmlspecialchars($t['tribe_teuton']) ?></div>
                    <div class="infoHeader roman" data-track-content data-content-name="TribeSelection" data-content-piece="Roman"><?= htmlspecialchars($t['tribe_roman']) ?></div>
                    <hr>
                    <ul class="gaul">
                        <li><i class="tkIcon tkIcon-star"></i><span><?= htmlspecialchars($t['gaul_bullet1']) ?></span></li>
                        <li><i class="tkIcon tkIcon-star"></i><span><?= htmlspecialchars($t['gaul_bullet2']) ?></span></li>
                        <li><i class="tkIcon tkIcon-star"></i><span><?= htmlspecialchars($t['gaul_bullet3']) ?></span></li>
                    </ul>
                    <ul class="teuton">
                        <li><i class="tkIcon tkIcon-star"></i><span><?= htmlspecialchars($t['teuton_bullet1']) ?></span></li>
                        <li><i class="tkIcon tkIcon-star"></i><span><?= htmlspecialchars($t['teuton_bullet2']) ?></span></li>
                        <li><i class="tkIcon tkIcon-star"></i><span><?= htmlspecialchars($t['teuton_bullet3']) ?></span></li>
                    </ul>
                    <ul class="roman">
                        <li><i class="tkIcon tkIcon-star"></i><span><?= htmlspecialchars($t['roman_bullet1']) ?></span></li>
                        <li><i class="tkIcon tkIcon-star"></i><span><?= htmlspecialchars($t['roman_bullet2']) ?></span></li>
                        <li><i class="tkIcon tkIcon-star"></i><span><?= htmlspecialchars($t['roman_bullet3']) ?></span></li>
                    </ul>

                </div>
                <div class="selectionContainer dialogueContent tribeAction">
                    <button class="selectButton" data-track-content data-content-name="TribeSelection" data-content-piece="SelectTribe"><span><?= htmlspecialchars($t['select_tribe']) ?></span></button>
                    <div class="options">
                        <div class="serverOption">
                            <span><?= htmlspecialchars($t['server_label']) ?></span>
                            <a class="serverName"></a>
                        </div>
                        <div class="loginLink" data-track-content data-content-name="TribeSelection" data-content-piece="Login">
                            <span><?= htmlspecialchars($t['have_account']) ?></span>
                            <a data-mellon-iframe-url="/authentication/login" id="loginButtonTribe" data-selector="#mellonModal" class="gameLink jqFenster">
                                <?= htmlspecialchars($t['login']) ?></a>
                        </div>
                    </div>
                </div>
            </div>
            <div class="registerNowContainer tkDialogue">
                <div class="trapezoidalOrnament onTop"></div>
                <div class="selectionContainer dialogueContent iframeContainer">
                </div>
                <div class="selectionContainer dialogueContent bottomContainer"></div>
            </div>
            <div class="serverSelectionOverlay" data-track-content data-content-name="TribeSelection" data-content-piece="ServerSelection">
                <div class="serverSelectionContainer">
                    <div class="serverSelection">
                        <div class="serverSelectionDialogue tkDialogue">
                            <div class="trapezoidalOrnament onTop"></div>
                            <div class="dialogueContent">
                                <div class="tkIcon dialogueClose"></div>
                                <div class="dialogueHeader"><?= htmlspecialchars($t['gameworld_menu']) ?></div>
                                <div class="serverBoxContainer">
                                    <div class="serverCategory recommended">
                                        <div class="categoryName"><?= htmlspecialchars($t['recommended']) ?></div>
                                        <div class="serverBox">
                                            <div class="hoverArea"></div>
                                            <i class="tkIcon tkIcon-tkLogo"></i>
                                            <span class="serverName"></span>
                                            <div class="serverPopulationContainer">
                                                <i class="tkIcon tkIcon-serverPopulation"></i>
                                                <span class="serverPopulation"> </span>
                                            </div>
                                            <div class="serverUptimeContainer">
                                                <i class="tkIcon tkIcon-serverUptime"></i>
                                                <span class="serverUptime">
                                                    <span class="serverUptimeDays"></span>
                                                    <span><?= htmlspecialchars($t['days']) ?></span>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="serverCategory other">
                                        <div class="categoryName"><?= htmlspecialchars($t['other_servers']) ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="overlay imprint gameRules" id="legalDialogueOverlay">
            <div class="tkDialogue iFrameDialogue">
                <div class="trapezoidalOrnament onTop"></div>
                <div class="dialogueContent">
                    <div class="tkIcon dialogueClose" onclick="$('#legalDialogueOverlay').hide();"></div>
                    <div class="dialogueHeader gameRulesHeader"><?= htmlspecialchars($t['rules']) ?></div>
                    <div class="dialogueHeader imprintHeader"><?= htmlspecialchars($t['imprint']) ?></div>
                    <div class="dialogueHeader termsHeader" style="display:none;"><?= htmlspecialchars($t['terms']) ?></div>
                    <div class="dialogueHeader privacyHeader" style="display:none;"><?= htmlspecialchars($t['privacy']) ?></div>
                    <div class="iFrameContent">
                        <iframe class="gameRulesIFrame rulesIFrame" src="/legal.php?page=rules&iframe=1" style="width:100%; height:480px; border:none;"></iframe>
                        <iframe class="imprintIFrame" src="/legal.php?page=imprint&iframe=1" style="width:100%; height:480px; border:none;"></iframe>
                        <iframe class="termsIFrame" src="/legal.php?page=terms&iframe=1" style="width:100%; height:480px; border:none; display:none;"></iframe>
                        <iframe class="privacyIFrame" src="/legal.php?page=privacy&iframe=1" style="width:100%; height:480px; border:none; display:none;"></iframe>
                    </div>
                </div>
            </div>
        </div>
        <style>
            #legalDialogueOverlay {
                z-index: 999999 !important;
            }
            #legalDialogueOverlay .iFrameDialogue {
                opacity: 1 !important;
                display: block !important;
            }
            #legalDialogueOverlay .dialogueContent {
                background: #fbf8f2 !important;
            }
        </style>
        <script type="text/javascript">
        $(function() {
            $('.jsLinkLegal').on('click', function(e) {
                e.preventDefault();
                var page = $(this).attr('data-legal-page');
                var title = $(this).attr('data-legal-title') || page;
                $('#legalDialogueOverlay').show().css({'display': 'block', 'opacity': 1, 'z-index': 999999});
                $('#legalDialogueOverlay .iFrameDialogue').show().css({'opacity': 1, 'display': 'block'});
                $('.dialogueHeader').hide();
                $('.iFrameContent iframe').hide();
                
                if (page === 'rules') {
                    $('.gameRulesHeader').show();
                    $('.rulesIFrame').show();
                } else if (page === 'imprint') {
                    $('.imprintHeader').show();
                    $('.imprintIFrame').show();
                } else if (page === 'terms') {
                    $('.termsHeader').show();
                    $('.termsIFrame').show();
                } else if (page === 'privacy') {
                    $('.privacyHeader').show();
                    $('.privacyIFrame').show();
                }
            });
            $('#legalDialogueOverlay .dialogueClose').on('click', function() {
                $('#legalDialogueOverlay').hide();
            });
        });
        </script>
    </body>
</html>
