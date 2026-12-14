<?php

/*
 * Develop by Phumin Chanthalert from Thailand
 * Facebook : http://fb.com/phoomin2012
 * Tel. : 091-8585234 (Thai mobile)
 * Copy Rigth © Phumin Chanthalert.
 */

class Account {

    public $start_gold = 100;
    public $plus_time = 86400 * 5;
    public $resBonus_time = 86400 * 5;
    public $cropBonus_time = 86400 * 5;
    public $prestige_data = [
        "0" => [
            "bronze" => 0,
            "silver" => 0,
            "gold" => 0
        ],
        "25" => [
            "bronze" => 1,
            "silver" => 0,
            "gold" => 0
        ],
        "50" => [
            "bronze" => 2,
            "silver" => 0,
            "gold" => 0
        ],
        "100" => [
            "bronze" => 3,
            "silver" => 0,
            "gold" => 0
        ],
        "200" => [
            "bronze" => 3,
            "silver" => 1,
            "gold" => 0
        ],
        "300" => [
            "bronze" => 3,
            "silver" => 2,
            "gold" => 0
        ],
        "400" => [
            "bronze" => 0,
            "silver" => 3,
            "gold" => 0
        ],
        "500" => [
            "bronze" => 0,
            "silver" => 3,
            "gold" => 1
        ],
        "750" => [
            "bronze" => 0,
            "silver" => 3,
            "gold" => 2
        ],
        "1000" => [
            "bronze" => 0,
            "silver" => 0,
            "gold" => 3
        ],
        "2000" => [
            "bronzeBadge" => 1,
            "bronze" => 0,
            "silver" => 0,
            "gold" => 0
        ],
        "5000" => [
            "silverBadge" => 1,
            "bronze" => 0,
            "silver" => 0,
            "gold" => 0
        ],
        "10000" => [
            "goldBadge" => 1,
            "bronze" => 0,
            "silver" => 0,
            "gold" => 0
        ]
    ];

    public function FPLogin() {
        global $engine;

        $q = query("SELECT * FROM `" . $engine->server->prefix . "first_play` WHERE `email`=?", array($_SESSION['mellon_email']))->fetch();
        $id = $q['id'];

        $_SESSION[$engine->server->prefix . 'first_play'] = true;

        return $id;
    }

    public function Login($username) {
        global $engine;
        $q = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `username`=?;", array($username));
        $n = $q->rowCount();
        $us = $q->fetch();
        if ($n == 1) {
            $q2 = query("SELECT * FROM `global_user` WHERE `username`=?;", array($us['username']));
            $u = $q2->fetch(PDO::FETCH_ASSOC);
            $u2 = $q->fetch(PDO::FETCH_ASSOC);
            array_push($u2, $u);
            $engine->session->data = (object) $us;
            $_SESSION[$engine->server->prefix . 'uid'] = $u['uid'];
            $_SESSION[$engine->server->prefix . 'username'] = $u['username'];
            $_SESSION[$engine->server->prefix . 'avatar'] = $u['avatar'];
            $_SESSION[$engine->server->prefix . 'gold'] = $u['gold'];
            $_SESSION[$engine->server->prefix . 'tribe'] = $u['tribe'];
            $_SESSION[$engine->server->prefix . 'tutorial'] = $u['tutorial'];
            return true;
        } else {
            return false;
        }
    }

    public function Signup($username) {
        global $engine;
        $gu = query("SELECT * FROM `global_user` WHERE `username`=?", [$username])->fetch(PDO::FETCH_ASSOC);
        if (!$gu) return false;
        $uid = $gu['uid'];
        $tribe = 1;
        $gold = 500;
        $silver = 1000;
        query("INSERT INTO `" . $engine->server->prefix . "user` (`uid`, `username`, `email`, `tribe`, `gold`, `silver`, `plus`, `tutorial`, `lastLogin`, `role`, `is_admin`) VALUES (?, ?, ?, ?, ?, ?, 0, 1, ?, 'player', 0)", [
            $uid, $gu['username'], $gu['email'], $tribe, (string)$gold, $silver, time()
        ]);
        return true;
    }

