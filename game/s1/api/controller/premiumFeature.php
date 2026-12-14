<?php

if ($data['action'] == "bookFeature") {
    if ($data['params']['featureName'] == "buildingMasterSlot") {
        $uid = (int)$_SESSION[$engine->server->prefix . 'uid'];
        $uRow = query("SELECT `gold`, `master` FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        $curMaster = (int)($uRow['master'] ?? 0);
        $curGold = (int)($uRow['gold'] ?? 0);
        if ($curMaster >= 3) {
            echo json_encode([
                "errors" => [["message" => "AlreadyBooked"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }
        $slotPrice = ($curMaster == 0) ? 50 : (($curMaster == 1) ? 75 : 100);
        if ($curGold < $slotPrice) {
            echo json_encode([
                "errors" => [["message" => "NotEnoughGold"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }
        $engine->account->edit("gold", $curGold - $slotPrice, $uid);
        $engine->account->edit("master", $curMaster + 1, $uid);

        echo json_encode([
            "cache" => [
                $engine->building->getQueue($_COOKIE['village']),
                $engine->account->getAjax($uid),
            ],
            "response" => [],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } elseif ($data['params']['featureName'] == "finishNow") {
        $uid = (int)$_SESSION[$engine->server->prefix . 'uid'];
        $uRow = query("SELECT `gold` FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        $curGold = (int)($uRow['gold'] ?? 0);
        $wid = (int)($data['params']['params']['villageId'] ?? ($_COOKIE['village'] ?? 0));
        $vCheck = query("SELECT `owner` FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
        if (!$vCheck || (int)$vCheck['owner'] !== $uid) {
            echo json_encode([
                "errors" => [["message" => "InvalidVillage"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }
        $rawPrice = isset($data['params']['params']['price']) ? (int)$data['params']['params']['price'] : 2;
        $price = max(0, min(5, $rawPrice));
        $usedVoucher = false;
        if ($price > 0) {
            $vouchRow = query("SELECT `id`, `amount` FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `type`=138 AND `amount`>0 LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
            if (!empty($data['params']['params']['useVoucher']) && $vouchRow) {
                $usedVoucher = true;
                $price = 0;
                if ((int)$vouchRow['amount'] > 1) {
                    query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`-1 WHERE `id`=?", [$vouchRow['id']]);
                } else {
                    query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$vouchRow['id']]);
                }
            } elseif ($curGold < $price) {
                echo json_encode([
                    "errors" => [["message" => "NotEnoughGold"]],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                ]);
                exit;
            }
        }
        if (isset($data['params']['params']['buildingType'])) {
            $bType = (int)$data['params']['params']['buildingType'];
            if ($bType == 13 || $bType == 22) {
                query("UPDATE `" . $engine->server->prefix . "tqueue` SET `end`=? WHERE `wid`=? AND `building`=?;", [time(), $wid, $bType]);
                if ($price > 0) {
                    $engine->account->edit("gold", $curGold - $price, $uid);
                }
                $respCache = [
                    $engine->tech->getResearchQueue($wid),
                    $engine->account->getAjax($uid),
                ];
                if ($usedVoucher) {
                    $respCache[] = $engine->account->getVoucherCache($uid);
                    $respCache[] = $engine->item->getAll($uid, true);
                }
                echo json_encode([
                    "cache" => $respCache,
                    "response" => [],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                ]);
            } elseif (in_array($bType, [19, 20, 21, 29, 30])) {
                // Finish troop training queue immediately
                $t = query("SELECT * FROM `{$engine->server->prefix}train` WHERE `wid`=?", [$wid])->fetchAll(PDO::FETCH_ASSOC);
                foreach ($t as $train) {
                    $unitSlot = ($train['type'] > 11) ? ((($train['type'] - 1) % 10) + 1) : $train['type'];
                    $tsub = query("SELECT * FROM `{$engine->server->prefix}train_queue` WHERE `tid`=?", [$train['id']])->fetchAll(PDO::FETCH_ASSOC);
                    foreach ($tsub as $tq) {
                        $engine->unit->addUnit($wid, $unitSlot, $tq['amount']);
                        query("DELETE FROM `{$engine->server->prefix}train_queue` WHERE `id`=?", [$tq['id']]);
                    }
                    query("DELETE FROM `{$engine->server->prefix}train` WHERE `id`=?", [$train['id']]);
                }
                if ($price > 0) {
                    $engine->account->edit("gold", $curGold - $price, $uid);
                }
                $respCache = [
                    $engine->unit->getStay($wid),
                    [
                        "name" => "UnitQueue:{$wid}",
                        "data" => [
                            "buildingTypes" => [19 => [], 20 => [], 21 => [], 29 => [], 30 => []],
                            "lastFinished" => [19 => time(), 20 => time(), 21 => time(), 29 => time(), 30 => time()]
                        ]
                    ],
                    $engine->account->getAjax($uid),
                ];
                if ($usedVoucher) {
                    $respCache[] = $engine->account->getVoucherCache($uid);
                    $respCache[] = $engine->item->getAll($uid, true);
                }
                echo json_encode([
                    "cache" => $respCache,
                    "response" => [],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                ]);
            }
        } else {
            $qType = (int)($data['params']['params']['queueType'] ?? 0);
            if ($price == 0 && !$usedVoucher) {
                // Verify free instant construction only when <= 300s left
                $remRow = query("SELECT MAX(`timestamp`) AS max_ts FROM `{$engine->server->prefix}building` WHERE `wid`=? AND `queue`=?", [$wid, $qType])->fetch(PDO::FETCH_ASSOC);
                if ($remRow && ((int)$remRow['max_ts'] - time()) > 305) {
                    $price = 2;
                    if ($curGold < $price) {
                        echo json_encode([
                            "errors" => [["message" => "NotEnoughGold"]],
                            "serialNo" => $engine->session->serialNo(),
                            "time" => round(microtime(true) * 1000),
                        ]);
                        exit;
                    }
                }
            }
            if (in_array($qType, [1, 2, 5], true)) {
                query("UPDATE `" . $engine->server->prefix . "building` SET `timestamp`=?,`duration`=? WHERE `wid`=? AND `queue`=?;", array(time(), 0, $wid, $qType));
            }
            if ($price > 0) {
                $engine->account->edit("gold", $curGold - $price, $uid);
            }
            $respCache = [
                $engine->building->getQueue($wid),
                $engine->account->getAjax($uid),
            ];
            if ($usedVoucher) {
                $respCache[] = $engine->account->getVoucherCache($uid);
                $respCache[] = $engine->item->getAll($uid, true);
            }
            echo json_encode([
                "cache" => $respCache,
                "response" => [],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
        }
    } elseif ($data['params']['featureName'] == "exchangeOffice") {
        $uid = (int)$_SESSION[$engine->server->prefix . 'uid'];
        $uRow = query("SELECT `gold`, `silver` FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        $curGold = (int)($uRow['gold'] ?? 0);
        $curSilver = (int)($uRow['silver'] ?? 0);
        $amount = (int)($data['params']['params']['amount'] ?? 0);
        $exType = (string)($data['params']['params']['type'] ?? '');

        if ($amount <= 0) {
            echo json_encode([
                "errors" => [["message" => "InvalidAmount"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }
        if ($exType === "gold") {
            if ($curGold < $amount) {
                echo json_encode([
                    "errors" => [["message" => "NotEnoughGold"]],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                ]);
                exit;
            }
            $engine->account->edit("gold", $curGold - $amount, $uid);
            $engine->account->edit("silver", $curSilver + ($amount * 100), $uid);
        } elseif ($exType === "silver") {
            $addGold = intdiv($amount, 200);
            $takeSilver = $addGold * 200;
            if ($addGold <= 0 || $curSilver < $takeSilver) {
                echo json_encode([
                    "errors" => [["message" => "NotEnoughSilver"]],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                ]);
                exit;
            }
            $engine->account->edit("gold", $curGold + $addGold, $uid);
            $engine->account->edit("silver", $curSilver - $takeSilver, $uid);
        }
        echo json_encode([
            "cache" => [
                $engine->account->getAjax($uid),
            ],
            "response" => [],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } elseif ($data['params']['featureName'] == "plusAccount") {
        $pWhole = !empty($data['params']['params']['bookGameRound']);
        $pPrice = isset($data['params']['params']['price']) ? max(10, (int)$data['params']['params']['price']) : 10;
        $engine->account->buyPremium(0, $pPrice, $pWhole);
        echo json_encode([
            "cache" => [
                $engine->account->getAjax($_SESSION[$engine->server->prefix . 'uid']),
                [
                    'name' => 'Collection:Village:own',
                    'data' => [
                        'cache' => $engine->village->getAll('own'),
                        'operation' => 1,
                    ],
                ],
            ],
            "response" => ["data" => true],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } elseif ($data['params']['featureName'] == "productionBonus") {
        $pWhole = !empty($data['params']['params']['bookGameRound']);
        $pPrice = isset($data['params']['params']['price']) ? max(20, (int)$data['params']['params']['price']) : 20;
        $engine->account->buyPremium(1, $pPrice, $pWhole);
        echo json_encode([
            "cache" => [
                $engine->account->getAjax($_SESSION[$engine->server->prefix . 'uid']),
                [
                    'name' => 'Collection:Village:own',
                    'data' => [
                        'cache' => $engine->village->getAll('own'),
                        'operation' => 1,
                    ],
                ],
            ],
            "response" => ["data" => true],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } elseif ($data['params']['featureName'] == "cropProductionBonus") {
        $pWhole = !empty($data['params']['params']['bookGameRound']);
        $pPrice = isset($data['params']['params']['price']) ? max(10, (int)$data['params']['params']['price']) : 10;
        $engine->account->buyPremium(2, $pPrice, $pWhole);
        echo json_encode([
            "cache" => [
                $engine->account->getAjax($_SESSION[$engine->server->prefix . 'uid']),
                [
                    'name' => 'Collection:Village:own',
                    'data' => [
                        'cache' => $engine->village->getAll('own'),
                        'operation' => 1,
                    ],
                ],
            ],
            "response" => ["data" => true],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } elseif ($data['params']['featureName'] == "cardgameSingle") {
        $uid = $_SESSION[$engine->server->prefix . 'uid'];
        $userRow = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        $rolls = $engine->account->getCardgameRolls($uid);

        $rulesCg = class_exists('GameRulesConfig') ? (GameRulesConfig::get($engine->server->prefix)['cardgame'] ?? []) : [];
        $goldPrice = max(0, (int)($rulesCg['single_gold'] ?? 5));
        if ($rolls['freeRolls'] > 0) {
            // Free roll used!
            $engine->account->useCardgameFreeRoll($uid);
        } else {
            // Paid roll with 5 Gold
            if (intval($userRow['gold']) < $goldPrice) {
                echo json_encode([
                    "errors" => [
                        ["message" => "NotEnoughGold"]
                    ],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                ]);
                exit;
            }
            $engine->account->edit("gold", intval($userRow['gold']) - $goldPrice);
        }

        // Generate 5 cards
        $cards = $engine->account->generateCards();

        // Selected card index (1..5)
        $selectedCard = 1;
        if (isset($data['params']['params']['selectedCard'])) {
            $selectedCard = intval($data['params']['params']['selectedCard']);
        } elseif (isset($data['params']['selectedCard'])) {
            $selectedCard = intval($data['params']['selectedCard']);
        }
        if ($selectedCard < 1 || $selectedCard > 5) $selectedCard = 1;

        // Award reward for the chosen card
        $wonCard = $cards[$selectedCard];
        $engine->account->awardCardReward($uid, $wonCard['rewardTypeId'], $wonCard['rewardAmount']);

        echo json_encode([
            "response" => [
                "type" => "cardgameSingle",
                "result" => $cards,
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
        exit;
    } elseif ($data['params']['featureName'] == "cardgame4of5") {
        $uid = $_SESSION[$engine->server->prefix . 'uid'];
        $userRow = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);

        $rulesCg4 = class_exists('GameRulesConfig') ? (GameRulesConfig::get($engine->server->prefix)['cardgame'] ?? []) : [];
        $goldPrice = max(0, (int)($rulesCg4['four_of_five_gold'] ?? 20));
        if (intval($userRow['gold']) < $goldPrice) {
            echo json_encode([
                "errors" => [
                    ["message" => "NotEnoughGold"]
                ],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }

        // Deduct 20 Gold!
        $engine->account->edit("gold", intval($userRow['gold']) - $goldPrice);

        // Generate 5 cards and store pending in gamecard table
        $cards = $engine->account->generateCards();

        $gcRow = query("SELECT * FROM `{$engine->server->prefix}gamecard` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        if (!$gcRow) {
            query("INSERT INTO `{$engine->server->prefix}gamecard` (`owner`, `free`, `bonus_rolls`, `card1`, `card2`, `card3`, `card4`, `card5`) VALUES (?, 0, 0, ?, ?, ?, ?, ?)", [
                $uid,
                json_encode($cards[1]),
                json_encode($cards[2]),
                json_encode($cards[3]),
                json_encode($cards[4]),
                json_encode($cards[5]),
            ]);
        } else {
            query("UPDATE `{$engine->server->prefix}gamecard` SET `card1`=?, `card2`=?, `card3`=?, `card4`=?, `card5`=? WHERE `owner`=?", [
                json_encode($cards[1]),
                json_encode($cards[2]),
                json_encode($cards[3]),
                json_encode($cards[4]),
                json_encode($cards[5]),
                $uid
            ]);
        }

        echo json_encode([
            "response" => [
                "type" => "cardgame4of5",
                "result" => $cards,
            ],
            "cache" => [
                $engine->account->getAjax($uid),
                $engine->account->getCardgameRollsCache($uid),
                $engine->account->getVoucherCache($uid),
            ],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
        exit;
    } elseif ($data['params']['featureName'] == "NPCTrader") {
        $uid = (int)$_SESSION[$engine->server->prefix . 'uid'];
        $p = $data['params']['params'] ?? [];
        $wid = isset($p['villageId']) ? (int)$p['villageId'] : (int)($_COOKIE['village'] ?? 0);
        $dist = isset($p['distributeRes']) && is_array($p['distributeRes']) ? $p['distributeRes'] : null;
        $rulesCg = class_exists('GameRulesConfig') ? (GameRulesConfig::get($engine->server->prefix)['cardgame'] ?? []) : [];
        $goldPrice = max(0, (int)($rulesCg['single_gold'] ?? 5));

        $engine->auto->procRes($wid);
        $vRow = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
        $uRow = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        if (!$vRow || (int)$vRow['owner'] !== $uid || !$dist || !$uRow) {
            echo json_encode([
                "errors" => [["message" => "InvalidVillage"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }

        $r1 = max(0.0, floatval($dist[1] ?? 0));
        $r2 = max(0.0, floatval($dist[2] ?? 0));
        $r3 = max(0.0, floatval($dist[3] ?? 0));
        $r4 = max(0.0, floatval($dist[4] ?? 0));
        $curTotal = floatval($vRow['wood']) + floatval($vRow['clay']) + floatval($vRow['iron']) + floatval($vRow['crop']);
        $newTotal = $r1 + $r2 + $r3 + $r4;

        if ($newTotal > ($curTotal + 4.0)) {
            echo json_encode([
                "errors" => [["message" => "InvalidDistribution"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }

        $hasPlus = ((int)($uRow['plus'] ?? 0) === -1 || (int)($uRow['plus'] ?? 0) > time());
        $maxStore = floatval($vRow['maxstore']) * ($hasPlus ? 1.25 : 1.0);
        $maxCrop = floatval($vRow['maxcrop']) * ($hasPlus ? 1.25 : 1.0);
        $r1 = min($r1, $maxStore);
        $r2 = min($r2, $maxStore);
        $r3 = min($r3, $maxStore);
        $r4 = min($r4, $maxCrop);

        $vouchRow = query("SELECT `id`, `amount` FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `type`=139 AND `amount`>0 LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
        $useVoucher = (!empty($p['useVoucher']) || (int)$uRow['gold'] < $goldPrice) && $vouchRow;

        if ($useVoucher) {
            if ((int)$vouchRow['amount'] > 1) {
                query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`-1 WHERE `id`=?", [$vouchRow['id']]);
            } else {
                query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$vouchRow['id']]);
            }
        } elseif ((int)$uRow['gold'] >= $goldPrice) {
            $engine->account->edit("gold", (int)$uRow['gold'] - $goldPrice, $uid);
        } else {
            echo json_encode([
                "errors" => [["message" => "NotEnoughGold"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }

        query("UPDATE `{$engine->server->prefix}village` SET `wood`=?, `clay`=?, `iron`=?, `crop`=?, `lastupdate`=? WHERE `wid`=?", [
            $r1, $r2, $r3, $r4, microtime(true), $wid
        ]);
        if ($uid > 0 && isset($engine->quest)) {
            $engine->quest->recordProgress($uid, 'npc_trade', 1);
        }
        $respCache = [
            $engine->village->get($wid),
            $engine->account->getAjax($uid),
        ];
        if ($useVoucher) {
            $respCache[] = $engine->account->getVoucherCache($uid);
            $respCache[] = $engine->item->getAll($uid, true);
        }
        echo json_encode([
            "cache" => $respCache,
            "response" => [],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } elseif ($data['params']['featureName'] == "starterPackage") {
        $price = 60;
        $userRow = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=?;", [$engine->session->data->uid])->fetch(PDO::FETCH_ASSOC);
        if (!empty($userRow['starterPack'])) {
            echo json_encode([
                "errors" => [
                    ["message" => "AlreadyBooked"]
                ],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
        } elseif ($engine->session->data->gold < $price) {
            echo json_encode([
                "errors" => [
                    ["message" => "NotEnoughGold"]
                ],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
        } else {
            // Deduct gold
            $engine->account->edit("gold", $engine->session->data->gold - $price);
            // Add 6000 silver
            $engine->account->edit("silver", $engine->session->data->silver + 6000);
            // Mark starterPack = 1
            query("UPDATE `{$engine->server->prefix}user` SET `starterPack`=1 WHERE `uid`=?;", [$engine->session->data->uid]);

            // Add 7 days (604800s) to plus, resBonus, cropBonus
            $duration = 604800; // 7 days
            $now = time();

            $plusTime = ($userRow['plus'] == -1) ? -1 : (max($now, intval($userRow['plus'])) + $duration);
            $resTime = ($userRow['resBonus'] == -1) ? -1 : (max($now, intval($userRow['resBonus'])) + $duration);
            $cropTime = ($userRow['cropBonus'] == -1) ? -1 : (max($now, intval($userRow['cropBonus'])) + $duration);

            query("UPDATE `{$engine->server->prefix}user` SET `plus`=?, `resBonus`=?, `cropBonus`=? WHERE `uid`=?;", [$plusTime, $resTime, $cropTime, $engine->session->data->uid]);

            // Add bonus items to hero inventory:
            // 1x Book of Wisdom (115), 20x Ointment (112), 20x Small Bandage (117)
            $engine->item->add($engine->session->data->uid, 115, 1);
            $engine->item->add($engine->session->data->uid, 112, 20);
            $engine->item->add($engine->session->data->uid, 117, 20);

            // Version 2 extras: 4x NPC trader (139), 5x finish immediately (138)
            $engine->item->add($engine->session->data->uid, 139, 4);
            $engine->item->add($engine->session->data->uid, 138, 5);

            echo json_encode([
                "cache" => [
                    $engine->account->getAjax($_SESSION[$engine->server->prefix . 'uid']),
                    [
                        'name' => 'Collection:Village:own',
                        'data' => [
                            'cache' => $engine->village->getAll('own'),
                            'operation' => 1,
                        ],
                    ],
                    $engine->item->getAll($engine->session->data->uid, true),
                ],
                "response" => [],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
        }
    } elseif ($data['params']['featureName'] == "fealtyProductionBonus") {
        include_once dirname(__FILE__) . '/../../../../shop_config_helper.php';
        $shopCfg = loadShopConfig();
        $prefix = $engine->server->prefix;
        $uid = (int)$_SESSION[$prefix . 'uid'];
        $price = 30;
        $days = 7;
        foreach ($shopCfg['boosts'] as $b) {
            if (($b['name'] ?? '') === 'fealtyProductionBonus') {
                $price = (int)($b['price'] ?? 30);
                $days = max(1, (int)($b['durationDays'] ?? 7));
                break;
            }
        }
        $userRow = query("SELECT gold FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        if ((int)$userRow['gold'] < $price) {
            echo json_encode([
                "errors" => [["message" => "NotEnoughGold"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }
        $engine->account->edit("gold", (int)$userRow['gold'] - $price, $uid);
        recordShopPurchase($prefix, $uid, 'boost', 'fealtyProductionBonus', $price, 'Gold');
        echo json_encode([
            "cache" => [
                $engine->account->getAjax($uid),
            ],
            "response" => ["data" => true],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } elseif ($data['params']['featureName'] == "halloweenBoost") {
        include_once dirname(__FILE__) . '/../../../../shop_config_helper.php';
        $prefix = $engine->server->prefix;
        $uid = (int)$_SESSION[$prefix . 'uid'];
        $price = 25;
        $duration = 604800; // 7 days
        $userRow = query("SELECT `gold` FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        if (!$userRow || (int)$userRow['gold'] < $price) {
            echo json_encode([
                "errors" => [["message" => "NotEnoughGold"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }
        $engine->account->edit("gold", (int)$userRow['gold'] - $price, $uid);
        $curHb = $engine->account->getPlayerMetaInt($uid, 'halloween_boost_until', 0);
        $engine->account->setPlayerMeta($uid, 'halloween_boost_until', max(time(), $curHb) + $duration);
        recordShopPurchase($prefix, $uid, 'boost', 'halloweenBoost', $price, 'Gold');
        echo json_encode([
            "cache" => [
                $engine->account->getAjax($uid),
            ],
            "response" => ["data" => true],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } elseif ($data['params']['featureName'] == "heroCustomization") {
        $prefix = $engine->server->prefix;
        $uid = (int)$_SESSION[$prefix . 'uid'];
        $cParams = is_array($data['params']['params'] ?? null) ? $data['params']['params'] : ($data['params'] ?? []);
        $opt = (string)($cParams['option'] ?? 'cosmetic');
        $cosType = (int)($cParams['type'] ?? -1);
        $rcCfg = class_exists('GameRulesConfig') ? GameRulesConfig::get($prefix) : [];
        $rcSpec = $rcCfg['special_world'] ?? (($rcCfg['season'] ?? '') === 'halloween' ? 'halloween' : 'none');
        $hallowMasks = array_merge(range(0, 9), range(17, 26), range(32, 36), range(44, 49), range(54, 62), range(72, 79), range(98, 104));
        $isCandy = ($rcSpec === 'halloween' && $opt === 'cosmetic' && in_array($cosType, $hallowMasks, true));

        if ($opt === 'cosmetic' && $cosType >= 0) {
            if ($isCandy) {
                $costCandy = 1000;
                $cRow = query("SELECT `id`, `amount` FROM `{$prefix}hero_item` WHERE `owner`=? AND `type`='162' AND `amount`>0 LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
                if (!$cRow || (int)$cRow['amount'] < $costCandy) {
                    echo json_encode([
                        "errors" => [["message" => "NotEnoughCandy"]],
                        "serialNo" => $engine->session->serialNo(),
                        "time" => round(microtime(true) * 1000),
                    ]);
                    exit;
                }
                if ((int)$cRow['amount'] > $costCandy) {
                    query("UPDATE `{$prefix}hero_item` SET `amount`=`amount`-? WHERE `id`=?", [$costCandy, (int)$cRow['id']]);
                } else {
                    query("DELETE FROM `{$prefix}hero_item` WHERE `id`=?", [(int)$cRow['id']]);
                }
            } else {
                $costGold = 30;
                $userRow = query("SELECT `gold` FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
                if (!$userRow || (int)$userRow['gold'] < $costGold) {
                    echo json_encode([
                        "errors" => [["message" => "NotEnoughGold"]],
                        "serialNo" => $engine->session->serialNo(),
                        "time" => round(microtime(true) * 1000),
                    ]);
                    exit;
                }
                $engine->account->edit("gold", (int)$userRow['gold'] - $costGold, $uid);
            }
            $engine->account->unlockCosmetics($uid, [$cosType]);
        }
        echo json_encode([
            "cache" => [
                $engine->account->getAjax($uid),
                $engine->account->getPrivilegesCache($uid),
                $engine->item->getAll('own', true),
            ],
            "response" => ["data" => true],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } elseif ($data['params']['featureName'] == "vipShopOffer") {
        include_once dirname(__FILE__) . '/../../../../shop_config_helper.php';
        $shopCfg = loadShopConfig();
        $prefix = $engine->server->prefix;
        $uid = (int)$_SESSION[$prefix . 'uid'];
        $offerId = $data['params']['params']['offerId'] ?? ($data['params']['offerId'] ?? '');

        $found = null;
        foreach ($shopCfg['vipOffers'] as $o) {
            if ((string)$o['id'] === (string)$offerId && !empty($o['active'])) {
                $found = $o;
                break;
            }
        }
        if (!$found) {
            echo json_encode([
                "errors" => [["message" => "OfferNotFound"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }

        $vipBooked = getShopBookedCounts($prefix, $uid, 'vip');
        $curBooked = (int)($vipBooked[$offerId] ?? 0);
        if ($curBooked >= (int)$found['limitation']) {
            echo json_encode([
                "errors" => [["message" => "OfferLimitReached"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }

        $price = (int)($found['price'] ?? 0);
        $userRow = query("SELECT gold, silver FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        if ((int)$userRow['gold'] < $price) {
            echo json_encode([
                "errors" => [["message" => "NotEnoughGold"]],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
            exit;
        }

        $engine->account->edit("gold", (int)$userRow['gold'] - $price, $uid);

        $rewardType = $found['rewardType'] ?? 'silver';
        $amount = max(1, (int)($found['amount'] ?? 1));
        if ($rewardType === 'silver') {
            $engine->account->edit("silver", (int)$userRow['silver'] + $amount, $uid);
        } elseif ($rewardType === 'gold') {
            $uNow = query("SELECT gold FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetchColumn();
            $engine->account->edit("gold", (int)$uNow + $amount, $uid);
        } elseif ($rewardType === 'heroItem' && !empty($found['heroItemType'])) {
            $engine->item->add($uid, (int)$found['heroItemType'], $amount);
        }

        recordShopPurchase($prefix, $uid, 'vip', $offerId, $price, 'Gold');
        echo json_encode([
            "cache" => [
                $engine->account->getAjax($uid),
                $engine->item->getAll($uid, true),
            ],
            "response" => [
                "booked" => $curBooked + 1,
                "cooldownTime" => 0,
            ],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } else {
        // Check if featureName matches any admin-configured Gold Deal in shop_config.json
        include_once dirname(__FILE__) . '/../../../../shop_config_helper.php';
        $shopCfg = loadShopConfig();
        $prefix = $engine->server->prefix;
        $uid = (int)$_SESSION[$prefix . 'uid'];
        $featName = (string)($data['params']['featureName'] ?? '');

        $dealFound = null;
        foreach ($shopCfg['deals'] as $d) {
            if (!empty($d['active']) && (($d['productKey'] ?? '') === $featName || ($d['name'] ?? '') === $featName)) {
                $dealFound = $d;
                break;
            }
        }

        if ($dealFound && ($dealFound['priceCurrency'] ?? 'Gold') === 'Gold') {
            $pkey = (string)($dealFound['productKey'] ?? $dealFound['name']);
            $dealBooked = getShopBookedCounts($prefix, $uid, 'deal');
            $curBooked = (int)($dealBooked[$pkey] ?? 0);
            if (!empty($dealFound['limitation']) && $curBooked >= (int)$dealFound['limitation']) {
                echo json_encode([
                    "errors" => [["message" => "OfferLimitReached"]],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                ]);
                exit;
            }

            $price = (int)$dealFound['price'];
            $userRow = query("SELECT gold, silver, plus, resBonus, cropBonus FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
            if ((int)$userRow['gold'] < $price) {
                echo json_encode([
                    "errors" => [["message" => "NotEnoughGold"]],
                    "serialNo" => $engine->session->serialNo(),
                    "time" => round(microtime(true) * 1000),
                ]);
                exit;
            }

            $curGold = (int)$userRow['gold'] - $price;
            $engine->account->edit("gold", $curGold, $uid);
            applyDealRewards($prefix, $uid, $dealFound);

            recordShopPurchase($prefix, $uid, 'deal', $pkey, $price, 'Gold');
            echo json_encode([
                "cache" => [
                    $engine->account->getAjax($uid),
                    $engine->account->getPrivilegesCache($uid),
                    $engine->account->getCardgameRollsCache($uid),
                    $engine->account->getVoucherCache($uid),
                    $engine->item->getAll($uid, true),
                ],
                "response" => ["data" => true],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
        } else {
            echo json_encode([
                "cache" => [],
                "response" => [],
                "serialNo" => $engine->session->serialNo(),
                "time" => round(microtime(true) * 1000),
            ]);
        }
    }
} elseif ($data['action'] == "saveAutoExtendFlags") {
    query("UPDATE `" . $engine->server->prefix . "user` SET `autoExtend`=? WHERE `uid`=?;", [$data['params']['autoExtendFlags'], $engine->session->data->uid]);
    echo json_encode([
        "response" => [
            "data" => true,
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
}