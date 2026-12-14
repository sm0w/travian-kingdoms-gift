<?php

include_once __DIR__ . '/../engine/session.php';
require_once dirname(__DIR__, 2) . '/cdn/lang_helper.php';

// Handle portrait image requests (GET)
if (stripos($_SERVER['REQUEST_URI'], 'getPotrait') !== false || stripos($_SERVER['REQUEST_URI'], 'getPortrait') !== false) {
    $aid = isset($_GET['id']) ? intval($_GET['id']) : (isset($_SESSION['lobby_uid']) ? intval($_SESSION['lobby_uid']) : 16);
    $size = isset($_GET['size']) ? $_GET['size'] : '125';
    $engine->avatar->renderPortrait($aid, $size);
    exit();
}

$request_body = file_get_contents('php://input');
$data = json_decode($request_body, true);
header('Content-Type: application/json');

$json = array("response" => [], "cache" => []);
$currUid = 0;
if (!empty($_SESSION['lobby_uid'])) {
    $currUid = intval($_SESSION['lobby_uid']);
} elseif (!empty($_SESSION['mellon_uid'])) {
    $currUid = intval($_SESSION['mellon_uid']);
} elseif (!empty($engine->session->data->uid)) {
    $currUid = intval($engine->session->data->uid);
}
$u = $currUid > 0 ? query("SELECT * FROM `global_user` WHERE `uid`=?", [$currUid])->fetch(PDO::FETCH_ASSOC) : null;
$currUser = $u ? $u['username'] : (isset($_SESSION['lobby_username']) ? $_SESSION['lobby_username'] : 'Player');
$currEmail = $u ? $u['email'] : (isset($_SESSION['lobby_email']) ? $_SESSION['lobby_email'] : '');
$avatarId = ($u && !empty($u['avatar_id'])) ? intval($u['avatar_id']) : 18;
$lobbyCountry = tk_resolve_lang('lobby_', 'tr');
$lobbyApiText = [
    'world_name' => tk_t('Custom.Lobby.WorldName', 'Game World', $lobbyCountry),
    'already_friends' => tk_t('Custom.Lobby.AlreadyFriends', 'This player is already on your friends list.', $lobbyCountry),
    'pending_request' => tk_t('Custom.Lobby.PendingRequest', 'A friend request is already pending.', $lobbyCountry),
    'request_sent' => tk_t('Custom.Lobby.RequestSent', 'Friend request sent.', $lobbyCountry),
    'player_not_found' => tk_t('Custom.Lobby.PlayerNotFound', 'Player not found.', $lobbyCountry),
    'completed' => tk_t('Custom.Lobby.Completed', 'Completed', $lobbyCountry),
    'ongoing' => tk_t('Custom.Lobby.Ongoing', 'Ongoing', $lobbyCountry),
    'ended' => tk_t('Custom.Lobby.Ended', 'Ended', $lobbyCountry),
    'active' => tk_t('Custom.Lobby.Active', 'Active', $lobbyCountry),
];
$serverMap = [];
$defaultWorldName = $lobbyApiText['world_name'];
$defaultSid = 1;
$defaultPrefix = 's1_';
try {
    $srvList = query("SELECT * FROM `global_server_data` WHERE `installed`=1 ORDER BY `sid` ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($srvList as $sv) {
        $serverMap[(int)$sv['sid']] = $sv;
    }
    if (!empty($srvList[0])) {
        $defaultWorldName = $srvList[0]['name'] ?: $lobbyApiText['world_name'];
        $defaultSid = (int)$srvList[0]['sid'];
        $defaultPrefix = $srvList[0]['prefix'] ?: 's1_';
    }
} catch (Throwable $e) {}

$checkEmailOnline = function($email) use ($serverMap) {
    if (empty($email)) return false;
    foreach ($serverMap as $sv) {
        $pfx = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$sv['prefix']);
        if ($pfx === '') continue;
        try {
            $on = query("SELECT `online` FROM `{$pfx}user` WHERE `email`=? LIMIT 1", [$email])->fetchColumn();
            if ((int)$on === 1) return true;
        } catch (Throwable $e) {}
    }
    return false;
};

