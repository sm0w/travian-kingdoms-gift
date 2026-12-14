<?php

if ($data['action'] == "ping") {
    echo json_encode(array(
        "response" => array("data" => 0),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => array()
    ));
} elseif ($data['action'] == "chooseTribe") {
    if ($_SESSION[$engine->server->prefix . 'tutorial'] != 1) {
        query("UPDATE `" . $engine->server->prefix . "user` SET `tribe`=? WHERE `uid`=?;", array($data['params']['tribeId'], $_SESSION[$engine->server->prefix . 'uid']));
        query("UPDATE `" . $engine->server->prefix . "user` SET `tutorial`=? WHERE `uid`=?;", array(1, $_SESSION[$engine->server->prefix . 'uid']));
        $_SESSION[$engine->server->prefix . 'tutorial'] = 1;
        $_SESSION[$engine->server->prefix . 'tribe'] = $data['params']['tribeId'];

        $vid = - 10000 - $_SESSION[$engine->server->prefix . 'uid'];
        $engine->village->createVillage($_SESSION[$engine->server->prefix . 'uid'], $_SESSION[$engine->server->prefix . 'username'], $vid);
        $engine->building->setBuilding($vid, 20, 10, 0, true);
        $engine->building->setBuilding($vid, 23, 8, 0, true);
        $engine->building->setBuilding($vid, 27, 15, 3);
        $engine->building->setBuilding($vid, 31, 22, 0, true);
        $engine->building->setBuilding($vid, 32, 16, 1);
        $engine->building->setBuilding($vid, 33, 33, 0);
        $engine->building->setBuilding($vid, 34, 18, 0, true);
        $engine->building->setBuilding($vid, 35, 11, 0, true);
        $engine->building->setBuilding($vid, 39, 17, 0, true);
        $engine->building->setBuilding($vid, 40, 13, 0, true);

        $engine->unit->addUnit($vid, 1, 5,$_SESSION[$engine->server->prefix . 'uid']);
        $engine->unit->addUnit($vid, 2, 12,$_SESSION[$engine->server->prefix . 'uid']);
        $engine->unit->addUnit($vid, 11, 1,$_SESSION[$engine->server->prefix . 'uid']);

        try {
            $hasTutRb = query("SELECT `id` FROM `{$engine->server->prefix}robber` WHERE `owner`=? AND `wid`=536920065 LIMIT 1", [$_SESSION[$engine->server->prefix . 'uid']])->fetchColumn();
            if (!$hasTutRb) {
                query("INSERT INTO `{$engine->server->prefix}robber` (`owner`, `kingdom`, `wood`, `clay`, `iron`, `crop`, `treasure`, `troop`, `expire`, `wid`) VALUES (?, '0', 100, 100, 100, 100, 0, ?, 0, 536920065)", [
                    $_SESSION[$engine->server->prefix . 'uid'], json_encode([1 => 2])
                ]);
            }
        } catch (Throwable $e) {}

        setcookie("village", $vid, 0, '/');
    }
    $action = array(2 => 0);
    echo json_encode(array(
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "event" => array(
            array(
                "name" => "clearCache",
                "data" => array()
            )
        ),
        'cache' => array(
            0 => $engine->unit->getTraining($vid),
            1 => $engine->building->getQueue($vid),
            2 => $engine->building->getBuilding($vid),
            3 => $engine->unit->getStay($vid),
            4 => $engine->move->get($vid),
            5 => array(
                'name' => 'Collection:Troops:trapped:' . $vid,
                'data' => array(
                    'cache' => array(),
                    'operation' => 1,
                ),
            ),
            6 => array(
                'name' => 'Collection:Troops:elsewhere:' . $vid,
                'data' => array(
                    'cache' => array(),
                    'operation' => 1,
                ),
            ),
            7 => array(
                'name' => 'Collection:Village:own',
                'data' => array(
                    'cache' => $engine->village->getAll('own'),
                    'operation' => 1,
                ),
            ),
            8 => $engine->hero->get($_SESSION[$engine->server->prefix . 'uid']),
            9 => $engine->hero->getFace($_SESSION[$engine->server->prefix . 'uid'], $_SESSION[$engine->server->prefix . 'avatar']),
            10 => array(
                'name' => 'Collection:PlayerProgressTrigger:',
                'data' => array(
                    'cache' => array(),
                    'operation' => 1,
                ),
            ),
            11 => $engine->account->getAjax($_SESSION[$engine->server->prefix . 'uid']),
            12 => array(
                'name' => 'Setting:' . $_SESSION[$engine->server->prefix . 'uid'],
                'data' => $engine->setting->getAll()
            ),
            13 => $engine->quest->get(),
            14 => $engine->quest->giver(),
        ),
    ));
} elseif ($data['action'] == "selectVillageDirection") {
    $vid = $engine->world->bestPosition($data['params']['direction']);
    $vid = $vid[0];
    $_COOKIE['village'] = $vid;
    $engine->village->createVillage($_SESSION[$engine->server->prefix . 'uid'], $_SESSION[$engine->server->prefix . 'username'], $vid);
    try {
        $curUidSpawn = (int)$_SESSION[$engine->server->prefix . 'uid'];
        query("DELETE FROM `{$engine->server->prefix}robber` WHERE `owner`=? AND `wid`=536920065", [$curUidSpawn]);
        $vxy = $engine->world->id2xy($vid);
        $offsets = [[1,1],[2,1],[1,2],[-1,1],[-1,-1],[1,-1],[-2,1],[-1,2],[2,-1],[1,-2],[-2,-1],[-1,-2]];
        $spawnedRb = 0;
        foreach ($offsets as $off) {
            if ($spawnedRb >= 2) break;
            $candWid = $engine->world->xy2id($vxy[0] + $off[0], $vxy[1] + $off[1]);
            $wTile = query("SELECT `id`, `fieldtype`, `oasistype` FROM `{$engine->server->prefix}world` WHERE `id`=?", [$candWid])->fetch(PDO::FETCH_ASSOC);
            $hasVil = query("SELECT `wid` FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$candWid])->fetch(PDO::FETCH_ASSOC);
            $hasRb = query("SELECT `id` FROM `{$engine->server->prefix}robber` WHERE `wid`=?", [$candWid])->fetch(PDO::FETCH_ASSOC);
            if ($wTile && $wTile['fieldtype'] != '0' && $wTile['oasistype'] == '0' && !$hasVil && !$hasRb) {
                query(
                    "INSERT INTO `{$engine->server->prefix}robber` (`owner`, `kingdom`, `wood`, `clay`, `iron`, `crop`, `treasure`, `troop`, `expire`, `wid`) VALUES (?, '0', 200, 200, 200, 200, 2, ?, 0, ?)",
                    [$curUidSpawn, json_encode([1 => 2]), $candWid]
                );
                $spawnedRb++;
            }
        }
    } catch (Throwable $e) {}

    setcookie("village", $vid, 0, $engine->page->baseURI() . '/');

    echo json_encode(array(
        'cache' => $engine->cache->getAll(),
        'time' => round(microtime(true) * 1000),
        'serialNo' => $engine->session->serialNo(),
        'event' => [
            [
                'name' => 'clearCache',
                'data' => []
            ],
        ],
        'response' => [],
    ));
    exit();
} elseif ($data['action'] == "getAll") {
    $events = [];
    $curUid = isset($_SESSION[$engine->server->prefix . 'uid']) ? (int)$_SESSION[$engine->server->prefix . 'uid'] : 0;
    if ($curUid > 0) {
        $tutRow = query("SELECT `tutorial` FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$curUid])->fetch(PDO::FETCH_ASSOC);
        if ($tutRow && (int)$tutRow['tutorial'] >= 100) {
            $events[] = [
                'name' => 'ShowWelcomeScreen',
                'data' => [],
            ];
        }
    }
    echo json_encode(array(
        'cache' => $engine->cache->getAll(),
        'time' => round(microtime(true) * 1000),
        'serialNo' => $engine->session->serialNo(),
        'event' => $events,
        'response' => array(),
    ));
    exit();
} elseif ($data['action'] == "checkKingRegistrationRule") {
    echo json_encode(array(
        "response" => array(
            "kingRegistration" => true
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => array()
    ));
} elseif ($data['action'] == "getReferralDirection") {
    $sectorCounts = [1 => 0, 2 => 0, 3 => 0, 4 => 0];
    $villages = query("SELECT w.x, w.y FROM `{$engine->server->prefix}village` v JOIN `{$engine->server->prefix}world` w ON v.wid=w.id")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($villages as $vl) {
        $x = (int)$vl['x'];
        $y = (int)$vl['y'];
        if ($x < 0 && $y > 0) $sectorCounts[1]++;
        elseif ($x > 0 && $y > 0) $sectorCounts[2]++;
        elseif ($x > 0 && $y < 0) $sectorCounts[3]++;
        elseif ($x < 0 && $y < 0) $sectorCounts[4]++;
    }
    asort($sectorCounts);
    $recommended = (int)key($sectorCounts);

    echo json_encode(array(
        "response" => array(
            "direction" => $recommended > 0 ? $recommended : 1
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => array()
    ));
} elseif ($data['action'] == "getInvitationsList") {
    echo json_encode(array(
        "response" => array(
            "pendingBonusCount" => 0,
            "open" => array(),
            "accepted" => array()
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => array()
    ));
} elseif ($data['action'] == "getInvitationRefLink") {
    echo json_encode(array(
        "response" => array("refLink" => "http:\/\/kingdoms.travian.com\/com\/#action=register;referral=V2999452"),
        "serialNo" => $engine->session->serialNo(),
    ));
} elseif ($data['action'] == "sendTrackingEvent") {
    echo json_encode(array(
        "response" => array(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getSystemMessage") {
    $ann = query("SELECT * FROM `global_announcements` WHERE `active`=1 ORDER BY `id` DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($ann) {
        $msgTitle = $ann['title'];
        $msgText = $ann['content'];
    } else {
        $msgTitle = "Önemli Sistem Duyurusu";
        $msgText = "<h4>Travian Kingdoms Sunucusuna Hoş Geldiniz!</h4><p>Sunucumuz güncel ve aktif olarak çalışmaktadır.</p><ul><li>Tüm bina inşaatları ve hammadde alanları aktiftir.</li><li>Görev ödülleri toplanabilir.</li><li>Altın mağazasından anında altın alabilirsiniz.</li></ul>";
    }
    echo json_encode(array(
        "response" => array(
            "title" => $msgTitle,
            "text" => $msgText,
            "time" => time(),
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getPlayerInfo") {
    $playerLang = tk_resolve_lang($engine->server->prefix, defined('LANGUAGE') ? LANGUAGE : 'tr');
    if (!empty($_SESSION[$engine->server->prefix . 'uid'])) {
        $pSettings = $engine->setting->getAll();
        if (!empty($pSettings['lang'])) {
            $playerLang = $pSettings['lang'];
        }
    }
    echo json_encode(array(
        "response" => array(
            "language" => $playerLang,
            "populationRank" => $engine->ranking->getUserRank() - 1,
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getPrestigeConditions") {
    echo json_encode(array(
        "response" => $engine->account->getPrestige(),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getOpenChatWindows") {
    echo json_encode(array(
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getRobberVillagesAmount") {
    $prefix = $engine->server->prefix;
    $uid = $_SESSION[$prefix . 'uid'] ?? 0;
    $robberWids = query("SELECT `wid` FROM `{$prefix}village` WHERE `owner`=2")->fetchAll(PDO::FETCH_COLUMN);
    $robberCount = count($robberWids);
    $nearestWid = 0;
    if ($robberCount > 0) {
        $myWid = query("SELECT `wid` FROM `{$prefix}village` WHERE `owner`=? ORDER BY `capitel` DESC LIMIT 1", [$uid])->fetchColumn();
        if ($myWid) {
            $bestDist = PHP_INT_MAX;
            foreach ($robberWids as $rw) {
                $d = $engine->world->getDistance($myWid, $rw);
                if ($d < $bestDist) {
                    $bestDist = $d;
                    $nearestWid = (int)$rw;
                }
            }
        } else {
            $nearestWid = (int)$robberWids[0];
        }
    }
    echo json_encode(array(
        "response" => [
            "amount" => $robberCount,
            "cellId" => $nearestWid
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getActivityStreams") {
    echo json_encode(array(
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "deleteNotification") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $notifType = $data['params']['notificationType'] ?? '';
    $type = (string)($data['params']['type'] ?? '');
    $cache = [];
    if ($notifType === 'inGameHelp' && $uid > 0) {
        try {
            query("UPDATE `{$engine->server->prefix}in_game_help` SET `dismissed`=1 WHERE `uid`=? AND `helpType`=?", [$uid, $type]);
            $action = ['Collection', 'Notifications', 'inGameHelp'];
            include __DIR__ . '/cache/Notifications.php';
            if (isset($r)) $cache[] = $r;
        } catch (Throwable $e) {}
    } else {
        $engine->notification->deleteByType($uid, $type);
    }
    echo json_encode(array(
        "cache" => $cache,
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "deleteAllNotifications") {
    $engine->notification->delete($_SESSION[$engine->server->prefix . 'uid'], true);
    echo json_encode(array(
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "updatePlayerProfileContent") {
    echo json_encode(array(
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getCardgameResult") {
    $uid = $_SESSION[$engine->server->prefix . 'uid'];
    $gcRow = query("SELECT * FROM `{$engine->server->prefix}gamecard` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
    if ($gcRow && !empty($gcRow['card1'])) {
        $pendingCards = [
            1 => json_decode($gcRow['card1'], true),
            2 => json_decode($gcRow['card2'], true),
            3 => json_decode($gcRow['card3'], true),
            4 => json_decode($gcRow['card4'], true),
            5 => json_decode($gcRow['card5'], true),
        ];
        echo json_encode([
            "response" => [
                "type" => "cardgame4of5",
                "result" => $pendingCards,
            ],
            "cache" => [
                $engine->account->getCardgameRollsCache($uid),
                $engine->account->getVoucherCache($uid),
            ],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } else {
        echo json_encode([
            "response" => [
                "result" => null,
            ],
            "cache" => [
                $engine->account->getCardgameRollsCache($uid),
                $engine->account->getVoucherCache($uid),
            ],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    }
} elseif ($data['action'] == "selectCards") {
    $uid = $_SESSION[$engine->server->prefix . 'uid'];
    $gcRow = query("SELECT * FROM `{$engine->server->prefix}gamecard` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);

    if ($gcRow && !empty($gcRow['card1'])) {
        $selected = isset($data['params']['selectedCards']) && is_array($data['params']['selectedCards']) ? $data['params']['selectedCards'] : [];
        $awardedCount = 0;
        for ($i = 1; $i <= 5; $i++) {
            if ($awardedCount >= 4) {
                break;
            }
            $isChosen = !empty($selected[$i - 1]) || !empty($selected[$i]);
            if ($isChosen && !empty($gcRow["card{$i}"])) {
                $cData = json_decode($gcRow["card{$i}"], true);
                if ($cData && isset($cData['rewardTypeId'])) {
                    $engine->account->awardCardReward($uid, $cData['rewardTypeId'], $cData['rewardAmount'] ?? 1);
                    $awardedCount++;
                }
            }
        }
        // Clear pending cards
        query("UPDATE `{$engine->server->prefix}gamecard` SET `card1`=NULL, `card2`=NULL, `card3`=NULL, `card4`=NULL, `card5`=NULL WHERE `owner`=?", [$uid]);
    }

    echo json_encode([
        "response" => [
            "data" => true,
        ],
        "cache" => [
            $engine->account->getAjax($uid),
            $engine->account->getCardgameRollsCache($uid),
            $engine->account->getVoucherCache($uid),
            $engine->item->getAll($uid, true),
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "changeSettings") {
    $engine->setting->change($data['params']['newSettings']);
    echo json_encode([
        "cache" => [
            $engine->setting->getAll(true)
        ],
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "changeVacationState") {
    $uid = $_SESSION[$engine->server->prefix . 'uid'] ?? null;
    if ($uid) {
        $u = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        $currentState = (int)($u['vacationState'] ?? 0);
        $rulesBal = class_exists('GameRulesConfig') ? (GameRulesConfig::get($engine->server->prefix)['balancing'] ?? []) : [];
        $activationTime = max(60, (int)($rulesBal['vacation_activation_time'] ?? 172800));
        $minVacDays = max(1, (int)($rulesBal['vacation_min_days'] ?? 2));
        $maxVacDays = max($minVacDays, (int)($rulesBal['vacation_days'] ?? 15));
        $now = time();

        if ($currentState == 0) {
            $days = isset($data['params']['days']) ? (int)$data['params']['days'] : $minVacDays;
            $days = max($minVacDays, min($maxVacDays, $days));
            $vacationStart = $now + $activationTime;
            $vacationEnd = $vacationStart + ($days * 86400);
            query("UPDATE `{$engine->server->prefix}user` SET `vacationState`=1, `vacationStateStart`=?, `vacationStateEnd`=? WHERE `uid`=?", [$vacationStart, $vacationEnd, $uid]);
        } elseif ($currentState == 1) {
            query("UPDATE `{$engine->server->prefix}user` SET `vacationState`=0, `vacationStateStart`=0, `vacationStateEnd`=0 WHERE `uid`=?", [$uid]);
        } elseif ($currentState == 2) {
            $usedDays = max(1, (int)ceil(($now - (int)$u['vacationStateStart']) / 86400));
            $boostDuration = max(0, $now - (int)$u['vacationStateStart']);
            $boostEnd = $now + $boostDuration;
            query("UPDATE `{$engine->server->prefix}user` SET `vacationState`=3, `usedVacationDays`=`usedVacationDays`+?, `vacationStateStart`=?, `vacationStateEnd`=? WHERE `uid`=?", [$usedDays, $now, $boostEnd, $uid]);
        } elseif ($currentState == 3) {
            query("UPDATE `{$engine->server->prefix}user` SET `vacationState`=0, `vacationStateStart`=0, `vacationStateEnd`=0 WHERE `uid`=?", [$uid]);
        }
    }
    echo json_encode([
        "cache" => [
            $engine->account->getAjax($uid)
        ],
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "editProfile") {
    $engine->account->edit('desc', $data['params']['description']);
    echo json_encode([
        "cache" => [
            $engine->account->getProfile()
        ],
        "response" => ["data" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "addNote") {
    $uid = $_SESSION[$engine->server->prefix . 'uid'] ?? null;
    $x = isset($data['params']['x']) ? round((float)$data['params']['x'] + 3, 2) : 40.0;
    $y = isset($data['params']['y']) ? round((float)$data['params']['y'] + 3, 2) : 25.0;
    if ($x > 80) $x = 35.0;
    if ($y > 80) $y = 20.0;
    $width = 20.0;
    $height = 20.0;
    $newId = 0;

    if ($uid) {
        query("INSERT INTO `{$engine->server->prefix}notepad` (`owner`, `x`, `y`, `width`, `height`, `text`) VALUES (?, ?, ?, ?, ?, '');", [
            $uid, $x, $y, $width, $height
        ]);
        $newId = (int)$engine->sql->lastInsertId();
    }

    echo json_encode([
        "response" => ["id" => $newId],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => [
            [
                "name" => "Notepad:{$newId}",
                "data" => [
                    "id" => $newId,
                    "positionX" => $x,
                    "positionY" => $y,
                    "sizeX" => $width,
                    "sizeY" => $height,
                    "text" => "",
                ],
            ],
            [
                "name" => "Collection:Notepad:",
                "data" => [
                    "operation" => 2,
                    "cache" => [
                        [
                            "name" => "Notepad:{$newId}",
                            "data" => [
                                "id" => $newId,
                                "positionX" => $x,
                                "positionY" => $y,
                                "sizeX" => $width,
                                "sizeY" => $height,
                                "text" => "",
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);
} elseif ($data['action'] == "changeNote") {
    $uid = $_SESSION[$engine->server->prefix . 'uid'] ?? null;
    $newSettings = $data['params']['newSettings'] ?? [];
    $noteId = (int)($newSettings['id'] ?? 0);
    $x = round((float)($newSettings['positionX'] ?? 50), 2);
    $y = round((float)($newSettings['positionY'] ?? 50), 2);
    $width = round((float)($newSettings['sizeX'] ?? 20), 2);
    $height = round((float)($newSettings['sizeY'] ?? 20), 2);
    $text = (string)($newSettings['text'] ?? '');

    if ($noteId && $uid) {
        query("UPDATE `{$engine->server->prefix}notepad` SET `x` = ?, `y` = ?, `width` = ?, `height` = ?, `text` = ? WHERE `id` = ? AND `owner` = ?;", [
            $x, $y, $width, $height, $text, $noteId, $uid
        ]);
    }

    echo json_encode([
        "response" => ["data" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => [
            [
                "name" => "Notepad:{$noteId}",
                "data" => [
                    "id" => $noteId,
                    "positionX" => $x,
                    "positionY" => $y,
                    "sizeX" => $width,
                    "sizeY" => $height,
                    "text" => $text,
                ],
            ],
        ],
    ]);
} elseif ($data['action'] == "removeNote") {
    $uid = $_SESSION[$engine->server->prefix . 'uid'] ?? null;
    $noteId = (int)($data['params']['id'] ?? 0);

    if ($noteId && $uid) {
        query("DELETE FROM `{$engine->server->prefix}notepad` WHERE `id` = ? AND `owner` = ?;", [$noteId, $uid]);
    }

    echo json_encode([
        "response" => ["data" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => [
            [
                "name" => "Collection:Notepad:",
                "data" => [
                    "operation" => 3,
                    "cache" => [
                        [
                            "name" => "Notepad:{$noteId}",
                        ],
                    ],
                ],
            ],
        ],
    ]);
} elseif ($data['action'] == "reportConversation") {
    echo json_encode([
        "response" => ["data" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => [],
    ]);
} elseif ($data['action'] == "reportConversationFinalize" || $data['action'] == "reportPlayer") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $roomId = trim((string)($data['params']['roomId'] ?? ''));
    $comment = trim((string)($data['params']['comment'] ?? ''));
    $reasonRaw = $data['params']['reason'] ?? ($data['action'] === 'reportPlayer' ? 'player' : 'conversation');
    $reasonMap = [
        '0' => 'Spam / Reklam',
        '1' => 'Hakaret / Uygunsuz Dil',
        '2' => 'Hile / Kural İhlali',
        '3' => 'Diğer',
        'conversation' => 'Görüşme Bildirimi',
        'player' => 'Oyuncu Bildirimi',
    ];
    $reason = $reasonMap[(string)$reasonRaw] ?? (string)$reasonRaw;

    if ($uid > 0 && $roomId !== '') {
        $reporterRow = query("SELECT `username` FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        $reporterName = $reporterRow ? $reporterRow['username'] : ('Oyuncu #' . $uid);

        $reportedUid = (int)($data['params']['playerId'] ?? 0);
        if ($reportedUid <= 0 && strpos($roomId, '1.') === 0) {
            $parts = explode('.', $roomId);
            if (count($parts) >= 3) {
                $p1 = (int)$parts[1];
                $p2 = (int)$parts[2];
                $reportedUid = ($p1 === $uid) ? $p2 : $p1;
            }
        }

        // Capture last 40 messages from chat_line for this room
        $lines = query(
            "SELECT l.`id`, l.`from`, l.`text`, l.`time`, u.`username`
             FROM `{$engine->server->prefix}chat_line` l
             LEFT JOIN `{$engine->server->prefix}user` u ON u.`uid` = l.`from`
             WHERE l.`room`=?
             ORDER BY l.`id` DESC LIMIT 40",
            [$roomId]
        )->fetchAll(PDO::FETCH_ASSOC);
        $lines = array_reverse($lines);
        $transcript = [];
        foreach ($lines as $ln) {
            if ($reportedUid <= 0 && (int)$ln['from'] !== $uid && (int)$ln['from'] > 0) {
                $reportedUid = (int)$ln['from'];
            }
            $transcript[] = [
                'uid' => (int)$ln['from'],
                'name' => $ln['username'] ?: ('Oyuncu #' . $ln['from']),
                'text' => $ln['text'],
                'time' => (int)$ln['time'],
            ];
        }

        $reportedName = '';
        if ($reportedUid > 0) {
            $repRow = query("SELECT `username` FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$reportedUid])->fetch(PDO::FETCH_ASSOC);
            $reportedName = $repRow ? $repRow['username'] : ('Oyuncu #' . $reportedUid);
        }

        $sidVal = (int)($engine->server->sid ?? 1);
        query(
            "INSERT INTO `global_chat_reports` (`sid`, `room_id`, `reporter_uid`, `reporter_name`, `reported_uid`, `reported_name`, `reason`, `comment`, `transcript`, `status`, `admin_note`, `created_at`, `resolved_at`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'open', '', ?, 0)",
            [$sidVal, $roomId, $uid, $reporterName, $reportedUid, $reportedName, $reason, $comment, json_encode($transcript, JSON_UNESCAPED_UNICODE), time()]
        );
    }

    echo json_encode([
        "response" => ["data" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => [],
    ]);
} elseif ($data['action'] == "getMidnight") {
    echo json_encode([
        "response" => [
            "data" => (string)strtotime('tomorrow 00:00:00'),
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => [],
    ]);
} elseif ($data['action'] == "inviteToKingdom") {
    $fromUid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $vid = (int)($data['params']['villageId'] ?? 0);
    $res = $engine->kingdom->invitePlayer($fromUid, $vid);
    echo json_encode([
        "response" => $res,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => !empty($res['kingdomId']) ? [[
            "name" => "Collection:GroupInvitation:kingdom:" . $res['kingdomId'],
            "data" => ["operation" => 1, "cache" => $engine->kingdom->getInvitations('kingdom', $res['kingdomId'])],
        ]] : [],
    ]);
} elseif ($data['action'] == "markAsRead" || $data['action'] == "setChatRead") {
    echo json_encode([
        "response" => ["data" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => [],
    ]);
} elseif ($data['action'] == "requestExternalLogin") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $publicSiteKey = trim((string)($data['params']['publicSiteKey'] ?? ''));
    if ($uid <= 0 || $publicSiteKey === '') {
        echo json_encode([
            "errors" => ["error" => ["message" => "Invalid publicSiteKey", "number" => 1]],
            "response" => [],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } else {
        $loginKey = substr(hash('sha256', $uid . ':' . $publicSiteKey . ':' . $engine->server->prefix . ':ext'), 0, 24);
        echo json_encode([
            "response" => ["loginKey" => $loginKey],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
            "cache" => [],
        ]);
    }
} elseif ($data['action'] == "requestVerification" || $data['action'] == "verifyAction") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    if ($uid > 0) {
        try {
            $col = query("SHOW COLUMNS FROM `{$engine->server->prefix}user` LIKE 'deletionTime'")->fetch();
            if (!$col) {
                query("ALTER TABLE `{$engine->server->prefix}user` ADD COLUMN `deletionTime` INT NOT NULL DEFAULT 0");
            }
            $deletionTime = time() + 72 * 3600;
            query("UPDATE `{$engine->server->prefix}user` SET `deletionTime`=? WHERE `uid`=?", [$deletionTime, $uid]);
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "response" => ["status" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => $uid > 0 ? [$engine->account->getAjax($uid)] : [],
    ]);
} elseif ($data['action'] == "abortDeletion") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    if ($uid > 0) {
        try {
            query("UPDATE `{$engine->server->prefix}user` SET `deletionTime`=0 WHERE `uid`=?", [$uid]);
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "response" => ["status" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "cache" => $uid > 0 ? [$engine->account->getAjax($uid)] : [],
    ]);
} elseif ($data['action'] == "unlockBuildingList") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cost = 50;
    if ($uid <= 0) {
        echo json_encode([
            "errors" => ["error" => ["message" => "Not logged in", "number" => 1]],
            "response" => ["unlocked" => false],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } else {
        try {
            $col = query("SHOW COLUMNS FROM `{$engine->server->prefix}user` LIKE 'buildingListUnlocked'")->fetch();
            if (!$col) {
                query("ALTER TABLE `{$engine->server->prefix}user` ADD COLUMN `buildingListUnlocked` TINYINT(1) NOT NULL DEFAULT 0");
            }
            $u = query("SELECT `gold`, `buildingListUnlocked` FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
            if ($u && !empty($u['buildingListUnlocked'])) {
                echo json_encode([
                    "response" => ["unlocked" => true],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                    "cache" => [$engine->account->getAjax($uid)],
                ]);
            } elseif ($u && (int)$u['gold'] >= $cost) {
                query("UPDATE `{$engine->server->prefix}user` SET `gold` = `gold` - ?, `buildingListUnlocked` = 1 WHERE `uid` = ?", [$cost, $uid]);
                echo json_encode([
                    "response" => ["unlocked" => true],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                    "cache" => [$engine->account->getAjax($uid)],
                ]);
            } else {
                echo json_encode([
                    "errors" => ["error" => ["message" => tk_t('Custom.NotEnoughGoldFeature50', 'Not enough Gold! 50 Gold is required for this feature.'), "number" => 2]],
                    "response" => ["unlocked" => false, "notEnoughGold" => true],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                ]);
            }
        } catch (Throwable $e) {
            echo json_encode([
                "errors" => ["error" => ["message" => $e->getMessage(), "number" => 3]],
                "response" => ["unlocked" => false],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
        }
    }
} elseif ($data['action'] == "deleteMultipleNotifications") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $ids = $data['params']['ids'] ?? [];
    if ($uid > 0 && is_array($ids) && !empty($ids)) {
        try {
            $intIds = array_map('intval', $ids);
            $ph = implode(',', array_fill(0, count($intIds), '?'));
            query("DELETE FROM `{$engine->server->prefix}notification` WHERE `uid`=? AND `id` IN ($ph)", array_merge([$uid], $intIds));
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getAchievementNotifications") {
    $prefix = $engine->server->prefix;
    $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
    $achievements = [];
    if ($uid > 0) {
        try {
            $totPop = (int)$engine->village->getAllPop($uid);
            $vCnt = count($engine->village->getAll($uid, false));
            if ($totPop >= 100) $achievements[] = ['id' => 1, 'type' => 1, 'level' => ($totPop >= 500 ? 2 : 1), 'playerId' => $uid];
            if ($vCnt >= 2) $achievements[] = ['id' => 2, 'type' => 2, 'level' => min(5, $vCnt - 1), 'playerId' => $uid];
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "response" => ["achievements" => $achievements],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getChallengeState") {
    $prefix = $engine->server->prefix;
    $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
    $totPop = $uid > 0 ? (int)$engine->village->getAllPop($uid) : 0;
    $uStats = $uid > 0 ? query("SELECT `attp`, `defp` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC) : null;
    $attp = $uStats ? (int)$uStats['attp'] : 0;
    $defp = $uStats ? (int)$uStats['defp'] : 0;
    $fwSent = $uid > 0 ? $engine->account->getPlayerMetaInt($uid, 'fireworks_sent', 0) : 0;
    $heroLvl = 0;
    if ($uid > 0) {
        try {
            $heroLvl = (int)query("SELECT `level` FROM `{$prefix}hero` WHERE `owner`=? LIMIT 1", [$uid])->fetchColumn();
        } catch (Throwable $e) {}
    }

    $claimed = [];
    if ($uid > 0) {
        try {
            $cRows = query("SELECT `meta_key`, `created_at` FROM `{$prefix}player_meta` WHERE `uid`=? AND `meta_key` LIKE 'challenge_claim_%'", [$uid])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cRows as $cr) {
                $claimed[$cr['meta_key']] = (int)$cr['created_at'];
            }
        } catch (Throwable $e) {}
    }
    $nowTs = time();
    $mkLevels = function($id, $name, $currentValue, $defs) use ($claimed, $nowTs) {
        $out = [];
        foreach ($defs as $d) {
            $k1 = 'challenge_claim_' . $name . '_' . $d['level'];
            $k2 = 'challenge_claim_' . $id . '_' . $d['level'];
            $ts = $claimed[$k1] ?? ($claimed[$k2] ?? false);
            $d['collected'] = $ts ?: false;
            $d['achieved'] = ($currentValue >= $d['value']) ? ($ts ?: $nowTs) : false;
            $out[] = $d;
        }
        return $out;
    };

    $rulesCfgCh = class_exists('GameRulesConfig') ? GameRulesConfig::get($prefix) : [];
    $chSpec = $rulesCfgCh['special_world'] ?? (($rulesCfgCh['season'] ?? '') === 'halloween' ? 'halloween' : 'none');

    $challenges = [
        [
            'id' => 1,
            'name' => 'population',
            'type' => 'population',
            'currentValue' => $totPop,
            'levels' => $mkLevels(1, 'population', $totPop, [
                ['level' => 1, 'value' => 100, 'displayPosition' => 25],
                ['level' => 2, 'value' => 500, 'displayPosition' => 60],
                ['level' => 3, 'value' => 1500, 'displayPosition' => 100],
            ]),
        ],
        [
            'id' => 2,
            'name' => 'offPoints',
            'type' => 'offPoints',
            'currentValue' => $attp,
            'levels' => $mkLevels(2, 'offPoints', $attp, [
                ['level' => 1, 'value' => 100, 'displayPosition' => 30],
                ['level' => 2, 'value' => 1000, 'displayPosition' => 100],
            ]),
        ],
        [
            'id' => 3,
            'name' => 'defPoints',
            'type' => 'defPoints',
            'currentValue' => $defp,
            'levels' => $mkLevels(3, 'defPoints', $defp, [
                ['level' => 1, 'value' => 100, 'displayPosition' => 30],
                ['level' => 2, 'value' => 1000, 'displayPosition' => 100],
            ]),
        ],
    ];
    if ($chSpec === 'birthday') {
        $challenges[] = [
            'id' => 4,
            'name' => 'fireworks',
            'type' => 'fireworks',
            'currentValue' => $fwSent,
            'levels' => $mkLevels(4, 'fireworks', $fwSent, [
                ['level' => 1, 'value' => 5, 'displayPosition' => 33],
                ['level' => 2, 'value' => 25, 'displayPosition' => 66],
                ['level' => 3, 'value' => 100, 'displayPosition' => 100],
            ]),
        ];
    } else {
        $challenges[] = [
            'id' => 4,
            'name' => 'heroLevels',
            'type' => 'heroLevels',
            'currentValue' => $heroLvl,
            'levels' => $mkLevels(4, 'heroLevels', $heroLvl, [
                ['level' => 1, 'value' => 3, 'displayPosition' => 25],
                ['level' => 2, 'value' => 10, 'displayPosition' => 60],
                ['level' => 3, 'value' => 25, 'displayPosition' => 100],
            ]),
        ];
    }
    echo json_encode([
        "response" => ["challenges" => $challenges, "active" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "collectChallengeReward" || $data['action'] == "getUncollectedChallengeReward") {
    $prefix = $engine->server->prefix;
    $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
    $rewards = [];
    $extraCache = [];
    if ($data['action'] == "collectChallengeReward" && $uid > 0) {
        $chName = trim((string)($data['params']['challengeName'] ?? ''));
        $chId = (int)($data['params']['challengeId'] ?? 0);
        if ($chName === '' && $chId > 0) {
            $idMap = [1 => 'population', 2 => 'offPoints', 3 => 'defPoints', 4 => 'heroLevels'];
            $chName = $idMap[$chId] ?? (string)$chId;
        }
        $lvl = max(1, min(5, (int)($data['params']['level'] ?? 1)));
        $cacheKey = 'challenge_claim_' . $chName . '_' . $lvl;
        try {
            query("CREATE TABLE IF NOT EXISTS `{$prefix}player_meta` (`id` INT AUTO_INCREMENT PRIMARY KEY, `uid` INT NOT NULL, `meta_key` VARCHAR(100) NOT NULL, `meta_val` VARCHAR(255) NOT NULL DEFAULT '', `created_at` INT NOT NULL DEFAULT 0, KEY `idx_uid_key` (`uid`, `meta_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $already = query("SELECT `id` FROM `{$prefix}player_meta` WHERE `uid`=? AND `meta_key`=? LIMIT 1", [$uid, $cacheKey])->fetchColumn();
            if (!$already && $chName !== '') {
                $silverReward = 150 * $lvl;
                query("UPDATE `{$prefix}user` SET `silver`=`silver`+? WHERE `uid`=?", [$silverReward, $uid]);
                query("INSERT INTO `{$prefix}player_meta` (`uid`, `meta_key`, `meta_val`, `created_at`) VALUES (?, ?, '1', ?)", [$uid, $cacheKey, time()]);
                $rewards[] = ['type' => 'silver', 'amount' => $silverReward];

                $rulesCfgCh = class_exists('GameRulesConfig') ? GameRulesConfig::get($prefix) : [];
                $chSpec = $rulesCfgCh['special_world'] ?? (($rulesCfgCh['season'] ?? '') === 'halloween' ? 'halloween' : 'none');
                if ($chSpec === 'halloween') {
                    $engine->item->add($uid, 162, 50 * $lvl); // Candy
                    $extraCache[] = $engine->item->getAll('own', true);
                } elseif ($chSpec === 'birthday') {
                    $engine->item->add($uid, 155, $lvl); // Fireworks
                    $extraCache[] = $engine->item->getAll('own', true);
                }
            }
        } catch (Throwable $e) {}
    }
    $caches = ($data['action'] == "collectChallengeReward" && $uid > 0) ? array_merge([$engine->account->getAjax($uid)], $extraCache) : [];
    echo json_encode([
        "cache" => $caches,
        "response" => ["rewards" => $rewards],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getDailyLootLimit") {
    $prefix = $engine->server->prefix;
    $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
    $speed = max(1, (int)($engine->server->speed_world ?? 1));
    $uRow = $uid > 0 ? query("SELECT `attp`, `spawn` FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC) : null;
    $weeks = ($uRow && (int)$uRow['spawn'] > 0) ? max(1, (int)floor((time() - (int)$uRow['spawn']) / 604800) + 1) : 1;
    $attp = $uRow ? (int)$uRow['attp'] : 0;
    $maxLoot = (7500 * $weeks + $attp) * $speed;
    echo json_encode([
        "response" => ["current" => 0, "max" => $maxLoot, "limit" => $maxLoot, "unlimited" => false],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getPlayerInfluence") {
    $prefix = $engine->server->prefix;
    $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
    $pid = (int)($data['params']['playerId'] ?? $uid);
    $reqVid = (int)($data['params']['villageId'] ?? ($_COOKIE['village'] ?? 0));
    $resultMap = [];
    try {
        if ($pid > 0) {
            $uRow = query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$pid])->fetch(PDO::FETCH_ASSOC);
            $kid = $uRow ? (int)$uRow['kingdom'] : 0;
            $vRows = query("SELECT `wid`, `pop`, `owner` FROM `{$prefix}village` WHERE `owner`=?", [$pid])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($vRows as $vr) {
                $vwid = (int)$vr['wid'];
                $trLvl = max((int)$engine->building->getTypeLevel($vwid, 27), (int)$engine->building->getTypeLevel($vwid, 45));
                $infScore = (int)$vr['pop'] + ($trLvl * 50);
                $resultMap[(string)$vwid] = [
                    'playerId' => $pid,
                    'villageId' => $vwid,
                    'influence' => $infScore,
                    'dominating' => ($kid > 0 || $trLvl > 0),
                    'connected' => ($kid > 0),
                ];
            }
        }
        if ($reqVid > 0 && !isset($resultMap[(string)$reqVid])) {
            $rv = query("SELECT `wid`, `owner`, `pop` FROM `{$prefix}village` WHERE `wid`=? LIMIT 1", [$reqVid])->fetch(PDO::FETCH_ASSOC);
            $rOwn = $rv ? query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$rv['owner']])->fetch(PDO::FETCH_ASSOC) : null;
            $rKid = $rOwn ? (int)$rOwn['kingdom'] : 0;
            $resultMap[(string)$reqVid] = [
                'playerId' => $rv ? (int)$rv['owner'] : $pid,
                'villageId' => $reqVid,
                'influence' => $rv ? (int)$rv['pop'] : 0,
                'dominating' => ($rKid > 0),
                'connected' => ($rKid > 0),
            ];
        }
    } catch (Throwable $e) {}
    $resultMap['playerId'] = $pid;
    $resultMap['influence'] = $reqVid > 0 && isset($resultMap[(string)$reqVid]['influence']) ? (int)$resultMap[(string)$reqVid]['influence'] : 0;
    echo json_encode([
        "response" => $resultMap,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "offerPeaceTreaty") {
    $prefix = $engine->server->prefix;
    $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
    $targetPid = (int)($data['params']['playerId'] ?? 0);
    $cache = [];
    $ok = false;
    if ($uid > 0 && $targetPid > 0 && $targetPid !== $uid) {
        $myU = query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
        $tgU = query("SELECT `kingdom` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$targetPid])->fetch(PDO::FETCH_ASSOC);
        $myKid = $myU ? (int)$myU['kingdom'] : 0;
        $tgKid = $tgU ? (int)$tgU['kingdom'] : 0;
        if ($myKid > 0 && $tgKid > 0 && $myKid !== $tgKid) {
            try {
                query("CREATE TABLE IF NOT EXISTS `{$prefix}kingdom_treaty` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `kingdom1` INT NOT NULL,
                    `kingdom2` INT NOT NULL,
                    `type` INT NOT NULL DEFAULT 1,
                    `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
                    `senderKingdom` INT NOT NULL DEFAULT 0,
                    `createdAt` INT NOT NULL DEFAULT 0
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                $exists = query("SELECT `id` FROM `{$prefix}kingdom_treaty` WHERE (`kingdom1`=? AND `kingdom2`=?) OR (`kingdom1`=? AND `kingdom2`=?) LIMIT 1", [$myKid, $tgKid, $tgKid, $myKid])->fetchColumn();
                if (!$exists) {
                    query("INSERT INTO `{$prefix}kingdom_treaty` (`kingdom1`, `kingdom2`, `type`, `status`, `senderKingdom`, `createdAt`) VALUES (?, ?, 3, 'pending', ?, ?)", [$myKid, $tgKid, $myKid, time()]);
                    $cache[] = $engine->kingdom->get($myKid, true);
                    $ok = true;
                }
            } catch (Throwable $e) {}
        }
    }
    echo json_encode([
        "cache" => $cache,
        "response" => ["success" => $ok],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "resetActivityStream") {
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "changeTimeType") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $tt = (int)($data['params']['timeType'] ?? 0);
    if ($uid > 0) {
        $engine->setting->change(['timeType' => $tt]);
    }
    echo json_encode([
        "cache" => $uid > 0 ? [$engine->setting->getAll(true)] : [],
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "setOpenChatWindows") {
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "triggerInGameHelpNotice") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $helpType = trim((string)($data['params']['helpType'] ?? ''));
    $cache = [];
    if ($uid > 0 && $helpType !== '') {
        try {
            query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}in_game_help` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `uid` INT NOT NULL,
                `helpType` VARCHAR(120) NOT NULL,
                `dismissed` TINYINT(1) NOT NULL DEFAULT 0,
                `createdAt` INT NOT NULL DEFAULT 0,
                UNIQUE KEY `uniq_uid_help` (`uid`, `helpType`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $exists = query("SELECT `id` FROM `{$engine->server->prefix}in_game_help` WHERE `uid`=? AND `helpType`=? LIMIT 1", [$uid, $helpType])->fetchColumn();
            if (!$exists) {
                query("INSERT INTO `{$engine->server->prefix}in_game_help` (`uid`, `helpType`, `dismissed`, `createdAt`) VALUES (?, ?, 0, ?)", [$uid, $helpType, time()]);
            }
            $action = ['Collection', 'Notifications', 'inGameHelp'];
            include __DIR__ . '/cache/Notifications.php';
            if (isset($r)) $cache[] = $r;
            $cache[] = [
                'name' => 'PlayerProgressTrigger:' . $uid . '_6_' . $helpType,
                'data' => ['triggered' => true],
            ];
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "cache" => $cache,
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "logError" || $data['action'] == "sanityCheck" || $data['action'] == "sendAppRatingDialogFeedback") {
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
}