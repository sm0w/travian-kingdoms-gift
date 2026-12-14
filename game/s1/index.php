<?php
include_once dirname(__FILE__) . '/engine/engine.php';
$apiversion = "0.120.30";
header('Access-Control-Allow-Origin: *');

// Multi-language system
$langConfigFile = dirname(__FILE__) . '/../../languages.json';
$langConfig = file_exists($langConfigFile) ? json_decode(file_get_contents($langConfigFile), true) : [];
$defaultLang = $langConfig['default_language'] ?? (defined('LANGUAGE') ? LANGUAGE : 'tr');
$availableLangs = $langConfig['languages'] ?? [
    'tr' => ['name' => 'Türkçe', 'enabled' => true],
    'en' => ['name' => 'English', 'enabled' => true],
    'th' => ['name' => 'ภาษาไทย', 'enabled' => true]
];

// Determine active language for current user (DB setting overrides generic cookies for logged-in players):
$user_lang = $defaultLang;
$explicitGetLang = false;
$hasUserSession = !empty($_SESSION[$engine->server->prefix . 'uid']);
$userSettings = $hasUserSession ? $engine->setting->getAll() : null;

$rawGetLang = !empty($_GET['lang']) ? strtolower(trim((string)$_GET['lang'])) : '';
if ($rawGetLang !== '' && isset($availableLangs[$rawGetLang]) && !empty($availableLangs[$rawGetLang]['enabled'])) {
    $user_lang = $rawGetLang;
    $explicitGetLang = true;
} elseif (!empty($userSettings['lang']) && isset($availableLangs[strtolower(trim((string)$userSettings['lang']))]) && !empty($availableLangs[strtolower(trim((string)$userSettings['lang']))]['enabled'])) {
    $user_lang = strtolower(trim((string)$userSettings['lang']));
} elseif (!empty($_COOKIE[$engine->server->prefix . 'lang']) && isset($availableLangs[$_COOKIE[$engine->server->prefix . 'lang']]) && !empty($availableLangs[$_COOKIE[$engine->server->prefix . 'lang']]['enabled'])) {
    $user_lang = $_COOKIE[$engine->server->prefix . 'lang'];
} elseif (!empty($_COOKIE['lobby_lang']) && isset($availableLangs[$_COOKIE['lobby_lang']]) && !empty($availableLangs[$_COOKIE['lobby_lang']]['enabled'])) {
    $user_lang = $_COOKIE['lobby_lang'];
} elseif (!empty($_COOKIE['language']) && isset($availableLangs[$_COOKIE['language']]) && !empty($availableLangs[$_COOKIE['language']]['enabled'])) {
    $user_lang = $_COOKIE['language'];
} elseif (!empty($_COOKIE['lang']) && isset($availableLangs[$_COOKIE['lang']]) && !empty($availableLangs[$_COOKIE['lang']]['enabled'])) {
    $user_lang = $_COOKIE['lang'];
}

if ($explicitGetLang && $hasUserSession) {
    $engine->setting->change(['lang' => $user_lang]);
}
if ($explicitGetLang || ($hasUserSession && !empty($userSettings['lang']))) {
    tk_set_lang_cookies($user_lang, $engine->server->prefix);
}

$curLoading = [
    'loading' => tk_t('Custom.Loading.Title', 'LOADING', $user_lang),
    'tips' => [
        tk_t('Custom.Loading.Tip1', 'Building Wonders of the World...', $user_lang),
        tk_t('Custom.Loading.Tip2', 'Preparing troops for battle...', $user_lang),
        tk_t('Custom.Loading.Tip3', 'Upgrading villages and buildings...', $user_lang),
        tk_t('Custom.Loading.Tip4', 'Filling granaries and warehouses...', $user_lang),
        tk_t('Custom.Loading.Tip5', 'Boosting resource production...', $user_lang),
        tk_t('Custom.Loading.Tip6', 'Heroes embarking on adventures...', $user_lang),
    ],
    'err_prefix' => tk_t('Custom.Loading.ErrorPrefix', 'An error has occurred whilst loading "', $user_lang),
    'err_suffix' => tk_t('Custom.Loading.ErrorSuffix', '". Please reload the page.', $user_lang),
];

$isWorldEnded = false;
$worldEndTime = 0;
$worldName = $engine->server->name ?? 'Oyun Dünyası';
try {
    $srvRow = query("SELECT `name`, `ended`, `end_time` FROM `global_server_data` WHERE `sid`=? LIMIT 1", [$engine->server->sid ?? 1])->fetch(PDO::FETCH_ASSOC);
    if ($srvRow && !empty($srvRow['ended'])) {
        $isWorldEnded = true;
        $worldEndTime = intval($srvRow['end_time'] ?? 0);
        if (!empty($srvRow['name'])) {
            $worldName = $srvRow['name'];
        }
    }
} catch (Throwable $e) {}
if ($isWorldEnded) {
    $backLobby = isset($lobby_url) ? $lobby_url : 'http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/lobby/';
    $endDateStr = $worldEndTime > 0 ? date('d.m.Y H:i', $worldEndTime) : '';
    $titleTxt = tk_t('Custom.Lobby.WorldEndedTitle', 'Game World Ended', $user_lang);
    $descTxt = tk_t('Custom.Lobby.WorldEndedDesc', '{{world}} has ended{{date}}. You can no longer enter this world.', $user_lang, [
        'world' => htmlspecialchars($worldName),
        'date' => $endDateStr ? ' (' . $endDateStr . ')' : ''
    ]);
    $btnTxt = tk_t('Custom.Lobby.ReturnToLobby', 'Return to Lobby', $user_lang);
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . $titleTxt . '</title>'
        . '<style>body{margin:0;padding:0;background:#1e1914;color:#f3ead8;font-family:Arial,sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;}'
        . '.box{background:#2d241c;border:2px solid #8a6d3b;border-radius:8px;padding:32px 36px;max-width:460px;text-align:center;box-shadow:0 10px 30px rgba(0,0,0,0.6);}'
        . 'h1{margin:0 0 14px;font-size:22px;color:#ffd57e;}p{margin:0 0 22px;font-size:14px;line-height:1.5;color:#e4dac7;}'
        . 'a.btn{display:inline-block;padding:10px 24px;background:linear-gradient(#6e9c28,#4d7316);color:#fff;text-decoration:none;border-radius:4px;font-weight:bold;border:1px solid #89bd36;}'
        . 'a.btn:hover{filter:brightness(1.1);}</style></head><body><div class="box">'
        . '<h1>' . $titleTxt . '</h1><p>' . $descTxt . '</p>'
        . '<a class="btn" href="' . htmlspecialchars($backLobby) . '">' . $btnTxt . '</a>'
        . '</div></body></html>';
    exit();
}

$selectableLanguages = [];
foreach ($availableLangs as $k => $info) {
    if (!empty($info['enabled'])) {
        $selectableLanguages[$k] = $info['name'];
    }
}
if (empty($selectableLanguages)) {
    $selectableLanguages['tr'] = 'Türkçe';
}

