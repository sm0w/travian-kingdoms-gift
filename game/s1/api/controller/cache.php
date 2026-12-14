<?php

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if ($data['action'] == "get") {
    $return = array();
    for ($i = 0; $i < count($data['params']['names']); $i++) {
        $action = explode(":", $data['params']['names'][$i]);
        switch ($action[0]) {
            case "Collection": {
                    $cacheFile = dirname(__FILE__) . '/cache/' . basename($action[1]) . ".php";
                    if (is_file($cacheFile)) {
                        include $cacheFile;
                    }
                    if (!isset($r)) {
                        array_push($return, [
                            "name" => $data['params']['names'][$i],
                            "data" => [
                                "operation" => 1,
                                "cache" => []
                            ]
                        ]);
                    } else {
                        array_push($return, $r);
                        unset($r);
                    }
                    break;
                }
            case "Player": {
                    $r = $engine->account->getAjax($action[1]);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "PlayerProfile": {
                    $r = $engine->account->getProfile($action[1]);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Privileges": {
                    $r = $engine->account->getPrivilegesCache((int)($action[1] ?? 0));
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Session": {
                    $r = array(
                        'name' => 'Session:' . session_id(),
                        'data' => array(
                            'sessionId' => session_id(),
                            'playerId' => isset($_SESSION[$engine->server->prefix . 'uid']) ? (int)$_SESSION[$engine->server->prefix . 'uid'] : 0,
                            'avatarIdentifier' => $_SESSION[$engine->server->prefix . 'avatar'],
                            'userAccountIdentifier' => $_SESSION[$engine->server->prefix . 'uid'],
                            'type' => 0,
                            'rights' => NULL,
                        ),
                    );
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Merchants": {
                    $r = array(
                        'name' => 'Merchants:' . $action[1],
                        'data' => $engine->market->get($action[1]),
                    );
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "BuildingQueue": {
                    $r = $engine->building->getQueue($action[1]);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "UnitQueue": {
                    $r = $engine->unit->getTraining($action[1]);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "UnitResearchQueue": {
                    $r = $engine->tech->getResearchQueue($action[1]);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Kingdom": {
                    $r = $engine->kingdom->get($action[1], true);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "KingdomStats": {
                    $r = $engine->kingdom->getStats($action[1], true);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "KingdomTreasures": {
                    $r = $engine->kingdom->getTreasures($action[1]);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Hero": {
                    $r = $engine->hero->get($action[1]);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "HeroItem": {
                    $r = $engine->item->get($action[1], true);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "FarmList": {
                    include_once __DIR__ . '/../../engine/farmlist_helper.php';
                    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
                    $col = FarmListHelper::getListCollectionCache($engine->server->prefix, $uid);
                    foreach (($col['data']['cache'] ?? []) as $flItem) {
                        if ($flItem['name'] === ('FarmList:' . ($action[1] ?? ''))) {
                            array_push($return, $flItem);
                            break;
                        }
                    }
                    break;
                }
            case "FarmListEntry": {
                    include_once __DIR__ . '/../../engine/farmlist_helper.php';
                    FarmListHelper::ensureTables($engine->server->prefix);
                    $eid = (int)($action[1] ?? 0);
                    $eRow = query("SELECT * FROM `{$engine->server->prefix}farmlist_entry` WHERE `id`=? LIMIT 1", [$eid])->fetch(PDO::FETCH_ASSOC);
                    if ($eRow) {
                        array_push($return, FarmListHelper::formatEntry($engine->server->prefix, $eRow, (int)($_COOKIE['village'] ?? 0)));
                    }
                    break;
                }
            case "HeroFace": {
                    $r = $engine->hero->getFace($action[1]);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Village": {
                    $r = $engine->village->get($action[1]);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Research": {
                    $r = $engine->tech->getResearch($action[1]);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Settings": {
                    $r = array(
                        "name" => "Settings:" . $action[1],
                        "data" => $engine->setting->getAll($action[1])
                    );
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Notifications": {
                    $isTimed = (isset($action[1]) && $action[1] === 'timed');
                    $r = array(
                        "name" => "Collection:Notifications:" . ($isTimed ? "timed" : ""),
                        "data" => array(
                            "operation" => 1,
                            "cache" => $engine->notification->getAll($_SESSION[$engine->server->prefix . 'uid'], $isTimed),
                        )
                    );
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "CelebrationQueue": {
                    $r = array(
                        "name" => "CelebrationQueue:" . $action[1],
                        "data" => [
                            "queues" => [
                                24 => $engine->celebrate->getQueue($action[1]),
                                33 => [],
                            ],
                            "lastFinished" => [
                                24 => time(),
                                33 => time(),
                            ]
                        ],
                    );
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "MapDetails": {
                    $r = array(
                        "name" => "MapDetails:" . $action[1],
                        "data" => $engine->world->getMapDetail($action[1])
                    );
                    /* if ($action[1] == "536887296") {
                      $r['data'] = array(
                      "hasNPC" => 0,
                      "hasVillage" => "1",
                      "isHabitable" => 0,
                      "isOasis" => false,
                      "isWonder" => true,
                      "oasisType" => "0",
                      "landscape" => "9103",
                      "resType" => "11115",
                      "kingdomId" => "172",
                      "kingdomTag" => "☠",
                      "playerId" => "178",
                      "playerName" => "GOD",
                      "population" => "341",
                      "tribe" => "3",
                      "wwValues" => array(
                      "bonus" => 1,
                      "level" => 16,
                      "rank" => 1,
                      ),
                      );
                      } */
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Notepad": {
                    $uid = $_SESSION[$engine->server->prefix . 'uid'] ?? null;
                    $row = query("SELECT * FROM `{$engine->server->prefix}notepad` WHERE `id` = ? AND `owner` = ?;", [$action[1], $uid])->fetch(PDO::FETCH_ASSOC);
                    if ($row) {
                        $r = array(
                            "name" => "Notepad:" . $row['id'],
                            "data" => array(
                                "id" => (int)$row['id'],
                                "positionX" => (float)$row['x'],
                                "positionY" => (float)$row['y'],
                                "sizeX" => (float)$row['width'],
                                "sizeY" => (float)$row['height'],
                                "text" => (string)$row['text'],
                            )
                        );
                        array_push($return, $r);
                        unset($r);
                    }
                    break;
                }
            case "PlayerProgressTrigger" : {
                    $r = array(
                        "name" => "PlayerProgressTrigger:" . $action[1],
                        "data" => array(
                            "id" => $action[1],
                            "type" => 1,
                            "playerId" => $_SESSION[$engine->server->prefix . 'uid'],
                            "data" => array(),
                            "subType" => "",
                            "triggered" => false,
                            "lastUse" => "0",
                        )
                    );
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Gameworld": {
                    $isEnded = !empty($engine->server->ended);
                    $isMaint = !empty($engine->server->maintenance);
                    $isWw = !empty($engine->server->ww_spawned);
                    $r = array(
                        'name' => 'Gameworld:',
                        'data' => array(
                            'status' => $isEnded ? 2 : ($isMaint ? 1 : 0),
                            'data' => $isEnded ? array('endTime' => (int)(!empty($engine->server->end_time) ? $engine->server->end_time : time())) : array(),
                            'messageTitle' => $isEnded ? 'Oyun Dünyası Sona Erdi' : 'Maintenance work',
                            'messageText' => $isEnded ? 'Dünya Harikası tamamlandı veya oyun dünyası sonlandırıldı.' : "Dear players,\n\nwe're currently updating this game world to a new version.",
                            'startTime' => (string)(!empty($engine->server->start) ? $engine->server->start : time()),
                            'worldWonderActivated' => $isWw ? 1 : 0,
                            'maintenance' => $isMaint,
                        )
                    );
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "Voucher": {
                    $pid = intval($action[1]);
                    $r = $engine->account->getVoucherCache($pid);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "CardgameRolls": {
                    $pid = intval($action[1]);
                    $r = $engine->account->getCardgameRollsCache($pid);
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            case "StatsWeeklyTop": {
                    $r = [
                        "name" => "StatsWeeklyTop:{$action[1]}:{$action[2]}",
                        "data" => $engine->ranking->getWeeklyTop($action[1], $action[2]),
                    ];
                    array_push($return, $r);
                    unset($r);
                    break;
                }
            default: {
                    break;
                }
        }
    }
    $needsSerialIncrement = false;
    foreach ($return as $retItem) {
        if (isset($retItem['name']) && strpos($retItem['name'], 'Collection:') === 0) {
            if (!empty($retItem['data']['cache']) || (strpos($retItem['name'], 'Collection:FieldMarkerGlobal:') !== 0 && strpos($retItem['name'], 'Collection:FieldMarkerPersonal:') !== 0)) {
                $needsSerialIncrement = true;
                break;
            }
        }
    }
    $outSerial = $needsSerialIncrement
        ? $engine->session->serialNo()
        : (isset($engine->session->data->serial) ? (int)$engine->session->data->serial : (int)($_SESSION[$engine->server->prefix . 'serial'] ?? 1));

    echo json_encode(
            array(
                "serialNo" => $outSerial,
                "response" => array(),
                "cache" => $return,
                "time" => round(microtime(true) * 1000)
            )
    );
}