    public function edit($field, $value, $user = null) {
        global $engine;
        ($user === null ) ? $user = $_SESSION[$engine->server->prefix . 'uid'] : '';
        query("UPDATE `" . $engine->server->prefix . "user` SET `" . $field . "`=? WHERE `uid`=?;", array($value, $user));

        $q = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `uid`=?;", array($user));
        $n = $q->rowCount();
        $us = $q->fetch(PDO::FETCH_ASSOC);
        if ($n == 1) {
            $u = false;
            if (!empty($us['email'])) {
                $q2 = query("SELECT * FROM `global_user` WHERE `email`=? LIMIT 1;", array($us['email']));
                $u = $q2 ? $q2->fetch(PDO::FETCH_ASSOC) : false;
            }
            if ($u) {
                array_push($us, $u);
            }
            $engine->session->data = (object) $us;
        }
    }

    public function getByVillage($wid, $field = null) {
        global $engine;
        $v = query("SELECT * FROM `" . $engine->server->prefix . "village` WHERE `wid`=?;", array($wid))->fetch(PDO::FETCH_ASSOC);
        return $this->getById($v['owner'], $field);
    }

    public function getById($uid, $field = null) {
        global $engine;
        $p = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `uid`=?;", array($uid))->fetch(PDO::FETCH_ASSOC);

        if ($field === null) {
            return $p;
        } else {
            return $p[$field];
        }
    }