// Site settings & browser title
$siteSettingsFile = dirname(__FILE__) . '/../../site_settings.json';
$siteSettings = file_exists($siteSettingsFile) ? (json_decode(file_get_contents($siteSettingsFile), true) ?: []) : [];
$siteTitle = !empty($siteSettings['site_title']) ? $siteSettings['site_title'] : 'Travian Kingdoms';
$siteFavicon = !empty($siteSettings['favicon']) ? $siteSettings['favicon'] : ($cdn_url . $apiversion . '/layout/favicons/favicon.ico?v=2');
$initialGameTitle = (strpos($siteTitle, SERVER_TAG) === false) ? ($siteTitle . ' ' . SERVER_TAG) : $siteTitle;
?>
<!doctype html>
<html lang="<?php echo $user_lang; ?>">

    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
        <link rel="shortcut icon" href="<?php echo htmlspecialchars($siteFavicon); ?>">
        <link rel="icon" type="image/x-icon" href="<?php echo htmlspecialchars($siteFavicon); ?>">
        <title ng-bind-template="{{webPageTitle || '<?php echo addslashes($initialGameTitle); ?>'}}"><?php echo htmlspecialchars($initialGameTitle); ?></title>

        <meta name="HandheldFriendly" content="true" />
        <meta name="apple-mobile-web-app-capable" content="yes" />
        <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover" />

        <!--<meta name="viewport" content="target-densitydpi=device-dpi"/>-->
        <!--<meta name="viewport" content="width=device-width"/>-->

        <script>
            var config = {
                "siteTitle": "<?php echo addslashes($siteTitle); ?>",
                "gameWorld": "<?php echo SERVER_TAG; ?>",
                "direction": "ltr",
                "version": "0.66.9",
                "urlGameRules": "<?php echo addslashes(rtrim($index_url, '/') . '/legal.php?page=rules'); ?>",
                "liveUrl": "\/api\/",
                "SERVER_ENV": "live",
                "node": {
                    "host": "<?php echo $domain; ?>",
                    "port": 8081,
                    "resource": "chat"
                },
                "portal": "<?php echo $lobby_url; ?>",
                "portalLogout": "",
                "veryShortTimeFormat": "dd.MM. | HH:mm",
                "mellon": {
                    "url": "<?php echo $mellon_url; ?>",
                    "applicationId": "travian-ks",
                    "applicationCountryId": "<?php echo $user_lang; ?>",
                    "applicationInstanceId": "test",
                    "applicationLanguageId": "<?php echo ($user_lang == 'tr' ? 'tr_TR' : ($user_lang == 'en' ? 'en_US' : $user_lang)); ?>",
                    "cookieDomain": ".<?php echo $domain; ?>",
                    "checkSession": false
                },
                "paymentShopDisabled": false
            };
            config['live'] = true;
            config['useTemplateCache'] = true;
            config['templates'] = "<?php echo $cdn_url . $apiversion . '/templates.php?v=' . filemtime(dirname(dirname(__DIR__)) . '/cdn/' . $apiversion . '/templates.php'); ?>";
            config['direction'] = "ltr";
            config['mellon']['styles'] = '<?php echo $cdn_url; ?>startpage/live/css/ltr/mellonDialogue.css?h=6a3fd7150227b2bb2132320d9122417f';

            window['zargetData'] = {
                "gold": 0,
                "hasPayed": 0,
                "prestigeLvl": 5,
                "language": "<?php echo $user_lang; ?>"
            };

            // Preload & async GPU-decode map sprite sheet during startup so opening the map is instant
            (function () {
                try {
                    window.__preloadedImages = window.__preloadedImages || {};
                    var mapSpriteUrl = "<?php echo $cdn_url . $apiversion; ?>/layout/images/sprites/map/mapSprite.png?ce202ca22ba7a3089837f624ce74a9e1e02fdde6&v=" + config.version;
                    var img = new Image();
                    img.crossOrigin = "anonymous";
                    img.decoding = "async";
                    img.src = mapSpriteUrl;
                    if (typeof img.decode === "function") {
                        img.decode().catch(function () {});
                    }
                    window.__preloadedImages[mapSpriteUrl] = img;
                } catch (e) {}
            })();
        </script>
        <link rel="preload" as="image" href="<?php echo $cdn_url . $apiversion; ?>/layout/images/sprites/map/mapSprite.png?ce202ca22ba7a3089837f624ce74a9e1e02fdde6&v=0.66.9" crossorigin="anonymous">

        <!-- Zarget disabled -->
        <script type='text/javascript'>
            window.zarget = false;
        </script>

        <script type="text/javascript">
            var FileLoader = function (a, d, c, b) {
                this.debug = b || false;
                this.scriptType = {
                    css: "text/css",
                    js: "text/javascript"
                };
                this.scripts = [];
                this.listenerLoaded = d;
                this.listenerAdded = a;
                this.listenerError = c;
                this.listenerDone = null
            };
            var Script = function (c, d, a) {
                this.asyncFiles = ["css"];
                this.fileType = a;
                this.asyncLoading = false;
                this.src = c;
                this.callback = d;
                if ((typeof this.fileType === "undefined" || this.fileType == "")) {
                    this.fileType = b(c)
                }
                if (this.asyncFiles.indexOf(this.fileType) >= 0) {
                    this.asyncLoading = true
                }

                function b(f) {
                    var e = f.slice((Math.max(0, f.lastIndexOf(".")) || 0) + 1);
                    if (e.indexOf("?") >= 0) {
                        e = e.slice(0, e.indexOf("?"))
                    }
                    return e
                }
            };
            FileLoader.prototype = {
                logger: function (a) {
                    if (this.debug) {
                        console.log("[FileLoader]", a)
                    }
                },
                addScript: function (c, d, b) {
                    var a = new Script(c, d, b);
                    if (a.asyncLoading) {
                        this.scripts.unshift(a)
                    } else {
                        this.scripts.push(a)
                    }
                    this.logger("ADDED: " + a.src);
                    if (typeof this.listenerAdded == "function") {
                        this.listenerAdded.call(this, a.src)
                    }
                },
                load: function (a) {
                    if (typeof a === "function") {
                        this.listenerDone = a
                    }
                    this.createScriptElement(this.scripts.shift())
                },
                ieLoadBugFix: function (b, a) {
                    if (b.readyState == "loaded" || b.readyState == "complete") {
                        a()
                    } else {
                        setTimeout(function () {
                            this.ieLoadBugFix(b, a)
                        }, 100)
                    }
                },
                scriptEventHandler: function (b, a) {
                    if (b.type == "error") {
                        if (typeof this.listenerError == "function") {
                            this.listenerError.call(this, a.src)
                        }
                        this.logger("ERROR: " + a.src + " could not be loaded. Stopping ...")
                    } else {
                        this.logger("LOADED: " + a.src);
                        if (typeof this.listenerLoaded == "function") {
                            this.listenerLoaded.call(this, a.src)
                        }
                        if (typeof a.callback == "function") {
                            a.callback.call(this)
                        }
                        if (this.scripts.length == 0) {
                            if (typeof this.listenerDone == "function") {
                                this.listenerDone.call(this)
                            }
                        } else {
                            if (!a.asyncLoading) {
                                this.createScriptElement(this.scripts.shift());
                                this.logger("SCRIPTS LEFT: " + this.scripts.length)
                            }
                        }
                    }
                },
                createScriptElement: function (b) {
                    this.logger("CREATE ELEMENT: " + b.src);
                    var a = this;
                    var d = null;
                    if (b.fileType == "css") {
                        d = document.createElement("link");
                        d.rel = "stylesheet";
                        d.href = b.src
                    } else {
                        d = document.createElement("script");
                        d.src = b.src
                    }
                    d.type = this.scriptType[b.fileType == "php" ? "js" : b.fileType];
                    d.async = false;
                    if (typeof d.addEventListener !== "undefined") {
                        d.addEventListener("load", function (e) {
                            a.scriptEventHandler(e, b)
                        }, false);
                        d.addEventListener("error", function (e) {
                            a.scriptEventHandler(e, b)
                        }, false)
                    } else {
                        d.onreadystatechange = function (e) {
                            d.onreadystatechange = null;
                            this.ieLoadBugFix(d, function () {
                                a.scriptLoaded(e, b)
                            })
                        }
                    }
                    var c = document.getElementsByTagName("head")[0];
                    c.appendChild(d);
                    this.logger("LOAD SCRIPT ASYNC", b.asyncLoading);
                    if (b.asyncLoading && this.scripts.length > 0) {
                        this.createScriptElement(this.scripts.shift());
                        this.logger("SCRIPTS LEFT: " + this.scripts.length)
                    }
                }
            };

            function LoadingScreenManager() {
                var h = [];
                var a = 0;
                var c = 0;
                var b = {
                    transparent: null,
                    fullVisible: null,
                    swordFullOffset: 0
                };
                var k = null;
                var e = null;
                var g = 0;
                var i = null;
                var l = 17;
                this.showUnload = function () {
                    if (e == null) {
                        e = document.querySelector(".loadingScreen")
                    }
                    if (e != null) {
                        e.style.display = "block";
                        e.className += " unload"
                    }
                };
                this.registerStep = function (n) {
                    h.push(n);
                    a++
                };
                this.achieveStep = function (n) {
                    var o = h.indexOf(n);
                    if (o >= 0) {
                        h.splice(o, 1);
                        c++;
                        m()
                    }
                };

                function j() {
                    if (b.fullVisible == null) {
                        b.fullVisible = document.querySelector(".loadingScreen .loadingBar .progressBar .sword.fullVisible");
                        if (b.fullVisible != null) {
                            b.swordFullOffset = b.fullVisible.offsetWidth
                        }
                    }
                    if (b.transparent == null) {
                        b.transparent = document.querySelector(".loadingScreen .loadingBar .progressBar .sword.transparent")
                    }
                    if (k == null) {
                        k = document.querySelector(".loadingScreen .loadingBar .loadingPercent .loadingTextNumber")
                    }
                    if (b.transparent != null && b.fullVisible != null && k != null) {
                        var n = ((g * (b.transparent.offsetWidth - b.swordFullOffset)) / 100) + b.swordFullOffset;
                        b.fullVisible.style.width = n + "px";
                        document.querySelector(".loadingScreen .loadingBar .loadingPercent .loadingTextNumber").textContent = g + ""
                    }
                }

                function f() {
                    var n = document.querySelector(".loadingScreen");
                    n.style.display = "none"
                }

                function d() {
                    var n = Date.now() - loadingStartTime;
                    var o = Date.now();
                    i = setInterval(function () {
                        if (g <= 100) {
                            j();
                            var p = Date.now() - o;
                            g = Math.round(50 + ((p / n) * 50))
                        } else {
                            g = 100;
                            j();
                            f();
                            clearInterval(i)
                        }
                    }, l)
                }

                function m() {
                    var n = Math.round((((c) * 50) / a));
                    if (g < n) {
                        g = n;
                        j()
                    }
                    if (i != null) {
                        clearInterval(i);
                        i = null
                    }
                    if (c < a) {
                        i = setInterval(function () {
                            if (g < 50) {
                                g++;
                                j()
                            } else {
                                m();
                                clearInterval(i)
                            }
                        }, 500)
                    } else {
                        d()
                    }
                }
                this.onFileLoadingError = function (q) {
                    var o = null;

                    function p() {
                        var r = "";
                        var s = {
                            controller: "error",
                            action: "logLoadingError",
                            params: {
                                playerId: Travian.Globals.playerId,
                                error: q
                            }
                        };
                        if (typeof (config.SERVER_ENV) == "undefined") {
                            config.SERVER_ENV = "devPHP"
                        }
                        if (config.SERVER_ENV === "devPHP") {
                            r = config.devPHPUrl
                        } else {
                            if (config.SERVER_ENV === "live") {
                                r = config.liveUrl
                            }
                        }
                        var u = new Date().getTime();
                        var t = new XMLHttpRequest();
                        t.open("POST", encodeURI(r + "?c=error&a=logLoadingError&t=" + u));
                        t.setRequestHeader("Content-Type", "application/json;charset=UTF-8");
                        t.send(JSON.stringify(s))
                    }

                    function n() {
                        if (o == null) {
                            o = document.querySelector(".loadingScreen .centerArea .loadingText .action.loadingGame");
                            n()
                        } else {
                            var r = "";
                            if (q.indexOf("?") >= 0) {
                                r = q.substring(q.lastIndexOf("/") + 1, q.indexOf("?"))
                            } else {
                                r = q.substring(q.lastIndexOf("/") + 1)
                            }
                            o.className += " errorMessage";
                            o.textContent = <?php echo json_encode($curLoading['err_prefix'], JSON_UNESCAPED_UNICODE); ?> + r + <?php echo json_encode($curLoading['err_suffix'], JSON_UNESCAPED_UNICODE); ?>;
                        }
                    }
                    if (typeof config != "undefined") {
                        p()
                    }
                    n()
                }
            }
            ;
            var loadingStartTime = Date.now();
            GlobalLoadingScreenManager = new LoadingScreenManager();
            GlobalLoadingScreenManager.registerStep('socket_connect');
            GlobalLoadingScreenManager.registerStep('get_all');
            (function() {
                var tips = <?php echo json_encode($curLoading['tips'], JSON_UNESCAPED_UNICODE); ?>;
                var tipIdx = 0;
                var tipEl = document.getElementById('loadingTipText');
                if (tips && tips.length > 1) {
                    setInterval(function() {
                        if (!tipEl) {
                            tipEl = document.getElementById('loadingTipText');
                        }
                        if (tipEl) {
                            tipIdx = (tipIdx + 1) % tips.length;
                            tipEl.textContent = tips[tipIdx];
                        }
                    }, 2400);
                }
            })();
            var fileLoader = new FileLoader(GlobalLoadingScreenManager.registerStep, GlobalLoadingScreenManager.achieveStep, GlobalLoadingScreenManager.onFileLoadingError, true);
            var tutorialTexts = {};
            // we will be pushing init functions here which depend on Travian.Config
            // and run those after config is there
            var onConfigLoaded = [];
            var $ = null
            fileLoader.addScript('<?php echo $cdn_url . $apiversion; ?>/js/game.js?v=<?php echo filemtime(dirname(__FILE__) . "/../../cdn/" . $apiversion . "/js/game.js"); ?>', function () {
                //put all game design related config here
                Travian.Globals = {};
                Travian.Config = {};
                Travian.Language = '<?php echo $user_lang; ?>';
                Travian.Globals['sessionId'] = '<?php echo session_id(); ?>';
                Travian.Globals['playerId'] = '<?php echo isset($_SESSION[$engine->server->prefix . "uid"]) ? $_SESSION[$engine->server->prefix . "uid"] : ""; ?>';
                Travian.Config = {
                    <?php
                    $rulesCfg = class_exists('GameRulesConfig') ? GameRulesConfig::get($engine->server->prefix) : [];
                    $rcSeason = $rulesCfg['season'] ?? 'none';
                    $rcSpecial = $rulesCfg['special_world'] ?? 'none';
                    if ($rcSpecial === 'none' && $rcSeason === 'halloween') {
                        $rcSpecial = 'halloween';
                    }
                    $rcAdv = $rulesCfg['adventure'] ?? [];
                    $rcCard = $rulesCfg['cardgame'] ?? [];
                    $rcBal = $rulesCfg['balancing'] ?? [];
                    if ($rcSeason === 'winter') {
                        echo '"season": "winter",' . "\n";
                    }
                    $rcChallenge = ($rcSpecial === 'halloween' || $rcSpecial === 'birthday' || !empty($rulesCfg['challenge_enabled']));
                    $hbPct = max(0, (int)($rulesCfg['halloween_boost_bonus_pct'] ?? 25));
                    ?>
                    "challenge": <?php echo $rcChallenge ? 'true' : 'false'; ?>,
                    "features": {
                        "rubble": true,
                        "prestige": true,
                        "achievements": true,
                        "cardGame": true,
                        "dailyQuests": true,
                        "inviteFriend": true,
                        "femaleHero": true,
                        "finishNowAll": false,
                        "chatAutoBan": false,
                        "treasuresOnMap": true,
                        "champions": true,
                        "lootLimit": <?php echo !empty($rcBal['loot_limit_enabled']) ? 'true' : 'false'; ?>
                    },
                    "specialRules": {
                        "cropDiet": <?php echo !empty($rcBal['crop_diet']) ? 'true' : 'false'; ?>,
                        "halloween": <?php echo ($rcSpecial === 'halloween') ? 'true' : 'false'; ?>,
                        "birthday": <?php echo ($rcSpecial === 'birthday') ? 'true' : 'false'; ?>,
                        "mayhem": <?php echo ($rcSpecial === 'mayhem') ? 'true' : 'false'; ?>,
                        "dynasty": <?php echo ($rcSpecial === 'dynasty') ? 'true' : 'false'; ?>
                    },
                    "championConfig": {
                        "defaultSlotLimit": 2,
                        "maxSlotLimit": 5,
                        "levelMultiplier": 1,
                        "upgrades": [163, 164, 165],
                        "champions": [
                            {"name": "caesar", "order": 0, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "cleopatra", "order": 1, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "vercingetorix", "order": 2, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "edithe", "order": 3, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "incitatus", "order": 4, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "arleno", "order": 5, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "galen", "order": 6, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "teutobod", "order": 7, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "hermann", "order": 8, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "peccia", "order": 9, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "agrippina", "order": 10, "bonusBase": 5, "bonusUpgrade": 5},
                            {"name": "tinkerer_triplets", "order": 11, "bonusBase": 5, "bonusUpgrade": 5}
                        ]
                    },
                    "goldConfig": {
                        "plusAccount": 10,
                        "plusAccountDuration": 432000,
                        "plusAccountWholeRoundAvailable": true,
                        "masterBuilder": 1,
                        "instantConstruction": 2,
                        "instantConstructionReduced": 1,
                        "instantConstructionTimeReduced": 7200,
                        "instantConstructionTimeFree": 300,
                        "instantConstructionAll": 3,
                        "npcTrading": 5,
                        "collectTributeInstant": 1,
                        "maxTradeRecurrences": 2,
                        "productionBonus": 20,
                        "productionBonusDuration": 432000,
                        "productionBonusWholeRoundAvailable": true,
                        "cropProductionBonus": 10,
                        "cropProductionBonusDuration": 432000,
                        "cropProductionWholeRoundAvailable": true,
                        "starterPackage": 60,
                        "starterPackageDuration": 604800,
                        "extraBuildingMasterSlot1": 50,
                        "extraBuildingMasterSlot2": 75,
                        "extraBuildingMasterSlot3": 100,
                        "treasureResourcesInstant": 3,
                        "traderArriveInstantlyMin": 2,
                        "traderArriveInstantlyMid": 2,
                        "traderArriveInstantlyMax": 2,
                        "traderArriveInstantlyMinMinutes": 10,
                        "traderArriveInstantlyMidMinutes": 60,
                        "traderSlot1": 50,
                        "traderSlot2": 25,
                        "cardgameSingle": <?php echo max(0, (int)($rcCard['single_gold'] ?? 5)); ?>,
                        "cardgame4of5": <?php echo max(1, (int)($rcCard['four_of_five_gold'] ?? 20)); ?>,
                        "rewardSecondVillage": 20,
                        "rewardThirdVillage": 30,
                        "rewardFirstPayment": 50,
                        "reward1000PrestigeReached": 100
                    },
                    "merchantSpeed": {
                        "0": 0,
                        "1": 16,
                        "2": 12,
                        "3": 24,
                        "5": 0
                    },
                    "treasuryTransformTime": 43200,
                    "tournamentSquareMinDistance": 20,
                    "oasisConfig": {
                        "oasisBonus": <?php echo max(1, (int)($rcBal['oasis_bonus_pct'] ?? 25)); ?>,
                        "embassyLevels": {
                            "1": 1,
                            "2": 10,
                            "3": 20
                        },
                        "usableArea": 3
                    },
                    "worldWonderMinAttackUnits": <?php echo max(1, (int)($rcBal['ww_min_attack_units'] ?? 50)); ?>,
                    "worldWonderConfig": {
                        "zone": 7.5,
                        "mapTileOffset": {
                            "x": 0.5,
                            "y": -0.5
                        }
                    },
                    "townConfig": {
                        "acceptanceMaxForTown": 200,
                        "townAdditionalPopulation": 500,
                        "townAdditionalCultureProduction": 200,
                        "townAdditionalCultureProductionMain": 500,
                        "townRequirementForPopulation": 500
                    },
                    "heroConfig": {
                        "heroHealthRegenPerDay": 15,
                        "MaxWaterbucketsPerDay": 1,
                        "MaxOintmentsPerDay": 100,
                        "MaxAdventurePointsCardPerDay": 1,
                        "MaxResourceChestsPerDay": 1,
                        "MaxCropChestsPerDay": 1,
                        "MaxArtworksPerDay": 1,
                        "HeroBaseStrengthRomans": 400,
                        "HeroBaseStrengthOthers": 320
                    },
                    "TG_SPEED": <?php echo max(1, (int)($engine->server->speed_world ?? 1)); ?>,
                    "TG_TROOP_SPEED": <?php echo max(1, (int)($engine->server->speed_unit ?? 1)); ?>,
                    "worldSize": <?php echo defined('WORLD_MAX') ? (WORLD_MAX * 2) : 200; ?>,
                    "farmListDefaultVillageLimit": <?php echo max(1, (int)($rcBal['farmlist_default_limit'] ?? 10)); ?>,
                    "farmListVillageLimit": <?php echo max(1, (int)($rcBal['farmlist_village_limit'] ?? 100)); ?>,
                    "farmListLimit": <?php echo max(1, (int)($rcBal['farmlist_max_lists'] ?? 100)); ?>,
                    "farmListNameMaxLength": 30,
                    "worldStart": <?php echo !empty($engine->server->start) ? (int)$engine->server->start : time(); ?>,
                    "troopConfig": {
                        "1": {
                            "id": 1,
                            "nr": 1,
                            "tribe": 1,
                            "costs": {
                                "1": 75,
                                "2": 50,
                                "3": 100,
                                "4": 0
                            },
                            "time": 1600,
                            "supply": 1,
                            "speed": 6,
                            "carry": 50,
                            "attack": 40,
                            "defence": 35,
                            "defenceCavalry": 50,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 19,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 550,
                                    "2": 300,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 6600
                            }
                        },
                        "2": {
                            "id": 2,
                            "nr": 2,
                            "tribe": 1,
                            "costs": {
                                "1": 80,
                                "2": 100,
                                "3": 160,
                                "4": 0
                            },
                            "time": 1760,
                            "supply": 1,
                            "speed": 5,
                            "carry": 20,
                            "attack": 30,
                            "defence": 65,
                            "defenceCavalry": 35,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 13,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 580,
                                    "2": 500,
                                    "3": 1480,
                                    "4": 0
                                },
                                "time": 7080
                            }
                        },
                        "3": {
                            "id": 3,
                            "nr": 3,
                            "tribe": 1,
                            "costs": {
                                "1": 100,
                                "2": 110,
                                "3": 140,
                                "4": 0
                            },
                            "time": 1920,
                            "supply": 1,
                            "speed": 7,
                            "carry": 50,
                            "attack": 70,
                            "defence": 40,
                            "defenceCavalry": 25,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 13,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 540,
                                    "3": 1320,
                                    "4": 0
                                },
                                "time": 7560
                            }
                        },
                        "4": {
                            "id": 4,
                            "nr": 4,
                            "tribe": 1,
                            "costs": {
                                "1": 100,
                                "2": 140,
                                "3": 10,
                                "4": 0
                            },
                            "time": 1360,
                            "supply": 2,
                            "speed": 16,
                            "carry": 0,
                            "attack": 0,
                            "defence": 20,
                            "defenceCavalry": 10,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 660,
                                    "3": 280,
                                    "4": 0
                                },
                                "time": 5880
                            }
                        },
                        "5": {
                            "id": 5,
                            "nr": 5,
                            "tribe": 1,
                            "costs": {
                                "1": 350,
                                "2": 260,
                                "3": 180,
                                "4": 0
                            },
                            "time": 2640,
                            "supply": 3,
                            "speed": 14,
                            "carry": 100,
                            "attack": 120,
                            "defence": 65,
                            "defenceCavalry": 50,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 2200,
                                    "2": 1140,
                                    "3": 1640,
                                    "4": 0
                                },
                                "time": 9720
                            }
                        },
                        "6": {
                            "id": 6,
                            "nr": 6,
                            "tribe": 1,
                            "costs": {
                                "1": 280,
                                "2": 340,
                                "3": 600,
                                "4": 0
                            },
                            "time": 3520,
                            "supply": 4,
                            "speed": 10,
                            "carry": 70,
                            "attack": 180,
                            "defence": 80,
                            "defenceCavalry": 105,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 1780,
                                    "2": 1460,
                                    "3": 5000,
                                    "4": 0
                                },
                                "time": 12360
                            }
                        },
                        "7": {
                            "id": 7,
                            "nr": 7,
                            "tribe": 1,
                            "costs": {
                                "1": 700,
                                "2": 180,
                                "3": 400,
                                "4": 0
                            },
                            "time": 4600,
                            "supply": 3,
                            "speed": 4,
                            "carry": 0,
                            "attack": 60,
                            "defence": 30,
                            "defenceCavalry": 75,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 21,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 4300,
                                    "2": 820,
                                    "3": 3400,
                                    "4": 0
                                },
                                "time": 15600
                            }
                        },
                        "8": {
                            "id": 8,
                            "nr": 8,
                            "tribe": 1,
                            "costs": {
                                "1": 690,
                                "2": 1000,
                                "3": 400,
                                "4": 0
                            },
                            "time": 9000,
                            "supply": 6,
                            "speed": 3,
                            "carry": 0,
                            "attack": 75,
                            "defence": 60,
                            "defenceCavalry": 10,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 15,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 21,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 4240,
                                    "2": 4100,
                                    "3": 3400,
                                    "4": 0
                                },
                                "time": 28800
                            }
                        },
                        "9": {
                            "id": 9,
                            "nr": 9,
                            "tribe": 1,
                            "costs": {
                                "1": 30750,
                                "2": 27200,
                                "3": 45000,
                                "4": 0
                            },
                            "time": 90700,
                            "supply": 5,
                            "speed": 4,
                            "carry": 0,
                            "attack": 50,
                            "defence": 40,
                            "defenceCavalry": 30,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 20,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 16,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 15880,
                                    "2": 13800,
                                    "3": 36400,
                                    "4": 0
                                },
                                "time": 24475
                            }
                        },
                        "10": {
                            "id": 10,
                            "nr": 10,
                            "tribe": 1,
                            "costs": {
                                "1": 3500,
                                "2": 3000,
                                "3": 4500,
                                "4": 0
                            },
                            "time": 26900,
                            "supply": 1,
                            "speed": 5,
                            "carry": 3000,
                            "attack": 0,
                            "defence": 80,
                            "defenceCavalry": 80,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 21100,
                                    "2": 12100,
                                    "3": 36200,
                                    "4": 0
                                },
                                "time": 82500
                            }
                        },
                        "11": {
                            "id": 11,
                            "nr": 1,
                            "tribe": 2,
                            "costs": {
                                "1": 85,
                                "2": 65,
                                "3": 30,
                                "4": 0
                            },
                            "time": 720,
                            "supply": 1,
                            "speed": 7,
                            "carry": 60,
                            "attack": 40,
                            "defence": 20,
                            "defenceCavalry": 5,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 19,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 610,
                                    "2": 360,
                                    "3": 440,
                                    "4": 0
                                },
                                "time": 3960
                            }
                        },
                        "12": {
                            "id": 12,
                            "nr": 2,
                            "tribe": 2,
                            "costs": {
                                "1": 125,
                                "2": 50,
                                "3": 65,
                                "4": 0
                            },
                            "time": 1120,
                            "supply": 1,
                            "speed": 7,
                            "carry": 40,
                            "attack": 10,
                            "defence": 35,
                            "defenceCavalry": 60,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 19,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 850,
                                    "2": 300,
                                    "3": 720,
                                    "4": 0
                                },
                                "time": 5160
                            }
                        },
                        "13": {
                            "id": 13,
                            "nr": 3,
                            "tribe": 2,
                            "costs": {
                                "1": 80,
                                "2": 65,
                                "3": 130,
                                "4": 0
                            },
                            "time": 1200,
                            "supply": 1,
                            "speed": 6,
                            "carry": 50,
                            "attack": 60,
                            "defence": 30,
                            "defenceCavalry": 30,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 13,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 580,
                                    "2": 360,
                                    "3": 1240,
                                    "4": 0
                                },
                                "time": 5400
                            }
                        },
                        "14": {
                            "id": 14,
                            "nr": 4,
                            "tribe": 2,
                            "costs": {
                                "1": 140,
                                "2": 80,
                                "3": 30,
                                "4": 0
                            },
                            "time": 1120,
                            "supply": 1,
                            "speed": 9,
                            "carry": 0,
                            "attack": 0,
                            "defence": 10,
                            "defenceCavalry": 5,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 940,
                                    "2": 420,
                                    "3": 440,
                                    "4": 0
                                },
                                "time": 5160
                            }
                        },
                        "15": {
                            "id": 15,
                            "nr": 5,
                            "tribe": 2,
                            "costs": {
                                "1": 330,
                                "2": 170,
                                "3": 200,
                                "4": 0
                            },
                            "time": 2400,
                            "supply": 2,
                            "speed": 10,
                            "carry": 110,
                            "attack": 55,
                            "defence": 100,
                            "defenceCavalry": 40,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 2080,
                                    "2": 780,
                                    "3": 1800,
                                    "4": 0
                                },
                                "time": 9000
                            }
                        },
                        "16": {
                            "id": 16,
                            "nr": 6,
                            "tribe": 2,
                            "costs": {
                                "1": 280,
                                "2": 320,
                                "3": 260,
                                "4": 0
                            },
                            "time": 2960,
                            "supply": 3,
                            "speed": 9,
                            "carry": 80,
                            "attack": 150,
                            "defence": 50,
                            "defenceCavalry": 75,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 15,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 1780,
                                    "2": 1380,
                                    "3": 2280,
                                    "4": 0
                                },
                                "time": 10680
                            }
                        },
                        "17": {
                            "id": 17,
                            "nr": 7,
                            "tribe": 2,
                            "costs": {
                                "1": 800,
                                "2": 150,
                                "3": 250,
                                "4": 0
                            },
                            "time": 4200,
                            "supply": 3,
                            "speed": 4,
                            "carry": 0,
                            "attack": 65,
                            "defence": 30,
                            "defenceCavalry": 80,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 21,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 4900,
                                    "2": 700,
                                    "3": 2200,
                                    "4": 0
                                },
                                "time": 14400
                            }
                        },
                        "18": {
                            "id": 18,
                            "nr": 8,
                            "tribe": 2,
                            "costs": {
                                "1": 660,
                                "2": 900,
                                "3": 370,
                                "4": 0
                            },
                            "time": 9000,
                            "supply": 6,
                            "speed": 3,
                            "carry": 0,
                            "attack": 50,
                            "defence": 60,
                            "defenceCavalry": 10,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 15,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 21,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 4060,
                                    "2": 3700,
                                    "3": 3160,
                                    "4": 0
                                },
                                "time": 28800
                            }
                        },
                        "19": {
                            "id": 19,
                            "nr": 9,
                            "tribe": 2,
                            "costs": {
                                "1": 35500,
                                "2": 26600,
                                "3": 25000,
                                "4": 0
                            },
                            "time": 70500,
                            "supply": 4,
                            "speed": 4,
                            "carry": 0,
                            "attack": 40,
                            "defence": 60,
                            "defenceCavalry": 40,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 20,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 16,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 18250,
                                    "2": 13500,
                                    "3": 20400,
                                    "4": 0
                                },
                                "time": 19425
                            }
                        },
                        "20": {
                            "id": 20,
                            "nr": 10,
                            "tribe": 2,
                            "costs": {
                                "1": 4000,
                                "2": 3500,
                                "3": 3200,
                                "4": 0
                            },
                            "time": 31000,
                            "supply": 1,
                            "speed": 5,
                            "carry": 3000,
                            "attack": 10,
                            "defence": 80,
                            "defenceCavalry": 80,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 24100,
                                    "2": 14100,
                                    "3": 25800,
                                    "4": 0
                                },
                                "time": 94800
                            }
                        },
                        "21": {
                            "id": 21,
                            "nr": 1,
                            "tribe": 3,
                            "costs": {
                                "1": 85,
                                "2": 100,
                                "3": 50,
                                "4": 0
                            },
                            "time": 1040,
                            "supply": 1,
                            "speed": 7,
                            "carry": 35,
                            "attack": 15,
                            "defence": 40,
                            "defenceCavalry": 50,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 19,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 610,
                                    "2": 500,
                                    "3": 600,
                                    "4": 0
                                },
                                "time": 4920
                            }
                        },
                        "22": {
                            "id": 22,
                            "nr": 2,
                            "tribe": 3,
                            "costs": {
                                "1": 95,
                                "2": 60,
                                "3": 140,
                                "4": 0
                            },
                            "time": 1440,
                            "supply": 1,
                            "speed": 6,
                            "carry": 45,
                            "attack": 65,
                            "defence": 35,
                            "defenceCavalry": 20,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 13,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 670,
                                    "2": 340,
                                    "3": 1320,
                                    "4": 0
                                },
                                "time": 6120
                            }
                        },
                        "23": {
                            "id": 23,
                            "nr": 3,
                            "tribe": 3,
                            "costs": {
                                "1": 140,
                                "2": 110,
                                "3": 20,
                                "4": 0
                            },
                            "time": 1360,
                            "supply": 2,
                            "speed": 17,
                            "carry": 0,
                            "attack": 0,
                            "defence": 20,
                            "defenceCavalry": 10,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 940,
                                    "2": 540,
                                    "3": 360,
                                    "4": 0
                                },
                                "time": 5880
                            }
                        },
                        "24": {
                            "id": 24,
                            "nr": 4,
                            "tribe": 3,
                            "costs": {
                                "1": 200,
                                "2": 280,
                                "3": 130,
                                "4": 0
                            },
                            "time": 2480,
                            "supply": 2,
                            "speed": 19,
                            "carry": 75,
                            "attack": 90,
                            "defence": 25,
                            "defenceCavalry": 40,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 1300,
                                    "2": 1220,
                                    "3": 1240,
                                    "4": 0
                                },
                                "time": 9240
                            }
                        },
                        "25": {
                            "id": 25,
                            "nr": 5,
                            "tribe": 3,
                            "costs": {
                                "1": 300,
                                "2": 270,
                                "3": 190,
                                "4": 0
                            },
                            "time": 2560,
                            "supply": 2,
                            "speed": 16,
                            "carry": 35,
                            "attack": 45,
                            "defence": 115,
                            "defenceCavalry": 55,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 1900,
                                    "2": 1180,
                                    "3": 1720,
                                    "4": 0
                                },
                                "time": 9480
                            }
                        },
                        "26": {
                            "id": 26,
                            "nr": 6,
                            "tribe": 3,
                            "costs": {
                                "1": 300,
                                "2": 380,
                                "3": 440,
                                "4": 0
                            },
                            "time": 3120,
                            "supply": 3,
                            "speed": 13,
                            "carry": 65,
                            "attack": 140,
                            "defence": 60,
                            "defenceCavalry": 165,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 15,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 1900,
                                    "2": 1620,
                                    "3": 3720,
                                    "4": 0
                                },
                                "time": 11160
                            }
                        },
                        "27": {
                            "id": 27,
                            "nr": 7,
                            "tribe": 3,
                            "costs": {
                                "1": 750,
                                "2": 370,
                                "3": 220,
                                "4": 0
                            },
                            "time": 5000,
                            "supply": 3,
                            "speed": 4,
                            "carry": 0,
                            "attack": 50,
                            "defence": 30,
                            "defenceCavalry": 105,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 21,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 4600,
                                    "2": 1580,
                                    "3": 1960,
                                    "4": 0
                                },
                                "time": 16800
                            }
                        },
                        "28": {
                            "id": 28,
                            "nr": 8,
                            "tribe": 3,
                            "costs": {
                                "1": 590,
                                "2": 1200,
                                "3": 400,
                                "4": 0
                            },
                            "time": 9000,
                            "supply": 6,
                            "speed": 3,
                            "carry": 0,
                            "attack": 70,
                            "defence": 45,
                            "defenceCavalry": 10,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 15,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 21,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 3640,
                                    "2": 4900,
                                    "3": 3400,
                                    "4": 0
                                },
                                "time": 28800
                            }
                        },
                        "29": {
                            "id": 29,
                            "nr": 9,
                            "tribe": 3,
                            "costs": {
                                "1": 30750,
                                "2": 45400,
                                "3": 31000,
                                "4": 0
                            },
                            "time": 90700,
                            "supply": 4,
                            "speed": 5,
                            "carry": 0,
                            "attack": 40,
                            "defence": 50,
                            "defenceCavalry": 50,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 20,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 16,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "research": {
                                "costs": {
                                    "1": 15880,
                                    "2": 22900,
                                    "3": 25200,
                                    "4": 0
                                },
                                "time": 24475
                            }
                        },
                        "30": {
                            "id": 30,
                            "nr": 10,
                            "tribe": 3,
                            "costs": {
                                "1": 3000,
                                "2": 4000,
                                "3": 3000,
                                "4": 0
                            },
                            "time": 22700,
                            "supply": 1,
                            "speed": 5,
                            "carry": 3000,
                            "attack": 0,
                            "defence": 80,
                            "defenceCavalry": 80,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 18100,
                                    "2": 16100,
                                    "3": 24200,
                                    "4": 0
                                },
                                "time": 69900
                            }
                        },
                        "31": {
                            "id": 31,
                            "nr": 1,
                            "tribe": 4,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 100
                            },
                            "time": 300,
                            "supply": 1,
                            "speed": 20,
                            "carry": 0,
                            "attack": 10,
                            "defence": 25,
                            "defenceCavalry": 20,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 2700
                            }
                        },
                        "32": {
                            "id": 32,
                            "nr": 2,
                            "tribe": 4,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 100
                            },
                            "time": 360,
                            "supply": 1,
                            "speed": 20,
                            "carry": 0,
                            "attack": 20,
                            "defence": 35,
                            "defenceCavalry": 40,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 2880
                            }
                        },
                        "33": {
                            "id": 33,
                            "nr": 3,
                            "tribe": 4,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 100
                            },
                            "time": 420,
                            "supply": 1,
                            "speed": 20,
                            "carry": 0,
                            "attack": 60,
                            "defence": 40,
                            "defenceCavalry": 60,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 3060
                            }
                        },
                        "34": {
                            "id": 34,
                            "nr": 4,
                            "tribe": 4,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 100
                            },
                            "time": 480,
                            "supply": 1,
                            "speed": 20,
                            "carry": 0,
                            "attack": 80,
                            "defence": 66,
                            "defenceCavalry": 50,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 3240
                            }
                        },
                        "35": {
                            "id": 35,
                            "nr": 5,
                            "tribe": 4,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 100
                            },
                            "time": 540,
                            "supply": 2,
                            "speed": 20,
                            "carry": 0,
                            "attack": 50,
                            "defence": 70,
                            "defenceCavalry": 33,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 3420
                            }
                        },
                        "36": {
                            "id": 36,
                            "nr": 6,
                            "tribe": 4,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 100
                            },
                            "time": 600,
                            "supply": 2,
                            "speed": 20,
                            "carry": 0,
                            "attack": 100,
                            "defence": 80,
                            "defenceCavalry": 70,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 3600
                            }
                        },
                        "37": {
                            "id": 37,
                            "nr": 7,
                            "tribe": 4,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 100
                            },
                            "time": 660,
                            "supply": 3,
                            "speed": 20,
                            "carry": 0,
                            "attack": 250,
                            "defence": 140,
                            "defenceCavalry": 200,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 3780
                            }
                        },
                        "38": {
                            "id": 38,
                            "nr": 8,
                            "tribe": 4,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 100
                            },
                            "time": 720,
                            "supply": 3,
                            "speed": 20,
                            "carry": 0,
                            "attack": 450,
                            "defence": 380,
                            "defenceCavalry": 240,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 3960
                            }
                        },
                        "39": {
                            "id": 39,
                            "nr": 9,
                            "tribe": 4,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 100
                            },
                            "time": 780,
                            "supply": 3,
                            "speed": 20,
                            "carry": 0,
                            "attack": 200,
                            "defence": 170,
                            "defenceCavalry": 250,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 550,
                                    "2": 250,
                                    "3": 480,
                                    "4": 0
                                },
                                "time": 1995
                            }
                        },
                        "40": {
                            "id": 40,
                            "nr": 10,
                            "tribe": 4,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 100
                            },
                            "time": 840,
                            "supply": 5,
                            "speed": 20,
                            "carry": 0,
                            "attack": 600,
                            "defence": 440,
                            "defenceCavalry": 520,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 4320
                            }
                        },
                        "41": {
                            "id": 41,
                            "nr": 1,
                            "tribe": 5,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 50
                            },
                            "time": 240,
                            "supply": 1,
                            "speed": 6,
                            "carry": 10,
                            "attack": 20,
                            "defence": 35,
                            "defenceCavalry": 50,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 2520
                            }
                        },
                        "42": {
                            "id": 42,
                            "nr": 2,
                            "tribe": 5,
                            "costs": {
                                "1": 100,
                                "2": 100,
                                "3": 100,
                                "4": 50
                            },
                            "time": 240,
                            "supply": 1,
                            "speed": 7,
                            "carry": 10,
                            "attack": 65,
                            "defence": 30,
                            "defenceCavalry": 10,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 700,
                                    "2": 500,
                                    "3": 1000,
                                    "4": 0
                                },
                                "time": 2520
                            }
                        },
                        "43": {
                            "id": 43,
                            "nr": 3,
                            "tribe": 5,
                            "costs": {
                                "1": 150,
                                "2": 150,
                                "3": 150,
                                "4": 150
                            },
                            "time": 360,
                            "supply": 1,
                            "speed": 6,
                            "carry": 10,
                            "attack": 100,
                            "defence": 90,
                            "defenceCavalry": 75,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 1000,
                                    "2": 700,
                                    "3": 1400,
                                    "4": 0
                                },
                                "time": 2880
                            }
                        },
                        "44": {
                            "id": 44,
                            "nr": 4,
                            "tribe": 5,
                            "costs": {
                                "1": 50,
                                "2": 50,
                                "3": 50,
                                "4": 75
                            },
                            "time": 120,
                            "supply": 1,
                            "speed": 25,
                            "carry": 10,
                            "attack": 0,
                            "defence": 10,
                            "defenceCavalry": 10,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 400,
                                    "2": 300,
                                    "3": 600,
                                    "4": 0
                                },
                                "time": 2160
                            }
                        },
                        "45": {
                            "id": 45,
                            "nr": 5,
                            "tribe": 5,
                            "costs": {
                                "1": 300,
                                "2": 150,
                                "3": 150,
                                "4": 100
                            },
                            "time": 480,
                            "supply": 2,
                            "speed": 14,
                            "carry": 10,
                            "attack": 155,
                            "defence": 80,
                            "defenceCavalry": 50,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 1900,
                                    "2": 700,
                                    "3": 1400,
                                    "4": 0
                                },
                                "time": 3240
                            }
                        },
                        "46": {
                            "id": 46,
                            "nr": 6,
                            "tribe": 5,
                            "costs": {
                                "1": 250,
                                "2": 250,
                                "3": 400,
                                "4": 150
                            },
                            "time": 600,
                            "supply": 3,
                            "speed": 12,
                            "carry": 10,
                            "attack": 170,
                            "defence": 140,
                            "defenceCavalry": 80,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 1600,
                                    "2": 1100,
                                    "3": 3400,
                                    "4": 0
                                },
                                "time": 3600
                            }
                        },
                        "47": {
                            "id": 47,
                            "nr": 7,
                            "tribe": 5,
                            "costs": {
                                "1": 400,
                                "2": 300,
                                "3": 300,
                                "4": 400
                            },
                            "time": 720,
                            "supply": 4,
                            "speed": 5,
                            "carry": 10,
                            "attack": 250,
                            "defence": 120,
                            "defenceCavalry": 150,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 2500,
                                    "2": 1300,
                                    "3": 2600,
                                    "4": 0
                                },
                                "time": 3960
                            }
                        },
                        "48": {
                            "id": 48,
                            "nr": 8,
                            "tribe": 5,
                            "costs": {
                                "1": 200,
                                "2": 200,
                                "3": 200,
                                "4": 100
                            },
                            "time": 600,
                            "supply": 5,
                            "speed": 3,
                            "carry": 10,
                            "attack": 60,
                            "defence": 45,
                            "defenceCavalry": 10,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 1300,
                                    "2": 900,
                                    "3": 1800,
                                    "4": 0
                                },
                                "time": 3600
                            }
                        },
                        "49": {
                            "id": 49,
                            "nr": 9,
                            "tribe": 5,
                            "costs": {
                                "1": 1000,
                                "2": 1000,
                                "3": 1000,
                                "4": 1000
                            },
                            "time": 1800,
                            "supply": 1,
                            "speed": 5,
                            "carry": 10,
                            "attack": 80,
                            "defence": 50,
                            "defenceCavalry": 50,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 1000,
                                    "2": 700,
                                    "3": 1200,
                                    "4": 0
                                },
                                "time": 2250
                            }
                        },
                        "50": {
                            "id": 50,
                            "nr": 10,
                            "tribe": 5,
                            "costs": {
                                "1": 200,
                                "2": 200,
                                "3": 200,
                                "4": 200
                            },
                            "time": 1800,
                            "supply": 1,
                            "speed": 5,
                            "carry": 3000,
                            "attack": 30,
                            "defence": 40,
                            "defenceCavalry": 40,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 1300,
                                    "2": 900,
                                    "3": 1800,
                                    "4": 0
                                },
                                "time": 7200
                            }
                        },
                        "99": {
                            "id": 99,
                            "nr": 79,
                            "tribe": 3,
                            "costs": {
                                "1": 35,
                                "2": 30,
                                "3": 10,
                                "4": 20
                            },
                            "time": 600,
                            "supply": 0,
                            "speed": 0,
                            "carry": 0,
                            "attack": 0,
                            "defence": 0,
                            "defenceCavalry": 0,
                            "requirements": null,
                            "research": {
                                "costs": {
                                    "1": 520,
                                    "2": 220,
                                    "3": 410,
                                    "4": 0
                                },
                                "time": 1950
                            }
                        }
                    },
                    "recruitingBuildings": {
                        "19": true,
                        "29": true,
                        "20": true,
                        "30": true,
                        "21": true,
                        "25": true,
                        "26": true,
                        "36": true
                    },
                    "starvationCropMultiplier": 100,
                    "unitResearchStrengthMultiplier": 1.007,
                    "unitResearchSupplyMultiplier": 0.3,
                    "buildingConfig": {
                        "0": {
                            "buildingType": 0,
                            "costs": {
                                "1": 0,
                                "2": 0,
                                "3": 0,
                                "4": 0
                            },
                            "time": 30,
                            "tribeId": 0,
                            "category": 0,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "1": {
                            "buildingType": 1,
                            "costs": {
                                "1": 40,
                                "2": 100,
                                "3": 50,
                                "4": 60
                            },
                            "time": 25,
                            "tribeId": 0,
                            "category": 3,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "2": {
                            "buildingType": 2,
                            "costs": {
                                "1": 80,
                                "2": 40,
                                "3": 80,
                                "4": 50
                            },
                            "time": 20,
                            "tribeId": 0,
                            "category": 3,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "3": {
                            "buildingType": 3,
                            "costs": {
                                "1": 100,
                                "2": 80,
                                "3": 30,
                                "4": 60
                            },
                            "time": 30,
                            "tribeId": 0,
                            "category": 3,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "4": {
                            "buildingType": 4,
                            "costs": {
                                "1": 75,
                                "2": 90,
                                "3": 85,
                                "4": 0
                            },
                            "time": 20,
                            "tribeId": 0,
                            "category": 3,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "5": {
                            "buildingType": 5,
                            "costs": {
                                "1": 520,
                                "2": 380,
                                "3": 290,
                                "4": 90
                            },
                            "time": 480,
                            "tribeId": 0,
                            "category": 3,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 1,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "6": {
                            "buildingType": 6,
                            "costs": {
                                "1": 440,
                                "2": 480,
                                "3": 320,
                                "4": 50
                            },
                            "time": 480,
                            "tribeId": 0,
                            "category": 3,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 2,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "7": {
                            "buildingType": 7,
                            "costs": {
                                "1": 200,
                                "2": 450,
                                "3": 510,
                                "4": 120
                            },
                            "time": 480,
                            "tribeId": 0,
                            "category": 3,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 3,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "8": {
                            "buildingType": 8,
                            "costs": {
                                "1": 500,
                                "2": 440,
                                "3": 380,
                                "4": 1240
                            },
                            "time": 480,
                            "tribeId": 0,
                            "category": 3,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 4,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "9": {
                            "buildingType": 9,
                            "costs": {
                                "1": 1200,
                                "2": 1480,
                                "3": 870,
                                "4": 1600
                            },
                            "time": 780,
                            "tribeId": 0,
                            "category": 3,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 4,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 8,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "10": {
                            "buildingType": 10,
                            "costs": {
                                "1": 140,
                                "2": 180,
                                "3": 100,
                                "4": 0
                            },
                            "time": 35,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "11": {
                            "buildingType": 11,
                            "costs": {
                                "1": 80,
                                "2": 100,
                                "3": 70,
                                "4": 20
                            },
                            "time": 35,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "13": {
                            "buildingType": 13,
                            "costs": {
                                "1": 180,
                                "2": 250,
                                "3": 500,
                                "4": 160
                            },
                            "time": 40,
                            "tribeId": 0,
                            "category": 2,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "14": {
                            "buildingType": 14,
                            "costs": {
                                "1": 1750,
                                "2": 2250,
                                "3": 1530,
                                "4": 240
                            },
                            "time": 380,
                            "tribeId": 0,
                            "category": 2,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 16,
                                    "minLvl": 15,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "15": {
                            "buildingType": 15,
                            "costs": {
                                "1": 70,
                                "2": 40,
                                "3": 60,
                                "4": 20
                            },
                            "time": 30,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "16": {
                            "buildingType": 16,
                            "costs": {
                                "1": 110,
                                "2": 160,
                                "3": 90,
                                "4": 70
                            },
                            "time": 35,
                            "tribeId": 0,
                            "category": 2,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "17": {
                            "buildingType": 17,
                            "costs": {
                                "1": 80,
                                "2": 70,
                                "3": 120,
                                "4": 70
                            },
                            "time": 35,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                },
                                [{
                                        "type": 2,
                                        "buildingType": 10,
                                        "minLvl": 1,
                                        "op": 5,
                                        "valid": 0
                                    }, {
                                        "type": 2,
                                        "buildingType": 38,
                                        "minLvl": 1,
                                        "op": 5,
                                        "valid": 0
                                    }]
                            ],
                            "canFinishInstantly": true
                        },
                        "18": {
                            "buildingType": 18,
                            "costs": {
                                "1": 180,
                                "2": 130,
                                "3": 150,
                                "4": 80
                            },
                            "time": 35,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "19": {
                            "buildingType": 19,
                            "costs": {
                                "1": 210,
                                "2": 140,
                                "3": 260,
                                "4": 120
                            },
                            "time": 35,
                            "tribeId": 0,
                            "category": 2,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 16,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "20": {
                            "buildingType": 20,
                            "costs": {
                                "1": 260,
                                "2": 140,
                                "3": 220,
                                "4": 100
                            },
                            "time": 40,
                            "tribeId": 0,
                            "category": 2,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 13,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "21": {
                            "buildingType": 21,
                            "costs": {
                                "1": 460,
                                "2": 510,
                                "3": 600,
                                "4": 320
                            },
                            "time": 660,
                            "tribeId": 0,
                            "category": 2,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "22": {
                            "buildingType": 22,
                            "costs": {
                                "1": 220,
                                "2": 160,
                                "3": 90,
                                "4": 40
                            },
                            "time": 35,
                            "tribeId": 0,
                            "category": 2,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 19,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "23": {
                            "buildingType": 23,
                            "costs": {
                                "1": 40,
                                "2": 50,
                                "3": 30,
                                "4": 10
                            },
                            "time": 10,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "24": {
                            "buildingType": 24,
                            "costs": {
                                "1": 1250,
                                "2": 1110,
                                "3": 1260,
                                "4": 600
                            },
                            "time": 660,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 22,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "25": {
                            "buildingType": 25,
                            "costs": {
                                "1": 580,
                                "2": 460,
                                "3": 350,
                                "4": 180
                            },
                            "time": 1350,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 26,
                                    "minLvl": -1,
                                    "op": 0,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": false
                        },
                        "26": {
                            "buildingType": 26,
                            "costs": {
                                "1": 550,
                                "2": 800,
                                "3": 750,
                                "4": 250
                            },
                            "time": 3660,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 25,
                                    "minLvl": -1,
                                    "op": 0,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 18,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 1,
                                    "villageType": 4,
                                    "op": 1,
                                    "valid": 0
                                }],
                            "canFinishInstantly": false
                        },
                        "27": {
                            "buildingType": 27,
                            "costs": {
                                "1": 720,
                                "2": 685,
                                "3": 645,
                                "4": 250
                            },
                            "time": 2040,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": null,
                            "canFinishInstantly": false
                        },
                        "28": {
                            "buildingType": 28,
                            "costs": {
                                "1": 1400,
                                "2": 1330,
                                "3": 1200,
                                "4": 400
                            },
                            "time": 365,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 17,
                                    "minLvl": 20,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "29": {
                            "buildingType": 29,
                            "costs": {
                                "1": 630,
                                "2": 420,
                                "3": 780,
                                "4": 360
                            },
                            "time": 660,
                            "tribeId": 0,
                            "category": 2,
                            "requirements": [{
                                    "type": 1,
                                    "villageType": 2,
                                    "op": 0,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 19,
                                    "minLvl": 20,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "30": {
                            "buildingType": 30,
                            "costs": {
                                "1": 780,
                                "2": 420,
                                "3": 660,
                                "4": 300
                            },
                            "time": 660,
                            "tribeId": 0,
                            "category": 2,
                            "requirements": [{
                                    "type": 1,
                                    "villageType": 2,
                                    "op": 0,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 20,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "31": {
                            "buildingType": 31,
                            "costs": {
                                "1": 70,
                                "2": 90,
                                "3": 170,
                                "4": 70
                            },
                            "time": 35,
                            "tribeId": 1,
                            "category": 2,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "32": {
                            "buildingType": 32,
                            "costs": {
                                "1": 120,
                                "2": 200,
                                "3": 0,
                                "4": 80
                            },
                            "time": 35,
                            "tribeId": 2,
                            "category": 2,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "33": {
                            "buildingType": 33,
                            "costs": {
                                "1": 160,
                                "2": 100,
                                "3": 80,
                                "4": 60
                            },
                            "time": 35,
                            "tribeId": 3,
                            "category": 2,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "34": {
                            "buildingType": 34,
                            "costs": {
                                "1": 155,
                                "2": 130,
                                "3": 125,
                                "4": 70
                            },
                            "time": 35,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 1,
                                    "villageType": 1,
                                    "op": 0,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 5,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "35": {
                            "buildingType": 35,
                            "costs": {
                                "1": 1460,
                                "2": 930,
                                "3": 1250,
                                "4": 1740
                            },
                            "time": 690,
                            "tribeId": 2,
                            "category": 2,
                            "requirements": [{
                                    "type": 1,
                                    "villageType": 1,
                                    "op": 0,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 11,
                                    "minLvl": 20,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 16,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "36": {
                            "buildingType": 36,
                            "costs": {
                                "1": 80,
                                "2": 120,
                                "3": 70,
                                "4": 90
                            },
                            "time": 35,
                            "tribeId": 3,
                            "category": 2,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 16,
                                    "minLvl": 1,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "38": {
                            "buildingType": 38,
                            "costs": {
                                "1": 650,
                                "2": 800,
                                "3": 450,
                                "4": 200
                            },
                            "time": 325,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 1,
                                    "villageType": 4,
                                    "op": 0,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "39": {
                            "buildingType": 39,
                            "costs": {
                                "1": 400,
                                "2": 500,
                                "3": 350,
                                "4": 100
                            },
                            "time": 320,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 1,
                                    "villageType": 4,
                                    "op": 0,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "40": {
                            "buildingType": 40,
                            "costs": {
                                "1": 66700,
                                "2": 69050,
                                "3": 72200,
                                "4": 13200
                            },
                            "time": 3600,
                            "tribeId": 5,
                            "category": 1,
                            "requirements": [{
                                    "type": 1,
                                    "villageType": 4,
                                    "op": 0,
                                    "valid": 0
                                }],
                            "canFinishInstantly": false
                        },
                        "41": {
                            "buildingType": 41,
                            "costs": {
                                "1": 780,
                                "2": 420,
                                "3": 660,
                                "4": 540
                            },
                            "time": 660,
                            "tribeId": 1,
                            "category": 2,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 16,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 20,
                                    "minLvl": 20,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "42": {
                            "buildingType": 42,
                            "costs": {
                                "1": 740,
                                "2": 850,
                                "3": 960,
                                "4": 620
                            },
                            "time": 355,
                            "tribeId": 0,
                            "category": 2,
                            "requirements": [{
                                    "type": 1,
                                    "villageType": 2,
                                    "op": 0,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "43": {
                            "buildingType": 43,
                            "costs": {
                                "1": 120,
                                "2": 200,
                                "3": 0,
                                "4": 80
                            },
                            "time": 35,
                            "tribeId": 5,
                            "category": 2,
                            "requirements": null,
                            "canFinishInstantly": true
                        },
                        "44": {
                            "buildingType": 44,
                            "costs": {
                                "1": 1460,
                                "2": 930,
                                "3": 1250,
                                "4": 1740
                            },
                            "time": 690,
                            "tribeId": 2,
                            "category": 2,
                            "requirements": [{
                                    "type": 1,
                                    "villageType": 1,
                                    "op": 0,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 11,
                                    "minLvl": 20,
                                    "op": 5,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 16,
                                    "minLvl": 10,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": true
                        },
                        "45": {
                            "buildingType": 45,
                            "costs": {
                                "1": 720,
                                "2": 685,
                                "3": 645,
                                "4": 250
                            },
                            "time": 2040,
                            "tribeId": 0,
                            "category": 1,
                            "requirements": [{
                                    "type": 2,
                                    "buildingType": 27,
                                    "minLvl": -1,
                                    "op": 0,
                                    "valid": 0
                                }, {
                                    "type": 2,
                                    "buildingType": 15,
                                    "minLvl": 3,
                                    "op": 5,
                                    "valid": 0
                                }],
                            "canFinishInstantly": false
                        }
                    },
                    "celebrationConfig": {
                        "celebrationTypeSmall": 1,
                        "celebrationTypeBig": 2,
                        "celebrationTypeBrewery": 3,
                        "celebrationCultureBonusSmall": 500,
                        "celebrationCultureBonusBig": 2000,
                        "celebrationLoyaltyBonusBig": 5,
                        "publicFestivalAttackPercentBonus": 1,
                        "firstLevelOfTownHallForBigCelebration": 10,
                        "villageCountForBigCelebration": 2
                    },
                    "heroItems": {
                        "4": {
                            "slot": 1,
                            "images": [
                                "helmet1_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "5": {
                            "slot": 1,
                            "images": [
                                "helmet1_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "6": {
                            "slot": 1,
                            "images": [
                                "helmet1_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "7": {
                            "slot": 1,
                            "images": [
                                "helmet2_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "8": {
                            "slot": 1,
                            "images": [
                                "helmet2_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "9": {
                            "slot": 1,
                            "images": [
                                "helmet2_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "10": {
                            "slot": 1,
                            "images": [
                                "helmet3_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "11": {
                            "slot": 1,
                            "images": [
                                "helmet3_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "12": {
                            "slot": 1,
                            "images": [
                                "helmet3_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "13": {
                            "slot": 1,
                            "images": [
                                "helmet4_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "14": {
                            "slot": 1,
                            "images": [
                                "helmet4_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "15": {
                            "slot": 1,
                            "images": [
                                "helmet4_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "16": {
                            "slot": 2,
                            "images": [
                                "sword0_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 1,
                            "bonusStrength": 3
                        },
                        "17": {
                            "slot": 2,
                            "images": [
                                "sword0_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 1,
                            "bonusStrength": 4
                        },
                        "18": {
                            "slot": 2,
                            "images": [
                                "sword0_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 1,
                            "bonusStrength": 5
                        },
                        "19": {
                            "slot": 2,
                            "images": [
                                "sword1_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 2,
                            "bonusStrength": 3
                        },
                        "20": {
                            "slot": 2,
                            "images": [
                                "sword1_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 2,
                            "bonusStrength": 4
                        },
                        "21": {
                            "slot": 2,
                            "images": [
                                "sword1_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 2,
                            "bonusStrength": 5
                        },
                        "22": {
                            "slot": 2,
                            "images": [
                                "sword2_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 3,
                            "bonusStrength": 3
                        },
                        "23": {
                            "slot": 2,
                            "images": [
                                "sword2_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 3,
                            "bonusStrength": 4
                        },
                        "24": {
                            "slot": 2,
                            "images": [
                                "sword2_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 3,
                            "bonusStrength": 5
                        },
                        "25": {
                            "slot": 2,
                            "images": [
                                "sword3_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 5,
                            "bonusStrength": 9
                        },
                        "26": {
                            "slot": 2,
                            "images": [
                                "sword3_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 5,
                            "bonusStrength": 12
                        },
                        "27": {
                            "slot": 2,
                            "images": [
                                "sword3_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 5,
                            "bonusStrength": 15
                        },
                        "28": {
                            "slot": 2,
                            "images": [
                                "lance0_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 6,
                            "bonusStrength": 12
                        },
                        "29": {
                            "slot": 2,
                            "images": [
                                "lance0_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 6,
                            "bonusStrength": 16
                        },
                        "30": {
                            "slot": 2,
                            "images": [
                                "lance0_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 1,
                            "unitBonus": 6,
                            "bonusStrength": 20
                        },
                        "31": {
                            "slot": 2,
                            "images": [
                                "spear0_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 1,
                            "bonusStrength": 3
                        },
                        "32": {
                            "slot": 2,
                            "images": [
                                "spear0_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 1,
                            "bonusStrength": 4
                        },
                        "33": {
                            "slot": 2,
                            "images": [
                                "spear0_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 1,
                            "bonusStrength": 5
                        },
                        "34": {
                            "slot": 2,
                            "images": [
                                "sword4_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 2,
                            "bonusStrength": 3
                        },
                        "35": {
                            "slot": 2,
                            "images": [
                                "sword4_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 2,
                            "bonusStrength": 4
                        },
                        "36": {
                            "slot": 2,
                            "images": [
                                "sword4_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 2,
                            "bonusStrength": 5
                        },
                        "37": {
                            "slot": 2,
                            "images": [
                                "bow0_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 4,
                            "bonusStrength": 6
                        },
                        "38": {
                            "slot": 2,
                            "images": [
                                "bow0_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 4,
                            "bonusStrength": 8
                        },
                        "39": {
                            "slot": 2,
                            "images": [
                                "bow0_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 4,
                            "bonusStrength": 10
                        },
                        "40": {
                            "slot": 2,
                            "images": [
                                "staff0_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 5,
                            "bonusStrength": 6
                        },
                        "41": {
                            "slot": 2,
                            "images": [
                                "staff0_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 5,
                            "bonusStrength": 8
                        },
                        "42": {
                            "slot": 2,
                            "images": [
                                "staff0_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 5,
                            "bonusStrength": 10
                        },
                        "43": {
                            "slot": 2,
                            "images": [
                                "spear1_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 6,
                            "bonusStrength": 9
                        },
                        "44": {
                            "slot": 2,
                            "images": [
                                "spear1_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 6,
                            "bonusStrength": 12
                        },
                        "45": {
                            "slot": 2,
                            "images": [
                                "spear1_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 3,
                            "unitBonus": 6,
                            "bonusStrength": 15
                        },
                        "46": {
                            "slot": 2,
                            "images": [
                                "club0_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 1,
                            "bonusStrength": 3
                        },
                        "47": {
                            "slot": 2,
                            "images": [
                                "club0_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 1,
                            "bonusStrength": 4
                        },
                        "48": {
                            "slot": 2,
                            "images": [
                                "club0_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 1,
                            "bonusStrength": 5
                        },
                        "49": {
                            "slot": 2,
                            "images": [
                                "spear2_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 2,
                            "bonusStrength": 3
                        },
                        "50": {
                            "slot": 2,
                            "images": [
                                "spear2_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 2,
                            "bonusStrength": 4
                        },
                        "51": {
                            "slot": 2,
                            "images": [
                                "spear2_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 2,
                            "bonusStrength": 5
                        },
                        "52": {
                            "slot": 2,
                            "images": [
                                "axe0_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 3,
                            "bonusStrength": 3
                        },
                        "53": {
                            "slot": 2,
                            "images": [
                                "axe0_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 3,
                            "bonusStrength": 4
                        },
                        "54": {
                            "slot": 2,
                            "images": [
                                "axe0_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 3,
                            "bonusStrength": 5
                        },
                        "55": {
                            "slot": 2,
                            "images": [
                                "hammer0_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 5,
                            "bonusStrength": 6
                        },
                        "56": {
                            "slot": 2,
                            "images": [
                                "hammer0_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 5,
                            "bonusStrength": 8
                        },
                        "57": {
                            "slot": 2,
                            "images": [
                                "hammer0_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 5,
                            "bonusStrength": 10
                        },
                        "58": {
                            "slot": 2,
                            "images": [
                                "sword5_0"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 6,
                            "bonusStrength": 9
                        },
                        "59": {
                            "slot": 2,
                            "images": [
                                "sword5_1"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 6,
                            "bonusStrength": 12
                        },
                        "60": {
                            "slot": 2,
                            "images": [
                                "sword5_2"
                            ],
                            "cg": false,
                            "salable": true,
                            "tribeId": 2,
                            "unitBonus": 6,
                            "bonusStrength": 15
                        },
                        "61": {
                            "slot": 3,
                            "images": [
                                "map0_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "62": {
                            "slot": 3,
                            "images": [
                                "map0_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "63": {
                            "slot": 3,
                            "images": [
                                "map0_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "64": {
                            "slot": 3,
                            "images": [
                                "flag0_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "65": {
                            "slot": 3,
                            "images": [
                                "flag0_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "66": {
                            "slot": 3,
                            "images": [
                                "flag0_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "67": {
                            "slot": 3,
                            "images": [
                                "flag1_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "68": {
                            "slot": 3,
                            "images": [
                                "flag1_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "69": {
                            "slot": 3,
                            "images": [
                                "flag1_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "70": {
                            "slot": 3,
                            "images": [
                                "telescope0_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "71": {
                            "slot": 3,
                            "images": [
                                "telescope0_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "72": {
                            "slot": 3,
                            "images": [
                                "telescope0_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "73": {
                            "slot": 3,
                            "images": [
                                "sack0_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "74": {
                            "slot": 3,
                            "images": [
                                "sack0_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "75": {
                            "slot": 3,
                            "images": [
                                "sack0_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "76": {
                            "slot": 3,
                            "images": [
                                "shield0_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "77": {
                            "slot": 3,
                            "images": [
                                "shield0_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "78": {
                            "slot": 3,
                            "images": [
                                "shield0_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "79": {
                            "slot": 3,
                            "images": [
                                "horn0_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "80": {
                            "slot": 3,
                            "images": [
                                "horn0_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "81": {
                            "slot": 3,
                            "images": [
                                "horn0_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "82": {
                            "slot": 4,
                            "images": [
                                "shirt0_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "83": {
                            "slot": 4,
                            "images": [
                                "shirt0_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "84": {
                            "slot": 4,
                            "images": [
                                "shirt0_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "85": {
                            "slot": 4,
                            "images": [
                                "shirt1_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "86": {
                            "slot": 4,
                            "images": [
                                "shirt1_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "87": {
                            "slot": 4,
                            "images": [
                                "shirt1_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "88": {
                            "slot": 4,
                            "images": [
                                "shirt2_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "89": {
                            "slot": 4,
                            "images": [
                                "shirt2_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "90": {
                            "slot": 4,
                            "images": [
                                "shirt2_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "91": {
                            "slot": 4,
                            "images": [
                                "shirt3_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "92": {
                            "slot": 4,
                            "images": [
                                "shirt3_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "93": {
                            "slot": 4,
                            "images": [
                                "shirt3_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "94": {
                            "slot": 5,
                            "images": [
                                "shoes0_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "95": {
                            "slot": 5,
                            "images": [
                                "shoes0_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "96": {
                            "slot": 5,
                            "images": [
                                "shoes0_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "97": {
                            "slot": 5,
                            "images": [
                                "shoes1_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "98": {
                            "slot": 5,
                            "images": [
                                "shoes1_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "99": {
                            "slot": 5,
                            "images": [
                                "shoes1_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "100": {
                            "slot": 5,
                            "images": [
                                "shoes2_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "101": {
                            "slot": 5,
                            "images": [
                                "shoes2_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "102": {
                            "slot": 5,
                            "images": [
                                "shoes2_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "103": {
                            "slot": 6,
                            "images": [
                                "horse1_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "104": {
                            "slot": 6,
                            "images": [
                                "horse1_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "105": {
                            "slot": 6,
                            "images": [
                                "horse1_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "106": {
                            "slot": 6,
                            "images": [
                                "horse2_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "107": {
                            "slot": 6,
                            "images": [
                                "horse2_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "108": {
                            "slot": 6,
                            "images": [
                                "horse2_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "109": {
                            "slot": 6,
                            "images": [
                                "horse0_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "110": {
                            "slot": 6,
                            "images": [
                                "horse0_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "111": {
                            "slot": 6,
                            "images": [
                                "horse0_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "112": {
                            "slot": -1,
                            "images": [
                                "ointment"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "113": {
                            "slot": -1,
                            "images": [
                                "scroll"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "114": {
                            "slot": -1,
                            "images": [
                                "water_bucket"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "115": {
                            "slot": -1,
                            "images": [
                                "book"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "116": {
                            "slot": -1,
                            "images": [
                                "artwork"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "117": {
                            "slot": 7,
                            "images": [
                                "small_bandage"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "118": {
                            "slot": 7,
                            "images": [
                                "bandage"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "119": {
                            "slot": 7,
                            "images": [
                                "cage"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "120": {
                            "slot": -1,
                            "images": [
                                "treasures"
                            ],
                            "cg": false,
                            "salable": false
                        },
                        "121": {
                            "slot": 5,
                            "images": [
                                "shoes3_0"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "122": {
                            "slot": 5,
                            "images": [
                                "shoes3_1"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "123": {
                            "slot": 5,
                            "images": [
                                "shoes3_2"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "124": {
                            "slot": 7,
                            "images": [
                                "healing_potion"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "125": {
                            "slot": -1,
                            "images": [
                                "upgrade_armor"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "126": {
                            "slot": -1,
                            "images": [
                                "upgrade_weapon"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "127": {
                            "slot": -1,
                            "images": [
                                "upgrade_accessory"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "128": {
                            "slot": -1,
                            "images": [
                                "upgrade_helmet"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "129": {
                            "slot": -1,
                            "images": [
                                "upgrade_shoes"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "130": {
                            "slot": -1,
                            "images": [
                                "resourceChest3",
                                "resourceChest4"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "131": {
                            "slot": -1,
                            "images": [
                                "resourceChest4",
                                "resourceChest5"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "132": {
                            "slot": -1,
                            "images": [
                                "resourceChest5"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "133": {
                            "slot": -1,
                            "images": [
                                "cropChest3",
                                "cropChest4"
                            ],
                            "cg": true,
                            "salable": true,
                            "bonus": {
                                "25": 3
                            }
                        },
                        "134": {
                            "slot": -1,
                            "images": [
                                "cropChest4",
                                "cropChest5"
                            ],
                            "cg": true,
                            "salable": true,
                            "bonus": {
                                "25": 4
                            }
                        },
                        "135": {
                            "slot": -1,
                            "images": [
                                "cropChest5"
                            ],
                            "cg": true,
                            "salable": true,
                            "bonus": {
                                "25": 5
                            }
                        },
                        "136": {
                            "slot": -1,
                            "images": [
                                "adventure_point"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "137": {
                            "slot": -1,
                            "images": [
                                "building_ground"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "138": {
                            "slot": -1,
                            "images": [
                                "finishImmediately"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "139": {
                            "slot": -1,
                            "images": [
                                "npcTrader"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "140": {
                            "slot": -1,
                            "images": [
                                "instantDelivery"
                            ],
                            "cg": true,
                            "salable": true
                        },
                        "141": {
                            "slot": 7,
                            "images": [
                                "small_bandage"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "142": {
                            "slot": 7,
                            "images": [
                                "bandage"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "143": {
                            "slot": -1,
                            "images": [
                                "resourcesWoodS"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "29": 500
                            }
                        },
                        "144": {
                            "slot": -1,
                            "images": [
                                "resourcesWoodM"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "29": 2000
                            }
                        },
                        "145": {
                            "slot": -1,
                            "images": [
                                "resourcesWoodL"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "29": 8000
                            }
                        },
                        "146": {
                            "slot": -1,
                            "images": [
                                "resourcesClayS"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "28": 500
                            }
                        },
                        "147": {
                            "slot": -1,
                            "images": [
                                "resourcesClayM"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "28": 2000
                            }
                        },
                        "148": {
                            "slot": -1,
                            "images": [
                                "resourcesClayL"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "28": 8000
                            }
                        },
                        "149": {
                            "slot": -1,
                            "images": [
                                "resourcesIronS"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "27": 500
                            }
                        },
                        "150": {
                            "slot": -1,
                            "images": [
                                "resourcesIronM"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "27": 2000
                            }
                        },
                        "151": {
                            "slot": -1,
                            "images": [
                                "resourcesIronL"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "27": 8000
                            }
                        },
                        "152": {
                            "slot": -1,
                            "images": [
                                "resourcesCropS"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "25": 500
                            }
                        },
                        "153": {
                            "slot": -1,
                            "images": [
                                "resourcesCropM"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "25": 2000
                            }
                        },
                        "154": {
                            "slot": -1,
                            "images": [
                                "resourcesCropL"
                            ],
                            "cg": false,
                            "salable": true,
                            "bonus": {
                                "25": 8000
                            }
                        },
                        "155": {
                            "slot": -1,
                            "images": [
                                "fireworks"
                            ],
                            "cg": false,
                            "salable": false,
                            "cooldown": 10
                        },
                        "156": {
                            "slot": -1,
                            "images": [
                                "superFireworks"
                            ],
                            "cg": false,
                            "salable": false,
                            "cooldown": 10
                        },
                        "157": {
                            "slot": -1,
                            "images": [
                                "blackPowder"
                            ],
                            "cg": false,
                            "salable": false
                        },
                        "158": {
                            "slot": -1,
                            "images": [
                                "resourcesWood"
                            ],
                            "cg": false,
                            "salable": false,
                            "bonus": {
                                "29": 1
                            }
                        },
                        "159": {
                            "slot": -1,
                            "images": [
                                "resourcesClay"
                            ],
                            "cg": false,
                            "salable": false,
                            "bonus": {
                                "28": 1
                            }
                        },
                        "160": {
                            "slot": -1,
                            "images": [
                                "resourcesIron"
                            ],
                            "cg": false,
                            "salable": false,
                            "bonus": {
                                "27": 1
                            }
                        },
                        "161": {
                            "slot": -1,
                            "images": [
                                "resourcesCrop"
                            ],
                            "cg": false,
                            "salable": false,
                            "bonus": {
                                "25": 1
                            }
                        },
                        "162": {
                            "slot": -1,
                            "images": [
                                "candy"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "163": {
                            "slot": -1,
                            "images": [
                                "tabletClay"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "164": {
                            "slot": -1,
                            "images": [
                                "tabletWood"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "165": {
                            "slot": -1,
                            "images": [
                                "tabletStone"
                            ],
                            "cg": false,
                            "salable": true
                        },
                        "maxUpgrades": 5,
                        "pileSizeFactor": 4,
                        "tier2WorldAgeDays": <?php echo !empty($rulesCfg['tier2_days']) ? (int)$rulesCfg['tier2_days'] : 14; ?>,
                        "tier3WorldAgeDays": <?php echo !empty($rulesCfg['tier3_days']) ? (int)$rulesCfg['tier3_days'] : 27; ?>
                    },
                    
                    "exchangeOffice": {
                        "silverToGoldRate": 200,
                        "goldToSilverRate": 100,
                        "maxAmount": 99999
                    },
                    "premiumFeatureStarterPackage": 2,
                    "PremiumFeatures": {
                        "extendTimeBeforeExpires": 86400,
                        "estimatedWorldAge": 141,
                        "minimumPriceMultiplier": 5,
                        "discountPriceFactor": 0.714285714285,
                        "championSlot": {
                            "price": 50,
                            "active": true
                        },
                        "finishNow": {
                            "price": 2,
                            "priceAll": 3,
                            "priceReduced": 1,
                            "timeReduced": 7200,
                            "timeFree": 300,
                            "active": true
                        },
                        "exchangeOffice": {
                            "price": 1,
                            "active": true
                        },
                        "productionBonus": {
                            "price": 20,
                            "active": true,
                            "duration": 432000,
                            "durationSpeed": 259200,
                            "bonusValue": 25,
                            "bookableWholeGameRound": true
                        },
                        "cropProductionBonus": {
                            "price": 10,
                            "active": true,
                            "duration": 432000,
                            "durationSpeed": 259200,
                            "bonusValue": 25,
                            "bookableWholeGameRound": true
                        },
                        "NPCTrader": {
                            "price": 5,
                            "active": true
                        },
                        "tributeFetchInstantly": {
                            "price": 1,
                            "active": true
                        },
                        "plusAccount": {
                            "price": 10,
                            "active": true,
                            "duration": 432000,
                            "durationSpeed": 259200,
                            "bookableWholeGameRound": true
                        },
                        "starterPackage": {
                            "price": 60,
                            "active": true,
                            "deactivateAfterSignUp": 2592000,
                            "duration": 604800
                        },
                        "buildingMasterSlot": {
                            "price": 50,
                            "price2": 75,
                            "price3": 100,
                            "active": true
                        },
                        "treasureResourcesInstant": {
                            "price": 3,
                            "active": true
                        },
                        "traderArriveInstantly": {
                            "price": 2,
                            "priceMin": 2,
                            "priceMid": 2,
                            "priceMax": 2,
                            "minutesMin": 10,
                            "minutesMid": 60,
                            "active": true
                        },
                        "traderSlot": {
                            "price": 50,
                            "price2": 25,
                            "active": true
                        },
                        "cardgameSingle": {
                            "price": <?php echo max(0, (int)($rcCard['single_gold'] ?? 5)); ?>,
                            "active": true
                        },
                        "cardgame4of5": {
                            "price": <?php echo max(1, (int)($rcCard['four_of_five_gold'] ?? 20)); ?>,
                            "active": true
                        },
                        "halloweenBoost": {
                            "price": 25,
                            "active": <?php echo ($rcSpecial === 'halloween' || $rcChallenge) ? 'true' : 'false'; ?>,
                            "duration": 604800,
                            "durationSpeed": 345600,
                            "bonusValue": <?php echo $hbPct; ?>
                        }
                    },
                    "fetchingDurationMultiplier": 3,
                    "paymentShopDisabled": false,
                    "paymentShopActive": true,
                    "paymentShopReseller": {},
                    "natarVillageActivationTime": 9590400,
                    "endWorldWithWorldWonderLevel": 100,
                    "KingdomConfig": {
                        "treasureInfluenceBonuses": [
                            {
                                "treasures": 100,
                                "factor": 1.25
                            },
                            {
                                "treasures": 200,
                                "factor": 1.35
                            },
                            {
                                "treasures": 300,
                                "factor": 1.5
                            },
                            {
                                "treasures": 400,
                                "factor": 1.65
                            },
                            {
                                "treasures": 500,
                                "factor": 1.8
                            },
                            {
                                "treasures": 600,
                                "factor": 2
                            },
                            {
                                "treasures": 700,
                                "factor": 2.2
                            },
                            {
                                "treasures": 800,
                                "factor": 2.4
                            },
                            {
                                "treasures": 900,
                                "factor": 2.6
                            },
                            {
                                "treasures": 1000,
                                "factor": 2.8
                            },
                            {
                                "treasures": 1250,
                                "factor": 3
                            },
                            {
                                "treasures": 1500,
                                "factor": 3.2
                            },
                            {
                                "treasures": 1750,
                                "factor": 3.4
                            },
                            {
                                "treasures": 2000,
                                "factor": 3.6
                            },
                            {
                                "treasures": 2250,
                                "factor": 3.8
                            },
                            {
                                "treasures": 2500,
                                "factor": 4
                            },
                            {
                                "treasures": 2750,
                                "factor": 4.2
                            },
                            {
                                "treasures": 3000,
                                "factor": 4.4
                            },
                            {
                                "treasures": 3500,
                                "factor": 4.6
                            },
                            {
                                "treasures": 4000,
                                "factor": 5
                            },
                            {
                                "treasures": 4100,
                                "factor": 5.25
                            },
                            {
                                "treasures": 4200,
                                "factor": 5.35
                            },
                            {
                                "treasures": 4300,
                                "factor": 5.5
                            },
                            {
                                "treasures": 4400,
                                "factor": 5.65
                            },
                            {
                                "treasures": 4500,
                                "factor": 5.8
                            },
                            {
                                "treasures": 4600,
                                "factor": 6
                            },
                            {
                                "treasures": 4700,
                                "factor": 6.2
                            },
                            {
                                "treasures": 4800,
                                "factor": 6.4
                            },
                            {
                                "treasures": 4900,
                                "factor": 6.6
                            },
                            {
                                "treasures": 5000,
                                "factor": 6.8
                            },
                            {
                                "treasures": 5250,
                                "factor": 7
                            },
                            {
                                "treasures": 5500,
                                "factor": 7.2
                            },
                            {
                                "treasures": 5750,
                                "factor": 7.4
                            },
                            {
                                "treasures": 6000,
                                "factor": 7.6
                            },
                            {
                                "treasures": 6250,
                                "factor": 7.8
                            },
                            {
                                "treasures": 6500,
                                "factor": 8
                            },
                            {
                                "treasures": 6750,
                                "factor": 8.2
                            },
                            {
                                "treasures": 7000,
                                "factor": 8.4
                            },
                            {
                                "treasures": 7500,
                                "factor": 8.6
                            },
                            {
                                "treasures": 8000,
                                "factor": 9
                            },
                            {
                                "treasures": 8100,
                                "factor": 9.25
                            },
                            {
                                "treasures": 8200,
                                "factor": 9.35
                            },
                            {
                                "treasures": 8300,
                                "factor": 9.5
                            },
                            {
                                "treasures": 8400,
                                "factor": 9.65
                            },
                            {
                                "treasures": 8500,
                                "factor": 9.8
                            },
                            {
                                "treasures": 8600,
                                "factor": 10
                            },
                            {
                                "treasures": 8700,
                                "factor": 10.2
                            },
                            {
                                "treasures": 8800,
                                "factor": 10.4
                            },
                            {
                                "treasures": 8900,
                                "factor": 10.6
                            },
                            {
                                "treasures": 9000,
                                "factor": 10.8
                            },
                            {
                                "treasures": 9250,
                                "factor": 11
                            },
                            {
                                "treasures": 9500,
                                "factor": 11.2
                            },
                            {
                                "treasures": 9750,
                                "factor": 11.4
                            },
                            {
                                "treasures": 10000,
                                "factor": 11.6
                            },
                            {
                                "treasures": 10250,
                                "factor": 11.8
                            },
                            {
                                "treasures": 10500,
                                "factor": 12
                            },
                            {
                                "treasures": 10750,
                                "factor": 12.2
                            },
                            {
                                "treasures": 11000,
                                "factor": 12.4
                            },
                            {
                                "treasures": 11500,
                                "factor": 12.6
                            },
                            {
                                "treasures": 12000,
                                "factor": 13
                            },
                            {
                                "treasures": 12100,
                                "factor": 13.25
                            },
                            {
                                "treasures": 12200,
                                "factor": 13.35
                            },
                            {
                                "treasures": 12300,
                                "factor": 13.5
                            },
                            {
                                "treasures": 12400,
                                "factor": 13.65
                            },
                            {
                                "treasures": 12500,
                                "factor": 13.8
                            },
                            {
                                "treasures": 12600,
                                "factor": 14
                            },
                            {
                                "treasures": 12700,
                                "factor": 14.2
                            },
                            {
                                "treasures": 12800,
                                "factor": 14.4
                            },
                            {
                                "treasures": 12900,
                                "factor": 14.6
                            },
                            {
                                "treasures": 13000,
                                "factor": 14.8
                            },
                            {
                                "treasures": 13250,
                                "factor": 15
                            },
                            {
                                "treasures": 13500,
                                "factor": 15.2
                            },
                            {
                                "treasures": 13750,
                                "factor": 15.4
                            },
                            {
                                "treasures": 14000,
                                "factor": 15.6
                            },
                            {
                                "treasures": 14250,
                                "factor": 15.8
                            },
                            {
                                "treasures": 14500,
                                "factor": 16
                            },
                            {
                                "treasures": 14750,
                                "factor": 16.2
                            },
                            {
                                "treasures": 15000,
                                "factor": 16.4
                            },
                            {
                                "treasures": 15500,
                                "factor": 16.6
                            },
                            {
                                "treasures": 16000,
                                "factor": 17
                            },
                            {
                                "treasures": 16100,
                                "factor": 17.25
                            },
                            {
                                "treasures": 16200,
                                "factor": 17.35
                            },
                            {
                                "treasures": 16300,
                                "factor": 17.5
                            },
                            {
                                "treasures": 16400,
                                "factor": 17.65
                            },
                            {
                                "treasures": 16500,
                                "factor": 17.8
                            },
                            {
                                "treasures": 16600,
                                "factor": 18
                            },
                            {
                                "treasures": 16700,
                                "factor": 18.2
                            },
                            {
                                "treasures": 16800,
                                "factor": 18.4
                            },
                            {
                                "treasures": 16900,
                                "factor": 18.6
                            },
                            {
                                "treasures": 17000,
                                "factor": 18.8
                            },
                            {
                                "treasures": 17250,
                                "factor": 19
                            },
                            {
                                "treasures": 17500,
                                "factor": 19.2
                            },
                            {
                                "treasures": 17750,
                                "factor": 19.4
                            },
                            {
                                "treasures": 18000,
                                "factor": 19.6
                            },
                            {
                                "treasures": 18250,
                                "factor": 19.8
                            },
                            {
                                "treasures": 18500,
                                "factor": 20
                            },
                            {
                                "treasures": 18750,
                                "factor": 20.2
                            },
                            {
                                "treasures": 19000,
                                "factor": 20.4
                            },
                            {
                                "treasures": 19500,
                                "factor": 20.6
                            },
                            {
                                "treasures": 20000,
                                "factor": 21
                            },
                            {
                                "treasures": 20100,
                                "factor": 21.25
                            },
                            {
                                "treasures": 20200,
                                "factor": 21.35
                            },
                            {
                                "treasures": 20300,
                                "factor": 21.5
                            },
                            {
                                "treasures": 20400,
                                "factor": 21.65
                            },
                            {
                                "treasures": 20500,
                                "factor": 21.8
                            },
                            {
                                "treasures": 20600,
                                "factor": 22
                            },
                            {
                                "treasures": 20700,
                                "factor": 22.2
                            },
                            {
                                "treasures": 20800,
                                "factor": 22.4
                            },
                            {
                                "treasures": 20900,
                                "factor": 22.6
                            },
                            {
                                "treasures": 21000,
                                "factor": 22.8
                            },
                            {
                                "treasures": 21250,
                                "factor": 23
                            },
                            {
                                "treasures": 21500,
                                "factor": 23.2
                            },
                            {
                                "treasures": 21750,
                                "factor": 23.4
                            },
                            {
                                "treasures": 22000,
                                "factor": 23.6
                            },
                            {
                                "treasures": 22250,
                                "factor": 23.8
                            },
                            {
                                "treasures": 22500,
                                "factor": 24
                            },
                            {
                                "treasures": 22750,
                                "factor": 24.2
                            },
                            {
                                "treasures": 23000,
                                "factor": 24.4
                            },
                            {
                                "treasures": 23500,
                                "factor": 24.6
                            },
                            {
                                "treasures": 24000,
                                "factor": 25
                            },
                            {
                                "treasures": 24100,
                                "factor": 25.25
                            },
                            {
                                "treasures": 24200,
                                "factor": 25.35
                            },
                            {
                                "treasures": 24300,
                                "factor": 25.5
                            },
                            {
                                "treasures": 24400,
                                "factor": 25.65
                            },
                            {
                                "treasures": 24500,
                                "factor": 25.8
                            },
                            {
                                "treasures": 24600,
                                "factor": 26
                            },
                            {
                                "treasures": 24700,
                                "factor": 26.2
                            },
                            {
                                "treasures": 24800,
                                "factor": 26.4
                            },
                            {
                                "treasures": 24900,
                                "factor": 26.6
                            },
                            {
                                "treasures": 25000,
                                "factor": 26.8
                            },
                            {
                                "treasures": 25250,
                                "factor": 27
                            },
                            {
                                "treasures": 25500,
                                "factor": 27.2
                            },
                            {
                                "treasures": 25750,
                                "factor": 27.4
                            },
                            {
                                "treasures": 26000,
                                "factor": 27.6
                            },
                            {
                                "treasures": 26250,
                                "factor": 27.8
                            },
                            {
                                "treasures": 26500,
                                "factor": 28
                            },
                            {
                                "treasures": 26750,
                                "factor": 28.2
                            },
                            {
                                "treasures": 27000,
                                "factor": 28.4
                            },
                            {
                                "treasures": 27500,
                                "factor": 28.6
                            },
                            {
                                "treasures": 28000,
                                "factor": 29
                            },
                            {
                                "treasures": 28100,
                                "factor": 29.25
                            },
                            {
                                "treasures": 28200,
                                "factor": 29.35
                            },
                            {
                                "treasures": 28300,
                                "factor": 29.5
                            },
                            {
                                "treasures": 28400,
                                "factor": 29.65
                            },
                            {
                                "treasures": 28500,
                                "factor": 29.8
                            },
                            {
                                "treasures": 28600,
                                "factor": 30
                            },
                            {
                                "treasures": 28700,
                                "factor": 30.2
                            },
                            {
                                "treasures": 28800,
                                "factor": 30.4
                            },
                            {
                                "treasures": 28900,
                                "factor": 30.6
                            },
                            {
                                "treasures": 29000,
                                "factor": 30.8
                            },
                            {
                                "treasures": 29250,
                                "factor": 31
                            },
                            {
                                "treasures": 29500,
                                "factor": 31.2
                            },
                            {
                                "treasures": 29750,
                                "factor": 31.4
                            },
                            {
                                "treasures": 30000,
                                "factor": 31.6
                            },
                            {
                                "treasures": 30250,
                                "factor": 31.8
                            },
                            {
                                "treasures": 30500,
                                "factor": 32
                            },
                            {
                                "treasures": 30750,
                                "factor": 32.2
                            },
                            {
                                "treasures": 31000,
                                "factor": 32.4
                            },
                            {
                                "treasures": 31500,
                                "factor": 32.6
                            },
                            {
                                "treasures": 32000,
                                "factor": 33
                            },
                            {
                                "treasures": 32100,
                                "factor": 33.25
                            },
                            {
                                "treasures": 32200,
                                "factor": 33.35
                            },
                            {
                                "treasures": 32300,
                                "factor": 33.5
                            },
                            {
                                "treasures": 32400,
                                "factor": 33.65
                            },
                            {
                                "treasures": 32500,
                                "factor": 33.8
                            },
                            {
                                "treasures": 32600,
                                "factor": 34
                            },
                            {
                                "treasures": 32700,
                                "factor": 34.2
                            },
                            {
                                "treasures": 32800,
                                "factor": 34.4
                            },
                            {
                                "treasures": 32900,
                                "factor": 34.6
                            },
                            {
                                "treasures": 33000,
                                "factor": 34.8
                            },
                            {
                                "treasures": 33250,
                                "factor": 35
                            },
                            {
                                "treasures": 33500,
                                "factor": 35.2
                            },
                            {
                                "treasures": 33750,
                                "factor": 35.4
                            },
                            {
                                "treasures": 34000,
                                "factor": 35.6
                            },
                            {
                                "treasures": 34250,
                                "factor": 35.8
                            },
                            {
                                "treasures": 34500,
                                "factor": 36
                            },
                            {
                                "treasures": 34750,
                                "factor": 36.2
                            },
                            {
                                "treasures": 35000,
                                "factor": 36.4
                            },
                            {
                                "treasures": 35500,
                                "factor": 36.6
                            },
                            {
                                "treasures": 36000,
                                "factor": 37
                            },
                            {
                                "treasures": 36100,
                                "factor": 37.25
                            },
                            {
                                "treasures": 36200,
                                "factor": 37.35
                            },
                            {
                                "treasures": 36300,
                                "factor": 37.5
                            },
                            {
                                "treasures": 36400,
                                "factor": 37.65
                            },
                            {
                                "treasures": 36500,
                                "factor": 37.8
                            },
                            {
                                "treasures": 36600,
                                "factor": 38
                            },
                            {
                                "treasures": 36700,
                                "factor": 38.2
                            },
                            {
                                "treasures": 36800,
                                "factor": 38.4
                            },
                            {
                                "treasures": 36900,
                                "factor": 38.6
                            },
                            {
                                "treasures": 37000,
                                "factor": 38.8
                            },
                            {
                                "treasures": 37250,
                                "factor": 39
                            },
                            {
                                "treasures": 37500,
                                "factor": 39.2
                            },
                            {
                                "treasures": 37750,
                                "factor": 39.4
                            },
                            {
                                "treasures": 38000,
                                "factor": 39.6
                            },
                            {
                                "treasures": 38250,
                                "factor": 39.8
                            },
                            {
                                "treasures": 38500,
                                "factor": 40
                            },
                            {
                                "treasures": 38750,
                                "factor": 40.2
                            },
                            {
                                "treasures": 39000,
                                "factor": 40.4
                            },
                            {
                                "treasures": 39500,
                                "factor": 40.6
                            },
                            {
                                "treasures": 40000,
                                "factor": 41
                            },
                            {
                                "treasures": 40100,
                                "factor": 41.25
                            },
                            {
                                "treasures": 40200,
                                "factor": 41.35
                            },
                            {
                                "treasures": 40300,
                                "factor": 41.5
                            },
                            {
                                "treasures": 40400,
                                "factor": 41.65
                            },
                            {
                                "treasures": 40500,
                                "factor": 41.8
                            },
                            {
                                "treasures": 40600,
                                "factor": 42
                            },
                            {
                                "treasures": 40700,
                                "factor": 42.2
                            },
                            {
                                "treasures": 40800,
                                "factor": 42.4
                            },
                            {
                                "treasures": 40900,
                                "factor": 42.6
                            },
                            {
                                "treasures": 41000,
                                "factor": 42.8
                            },
                            {
                                "treasures": 41250,
                                "factor": 43
                            },
                            {
                                "treasures": 41500,
                                "factor": 43.2
                            },
                            {
                                "treasures": 41750,
                                "factor": 43.4
                            },
                            {
                                "treasures": 42000,
                                "factor": 43.6
                            },
                            {
                                "treasures": 42250,
                                "factor": 43.8
                            },
                            {
                                "treasures": 42500,
                                "factor": 44
                            },
                            {
                                "treasures": 42750,
                                "factor": 44.2
                            },
                            {
                                "treasures": 43000,
                                "factor": 44.4
                            },
                            {
                                "treasures": 43500,
                                "factor": 44.6
                            },
                            {
                                "treasures": 44000,
                                "factor": 45
                            },
                            {
                                "treasures": 44100,
                                "factor": 45.25
                            },
                            {
                                "treasures": 44200,
                                "factor": 45.35
                            },
                            {
                                "treasures": 44300,
                                "factor": 45.5
                            },
                            {
                                "treasures": 44400,
                                "factor": 45.65
                            },
                            {
                                "treasures": 44500,
                                "factor": 45.8
                            },
                            {
                                "treasures": 44600,
                                "factor": 46
                            },
                            {
                                "treasures": 44700,
                                "factor": 46.2
                            },
                            {
                                "treasures": 44800,
                                "factor": 46.4
                            },
                            {
                                "treasures": 44900,
                                "factor": 46.6
                            },
                            {
                                "treasures": 45000,
                                "factor": 46.8
                            },
                            {
                                "treasures": 45250,
                                "factor": 47
                            },
                            {
                                "treasures": 45500,
                                "factor": 47.2
                            },
                            {
                                "treasures": 45750,
                                "factor": 47.4
                            },
                            {
                                "treasures": 46000,
                                "factor": 47.6
                            },
                            {
                                "treasures": 46250,
                                "factor": 47.8
                            },
                            {
                                "treasures": 46500,
                                "factor": 48
                            },
                            {
                                "treasures": 46750,
                                "factor": 48.2
                            },
                            {
                                "treasures": 47000,
                                "factor": 48.4
                            },
                            {
                                "treasures": 47500,
                                "factor": 48.6
                            },
                            {
                                "treasures": 48000,
                                "factor": 49
                            }
                        ],
                        "defaultTreasuriesForKingsAndDukes": 1,
                        "kingdomMaxDukes": 2,
                        "unitedKingdomMaxDukes": 4,
                        "memberLimit": 50,
                        "minimumStartTributesFactorMax": 12,
                        "minimumStartTributes": 1350,
                        "minimumStartTributesDays": 10,
                        "maxStarterTributes": 5000,
                        "unionMinAge": 864000,
                        "relocationInvitationCountLimit": 3,
                        "relocationRestrictionFieldTypes": [
                            "11115",
                            "3339",
                            "3447",
                            "4347",
                            "4437",
                            "3456",
                            "3546",
                            "4356",
                            "4536",
                            "5346",
                            "5436"
                        ],
                        "relocationProtectionHours": 12,
                        "relocationTroopSupplyLimit": 2000,
                        "fealtyPerDay": 500,
                        "fealtyPerTier": 250,
                        "fealtyProductionBonusMultiplier": 1.2,
                        "fealtyNoobMultiplier": 1.5,
                        "fealtyLevels": {
                            "1": 0,
                            "2": 100,
                            "3": 269,
                            "4": 489,
                            "5": 774,
                            "6": 1146,
                            "7": 1628,
                            "8": 2256,
                            "9": 3071,
                            "10": 4132,
                            "11": 5511,
                            "12": 7303,
                            "13": 9633,
                            "14": 12661,
                            "15": 16599,
                            "16": 21717,
                            "17": 28371,
                            "18": 37022,
                            "19": 48267,
                            "20": 62887
                        },
                        "fealtyBonusLevels": [
                            [],
                            [
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                1,
                                1,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                2,
                                2,
                                1,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                3,
                                3,
                                2,
                                -2,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                4,
                                4,
                                3,
                                -3,
                                -3,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                5,
                                5,
                                4,
                                -4,
                                -4,
                                2,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                6,
                                6,
                                5,
                                -5,
                                -5,
                                2.5,
                                24,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                6,
                                -6,
                                -6,
                                3,
                                48,
                                -3,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -7,
                                -7,
                                3.5,
                                72,
                                -3.5,
                                -3.5,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -8,
                                -8,
                                4,
                                96,
                                -4,
                                -4,
                                -4,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -9,
                                -9,
                                4.5,
                                120,
                                -4.5,
                                -4.5,
                                -4.5,
                                -1,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -10,
                                -10,
                                5,
                                144,
                                -5,
                                -5,
                                -5,
                                -1.5,
                                -0.5,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -11,
                                -11,
                                5.5,
                                168,
                                -5.5,
                                -5.5,
                                -5.5,
                                -2,
                                -1,
                                -2,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -12,
                                -12,
                                6,
                                192,
                                -6,
                                -6,
                                -6,
                                -3,
                                -1.5,
                                -3,
                                -1,
                                0,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -13,
                                -13,
                                6.5,
                                216,
                                -6.5,
                                -6.5,
                                -6.5,
                                -4,
                                -2,
                                -4,
                                -1.5,
                                -1.5,
                                0,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -14,
                                -14,
                                7,
                                240,
                                -7,
                                -7,
                                -7,
                                -5,
                                -2.5,
                                -5,
                                -2,
                                -2,
                                -2,
                                0,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -15,
                                -15,
                                7.5,
                                264,
                                -7.5,
                                -7.5,
                                -7.5,
                                -6,
                                -3,
                                -6,
                                -2.5,
                                -2.5,
                                -2.5,
                                6,
                                0,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -16,
                                -16,
                                8,
                                288,
                                -8,
                                -8,
                                -8,
                                -7,
                                -3.5,
                                -7,
                                -3,
                                -3,
                                -3,
                                7,
                                2,
                                0,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -17,
                                -17,
                                8.5,
                                312,
                                -8.5,
                                -8.5,
                                -8.5,
                                -8,
                                -4,
                                -8,
                                -3.5,
                                -3.5,
                                -3.5,
                                8,
                                3,
                                -15,
                                0
                            ],
                            [
                                7,
                                7,
                                7,
                                -18,
                                -18,
                                9,
                                336,
                                -9,
                                -9,
                                -9,
                                -9,
                                -4.5,
                                -9,
                                -4,
                                -4,
                                -4,
                                9,
                                4,
                                -20,
                                -4
                            ]
                        ],
                        "fealtyPrestigeBonuses": [
                            {
                                "minLvl": 1,
                                "bonus": 1
                            },
                            {
                                "minLvl": 1,
                                "bonus": 1
                            },
                            {
                                "minLvl": 2,
                                "bonus": 1
                            },
                            {
                                "minLvl": 2,
                                "bonus": -1
                            },
                            {
                                "minLvl": 3,
                                "bonus": -1
                            },
                            {
                                "minLvl": 3,
                                "bonus": 1
                            },
                            {
                                "minLvl": 4,
                                "bonus": 48
                            },
                            {
                                "minLvl": 4,
                                "bonus": -1
                            },
                            {
                                "minLvl": 5,
                                "bonus": -1
                            },
                            {
                                "minLvl": 5,
                                "bonus": -1
                            },
                            {
                                "minLvl": 6,
                                "bonus": -1
                            },
                            {
                                "minLvl": 6,
                                "bonus": -0.5
                            },
                            {
                                "minLvl": 7,
                                "bonus": -1
                            },
                            {
                                "minLvl": 7,
                                "bonus": -1
                            },
                            {
                                "minLvl": 8,
                                "bonus": -1
                            },
                            {
                                "minLvl": 9,
                                "bonus": -1
                            },
                            {
                                "minLvl": 10,
                                "bonus": 1
                            },
                            {
                                "minLvl": 11,
                                "bonus": 1
                            },
                            {
                                "minLvl": 12,
                                "bonus": -5
                            },
                            {
                                "minLvl": 13,
                                "bonus": -1
                            }
                        ],
                        "robberCampsMinParticipants": 5,
                        "robberCampsMinLaunchParticipants": 10,
                        "robberCampsMaxDifficulty": 10,
                        "robberCampsResourcesModifier": 1,
                        "treasuresNeededForTreasurySlot": 10000
                    },
                    
                    "charLimits": {
                        "shareMessageCharLimit": 160,
                        "societyInvitationCharLimit": 250
                    },
                    "NoobProtectionDays": {
                        "King": 1,
                        "Governor": 7
                    },
                    "DeletionAfterBuyingGoldTimeout": 604800,
                    "maxUsedDailyQuestSlots": 3,
                    "maxDailyQuestsExchanged": 1,
                    "worldRadius": "80",
                    "teahouse": "false",
                    "direction": "ltr",
                    "tzone_offset": 1,
                    "defaultTimeFormat": 0,
                    "tgPaymentDefaultShopVersion": 1,
                    "apiVersion": "0.66.9",
                    "gameLobbyUrl": "<?php echo protocalRemove($lobby_url);?>",
                    "selectableLanguages": <?php echo json_encode($selectableLanguages, JSON_UNESCAPED_UNICODE); ?>,
                    "countryId": "<?php echo $user_lang; ?>",
                    "prestige": {
                        "25": {
                            "bronze": 1,
                            "silver": 0,
                            "gold": 0
                        },
                        "50": {
                            "bronze": 2,
                            "silver": 0,
                            "gold": 0
                        },
                        "100": {
                            "bronze": 3,
                            "silver": 0,
                            "gold": 0
                        },
                        "200": {
                            "bronze": 3,
                            "silver": 1,
                            "gold": 0
                        },
                        "300": {
                            "bronze": 3,
                            "silver": 2,
                            "gold": 0
                        },
                        "400": {
                            "bronze": 0,
                            "silver": 3,
                            "gold": 0
                        },
                        "500": {
                            "bronze": 0,
                            "silver": 3,
                            "gold": 1
                        },
                        "750": {
                            "bronze": 0,
                            "silver": 3,
                            "gold": 2
                        },
                        "1000": {
                            "bronze": 0,
                            "silver": 0,
                            "gold": 3
                        },
                        "2000": {
                            "bronzeBadge": 1,
                            "bronze": 0,
                            "silver": 0,
                            "gold": 0
                        },
                        "5000": {
                            "silverBadge": 1,
                            "bronze": 0,
                            "silver": 0,
                            "gold": 0
                        },
                        "10000": {
                            "goldBadge": 1,
                            "bronze": 0,
                            "silver": 0,
                            "gold": 0
                        }
                    },
                    "trackingActive": true,
                    "siegeSpeedFactor": 2,
                    "minPrestigeForGetAKing": 25,
                    "noobProtection": {
                        "days": {
                            "king": <?php
                                $protRaw = (string)($engine->server->protection ?? '604800');
                                if (strpos($protRaw, '*') !== false) {
                                    $pParts = explode('*', $protRaw);
                                    $protSec = (int)$pParts[0] * (int)$pParts[1];
                                } else {
                                    $protSec = (int)$protRaw;
                                }
                                $protectionDays = max(1, (int)round($protSec / 86400));
                                echo $protectionDays;
                            ?>,
                            "governor": <?php echo $protectionDays; ?>
                        }
                    },
                    "auction": {
                        "previousOwnersPriceInfluence": [1, 0.75, 0.5, 0.33, 0.25]
                    },
                    "kingdomAllianceMerge": <?php echo !empty($rcBal['kingdom_union_enabled']) ? 'true' : 'false'; ?>,
                    "disableKingdomChangesWithWWLevel": 50,
                    "cdnPrefix": "<?php echo $cdn_url . $apiversion; ?>/"
                };
                Travian.Config.movementLimitations = {
                    "maxTotal": 10000,
                    "maxTotalTypes": [1, 2, 3, 4, 5, 6, 7],
                    "maxPerTarget": 50,
                    "maxPerTargetTypes": [3, 4]
                };
                <?php
                $hdrSettingsFile = dirname(__FILE__) . '/../../site_settings.json';
                $hdrSettings = file_exists($hdrSettingsFile) ? (json_decode(file_get_contents($hdrSettingsFile), true) ?: []) : [];
                $hdrHelpUrl = !empty($hdrSettings['help_center_url']) ? trim($hdrSettings['help_center_url']) : 'https://support.kingdoms.com/XX/';
                $hdrDiscordUrl = !empty($hdrSettings['social_discord']) ? trim($hdrSettings['social_discord']) : 'https://discord.gg/traviankingdoms';
                ?>
                Travian.Config.discordUrl = <?php echo json_encode($hdrDiscordUrl, JSON_UNESCAPED_SLASHES); ?>;
                Travian.Config.helpCenter = {
                    "languages": ["en", "de", "tr", "ru"],
                    "knowledgeBaseUrl": <?php echo json_encode($hdrHelpUrl, JSON_UNESCAPED_SLASHES); ?>
                };
                Travian.Config.worldRadius = 80;
                Travian.Config.teahouse = false;
                Travian.Config.questVersion = 2;
                Travian.Config.heroCustomizations = {
                    <?php
                    $hcLocked = [];
                    $hcPurchasable = [];
                    if (!empty($rulesCfg['cosmetics_locked_by_default'])) {
                        $specialCosmetics = array_merge(
                            range(0, 9), [10], range(17, 26), [27], range(32, 36), [37, 38],
                            range(44, 49), [50, 51, 52, 53], range(54, 62), range(63, 71),
                            range(72, 79), range(80, 97), range(98, 104)
                        );
                        $hcLocked['cosmetic'] = array_values(array_unique($specialCosmetics));
                        $hallowMasks = array_merge(range(0, 9), range(17, 26), range(32, 36), range(44, 49), range(54, 62), range(72, 79), range(98, 104));
                        $hcPurchasable['cosmetic'] = [];
                        foreach ($hallowMasks as $hm) {
                            $hcPurchasable['cosmetic'][(string)$hm] = [
                                'currency' => ($rcSpecial === 'halloween') ? 'candy' : 'gold',
                                'price' => ($rcSpecial === 'halloween') ? 1000 : 25,
                            ];
                        }
                        foreach ([37, 50, 63, 80, 105, 53, 71, 92, 93, 94, 95, 96, 97, 82, 83, 84, 85, 86, 64, 65, 10, 27, 38, 52, 67, 68, 69, 70, 87, 88, 89, 90, 91, 51, 66, 81] as $scId) {
                            $hcPurchasable['cosmetic'][(string)$scId] = [
                                'currency' => 'gold',
                                'price' => 30,
                            ];
                        }
                        $hcLocked['cosmetic'][] = 105;
                        $hcLocked['cosmetic'] = array_values(array_unique($hcLocked['cosmetic']));
                    }
                    ?>
                    "hairColors": {"0": "black", "1": "brown", "2": "grey", "3": "red", "4": "yellow", "5": "whiteblonde", "6": "brightbrown", "7": "blueblack", "8": "lightgrey", "9": "pink", "11": "blue", "14": "purple"},
                    "options": {
                        "female": {
                            "color": [0,1,2,3,4,5,6,7,8,9,11,14],
                            "ear": ["0","1","10","11","2","3","4","5","6","7","8","9"],
                            "eye": ["0","1","10","11","12","2","3","4","5","6","7","8","9"],
                            "eyebrow": ["0","1","10","11","2","3","4","5","6","7","8","9"],
                            "hair": ["0","1","10","11","12","13","14","15","16","17","2","3","4","5","6","7","8","9"],
                            "mouth": ["0","1","10","11","2","3","4","5","6","7","8","9"],
                            "nose": ["0","1","10","11","2","3","4","5","6","7","8","9"],
                            "cosmetic": ["None","0","1","2","3","4","5","6","7","8","9","10","11","12","13","14","15","16","17","18","19","20","21","22","23","24","25","26","27","28","29","30","31","32","33","34","35","36","37","38","39","40","41","42","43","44","45","46","47","48","49","50","51","52","53","54","55","56","57","58","59","60","61","62","63","64","65","66","67","68","69","70","71","72","73","74","75","76","77","78","79","80","81","82","83","84","85","86","87","88","89","90","91","92","93","94","95","96","97","98","99","100","101","102","103","104","105"]
                        },
                        "male": {
                            "color": [0,1,2,3,4,5,6,7,8,9,11,14],
                            "beard": ["0","1","10","11","12","2","3","4","5","6","7","8","9"],
                            "ear": ["0","1","10","11","2","3","4","5","6","7","8","9"],
                            "eye": ["0","1","10","11","12","2","3","4","5","6","7","8","9"],
                            "eyebrow": ["0","1","10","11","2","3","4","5","6","7","8","9"],
                            "hair": ["0","1","10","11","12","13","14","16","17","2","3","4","5","6","7","8","9"],
                            "mouth": ["0","1","10","11","2","3","4","5","6","7","8","9"],
                            "nose": ["0","1","10","11","2","3","4","5","6","7","8","9"],
                            "cosmetic": ["None","0","1","2","3","4","5","6","7","8","9","10","11","12","13","14","15","16","17","18","19","20","21","22","23","24","25","26","27","28","29","30","31","32","33","34","35","36","37","38","39","40","41","42","43","44","45","46","47","48","49","50","51","52","53","54","55","56","57","58","59","60","61","62","63","64","65","66","67","68","69","70","71","72","73","74","75","76","77","78","79","80","81","82","83","84","85","86","87","88","89","90","91","92","93","94","95","96","97","98","99","100","101","102","103","104","105"]
                        }
                    },
                    "rules": {
                        "cosmetic": {
                            "77": {"layer": {"ear": "back"}},
                            "81": {"layer": {"ear": "back"}},
                            "82": {"layer": {"ear": "back"}},
                            "83": {"layer": {"ear": "back"}},
                            "84": {"layer": {"ear": "back"}},
                            "85": {"layer": {"ear": "back"}},
                            "86": {"layer": {"ear": "back"}},
                            "92": {"layer": {"ear": "back"}},
                            "95": {"layer": {"ear": "back"}},
                            "103": {"layer": {"ear": "back"}}
                        }
                    },
                    "purchasable": <?php echo json_encode((object)$hcPurchasable); ?>,
                    "locked": <?php echo json_encode((object)$hcLocked); ?>,
                    "legacy": {},
                    "sortOrder": {},
                    "externs": {},
                    "availability": []
                };
                Travian.Config.vacation = {
                    "vacationDays": <?php echo max(1, (int)($rcBal['vacation_days'] ?? 14)); ?>,
                    "minVacationDays": <?php echo max(1, (int)($rcBal['vacation_min_days'] ?? 2)); ?>,
                    "maxVacationDays": <?php echo max(1, (int)($rcBal['vacation_days'] ?? 14)); ?>,
                    "activationTime": <?php echo max(60, (int)($rcBal['vacation_activation_time'] ?? 172800)); ?>
                };
                Travian.Config.balancing = {
                    "treasuryTransformTime": <?php echo max(60, (int)($rcBal['treasury_transform_time'] ?? 86400)); ?>,
                    "treasuryTransformCancelTime": 7200,
                    "apiVersion": "0.120.30",
                    "challenge": <?php echo json_encode(($rcSpecial === 'halloween' || $rcSpecial === 'birthday') ? $rcSpecial : ($rcChallenge ? 'halloween' : '')); ?>,
                    "minPrestigeForGetAKing": Travian.Config.minPrestigeForGetAKing,
                    "noobProtection": {
                        "days": {
                            "king": <?php
                                $protRaw = (string)($engine->server->protection ?? '604800');
                                if (strpos($protRaw, '*') !== false) {
                                    $pParts = explode('*', $protRaw);
                                    $protSec = (int)$pParts[0] * (int)$pParts[1];
                                } else {
                                    $protSec = (int)$protRaw;
                                }
                                $protectionDays = max(1, (int)round($protSec / 86400));
                                echo $protectionDays;
                            ?>,
                            "governor": <?php echo $protectionDays; ?>
                        }
                    },
                    "vacation": {
                        "activationTime": <?php echo max(60, (int)($rcBal['vacation_activation_time'] ?? 172800)); ?>,
                        "minVacationDays": <?php echo max(1, (int)($rcBal['vacation_min_days'] ?? 2)); ?>,
                        "maxVacationDays": <?php echo max(1, (int)($rcBal['vacation_days'] ?? 14)); ?>,
                        "vacationDays": <?php echo max(1, (int)($rcBal['vacation_days'] ?? 14)); ?>
                    }
                };;
                Travian.Config.balancing.heroItems = Travian.Config.heroItems;

                WEB_SOCKET_SWF_LOCATION = "./WebSocketMain.swf";
                for (var i = 0; i < onConfigLoaded.length; i++) {
                    if (typeof (onConfigLoaded[i]) == "function") {
                        onConfigLoaded[i]();
                    }
                }
            });
            fileLoader.addScript('<?php echo $mellon_url; ?>tk/fenster-css.css', function () {}, 'css');
            fileLoader.addScript('<?php echo $mellon_url; ?>tk/fenster-js.js', function () {}, 'js');
            fileLoader.addScript('<?php echo $mellon_url; ?>tk/sdk-js.js', function () {}, 'js');
            fileLoader.addScript('<?php echo $mellon_url; ?>tk/mellonModal.css', function () {}, 'css');
            fileLoader.addScript('<?php echo $cdn_url . $apiversion; ?>/js/quests_version2.js?v=<?php echo filemtime(dirname(dirname(__DIR__)) . "/cdn/" . $apiversion . "/js/quests_version2.js"); ?>');
            <?php
            $mainLangCode = file_exists(dirname(__FILE__) . '/../../cdn/' . $apiversion . '/lang/' . $user_lang . '.js') ? $user_lang : 'en';
            $mainLangPath = dirname(__FILE__) . '/../../cdn/' . $apiversion . '/lang/' . $mainLangCode . '.js';
            $mainLangVer = file_exists($mainLangPath) ? filemtime($mainLangPath) : '0.120.30';
            $questLangCode = file_exists(dirname(__FILE__) . '/../../cdn/' . $apiversion . '/lang/' . $user_lang . '_quests_version2.js') ? $user_lang : 'en';
            $questLangPath = dirname(__FILE__) . '/../../cdn/' . $apiversion . '/lang/' . $questLangCode . '_quests_version2.js';
            $questLangVer = file_exists($questLangPath) ? filemtime($questLangPath) : '0.120.30';
            ?>
            fileLoader.addScript('<?php echo $cdn_url . $apiversion; ?>/lang/<?php echo $mainLangCode; ?>.js?v=<?php echo $mainLangVer; ?>', function () {
                if (window.Travian && window.Travian.txt && typeof config !== 'undefined' && config.siteTitle) {
                    window.Travian.txt.TravianTitle = config.siteTitle;
                }
            }, 'js');
            fileLoader.addScript('<?php echo $cdn_url . $apiversion; ?>/lang/<?php echo $questLangCode; ?>_quests_version2.js?v=<?php echo $questLangVer; ?>', function () {}, 'js');
            fileLoader.addScript('<?php echo $cdn_url . $apiversion; ?>/layout/css/ltr.css?v=<?php echo filemtime(dirname(dirname(__DIR__)) . "/cdn/" . $apiversion . "/layout/css/ltr.css"); ?>')
        </script>
        <?php if ($rcSeason === 'winter' && empty($rulesCfg['snowfall'])): ?>
        <style>body.winter.snowfall .viewBackground:before, body.winter.snowfall #overlayMarkers:before { display: none !important; }</style>
        <?php endif; ?>


        <link ng-if="config['SERVER_ENV'] != 'live'" rel="stylesheet" href="<?php echo $cdn_url . $apiversion; ?>/layout/css/cheatSheetBase.css" type="text/css">
        <!--<link rel="icon" href="layout/favicon.ico?v=5" type="image/x-icon">-->

        <!-- apple related favicons and settings -->
        <meta name="apple-mobile-web-app-capable" content="yes">
        <link rel="apple-touch-icon" sizes="57x57" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/apple-touch-icon-57x57.png?v=2">
        <link rel="apple-touch-icon" sizes="60x60" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/apple-touch-icon-60x60.png?v=2">
        <link rel="apple-touch-icon" sizes="72x72" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/apple-touch-icon-72x72.png?v=2">
        <link rel="apple-touch-icon" sizes="76x76" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/apple-touch-icon-76x76.png?v=2">
        <link rel="apple-touch-icon" sizes="114x114" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/apple-touch-icon-114x114.png?v=2">
        <link rel="apple-touch-icon" sizes="120x120" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/apple-touch-icon-120x120.png?v=2">
        <link rel="apple-touch-icon" sizes="144x144" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/apple-touch-icon-144x144.png?v=2">
        <link rel="apple-touch-icon" sizes="152x152" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/apple-touch-icon-152x152.png?v=2">
        <link rel="apple-touch-icon" sizes="180x180" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/apple-touch-icon-180x180.png?v=2">
        <link rel="mask-icon" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/safari-pinned-tab.svg?v=2" color="#5bbad5">

        <!-- android related favicons and settings -->
        <link rel="manifest" href="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/manifest.json?v=2">
        <meta name="theme-color" content="#7DA100">

        <!-- windows phone related favicons and settings -->
        <meta name="msapplication-tap-highlight" content="no" />
        <meta name="msapplication-config" content="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/browserconfig.xml?v=2" />
        <meta name="application-name" content="<?php echo htmlspecialchars($siteTitle); ?>" />
        <meta name="msapplication-TileColor" content="#da532c" />
        <meta name="msapplication-TileImage" content="<?php echo $cdn_url . $apiversion; ?>/layout/favicons/mstile-144x144.png?v=2" />

        <!-- normal favicons -->
        <link rel="shortcut icon" href="<?php echo htmlspecialchars($siteFavicon); ?>">
        <link rel="icon" type="image/x-icon" href="<?php echo htmlspecialchars($siteFavicon); ?>">

        <script>
            isIE8 = false;
        </script>
        <!--[if lte IE 8]>
        <script type="text/javascript">
                fileLoader.addScript('<?php echo $cdn_url . $apiversion; ?>/layout/css/ie.css');
                fileLoader.addScript('<?php echo $cdn_url . $apiversion; ?>/js/ie-min.js');
                isIE8 = true;
        </script>
        <![endif]-->

        <style type="text/css">
            #userArea .headerButton#userNameButton .text {
                display: inline-block !important;
                margin-right: 5px;
            }
            body {
                overflow: hidden;
                font-family: Verdana, Arial, Helvetica, sans-serif;
                font-weight: normal;
                font-size: 13px;
                line-height: 16px;
            }

            .modalWrapper.adminPanel {
                width: 1520px !important;
                max-width: 97vw !important;
                border-radius: 10px !important;
                box-shadow: 0 18px 50px rgba(0, 0, 0, 0.65), 0 0 0 2px #c8963e !important;
            }
            .modalWrapper.adminPanel .modal,
            .modalWrapper.adminPanel .modalContent {
                width: 100% !important;
                max-width: 100% !important;
                height: calc(92vh - 46px) !important;
                min-height: 620px !important;
                box-sizing: border-box !important;
            }
            .modalWrapper.adminPanel .modalContent {
                padding: 0 !important;
                background: #2b2016 !important;
                overflow: hidden !important;
            }
            .modalWrapper.adminPanel .contentTabulation {
                width: 100% !important;
                height: 100% !important;
            }
            .modalWrapper.adminPanel .adminPanelDialog,
            .modalWrapper.adminPanel iframe {
                width: 100% !important;
                height: calc(92vh - 52px) !important;
                min-height: 600px !important;
                border: none !important;
                display: block !important;
            }
            @media (max-width: 991px) {
                .modalWrapper.adminPanel {
                    width: 99vw !important;
                    max-width: 99vw !important;
                    left: 0.5vw !important;
                    top: 6px !important;
                }
                .modalWrapper.adminPanel .modal,
                .modalWrapper.adminPanel .modalContent,
                .modalWrapper.adminPanel .adminPanelDialog,
                .modalWrapper.adminPanel iframe {
                    height: calc(96vh - 44px) !important;
                    min-height: 460px !important;
                }
            }

            #userArea {
                width: auto !important;
            }
            #adminButton {
                background: #8c1d18 !important;
                border: 1px solid #d48806 !important;
                border-radius: 3px !important;
                padding: 0 6px !important;
                height: 20px !important;
                line-height: 20px !important;
                cursor: pointer !important;
                display: inline-block !important;
                float: right !important;
                visibility: visible !important;
                opacity: 1 !important;
                margin-left: 3px !important;
                color: #ffd700 !important;
                font-size: 11px !important;
                font-weight: bold !important;
                text-decoration: none !important;
                z-index: 100 !important;
            }
            #adminButton:hover {
                background: #a8241e !important;
                box-shadow: 0 0 6px #ffd700 !important;
            }

            .buildingStatusButton, .buildingStatus, .buildingBubble, #resourceView .buildingStatusButton {
                visibility: visible !important;
                opacity: 1 !important;
            }

            /* Anti-flicker / GPU stabilization for icons, sprites, and queue containers */
            .icon, i[class*="icon"], .buildingStatusButton, .questGiver, .questGiverMarker,
            #buildingQueueContainer, .queueContainer, .buildingQueueDragOut,
            .headerButton, .naviIcon, .notificationIcon {
                -webkit-backface-visibility: hidden;
                backface-visibility: hidden;
            }

            <?php
            $brandingFile = dirname(__FILE__) . '/../../branding.json';
            $branding = [
                'loading_logo' => '',
                'loading_bg' => '',
                'loading_bg_color' => '#9CA55B',
                'loading_highlight' => '1',
                'game_logo' => '',
            ];
            if (file_exists($brandingFile)) {
                $bData = json_decode(file_get_contents($brandingFile), true);
                if (is_array($bData)) {
                    $branding = array_merge($branding, $bData);
                }
            }
            $loadingLogoUrl = !empty($branding['loading_logo']) ? $branding['loading_logo'] : ($cdn_url . $apiversion . '/layout/images/illustration/loadingScreen/loading_screen_logo.png');
            $loadingBgUrl = !empty($branding['loading_bg']) ? $branding['loading_bg'] : '';
            $loadingBgColor = !empty($branding['loading_bg_color']) ? $branding['loading_bg_color'] : '#9CA55B';
            $loadingHighlight = isset($branding['loading_highlight']) ? $branding['loading_highlight'] : '1';
            $gameLogoUrl = !empty($branding['game_logo']) ? $branding['game_logo'] : '';
            ?>

            #loadingOverlay {
                position: fixed;
                top: 0;
                right: 0;
                bottom: 0;
                left: 0;
                padding: 20px;
                z-index: 1060;
                font-family: Verdana, Arial, Helvetica, sans-serif;
                font-size: 14px;
                background-color: <?php echo $loadingBgColor; ?>;
                <?php if (!empty($loadingBgUrl)): ?>
                background-image: url('<?php echo $loadingBgUrl; ?>');
                background-size: cover;
                background-position: center;
                background-repeat: no-repeat;
                <?php else: ?>
                background-image: url('<?php echo $loadingLogoUrl; ?>');
                background-repeat: no-repeat;
                background-position: center;
                <?php endif; ?>
            }

            .loadingScreen {
                top: 0;
                right: 0;
                bottom: 0;
                left: 0;
                z-index: 1060;
                position: fixed;
                background-color: <?php echo $loadingBgColor; ?>;
                <?php if (!empty($loadingBgUrl)): ?>
                background-image: url('<?php echo $loadingBgUrl; ?>');
                background-size: cover;
                background-position: center;
                background-repeat: no-repeat;
                <?php endif; ?>
                color: #463f39;
                direction: ltr;
            }

            .loadingScreen .centerArea {
                width: 100%;
                height: 1000px;
                position: absolute;
                top: 50%;
                margin-top: -500px;
            }

            .loadingScreen .centerArea .highlight {
                width: 100%;
                max-width: 647px;
                <?php if ($loadingHighlight == '0'): ?>
                background: none !important;
                <?php elseif ($loadingHighlight != '1'): ?>
                opacity: <?php echo floatval($loadingHighlight); ?>;
                background: radial-gradient(50% 50%, circle closest-side, #D9DBC6 0%, <?php echo $loadingBgColor; ?> 100%);
                <?php else: ?>
                background: radial-gradient(50% 50%, circle closest-side, #D9DBC6 0%, <?php echo $loadingBgColor; ?> 100%);
                <?php endif; ?>
                height: 629px;
                margin: 0 auto;
                top: 21px;
                position: relative;
            }

            .loadingScreen .centerArea .loadingBar {
                background-color: #ccbb8f;
                height: 58px;
                position: absolute;
                top: 50%;
                width: 100%;
                background-color: rgba(0, 0, 0, 0.33);
                margin-top: -29px;
                text-align: center;
            }

            .loadingScreen.unload .centerArea .loadingBar {
                display: none;
            }

            .loadingScreen .centerArea .loadingBar .loadingPercent {
                display: inline-block;
                font-size: 22px;
                left: 2px;
                bottom: 19px;
                position: relative;
                width: 50px;
                color: #f1f0ee;
            }

            .loadingScreen .centerArea .loadingBar .progressBar {
                width: 211px;
                height: 58px;
                position: relative;
                display: inline-block;
            }

            .loadingScreen .loadingBar .progressBar .sword.transparent {
                opacity: 0.4;
                width: 211px;
            }

            .loadingScreen .loadingBar .progressBar .sword {
                height: 100%;
                width: 48px;
                position: absolute;
                background: url('data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAM8AAAAvBAMAAAC264PuAAAAMFBMVEUAAADm5ubZ19dlUET08/PNy8uqpae1sbPCv8Gclpp5Y1WCeXW+u7mddlujmpa2h2W5fRWkAAAAAXRSTlMAQObYZgAAAkhJREFUWMPV2MFr01AcB/AfvJu3dxg48NIMpaJIZpRJqgel/4CWN1BPOnwdbAi2aER7sVAJehSEXEYht4DaLq7t3BBkIAPjyZsQBIsDC/YPGEjMS7KRJ2SO8fJkn0Ogh/KlL7/3+71X+H+QBlKg0gikQKsLIAV6T1WQAfXmZQUtdkAG1KvWQQbUN6ZAAhZ0CmRA696sjGpgQU05QQPzSRtyof0d1BxCHtCSzRdDi1T234AzOQz3DkoPn6tcr1vEk1oG3WHWmFUrtDQeU0oNo+F5LRJSFAVjXN51M71ar8m1Dhdkvby3RWnVMDxv0zSTrx/QSS1VZYRMcZ3h59ZtLMwZGxJohZBJNSqKWH84c18R58RO0pEfpxVFSxnMXWgdJ+LMuhDRa/XlgpsKWqmfJ0VToKeuGgU13Rk85zi6k1iun1WKhkgPoiT9ql3Cz3z/lf81fnQ3pvFRKtY7NQwqaCV8I/j9JtgOAvZ4WzlXnrAEs9X4F30Otr8FPkuLg66UxXqksqVzL+Jf/hffv8QWz/G7lWmMhcZcHqlR1W10cVh1jq07NqsJ9o4KWKCJF2q0j74X+X3Eqk5k0DF3pzMoSrozsA3bFNoZsnpd/261pghz3U537zbXVCn9YIXG47iHR0PANFvkID5pe8yjeW4e8ZzEWsJKplI8lxg2W3YtaNxh2wbuo9GowH79e8Jmnxl69M4Q8seCbrUhfyyopkL+WFD2SfVwnr3l3SYaku5H65sdkIAFSbrDDj7Kuiw/BimQPoK9Hbb/gvLyB0UOPQQTizs9AAAAAElFTkSuQmCC') no-repeat left center;
            }

            .loadingScreen .centerArea .logo {
                background-image: url('<?php echo $loadingLogoUrl; ?>');
                background-repeat: no-repeat;
                background-position: center;
                background-size: contain;
                width: 280px;
                height: 202px;
                margin: 0 auto;
                position: relative;
                top: 188px;
            }

            @media (max-height: 600px) {
                .loadingScreen .centerArea .logo {
                    top: 240px;
                }
            }

            <?php if (!empty($gameLogoUrl)): ?>
            .logo, #header .logo, .header .logo {
                background-image: url('<?php echo $gameLogoUrl; ?>') !important;
                background-repeat: no-repeat !important;
                background-size: contain !important;
            }
            <?php endif; ?>

            .loadingScreen .centerArea .loadingText {
                text-align: center;
                position: relative;
                bottom: 56px;
            }

            .loadingScreen.unload .centerArea .loadingText {
                bottom: 156px;
            }

            .loadingScreen .centerArea .loadingText .action {
                font-weight: bold;
                font-size: 22px;
            }

            .loadingScreen.unload .centerArea .loadingText .action {
                display: none;
            }

            .loadingScreen .centerArea .loadingText .action.backToLobby {
                display: none;
            }

            .loadingScreen.unload .centerArea .loadingText .action.backToLobby {
                display: block;
            }

            .loadingScreen .centerArea .loadingText .avatarOnGameworld {
                font-size: 22px;
                line-height: 0;
            }

            .loadingScreen .centerArea .loadingText .errorMessage {
                padding-bottom: 31px;
                line-height: 22px;
            }

            .loadingScreen .centerArea .loadingText .randomText {
                font-size: 18px;
                font-style: italic;
                line-height: 35px;
            }

            .loadingScreen.unload .centerArea .loadingText .randomText.backToLobby {
                display: block;
            }

            .loadingScreen.unload .centerArea .loadingText .randomText {
                display: none;
            }

            .loadingScreen .centerArea .loadingText .randomText.backToLobby {
                display: none;
            }

            .loadingScreen .centerArea .loadingText hr {
                width: 560px;
                max-width: 88vw;
                border-top: 1px solid #7b736d;
                border-bottom: 1px solid #ABA7A4;
                margin-top: -13px;
                display: block;
            }

            .loadingScreen .centerArea .loadingText>div {
                height: 40px;
            }

            /* === FULL MOBILE RESPONSIVE LAYER (<= 820px; desktop > 820px untouched) === */
            html, body {
                touch-action: manipulation;
                overscroll-behavior: none;
            }
            .communityChallenge .challengeContainer .challengeIFrame {
                height: 1020px !important;
                width: 950px;
                display: block;
                border: 0;
            }
            #tkMobileHud {
                display: none;
            }
            @media (min-width: 821px) {
                #tkMobileHud {
                    display: none !important;
                }
            }
            @media (max-width: 820px) {
                /* Hide Desktop HUD chrome cleanly — Angular controllers stay alive in memory */
                #layoutHeader,
                #sidebarMenu,
                #footer,
                .notificationsContainer,
                #userArea,
                #chatFooterBar,
                .questCurrentTask,
                .buildingQueue,
                #troopsOverview,
                #notepads,
                .screenInfoOverlay,
                #helpNotifications,
                #map .zoomBar,
                #map .toolbar,
                #map .filterBar,
                #map .coordinateInput,
                #map .mapControls,
                #debugMenu {
                    display: none !important;
                }

                /* Fullscreen viewport for Village, Resources, and Map (prevents 0x0 body on direct mobile load) */
                html,
                body {
                    width: 100vw !important;
                    height: 100dvh !important;
                    min-width: 0 !important;
                    min-height: 100dvh !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    overflow: hidden !important;
                }
                .mainContentWrapper,
                .ingameContentContainer,
                .ingameContentContainer .mainContentBackground {
                    width: 100vw !important;
                    height: 100dvh !important;
                    top: 0 !important;
                    left: 0 !important;
                    margin: 0 !important;
                }

                /* Show Mobile HUD once logged in */
                body.tk-mob-logged-in #tkMobileHud {
                    display: block !important;
                    position: fixed;
                    inset: 0;
                    z-index: 995;
                    pointer-events: none;
                    font-family: 'Roboto', -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif;
                    user-select: none;
                    -webkit-user-select: none;
                }

                /* === TOP ROW 1: Official APK cc_infobar.xml (bg_infobar_ornament + bg_info_bar_kingdoms + village spinner + bg_info_bar_hero) === */
                #tkmTopRow1 {
                    position: fixed;
                    top: 0;
                    left: 0;
                    right: 0;
                    height: 48px;
                    background:
                        url('/apk_ui/bg_infobar_ornament.png') repeat-x center top / auto 27px,
                        url('/apk_ui/bg_info_bar_header.png') center top / 100% 100% no-repeat;
                    border-bottom: 1px solid #9e988c;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    padding: 0;
                    box-sizing: border-box;
                    pointer-events: auto;
                    z-index: 1062;
                }
                #tkMobileHud i[class] {
                    display: inline-block;
                    position: relative;
                    flex-shrink: 0;
                }
                #tkMobileHud img.tkm-apk-ico {
                    display: block;
                    object-fit: contain;
                    pointer-events: none;
                    flex-shrink: 0;
                }
                #tkMobileHud.tk-modal-open #tkmTopRow1 {
                    display: none !important;
                }
                #tkmKingdomBtn {
                    width: 52px;
                    height: 46px;
                    background: url('/apk_ui/bg_info_bar_kingdoms.png') left center / 100% 100% no-repeat;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding-right: 4px;
                    position: relative;
                    cursor: pointer;
                    flex-shrink: 0;
                    box-sizing: border-box;
                }
                #tkmKingdomBtn img {
                    width: 30px;
                    height: 30px;
                }
                #tkmKingdomBtn:active,
                #tkmHeroBtn:active {
                    transform: scale(0.96);
                }
                #tkmVillageSwitcher {
                    flex: 1;
                    max-width: 244px;
                    height: 36px;
                    margin: 0 6px;
                    background: url('/apk_ui/btn_infobar_village.png') center center / 100% 100% no-repeat;
                    border: 1px solid #aba498;
                    border-radius: 5px 5px 14px 14px;
                    box-shadow: 0 2px 4px rgba(0,0,0,0.18), inset 0 1px 0 #fff;
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    padding: 0 4px;
                    box-sizing: border-box;
                }
                .tkm-vil-arrow {
                    width: 26px;
                    height: 32px;
                    border: none;
                    background: transparent;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    cursor: pointer;
                    padding: 0;
                }
                .tkm-vil-arrow img {
                    width: 13px;
                    height: 20px;
                    object-fit: contain;
                    pointer-events: none;
                }
                #tkmVillageNameBtn {
                    flex: 1;
                    min-width: 0;
                    border: none;
                    background: transparent;
                    font-size: 13px;
                    font-weight: 700;
                    color: #1f1c18;
                    text-align: center;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    cursor: pointer;
                    padding: 0 4px;
                }
                #tkmHeroBtn {
                    width: 54px;
                    height: 46px;
                    background: url('/apk_ui/bg_info_bar_hero.png') right center / 100% 100% no-repeat;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding-left: 3px;
                    position: relative;
                    cursor: pointer;
                    flex-shrink: 0;
                    box-sizing: border-box;
                }
                #tkmHeroSocket {
                    position: relative;
                    width: 36px;
                    height: 36px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                }
                #tkmHeroCanvas {
                    width: 34px;
                    height: 34px;
                    border-radius: 50%;
                    background: #e7e3da;
                    display: block;
                }
                #tkmHeroHpSvg {
                    position: absolute;
                    inset: -3px;
                    width: 42px;
                    height: 42px;
                    transform: rotate(-90deg);
                    pointer-events: none;
                }
                #tkmHeroStatusDot {
                    position: absolute;
                    bottom: -2px;
                    left: -2px;
                    width: 12px;
                    height: 12px;
                    border-radius: 50%;
                    background: #65a30d;
                    border: 1.5px solid #fff;
                    box-shadow: 0 1px 3px rgba(0,0,0,0.35);
                }

                /* === TOP ROW 2: Official APK 5-Column Resource + Gold/Silver Bar === */
                #tkmResRow {
                    position: fixed;
                    top: 48px;
                    left: 0;
                    right: 0;
                    height: 39px;
                    background: #f8f7f4;
                    border-bottom: 1px solid #b8b2a6;
                    box-shadow: 0 2px 6px rgba(0,0,0,0.18);
                    display: grid;
                    grid-template-columns: repeat(4, minmax(0, 1fr)) 72px;
                    pointer-events: auto;
                    z-index: 1061;
                    box-sizing: border-box;
                }
                #tkMobileHud.tk-modal-open #tkmResRow {
                    top: 0 !important;
                }
                .tkm-res-cell {
                    border-right: 1px solid #dfdbd2;
                    padding: 2px 4px 1px;
                    display: flex;
                    flex-direction: column;
                    justify-content: space-between;
                    cursor: pointer;
                    min-width: 0;
                    box-sizing: border-box;
                }
                .tkm-res-top {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    gap: 2px;
                    line-height: 1;
                }
                .tkm-res-ico {
                    width: 15px;
                    height: 15px;
                    flex-shrink: 0;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                }
                .tkm-res-ico img {
                    width: 15px;
                    height: 15px;
                    object-fit: contain;
                }
                .tkm-res-val {
                    font-size: 11.5px;
                    font-weight: 800;
                    color: #1c1917;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                }
                .tkm-res-bar {
                    width: 100%;
                    height: 4px;
                    background: url('/apk_ui/bg_info_bar_resources_empty.png') center center / 100% 100% no-repeat;
                    border-radius: 2px;
                    overflow: hidden;
                }
                .tkm-res-fill {
                    height: 100%;
                    width: 0%;
                    background: #65a30d;
                    transition: width 0.25s ease;
                }
                .tkm-res-fill.full {
                    background: #b91c1c;
                }
                .tkm-res-prod {
                    font-size: 9.5px;
                    font-weight: 600;
                    color: #44403c;
                    text-align: right;
                    line-height: 1;
                }
                .tkm-cur-cell {
                    display: flex;
                    flex-direction: column;
                    justify-content: center;
                    padding: 2px 5px;
                    gap: 2px;
                    background: url('/apk_ui/bg_info_bar_gold_silver_default.png') center center / 100% 100% no-repeat;
                }
                .tkm-cur-line {
                    display: flex;
                    align-items: center;
                    justify-content: space-between;
                    font-size: 11px;
                    font-weight: 800;
                    color: #1c1917;
                    line-height: 1.15;
                    cursor: pointer;
                }
                .tkm-cur-line img {
                    width: 14px;
                    height: 14px;
                    object-fit: contain;
                }

                /* Modal-Open Centered Village Trapezoid Tab (Official APK bg_info_bar_village_name.png) */
                #tkmModalVillageTab {
                    display: none;
                    position: fixed;
                    top: 39px;
                    left: 50%;
                    transform: translateX(-50%);
                    min-width: 164px;
                    max-width: 68vw;
                    height: 22px;
                    padding: 0 22px 2px;
                    background: url('/apk_ui/bg_info_bar_village_name.png') center top / 100% 100% no-repeat;
                    border: none;
                    font-size: 11.5px;
                    font-weight: 700;
                    color: #1e1b18;
                    align-items: center;
                    justify-content: center;
                    white-space: nowrap;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    z-index: 1060;
                    pointer-events: auto;
                    box-sizing: border-box;
                }
                #tkMobileHud.tk-modal-open #tkmModalVillageTab {
                    display: flex !important;
                }

                /* === FLOATING SIDE RAILS & QUEUE TABS (Official APK ac_playground_foreground.xml) === */
                #tkmRightRail {
                    position: fixed;
                    top: 94px;
                    right: 6px;
                    display: flex;
                    flex-direction: column;
                    gap: 6px;
                    pointer-events: auto;
                    z-index: 998;
                }
                .tkm-float-circle {
                    width: 44px;
                    height: 44px;
                    background: url('/apk_ui/btn_nf_bell.png') center center / 100% 100% no-repeat;
                    border: none;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    cursor: pointer;
                    position: relative;
                    padding: 0;
                    filter: drop-shadow(0 2px 4px rgba(0,0,0,0.3));
                }
                .tkm-float-circle:active {
                    background-image: url('/apk_ui/btn_nf_bell_highlight.png');
                    transform: scale(0.95);
                }
                .tkm-float-circle img {
                    width: 22px;
                    height: 22px;
                    object-fit: contain;
                    pointer-events: none;
                }
                #tkmBottomLeftTab {
                    position: fixed;
                    bottom: 62px;
                    left: 0;
                    width: 44px;
                    height: 46px;
                    background: url('/apk_ui/btn_queue_building_arrow.png') left center / 100% 100% no-repeat;
                    border: none;
                    filter: drop-shadow(0 2px 5px rgba(0,0,0,0.32));
                    cursor: pointer;
                    pointer-events: auto;
                    z-index: 998;
                }
                #tkmBottomLeftTab.has-active {
                    background-image: url('/apk_ui/btn_queue_building_arrow_active.png');
                }
                #tkmBottomRightCluster {
                    position: fixed;
                    bottom: 62px;
                    right: 0;
                    display: flex;
                    flex-direction: column;
                    align-items: flex-end;
                    gap: 6px;
                    pointer-events: auto;
                    z-index: 998;
                }
                .tkm-right-edge-btn {
                    width: 44px;
                    height: 46px;
                    background: url('/apk_ui/btn_queue_troops_arrow.png') right center / 100% 100% no-repeat;
                    border: none;
                    filter: drop-shadow(0 2px 5px rgba(0,0,0,0.32));
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    cursor: pointer;
                    position: relative;
                }
                .tkm-right-edge-btn.map-pin {
                    width: 40px;
                    height: 38px;
                    background: url('/apk_ui/btn_small_default.png') center center / 100% 100% no-repeat;
                    margin-right: 4px;
                }
                .tkm-right-edge-btn.attack-alert {
                    background-image: url('/apk_ui/bg_queue_troops_arrow_left_red.png');
                }
                #tkMobileHud.tk-modal-open #tkmRightRail,
                #tkMobileHud.tk-modal-open #tkmBottomLeftTab,
                #tkMobileHud.tk-modal-open #tkmBottomRightCluster,
                #tkMobileHud.tk-modal-open #tkmBottomDock {
                    display: none !important;
                }

                /* Count Badge */
                .tkm-cnt-badge {
                    position: absolute;
                    top: -3px;
                    right: -2px;
                    min-width: 17px;
                    height: 17px;
                    padding: 0 4px;
                    border-radius: 9px;
                    background: linear-gradient(180deg, #ef4444 0%, #b91c1c 100%);
                    color: #fff;
                    font-size: 10px;
                    font-weight: 800;
                    display: none;
                    align-items: center;
                    justify-content: center;
                    border: 1.5px solid #fff;
                    box-shadow: 0 1px 3px rgba(0,0,0,0.4);
                    box-sizing: border-box;
                }
                .tkm-cnt-badge.green {
                    background: linear-gradient(180deg, #84cc16 0%, #4d7c0f 100%);
                }

                /* === BOTTOM SCROLLABLE OPTIONS BAR (1:1 APK cc_optionsbar.xml) === */
                #tkmBottomDock {
                    position: fixed;
                    bottom: 0;
                    left: 0;
                    right: 0;
                    height: 56px;
                    background: url('/apk_ui/bg_optionsbar_default.png') repeat-x center bottom / auto 54px;
                    box-shadow: 0 -2px 10px rgba(0,0,0,0.24);
                    display: flex;
                    align-items: center;
                    pointer-events: auto;
                    z-index: 1000;
                    box-sizing: border-box;
                }
                #tkmDockScroll {
                    width: 100%;
                    height: 66px;
                    margin-top: -10px;
                    padding: 10px 14px 2px;
                    display: flex;
                    align-items: center;
                    gap: 4px;
                    overflow-x: auto;
                    overflow-y: visible;
                    -webkit-overflow-scrolling: touch;
                    scrollbar-width: none;
                    box-sizing: border-box;
                }
                #tkmDockScroll::-webkit-scrollbar {
                    display: none;
                }
                .tkm-dock-edge-hint {
                    position: absolute;
                    top: 50%;
                    transform: translateY(-50%);
                    width: 14px;
                    height: 36px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-size: 14px;
                    font-weight: 900;
                    color: #57534e;
                    background: linear-gradient(90deg, rgba(240,241,242,0.92), rgba(240,241,242,0));
                    pointer-events: none;
                    z-index: 3;
                }
                .tkm-dock-edge-hint.right {
                    right: 0;
                    background: linear-gradient(270deg, rgba(240,241,242,0.92), rgba(240,241,242,0));
                }
                .tkm-dock-edge-hint.left {
                    left: 0;
                }
                .tkm-dock-rect {
                    flex: 0 0 47px;
                    width: 47px;
                    height: 42px;
                    background: url('/apk_ui/btn_optionsbar_default.png') center center / 100% 100% no-repeat;
                    border: none;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    cursor: pointer;
                    position: relative;
                    padding: 0;
                }
                .tkm-dock-rect img {
                    width: 28px;
                    height: 28px;
                    object-fit: contain;
                    pointer-events: none;
                }
                .tkm-dock-rect:active {
                    background-image: url('/apk_ui/btn_optionsbar_default_pressed.png');
                    transform: scale(0.95);
                }
                .tkm-dock-circle {
                    flex: 0 0 54px;
                    width: 54px;
                    height: 54px;
                    margin-top: -8px;
                    border-radius: 50%;
                    background: url('/apk_ui/btn_optionsbar_main.png') center center / 100% 100% no-repeat;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    cursor: pointer;
                    position: relative;
                    padding: 0;
                    box-sizing: border-box;
                }
                .tkm-dock-circle img {
                    width: 44px;
                    height: 44px;
                    border-radius: 50%;
                    object-fit: contain;
                    pointer-events: none;
                }
                .tkm-dock-circle:active {
                    background-image: url('/apk_ui/btn_optionsbar_main_pressed.png');
                }
                .tkm-dock-circle.active {
                    box-shadow: 0 0 0 3px #95bc1c, 0 3px 9px rgba(0,0,0,0.38);
                }

                /* Popover Drawers (Building Queue, Troops, Village List, Quick Menu) */
                .tkm-hud-drawer {
                    display: none;
                    position: fixed;
                    z-index: 1080;
                    background: linear-gradient(180deg, #fcfbf9 0%, #eae6de 100%);
                    border: 1.5px solid #aba498;
                    border-radius: 12px;
                    box-shadow: 0 8px 26px rgba(0,0,0,0.42);
                    padding: 10px;
                    pointer-events: auto;
                    max-height: 58dvh;
                    overflow-y: auto;
                    -webkit-overflow-scrolling: touch;
                    box-sizing: border-box;
                }
                .tkm-hud-drawer.open {
                    display: block !important;
                }
                #tkmQueueDrawer {
                    bottom: 106px;
                    left: 6px;
                    width: min(310px, 90vw);
                }
                #tkmTroopsDrawer {
                    bottom: 106px;
                    right: 6px;
                    width: min(310px, 90vw);
                }
                #tkmMenuDrawer {
                    top: 94px;
                    right: 52px;
                    width: 224px;
                }
                #tkmVilDrawer {
                    top: 52px;
                    left: 50%;
                    transform: translateX(-50%);
                    width: min(290px, 90vw);
                }
                .tkm-menu-item {
                    width: 100%;
                    padding: 9px 10px;
                    border-radius: 8px;
                    border: 1px solid #d5d0c5;
                    background: #fff;
                    margin-bottom: 6px;
                    display: flex;
                    align-items: center;
                    gap: 8px;
                    font-size: 13px;
                    font-weight: 700;
                    color: #26231f;
                    cursor: pointer;
                    text-align: left;
                    box-sizing: border-box;
                }
                .tkm-menu-item:last-child {
                    margin-bottom: 0;
                }

                /* =========================================================================
                   FULL-SHEET MOBILE MODALS (<= 820px) — MATCHES OFFICIAL APP SCREENSHOTS
                   ========================================================================= */
                #modalWindowBlocker {
                    background: rgba(12, 16, 22, 0.45) !important;
                    z-index: 1040 !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro):not(.screenFlashNotification):not(.ng-hide) {
                    position: fixed !important;
                    top: 64px !important;
                    bottom: 6px !important;
                    left: 2vw !important;
                    right: 2vw !important;
                    width: 96vw !important;
                    max-width: 96vw !important;
                    min-width: 0 !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    transform: none !important;
                    z-index: 1050 !important;
                    display: flex !important;
                    flex-direction: column !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro):not(.screenFlashNotification) > .modal {
                    position: relative !important;
                    top: 0 !important;
                    left: 0 !important;
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    height: 100% !important;
                    max-height: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    transform: none !important;
                    background: #f4f2ed !important;
                    border: 1px solid #bdb7ab !important;
                    border-radius: 6px !important;
                    box-shadow: 0 8px 28px rgba(0, 0, 0, 0.45) !important;
                    display: flex !important;
                    flex-direction: column !important;
                    overflow: visible !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .backgroundFlare {
                    display: none !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .modal > .modalContent {
                    position: relative !important;
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    height: 100% !important;
                    max-height: 100% !important;
                    min-height: 0 !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    display: flex !important;
                    flex-direction: column !important;
                    overflow: visible !important;
                    background: #ffffff !important;
                    border-radius: 6px !important;
                    box-sizing: border-box !important;
                }

                /* Official APK fr_base_card.xml Header Ribbon (bg_card_header_main.png + btn_card_close.png) */
                .modalWrapper:not(.adminPanel):not(.intro) .modal .modalContent .modalDecoration {
                    display: block !important;
                    position: absolute !important;
                    top: -3px !important;
                    left: -8px !important;
                    right: -8px !important;
                    height: 52px !important;
                    z-index: 6 !important;
                    pointer-events: none !important;
                    background: url('/apk_ui/bg_card_header_main.png') center top / 100% 100% no-repeat !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .modal .modalContent .modalDecoration::before,
                .modalWrapper:not(.adminPanel):not(.intro) .modal .modalContent .modalDecoration::after {
                    display: none !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .modalContent > .contentHeader,
                .modalWrapper:not(.adminPanel):not(.intro) .modalContent > div[ng-include] > .contentHeader,
                .modalWrapper:not(.adminPanel):not(.intro) .modalContent > .gameWorldHeader {
                    position: relative !important;
                    top: 0 !important;
                    left: 0 !important;
                    right: 0 !important;
                    width: 100% !important;
                    min-height: 46px !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 9px 46px !important;
                    background: transparent !important;
                    border-bottom: none !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    text-align: center !important;
                    flex-shrink: 0 !important;
                    z-index: 8 !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .modalContent > .contentHeader::before,
                .modalWrapper:not(.adminPanel):not(.intro) .modalContent > .contentHeader::after {
                    display: none !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .contentHeader h2 {
                    position: static !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    width: auto !important;
                    background: none !important;
                    font-size: 15.5px !important;
                    font-weight: 800 !important;
                    color: #191715 !important;
                    line-height: 1.25 !important;
                    text-shadow: none !important;
                    text-align: center !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .functionPanel,
                .modalWrapper:not(.adminPanel):not(.intro) .functionBar {
                    position: absolute !important;
                    top: 4px !important;
                    right: 8px !important;
                    left: auto !important;
                    width: 36px !important;
                    height: 36px !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    z-index: 25 !important;
                    background: none !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .functionPanel a.closeWindow {
                    position: static !important;
                    width: 36px !important;
                    height: 36px !important;
                    background: url('/apk_ui/btn_card_close.png') center center / 100% 100% no-repeat !important;
                    border: none !important;
                    box-shadow: none !important;
                    display: block !important;
                    margin: 0 !important;
                    padding: 0 !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .functionPanel a.closeWindow .decoration {
                    display: none !important;
                }

                /* Flex Body + Bottom-Docked Main Tabs + Top Scrollable Subtabs */
                .modalWrapper:not(.adminPanel):not(.intro) .modalBody,
                .modalWrapper:not(.adminPanel):not(.intro) .heightTransitionContent {
                    flex: 1 1 auto !important;
                    min-height: 0 !important;
                    height: auto !important;
                    max-height: none !important;
                    width: 100% !important;
                    display: flex !important;
                    flex-direction: column !important;
                    overflow: hidden !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .contentTabulation,
                .modalWrapper:not(.adminPanel):not(.intro) [tabulation] {
                    flex: 1 1 auto !important;
                    min-height: 0 !important;
                    width: 100% !important;
                    display: flex !important;
                    flex-direction: column !important;
                    overflow: hidden !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation.maintab,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation.maintab {
                    order: 99 !important;
                    flex-shrink: 0 !important;
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    width: 100% !important;
                    min-height: 50px !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 4px !important;
                    gap: 4px !important;
                    background: #ccc7bc !important;
                    border-top: 1px solid #b0aa9e !important;
                    display: flex !important;
                    flex-wrap: nowrap !important;
                    overflow-x: auto !important;
                    scrollbar-width: none !important;
                    -webkit-overflow-scrolling: touch !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation.maintab::-webkit-scrollbar,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation.maintab::-webkit-scrollbar,
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation.subtab::-webkit-scrollbar,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation.subtab::-webkit-scrollbar {
                    display: none !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation.maintab a.tab,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation.maintab a.tab {
                    flex: 1 1 0 !important;
                    min-width: 0 !important;
                    height: 44px !important;
                    margin: 0 !important;
                    padding: 4px 4px !important;
                    top: 0 !important;
                    border-radius: 4px !important;
                    border: 1px solid #b5afa3 !important;
                    background: linear-gradient(180deg, #eeece7 0%, #cfcabe 100%) !important;
                    box-shadow: inset 0 1px 0 #fff !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    text-align: center !important;
                    color: #3d3832 !important;
                    font-size: 11.5px !important;
                    font-weight: 700 !important;
                    line-height: 1.12 !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation.maintab a.tab.active,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation.maintab a.tab.active {
                    background: linear-gradient(180deg, #b5d93c 0%, #92ba1e 55%, #7ea314 100%) !important;
                    border-color: #65860d !important;
                    box-shadow: inset 0 1px 0 rgba(255,255,255,0.55) !important;
                    color: #1b2605 !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .reportSearch {
                    position: absolute !important;
                    top: 6px !important;
                    left: 10px !important;
                    z-index: 25 !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .reportSearch > span.tabulation.maintab {
                    order: 0 !important;
                    min-height: 0 !important;
                    width: auto !important;
                    padding: 0 !important;
                    background: transparent !important;
                    border: none !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .reportSearch > span.tabulation.maintab > a.tab {
                    width: 34px !important;
                    height: 34px !important;
                    flex: 0 0 34px !important;
                    border-radius: 50% !important;
                    padding: 0 !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .reportSearch .searchWrapper {
                    position: fixed !important;
                    top: 112px !important;
                    left: 4vw !important;
                    right: 4vw !important;
                    width: 92vw !important;
                    z-index: 40 !important;
                    background: #fff !important;
                    padding: 6px !important;
                    border-radius: 6px !important;
                    box-shadow: 0 4px 14px rgba(0,0,0,0.3) !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation.subtab,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation.subtab {
                    order: 0 !important;
                    flex-shrink: 0 !important;
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    width: 100% !important;
                    min-height: 40px !important;
                    margin: 0 !important;
                    padding: 4px 6px !important;
                    gap: 4px !important;
                    background: #dcd8cf !important;
                    border-bottom: 1px solid #c2bdb1 !important;
                    display: flex !important;
                    flex-wrap: nowrap !important;
                    overflow-x: auto !important;
                    -webkit-overflow-scrolling: touch !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation.subtab a.tab,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation.subtab a.tab {
                    flex: 0 0 auto !important;
                    height: 32px !important;
                    margin: 0 !important;
                    padding: 4px 10px !important;
                    top: 0 !important;
                    border-radius: 4px !important;
                    border: 1px solid #b5afa3 !important;
                    background: linear-gradient(180deg, #f6f4f0 0%, #d5d0c5 100%) !important;
                    display: inline-flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    font-size: 12px !important;
                    font-weight: 700 !important;
                    color: #3a352f !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation.subtab a.tab.active,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation.subtab a.tab.active {
                    background: linear-gradient(180deg, #b5d93c 0%, #8eb51c 100%) !important;
                    border-color: #65860d !important;
                    color: #1b2605 !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation a.tab::before,
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation a.tab::after,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation a.tab::before,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation a.tab::after {
                    display: none !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) nav.tabulation a.tab .content,
                .modalWrapper:not(.adminPanel):not(.intro) span.tabulation a.tab .content {
                    background: none !important;
                    border: none !important;
                    box-shadow: none !important;
                    padding: 0 !important;
                    margin: 0 !important;
                    height: auto !important;
                    line-height: 1.15 !important;
                    position: static !important;
                }

                /* Scrollable Content Region inside Modals */
                .modalWrapper:not(.adminPanel):not(.intro) .tabulationContent {
                    order: 1 !important;
                    flex: 1 1 auto !important;
                    min-height: 0 !important;
                    height: auto !important;
                    max-height: none !important;
                    width: 100% !important;
                    padding: 8px !important;
                    overflow-y: auto !important;
                    overflow-x: hidden !important;
                    -webkit-overflow-scrolling: touch !important;
                    box-sizing: border-box !important;
                }
                /* Header ng-include wrappers (e.g. Reports search header) must stay hug-content */
                .modalWrapper:not(.adminPanel):not(.intro) .modalContent > div[ng-include] {
                    flex: 0 0 auto !important;
                    padding: 0 !important;
                    overflow: visible !important;
                }
                /* Modals without .heightTransitionContent / .modalBody (e.g. Small dialogs) */
                .modalWrapper:not(.adminPanel):not(.intro) .modalContent:not(:has(.heightTransitionContent)):not(:has(.modalBody)) > div:not(.modalDecoration):not(.functionPanel):not(.contentHeader):not(.gameWorldHeader):not([ng-include]):not(.inWindowPopupWrapper):not(window-overlay) {
                    flex: 1 1 auto !important;
                    min-height: 0 !important;
                    max-width: 100% !important;
                    overflow-y: auto !important;
                    overflow-x: hidden !important;
                    -webkit-overflow-scrolling: touch !important;
                    padding: 8px !important;
                    box-sizing: border-box !important;
                }
                /* Disable desktop custom JS scrollbar locking inside mobile modals */
                .modalWrapper:not(.adminPanel):not(.intro) .scrollable,
                .modalWrapper:not(.adminPanel):not(.intro) .scrollArea,
                .modalWrapper:not(.adminPanel):not(.intro) .scrollContent {
                    height: auto !important;
                    max-height: none !important;
                    width: 100% !important;
                    overflow: visible !important;
                    position: relative !important;
                    top: 0 !important;
                    left: 0 !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .scrollBar {
                    display: none !important;
                }

                /* Responsive 100% Reflow for Inner Modal Layouts (Reports, Quests, Stats, Hero, Shop, IGM, Building) */
                .modalWrapper:not(.adminPanel):not(.intro) table {
                    max-width: 100% !important;
                    width: 100% !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .allianceReports,
                .modalWrapper:not(.adminPanel):not(.intro) .allianceReports .reportsMain,
                .modalWrapper:not(.adminPanel):not(.intro) .allianceReports .reportFilter,
                .modalWrapper:not(.adminPanel):not(.intro) .allianceReports .reportBody,
                .modalWrapper:not(.adminPanel):not(.intro) .statistics,
                .modalWrapper:not(.adminPanel):not(.intro) .questBook,
                .modalWrapper:not(.adminPanel):not(.intro) .questBook .questList,
                .modalWrapper:not(.adminPanel):not(.intro) .questBook .questDetails,
                .modalWrapper:not(.adminPanel):not(.intro) .hero,
                .modalWrapper:not(.adminPanel):not(.intro) .hero .inventory,
                .modalWrapper:not(.adminPanel):not(.intro) .hero .attributes,
                .modalWrapper:not(.adminPanel):not(.intro) .hero .adventures,
                .modalWrapper:not(.adminPanel):not(.intro) .profile,
                .modalWrapper:not(.adminPanel):not(.intro) .profile .playerProfile,
                .modalWrapper:not(.adminPanel):not(.intro) .shop,
                .modalWrapper:not(.adminPanel):not(.intro) .society,
                .modalWrapper:not(.adminPanel):not(.intro) .igm,
                .modalWrapper:not(.adminPanel):not(.intro) .building,
                .modalWrapper:not(.adminPanel):not(.intro) .villagesOverview,
                .modalWrapper:not(.adminPanel):not(.intro) .productionOverview,
                .modalWrapper:not(.adminPanel):not(.intro) .welcomeScreen,
                .modalWrapper:not(.adminPanel):not(.intro) .sendTroops {
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    float: none !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .questBook {
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 10px !important;
                    height: auto !important;
                }
                .modalWrapper:not(.adminPanel):not(.intro) .igm .conversationsList,
                .modalWrapper:not(.adminPanel):not(.intro) .igm .conversationContent,
                .modalWrapper:not(.adminPanel):not(.intro) .profile .leftSide,
                .modalWrapper:not(.adminPanel):not(.intro) .profile .rightSide {
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    float: none !important;
                    position: relative !important;
                    left: auto !important;
                    right: auto !important;
                    top: auto !important;
                    box-sizing: border-box !important;
                }

                /* Proportional fit for 950px Community Challenge iframe inside mobile sheet */
                .modalWrapper .communityChallenge .challengeContainer {
                    width: 100% !important;
                    overflow-x: hidden !important;
                    overflow-y: auto !important;
                }
                .modalWrapper .communityChallenge .challengeContainer .challengeIFrame {
                    transform-origin: top left !important;
                    transform: scale(0.36) !important;
                    margin-bottom: -640px !important;
                }

                .modalWrapper.paymentShop .modal,
                .modalWrapper.paymentShop .modalContent,
                .modalWrapper.paymentShop iframe,
                .jqFensterModal,
                .jqFensterModal .jqFensterModalContent,
                .jqFensterModal iframe {
                    min-width: 0 !important;
                    width: 96vw !important;
                    max-width: 96vw !important;
                }

                /* ============================================================================
                 * 1:1 OFFICIAL APK PREMIUM SHOP MODAL ("Seçkin özellikler" / "Muhteşem Teklifler")
                 * Applies ONLY at <= 820px; Desktop (> 820px) Shop remains 100% untouched.
                 * ============================================================================ */
                .modalWrapper.shop:not(.adminPanel):not(.intro) .modal .modalContent .modalDecoration,
                .modalWrapper:not(.adminPanel):not(.intro):has(.shop) .modal .modalContent .modalDecoration {
                    display: block !important;
                    top: -6px !important;
                    left: -8px !important;
                    right: -8px !important;
                    height: 55px !important;
                    background: url('/apk_ui/bg_card_header_premium_shop_main.png') center top / 100% 100% no-repeat !important;
                }
                .modalWrapper.shop .modal.specialHeader .contentHeader::before,
                .modalWrapper.shop .modal.specialHeader .contentHeader::after,
                .modalWrapper.shop .modal.specialHeader .contentHeader h2::before,
                .modalWrapper.shop .modal.specialHeader .contentHeader h2::after,
                .modalWrapper.shop .modal.specialHeader .contentHeader h2 > span::before,
                .modalWrapper.shop .modal.specialHeader .contentHeader h2 > span::after,
                .modalWrapper:has(.shop) .modal.specialHeader .contentHeader::before,
                .modalWrapper:has(.shop) .modal.specialHeader .contentHeader::after,
                .modalWrapper:has(.shop) .modal.specialHeader .contentHeader h2::before,
                .modalWrapper:has(.shop) .modal.specialHeader .contentHeader h2::after,
                .modalWrapper:has(.shop) .modal.specialHeader .contentHeader h2 > span::before,
                .modalWrapper:has(.shop) .modal.specialHeader .contentHeader h2 > span::after {
                    display: none !important;
                    content: none !important;
                }
                .modalWrapper.shop .modal.specialHeader .contentHeader h2 > span,
                .modalWrapper:has(.shop) .modal.specialHeader .contentHeader h2 > span {
                    position: static !important;
                    top: auto !important;
                    color: #191715 !important;
                    font-size: 15.5px !important;
                    font-weight: 800 !important;
                }
                .modalWrapper .modalContent .shop {
                    display: flex !important;
                    flex-direction: column !important;
                    width: 100% !important;
                    height: 100% !important;
                    min-height: 0 !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: #f3f1ec !important;
                    overflow: hidden !important;
                }
                .modalWrapper .modalContent > div:has(> .shop) {
                    padding: 0 !important;
                    overflow: hidden !important;
                    display: flex !important;
                    flex-direction: column !important;
                }
                .modalWrapper .shop .shopHeader {
                    display: none !important;
                }
                .modalWrapper .shop.paymentMethodSelection .shopHeader,
                .modalWrapper .shop.payment .shopHeader,
                .modalWrapper .shop.purchaseConfirmation .shopHeader,
                .modalWrapper .shop.purchaseCompleted .shopHeader {
                    display: block !important;
                    flex: 0 0 auto !important;
                    height: auto !important;
                    width: 100% !important;
                    padding: 4px 8px !important;
                    margin: 0 !important;
                    background: #e5e1d8 !important;
                    border-bottom: 1px solid #c5bfb2 !important;
                    position: relative !important;
                }
                .modalWrapper .shop .shopHeader .promotionBanner {
                    display: none !important;
                }
                .modalWrapper .shop .shopHeader .shopSteps {
                    position: static !important;
                    width: 100% !important;
                    margin: 0 !important;
                }
                .modalWrapper .shop .shopHeader .shopSteps td.step {
                    padding: 2px 3px !important;
                    text-align: center !important;
                }
                .modalWrapper .shop .shopHeader .shopSteps td.step .stepLink {
                    font-size: 10.5px !important;
                    font-weight: 700 !important;
                    line-height: 1.15 !important;
                    display: block !important;
                    padding: 3px 4px !important;
                    border-radius: 4px !important;
                }

                .modalWrapper .shop .shopContent {
                    flex: 1 1 auto !important;
                    min-height: 0 !important;
                    width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    position: relative !important;
                    display: flex !important;
                    flex-direction: column !important;
                    overflow: hidden !important;
                    background: #f3f1ec !important;
                }
                .modalWrapper .shop .shopContent > [tabulation] {
                    flex: 1 1 auto !important;
                    min-height: 0 !important;
                    width: 100% !important;
                    display: flex !important;
                    flex-direction: column !important;
                    overflow: hidden !important;
                }

                /* Top 2-Tier APK Segmented Sub-Tab Strip (Muhteşem Teklifler | VIP Mağaza) */
                #tkmShopSubbar {
                    order: 0 !important;
                    flex: 0 0 auto !important;
                    width: 100% !important;
                    padding: 6px 12px !important;
                    background: #e6e4de !important;
                    border-bottom: 1px solid #d0ccc2 !important;
                    box-sizing: border-box !important;
                    z-index: 5 !important;
                }
                #tkmShopSubbar .tkm-shop-subseg {
                    display: flex !important;
                    width: 100% !important;
                    height: 36px !important;
                    border: 1px solid #a9a49b !important;
                    background: #ccc9c2 !important;
                    box-sizing: border-box !important;
                }
                #tkmShopSubbar .tkm-shop-subbtn {
                    flex: 1 1 0 !important;
                    min-width: 0 !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    text-align: center !important;
                    padding: 2px 6px !important;
                    font-size: 12.5px !important;
                    font-weight: 600 !important;
                    color: #6a665f !important;
                    background: #ccc9c2 !important;
                    border-right: 1px solid #a9a49b !important;
                    cursor: pointer !important;
                    user-select: none !important;
                    line-height: 1.15 !important;
                }
                #tkmShopSubbar .tkm-shop-subbtn:last-child {
                    border-right: none !important;
                }
                #tkmShopSubbar .tkm-shop-subbtn.active {
                    background: #ffffff !important;
                    color: #191715 !important;
                    font-weight: 700 !important;
                }

                /* Scrollable Shop Card Feed */
                .modalWrapper .shop .shopContent .tabContent {
                    order: 1 !important;
                    flex: 1 1 auto !important;
                    min-height: 0 !important;
                    width: 100% !important;
                    height: auto !important;
                    float: none !important;
                    margin: 0 !important;
                    padding: 10px 12px 16px !important;
                    overflow-y: auto !important;
                    overflow-x: hidden !important;
                    -webkit-overflow-scrolling: touch !important;
                    background: #f3f1ec !important;
                    box-sizing: border-box !important;
                }

                /* Bottom 4-Button APK Main Shop Bar (Muhteşem Teklifler | Güçlendirmeler | Altın Satın Al | Kart oyunu) */
                .modalWrapper .shop .shopContent nav.tabulation.vertical,
                .modalWrapper.shop .modalContent .shop .shopContent .tabulation.vertical {
                    order: 99 !important;
                    flex: 0 0 auto !important;
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    right: auto !important;
                    bottom: auto !important;
                    float: none !important;
                    width: 100% !important;
                    min-height: 54px !important;
                    height: 54px !important;
                    margin: 0 !important;
                    padding: 4px !important;
                    gap: 4px !important;
                    background: #ccc7bc !important;
                    border-right: none !important;
                    border-top: 1px solid #ada79b !important;
                    display: flex !important;
                    flex-direction: row !important;
                    align-items: stretch !important;
                    box-sizing: border-box !important;
                    z-index: 10 !important;
                }
                .modalWrapper .shop .shopContent nav.tabulation.vertical a.tab,
                .modalWrapper.shop .modalContent .shop .shopContent .tabulation.vertical .tab {
                    flex: 1 1 0 !important;
                    min-width: 0 !important;
                    width: auto !important;
                    height: 45px !important;
                    margin: 0 !important;
                    padding: 3px 4px !important;
                    position: relative !important;
                    top: 0 !important;
                    left: 0 !important;
                    border-radius: 4px !important;
                    border: 1px solid #b5afa3 !important;
                    background: linear-gradient(180deg, #efede8 0%, #cecabf 100%) !important;
                    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.85) !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    text-align: center !important;
                    color: #6b665e !important;
                    box-sizing: border-box !important;
                }
                /* VipShop (5) and Exchange (6) are accessed via the top APK sub-bar */
                .modalWrapper .shop .shopContent nav.tabulation.vertical a.tab:nth-child(5),
                .modalWrapper .shop .shopContent nav.tabulation.vertical a.tab:nth-child(6) {
                    display: none !important;
                }
                .modalWrapper .shop .shopContent nav.tabulation.vertical a.tab .tabIcon,
                .modalWrapper .shop .shopContent nav.tabulation.vertical a.tab .arrow,
                .modalWrapper .shop .shopContent nav.tabulation.vertical a.tab .tabSaleBanner {
                    display: none !important;
                }
                .modalWrapper .shop .shopContent nav.tabulation.vertical a.tab h4,
                .modalWrapper.shop .modalContent .shop .shopContent .tabulation.vertical .tab h4 {
                    position: static !important;
                    right: auto !important;
                    width: 100% !important;
                    margin: 0 !important;
                    padding: 0 2px !important;
                    font-size: 11.5px !important;
                    font-weight: 700 !important;
                    line-height: 1.15 !important;
                    color: inherit !important;
                    text-align: center !important;
                    white-space: normal !important;
                    word-break: break-word !important;
                }
                .modalWrapper .shop .shopContent nav.tabulation.vertical a.tab.active,
                .modalWrapper .shop[data-tkm-curtab="VipShop"] .shopContent nav.tabulation.vertical a.tab:nth-child(1),
                .modalWrapper .shop[data-tkm-curtab="Exchange"] .shopContent nav.tabulation.vertical a.tab:nth-child(3) {
                    background: linear-gradient(180deg, #b8dc40 0%, #94bc20 55%, #7fa514 100%) !important;
                    border-color: #65860d !important;
                    box-shadow: 0 0 0 2px #ffffff, inset 0 1px 0 rgba(255, 255, 255, 0.55) !important;
                    color: #162004 !important;
                }

                /* Hide desktop bottom footer unless in Checkout or Voucher step */
                .modalWrapper .shop > .shopFooter {
                    display: none !important;
                }
                .modalWrapper .shop.paymentMethodSelection > .shopFooter,
                .modalWrapper .shop.payment > .shopFooter,
                .modalWrapper .shop.purchaseConfirmation > .shopFooter,
                .modalWrapper .shop.purchaseCompleted > .shopFooter,
                .modalWrapper .shop.voucherRedemption > .shopFooter {
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 8px !important;
                    flex: 0 0 auto !important;
                    position: relative !important;
                    width: 100% !important;
                    height: auto !important;
                    padding: 8px 12px 10px !important;
                    background: #e6e2d8 !important;
                    border-top: 1px solid #c2bcb0 !important;
                    box-sizing: border-box !important;
                    z-index: 12 !important;
                }
                .modalWrapper .shop > .shopFooter .shopCountryDropdown,
                .modalWrapper .shop > .shopFooter .shopLinks {
                    display: none !important;
                }
                .modalWrapper .shop:not(.voucherRedemption) > .shopFooter .voucherForm {
                    display: none !important;
                }

                /* Unlock Carousel & Vertical Card Stack for Deals, Boosts, Gold, VIP */
                .modalWrapper .shop .tabContent .premiumDeals,
                .modalWrapper .shop .tabContent .boostOffers,
                .modalWrapper .shop .tabContent .creditPackages,
                .modalWrapper .shop .tabContent .vipShop {
                    width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 0 !important;
                }
                .modalWrapper .shop .tabContent .carousel,
                .modalWrapper .shop .tabContent .carousel .itemContainer,
                .modalWrapper .shop .tabContent .carousel .items {
                    width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    position: relative !important;
                    overflow: visible !important;
                }
                .modalWrapper .shop .tabContent .carousel .pages {
                    display: none !important;
                }
                .modalWrapper .shop .tabContent .carousel .items {
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 14px !important;
                }
                .modalWrapper .shop .tabContent .carousel .items > div {
                    width: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    float: none !important;
                }
                .modalWrapper .shop .tabContent .vipShop {
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 14px !important;
                }

                /* === 1:1 APK HORIZONTAL BANNER CARD ANATOMY (Deals, Boosts, VIP, Gold) === */
                .modalWrapper .shop .tabContent .packageContainer,
                .modalWrapper.shop .modalContent .shop .shopContent .tabContent .carousel .items .packageContainer {
                    position: relative !important;
                    display: block !important;
                    float: none !important;
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    border-radius: 12px !important;
                    border: 1px solid #b5afa2 !important;
                    background: #ffffff !important;
                    box-shadow: 0 3px 9px rgba(0, 0, 0, 0.22) !important;
                    overflow: hidden !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .premiumPackage {
                    position: relative !important;
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: none !important;
                    border: none !important;
                    box-shadow: none !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .premiumPackage::before,
                .modalWrapper .shop .tabContent .packageContainer .premiumPackage::after,
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground::before,
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground::after,
                .modalWrapper .shop .tabContent .packageContainer .packageLabel::before,
                .modalWrapper .shop .tabContent .packageContainer .packageLabel::after,
                .modalWrapper .shop .tabContent .packageContainer .topDecoration,
                .modalWrapper .shop .tabContent .packageContainer .bottomDecoration {
                    display: none !important;
                    content: none !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageContent,
                .modalWrapper .shop .tabContent .packageContainer .packageContentBox {
                    position: relative !important;
                    display: flex !important;
                    flex-direction: column !important;
                    width: 100% !important;
                    height: auto !important;
                    min-height: 0 !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: none !important;
                    border: none !important;
                    box-shadow: none !important;
                }

                /* Section 1: Top Silver Title Bar (Kış Paketi / Başlangıç Teklifi / Travian Plus) */
                .modalWrapper .shop .tabContent .packageContainer .packageLabel:not(.doubleLabel) {
                    order: 1 !important;
                    position: static !important;
                    width: 100% !important;
                    min-height: 33px !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 6px 34px !important;
                    background: linear-gradient(180deg, #f5f3ee 0%, #d4cfc3 100%) !important;
                    border-bottom: 1px solid #bfb9ac !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    text-align: center !important;
                    box-sizing: border-box !important;
                    z-index: 3 !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageLabel:not(.doubleLabel) .labelText {
                    position: static !important;
                    width: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    font-size: 13.5px !important;
                    font-weight: 800 !important;
                    color: #181614 !important;
                    line-height: 1.2 !important;
                    text-shadow: 0 1px 0 rgba(255, 255, 255, 0.75) !important;
                    text-align: center !important;
                }
                /* Duration pill ("7 gün" / "Süre: Tüm tur") anchored at bottom-right of banner (1:1 APK) */
                .modalWrapper .shop .tabContent .packageContainer .packageLabel .packageDuration {
                    position: absolute !important;
                    top: 116px !important;
                    right: 8px !important;
                    left: auto !important;
                    width: auto !important;
                    padding: 2px 9px !important;
                    border-radius: 8px !important;
                    background: rgba(255, 255, 255, 0.93) !important;
                    border: 1px solid rgba(0, 0, 0, 0.12) !important;
                    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.22) !important;
                    font-size: 11.5px !important;
                    font-weight: 800 !important;
                    color: #191715 !important;
                    line-height: 1.25 !important;
                    text-shadow: none !important;
                    z-index: 7 !important;
                }

                /* Section 2: Middle Panoramic Scenic Illustration Banner (114px) */
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground {
                    order: 2 !important;
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    width: 100% !important;
                    height: 114px !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    overflow: hidden !important;
                    background: url('/apk_ui/bg_premium_shop_background_placeholder.png') center center / cover no-repeat !important;
                    cursor: pointer !important;
                }
                .modalWrapper .shop .tabContent .creditPackages .packageContainer .packageImageBackground {
                    height: 108px !important;
                    background: url('/apk_ui/bg_premium_gold_shop_item_background_placeholder.png') center center / cover no-repeat !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground:has(.shop_plusAccountBg_huge_illu) {
                    background-image: url('/apk_ui/bg_shop_plus.png') !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground:has(.shop_productionBonusBg_huge_illu) {
                    background-image: url('/apk_ui/bg_shop_prod.png') !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground:has(.shop_cropProductionBonusBg_huge_illu) {
                    background-image: url('/apk_ui/bg_shop_crop.png') !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground:has(.shop_fealtyProductionBonusBg_huge_illu) {
                    background-image: url('/apk_ui/bg_shop_fealty.png') !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground:has(.shop_vipOfferBgFeatured_large_illu) {
                    background-image: url('/apk_ui/bg_shop_vip_featured.png') !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground:has(.shop_vipOfferBg_large_illu) {
                    background-image: url('/apk_ui/bg_shop_vip.png') !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground > i,
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground > img[src*="package_bg.svg"] {
                    display: none !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageImageBackground > img:not([src*="package_bg.svg"]) {
                    width: 100% !important;
                    height: 100% !important;
                    object-fit: cover !important;
                    display: block !important;
                }

                /* Centered Pedestal Product Icon over the Scenic Banner */
                .modalWrapper .shop .tabContent .packageContainer > .packageImage,
                .modalWrapper .shop .tabContent .premiumDeals .carousel .items .packageContainer.payment > .packageImage,
                .modalWrapper .shop .tabContent .boostOffers .carousel .items .packageContainer.payment > .packageImage {
                    position: absolute !important;
                    top: 90px !important;
                    left: 50% !important;
                    margin: 0 !important;
                    transform: translate(-50%, -50%) !important;
                    transform-origin: center center !important;
                    z-index: 5 !important;
                    pointer-events: none !important;
                }
                .modalWrapper .shop .tabContent .creditPackages .packageContainer > .packageImage {
                    top: 54px !important;
                    transform: translate(-50%, -50%) !important;
                }
                .modalWrapper .shop .tabContent .packageContainer > .packageImage > img {
                    width: 78px !important;
                    height: 78px !important;
                    object-fit: contain !important;
                    display: block !important;
                    filter: drop-shadow(0 3px 5px rgba(0, 0, 0, 0.32)) !important;
                }
                .modalWrapper .shop .tabContent .creditPackages .packageContainer > .packageImage > img {
                    width: 86px !important;
                    height: 86px !important;
                }

                /* Top-Left Pocket Watch Timer / State Pill (ic_premium_shop_watch.png) */
                .modalWrapper .shop .tabContent .packageContainer .packageState {
                    position: absolute !important;
                    top: 41px !important;
                    left: 12px !important;
                    right: auto !important;
                    width: auto !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 3px 10px 3px 26px !important;
                    border-radius: 12px !important;
                    background: rgba(255, 255, 255, 0.94) !important;
                    border: 1px solid rgba(0, 0, 0, 0.14) !important;
                    box-shadow: 0 2px 5px rgba(0, 0, 0, 0.24) !important;
                    color: #191715 !important;
                    font-size: 11.5px !important;
                    font-weight: 800 !important;
                    line-height: 1.25 !important;
                    z-index: 7 !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageState::before {
                    content: '' !important;
                    position: absolute !important;
                    left: -5px !important;
                    top: 50% !important;
                    transform: translateY(-50%) !important;
                    width: 27px !important;
                    height: 27px !important;
                    background: url('/apk_ui/ic_premium_shop_watch.png') center center / contain no-repeat !important;
                }

                /* Bottom-Right Quantity Pill ("5/5", "1/1", "Kalan: 3") */
                .modalWrapper .shop .tabContent .packageContainer .packageQuantity {
                    position: absolute !important;
                    top: 116px !important;
                    right: 8px !important;
                    left: auto !important;
                    bottom: auto !important;
                    width: auto !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 2px 9px !important;
                    border-radius: 8px !important;
                    background: rgba(255, 255, 255, 0.94) !important;
                    border: 1px solid rgba(0, 0, 0, 0.14) !important;
                    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.22) !important;
                    color: #191715 !important;
                    font-size: 11.5px !important;
                    font-weight: 800 !important;
                    line-height: 1.25 !important;
                    z-index: 7 !important;
                }

                /* Bottom-Left Slanted Red Discount Tag ("-33%", "-30%", "-50%") */
                .modalWrapper .shop .tabContent .packageContainer .discount {
                    position: absolute !important;
                    top: 121px !important;
                    left: 10px !important;
                    right: auto !important;
                    width: 64px !important;
                    height: 30px !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    border: none !important;
                    box-shadow: none !important;
                    background: transparent url('/apk_ui/bg_premium_shop_promo_badge_promo.png') center center / 100% 100% no-repeat !important;
                    transform: rotate(-15deg) !important;
                    color: #ffffff !important;
                    font-size: 13px !important;
                    font-weight: 800 !important;
                    text-shadow: 0 1px 2px rgba(0, 0, 0, 0.45) !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    z-index: 9 !important;
                }

                /* Top-Right Info Toggle Pill & Expandable Bundle Contents Drawer */
                .tkm-bundle-info-btn {
                    position: absolute !important;
                    top: 40px !important;
                    right: 8px !important;
                    width: 24px !important;
                    height: 24px !important;
                    border-radius: 50% !important;
                    background: rgba(255, 255, 255, 0.92) !important;
                    border: 1px solid rgba(0, 0, 0, 0.18) !important;
                    box-shadow: 0 1px 4px rgba(0, 0, 0, 0.22) !important;
                    color: #292524 !important;
                    font-size: 13px !important;
                    font-weight: 800 !important;
                    font-style: italic !important;
                    font-family: Georgia, serif !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    z-index: 8 !important;
                    cursor: pointer !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageItems {
                    order: 3 !important;
                    display: none !important;
                    width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 8px 12px !important;
                    background: #faf8f3 !important;
                    border-top: 1px solid #e2ddd1 !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .shop .tabContent .packageContainer.tk-bundle-open .packageItems {
                    display: block !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageItems table.itemList td {
                    padding: 3px 5px !important;
                    font-size: 12px !important;
                    color: #292524 !important;
                    vertical-align: middle !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageItems table.itemList td:first-child {
                    width: 34px !important;
                }
                .modalWrapper .shop .tabContent .packageContainer .packageItems table.itemList td:first-child i {
                    transform: scale(0.65) !important;
                    transform-origin: left center !important;
                    margin: -8px -12px -8px 0 !important;
                    display: block !important;
                }

                .modalWrapper .shop .tabContent .packageContainer .packageOptionCheckbox {
                    order: 4 !important;
                    position: static !important;
                    width: 100% !important;
                    padding: 6px 12px !important;
                    margin: 0 !important;
                    background: #f7f5ef !important;
                    border-top: 1px solid #e2ddd1 !important;
                    font-size: 12px !important;
                    display: flex !important;
                    align-items: center !important;
                    gap: 6px !important;
                    box-sizing: border-box !important;
                }

                /* Section 3: Full-Width APK Bottom Action Bar (Gold / Real-Money / Silver) */
                .modalWrapper .shop .tabContent .packageContainer button.packageButton,
                .modalWrapper .shop .tabContent .packageContainer .purchasedLabel {
                    order: 5 !important;
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    right: auto !important;
                    bottom: auto !important;
                    width: 100% !important;
                    min-width: 100% !important;
                    height: 40px !important;
                    min-height: 40px !important;
                    margin: 0 !important;
                    padding: 0 16px !important;
                    border: none !important;
                    border-top: 1px solid #c9b042 !important;
                    border-radius: 0 0 11px 11px !important;
                    background: url('/apk_ui/btn_card_gold.png') center center / 100% 100% no-repeat !important;
                    box-shadow: none !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .shop .tabContent .packageContainer button.packageButton::before,
                .modalWrapper .shop .tabContent .packageContainer button.packageButton::after {
                    display: none !important;
                }
                .modalWrapper .shop .tabContent .packageContainer.payment button.packageButton,
                .modalWrapper .shop .tabContent .packageContainer button.packageButton:not(.premium):not([currency="silver"]) {
                    background: url('/apk_ui/btn_card_real_money.png') center center / 100% 100% no-repeat !important;
                    border-top-color: #6c8f15 !important;
                }
                .modalWrapper .shop .tabContent .packageContainer button.packageButton[currency="silver"],
                .modalWrapper .shop .tabContent .packageContainer .purchasedLabel {
                    background: url('/apk_ui/btn_card_default.png') center center / 100% 100% no-repeat !important;
                    border-top-color: #b5afa3 !important;
                }
                .modalWrapper .shop .tabContent .packageContainer button.packageButton.disabled {
                    filter: grayscale(0.75) opacity(0.72) !important;
                }
                .modalWrapper .shop .tabContent .packageContainer button.packageButton > .content {
                    position: static !important;
                    width: 100% !important;
                    height: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: none !important;
                    border: none !important;
                    box-shadow: none !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    gap: 6px !important;
                }
                .modalWrapper .shop .tabContent .packageContainer button.packageButton > .content > .innerText {
                    font-size: 14.5px !important;
                    font-weight: 800 !important;
                    color: #191715 !important;
                    text-shadow: 0 1px 0 rgba(255, 255, 255, 0.5) !important;
                }
                /* 1:1 APK Gold/Silver Price Bar: show centered [coin + amount] without redundant label */
                .modalWrapper .shop .tabContent .packageContainer button.packageButton:has(.price.gold) > .content > .innerText {
                    display: none !important;
                }
                .modalWrapper .shop .tabContent .packageContainer button.packageButton > .content > .price.gold {
                    position: static !important;
                    display: inline-flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    gap: 5px !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: none !important;
                    border: none !important;
                    font-size: 17px !important;
                    font-weight: 800 !important;
                    color: #181614 !important;
                    text-shadow: 0 1px 0 rgba(255, 255, 255, 0.55) !important;
                }
                .modalWrapper .shop .tabContent .packageContainer button.packageButton .unit_gold_small_illu {
                    width: 20px !important;
                    height: 20px !important;
                    margin: 0 !important;
                    background: url('/apk_ui/ic_gold.png') center center / contain no-repeat !important;
                    display: inline-block !important;
                }
                .modalWrapper .shop .tabContent .packageContainer button.packageButton .unit_silver_small_illu {
                    width: 20px !important;
                    height: 20px !important;
                    margin: 0 !important;
                    background: url('/apk_ui/ic_silver.png') center center / contain no-repeat !important;
                    display: inline-block !important;
                }

                /* Gold Credit Packages (APK cell_payment_product.xml: Banner + Green Split Bar [Gold | Price]) */
                .modalWrapper .shop .tabContent .creditPackages .packageContainer .packageLabel.doubleLabel {
                    order: 3 !important;
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    width: 100% !important;
                    height: 42px !important;
                    margin: 0 !important;
                    padding: 0 14px !important;
                    background: url('/apk_ui/btn_card_real_money.png') center center / 100% 100% no-repeat !important;
                    border-top: 1px solid #6c8f15 !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: space-between !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .shop .tabContent .creditPackages .packageContainer .packageLabel.doubleLabel .goldValue {
                    position: static !important;
                    display: inline-flex !important;
                    align-items: center !important;
                    gap: 6px !important;
                    font-size: 17px !important;
                    font-weight: 800 !important;
                    color: #162204 !important;
                    margin: 0 !important;
                    padding: 0 !important;
                }
                .modalWrapper .shop .tabContent .creditPackages .packageContainer .packageLabel.doubleLabel .goldValue::before {
                    content: '' !important;
                    width: 21px !important;
                    height: 21px !important;
                    background: url('/apk_ui/ic_gold.png') center center / contain no-repeat !important;
                    flex-shrink: 0 !important;
                }
                .modalWrapper .shop .tabContent .creditPackages .packageContainer .packageLabel.doubleLabel .originalGoldValue {
                    font-size: 12px !important;
                    text-decoration: line-through !important;
                    opacity: 0.65 !important;
                }
                .modalWrapper .shop .tabContent .creditPackages .packageContainer .packageLabel.doubleLabel .priceValue {
                    position: static !important;
                    font-size: 15.5px !important;
                    font-weight: 800 !important;
                    color: #162204 !important;
                    padding-left: 12px !important;
                    border-left: 1px solid rgba(22, 34, 4, 0.25) !important;
                    margin: 0 !important;
                }
                .modalWrapper .shop .tabContent .creditPackages .packageContainer .packageLabel.doubleLabel .saving,
                .modalWrapper .shop .tabContent .creditPackages .packageContainer .packageLabel.doubleLabel .promo {
                    position: absolute !important;
                    top: -24px !important;
                    left: 10px !important;
                    right: auto !important;
                    width: 62px !important;
                    height: 28px !important;
                    background: url('/apk_ui/bg_premium_shop_promo_badge_promo.png') center center / 100% 100% no-repeat !important;
                    transform: rotate(-14deg) !important;
                    color: #ffffff !important;
                    font-size: 12.5px !important;
                    font-weight: 800 !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    z-index: 9 !important;
                }
                .modalWrapper .shop .tabContent .creditPackages > a.goldFeatures {
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    position: static !important;
                    width: 100% !important;
                    height: 38px !important;
                    margin: 14px 0 4px !important;
                    background: url('/apk_ui/btn_card_default.png') center center / 100% 100% no-repeat !important;
                    border-radius: 8px !important;
                    font-size: 13px !important;
                    font-weight: 700 !important;
                    color: #292524 !important;
                    text-decoration: none !important;
                }
                .modalWrapper .shop .tabContent .boostOffers .wholeRoundHint {
                    position: static !important;
                    width: 100% !important;
                    margin-top: 10px !important;
                    padding: 8px 10px !important;
                    font-size: 12px !important;
                    text-align: center !important;
                    box-sizing: border-box !important;
                }

                /* === Checkout Step (shopRoom + shopCheckout + Inline Payment Iframe) on Mobile === */
                .modalWrapper .shop.productSelected .shopContent .tabContent,
                .modalWrapper .shop.paymentMethodSelection .shopContent .tabContent,
                .modalWrapper .shop.payment .shopContent .tabContent,
                .modalWrapper .shop.purchaseConfirmation .shopContent .tabContent,
                .modalWrapper .shop.purchaseCompleted .shopContent .tabContent {
                    display: none !important;
                }
                .modalWrapper .shop .shopContent .shopRoom {
                    order: 2 !important;
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    flex: 1 1 auto !important;
                    min-height: 0 !important;
                    width: 100% !important;
                    height: auto !important;
                    padding: 12px !important;
                    overflow-y: auto !important;
                    background: #f3f1ec !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .shop.payment .shopContent .shopRoom {
                    display: none !important;
                }
                .modalWrapper .shop .shopContent .shopRoom .desk,
                .modalWrapper .shop .shopContent .shopRoom .merchant {
                    display: none !important;
                }
                .modalWrapper .shop .shopContent .shopRoom .premiumPackage.billingInfo {
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    width: 100% !important;
                    height: auto !important;
                    margin: 0 0 10px 0 !important;
                    padding: 12px !important;
                    background: #ffffff !important;
                    border: 1px solid #c2bcb0 !important;
                    border-radius: 10px !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .shop .shopContent .shopRoom .premiumPackage.billingInfo .topDecoration,
                .modalWrapper .shop .shopContent .shopRoom .premiumPackage.billingInfo .bottomDecoration {
                    display: none !important;
                }
                .modalWrapper .shop .shopContent .shopRoom .packageGoldValue,
                .modalWrapper .shop .shopContent .shopRoom .withdrawal,
                .modalWrapper .shop .shopContent .shopRoom .shopInfo {
                    position: static !important;
                    width: 100% !important;
                    margin: 8px 0 0 0 !important;
                    font-size: 12px !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .shop .shopContent .tkInlinePaymentBox {
                    order: 2 !important;
                    flex: 1 1 auto !important;
                    min-height: 0 !important;
                    width: 100% !important;
                    height: auto !important;
                    padding: 6px !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .shop .shopContent .tkInlinePaymentBox iframe {
                    width: 100% !important;
                    height: 100% !important;
                    min-height: 320px !important;
                }
                .modalWrapper .shop > .shopFooter .shopCheckout {
                    position: static !important;
                    width: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                }
                .modalWrapper .shop > .shopFooter .shopCheckout .providerArrow {
                    display: none !important;
                }
                .modalWrapper .shop > .shopFooter .shopCheckout .paymentMethodsContainer {
                    display: grid !important;
                    grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
                    gap: 6px !important;
                    width: 100% !important;
                    margin: 6px 0 !important;
                }
                .modalWrapper .shop > .shopFooter .shopCheckout .paymentMethod {
                    width: 100% !important;
                    height: 46px !important;
                    margin: 0 !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    background: #ffffff !important;
                    border: 2px solid #b8b2a6 !important;
                    border-radius: 8px !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .shop > .shopFooter .shopCheckout .paymentMethod.active {
                    border-color: #65a30d !important;
                    background: #f7fee7 !important;
                }
                .modalWrapper .shop > .shopFooter .shopCheckout .paymentMethod.dummy {
                    display: none !important;
                }
                .modalWrapper .shop > .shopFooter .shopCheckout .paymentMethod img {
                    max-width: 82% !important;
                    max-height: 32px !important;
                    object-fit: contain !important;
                }
                .modalWrapper .shop > .shopFooter .payButton,
                .modalWrapper .shop > .shopFooter .backButton {
                    position: static !important;
                    width: 100% !important;
                    height: 40px !important;
                    margin: 0 !important;
                }
                .modalWrapper .shop.voucherRedemption > .shopFooter .voucherForm {
                    position: static !important;
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 8px !important;
                    width: 100% !important;
                }
                .modalWrapper .shop.voucherRedemption > .shopFooter .voucherForm input {
                    width: 100% !important;
                    height: 38px !important;
                    padding: 6px 10px !important;
                    box-sizing: border-box !important;
                }

                /* === Exchange Office & Card Game Tabs Inside Mobile Shop & Hero === */
                .modalWrapper .exchangeOffice .contentBoxBody {
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 12px !important;
                    padding: 8px !important;
                }
                .modalWrapper .exchangeOffice .column {
                    width: 100% !important;
                    float: none !important;
                    margin: 0 !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .cardGame,
                .modalWrapper .cardGame .contentBoxBody,
                .modalWrapper .cardGame .cardGameContentWrapper,
                .modalWrapper .cardGame .cardGameContent {
                    width: 100% !important;
                    min-width: 0 !important;
                    height: auto !important;
                    position: relative !important;
                    padding: 4px !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .cardGame .dialogActor {
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    display: flex !important;
                    align-items: center !important;
                    gap: 8px !important;
                    width: 100% !important;
                    margin-bottom: 8px !important;
                }
                .modalWrapper .cardGame .dialogActor .dialogActorPortrait {
                    transform: scale(0.55) !important;
                    transform-origin: left top !important;
                    width: 74px !important;
                    height: 82px !important;
                    flex-shrink: 0 !important;
                }
                .modalWrapper .cardGame .dialogActor .tooltip.textBubble {
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    flex: 1 1 auto !important;
                    width: auto !important;
                    max-width: 100% !important;
                    margin: 0 !important;
                }
                .modalWrapper .cardGame .freePlayIndicatorWrapper {
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    right: auto !important;
                    margin: 0 auto 10px !important;
                }
                .modalWrapper .cardGame .cardsWrapper {
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    width: 100% !important;
                    height: auto !important;
                    min-height: 210px !important;
                    display: flex !important;
                    flex-wrap: wrap !important;
                    justify-content: center !important;
                    gap: 8px !important;
                    padding: 8px 0 !important;
                }
                .modalWrapper .cardGame .cardsWrapper .cardHolder {
                    position: static !important;
                    width: 100% !important;
                    text-align: center !important;
                    margin-bottom: 4px !important;
                    font-weight: 700 !important;
                }
                .modalWrapper .cardGame .cardsWrapper .card {
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    margin: 0 !important;
                    transform: scale(0.76) !important;
                    transform-origin: center top !important;
                    margin-bottom: -36px !important;
                }
                .modalWrapper .cardGame .cardGame4of5ButtonWrapper {
                    position: static !important;
                    width: 100% !important;
                    display: flex !important;
                    justify-content: center !important;
                    margin-top: 12px !important;
                }

                /* ============================================================================
                 * 1:1 OFFICIAL APK HERO MODAL (#hero: Inventory, Attributes, Auctions, Adventures, Overlays)
                 * Applies ONLY at <= 820px; Desktop (> 820px) Hero modal remains 100% untouched.
                 * ============================================================================ */
                .modalWrapper #hero {
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    box-sizing: border-box !important;
                }

                /* --- TAB 1: HERO INVENTORY & EQUIPMENT STAGE (APK fr_co_hero_inventory.xml) --- */
                .modalWrapper #hero .heroInventory {
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 10px !important;
                    width: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                }
                .modalWrapper #hero .heroInventory .previewBox {
                    position: relative !important;
                    float: none !important;
                    width: 100% !important;
                    height: 242px !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: linear-gradient(180deg, #faf8f4 0%, #ebe7de 78%, #dfdad0 100%) !important;
                    border: 1px solid #bdb7ab !important;
                    border-radius: 8px !important;
                    overflow: hidden !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .heroInventory .previewBox::before,
                .modalWrapper #hero .heroInventory .previewBox::after,
                .modalWrapper #hero .heroInventory .previewBox > .contentBoxHeader {
                    display: none !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .ground {
                    height: 22% !important;
                    background: linear-gradient(180deg, #e5e0d5 0%, #d5cfc2 100%) !important;
                    border-top: 1px solid #c5bfb2 !important;
                }
                .modalWrapper #hero .heroInventory .previewBox > .contentBoxBody {
                    position: relative !important;
                    width: 100% !important;
                    height: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                }
                /* Full-Body Hero Paperdoll centered cleanly between Left & Right Equipment Columns */
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody > .heroImage {
                    position: absolute !important;
                    top: 6px !important;
                    left: 50% !important;
                    width: 330px !important;
                    height: 422px !important;
                    margin: 0 !important;
                    transform: translateX(-50%) scale(0.53) !important;
                    transform-origin: top center !important;
                    z-index: 2 !important;
                    pointer-events: auto !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody > .heroImage img.slotBag {
                    display: none !important;
                }
                /* Always-Visible 7 Equipment Slots + Appearance Edit Button (Left 4 + Right 4) */
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItems {
                    position: absolute !important;
                    inset: 0 !important;
                    top: 0 !important;
                    left: 0 !important;
                    width: 100% !important;
                    height: 100% !important;
                    z-index: 10 !important;
                    pointer-events: none !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem,
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.ng-hide {
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    position: absolute !important;
                    width: 50px !important;
                    height: 50px !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: #e9e5dc !important;
                    border: 1.5px solid #b5afa2 !important;
                    border-radius: 8px !important;
                    box-shadow: inset 0 1px 3px rgba(0,0,0,0.16), 0 1px 0 rgba(255,255,255,0.85) !important;
                    pointer-events: auto !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.highlight {
                    border-color: #65a30d !important;
                    background: #ecfccb !important;
                    box-shadow: 0 0 0 2px rgba(101, 163, 13, 0.35) !important;
                }
                /* Left Column: Slot 1 (Helmet), Slot 2 (Right Hand), Slot 4 (Armor), Slot 6 (Horse) */
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.slot1,
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.slot1.male,
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.slot1.female {
                    top: 10px !important; left: 10px !important; right: auto !important;
                    background: #e9e5dc url('/apk_ui/ic_slot_1.png') center center / 22px 22px no-repeat !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.slot2 {
                    top: 66px !important; left: 10px !important; right: auto !important;
                    background: #e9e5dc url('/apk_ui/ic_slot_2.png') center center / 22px 22px no-repeat !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.slot4 {
                    top: 122px !important; left: 10px !important; right: auto !important;
                    background: #e9e5dc url('/apk_ui/ic_slot_4.png') center center / 22px 22px no-repeat !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.slot6 {
                    top: 178px !important; left: 10px !important; right: auto !important;
                    background: #e9e5dc url('/apk_ui/ic_slot_6.png') center center / 22px 22px no-repeat !important;
                }
                /* Right Column: Slot 3 (Left Hand), Slot 5 (Boots), Slot 7 (Bag), + Appearance Edit Button */
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.slot3 {
                    top: 10px !important; right: 10px !important; left: auto !important;
                    background: #e9e5dc url('/apk_ui/ic_slot_3.png') center center / 22px 22px no-repeat !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.slot5 {
                    top: 66px !important; right: 10px !important; left: auto !important;
                    background: #e9e5dc url('/apk_ui/ic_slot_5.png') center center / 22px 22px no-repeat !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem.slot7 {
                    top: 122px !important; right: 10px !important; left: auto !important;
                    background: #e9e5dc url('/apk_ui/ic_slot_7.png') center center / 22px 22px no-repeat !important;
                }
                #tkmHeroEditBtn {
                    position: absolute !important;
                    top: 178px !important;
                    right: 10px !important;
                    width: 50px !important;
                    height: 50px !important;
                    border-radius: 8px !important;
                    border: 1.5px solid #aba598 !important;
                    background: linear-gradient(180deg, #f5f3ee 0%, #d4cfc3 100%) !important;
                    box-shadow: 0 2px 5px rgba(0,0,0,0.16), inset 0 1px 0 #fff !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    z-index: 12 !important;
                    cursor: pointer !important;
                }
                #tkmHeroEditBtn img {
                    width: 24px !important;
                    height: 24px !important;
                    object-fit: contain !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem .topLeftBorder,
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem .bottomRightBorder {
                    display: none !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem .innerWrapper {
                    position: static !important;
                    width: 100% !important;
                    height: 100% !important;
                    background: transparent !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem hero-item-container,
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem .entityBox.item {
                    width: 46px !important;
                    height: 46px !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    border-radius: 6px !important;
                    background: #ffffff !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem .entityBox.item > img {
                    transform: scale(0.75) !important;
                    transform-origin: center center !important;
                    flex-shrink: 0 !important;
                }
                .modalWrapper #hero .heroInventory .previewBox .contentBoxBody .bodyItem .entityBox.item .amountContainer {
                    bottom: -2px !important;
                    z-index: 5 !important;
                }

                /* APK Inventory Filter Strip + 4-Column Item Grid (merge_cell_hero_inventory_filters.xml) */
                .modalWrapper #hero .heroInventory .inventoryBox {
                    float: none !important;
                    width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    border: 1px solid #bdb7ab !important;
                    border-radius: 8px !important;
                    background: #ffffff !important;
                    overflow: hidden !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox > .contentBoxHeader {
                    height: 42px !important;
                    line-height: normal !important;
                    padding: 4px 10px !important;
                    margin: 0 !important;
                    background: #dedad1 !important;
                    border-bottom: 1px solid #bfb9ac !important;
                    display: flex !important;
                    align-items: center !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox > .contentBoxHeader > .content {
                    width: 100% !important;
                    display: flex !important;
                    align-items: center !important;
                    gap: 6px !important;
                    padding: 0 !important;
                    margin: 0 !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox > .contentBoxHeader > .content > span[translate] {
                    flex: 1 1 auto !important;
                    font-size: 13.5px !important;
                    font-weight: 800 !important;
                    color: #292524 !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox > .contentBoxHeader a.filter.iconButton {
                    float: none !important;
                    width: 44px !important;
                    height: 32px !important;
                    margin: 0 !important;
                    border-radius: 6px !important;
                    border: 1px solid #aba598 !important;
                    background: linear-gradient(180deg, #f5f3ee 0%, #cfcabf 100%) !important;
                    display: inline-flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox > .contentBoxHeader a.filter.iconButton.active {
                    background: linear-gradient(180deg, #b8dc40 0%, #8cb41b 100%) !important;
                    border-color: #65860d !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox > .contentBoxHeader a.filter:nth-of-type(1) i {
                    width: 22px !important; height: 22px !important;
                    background: url('/apk_ui/ic_inventory_all.png') center / contain no-repeat !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox > .contentBoxHeader a.filter:nth-of-type(2) i {
                    width: 22px !important; height: 22px !important;
                    background: url('/apk_ui/ic_inventory_equipment.png') center / contain no-repeat !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox > .contentBoxHeader a.filter:nth-of-type(3) i {
                    width: 22px !important; height: 22px !important;
                    background: url('/apk_ui/ic_inventory_consumable.png') center / contain no-repeat !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox .inventory {
                    height: auto !important;
                    padding: 10px !important;
                    background: #f5f3ee !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox .inventory .scrollContent > div,
                .modalWrapper #hero .heroInventory .inventoryBox .inventory > div[ng-if] {
                    display: grid !important;
                    grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
                    gap: 8px !important;
                    width: 100% !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox .inventory hero-item-container {
                    display: block !important;
                    width: 100% !important;
                    aspect-ratio: 1 / 1 !important;
                    margin: 0 !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox .inventory hero-item-container > .entityBox.item {
                    position: relative !important;
                    top: 0 !important;
                    left: 0 !important;
                    width: 100% !important;
                    height: 100% !important;
                    margin: 0 !important;
                    border-radius: 8px !important;
                    border: 1.5px solid #b5afa2 !important;
                    background: #ffffff !important;
                    box-shadow: 0 1px 3px rgba(0,0,0,0.12) !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox .inventory hero-item-container > .entityBox.item.empty {
                    background: #e9e5dc !important;
                    border: 1px solid #cbc5b9 !important;
                    box-shadow: inset 0 1px 3px rgba(0,0,0,0.12) !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox .inventory hero-item-container > .entityBox.item.highlight {
                    border-color: #65a30d !important;
                    background: #f7fee7 !important;
                }
                .modalWrapper #hero .heroInventory .inventoryBox .inventory hero-item-container > .entityBox.item .amountContainer {
                    bottom: 2px !important;
                    z-index: 4 !important;
                }

                /* --- TAB 2: HERO ATTRIBUTES / PROPERTIES (1:1 APK fr_ca_hero_attributes.xml) --- */
                .modalWrapper #hero .heroProperties {
                    width: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 10px !important;
                }
                .modalWrapper #hero .heroProperties .heroReviveBox {
                    margin: 0 0 10px 0 !important;
                    border-radius: 8px !important;
                    border: 1px solid #c2bcb0 !important;
                    background: #ffffff !important;
                    overflow: hidden !important;
                }
                .modalWrapper #hero .heroProperties .heroReviveBox .contentBoxBody {
                    padding: 10px !important;
                }
                .modalWrapper #hero .heroProperties .heroReviveBox .reviveText {
                    width: 100% !important;
                    margin: 0 0 8px 0 !important;
                    font-size: 12.5px !important;
                }
                .modalWrapper #hero .heroProperties .heroReviveBox .reviveCosts {
                    white-space: normal !important;
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 8px !important;
                }
                .modalWrapper #hero .heroProperties .heroReviveBox .reviveCosts .reviveButtonContainer {
                    position: static !important;
                    display: flex !important;
                    gap: 8px !important;
                    width: 100% !important;
                }
                .modalWrapper #hero .heroProperties .heroReviveBox .reviveCosts .reviveButtonContainer button {
                    float: none !important;
                    flex: 1 1 auto !important;
                    margin: 0 !important;
                    top: 0 !important;
                }
                .modalWrapper #hero .heroProperties .heroReviveBox .revivalDuration {
                    position: static !important;
                    width: 100% !important;
                    border-left: none !important;
                    border-top: 1px solid #e2ddd1 !important;
                    padding-top: 8px !important;
                    margin-top: 8px !important;
                }
                .modalWrapper #hero .heroProperties table.heroTable,
                .modalWrapper #hero .heroProperties table.heroTable > tbody,
                .modalWrapper #hero .heroProperties table.heroTable > tbody > tr,
                .modalWrapper #hero .heroProperties table.heroTable > tbody > tr > td {
                    display: block !important;
                    width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    border: none !important;
                }
                .modalWrapper #hero .heroProperties table.heroTable > tbody > tr > td:first-child {
                    margin-bottom: 10px !important;
                }
                .modalWrapper #hero .heroProperties .heroInfo,
                .modalWrapper #hero .heroProperties .heroAttributes,
                .modalWrapper #hero .heroProperties .resourceProductionBox {
                    display: block !important;
                    width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    border-radius: 8px !important;
                    border: 1px solid #bdb7ab !important;
                    background: #ffffff !important;
                    overflow: hidden !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .heroProperties .heroInfo > .contentBoxHeader {
                    display: none !important;
                }
                .modalWrapper #hero .heroProperties .heroInfo > .contentBoxBody {
                    top: 0 !important;
                    padding: 8px !important;
                }
                .modalWrapper #hero .heroProperties .heroInfo .heroStats .contentBoxHeader {
                    display: flex !important;
                    align-items: center !important;
                    justify-content: space-between !important;
                    padding: 4px 8px !important;
                    height: auto !important;
                }
                .modalWrapper #hero .heroProperties .heroInfo .heroStats .contentBoxHeader .headerButton {
                    width: 34px !important;
                    height: 34px !important;
                    border-radius: 8px !important;
                    border: 1px solid #aba598 !important;
                    outline: none !important;
                    background: #f5f3ee url('/apk_ui/ic_edit.png') center center / 20px 20px no-repeat !important;
                }
                .modalWrapper #hero .heroProperties .heroInfo .heroStats .heroImageContainer {
                    height: 136px !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                }
                .modalWrapper #hero .heroProperties .heroInfo .heroStats .heroImageContainer .heroImage {
                    left: 50% !important;
                    transform: translateX(-50%) !important;
                    width: 240px !important;
                }
                .modalWrapper #hero .heroProperties .heroInfo .heroStats .statsContainer {
                    margin-top: 6px !important;
                    border-radius: 6px !important;
                }
                .modalWrapper #hero .heroProperties .heroInfo .heroLocation {
                    margin-top: 8px !important;
                    border-radius: 6px !important;
                }
                .modalWrapper #hero .heroProperties .heroInfo .heroLocation .contentBoxBody {
                    display: flex !important;
                    justify-content: space-between !important;
                    align-items: center !important;
                    flex-wrap: wrap !important;
                    gap: 6px !important;
                    padding: 8px 10px !important;
                    font-size: 12.5px !important;
                }
                .modalWrapper #hero .heroProperties .heroAttributes > .contentBoxHeader {
                    display: flex !important;
                    align-items: center !important;
                    justify-content: space-between !important;
                    padding: 8px 12px !important;
                    height: auto !important;
                    background: linear-gradient(180deg, #f4f2ed 0%, #dbd6ca 100%) !important;
                    border-bottom: 1px solid #c2bdb0 !important;
                }
                .modalWrapper #hero .heroProperties .heroAttributes > .contentBoxHeader::before,
                .modalWrapper #hero .heroProperties .heroAttributes > .contentBoxHeader::after {
                    display: none !important;
                }
                .modalWrapper #hero .heroProperties .heroAttributes .attributesList {
                    top: 0 !important;
                }
                .modalWrapper #hero .heroProperties .heroAttributes .attributesList .attribute {
                    display: flex !important;
                    align-items: center !important;
                    gap: 10px !important;
                    padding: 10px 12px !important;
                }
                .modalWrapper #hero .heroProperties .heroAttributes .attributesList .attribute .attributeImage {
                    position: static !important;
                    flex-shrink: 0 !important;
                    transform: scale(0.82) !important;
                    margin: -6px !important;
                }
                .modalWrapper #hero .heroProperties .heroAttributes .attributesList .attribute .attributeData {
                    float: none !important;
                    flex: 1 1 auto !important;
                    min-width: 0 !important;
                    width: auto !important;
                }
                .modalWrapper #hero .heroProperties .heroAttributes .attributesList .attribute .attributeBar number-adjuster {
                    display: flex !important;
                    align-items: center !important;
                    gap: 6px !important;
                    width: 100% !important;
                }
                .modalWrapper #hero .heroProperties .heroAttributes .attributesList .attribute .progressbar {
                    flex: 1 1 auto !important;
                    min-width: 0 !important;
                }
                .modalWrapper #hero .heroProperties .heroAttributes .attributesList .attribute .progressbar .progress {
                    width: 100% !important;
                    height: 22px !important;
                }
                .modalWrapper #hero .heroProperties .resourceProductionBox {
                    margin-top: 10px !important;
                }
                .modalWrapper #hero .heroProperties .resourceProductionBox > .contentBoxBody {
                    padding: 10px !important;
                }
                .modalWrapper #hero .heroProperties .resourceProductionBox .headline {
                    position: static !important;
                    margin: 0 0 8px 0 !important;
                    font-size: 13px !important;
                    font-weight: 800 !important;
                    text-align: center !important;
                }
                .modalWrapper #hero .heroProperties .resourceProductionBox .resourceOptions {
                    display: grid !important;
                    grid-template-columns: repeat(5, minmax(0, 1fr)) !important;
                    gap: 6px !important;
                    width: 100% !important;
                    margin: 0 !important;
                }
                .modalWrapper #hero .heroProperties .resourceProductionBox .resourceOptions .resourceType {
                    width: 100% !important;
                    margin: 0 !important;
                    padding: 6px 2px !important;
                    border-radius: 6px !important;
                    border: 1.5px solid #bdb7ab !important;
                    background: #f8f7f3 !important;
                    font-size: 12px !important;
                    font-weight: 700 !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .heroProperties .resourceProductionBox .resourceOptions .resourceType.active {
                    border-color: #65a30d !important;
                    background: #ecfccb !important;
                }
                .modalWrapper #hero .heroProperties .saveChanges {
                    float: none !important;
                    width: 100% !important;
                    margin: 4px 0 8px 0 !important;
                }
                .modalWrapper #hero .heroProperties .saveChanges button {
                    width: 100% !important;
                    height: 40px !important;
                }

                /* --- TAB 3: ADVENTURES ("Macera" - 1:1 APK media_1795816192871_61b3139d & 1795816192895_799bc607) --- */
                .modalWrapper #hero .questBook,
                .modalWrapper #hero .questBook .quests.adventures,
                .modalWrapper #hero .questBook .quests.adventures > .contentBoxBody {
                    position: relative !important;
                    width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: transparent !important;
                    border: none !important;
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 12px !important;
                }
                #tkmAdvPrompt {
                    width: 100% !important;
                    text-align: center !important;
                    font-size: 13px !important;
                    font-weight: 800 !important;
                    color: #181614 !important;
                    padding: 4px 8px 2px !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer {
                    position: static !important;
                    width: 100% !important;
                    margin: 0 !important;
                    padding: 0 !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer .questPagination {
                    display: flex !important;
                    flex-wrap: wrap !important;
                    justify-content: center !important;
                    gap: 16px !important;
                    width: 100% !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer .possibleQuest {
                    width: 102px !important;
                    height: 102px !important;
                    margin: 0 !important;
                    flex: 0 0 102px !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer .possibleQuest .clickableContainer {
                    width: 102px !important;
                    height: 102px !important;
                    padding: 6px !important;
                    border: 1px solid #9e998e !important;
                    background: #ffffff !important;
                    box-shadow: 0 2px 5px rgba(0,0,0,0.14) !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer .possibleQuest .clickableContainer.active {
                    background: #aba79f !important;
                    border-color: #78736a !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer .possibleQuest .questName,
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer .possibleQuest .horizontalLine,
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer .possibleQuest .selectionArrow {
                    display: none !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer .possibleQuest .adventureDuration {
                    width: 86px !important;
                    height: 86px !important;
                    margin: 0 !important;
                    display: block !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer .possibleQuest .adventureDuration.adventure_short_large_illu {
                    background: url('/apk_ui/ic_adventure_small.png') center center / cover no-repeat !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .selectionContainer .possibleQuest .adventureDuration.adventure_long_large_illu {
                    background: url('/apk_ui/ic_adventure_big.png') center center / cover no-repeat !important;
                }
                /* "Macera puanı" APK Summary Box */
                .modalWrapper #hero .questBook .quests.adventures .currentAdventurePoints {
                    position: static !important;
                    flex: 0 0 100% !important;
                    width: 100% !important;
                    margin: 6px 0 0 0 !important;
                    border: 1px solid #aca79c !important;
                    background: #ffffff !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .currentAdventurePoints > .contentBoxHeader {
                    height: auto !important;
                    padding: 7px 12px !important;
                    margin: 0 !important;
                    background: #eeece7 !important;
                    border-bottom: 1px solid #dcd8cf !important;
                    color: #8a857c !important;
                    font-size: 12.5px !important;
                    font-weight: 600 !important;
                    text-align: left !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .currentAdventurePoints > .contentBoxBody {
                    height: auto !important;
                    padding: 10px 12px !important;
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 8px !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .currentAdventurePoints .current,
                .modalWrapper #hero .questBook .quests.adventures .currentAdventurePoints .next {
                    margin: 0 !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: space-between !important;
                    font-size: 13px !important;
                    color: #1c1917 !important;
                }
                /* Selected Adventure Detail Card at Bottom (media_1795816192895_799bc607.jpg) */
                .modalWrapper #hero .questBook .quests.adventures .detailContainer {
                    position: static !important;
                    width: 100% !important;
                    height: auto !important;
                    margin: 4px 0 0 0 !important;
                    border: 1px solid #aca79c !important;
                    background: #ffffff !important;
                    box-shadow: 0 2px 8px rgba(0,0,0,0.12) !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .questDetailsContent,
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .borderWrapper {
                    width: 100% !important;
                    height: auto !important;
                    padding: 0 !important;
                    border: none !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .header > img {
                    display: none !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .header {
                    height: auto !important;
                    margin: 0 !important;
                    padding: 8px 12px !important;
                    background: #f2f0ec !important;
                    border-bottom: 1px solid #e2dfd8 !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .header h6 {
                    position: static !important;
                    margin: 0 !important;
                    padding: 0 !important;
                    background: none !important;
                    border: none !important;
                    text-align: left !important;
                    color: #8a857c !important;
                    font-size: 13px !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .header h6::before,
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .header h6::after {
                    display: none !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .borderWrapper > div[translate] {
                    padding: 8px 12px !important;
                    font-size: 12.5px !important;
                    color: #44403c !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .buttonWrapper {
                    padding: 10px 12px !important;
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 8px !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .buttonWrapper .adventureCosts {
                    float: none !important;
                    font-size: 13px !important;
                    font-weight: 700 !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .buttonWrapper button {
                    float: none !important;
                    width: 100% !important;
                    height: 40px !important;
                    background: url('/apk_ui/btn_card_real_money.png') center center / 100% 100% no-repeat !important;
                    border: 1px solid #6b8e14 !important;
                    border-radius: 4px !important;
                    font-weight: 800 !important;
                }
                .modalWrapper #hero .questBook .quests.adventures .detailContainer .buttonWrapper button > .content {
                    background: none !important;
                    border: none !important;
                    box-shadow: none !important;
                }

                /* --- TAB 4: AUCTIONS (Buy, Bids, Sell, Silver - APK fr_co_hero_buy/bid & ov_sell_hero_item) --- */
                .modalWrapper #hero .auction {
                    width: 100% !important;
                }
                .modalWrapper #hero .auction .filterBar item-filter {
                    display: flex !important;
                    flex-wrap: nowrap !important;
                    overflow-x: auto !important;
                    gap: 5px !important;
                    padding: 6px !important;
                    background: #dedad1 !important;
                    border-radius: 6px !important;
                    -webkit-overflow-scrolling: touch !important;
                }
                .modalWrapper #hero .auction .filterBar item-filter a.filter {
                    flex: 0 0 36px !important;
                    width: 36px !important;
                    height: 34px !important;
                    display: inline-flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                }
                /* Convert 8-column Buy/Bids table into clean 2-row APK Auction Cards */
                .modalWrapper #hero .auction.buy table thead,
                .modalWrapper #hero .auction.bids table thead {
                    display: none !important;
                }
                .modalWrapper #hero .auction.buy table,
                .modalWrapper #hero .auction.buy table tbody,
                .modalWrapper #hero .auction.bids table,
                .modalWrapper #hero .auction.bids table tbody {
                    display: block !important;
                    width: 100% !important;
                    border: none !important;
                    background: transparent !important;
                }
                .modalWrapper #hero .auction.buy table tbody tr,
                .modalWrapper #hero .auction.bids table tbody tr {
                    display: flex !important;
                    flex-wrap: wrap !important;
                    align-items: center !important;
                    gap: 6px !important;
                    padding: 8px 10px !important;
                    margin-bottom: 8px !important;
                    background: #ffffff !important;
                    border: 1px solid #c2bcb0 !important;
                    border-radius: 8px !important;
                    box-shadow: 0 1px 4px rgba(0,0,0,0.1) !important;
                }
                .modalWrapper #hero .auction.buy table tbody tr td,
                .modalWrapper #hero .auction.bids table tbody tr td {
                    border: none !important;
                    padding: 2px !important;
                    background: transparent !important;
                }
                .modalWrapper #hero .auction.buy table tbody tr td:nth-child(2),
                .modalWrapper #hero .auction.bids table tbody tr td:nth-child(2) {
                    flex: 1 1 42% !important;
                    font-weight: 800 !important;
                    font-size: 13px !important;
                }
                .modalWrapper #hero .auction.buy table tbody tr td:nth-child(3),
                .modalWrapper #hero .auction.bids table tbody tr td:nth-child(3) {
                    font-family: monospace !important;
                    font-size: 12px !important;
                    color: #57534e !important;
                }
                .modalWrapper #hero .auction.buy table tbody tr td.price,
                .modalWrapper #hero .auction.bids table tbody tr td.price {
                    flex: 1 1 auto !important;
                    font-weight: 800 !important;
                    font-size: 13.5px !important;
                }
                .modalWrapper #hero .auction.buy table tbody tr td.priceInputCol input.priceInput,
                .modalWrapper #hero .auction.bids table tbody tr td.priceInputCol input.priceInput {
                    width: 72px !important;
                    height: 32px !important;
                    padding: 2px 6px !important;
                    border-radius: 6px !important;
                    border: 1px solid #a8a29e !important;
                    text-align: center !important;
                    font-size: 13px !important;
                }
                /* Sell Tab: Stack Inventory Grid above Sell Calculator Card */
                .modalWrapper #hero .auction.sell {
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 10px !important;
                }
                .modalWrapper #hero .auction.sell > .contentBox {
                    position: relative !important;
                    top: auto !important;
                    right: auto !important;
                    bottom: auto !important;
                    left: auto !important;
                    float: none !important;
                    width: 100% !important;
                    height: auto !important;
                    border: 1px solid #bdb7ab !important;
                    border-radius: 8px !important;
                    background: #ffffff !important;
                    overflow: hidden !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .auction.sell > .contentBox:first-child .items {
                    display: grid !important;
                    grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
                    gap: 8px !important;
                    padding: 8px !important;
                }
                .modalWrapper #hero .auction.sell > .contentBox:first-child .items hero-item-container {
                    width: 100% !important;
                    aspect-ratio: 1 / 1 !important;
                    margin: 0 !important;
                }
                .modalWrapper #hero .auction.sell > .contentBox:first-child .items hero-item-container > .entityBox.item {
                    width: 100% !important;
                    height: 100% !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                }
                .modalWrapper #hero .auction.sell > .contentBox:first-child .items hero-item-container > .entityBox.item > img {
                    width: 60px !important;
                    height: 60px !important;
                }
                .modalWrapper #hero .auction.sell > .contentBox:last-child > .contentBoxBody {
                    position: relative !important;
                    padding: 12px !important;
                }
                .modalWrapper #hero .auction.sell > .contentBox:last-child .descriptionWrapper,
                .modalWrapper #hero .auction.sell > .contentBox:last-child .inputFields,
                .modalWrapper #hero .auction.sell > .contentBox:last-child .inputFields > div {
                    position: static !important;
                    width: 100% !important;
                    left: auto !important;
                    right: auto !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper #hero .auction.sell > .contentBox:last-child .noSelection {
                    position: static !important;
                    padding: 18px 10px !important;
                }
                .modalWrapper #hero .auction.sell > .contentBox:last-child .sellButtonContainer button {
                    width: 100% !important;
                    height: 38px !important;
                }

                /* --- HERO APPEARANCE EDITOR & ITEM OVERLAYS (windowOverlay) --- */
                .modalWrapper .windowOverlay,
                .modalWrapper window-overlay > .windowOverlay {
                    position: absolute !important;
                    inset: 0 !important;
                    width: 100% !important;
                    height: 100% !important;
                    padding: 8px !important;
                    display: flex !important;
                    align-items: center !important;
                    justify-content: center !important;
                    box-sizing: border-box !important;
                    z-index: 35 !important;
                }
                .modalWrapper .windowOverlay > div[ng-include] {
                    position: relative !important;
                    z-index: 2 !important;
                    width: 100% !important;
                    max-height: 100% !important;
                    display: flex !important;
                    flex-direction: column !important;
                }
                .modalWrapper .windowOverlay .inWindowPopup {
                    position: relative !important;
                    top: auto !important;
                    left: auto !important;
                    transform: none !important;
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    max-height: calc(100vh - 180px) !important;
                    margin: 0 auto !important;
                    border-radius: 10px !important;
                    overflow: hidden !important;
                    display: flex !important;
                    flex-direction: column !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .windowOverlay .inWindowPopup .inWindowPopupContent {
                    width: 100% !important;
                    min-width: 0 !important;
                    max-width: 100% !important;
                    flex: 1 1 auto !important;
                    overflow-y: auto !important;
                    overflow-x: hidden !important;
                    padding: 10px !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .heroEditor {
                    display: flex !important;
                    flex-direction: column !important;
                    gap: 10px !important;
                    width: 100% !important;
                }
                .modalWrapper .heroEditor .previewBox,
                .modalWrapper .heroEditor .editHeroBox {
                    float: none !important;
                    top: 0 !important;
                    width: 100% !important;
                    height: auto !important;
                    margin: 0 !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .heroEditor .previewBox .heroImageContainer {
                    width: 100% !important;
                    height: 165px !important;
                    position: relative !important;
                    overflow: hidden !important;
                }
                .modalWrapper .heroEditor .previewBox .heroImageContainer .heroImage {
                    left: 50% !important;
                    transform: translateX(-50%) scale(0.72) !important;
                    transform-origin: top center !important;
                    width: 235px !important;
                }
                .modalWrapper .heroEditor .editHeroBox .optionsTable {
                    width: 100% !important;
                }
                .modalWrapper .heroEditor .buttonBar {
                    display: flex !important;
                    gap: 8px !important;
                    width: 100% !important;
                }
                .modalWrapper .heroEditor .buttonBar button {
                    flex: 1 1 0 !important;
                }
                .modalWrapper .useItem .contentBox.itemTopBox .contentBoxBody .clickableContainer {
                    width: calc(50% - 10px) !important;
                    margin: 4px !important;
                    box-sizing: border-box !important;
                }
                .modalWrapper .sellStolenGoods .contentBoxRow {
                    display: flex !important;
                    flex-wrap: wrap !important;
                    justify-content: center !important;
                    gap: 6px !important;
                }
            }
        </style>

        <script>
            // Load all the files
            fileLoader.load(
                    function () {
                        // Enable scope access on live builds so mobile HUD bridge reads Angular scopes cleanly
                        if (window.Travian && Travian.app && typeof Travian.app.config === 'function') {
                            Travian.app.config(['$compileProvider', function ($compileProvider) {
                                $compileProvider.debugInfoEnabled(true);
                            }]);
                        }
                        //we have to wait until all files have been loaded until we manually bootstrap angular
                        angular.bootstrap(document.documentElement, ['t5']);
                        Travian.checkPage();
                    }
            );
        </script>

    </head>

    <body class="env-live">
        <svg>
    <filter id="shapeBlur">
        <feGaussianBlur in="SourceGraphic" stdDeviation="2" />
    </filter>
    <filter id="locationBlur">
        <feGaussianBlur in="SourceGraphic" stdDeviation="10" />
    </filter>
    </svg>

    <div id="loadingOverlay"></div>

    <!-- ng-view muss leider existieren, damit das Routing funktioniert. Wird ansonsten aber nicht genutzt	-->
    <ng-view></ng-view>

    <!-- Header -->

    <div class="mainContentWrapper" ng-class="{slimUI: $root.slimUI}" ng-include src="'tpl/mainlayout/mainContent.html'"></div>

    <div class="loadingScreen">
        <div class="centerArea">
            <div class="highlight">
                <div class="logo"></div>
            </div>
            <div class="loadingBar">
                <div class="progressBar">
                    <div class="sword transparent"></div>
                    <div class="sword fullVisible"></div>
                </div>
                <div class="loadingPercent">
                    <span class="loadingTextNumber">0</span><span>%</span>
                </div>
            </div>
            <div class="loadingText">
                <div class="action backToLobby">
                    <translate>LoadingScreen.Action.Logout</translate>
                </div>
                <div class="action loadingGame"><?php echo htmlspecialchars($curLoading['loading']); ?></div>
                <hr />
                <div class="randomText backToLobby">
                    <translate>LoadingScreen.Action.Logout.RandomText</translate>
                </div>
                <div class="randomText" id="loadingTipText"><?php echo htmlspecialchars($curLoading['tips'][0]); ?></div>
                <div class="errorMessage"></div>
            </div>
        </div>
    </div>

    <div class="windowLoading loading" id="windowLoadingSpinner">
        <div class="spin-1 spinner"></div>
    </div>
    <div class="pendingAjaxRequest loading">
        <div class="spin-2 spinner"></div>
    </div>
    <div id="jqFensterModalLayout" class="jqFensterModal">
        <div class="jqFensterModalContent"></div>
    </div>

    <?php $tkgTr = ($user_lang === 'tr'); ?>
    <!-- === MOBILE IN-GAME HUD (1:1 OFFICIAL APK GRAPHICS & LAYOUT, <= 820px ONLY, DESKTOP UNTOUCHED) === -->
    <div id="tkMobileHud" ng-non-bindable>
        <!-- Top Row 1: Official APK cc_infobar.xml (bg_info_bar_kingdoms + Village Spinner + bg_info_bar_hero) -->
        <div id="tkmTopRow1">
            <div role="button" tabindex="0" id="tkmKingdomBtn" data-tkm-act="society" title="<?php echo $tkgTr ? 'Krallık & Cemiyetler' : 'Kingdom & Societies'; ?>">
                <img class="tkm-apk-ico" src="/apk_ui/ic_info_bar_kingdoms.png" alt="Kingdom">
                <span id="tkmCrownBadge" class="tkm-cnt-badge"></span>
            </div>

            <div id="tkmVillageSwitcher">
                <div role="button" tabindex="0" class="tkm-vil-arrow" data-tkm-act="prevVillage"><img src="/apk_ui/btn_infobar_arrow_left.png" alt="<"></div>
                <div role="button" tabindex="0" id="tkmVillageNameBtn" data-tkm-drawer="vil">---</div>
                <div role="button" tabindex="0" class="tkm-vil-arrow" data-tkm-act="nextVillage"><img src="/apk_ui/btn_infobar_arrow_right.png" alt=">"></div>
            </div>

            <div role="button" tabindex="0" id="tkmHeroBtn" data-tkm-act="hero">
                <div id="tkmHeroSocket">
                    <svg id="tkmHeroHpSvg" viewBox="0 0 42 42">
                        <circle cx="21" cy="21" r="18.5" fill="none" stroke="#d6d3cb" stroke-width="3"/>
                        <circle id="tkmHeroHpArc" cx="21" cy="21" r="18.5" fill="none" stroke="#f59e0b" stroke-width="3" stroke-dasharray="116.2" stroke-dashoffset="0" stroke-linecap="round"/>
                    </svg>
                    <canvas id="tkmHeroCanvas" width="72" height="72"></canvas>
                    <span id="tkmHeroStatusDot"></span>
                </div>
            </div>
        </div>

        <!-- Top Row 2: Official APK 5-Column Resource + Gold/Silver Bar -->
        <div id="tkmResRow">
            <div role="button" tabindex="0" class="tkm-res-cell" data-tkm-act="res" data-tkm-arg="Wood">
                <div class="tkm-res-top">
                    <span class="tkm-res-ico"><img src="/apk_ui/ic_wood.png" alt=""></span>
                    <span class="tkm-res-val" id="tkmResVal1">0</span>
                </div>
                <div class="tkm-res-bar"><div class="tkm-res-fill" id="tkmResFill1"></div></div>
                <div class="tkm-res-prod" id="tkmResProd1">+0</div>
            </div>

            <div role="button" tabindex="0" class="tkm-res-cell" data-tkm-act="res" data-tkm-arg="Clay">
                <div class="tkm-res-top">
                    <span class="tkm-res-ico"><img src="/apk_ui/ic_clay.png" alt=""></span>
                    <span class="tkm-res-val" id="tkmResVal2">0</span>
                </div>
                <div class="tkm-res-bar"><div class="tkm-res-fill" id="tkmResFill2"></div></div>
                <div class="tkm-res-prod" id="tkmResProd2">+0</div>
            </div>

            <div role="button" tabindex="0" class="tkm-res-cell" data-tkm-act="res" data-tkm-arg="Iron">
                <div class="tkm-res-top">
                    <span class="tkm-res-ico"><img src="/apk_ui/ic_iron.png" alt=""></span>
                    <span class="tkm-res-val" id="tkmResVal3">0</span>
                </div>
                <div class="tkm-res-bar"><div class="tkm-res-fill" id="tkmResFill3"></div></div>
                <div class="tkm-res-prod" id="tkmResProd3">+0</div>
            </div>

            <div role="button" tabindex="0" class="tkm-res-cell" data-tkm-act="res" data-tkm-arg="Crop">
                <div class="tkm-res-top">
                    <span class="tkm-res-ico"><img src="/apk_ui/ic_crop.png" alt=""></span>
                    <span class="tkm-res-val" id="tkmResVal4">0</span>
                </div>
                <div class="tkm-res-bar"><div class="tkm-res-fill" id="tkmResFill4"></div></div>
                <div class="tkm-res-prod" id="tkmResProd4">+0</div>
            </div>

            <div class="tkm-cur-cell">
                <div role="button" tabindex="0" class="tkm-cur-line" data-tkm-act="shop">
                    <img src="/apk_ui/ic_gold.png" alt="Gold">
                    <span id="tkmGoldVal">0</span>
                </div>
                <div role="button" tabindex="0" class="tkm-cur-line" data-tkm-act="auctions">
                    <img src="/apk_ui/ic_silver.png" alt="Silver">
                    <span id="tkmSilverVal">0</span>
                </div>
            </div>
        </div>

        <!-- Centered Minimized Village Trapezoid Tab (Official APK bg_info_bar_village_name.png) -->
        <div role="button" tabindex="0" id="tkmModalVillageTab" data-tkm-act="closeModals">---</div>

        <!-- Right Floating Action Circles (Official APK ac_playground_foreground.xml: Bell, VIP, Champions, Challenge) -->
        <div id="tkmRightRail">
            <div role="button" tabindex="0" class="tkm-float-circle" data-tkm-act="info" title="<?php echo $tkgTr ? 'Dünya Bilgisi & Bildirimler' : 'World Info'; ?>">
                <img src="/apk_ui/ic_nf_bell.png" alt="">
            </div>
            <div role="button" tabindex="0" class="tkm-float-circle" data-tkm-act="vip" title="VIP">
                <img src="/apk_ui/ic_vip_shop.png" alt="VIP">
            </div>
            <div role="button" tabindex="0" class="tkm-float-circle" data-tkm-act="champions" title="<?php echo $tkgTr ? 'Şampiyonlar' : 'Champions'; ?>">
                <img src="/apk_ui/ic_champions_gallery.png" alt="">
            </div>
            <div role="button" tabindex="0" class="tkm-float-circle" id="tkmChallengeRailBtn" style="display:none;" data-tkm-act="challenge" title="<?php echo $tkgTr ? 'Topluluk Görevleri' : 'Community Challenge'; ?>">
                <img src="/apk_ui/ic_halloween_hunt.png" alt="">
            </div>
            <div role="button" tabindex="0" class="tkm-float-circle" data-tkm-drawer="menu" title="<?php echo $tkgTr ? 'Hızlı Menü' : 'Quick Menu'; ?>">
                <img src="/apk_ui/ic_optionsbar_settings.png" alt="">
            </div>
        </div>

        <!-- Bottom-Left Building Queue Chevron Tab (Official APK btn_queue_building_arrow.png) -->
        <div role="button" tabindex="0" id="tkmBottomLeftTab" data-tkm-drawer="queue" title="<?php echo $tkgTr ? 'İnşaat Sırası' : 'Building Queue'; ?>">
            <span id="tkmQueueBadge" class="tkm-cnt-badge green"></span>
        </div>

        <!-- Bottom-Right Map Cropfinder + Troops Queue Chevron Tab (Official APK btn_queue_troops_arrow.png) -->
        <div id="tkmBottomRightCluster">
            <div role="button" tabindex="0" id="tkmMapPinBtn" class="tkm-right-edge-btn map-pin" style="display:none;" data-tkm-act="cropFinder" title="<?php echo $tkgTr ? 'Tarla Bulucu' : 'Crop Finder'; ?>">
                <img class="tkm-apk-ico" src="/apk_ui/ic_optionsbar_map_location.png" alt="" style="width:20px;height:20px;">
            </div>
            <div role="button" tabindex="0" id="tkmTroopsBtn" class="tkm-right-edge-btn" data-tkm-drawer="troops" title="<?php echo $tkgTr ? 'Birlikler' : 'Troops'; ?>">
                <span id="tkmTroopsBadge" class="tkm-cnt-badge"></span>
            </div>
        </div>

        <!-- Popover Drawers -->
        <div id="tkmQueueDrawer" class="tkm-hud-drawer"></div>
        <div id="tkmTroopsDrawer" class="tkm-hud-drawer"></div>
        <div id="tkmVilDrawer" class="tkm-hud-drawer"></div>
        <div id="tkmMenuDrawer" class="tkm-hud-drawer">
            <div role="button" tabindex="0" class="tkm-menu-item" data-tkm-act="statistics"><img class="tkm-apk-ico" src="/apk_ui/ic_optionsbar_rankings.png" style="width:20px;height:20px;" alt=""> <?php echo $tkgTr ? 'İstatistikler' : 'Statistics'; ?></div>
            <div role="button" tabindex="0" class="tkm-menu-item" data-tkm-act="profile"><img class="tkm-apk-ico" src="/apk_ui/ic_optionsbar_playerprofile.png" style="width:20px;height:20px;" alt=""> <?php echo $tkgTr ? 'Profilim' : 'My Profile'; ?></div>
            <div role="button" tabindex="0" class="tkm-menu-item" data-tkm-act="settings"><img class="tkm-apk-ico" src="/apk_ui/ic_optionsbar_settings.png" style="width:20px;height:20px;" alt=""> <?php echo $tkgTr ? 'Ayarlar' : 'Settings'; ?></div>
            <div role="button" tabindex="0" class="tkm-menu-item" id="tkmChallengeMenuBtn" style="display:none;" data-tkm-act="challenge"><img class="tkm-apk-ico" src="/apk_ui/ic_halloween_hunt.png" style="width:20px;height:20px;" alt=""> <?php echo $tkgTr ? 'Topluluk Görevleri' : 'Community Challenge'; ?></div>
            <div role="button" tabindex="0" class="tkm-menu-item" data-tkm-act="buildingList"><img class="tkm-apk-ico" src="/apk_ui/ic_optionsbar_village.png" style="width:20px;height:20px;border-radius:50%;" alt=""> <?php echo $tkgTr ? 'Köy Binaları Listesi' : 'Building List'; ?></div>
            <div role="button" tabindex="0" class="tkm-menu-item" data-tkm-act="help"><i class="symbol_questionMark_small_flat_black" style="margin:0;"></i> <?php echo $tkgTr ? 'Yardım' : 'Help'; ?></div>
            <div role="button" tabindex="0" class="tkm-menu-item" id="tkmAdminMenuBtn" style="display:none;background:#8c1d18;color:#ffd700;border-color:#d48806;" data-tkm-act="admin"><i class="userArea_settings_small_flat_white"></i> <?php echo $tkgTr ? 'Admin Paneli' : 'Admin Panel'; ?></div>
            <div role="button" tabindex="0" class="tkm-menu-item" data-tkm-act="logout"><img class="tkm-apk-ico" src="/apk_ui/ic_optionsbar_logout.png" style="width:20px;height:20px;" alt=""> <?php echo $tkgTr ? 'Lobiye Dön / Çıkış' : 'Back to Lobby'; ?></div>
        </div>

        <!-- Bottom Scrollable 11-Button Options Bar (1:1 Official APK cc_optionsbar.xml) -->
        <nav id="tkmBottomDock">
            <span class="tkm-dock-edge-hint left" id="tkmDockHintL">&lsaquo;</span>
            <div id="tkmDockScroll">
                <div role="button" tabindex="0" class="tkm-dock-rect" data-tkm-act="settings" title="<?php echo $tkgTr ? 'Ayarlar' : 'Settings'; ?>">
                    <img src="/apk_ui/ic_optionsbar_settings.png" alt="">
                </div>
                <div role="button" tabindex="0" class="tkm-dock-rect" data-tkm-act="profile" title="<?php echo $tkgTr ? 'Profilim' : 'My Profile'; ?>">
                    <img src="/apk_ui/ic_optionsbar_playerprofile.png" alt="">
                </div>
                <div role="button" tabindex="0" class="tkm-dock-rect" data-tkm-act="statistics" title="<?php echo $tkgTr ? 'İstatistikler' : 'Statistics'; ?>">
                    <img src="/apk_ui/ic_optionsbar_rankings.png" alt="">
                </div>
                <div role="button" tabindex="0" class="tkm-dock-rect" data-tkm-act="shop" title="<?php echo $tkgTr ? 'Altın Dükkanı' : 'Gold Shop'; ?>">
                    <img src="/apk_ui/ic_optionsbar_goldshop.png" alt="">
                </div>
                <div role="button" tabindex="0" class="tkm-dock-rect" data-tkm-act="igm" title="<?php echo $tkgTr ? 'Mesajlar & Sohbet' : 'Messages & Chat'; ?>">
                    <img src="/apk_ui/ic_optionsbar_chat.png" alt="">
                    <span id="tkmChatBadge" class="tkm-cnt-badge"></span>
                </div>

                <div role="button" tabindex="0" id="tkmNavVillage" class="tkm-dock-circle active" data-tkm-act="page" data-tkm-arg="village" title="<?php echo $tkgTr ? 'Köy Merkezi' : 'Village'; ?>">
                    <img src="/apk_ui/ic_optionsbar_village.png" alt="">
                </div>
                <div role="button" tabindex="0" id="tkmNavResources" class="tkm-dock-circle" data-tkm-act="page" data-tkm-arg="resources" title="<?php echo $tkgTr ? 'Hammaddeler' : 'Resources'; ?>">
                    <img src="/apk_ui/ic_optionsbar_resources.png" alt="">
                </div>
                <div role="button" tabindex="0" id="tkmNavMap" class="tkm-dock-circle" data-tkm-act="page" data-tkm-arg="map" title="<?php echo $tkgTr ? 'Harita' : 'Map'; ?>">
                    <img src="/apk_ui/ic_optionsbar_map.png" alt="">
                </div>

                <div role="button" tabindex="0" class="tkm-dock-rect" data-tkm-act="reports" title="<?php echo $tkgTr ? 'Raporlar' : 'Reports'; ?>">
                    <img src="/apk_ui/ic_optionsbar_reports.png" alt="">
                    <span id="tkmReportsBadge" class="tkm-cnt-badge"></span>
                </div>
                <div role="button" tabindex="0" class="tkm-dock-rect" data-tkm-act="questBook" title="<?php echo $tkgTr ? 'Görev Kitabı' : 'Quest Book'; ?>">
                    <img src="/apk_ui/ic_optionsbar_questbook.png" alt="">
                    <span id="tkmQuestBadge" class="tkm-cnt-badge green"></span>
                </div>
                <div role="button" tabindex="0" class="tkm-dock-rect" data-tkm-act="adventures" title="<?php echo $tkgTr ? 'Macera' : 'Adventures'; ?>">
                    <img src="/apk_ui/ic_optionsbar_adventures.png" alt="">
                    <span id="tkmAdvBadge" class="tkm-cnt-badge green"></span>
                </div>
                <div role="button" tabindex="0" class="tkm-dock-rect" data-tkm-act="society" title="<?php echo $tkgTr ? 'Krallık & Cemiyetler' : 'Societies'; ?>">
                    <img src="/apk_ui/ic_optionsbar_societies.png" alt="">
                </div>
                <div role="button" tabindex="0" class="tkm-dock-rect" data-tkm-act="logout" title="<?php echo $tkgTr ? 'Lobiye Dön / Çıkış' : 'Logout'; ?>">
                    <img src="/apk_ui/ic_optionsbar_logout.png" alt="">
                </div>
            </div>
            <span class="tkm-dock-edge-hint right" id="tkmDockHintR">&rsaquo;</span>
        </nav>
    </div>

    <script>
    (function() {
        var IS_TR = <?php echo $tkgTr ? 'true' : 'false'; ?>;
        var openDrawerName = '';
        var dockCentered = false;
        function centerDockScrollIfNeeded() {
            var ds = document.getElementById('tkmDockScroll');
            var nr = document.getElementById('tkmNavResources');
            if (!ds || !nr || ds.clientWidth <= 0) return;
            if (!dockCentered && ds.scrollWidth > ds.clientWidth) {
                ds.scrollLeft = Math.max(0, Math.round((nr.offsetLeft + nr.offsetWidth / 2) - (ds.clientWidth / 2)));
                dockCentered = true;
            }
            var hl = document.getElementById('tkmDockHintL');
            var hr = document.getElementById('tkmDockHintR');
            if (hl) hl.style.opacity = ds.scrollLeft > 8 ? '1' : '0';
            if (hr) hr.style.opacity = (ds.scrollLeft + ds.clientWidth) < (ds.scrollWidth - 8) ? '1' : '0';
        }
        var dsInit = document.getElementById('tkmDockScroll');
        if (dsInit) {
            dsInit.addEventListener('scroll', function() {
                var hl = document.getElementById('tkmDockHintL');
                var hr = document.getElementById('tkmDockHintR');
                if (hl) hl.style.opacity = dsInit.scrollLeft > 8 ? '1' : '0';
                if (hr) hr.style.opacity = (dsInit.scrollLeft + dsInit.clientWidth) < (dsInit.scrollWidth - 8) ? '1' : '0';
            }, { passive: true });
        }

        var lastTapTs = 0;
        function escHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }
        function fmtCountdown(finishSec, nowSec) {
            var rem = Math.max(0, Math.floor((finishSec || 0) - (nowSec || Math.floor(Date.now() / 1000))));
            var h = Math.floor(rem / 3600);
            var m = Math.floor((rem % 3600) / 60);
            var s = rem % 60;
            return (h < 10 ? '0' + h : h) + ':' + (m < 10 ? '0' + m : m) + ':' + (s < 10 ? '0' + s : s);
        }
        function getScope(sel) {
            if (!window.angular) return null;
            var el = document.querySelector(sel);
            if (!el) return null;
            try { return window.angular.element(el).scope() || null; } catch (e) { return null; }
        }
        function applyAngular(fn) {
            var rs = window.Travian && window.Travian.rootScope;
            if (!rs) return;
            if (typeof window.requestAngularApply === 'function') {
                window.requestAngularApply(fn);
            } else if (!rs.$$phase) {
                rs.$apply(fn);
            } else {
                fn();
            }
        }
        function setBadge(id, count) {
            var el = document.getElementById(id);
            if (!el) return;
            var n = parseInt(count || 0, 10);
            if (n > 0) {
                el.textContent = n > 99 ? '99+' : String(n);
                el.style.display = 'flex';
            } else {
                el.style.display = 'none';
            }
        }

        window.tkmCloseDrawers = function() {
            openDrawerName = '';
            ['tkmQueueDrawer', 'tkmTroopsDrawer', 'tkmVilDrawer', 'tkmMenuDrawer'].forEach(function(id) {
                var d = document.getElementById(id);
                if (d) d.classList.remove('open');
            });
        };

        window.tkmToggleDrawer = function(name) {
            var map = { queue: 'tkmQueueDrawer', troops: 'tkmTroopsDrawer', vil: 'tkmVilDrawer', menu: 'tkmMenuDrawer' };
            var targetId = map[name];
            if (!targetId) return;
            if (openDrawerName === name) {
                window.tkmCloseDrawers();
                return;
            }
            window.tkmCloseDrawers();
            openDrawerName = name;
            var el = document.getElementById(targetId);
            if (el) {
                el.classList.add('open');
                syncDrawerContent();
            }
        };

        window.tkmAct = function(cmd, arg) {
            window.tkmCloseDrawers();
            var rs = window.Travian && window.Travian.rootScope;
            if (!rs) return;

            applyAngular(function() {
                var pData = (rs.player && rs.player.data) || (window.Travian.Player && window.Travian.Player.data) || {};
                var pid = pData.playerId || 0;
                if (cmd === 'page') {
                    var tmScope = getScope('#topMenu');
                    if (tmScope && typeof tmScope.setPage === 'function') {
                        tmScope.setPage(arg);
                    } else if (typeof rs.openPage === 'function') {
                        rs.openPage(arg);
                    }
                } else if (cmd === 'prevVillage') {
                    var vl1 = getScope('#villageList');
                    if (vl1 && typeof vl1.previousVillage === 'function') vl1.previousVillage();
                } else if (cmd === 'nextVillage') {
                    var vl2 = getScope('#villageList');
                    if (vl2 && typeof vl2.nextVillage === 'function') vl2.nextVillage();
                } else if (cmd === 'selectVillage') {
                    var vl3 = getScope('#villageList');
                    if (vl3 && vl3.dropdown && typeof vl3.dropdown.onSelect === 'function') {
                        vl3.dropdown.onSelect(arg);
                    }
                } else if (cmd === 'villagesOverview') {
                    rs.openWindow('villagesOverview');
                } else if (cmd === 'society') {
                    rs.openWindow('society');
                } else if (cmd === 'hero') {
                    rs.openWindow('hero', { herotab: 'Inventory' });
                } else if (cmd === 'adventures') {
                    rs.openWindow('hero', { herotab: 'Adventures' });
                } else if (cmd === 'auctions') {
                    rs.openWindow('hero', { herotab: 'Auctions' });
                } else if (cmd === 'res') {
                    rs.openWindow('productionOverview', { tab: arg || 'Wood' });
                } else if (cmd === 'shop') {
                    rs.openWindow('shop', {});
                } else if (cmd === 'vip') {
                    rs.openWindow('shop', { tab: 'VipShop' });
                } else if (cmd === 'champions') {
                    if (rs.config && rs.config.features && rs.config.features.champions) {
                        rs.openWindow('champions');
                    } else {
                        rs.openWindow('hero', { herotab: 'Attributes' });
                    }
                } else if (cmd === 'igm') {
                    rs.openWindow('igm');
                } else if (cmd === 'reports') {
                    rs.openWindow('reports');
                } else if (cmd === 'questBook') {
                    rs.openWindow('questBook', { npcId: 0 });
                } else if (cmd === 'statistics') {
                    rs.openWindow('statistics');
                } else if (cmd === 'profile') {
                    rs.openWindow('profile', { playerId: pid, profileTab: 'playerProfile' });
                } else if (cmd === 'settings') {
                    rs.openWindow('profile', { playerId: pid, profileTab: 'settings', prosubtab: 'Gameplay' });
                } else if (cmd === 'info') {
                    if (rs.config && rs.config.balancing && rs.config.balancing.challenge) {
                        rs.openWindow('communityChallenge');
                    } else {
                        rs.openWindow('welcomeScreen');
                    }
                } else if (cmd === 'challenge') {
                    rs.openWindow('communityChallenge');
                } else if (cmd === 'buildingList') {
                    rs.openWindow('villageBuildingList');
                } else if (cmd === 'help') {
                    rs.openWindow('help');
                } else if (cmd === 'cropFinder') {
                    rs.openWindow('cropFinder');
                } else if (cmd === 'rallyPoint') {
                    rs.openWindow('building', { location: 32 });
                } else if (cmd === 'openBuildingLoc') {
                    rs.openWindow('building', { location: parseInt(arg, 10) });
                } else if (cmd === 'admin') {
                    var ua = getScope('#userArea');
                    if (ua && typeof ua.openAdmin === 'function') ua.openAdmin();
                    else rs.openWindow('adminPanel');
                } else if (cmd === 'logout') {
                    var ua2 = getScope('#userArea');
                    if (ua2 && typeof ua2.doLogout === 'function') ua2.doLogout();
                    else rs.openWindow('logout');
                } else if (cmd === 'closeModals') {
                    if (typeof rs.closeLastWindow === 'function') rs.closeLastWindow();
                }
            });
        };

        // Delegated touch & click handler on #tkMobileHud so Travian's canvas touch handler never swallows HUD taps or drags
        var hudRoot = document.getElementById('tkMobileHud');
        if (hudRoot) {
            var hudTouchX = 0, hudTouchY = 0, hudTouchMoved = false;
            hudRoot.addEventListener('touchstart', function(e) {
                e.stopPropagation();
                hudTouchMoved = false;
                if (e.touches && e.touches[0]) {
                    hudTouchX = e.touches[0].clientX;
                    hudTouchY = e.touches[0].clientY;
                }
            }, { passive: true });
            hudRoot.addEventListener('touchmove', function(e) {
                e.stopPropagation();
                if (e.touches && e.touches[0]) {
                    if (Math.abs(e.touches[0].clientX - hudTouchX) > 9 || Math.abs(e.touches[0].clientY - hudTouchY) > 9) {
                        hudTouchMoved = true;
                    }
                }
            }, { passive: true });
            hudRoot.addEventListener('mousedown', function(e) {
                e.stopPropagation();
            }, { passive: true });
            function handleHudTrigger(e) {
                var target = e.target && e.target.closest ? e.target.closest('[data-tkm-act], [data-tkm-drawer]') : null;
                if (!target) return;
                if (e.type === 'touchend' && (hudTouchMoved || !e.cancelable)) return;
                var now = Date.now();
                if (e.type === 'click' && (now - lastTapTs) < 420) return;
                if (e.type === 'touchend') lastTapTs = now;
                e.stopPropagation();
                var dr = target.getAttribute('data-tkm-drawer');
                if (dr) {
                    window.tkmToggleDrawer(dr);
                    return;
                }
                var act = target.getAttribute('data-tkm-act');
                var arg = target.getAttribute('data-tkm-arg');
                if (act) window.tkmAct(act, arg);
            }
            hudRoot.addEventListener('touchend', handleHudTrigger, { passive: true });
            hudRoot.addEventListener('click', handleHudTrigger, false);
        }

        function syncDrawerContent() {
            var rs = window.Travian && window.Travian.rootScope;
            if (!rs || !openDrawerName) return;
            var nowSec = rs.currentServerTime || Math.floor(Date.now() / 1000);
            var tribeId = (rs.player && rs.player.data && rs.player.data.tribeId) || 1;

            if (openDrawerName === 'vil') {
                var vd = document.getElementById('tkmVilDrawer');
                var vl = getScope('#villageList');
                if (!vd) return;
                var opts = (vl && vl.dropdown && Array.isArray(vl.dropdown.options)) ? vl.dropdown.options : [];
                var html = '';
                opts.forEach(function(o) {
                    if (!o || o.villageId === -1) return;
                    var isSel = vl.dropdown.selected && vl.dropdown.selected.villageId === o.villageId;
                    html += '<div role="button" tabindex="0" class="tkm-menu-item" style="' + (isSel ? 'border-color:#65a30d;background:#f7fee7;' : '') + '" data-tkm-act="selectVillage" data-tkm-arg="' + escHtml(o.villageId) + '">' +
                        '<i class="village_village_small_flat_black"></i><span>' + escHtml(o.name) + '</span>' +
                        (o.underAttack ? '<i class="movement_attack_small_flat_red" style="margin-left:auto;"></i>' : '') +
                        '</div>';
                });
                html += '<div role="button" tabindex="0" class="tkm-menu-item" style="background:#eee9df;" data-tkm-act="villagesOverview"><i class="villageList_villageOverview_small_flat_black"></i> ' + (IS_TR ? 'Köylere Genel Bakış' : 'Villages Overview') + '</div>';
                vd.innerHTML = html;
            } else if (openDrawerName === 'queue') {
                var qd = document.getElementById('tkmQueueDrawer');
                var bq = getScope('.buildingQueue .centerArea');
                if (!qd) return;
                var items = [];
                if (bq && bq.buildingQueue && bq.buildingQueue.data && bq.buildingQueue.data.queues) {
                    var qs = bq.buildingQueue.data.queues;
                    Object.keys(qs).forEach(function(qt) {
                        (qs[qt] || []).forEach(function(entry) {
                            if (entry && entry.buildingType) items.push(entry);
                        });
                    });
                }
                if (!items.length) {
                    qd.innerHTML = '<div style="text-align:center;color:#57534e;padding:8px 4px;font-size:12.5px;">' + (IS_TR ? 'Aktif inşaat bulunmuyor.' : 'No active constructions.') + '</div>';
                } else {
                    var qh = '<div style="font-weight:800;font-size:12.5px;margin-bottom:6px;color:#292524;display:flex;align-items:center;gap:6px;"><i class="feature_masterbuilder_small_flat_black" style="opacity:1;filter:none;"></i> ' + (IS_TR ? 'İnşaat Sırası' : 'Building Queue') + '</div>';
                    items.forEach(function(it) {
                        var bKey = 'Building_' + it.buildingType;
                        var bName = (window.Travian && window.Travian.txt && window.Travian.txt[bKey]) ? window.Travian.txt[bKey] : ('#' + it.buildingType);
                        var lvlTxt = (it.lvl || (it.level != null ? (it.level + 1) : ''));
                        qh += '<div role="button" tabindex="0" data-tkm-act="openBuildingLoc" data-tkm-arg="' + (it.locationId || 0) + '" style="display:flex;justify-content:space-between;align-items:center;padding:5px 8px;background:#fff;border:1px solid #d6d3cb;border-radius:8px;margin-bottom:5px;cursor:pointer;font-size:12.5px;gap:6px;">' +
                            '<img class="buildingMini buildingType' + parseInt(it.buildingType, 10) + ' tribeId' + parseInt(tribeId, 10) + '" src="layout/images/x.gif" alt="" style="transform:scale(0.75);margin:-6px;flex-shrink:0;" />' +
                            '<div style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><strong>' + escHtml(bName) + '</strong>' + (lvlTxt ? ' <span style="color:#65a30d;font-weight:700;">(' + (IS_TR ? 'Sv. ' : 'Lv. ') + escHtml(lvlTxt) + ')</span>' : '') + '</div>' +
                            '<span style="font-family:monospace;font-weight:800;color:#44403c;display:inline-flex;align-items:center;gap:3px;"><i class="symbol_clock_small_flat_black" style="transform:scale(0.8);"></i>' + fmtCountdown(it.finished, nowSec) + '</span></div>';
                    });
                    qd.innerHTML = qh;
                }
            } else if (openDrawerName === 'troops') {
                var td = document.getElementById('tkmTroopsDrawer');
                var mv = getScope('#troopMovements');
                var st = getScope('#troopsStationed');
                if (!td) return;
                var th = '<div style="font-weight:800;font-size:12.5px;margin-bottom:6px;color:#292524;display:flex;align-items:center;gap:6px;"><i class="unit_troop_medium_illu" style="transform:scale(0.75);margin:-3px;"></i> ' + (IS_TR ? 'Birlik Durumu' : 'Troops Overview') + '</div>';
                var movGroups = (mv && Array.isArray(mv.troopMovements)) ? mv.troopMovements : [];
                movGroups.forEach(function(g) {
                    if (!g || !g.length) return;
                    var fin = g[0] && g[0].data && g[0].data.movement ? g[0].data.movement.timeFinish : 0;
                    var isAtk = (g.name === 'incoming_attacks');
                    var movIconCls = g.movementIcon || (isAtk ? 'movement_attack_small_flat_red' : 'movement_attack_small_flat_black');
                    th += '<div role="button" tabindex="0" data-tkm-act="rallyPoint" style="display:flex;justify-content:space-between;align-items:center;padding:7px 9px;background:' + (isAtk ? '#fef2f2' : '#fff') + ';border:1px solid ' + (isAtk ? '#fca5a5' : '#d6d3cb') + ';border-radius:8px;margin-bottom:5px;cursor:pointer;font-size:12.5px;gap:6px;">' +
                        '<strong style="display:inline-flex;align-items:center;gap:5px;"><i class="' + escHtml(movIconCls) + '"></i> ' + escHtml(g.name.replace(/_/g, ' ')) + ' (' + g.length + ')</strong>' +
                        '<span style="font-family:monospace;font-weight:800;">' + fmtCountdown(fin, nowSec) + '</span></div>';
                });
                var stGroups = (st && Array.isArray(st.troopsStationed)) ? st.troopsStationed : [];
                var totalSt = 0;
                stGroups.forEach(function(sg) { if (sg && sg.sum > 0) totalSt += sg.sum; });
                th += '<div style="padding:7px 9px;background:#fff;border:1px solid #d6d3cb;border-radius:8px;margin-bottom:6px;font-size:12.5px;display:flex;justify-content:space-between;align-items:center;">' +
                    '<span style="display:inline-flex;align-items:center;gap:5px;"><i class="symbol_generalTroops_small_flat_black"></i> ' + (IS_TR ? 'Köydeki Birlikler:' : 'Stationed Troops:') + '</span><strong>' + totalSt + '</strong></div>';
                th += '<div role="button" tabindex="0" class="tkm-menu-item" style="background:#eef7d2;border-color:#84cc16;justify-content:center;" data-tkm-act="rallyPoint"><i class="feature_sendTroops_medium_illu" style="transform:scale(0.75);margin:-3px;"></i> ' + (IS_TR ? 'Askeri Üssü Aç' : 'Open Rally Point') + '</div>';
                td.innerHTML = th;
            }
        }

        function syncMobileHud() {
            var vw = window.innerWidth || document.documentElement.clientWidth || 1024;
            if (vw > 820) {
                if (document.body.classList.contains('tk-mob-logged-in')) {
                    document.body.classList.remove('tk-mob-logged-in');
                }
                return;
            }

            var rs = window.Travian && window.Travian.rootScope;
            if (!rs) return;

            if (rs.screenInfoOverlay) {
                rs.screenInfoOverlay.confirmed = rs.screenInfoOverlay.confirmed || {};
                rs.screenInfoOverlay.confirmed.portraitMode = true;
                rs.screenInfoOverlay.confirmed.tinyScreen = true;
                rs.screenInfoOverlay.confirmed.fullScreenMode = true;
                if (rs.screenInfoOverlay.show) rs.screenInfoOverlay.show = '';
            }

            var pData = (rs.player && rs.player.data) || (window.Travian.Player && window.Travian.Player.data) || null;
            var isLogged = !!(rs.loggedIn && pData && pData.villages && pData.villages.length > 0);
            document.body.classList.toggle('tk-mob-logged-in', isLogged);
            if (!isLogged) return;

            var hud = document.getElementById('tkMobileHud');
            if (!hud) return;

            // Detect open modal windows
            var modals = document.querySelectorAll('.modalWrapper:not(.ng-hide):not(.screenFlashNotification):not(.intro)');
            var modalOpen = false;
            for (var mi = 0; mi < modals.length; mi++) {
                if (modals[mi].offsetWidth > 0 || modals[mi].querySelector('.modal')) {
                    modalOpen = true;
                    break;
                }
            }
            hud.classList.toggle('tk-modal-open', modalOpen);
            if (modalOpen && openDrawerName) window.tkmCloseDrawers();

            // Active Village Model (scope or global Village.get fallback)
            var rbScope = getScope('#resourceBar');
            var activeVid = pData.activeVillageId || (pData.villages[0] && (pData.villages[0].villageId || pData.villages[0]));
            var vilObj = (rbScope && rbScope.village) || (window.Village && typeof window.Village.get === 'function' && activeVid ? window.Village.get(activeVid) : null);
            var vd = (vilObj && vilObj.data) || null;

            // Village Name
            var vlScope = getScope('#villageList');
            var vName = (vlScope && vlScope.dropdown && vlScope.dropdown.selected && vlScope.dropdown.selected.name) || (vd && vd.name) || '';
            if (!vName) {
                var domVn = document.querySelector('#villageList .currentVillageName .villageEntry');
                if (domVn) vName = (domVn.textContent || '').trim();
            }
            if (vName) {
                var vnBtn = document.getElementById('tkmVillageNameBtn');
                var vmTab = document.getElementById('tkmModalVillageTab');
                if (vnBtn && vnBtn.textContent !== vName) vnBtn.textContent = vName;
                if (vmTab && vmTab.textContent !== vName) vmTab.textContent = vName;
            }

            // Resources (1..4)
            if (vd) {
                var tmp = (rbScope && rbScope.tmpResources) || {};
                for (var r = 1; r <= 4; r++) {
                    var cur = (tmp[r] === 0) ? 0 : (tmp[r] || (vd.calculatedStorage && vd.calculatedStorage[r]) || (vd.storage && vd.storage[r]) || 0);
                    cur = Math.max(0, Math.floor(Number(cur) || 0));
                    var cap = Math.max(1, Number((vd.storageCapacity && vd.storageCapacity[r]) || 800));
                    var prod = Number((vd.production && vd.production[r]) || 0);
                    var pct = Math.min(100, Math.max(0, (cur / cap) * 100));

                    var valEl = document.getElementById('tkmResVal' + r);
                    var fillEl = document.getElementById('tkmResFill' + r);
                    var prodEl = document.getElementById('tkmResProd' + r);
                    if (valEl) valEl.textContent = String(cur);
                    if (fillEl) {
                        fillEl.style.width = pct.toFixed(1) + '%';
                        fillEl.classList.toggle('full', pct >= 90);
                    }
                    if (prodEl) prodEl.textContent = (prod >= 0 ? '+' : '') + Math.floor(prod);
                }
            }

            // Gold, Silver & Active Page
            var tmScope = getScope('#topMenu');
            var activePage = rs.page || (tmScope && tmScope.activeButton) || 'village';
            var goldVal = (tmScope && tmScope.gold != null) ? tmScope.gold : (pData.gold != null ? pData.gold : 0);
            var silverVal = (tmScope && tmScope.silver != null) ? tmScope.silver : (pData.silver != null ? pData.silver : 0);
            var gEl = document.getElementById('tkmGoldVal');
            var sEl = document.getElementById('tkmSilverVal');
            if (gEl) gEl.textContent = String(goldVal);
            if (sEl) sEl.textContent = String(silverVal);

            var nvV = document.getElementById('tkmNavVillage');
            var nvR = document.getElementById('tkmNavResources');
            var nvM = document.getElementById('tkmNavMap');
            if (nvV) nvV.classList.toggle('active', activePage === 'village');
            if (nvR) nvR.classList.toggle('active', activePage === 'resources');
            if (nvM) nvM.classList.toggle('active', activePage === 'map');

            var mapPin = document.getElementById('tkmMapPinBtn');
            if (mapPin) mapPin.style.display = (activePage === 'map') ? 'flex' : 'none';

            // Hero Canvas Mirror + HP Ring + Adventure Badge
            var hqScope = getScope('#heroQuickInfo');
            if (hqScope && hqScope.hero && hqScope.hero.data) {
                var hp = Math.min(100, Math.max(0, Number(hqScope.hero.data.health) || 0));
                var arc = document.getElementById('tkmHeroHpArc');
                if (arc) {
                    var circ = 116.2;
                    arc.style.strokeDashoffset = ((100 - hp) / 100 * circ).toFixed(1);
                    arc.style.stroke = hp <= 25 ? '#dc2626' : '#f59e0b';
                }
                var dot = document.getElementById('tkmHeroStatusDot');
                var alive = !(hqScope.heroQuickInfo && hqScope.heroQuickInfo.status && hqScope.heroQuickInfo.status.dead);
                if (dot) dot.style.background = alive ? '#65a30d' : '#dc2626';
                setBadge('tkmAdvBadge', hqScope.hero.data.adventurePoints || 0);
            }
            var srcHeroCanvas = document.querySelector('#heroQuickInfo .heroImage canvas');
            var dstHeroCanvas = document.getElementById('tkmHeroCanvas');
            if (srcHeroCanvas && dstHeroCanvas && srcHeroCanvas.width > 0) {
                var ctx = dstHeroCanvas.getContext('2d');
                ctx.clearRect(0, 0, dstHeroCanvas.width, dstHeroCanvas.height);
                ctx.drawImage(srcHeroCanvas, 0, 0, dstHeroCanvas.width, dstHeroCanvas.height);
            }

            // Sidebar & Notification Badges
            var sbScope = getScope('#sidebarMenu');
            if (sbScope) {
                setBadge('tkmCrownBadge', sbScope.attacksCounter || 0);
                setBadge('tkmQuestBadge', sbScope.questBookCount || 0);
                var unreadIgm = (sbScope.chat && sbScope.chat.newIGMs) ? sbScope.chat.newIGMs : ((sbScope.chat && sbScope.chat.hasUnreadEntries) ? 1 : 0);
                setBadge('tkmChatBadge', unreadIgm);
            }
            var rpScope = getScope('#reportStream');
            if (rpScope && rpScope.notifications && Array.isArray(rpScope.notifications.data)) {
                setBadge('tkmReportsBadge', rpScope.notifications.data.length);
            }

            // Building Queue Count & Active Chevron State
            var bqScope = getScope('.buildingQueue .centerArea');
            var qTotal = 0;
            if (bqScope && bqScope.buildingQueue && bqScope.buildingQueue.data && bqScope.buildingQueue.data.queues) {
                var qObj = bqScope.buildingQueue.data.queues;
                Object.keys(qObj).forEach(function(k) { qTotal += (qObj[k] ? qObj[k].length : 0); });
            }
            setBadge('tkmQueueBadge', qTotal);
            var qTabEl = document.getElementById('tkmBottomLeftTab');
            if (qTabEl) qTabEl.classList.toggle('has-active', qTotal > 0);

            // Troops Alert & Count
            var mvScope = getScope('#troopMovements');
            var movCnt = 0;
            var underAtk = false;
            if (mvScope && Array.isArray(mvScope.troopMovements)) {
                mvScope.troopMovements.forEach(function(g) {
                    if (g && g.length) {
                        movCnt += g.length;
                        if (g.name === 'incoming_attacks') underAtk = true;
                    }
                });
            }
            var trBtn = document.getElementById('tkmTroopsBtn');
            if (trBtn) trBtn.classList.toggle('attack-alert', underAtk);
            setBadge('tkmTroopsBadge', movCnt);

            // Admin & Challenge Menu visibility
            var admMenu = document.getElementById('tkmAdminMenuBtn');
            if (admMenu) {
                var isAdm = !!((rs.player && typeof rs.player.isAdmin === 'function' && rs.player.isAdmin()) || pData.isAdmin || pData.role === 'admin');
                admMenu.style.display = isAdm ? 'flex' : 'none';
            }
            var hasCh = !!(rs.config && rs.config.balancing && rs.config.balancing.challenge);
            var chMenu = document.getElementById('tkmChallengeMenuBtn');
            if (chMenu) chMenu.style.display = hasCh ? 'flex' : 'none';
            var chRail = document.getElementById('tkmChallengeRailBtn');
            if (chRail) chRail.style.display = hasCh ? 'flex' : 'none';

            if (!modalOpen) centerDockScrollIfNeeded();
            if (openDrawerName) syncDrawerContent();
            syncMobileShopModal();
            syncMobileHeroModal();
        }

        function syncMobileHeroModal() {
            var heroEl = document.querySelector('.modalWrapper:not(.ng-hide) #hero');
            if (!heroEl) return;

            // 1. Force showSlots=true on mobile Hero Inventory & inject 1-tap Appearance Editor button
            var invEl = heroEl.querySelector('.heroInventory');
            if (invEl) {
                var invScope = getScope('.modalWrapper:not(.ng-hide) #hero .heroInventory');
                if (invScope && !invScope.showSlots) {
                    applyAngular(function() { invScope.showSlots = true; });
                }
                var prevBody = invEl.querySelector('.previewBox > .contentBoxBody');
                if (prevBody && !document.getElementById('tkmHeroEditBtn')) {
                    var eb = document.createElement('div');
                    eb.id = 'tkmHeroEditBtn';
                    eb.setAttribute('role', 'button');
                    eb.setAttribute('title', IS_TR ? 'Kahraman Görünümünü Düzenle' : 'Edit Hero Appearance');
                    eb.innerHTML = '<img src="/apk_ui/ic_edit.png" alt="Edit">';
                    prevBody.appendChild(eb);
                }
            }

            // 2. Sync APK Adventure prompt & "Macera" header title when Adventures tab is active
            var advContainer = heroEl.querySelector('.questBook .quests.adventures .selectionContainer');
            if (advContainer && !document.getElementById('tkmAdvPrompt')) {
                var pr = document.createElement('div');
                pr.id = 'tkmAdvPrompt';
                pr.textContent = IS_TR
                    ? 'Kısa mı yoksa uzun bir maceraya mı başlamak istediğinizi seçin:'
                    : 'Choose whether to start a short or a long adventure:';
                advContainer.insertBefore(pr, advContainer.firstChild);
            }

            var modalWrap = heroEl.closest('.modalWrapper');
            if (modalWrap) {
                var h2 = modalWrap.querySelector('.contentHeader h2');
                if (h2) {
                    var isAdvActive = !!heroEl.querySelector('.questBook .quests.adventures');
                    if (isAdvActive) {
                        if (!h2.getAttribute('data-tkm-orig-hero')) {
                            h2.setAttribute('data-tkm-orig-hero', h2.innerHTML);
                        }
                        var advTitle = IS_TR ? 'Macera' : 'Adventure';
                        if (h2.textContent.trim() !== advTitle) {
                            h2.textContent = advTitle;
                        }
                    } else if (h2.getAttribute('data-tkm-orig-hero')) {
                        h2.innerHTML = h2.getAttribute('data-tkm-orig-hero');
                        h2.removeAttribute('data-tkm-orig-hero');
                    }
                }
            }
        }

        function syncMobileShopModal() {
            var shopEl = document.querySelector('.modalWrapper:not(.ng-hide) .shop');
            if (!shopEl) return;

            // 1. Set APK Shop modal header title ("Seçkin özellikler" / "Premium features") preserving inner <span>
            var modalWrap = shopEl.closest('.modalWrapper');
            if (modalWrap) {
                var h2 = modalWrap.querySelector('.contentHeader h2');
                var wantTitle = IS_TR ? 'Seçkin özellikler' : 'Premium features';
                if (h2) {
                    var h2Span = h2.querySelector('span') || h2;
                    if (h2Span.textContent.trim() !== wantTitle) {
                        h2Span.textContent = wantTitle;
                    }
                }
            }

            // 2. Sync 2-Tier APK Segmented Sub-Tab Strip (#tkmShopSubbar)
            var shopContent = shopEl.querySelector('.shopContent');
            if (!shopContent) return;
            var shopScope = getScope('.modalWrapper:not(.ng-hide) .shop');
            var navEl = shopEl.querySelector('nav.tabulation.vertical');
            var navScope = null;
            if (navEl && window.angular) {
                try {
                    var ngNav = window.angular.element(navEl);
                    navScope = (ngNav.isolateScope && ngNav.isolateScope()) || ngNav.scope() || null;
                } catch (e) {}
            }
            var curTab = (navScope && navScope.tabData && (navScope.tabData.currentTab || navScope.tabData.activeTab)) ||
                         (shopScope && shopScope.tabData && (shopScope.tabData.currentTab || shopScope.tabData.activeTab)) || '';
            if (!curTab && navEl) {
                var tabNames = ['Deals', 'Boosts', 'Gold', 'Cards', 'VipShop', 'Exchange'];
                var navTabs = navEl.querySelectorAll('a.tab');
                for (var ti = 0; ti < navTabs.length; ti++) {
                    if (navTabs[ti].classList.contains('active') && tabNames[ti]) {
                        curTab = tabNames[ti];
                        break;
                    }
                }
            }
            if (!curTab) {
                if (shopEl.querySelector('.premiumDeals')) curTab = 'Deals';
                else if (shopEl.querySelector('.vipShop')) curTab = 'VipShop';
                else if (shopEl.querySelector('.boostOffers')) curTab = 'Boosts';
                else if (shopEl.querySelector('.creditPackages')) curTab = 'Gold';
                else if (shopEl.querySelector('.exchangeOffice')) curTab = 'Exchange';
                else if (shopEl.querySelector('.cardGame')) curTab = 'Cards';
            }
            shopEl.setAttribute('data-tkm-curtab', curTab || '');

            var curStep = (shopScope && shopScope.currentStep) || '';
            var inCheckout = !!(shopScope && (shopScope.selectedProduct || shopScope.purchasedProduct));

            var subbar = document.getElementById('tkmShopSubbar');
            if (!subbar || subbar.parentNode !== shopContent) {
                if (subbar && subbar.parentNode) subbar.parentNode.removeChild(subbar);
                subbar = document.createElement('div');
                subbar.id = 'tkmShopSubbar';
                shopContent.insertBefore(subbar, shopContent.firstChild);
            }

            if (inCheckout) {
                subbar.style.display = 'none';
            } else if (curTab === 'Deals' || curTab === 'VipShop') {
                subbar.style.display = 'block';
                var key1 = 'offers:' + curTab;
                if (subbar.getAttribute('data-tkm-state') !== key1) {
                    subbar.setAttribute('data-tkm-state', key1);
                    subbar.innerHTML = '<div class="tkm-shop-subseg">' +
                        '<div role="button" tabindex="0" class="tkm-shop-subbtn' + (curTab === 'Deals' ? ' active' : '') + '" data-tkm-shoptab="Deals">' + (IS_TR ? 'Muhteşem Teklifler' : 'Great Deals') + '</div>' +
                        '<div role="button" tabindex="0" class="tkm-shop-subbtn' + (curTab === 'VipShop' ? ' active' : '') + '" data-tkm-shoptab="VipShop">' + (IS_TR ? 'VIP Mağaza' : 'VIP Shop') + '</div>' +
                        '</div>';
                }
            } else if (curTab === 'Gold' || curTab === 'Exchange') {
                subbar.style.display = 'block';
                var isVoucher = (curTab === 'Gold' && curStep === 'voucherRedemption');
                var key2 = 'gold:' + curTab + ':' + (isVoucher ? 'v' : 'p');
                if (subbar.getAttribute('data-tkm-state') !== key2) {
                    subbar.setAttribute('data-tkm-state', key2);
                    subbar.innerHTML = '<div class="tkm-shop-subseg">' +
                        '<div role="button" tabindex="0" class="tkm-shop-subbtn' + (curTab === 'Gold' && !isVoucher ? ' active' : '') + '" data-tkm-shoptab="Gold">' + (IS_TR ? 'Altın Satın Al' : 'Buy Gold') + '</div>' +
                        '<div role="button" tabindex="0" class="tkm-shop-subbtn' + (curTab === 'Exchange' ? ' active' : '') + '" data-tkm-shoptab="Exchange">' + (IS_TR ? 'Döviz Bürosu' : 'Exchange Office') + '</div>' +
                        '<div role="button" tabindex="0" class="tkm-shop-subbtn' + (isVoucher ? ' active' : '') + '" data-tkm-shoptab="Voucher">' + (IS_TR ? 'Kupon Bozdur' : 'Redeem Voucher') + '</div>' +
                        '</div>';
                }
            } else {
                subbar.style.display = 'none';
            }

            // 3. Upgrade placeholder Deal SVGs on mobile to official APK silver-pedestal icons & add (i) info badge
            var dealSvgMap = {
                'deal_starter.svg': '/apk_ui/ic_shop_deal_starter.png',
                'deal_war.svg': '/apk_ui/ic_shop_deal_war.png',
                'deal_hero.svg': '/apk_ui/ic_shop_deal_hero.png',
                'deal_royal.svg': '/apk_ui/ic_shop_deal_royal.png'
            };
            var dealImgs = shopEl.querySelectorAll('.premiumDeals .packageContainer > .packageImage > img');
            for (var di = 0; di < dealImgs.length; di++) {
                var srcVal = dealImgs[di].getAttribute('src') || '';
                Object.keys(dealSvgMap).forEach(function(svgName) {
                    if (srcVal.indexOf(svgName) !== -1) {
                        dealImgs[di].setAttribute('src', dealSvgMap[svgName]);
                    }
                });
            }

            var cards = shopEl.querySelectorAll('.premiumDeals .packageContainer, .boostOffers .packageContainer');
            for (var ci = 0; ci < cards.length; ci++) {
                var card = cards[ci];
                if (!card.querySelector('.tkm-bundle-info-btn') && card.querySelector('.packageItems tr')) {
                    var box = card.querySelector('.packageContentBox');
                    if (box) {
                        var ib = document.createElement('div');
                        ib.className = 'tkm-bundle-info-btn';
                        ib.setAttribute('role', 'button');
                        ib.setAttribute('title', IS_TR ? 'Paket içeriğini göster' : 'Show bundle details');
                        ib.textContent = 'i';
                        box.appendChild(ib);
                    }
                }
            }
        }

        var lastShopTapTs = 0;
        var shopTouchX = 0, shopTouchY = 0, shopTouchMoved = false;
        document.addEventListener('touchstart', function(ev) {
            shopTouchMoved = false;
            if (ev.touches && ev.touches[0]) {
                shopTouchX = ev.touches[0].clientX;
                shopTouchY = ev.touches[0].clientY;
            }
        }, { capture: true, passive: true });
        document.addEventListener('touchmove', function(ev) {
            if (ev.touches && ev.touches[0]) {
                if (Math.abs(ev.touches[0].clientX - shopTouchX) > 9 || Math.abs(ev.touches[0].clientY - shopTouchY) > 9) {
                    shopTouchMoved = true;
                }
            }
        }, { capture: true, passive: true });

        function triggerMobileShopTab(navEl, targetTabName) {
            var tabIdxMap = { Deals: 0, Boosts: 1, Gold: 2, Cards: 3, VipShop: 4, Exchange: 5 };
            var idx = tabIdxMap[targetTabName];
            if (navEl && idx != null) {
                var navLinks = navEl.querySelectorAll('a.tab');
                if (navLinks[idx]) {
                    var linkScope = window.angular ? window.angular.element(navLinks[idx]).scope() : null;
                    if (linkScope && typeof linkScope.selectTab === 'function') {
                        linkScope.selectTab(targetTabName);
                        return;
                    }
                    navLinks[idx].click();
                }
            }
        }
        function handleMobileShopTap(ev) {
            if ((window.innerWidth || 1024) > 820) return;
            if (ev.type === 'touchend' && (shopTouchMoved || !ev.cancelable)) return;
            var t = ev.target;
            if (!t || !t.closest) return;

            var subBtn = t.closest('[data-tkm-shoptab]');
            var heroEditBtn = !subBtn ? t.closest('#tkmHeroEditBtn') : null;
            var infoBtn = (!subBtn && !heroEditBtn) ? t.closest('.tkm-bundle-info-btn') : null;
            var bgTap = (!subBtn && !heroEditBtn && !infoBtn) ? t.closest('.premiumDeals .packageImageBackground, .boostOffers .packageImageBackground') : null;
            if (!subBtn && !heroEditBtn && !infoBtn && !bgTap) return;

            var now = Date.now();
            if (ev.type === 'click' && (now - lastShopTapTs) < 420) {
                if (ev.cancelable) ev.preventDefault();
                ev.stopPropagation();
                return;
            }
            if (ev.type === 'touchend') lastShopTapTs = now;

            if (heroEditBtn) {
                if (ev.cancelable) ev.preventDefault();
                ev.stopPropagation();
                var heroScope = getScope('.modalWrapper:not(.ng-hide) #hero');
                if (heroScope && typeof heroScope.openOverlay === 'function') {
                    applyAngular(function() { heroScope.openOverlay('heroEditor'); });
                }
                return;
            }

            if (subBtn) {
                if (ev.cancelable) ev.preventDefault();
                ev.stopPropagation();
                var targetTab = subBtn.getAttribute('data-tkm-shoptab');
                var navEl = document.querySelector('.modalWrapper:not(.ng-hide) .shop nav.tabulation.vertical');
                var shopEl = document.querySelector('.modalWrapper:not(.ng-hide) .shop');
                var shopScope = shopEl && window.angular ? window.angular.element(shopEl).scope() : null;
                applyAngular(function() {
                    if (targetTab === 'Voucher') {
                        triggerMobileShopTab(navEl, 'Gold');
                        if (shopScope && typeof shopScope.gotoStep === 'function' && shopScope.SHOP_STEP) {
                            shopScope.gotoStep(shopScope.SHOP_STEP.VOUCHER_REDEMPTION);
                        }
                    } else {
                        triggerMobileShopTab(navEl, targetTab);
                        if (targetTab === 'Gold' && shopScope && typeof shopScope.gotoStep === 'function' && shopScope.SHOP_STEP) {
                            shopScope.gotoStep(shopScope.SHOP_STEP.SELECT_PRODUCT);
                        }
                    }
                });
                setTimeout(syncMobileShopModal, 50);
                return;
            }

            if (infoBtn || bgTap) {
                var pkgCard = (infoBtn || bgTap).closest('.packageContainer');
                if (pkgCard && pkgCard.querySelector('.packageItems tr')) {
                    if (ev.cancelable) ev.preventDefault();
                    ev.stopPropagation();
                    pkgCard.classList.toggle('tk-bundle-open');
                }
            }
        }
        document.addEventListener('touchend', handleMobileShopTap, true);
        document.addEventListener('click', handleMobileShopTap, true);

        document.addEventListener('pointerdown', function(ev) {
            if (!openDrawerName) return;
            var t = ev.target;
            if (!t) return;
            if (t.closest && (t.closest('.tkm-hud-drawer') || t.closest('#tkmBottomLeftTab') || t.closest('#tkmBottomRightCluster') || t.closest('#tkmVillageSwitcher') || t.closest('#tkmRightRail'))) {
                return;
            }
            window.tkmCloseDrawers();
        });

        setInterval(syncMobileHud, 350);
        window.addEventListener('resize', syncMobileHud);
        window.addEventListener('hashchange', function() { setTimeout(syncMobileHud, 80); });
    })();
    </script>
    <!-- include RUM -->

</html>