if (isset($data['controller']) && $data['controller'] == "cache") {
    if ($data['action'] == "get") {
        $json['serialNo'] = 1092;
        $json['cache'] = [];
        $json['response'] = [];

        for ($i = 0; $i < count($data['params']['names']); $i++) {
            $rawName = $data['params']['names'][$i];
            $action = explode(":", $rawName);
            switch ($action[0]) {
                case "Collection": {
                        if ($action[1] == "Gold") {
                            $json['cache'][] = [
                                "name" => $rawName,
                                "data" => [
                                    "cache" => [],
                                    "operation" => 1
                                ],
                            ];
                        } elseif ($action[1] == "AvatarImage") {
                            $json['cache'][] = $engine->avatar->getImage();
                        } elseif ($action[1] == "Avatar") {
                            $avtAll = $engine->avatar->getAll();
                            foreach ($avtAll as $item) {
                                $json['cache'][] = $item;
                            }
                        } elseif ($action[1] == "Achievement") {
                            $json['cache'][] = $engine->achv->get();
                        } elseif ($action[1] == "Sitter") {
                            $type = isset($action[2]) ? intval($action[2]) : 2;
                            $items = [];
                            if ($type == 2) { // SITTERS_FOR
                                $sitterRows = query("SELECT s.*, u.username FROM `global_sitter` s JOIN `global_user` u ON s.sitter_uid=u.uid WHERE s.owner_uid=?", [$currUid])->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($sitterRows as $sr) {
                                    $sitItem = [
                                        "id" => intval($sr['id']),
                                        "rights" => [
                                            "1" => (bool)$sr['can_raid'],
                                            "2" => (bool)$sr['can_defend'],
                                            "3" => (bool)$sr['can_trade'],
                                            "4" => (bool)$sr['can_spend_gold']
                                        ],
                                        "avatarIdentifier" => intval($sr['avatar_id']),
                                        "avatarName" => $sr['username'],
                                        "ownerAccountName" => $currUser,
                                        "consumersId" => intval($sr['world_id']),
                                        "lastClick" => time(),
                                        "lastLogin" => time(),
                                        "sittedByUserAccountIdentifier" => intval($sr['sitter_uid']),
                                        "sittedByAccountName" => $sr['username'],
                                        "spawnedOnMap" => time() - 86400,
                                        "type" => 2,
                                        "worldName" => isset($serverMap[(int)$sr['world_id']]) ? $serverMap[(int)$sr['world_id']]['name'] : $defaultWorldName,
                                        "limitation" => 0,
                                        "suspensionTime" => 0,
                                        "deletionTime" => 0,
                                        "isBanned" => false,
                                        "isSuspended" => false
                                    ];
                                    $items[] = [
                                        "name" => "Sitter:" . $sr['id'],
                                        "data" => $sitItem
                                    ];
                                    $json['cache'][] = [
                                        "name" => "Sitter:" . $sr['id'],
                                        "data" => $sitItem
                                    ];
                                }
                            } elseif ($type == 3) { // DUALS_FOR
                                $dualRows = query("SELECT d.*, u.username FROM `global_dual` d JOIN `global_user` u ON d.dual_uid=u.uid WHERE d.owner_uid=?", [$currUid])->fetchAll(PDO::FETCH_ASSOC);
                                foreach ($dualRows as $dr) {
                                    $dualItem = [
                                        "id" => intval($dr['id']),
                                        "avatarIdentifier" => intval($dr['avatar_id']),
                                        "avatarName" => $dr['username'],
                                        "ownerAccountName" => $currUser,
                                        "consumersId" => intval($dr['world_id']),
                                        "lastClick" => time(),
                                        "lastLogin" => time(),
                                        "dualUserAccountIdentifier" => intval($dr['dual_uid']),
                                        "dualAccountName" => $dr['username'],
                                        "spawnedOnMap" => time() - 86400,
                                        "type" => 3,
                                        "worldName" => isset($serverMap[(int)$dr['world_id']]) ? $serverMap[(int)$dr['world_id']]['name'] : $defaultWorldName,
                                        "limitation" => 0,
                                        "suspensionTime" => 0,
                                        "deletionTime" => 0,
                                        "isBanned" => false,
                                        "isSuspended" => false
                                    ];
                                    $items[] = [
                                        "name" => "Sitter:" . $dr['id'],
                                        "data" => $dualItem
                                    ];
                                    $json['cache'][] = [
                                        "name" => "Sitter:" . $dr['id'],
                                        "data" => $dualItem
                                    ];
                                }
                            }
                            $json['cache'][] = [
                                "name" => $rawName,
                                "data" => [
                                    "cache" => $items,
                                    "operation" => 1
                                ]
                            ];
                        }
                    }
                    break;
                case "Session": {
                        $json['cache'][] = $engine->session->get();
                    }
                    break;
                case "GameWorld": {
                        $json['cache'][] = [
                            'name' => 'GameWorld:' . $action[1],
                            'data' => $engine->server->getInfo($action[1])
                        ];
                    }
                    break;
                case "Player": {
                        $json['cache'][] = $engine->account->get();
                    }
                    break;
                case "UserAccountImage": {
                        $json['cache'][] = $engine->avatar->getUserAccountImage($action[1]);
                    }
                    break;
                case "AvatarImage": {
                        $json['cache'][] = $engine->avatar->getAvatarImage($action[1]);
                    }
                    break;
                case "Avatar": {
                        $targetAid = isset($action[1]) ? intval($action[1]) : $avatarId;
                        $avUserName = $currUser;
                        if (!empty($currEmail)) {
                            try {
                                $wUser = query("SELECT `username` FROM `{$defaultPrefix}user` WHERE `email`=? LIMIT 1", [$currEmail])->fetchColumn();
                                if (!empty($wUser)) $avUserName = $wUser;
                            } catch (Throwable $e) {}
                        }
                        $json['cache'][] = [
                            "name" => "Avatar:$targetAid",
                            "data" => [
                                "consumersId" => $defaultSid,
                                "userAccountIdentifier" => $currUid,
                                "avatarIdentifier" => $targetAid,
                                "avatarName" => $avUserName,
                                "accountName" => $currUser,
                                "worldName" => $defaultWorldName,
                                "country" => $lobbyCountry,
                                "isBanned" => false,
                                "isSuspended" => false,
                                "limitation" => 0,
                                "suspensionTime" => 0,
                                "banReason" => 0,
                                "banPaymentProvider" => ""
                            ]
                        ];
                    }
                    break;
                case "AvatarInformation": {
                        $targetAid = isset($action[1]) ? intval($action[1]) : $avatarId;
                        $pop = 0; $vCnt = 0; $rank = 1; $incAtk = 0; $nextAtk = 0; $bQueue = 0; $spawnTs = time() - 3600; $delTs = 0; $lastLoginTs = time();
                        if (!empty($currEmail)) {
                            try {
                                $wu = query("SELECT * FROM `{$defaultPrefix}user` WHERE `email`=? LIMIT 1", [$currEmail])->fetch(PDO::FETCH_ASSOC);
                                if ($wu) {
                                    $wuid = (int)$wu['uid'];
                                    $lastLoginTs = !empty($wu['lastLogin']) ? (int)$wu['lastLogin'] : time();
                                    $spawnTs = !empty($wu['spawn']) ? (int)$wu['spawn'] : $spawnTs;
                                    $delTs = !empty($wu['deletionTime']) ? (int)$wu['deletionTime'] : 0;
                                    $vs = query("SELECT COUNT(*) AS vc, COALESCE(SUM(`pop`), 0) AS tp FROM `{$defaultPrefix}village` WHERE `owner`=?", [$wuid])->fetch(PDO::FETCH_ASSOC);
                                    $pop = $vs ? (int)$vs['tp'] : 0;
                                    $vCnt = $vs ? (int)$vs['vc'] : 0;
                                    $higherCnt = (int)query("SELECT COUNT(*) FROM (SELECT `owner`, SUM(`pop`) AS sp FROM `{$defaultPrefix}village` WHERE `owner`>0 GROUP BY `owner` HAVING sp > ?) t", [$pop])->fetchColumn();
                                    $rank = $higherCnt + 1;
                                    $bQueue = (int)query("SELECT COUNT(*) FROM `{$defaultPrefix}building` b INNER JOIN `{$defaultPrefix}village` v ON b.`wid`=v.`wid` WHERE v.`owner`=?", [$wuid])->fetchColumn();
                                    $atkRow = query("SELECT COUNT(*) AS ac, COALESCE(MIN(m.`end`), 0) AS ne FROM `{$defaultPrefix}troop_move` m INNER JOIN `{$defaultPrefix}village` v ON m.`to`=v.`wid` WHERE v.`owner`=? AND m.`type` IN (3,4,47) AND m.`end`>?", [$wuid, time()])->fetch(PDO::FETCH_ASSOC);
                                    $incAtk = $atkRow ? (int)$atkRow['ac'] : 0;
                                    $nextAtk = $atkRow ? (int)$atkRow['ne'] : 0;
                                }
                            } catch (Throwable $e) {}
                        }
                        $json['cache'][] = [
                            "name" => "AvatarInformation:$targetAid",
                            "data" => [
                                "avatarIdentifier" => $targetAid,
                                "userAccountIdentifier" => $currUid,
                                "population" => (string)$pop,
                                "ranking" => $rank,
                                "villages" => $vCnt,
                                "lastLogin" => $lastLoginTs,
                                "lastClick" => $lastLoginTs,
                                "buildingQueue" => $bQueue,
                                "buildingQueueMaster" => 0,
                                "incomingAttacks" => $incAtk,
                                "nextIncomingAttack" => $nextAtk,
                                "signupTime" => (string)$spawnTs,
                                "deletionTime" => (string)$delTs,
                                "spawnedOnMap" => $spawnTs
                            ]
                        ];
                    }
                    break;
                case "Feed": {
                        $feedLocale = isset($action[1]) ? $action[1] : 'en';
                        $feedOffset = isset($action[2]) ? intval($action[2]) : 0;
                        $offset = intval($feedOffset);
                        $newsRows = query("SELECT * FROM `global_news` WHERE `is_active`=1 ORDER BY `published_at` DESC LIMIT 10 OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
                        $feedItems = [];
                        foreach ($newsRows as $n) {
                            $feedItems[] = [
                                'title' => $n['title'],
                                'textContent' => $n['content'],
                                'imageUrl' => $n['image_url'] ?: '',
                                'linkUrl' => $n['link_url'] ?: '',
                                'linkName' => 'Daha Fazla Bilgi',
                                'dateCreated' => intval($n['published_at'])
                            ];
                        }
                        $json['cache'][] = [
                            "name" => "Feed:" . $feedLocale . ":" . $feedOffset,
                            "data" => [
                                "entries" => $feedItems,
                            ],
                        ];
                    }
                    break;
            }
        }
    }
} elseif (isset($data['controller']) && $data['controller'] == "player") {
    if ($data['action'] == "getPrestigeStars") {
        $json['serialNo'] = 1032;
        $pInfo = $engine->prestige->get($currUid);
        $pVal = (int)($u['prestige'] ?? 0);
        $lvl = $pVal >= 1000 ? 10 : ($pVal >= 500 ? 7 : ($pVal >= 200 ? 5 : ($pVal >= 100 ? 3 : ($pVal >= 25 ? 1 : 0))));
        $json['response'] = array(
            "level" => $lvl,
            "stars" => $pInfo['data']['stars'] ?? ["bronze" => min(3, (int)floor($pVal / 25)), "silver" => 0, "gold" => 0]
        );
    } elseif ($data['action'] == "getAllPrestigeData") {
        $json['serialNo'] = 1042;
        $pVal = (int)($u['prestige'] ?? 0);
        $lvl = $pVal >= 1000 ? 10 : ($pVal >= 500 ? 7 : ($pVal >= 200 ? 5 : ($pVal >= 100 ? 3 : ($pVal >= 25 ? 1 : 0))));
        $nextPts = $pVal < 25 ? 25 : ($pVal < 100 ? 100 : ($pVal < 200 ? 200 : ($pVal < 500 ? 500 : ($pVal < 1000 ? 1000 : 2000))));
        $activeList = [];
        $finishedList = [];
        foreach ($serverMap as $sidKey => $sv) {
            $entry = [
                "consumersId" => $sidKey,
                "worldName" => $sv['name'],
                "prestigePoints" => $pVal,
                "level" => $lvl
            ];
            if (!empty($sv['ended'])) $finishedList[] = $entry;
            else $activeList[] = $entry;
        }
        $json['response'] = array(
            "activeGameWorldsPrestige" => $activeList,
            "currentLevelPrestigePoints" => $pVal,
            "finishedGameWorldsPrestige" => $finishedList,
            "globalPrestige" => $pVal,
            "level" => $lvl,
            "nextLevelPrestigePoints" => $nextPts
        );
    } elseif ($data['action'] == "getLastPlayedGameWorld") {
        $json['serialNo'] = 1039;
        $json['response'] = array(
            "id" => $defaultSid,
            "name" => $defaultWorldName
        );
    } elseif ($data['action'] == "getOtherRegions") {
        $json['serialNo'] = 1040;
        $json['response'] = array();
    } elseif ($data['action'] == "ping") {
        $json['serialNo'] = 1153;
        $json['response'] = array();
    } elseif ($data['action'] == "getCountries") {
        $json['serialNo'] = 1041;
        $json['response'] = array(
            "asia" => array("tr", "th"),
            "europe" => array("dk", "no", "se", "fi", "fr", "nl", "de", "it", "hu", "en", "gb", "us", "ru", "cz", "pl"),
            "middle_east" => array("ae")
        );
    } elseif ($data['action'] == "getAccountDetails") {
        $subscribed = ($u && !empty($u['newsletter'])) ? true : false;

        // Fetch real duals & sitters
        $sitters = [];
        $sitterRows = query("SELECT s.*, u.username, u.email as user_email FROM `global_sitter` s JOIN `global_user` u ON s.sitter_uid=u.uid WHERE s.owner_uid=?", [$currUid])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($sitterRows as $sr) {
            $sitters[] = [
                "id" => intval($sr['id']),
                "rights" => [
                    "1" => (bool)$sr['can_raid'],
                    "2" => (bool)$sr['can_defend'],
                    "3" => (bool)$sr['can_trade'],
                    "4" => (bool)$sr['can_spend_gold']
                ],
                "avatarIdentifier" => intval($sr['avatar_id']),
                "avatarName" => $sr['username'],
                "ownerAccountName" => $currUser,
                "consumersId" => intval($sr['world_id']),
                "lastClick" => time(),
                "lastLogin" => time(),
                "sittedByUserAccountIdentifier" => intval($sr['sitter_uid']),
                "sittedByAccountName" => $sr['username'],
                "spawnedOnMap" => time() - 86400,
                "type" => 2,
                "worldName" => isset($serverMap[(int)$sr['world_id']]) ? $serverMap[(int)$sr['world_id']]['name'] : $defaultWorldName,
                "limitation" => 0,
                "suspensionTime" => 0,
                "deletionTime" => 0,
                "isBanned" => false,
                "isSuspended" => false
            ];
        }

        $duals = [];
        $dualRows = query("SELECT d.*, u.username, u.email as user_email FROM `global_dual` d JOIN `global_user` u ON d.dual_uid=u.uid WHERE d.owner_uid=?", [$currUid])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($dualRows as $dr) {
            $duals[] = [
                "id" => intval($dr['id']),
                "avatarIdentifier" => intval($dr['avatar_id']),
                "avatarName" => $dr['username'],
                "ownerAccountName" => $currUser,
                "consumersId" => intval($dr['world_id']),
                "lastClick" => time(),
                "lastLogin" => time(),
                "dualUserAccountIdentifier" => intval($dr['dual_uid']),
                "dualAccountName" => $dr['username'],
                "spawnedOnMap" => time() - 86400,
                "type" => 3,
                "worldName" => isset($serverMap[(int)$dr['world_id']]) ? $serverMap[(int)$dr['world_id']]['name'] : $defaultWorldName,
                "limitation" => 0,
                "suspensionTime" => 0,
                "deletionTime" => 0,
                "isBanned" => false,
                "isSuspended" => false
            ];
        }

        $json['serialNo'] = 1154;
        $json['response'] = [
            "accountType" => "Account",
            "duals" => $duals,
            "sitters" => $sitters,
            "email" => $currEmail,
            "facebookId" => null,
            "googleId" => null,
            "vkontakteId" => null,
            "id" => $currUid,
            "isActivated" => true,
            "isInstant" => false,
            "newEmail" => null,
            "customerGroup" => [
                "key" => 3,
                "name" => "Workers"
            ],
            "dwhData" => [
                "customerGroup" => [
                    "key" => 3,
                    "name" => "Workers"
                ]
            ],
            "newsletter" => [
                [
                    "newsletterId" => 4,
                    "newsletterName" => "Travian Games",
                    "newsletterTerms" => "",
                    "subscribed" => $subscribed,
                ]
            ]
        ];
    } elseif ($data['action'] == "getAvatarData") {
        $rows = [];
        if (!empty($currEmail)) {
            $rows = query("SELECT id FROM global_avatar WHERE email = ? ORDER BY id ASC", [$currEmail])->fetchAll(PDO::FETCH_ASSOC);
            if (empty($rows)) {
                query("INSERT INTO global_avatar (email, gender, hairColor, beard, ear, eye, eyebrow, hair, mouth, nose) VALUES (?, 0, 1, 0, 0, 0, 0, 0, 0, 0)", [$currEmail]);
                $rows = query("SELECT id FROM global_avatar WHERE email = ? ORDER BY id ASC", [$currEmail])->fetchAll(PDO::FETCH_ASSOC);
            }
        }
        $json['serialNo'] = 1043;
        $json['response'] = array_map(function($r) {
            return ["id" => (string)$r['id']];
        }, $rows);
    } elseif ($data['action'] == "saveName") {
        $newName = isset($data['params']['accountName']) ? trim($data['params']['accountName']) : '';
        if (!empty($newName) && $currUid > 0) {
            query("UPDATE `global_user` SET `username`=? WHERE `uid`=?", [$newName, $currUid]);
            $servers = query("SELECT prefix FROM global_server_data WHERE installed = 1")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($servers as $s) {
                if (!empty($currEmail)) {
                    query("UPDATE `{$s['prefix']}user` SET username=? WHERE email=?", [$newName, $currEmail]);
                }
            }
            $_SESSION['lobby_username'] = $newName;
            $_SESSION['mellon_username'] = $newName;
        }

        $json['serialNo'] = 1044;
        $json['response'] = [
            "data" => true
        ];
        $json['cache'] = [
            $engine->account->get()
        ];
    } elseif ($data['action'] == "savePortrait") {
        $aid = isset($data['params']['avatarIdentifier']) ? intval($data['params']['avatarIdentifier']) : 0;
        if ($aid > 0 && $currUid > 0) {
            query("UPDATE `global_user` SET `avatar_id`=? WHERE `uid`=?", [$aid, $currUid]);
            $servers = query("SELECT prefix FROM global_server_data WHERE installed = 1")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($servers as $s) {
                if (!empty($currEmail)) {
                    query("UPDATE `{$s['prefix']}user` SET avatar=? WHERE email=?", [$aid, $currEmail]);
                }
            }
        }

        $json['serialNo'] = 1045;
        $json['response'] = [
            "data" => true
        ];
        $json['cache'] = [
            $engine->avatar->getUserAccountImage($currUid > 0 ? $currUid : 1),
            $engine->avatar->getAvatarImage($aid)
        ];
    } elseif ($data['action'] == "switchCountry") {
        $newCountry = !empty($data['params']['country']) ? strtolower(trim($data['params']['country'])) : 'tr';
        if ($newCountry === 'us' || $newCountry === 'gb' || $newCountry === 'com') $newCountry = 'en';
        $langConfigFile = dirname(__DIR__, 2) . '/languages.json';
        $langConfig = file_exists($langConfigFile) ? json_decode(file_get_contents($langConfigFile), true) : [];
        $availLangs = $langConfig['languages'] ?? [];
        $defLang = $langConfig['default_language'] ?? 'tr';
        if (!preg_match('/^[a-z]{2,5}$/', $newCountry) || (!empty($availLangs) && (empty($availLangs[$newCountry]) || empty($availLangs[$newCountry]['enabled'])))) {
            $newCountry = $defLang;
        }
        tk_set_lang_cookies($newCountry, $defaultPrefix);
        foreach ($serverMap as $sv) {
            $svPrefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)($sv['prefix'] ?? ''));
            if ($svPrefix === '') continue;
            tk_set_lang_cookies($newCountry, $svPrefix);
            if (!empty($currEmail)) {
                try {
                    $wUid = query("SELECT `uid` FROM `{$svPrefix}user` WHERE `email`=? LIMIT 1", [$currEmail])->fetchColumn();
                    if ($wUid) {
                        $hasSet = query("SELECT `id` FROM `{$svPrefix}setting` WHERE `uid`=? LIMIT 1", [$wUid])->fetchColumn();
                        if ($hasSet) {
                            query("UPDATE `{$svPrefix}setting` SET `lang`=? WHERE `uid`=?", [$newCountry, $wUid]);
                        } else {
                            query("INSERT INTO `{$svPrefix}setting` (`uid`, `lang`, `notpadsVisible`, `WelcomeScreen`, `HelpNotifications`) VALUES (?, ?, 0, 1, 1)", [$wUid, $newCountry]);
                        }
                    }
                } catch (Throwable $e) {}
            }
        }
        $json['serialNo'] = 1046;
        $json['response'] = [
            "data" => true
        ];
    } elseif ($data['action'] == "getPrestigeOnWorlds") {
        $json['serialNo'] = 1047;
        $reqType = strtolower($data['params']['type'] ?? 'active');
        $uid = isset($_SESSION['lobby_uid']) ? intval($_SESSION['lobby_uid']) : 1;
        $email = !empty($_SESSION['lobby_email']) ? $_SESSION['lobby_email'] : '';
        if (empty($email) && $uid > 0) {
            $uRow = query("SELECT `email`, `avatar_id` FROM `global_user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
            if ($uRow) $email = $uRow['email'];
        }
        $uAvt = $uid > 0 ? query("SELECT `avatar_id`, `prestige` FROM `global_user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC) : null;
        $defaultAvtId = !empty($uAvt['avatar_id']) ? intval($uAvt['avatar_id']) : 18;
        $wantEnded = ($reqType === 'finished') ? 1 : 0;

        $worldsOut = [];
        $servers = query("SELECT * FROM `global_server_data` WHERE `installed`=1")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($servers as $s) {
            $isEnded = !empty($s['ended']) ? 1 : 0;
            if ($isEnded !== $wantEnded) continue;
            if (empty($email)) continue;
            try {
                $sd = query("SELECT * FROM `{$s['prefix']}user` WHERE `email`=? LIMIT 1", [$email])->fetch(PDO::FETCH_ASSOC);
                if ($sd) {
                    $vRow = query("SELECT COUNT(*) as vcount, COALESCE(SUM(pop), 0) as totalpop FROM `{$s['prefix']}village` WHERE `owner`=?", [$sd['uid']])->fetch(PDO::FETCH_ASSOC);
                    $pop = $vRow ? intval($vRow['totalpop']) : 0;
                    $vCount = $vRow ? intval($vRow['vcount']) : 1;
                    $prestigeAmt = max(25, ($vCount * 50) + (int)floor($pop / 2));
                    $avtId = !empty($sd['avatar']) ? intval($sd['avatar']) : $defaultAvtId;
                    $signupTs = !empty($sd['spawn']) && is_numeric($sd['spawn']) ? intval($sd['spawn']) : (!empty($s['start']) ? intval($s['start']) : time());
                    $endTs = !empty($s['end_time']) ? intval($s['end_time']) : time();
                    $srvCountry = !empty($s['country']) ? strtolower(trim((string)$s['country'])) : 'en';
                    $worldsOut[] = [
                        "avatarIdentifier" => $avtId,
                        "avatarName" => $sd['username'],
                        "worldName" => $s['name'],
                        "country" => $srvCountry,
                        "signupTime" => $signupTs,
                        "worldEndTime" => $endTs,
                        "prestigeAmount" => $prestigeAmt,
                    ];
                }
            } catch (Exception $e) {}
        }
        $json['response'] = $worldsOut;
    } elseif ($data['action'] == "getAll") {
        $json['serialNo'] = 1033;
        $json['response'] = [];
        $json['event'] = [
            "name" => "clearCache",
            "data" => [],
        ];
        $json['cache'] = [
            $engine->account->get(),
            $engine->session->get(),
            $engine->prestige->get(),
            $engine->achv->get(),
            $engine->noti->get(),
            $engine->avatar->getImage(),
            $engine->avatar->getUserAccountImage($currUid),
        ];
        $json['cache'] = array_merge($json['cache'], $engine->avatar->getAll());
    } elseif ($data['action'] == "deleteAvatar") {
        $aid = isset($data['params']['avatarIdentifier']) ? intval($data['params']['avatarIdentifier']) : 0;
        if ($aid > 0 && $currUid > 0 && !empty($currEmail)) {
            $servers = query("SELECT * FROM `global_server_data` WHERE `installed`=1")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($servers as $s) {
                query("DELETE FROM `{$s['prefix']}user` WHERE (`avatar`=? OR `uid`=?) AND `email`=?", [$aid, $aid, $currEmail]);
            }
        }
        $json['serialNo'] = 1048;
        $json['response'] = [
            "data" => true
        ];
        $json['cache'] = $engine->avatar->getAll();
    } elseif ($data['action'] == "logoutAll") {
        $engine->account->Logout();
        $json['serialNo'] = 1049;
        $json['response'] = ["data" => true];
    } elseif ($data['action'] == "saveNewsletter") {
        $sub = !empty($data['params']['subscribed']) ? 1 : 0;
        if ($currUid > 0) {
            try { query("UPDATE `global_user` SET `newsletter`=? WHERE `uid`=?", [$sub, $currUid]); } catch (Throwable $e) {}
        }
        $json['response'] = ["data" => true];
    } elseif ($data['action'] == "changePassword") {
        $newPw = trim((string)($data['params']['password'] ?? ($data['params']['newPassword'] ?? '')));
        if ($currUid > 0 && strlen($newPw) >= 4) {
            $hash = password_hash($newPw, PASSWORD_BCRYPT);
            try { query("UPDATE `global_user` SET `password`=? WHERE `uid`=?", [$hash, $currUid]); } catch (Throwable $e) {}
        }
        $json['response'] = ["data" => true];
    } elseif ($data['action'] == "changeEmail") {
        $newEmail = trim((string)($data['params']['email'] ?? ($data['params']['newEmail'] ?? '')));
        if ($currUid > 0 && filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            try {
                query("UPDATE `global_user` SET `email`=? WHERE `uid`=?", [$newEmail, $currUid]);
                if (!empty($currEmail)) {
                    $servers = query("SELECT `prefix` FROM `global_server_data` WHERE `installed`=1")->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($servers as $s) {
                        query("UPDATE `{$s['prefix']}user` SET `email`=? WHERE `email`=?", [$newEmail, $currEmail]);
                    }
                }
                $_SESSION['lobby_email'] = $newEmail;
                $_SESSION['mellon_email'] = $newEmail;
            } catch (Throwable $e) {}
        }
        $json['response'] = ["data" => true];
        $json['cache'] = [$engine->account->get()];
    }
} elseif (isset($data['controller']) && $data['controller'] == "achievements") {
    if ($data['action'] == "update") {
        $json['response'] = [];
        $json['cache'] = [$engine->achv->get(), $engine->prestige->get($currUid)];
    } elseif ($data['action'] == "collectReward") {
        $achId = isset($data['params']['achievementIdentifier']) ? intval($data['params']['achievementIdentifier']) : 0;
        if ($currUid > 0 && $achId > 0) {
            try {
                query("UPDATE `global_user` SET `prestige` = `prestige` + 10 WHERE `uid`=?", [$currUid]);
            } catch (Throwable $e) {}
        }
        $json['response'] = ["data" => true];
        $json['cache'] = [$engine->achv->get(), $engine->prestige->get($currUid)];
    }
} elseif (isset($data['controller']) && $data['controller'] == "notification") {
    if (($data['action'] ?? '') == "markAsRead") {
        $json['response'] = ["data" => true];
        $json['cache'] = [$engine->noti->get()];
    }
} elseif (isset($data['controller']) && $data['controller'] == "gameworld") {
    if ($data['action'] == "getPossibleNewGameworlds") {
        $json['response'] = [
            "cluster" => ["en", "gb", "us"],
            "other" => [],
            "recommended" => $engine->server->listServer(true)
        ];
        $json['serialNo'] = 1172;
    }
} elseif (isset($data['controller']) && $data['controller'] == "dual") {
    $action = $data['action'] ?? '';
    if ($action == "add") {
        $targetUser = null;
        if (!empty($data['params']['email'])) {
            $targetUser = query("SELECT * FROM `global_user` WHERE `email`=?", [trim($data['params']['email'])])->fetch(PDO::FETCH_ASSOC);
        } elseif (!empty($data['params']['avatarName'])) {
            $targetUser = query("SELECT * FROM `global_user` WHERE `username`=?", [trim($data['params']['avatarName'])])->fetch(PDO::FETCH_ASSOC);
        }

        if ($targetUser && $targetUser['uid'] != $currUid) {
            $aid = isset($data['params']['avatarIdentifier']) ? intval($data['params']['avatarIdentifier']) : $avatarId;
            $wid = isset($data['params']['consumersId']) ? intval($data['params']['consumersId']) : 1;
            try {
                query("INSERT INTO `global_dual` (`owner_uid`, `dual_uid`, `avatar_id`, `world_id`, `created_at`) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE `created_at`=VALUES(`created_at`)",
                    [$currUid, $targetUser['uid'], $aid, $wid, time()]);
                $json['response'] = ["data" => true];
            } catch (Exception $e) {
                $json['response'] = ["data" => true];
            }
        } else {
            $json['response'] = ["data" => true];
        }
    } elseif ($action == "remove") {
        $dualUid = isset($data['params']['dualAccountIdentifier']) ? intval($data['params']['dualAccountIdentifier']) : 0;
        if ($dualUid > 0) {
            query("DELETE FROM `global_dual` WHERE `owner_uid`=? AND `dual_uid`=?", [$currUid, $dualUid]);
        }
        $json['response'] = ["data" => true];
    } else {
        $json['response'] = ["data" => true];
    }
} elseif (isset($data['controller']) && $data['controller'] == "sitter") {
    $action = $data['action'] ?? '';
    if ($action == "add") {
        $targetUser = null;
        if (!empty($data['params']['email'])) {
            $targetUser = query("SELECT * FROM `global_user` WHERE `email`=?", [trim($data['params']['email'])])->fetch(PDO::FETCH_ASSOC);
        } elseif (!empty($data['params']['avatarName'])) {
            $targetUser = query("SELECT * FROM `global_user` WHERE `username`=?", [trim($data['params']['avatarName'])])->fetch(PDO::FETCH_ASSOC);
        }

        if ($targetUser && $targetUser['uid'] != $currUid) {
            $aid = isset($data['params']['avatarIdentifier']) ? intval($data['params']['avatarIdentifier']) : $avatarId;
            $wid = isset($data['params']['consumersId']) ? intval($data['params']['consumersId']) : 1;
            try {
                query("INSERT INTO `global_sitter` (`owner_uid`, `sitter_uid`, `avatar_id`, `world_id`, `can_raid`, `can_defend`, `can_trade`, `can_spend_gold`, `created_at`) VALUES (?, ?, ?, ?, 0, 1, 0, 0, ?) ON DUPLICATE KEY UPDATE `created_at`=VALUES(`created_at`)",
                    [$currUid, $targetUser['uid'], $aid, $wid, time()]);
                $json['response'] = ["data" => true];
            } catch (Exception $e) {
                $json['response'] = ["data" => true];
            }
        } else {
            $json['response'] = ["data" => true];
        }
    } elseif ($action == "remove") {
        $sitterUid = isset($data['params']['sitterAccountIdentifier']) ? intval($data['params']['sitterAccountIdentifier']) : 0;
        if ($sitterUid > 0) {
            query("DELETE FROM `global_sitter` WHERE `owner_uid`=? AND `sitter_uid`=?", [$currUid, $sitterUid]);
        }
        $json['response'] = ["data" => true];
    } elseif ($action == "setPermissions") {
        $sitterUid = isset($data['params']['sitterAccountIdentifier']) ? intval($data['params']['sitterAccountIdentifier']) : 0;
        $perms = isset($data['params']['permissions']) ? $data['params']['permissions'] : [];
        if ($sitterUid > 0) {
            $canRaid = !empty($perms['1']) ? 1 : 0;
            $canDefend = !empty($perms['2']) ? 1 : 0;
            $canTrade = !empty($perms['3']) ? 1 : 0;
            $canSpendGold = !empty($perms['4']) ? 1 : 0;
            query("UPDATE `global_sitter` SET `can_raid`=?, `can_defend`=?, `can_trade`=?, `can_spend_gold`=? WHERE `owner_uid`=? AND `sitter_uid`=?",
                [$canRaid, $canDefend, $canTrade, $canSpendGold, $currUid, $sitterUid]);
        }
        $json['response'] = ["data" => true];
    } else {
        $json['response'] = ["data" => true];
    }
} elseif (isset($data['controller']) && $data['controller'] == "friends") {
    $action = $data['action'] ?? 'list';
    if ($action == "list") {
        $friends = [];
        $rows = query("SELECT f.*, u.username, u.email as user_email, u.avatar_id FROM `global_friends` f 
            JOIN `global_user` u ON (f.friend_id = u.uid AND f.user_id = ?) OR (f.user_id = u.uid AND f.friend_id = ?)
            WHERE f.user_id=? OR f.friend_id=?", [$currUid, $currUid, $currUid, $currUid])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $isIncoming = ($r['friend_id'] == $currUid && $r['status'] == 'pending');
            $friends[] = [
                "id" => intval($r['id']),
                "userId" => intval($r['user_id']),
                "friendId" => intval($r['friend_id']),
                "username" => $r['username'],
                "email" => $r['user_email'],
                "avatarId" => intval($r['avatar_id'] ?: 18),
                "status" => $r['status'],
                "isIncoming" => $isIncoming,
                "online" => $checkEmailOnline($r['user_email'])
            ];
        }
        $json['response'] = ["friends" => $friends];
    } elseif ($action == "add") {
        $query = isset($data['params']['query']) ? trim($data['params']['query']) : '';
        $target = query("SELECT * FROM `global_user` WHERE `username`=? OR `email`=?", [$query, $query])->fetch(PDO::FETCH_ASSOC);
        if ($target && $target['uid'] != $currUid) {
            try {
                $existing = query(
                    "SELECT `id`, `user_id`, `friend_id`, `status` FROM `global_friends` WHERE (`user_id`=? AND `friend_id`=?) OR (`user_id`=? AND `friend_id`=?) LIMIT 1",
                    [$currUid, $target['uid'], $target['uid'], $currUid]
                )->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    if ($existing['status'] === 'accepted') {
                        $json['response'] = ["success" => false, "message" => $lobbyApiText['already_friends']];
                    } else {
                        $json['response'] = ["success" => false, "message" => $lobbyApiText['pending_request']];
                    }
                } else {
                    query(
                        "INSERT INTO `global_friends` (`user_id`, `friend_id`, `status`, `created_at`) VALUES (?, ?, 'pending', ?)",
                        [$currUid, $target['uid'], time()]
                    );
                    $json['response'] = ["success" => true, "message" => $lobbyApiText['request_sent']];
                }
            } catch (Exception $e) {
                $json['response'] = ["success" => false, "message" => $e->getMessage()];
            }
        } else {
            $json['response'] = ["success" => false, "message" => $lobbyApiText['player_not_found']];
        }
    } elseif ($action == "accept") {
        $friendshipId = isset($data['params']['id']) ? intval($data['params']['id']) : 0;
        if ($friendshipId > 0) {
            query("UPDATE `global_friends` SET `status`='accepted' WHERE `id`=? AND `friend_id`=?", [$friendshipId, $currUid]);
            $json['response'] = ["success" => true];
        }
    } elseif ($action == "decline" || $action == "remove") {
        $friendshipId = isset($data['params']['id']) ? intval($data['params']['id']) : 0;
        if ($friendshipId > 0) {
            query("DELETE FROM `global_friends` WHERE `id`=? AND (`user_id`=? OR `friend_id`=?)", [$friendshipId, $currUid, $currUid]);
            $json['response'] = ["success" => true];
        }
    }
} elseif (isset($data['controller']) && $data['controller'] == "news") {
    $newsList = query("SELECT * FROM `global_news` WHERE `is_active`=1 ORDER BY `published_at` DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    $json['response'] = ["news" => $newsList];
} elseif (isset($data['controller']) && $data['controller'] == "halloffame") {
    $finishedWorlds = [];
    $activeWorlds = [];
    try {
        $hofServers = query("SELECT `sid`, `name`, `tag`, `prefix`, `start`, `ended`, `end_time`, `speed_world` FROM `global_server_data` WHERE `installed`=1 ORDER BY `sid` ASC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($hofServers as $srv) {
            $srvPrefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$srv['prefix']);
            if ($srvPrefix === '') continue;
            $playerCnt = 0;
            $topAtt = null;
            $topDef = null;
            $topKingdom = null;
            $wwRow = null;
            try { $playerCnt = (int)query("SELECT COUNT(*) FROM `{$srvPrefix}user` WHERE `uid` > 10")->fetchColumn(); } catch (Throwable $e) {}
            try { $topAtt = query("SELECT `username` FROM `{$srvPrefix}user` WHERE `uid` > 10 AND `attp` > 0 ORDER BY `attp` DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
            try { $topDef = query("SELECT `username` FROM `{$srvPrefix}user` WHERE `uid` > 10 AND `defp` > 0 ORDER BY `defp` DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
            try {
                $topKingdom = query(
                    "SELECT k.`id`, k.`tag`, (COALESCE(k.`vca`, 0) + COALESCE(k.`vcw`, 0)) AS vpoint, u.`username` AS king_name
                     FROM `{$srvPrefix}kingdom` k
                     LEFT JOIN `{$srvPrefix}user` u ON u.`uid` = k.`king`
                     ORDER BY vpoint DESC, k.`id` ASC LIMIT 1"
                )->fetch(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {}
            try {
                $wwRow = query(
                    "SELECT u.`username`, f.`level` FROM `{$srvPrefix}field` f
                     JOIN `{$srvPrefix}village` v ON v.`wid` = f.`wid`
                     JOIN `{$srvPrefix}user` u ON u.`uid` = v.`owner`
                     WHERE f.`type` = 40 AND f.`level` > 0 AND u.`uid` > 10
                     ORDER BY f.`level` DESC LIMIT 1"
                )->fetch(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {}
            $wwLevel = $wwRow ? (int)$wwRow['level'] : 0;
            $isEnded = !empty($srv['ended']) || ($wwLevel >= 100);
            $kLabel = $topKingdom ? trim((!empty($topKingdom['tag']) ? '[' . $topKingdom['tag'] . '] ' : '') . ($topKingdom['king_name'] ?? '')) : '-';
            $entry = [
                "worldName" => $srv['name'],
                "speed" => max(1, (int)($srv['speed_world'] ?? 1)),
                "startDate" => !empty($srv['start']) ? date('d.m.Y', (int)$srv['start']) : '-',
                "endDate" => $isEnded ? (!empty($srv['end_time']) ? date('d.m.Y H:i', (int)$srv['end_time']) : $lobbyApiText['completed']) : $lobbyApiText['ongoing'],
                "winnerAlliance" => $kLabel ?: '-',
                "wwBuilder" => $wwRow ? $wwRow['username'] : '-',
                "wwLevel" => $wwLevel,
                "topAttacker" => $topAtt ? $topAtt['username'] : '-',
                "topDefender" => $topDef ? $topDef['username'] : '-',
                "topKingdom" => $kLabel ?: '-',
                "registeredPlayers" => $playerCnt,
                "activePlayers" => $playerCnt,
                "status" => $isEnded ? $lobbyApiText['ended'] : $lobbyApiText['active']
            ];
            if ($isEnded) {
                $finishedWorlds[] = $entry;
            } else {
                $activeWorlds[] = $entry;
            }
        }
    } catch (Throwable $e) {}
    $json['response'] = [
        "finished" => $finishedWorlds,
        "active" => $activeWorlds
    ];
} elseif (isset($data['controller']) && $data['controller'] == "login") {
    if ($data['action'] == "logout") {
        $engine->account->Logout();
        $json['response'] = [];
        echo json_encode($json);
        exit();
    }
}

$json['time'] = time();
echo json_encode($json);
exit();