    public function getProfile($uid = null, $head = true) {
        global $engine;
        ($uid === null ) ? $uid = $_SESSION[$engine->server->prefix . 'uid'] : '';
        $u = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `uid`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);
        $tutVal = (int)($p['tutorial'] ?? 0);
        if ($tutVal >= 100) {
            $uiStatusVal = '-1';
        } elseif ($tutVal <= 6) {
            $uiStatusVal = ($tutVal >= 3 && $tutVal <= 5) ? (string)(16777216 | 67108864) : '0';
        } elseif ($tutVal < 13) {
            $uiStatusMask = 0;
            if ($tutVal >= 9) {
                $uiStatusMask |= 67108864 | 33554432;
            }
            if ($tutVal >= 11) {
                $uiStatusMask |= 16777216;
            }
            $uiStatusVal = (string)$uiStatusMask;
        } elseif ($tutVal < 16) {
            $uiStatusVal = (string)(1 | 2 | 4 | 16 | 256 | 8192 | 65536 | 131072 | 262144 | 524288 | 67108864 | 33554432);
        } elseif ($tutVal < 22) {
            $uiStatusMask = 1 | 2 | 4 | 16 | 256 | 8192 | 65536 | 131072 | 262144 | 524288 | 67108864 | 33554432;
            if ($tutVal >= 20) {
                $uiStatusMask |= 1048576;
            }
            $uiStatusVal = (string)$uiStatusMask;
        } elseif ($tutVal < 29) {
            $uiStatusVal = (string)(1 | 2 | 4 | 16 | 32 | 64 | 128 | 256 | 512 | 2048 | 8192 | 65536 | 131072 | 262144 | 524288 | 1048576 | 4194304 | 16777216 | 33554432 | 67108864 | 134217728 | 268435456 | 536870912 | 1073741824);
        } else {
            $uiStatusVal = (string)(1 | 2 | 4 | 16 | 32 | 64 | 128 | 256 | 512 | 2048 | 8192 | 65536 | 131072 | 262144 | 524288 | 1048576 | 4194304 | 16777216 | 33554432 | 67108864 | 134217728 | 268435456 | 536870912 | 1073741824);
        }
        $r = [
            "name" => "PlayerProfile:" . $uid,
            "data" => [
                "description" => $u['desc'],
            ]
        ];
        return $r;
    }

    public function getAjax($id = null) {
        global $engine;
        ($id === null ) ? $id = $_SESSION[$engine->server->prefix . 'uid'] : '';

        $p = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `uid`=?", array($id))->fetch(PDO::FETCH_ASSOC);
        if (!$p) {
            return [];
        }
        // Sync Vacation Mode state transitions automatically (1=Planned -> 2=Active -> 3=Boost -> 0=Inactive)
        $vState = (int)($p['vacationState'] ?? 0);
        if ($vState > 0) {
            $nowTs = time();
            $vStart = (int)($p['vacationStateStart'] ?? 0);
            $vEnd = (int)($p['vacationStateEnd'] ?? 0);
            if ($vState === 1 && $vStart > 0 && $nowTs >= $vStart) {
                if ($vEnd > 0 && $nowTs >= $vEnd) {
                    $usedDays = max(1, (int)ceil(($vEnd - $vStart) / 86400));
                    $boostEnd = $vEnd + max(0, $vEnd - $vStart);
                    if ($nowTs >= $boostEnd) {
                        query("UPDATE `{$engine->server->prefix}user` SET `vacationState`=0, `usedVacationDays`=`usedVacationDays`+?, `vacationStateStart`=0, `vacationStateEnd`=0 WHERE `uid`=?", [$usedDays, $id]);
                        $p['vacationState'] = 0; $p['usedVacationDays'] = (int)$p['usedVacationDays'] + $usedDays; $p['vacationStateStart'] = 0; $p['vacationStateEnd'] = 0;
                    } else {
                        query("UPDATE `{$engine->server->prefix}user` SET `vacationState`=3, `usedVacationDays`=`usedVacationDays`+?, `vacationStateStart`=?, `vacationStateEnd`=? WHERE `uid`=?", [$usedDays, $vEnd, $boostEnd, $id]);
                        $p['vacationState'] = 3; $p['usedVacationDays'] = (int)$p['usedVacationDays'] + $usedDays; $p['vacationStateStart'] = $vEnd; $p['vacationStateEnd'] = $boostEnd;
                    }
                } else {
                    query("UPDATE `{$engine->server->prefix}user` SET `vacationState`=2 WHERE `uid`=?", [$id]);
                    $p['vacationState'] = 2;
                }
            } elseif ($vState === 2 && $vEnd > 0 && $nowTs >= $vEnd) {
                $usedDays = max(1, (int)ceil(($vEnd - $vStart) / 86400));
                $boostEnd = $vEnd + max(0, $vEnd - $vStart);
                if ($nowTs >= $boostEnd) {
                    query("UPDATE `{$engine->server->prefix}user` SET `vacationState`=0, `usedVacationDays`=`usedVacationDays`+?, `vacationStateStart`=0, `vacationStateEnd`=0 WHERE `uid`=?", [$usedDays, $id]);
                    $p['vacationState'] = 0; $p['usedVacationDays'] = (int)$p['usedVacationDays'] + $usedDays; $p['vacationStateStart'] = 0; $p['vacationStateEnd'] = 0;
                } else {
                    query("UPDATE `{$engine->server->prefix}user` SET `vacationState`=3, `usedVacationDays`=`usedVacationDays`+?, `vacationStateStart`=?, `vacationStateEnd`=? WHERE `uid`=?", [$usedDays, $vEnd, $boostEnd, $id]);
                    $p['vacationState'] = 3; $p['usedVacationDays'] = (int)$p['usedVacationDays'] + $usedDays; $p['vacationStateStart'] = $vEnd; $p['vacationStateEnd'] = $boostEnd;
                }
            } elseif ($vState === 3 && $vEnd > 0 && $nowTs >= $vEnd) {
                query("UPDATE `{$engine->server->prefix}user` SET `vacationState`=0, `vacationStateStart`=0, `vacationStateEnd`=0 WHERE `uid`=?", [$id]);
                $p['vacationState'] = 0; $p['vacationStateStart'] = 0; $p['vacationStateEnd'] = 0;
            }
        }
        $prestige = $this->getPrestige(null, false);
        $k = !empty($p['kingdom']) ? $engine->kingdom->getData($p['kingdom']) : null;
        $limitedFlags = 0;
        if (!empty($p['starterPack'])) {
            $limitedFlags |= 1; // Bit 0: LIMITED_FLAG_STARTER_PACKAGE
        }
        if (!empty($p['master'])) {
            if ($p['master'] == 1) {
                $limitedFlags |= 2;
            } elseif ($p['master'] == 2) {
                $limitedFlags |= 6;
            } elseif ($p['master'] >= 3) {
                $limitedFlags |= 14;
            }
        }
        $tutVal = (int)($p['tutorial'] ?? 0);
        if ($tutVal >= 100) {
            $uiStatusVal = '-1';
        } elseif ($tutVal <= 6) {
            $uiStatusVal = ($tutVal >= 3 && $tutVal <= 5) ? (string)(16777216 | 67108864) : '0';
        } elseif ($tutVal < 13) {
            $uiStatusMask = 0;
            if ($tutVal >= 9) {
                $uiStatusMask |= 67108864 | 33554432;
            }
            if ($tutVal >= 11) {
                $uiStatusMask |= 16777216;
            }
            $uiStatusVal = (string)$uiStatusMask;
        } elseif ($tutVal < 16) {
            $uiStatusVal = (string)(1 | 2 | 4 | 16 | 256 | 8192 | 65536 | 131072 | 262144 | 524288 | 67108864 | 33554432);
        } elseif ($tutVal < 22) {
            $uiStatusMask = 1 | 2 | 4 | 16 | 256 | 8192 | 65536 | 131072 | 262144 | 524288 | 67108864 | 33554432;
            if ($tutVal >= 20) {
                $uiStatusMask |= 1048576;
            }
            $uiStatusVal = (string)$uiStatusMask;
        } elseif ($tutVal < 29) {
            $uiStatusVal = (string)(1 | 2 | 4 | 16 | 32 | 64 | 128 | 256 | 512 | 2048 | 8192 | 65536 | 131072 | 262144 | 524288 | 1048576 | 4194304 | 16777216 | 33554432 | 67108864 | 134217728 | 268435456 | 536870912 | 1073741824);
        } else {
            $uiStatusVal = (string)(1 | 2 | 4 | 16 | 32 | 64 | 128 | 256 | 512 | 2048 | 8192 | 65536 | 131072 | 262144 | 524288 | 1048576 | 4194304 | 16777216 | 33554432 | 67108864 | 134217728 | 268435456 | 536870912 | 1073741824);
        }
        $r = [
            'name' => 'Player:' . $id,
            'data' => [
                'playerId' => $id,
                'name' => !empty($p['username']) ? $p['username'] : "",
                'tribeId' => isset($p['tribe']) ? (int)$p['tribe'] : 0,
                'kingdomId' => !empty($p['kingdom']) ? $p['kingdom'] : 0,
                'kingdomRole' => !empty($p['kingdom']) ? (int)$engine->kingdom->getRole($p['kingdom'], $id) : 0,
                'kingdomTag' => !empty($k['tag']) ? $k['tag'] : "",
                'kingId' => !empty($k['king']) ? $k['king'] : 0,
                'kingstatus' => (!empty($k['king']) && $k['king'] == $p['uid']) ? '1' : '0',
                'isKing' => (!empty($p['kingdom']) && $engine->kingdom->getRole($p['kingdom'], $id) == 1) ? true : false,
                'isActivated' => '1',
                'isInstant' => '0',
                'isBannedFromMessaging' => false,
                'isPunished' => false,
                'villages' => $engine->village->getAll($p['uid'], false),
                'population' => $engine->village->getAllPop($p['uid']),
                'level' => 0,
                'stars' => isset($prestige['prestigeStars']) ? $prestige['prestigeStars'] : 0,
                'prestige' => isset($prestige['globalPrestige']) ? $prestige['globalPrestige'] : 0,
                'nextLevelPrestige' => isset($prestige['nextLevelGlobalPrestige']) ? $prestige['nextLevelGlobalPrestige'] : 0,
                'hasNoobProtection' => (!empty($p['protection']) && (int)$p['protection'] > time()),
                'vacationState' => isset($p['vacationState']) ? (int)$p['vacationState'] : 0,
                'usedVacationDays' => isset($p['usedVacationDays']) ? (int)$p['usedVacationDays'] : 0,
                'vacationStateStart' => isset($p['vacationStateStart']) ? (int)$p['vacationStateStart'] : 0,
                'vacationStateEnd' => isset($p['vacationStateEnd']) ? (int)$p['vacationStateEnd'] : 0,
                'filterInformation' => false,
                'uiLimitations' => '-1',
                'uiStatus' => $uiStatusVal,
                'gold' => (int)$p['gold'],
                'silver' => (int)$p['silver'],
                'taxRate' => '0',
                'coronationDuration' => 0,
                'brewCelebration' => '0',
                'hintStatus' => '1',
                'spawnedOnMap' => ($p['spawn'] > 0 ? (int)$p['spawn'] : ($p['tutorial'] > 21 ? 1471436593 : 0)),
                'signupTime' => ($p['spawn'] > 0 ? (int)$p['spawn'] : 1471436593),
                'productionBonusTime' => (int)($p['resBonus'] ?? 0),
                'cropProductionBonusTime' => (int)($p['cropBonus'] ?? 0),
                'fealtyProductionBonusTime' => (int)($p['fealtyBonus'] ?? 0),
                'lastFealtyProduction' => time(),
                'halloweenBoostTime' => $this->getPlayerMetaInt((int)$p['uid'], 'halloween_boost_until'),
                'premiumFeatureAutoExtendFlags' => (int)($p['autoExtend'] ?? 0),
                'plusAccountTime' => (int)($p['plus'] ?? 0),
                'dailyQuestsExchanged' => (function () use ($engine, $p) {
                    $period = (int)(floor(time() / 43200) * 43200);
                    try {
                        $cnt = query("SELECT COUNT(*) FROM `{$engine->server->prefix}player_meta` WHERE `uid`=? AND `meta_key`=?", [(int)$p['uid'], "daily_ex_" . $period])->fetchColumn();
                        return (string)(int)$cnt;
                    } catch (Throwable $e) {
                        return '0';
                    }
                })(),
                'nextDailyQuestTime' => (string)(floor(time() / 43200) * 43200 + 43200),
                'deletionTime' => (string)($p['deletionTime'] ?? '0'),
                'lastPaymentTime' => '0',
                'limitation' => '0',
                'limitationFlags' => '0',
                'limitedPremiumFeatureFlags' => $limitedFlags,
                'bannedFromMessaging' => '0',
                'questVersion' => '2',
                'avatarIdentifier' => '1',
                'active' => "1",
                'tutorial' => (int)($p['tutorial'] ?? 0),
                'buildingListUnlocked' => !empty($p['buildingListUnlocked']) ? true : false,
                'isAdmin' => (!empty($p['is_admin']) || (!empty($p['role']) && $p['role'] === 'admin')) ? true : false,
                'role' => !empty($p['role']) ? $p['role'] : 'player',
            ],
        ];

        $r['data']['uiLimitations'] = '-1';
        $r['data']['hintStatus'] = ($tutVal >= 100) ? 0 : 1;

        return $r;
    }

    public function getCPproduce($uid) {
        global $engine;

        $vs = query("SELECT `wid`,`cp` FROM `{$engine->server->prefix}village` WHERE `owner`=?", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $cpp = 0;
        foreach ($vs as $v) {
            $cpp += $engine->village->getProc($v['wid'], 5);
        }
        return $cpp;
    }

    public function getPrestige($uid = null, $onlystar = false) {
        global $engine;

        $uid === null ? $uid = $_SESSION[$engine->server->prefix . 'uid'] : 0;
        $email = $this->getById($uid, 'email');
        $gu = query("SELECT * FROM `global_user` WHERE `email`=?;", [$email])->fetch(PDO::FETCH_ASSOC);
        $prestige = $gu['prestige'];
        $next_prestige = 0;
        foreach ($this->prestige_data as $pr => $s) {
            if ($prestige >= $pr){
                $star = $s;
            }else{
                $next_prestige = $pr;
                break;
            }
        }

        $r = array(
            'gameworldPrestige' => 6,
            'globalPrestige' => $prestige,
            'nextLevelGlobalPrestige' => $next_prestige,
            'remainingDays' => 5,
            'weekPrestigeAmount' => 7,
            'prestigeStars' => $star,
            'rankings' => array(
                array(
                    'achievedValue' => 1266,
                    'avatarIdentifier' => "",
                    'conditionType' => "9",
                    'controlValue' => "1599",
                    'croppedValue' => 1,
                    'finalValue' => 333,
                    'fulfilled' => "1",
                    'id' => "20735",
                    'threshold' => 1,
                    'type' => "ranking",
                )
            ),
            'top10rankings' => array(
                array(
                    'prestige' => 0,
                    'rank' => 449,
                    'type' => "top10Attacker",
                )
            ),
            'conditions' => array(
                array(
                    'achievedValue' => "10",
                    'avatarIdentifier' => "2000",
                    'conditionType' => "15",
                    'controlValue' => "0",
                    'croppedValue' => 3,
                    'finalValue' => 10,
                    'fulfilled' => "1",
                    'id' => "1",
                    'threshold' => 3,
                    'type' => 15
                )
            ),
        );
        if ($onlystar)
            return $star;
        else
            return $r;
    }

    public function buyPremium($type, $price, $lifttime = false) {
        global $engine;

        $addDur = ($this->plus_time > 0) ? (int)$this->plus_time : (7 * 86400);
        if ($type == 0) {
            if ((int)$engine->session->data->plus != -1) {
                if ((int)$engine->session->data->gold >= (int)$price) {
                    $engine->account->edit("gold", (int)$engine->session->data->gold - (int)$price);
                    $base = max(time(), (int)$engine->session->data->plus);
                    $duration = ($lifttime) ? -1 : ($base + $addDur);
                    query("UPDATE `{$engine->server->prefix}user` SET `plus`=? WHERE `uid`=?;", [$duration, $engine->session->data->uid]);
                }
            }
        } elseif ($type == 1) {
            if ((int)$engine->session->data->resBonus != -1) {
                if ((int)$engine->session->data->gold >= (int)$price) {
                    $engine->account->edit("gold", (int)$engine->session->data->gold - (int)$price);
                    $base = max(time(), (int)$engine->session->data->resBonus);
                    $duration = ($lifttime) ? -1 : ($base + $addDur);
                    query("UPDATE `{$engine->server->prefix}user` SET `resBonus`=? WHERE `uid`=?;", [$duration, $engine->session->data->uid]);
                }
            }
        } elseif ($type == 2) {
            if ((int)$engine->session->data->cropBonus != -1) {
                if ((int)$engine->session->data->gold >= (int)$price) {
                    $engine->account->edit("gold", (int)$engine->session->data->gold - (int)$price);
                    $base = max(time(), (int)$engine->session->data->cropBonus);
                    $duration = ($lifttime) ? -1 : ($base + $addDur);
                    query("UPDATE `{$engine->server->prefix}user` SET `cropBonus`=? WHERE `uid`=?;", [$duration, $engine->session->data->uid]);
                }
            }
        } elseif ($type == 3) {
            
        }
    }

    public function Logout() {
        global $engine;
        unset($_SESSION[$engine->server->prefix . 'uid']);
        unset($_SESSION[$engine->server->prefix . 'username']);
        unset($_COOKIE[$engine->server->prefix . 'vselect']);
        header("Location: ../../?lobby");
        exit();
    }

    public function getPlayerMetaInt($uid, $key, $default = 0) {
        global $engine;
        if ($uid <= 0) return $default;
        try {
            $val = query("SELECT `meta_val` FROM `{$engine->server->prefix}player_meta` WHERE `uid`=? AND `meta_key`=? LIMIT 1", [(int)$uid, (string)$key])->fetchColumn();
            return ($val !== false && $val !== null && $val !== '') ? (int)$val : $default;
        } catch (Throwable $e) {
            return $default;
        }
    }

    public function setPlayerMeta($uid, $key, $val) {
        global $engine;
        if ($uid <= 0) return;
        try {
            query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}player_meta` (`id` INT AUTO_INCREMENT PRIMARY KEY, `uid` INT NOT NULL, `meta_key` VARCHAR(100) NOT NULL, `meta_val` VARCHAR(255) NOT NULL DEFAULT '', `created_at` INT NOT NULL DEFAULT 0, KEY `idx_uid_key` (`uid`, `meta_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $ex = query("SELECT `id` FROM `{$engine->server->prefix}player_meta` WHERE `uid`=? AND `meta_key`=? LIMIT 1", [(int)$uid, (string)$key])->fetchColumn();
            if ($ex) {
                query("UPDATE `{$engine->server->prefix}player_meta` SET `meta_val`=? WHERE `id`=?", [(string)$val, (int)$ex]);
            } else {
                query("INSERT INTO `{$engine->server->prefix}player_meta` (`uid`, `meta_key`, `meta_val`, `created_at`) VALUES (?, ?, ?, ?)", [(int)$uid, (string)$key, (string)$val, time()]);
            }
        } catch (Throwable $e) {}
    }

    public function getUnlockedCosmetics($uid) {
        global $engine;
        if ($uid <= 0) return [];
        try {
            $raw = query("SELECT `meta_val` FROM `{$engine->server->prefix}player_meta` WHERE `uid`=? AND `meta_key`='unlocked_cosmetics' LIMIT 1", [(int)$uid])->fetchColumn();
            if (!$raw) return [];
            $arr = json_decode((string)$raw, true);
            return is_array($arr) ? array_values(array_unique(array_map('intval', $arr))) : [];
        } catch (Throwable $e) {
            return [];
        }
    }

    public function unlockCosmetics($uid, array $ids) {
        $cur = $this->getUnlockedCosmetics($uid);
        foreach ($ids as $id) {
            $cur[] = (int)$id;
        }
        $cur = array_values(array_unique($cur));
        $this->setPlayerMeta($uid, 'unlocked_cosmetics', json_encode($cur));
        return $cur;
    }

    public function getPrivilegesCache($uid) {
        $uid = (int)$uid;
        return [
            'name' => 'Privileges:' . $uid,
            'data' => [
                'heroCustomizations' => [
                    'cosmetic' => $this->getUnlockedCosmetics($uid),
                ],
            ],
        ];
    }

    private function getDailyCardCap($prefix) {
        $cfg = class_exists('GameRulesConfig') ? GameRulesConfig::get($prefix) : [];
        $base = isset($cfg['cardgame']['daily_free_rolls']) ? max(0, (int)$cfg['daily_free_rolls']) : 1;
        $mults = class_exists('GameRulesConfig') ? GameRulesConfig::getActiveMultipliers($prefix) : [];
        $extra = max(0, (int)($mults['extra_daily_cards'] ?? 0));
        return $base + $extra;
    }

    private function getDailyCardUsed($prefix, $uid, $lastFreeDate) {
        $today = date('Y-m-d');
        $used = ($lastFreeDate === $today) ? 1 : 0;
        $trackFile = __DIR__ . '/cache_data/cardgame_daily_' . preg_replace('/[^a-zA-Z0-9_]/', '', $prefix) . '.json';
        if (file_exists($trackFile)) {
            $d = json_decode(@file_get_contents($trackFile), true);
            if (is_array($d) && ($d['date'] ?? '') === $today && isset($d['used'][(string)$uid])) {
                $used = max($used, (int)$d['used'][(string)$uid]);
            }
        }
        return $used;
    }

    private function incDailyCardUsed($prefix, $uid, $newUsed) {
        $today = date('Y-m-d');
        $dir = __DIR__ . '/cache_data';
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $trackFile = $dir . '/cardgame_daily_' . preg_replace('/[^a-zA-Z0-9_]/', '', $prefix) . '.json';
        $d = file_exists($trackFile) ? (json_decode(@file_get_contents($trackFile), true) ?: []) : [];
        if (($d['date'] ?? '') !== $today) {
            $d = ['date' => $today, 'used' => []];
        }
        $d['used'][(string)$uid] = (int)$newUsed;
        @file_put_contents($trackFile, json_encode($d));
    }

    public function getCardgameRolls($uid) {
        global $engine;
        $prefix = $engine->server->prefix;
        $gcRow = query("SELECT * FROM `{$prefix}gamecard` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        if (!$gcRow) {
            query("INSERT INTO `{$prefix}gamecard` (`owner`, `free`, `bonus_rolls`) VALUES (?, 0, 0)", [$uid]);
            $gcRow = query("SELECT * FROM `{$prefix}gamecard` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        }

        $today = date('Y-m-d');
        $lastFreeDate = !empty($gcRow['free']) ? date('Y-m-d', intval($gcRow['free'])) : '';
        $dailyCap = $this->getDailyCardCap($prefix);
        $usedToday = $this->getDailyCardUsed($prefix, $uid, $lastFreeDate);
        $dailyRem = max(0, $dailyCap - $usedToday);
        $hasDaily = ($dailyRem > 0) ? 1 : 0;
        $bonus = intval($gcRow['bonus_rolls'] ?? 0);
        $totalFree = $dailyRem + $bonus;

        return [
            'hasDailyRoll' => $hasDaily,
            'freeRolls' => $totalFree,
            'bonusRolls' => $bonus,
        ];
    }

    public function getCardgameRollsCache($uid) {
        $rolls = $this->getCardgameRolls($uid);
        return [
            'name' => 'CardgameRolls:' . $uid,
            'data' => [
                'playerId' => intval($uid),
                'hasDailyRoll' => $rolls['hasDailyRoll'],
                'freeRolls' => $rolls['freeRolls'],
            ]
        ];
    }

    public function getVoucherCache($uid) {
        $rolls = $this->getCardgameRolls($uid);
        return [
            'name' => 'Voucher:' . $uid,
            'data' => [
                'playerId' => intval($uid),
                'hasVouchers' => [
                    'NPCTrader' => 0,
                    'cardgameSingle' => ($rolls['freeRolls'] > 0 ? 1 : 0),
                    'finishNow' => 0,
                    'traderArriveInstantly' => 0,
                ]
            ]
        ];
    }

    public function useCardgameFreeRoll($uid) {
        global $engine;
        $prefix = $engine->server->prefix;
        $gcRow = query("SELECT * FROM `{$prefix}gamecard` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        $today = date('Y-m-d');
        $lastFreeDate = !empty($gcRow['free']) ? date('Y-m-d', intval($gcRow['free'])) : '';
        $dailyCap = $this->getDailyCardCap($prefix);
        $usedToday = $this->getDailyCardUsed($prefix, $uid, $lastFreeDate);
        $dailyRem = max(0, $dailyCap - $usedToday);
        $bonus = intval($gcRow['bonus_rolls'] ?? 0);

        if ($dailyRem > 0) {
            query("UPDATE `{$prefix}gamecard` SET `free`=? WHERE `owner`=?", [time(), $uid]);
            $this->incDailyCardUsed($prefix, $uid, $usedToday + 1);
            $dailyRem--;
        } elseif ($bonus > 0) {
            query("UPDATE `{$prefix}gamecard` SET `bonus_rolls`=`bonus_rolls`-1 WHERE `owner`=?", [$uid]);
            $bonus--;
        }

        return [
            'hasDailyRoll' => ($dailyRem > 0 ? 1 : 0),
            'freeRolls' => $dailyRem + $bonus,
            'bonusRolls' => $bonus,
        ];
    }

    public function generateCards() {
        global $engine;
        $cfg = (isset($engine->server->prefix) && class_exists('GameRulesConfig')) ? GameRulesConfig::get($engine->server->prefix) : [];
        $cg = $cfg['cardgame'] ?? [];
        $goldMin = max(1, (int)($cg['gold_min'] ?? 3));
        $goldMax = max($goldMin, (int)($cg['gold_max'] ?? 10));
        $silverMin = max(50, (int)($cg['silver_min'] ?? 250));
        $silverMax = max($silverMin, (int)($cg['silver_max'] ?? 1000));
        $x2Chance = max(0, min(100, (int)($cg['item_x2_chance'] ?? 30)));

        $pool = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20];
        shuffle($pool);
        $selectedTypes = array_slice($pool, 0, 5);

        $cards = [];
        foreach ($selectedTypes as $idx => $typeId) {
            $amount = 1;
            if ($typeId == 14) {
                $goldMid = max($goldMin, (int)round(($goldMin + $goldMax) / 2));
                $goldOpts = array_values(array_unique([$goldMin, $goldMid, $goldMax]));
                $amount = $goldOpts[array_rand($goldOpts)];
            } elseif ($typeId == 15) {
                $silverMid = max($silverMin, (int)(round(($silverMin + $silverMax) / 2 / 50) * 50));
                $silverOpts = array_values(array_unique([$silverMin, $silverMid, $silverMax]));
                $amount = $silverOpts[array_rand($silverOpts)];
            } elseif ($typeId == 16) {
                // Free play
                $amount = 1;
            } elseif (in_array($typeId, [7, 8, 10, 11, 18, 19])) {
                // Sometimes x2 for consumable items
                $amount = ($x2Chance > 0 && rand(1, 100) <= $x2Chance) ? 2 : 1;
            }

            $cards[$idx + 1] = [
                'rewardTypeId' => $typeId,
                'rewardAmount' => $amount,
            ];
        }
        return $cards;
    }

    public function awardCardReward($uid, $rewardTypeId, $rewardAmount = 1) {
        global $engine;
        $rewardAmount = max(1, intval($rewardAmount));
        $userRow = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        if (!$userRow) return;

        if ($rewardTypeId >= 1 && $rewardTypeId <= 12) {
            // Hero consumable & chest items (124 to 135)
            $itemId = $rewardTypeId + 123;
            $engine->item->add($uid, $itemId, $rewardAmount);
        } elseif ($rewardTypeId == 13) {
            // Extra adventure (Item 136 - Gizli macera)
            $engine->item->add($uid, 136, $rewardAmount);
        } elseif ($rewardTypeId == 14) {
            // Gold
            $newGold = intval($userRow['gold']) + $rewardAmount;
            $this->edit('gold', $newGold, $uid);
        } elseif ($rewardTypeId == 15) {
            // Silver
            $newSilver = intval($userRow['silver']) + $rewardAmount;
            $this->edit('silver', $newSilver, $uid);
        } elseif ($rewardTypeId == 16) {
            // Free play (bonus roll)
            query("UPDATE `{$engine->server->prefix}gamecard` SET `bonus_rolls` = `bonus_rolls` + ? WHERE `owner`=?", [$rewardAmount, $uid]);
        } elseif ($rewardTypeId >= 17 && $rewardTypeId <= 20) {
            // Hero instant/premium items (137 to 140)
            $itemId = $rewardTypeId + 120;
            $engine->item->add($uid, $itemId, $rewardAmount);
        }
    }

    public function gameCard() {
        return $this->generateCards();
    }

    public function selectCard($params) {
        global $engine;
    }

    public function voucher() {
        global $engine;
    }

}
