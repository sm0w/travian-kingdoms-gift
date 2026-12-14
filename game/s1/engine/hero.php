<?php

class Hero {

    public $adv_short = [6, 11];
    public $adv_long = [15, 21];

    /*
      Hero.STATUS_IDLE = 0;
      Hero.STATUS_RETURNING = 1;
      Hero.STATUS_TO_VILLAGE = 2;
      Hero.STATUS_TO_OASIS = 3;
      Hero.STATUS_TO_ADVENTURE = 4;
      Hero.STATUS_SUPPORTING = 5;
      Hero.STATUS_TRAPPED = 6;
      Hero.STATUS_DEAD = 7;
      Hero.STATUS_REVIVING = 8;
     */

    public function get($id = null, $head = true) {
        global $engine, $_hero_levels, $_hero_t1, $_hero_t2, $_hero_t3;

        $id === null ? $id = $_SESSION[$engine->server->prefix . 'uid'] : '';

        $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$hero) {
            $this->create();
            $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$id])->fetch(PDO::FETCH_ASSOC);
        }
        // Auto-complete revival if timer finished
        if (!empty($hero['dead']) && !empty($hero['revive']) && (int)$hero['revive'] <= time()) {
            query("UPDATE `{$engine->server->prefix}hero` SET `dead`=0, `revive`=0, `health`=100, `move`='' WHERE `owner`=?;", [$id]);
            if (!empty($hero['village'])) {
                $engine->unit->setUnit($hero['village'], 11, 1);
            }
            $hero['dead'] = 0;
            $hero['revive'] = 0;
            $hero['health'] = 100;
            $hero['move'] = '';
        }

        $status = 0;
        $destWid = '0';
        $untilTime = 0;
        $activeMove = query("SELECT m.* FROM `{$engine->server->prefix}troop_move` m INNER JOIN `{$engine->server->prefix}units` u ON m.`unit`=u.`id` WHERE m.`owner`=? AND u.`u11`>0 ORDER BY m.`id` DESC LIMIT 1", [$id])->fetch(PDO::FETCH_ASSOC);

        if ($hero['dead'] == 1) {
            if ($hero['revive'] != 0) {
                $status = 8;
                $untilTime = (int)$hero['revive'];
            } else {
                $status = 7;
            }
        } elseif ($activeMove) {
            $mType = (int)$activeMove['type'];
            $destWid = (string)$activeMove['to'];
            $untilTime = (int)$activeMove['end'];
            if ($mType === 20) {
                $status = 4;
            } elseif ($mType === 27 || $mType === 9 || $mType === 2) {
                $status = 1;
            } else {
                $wInfo = $engine->world->getMapDetail($activeMove['to']);
                $status = !empty($wInfo['isOasis']) ? 3 : 2;
            }
        } elseif ($hero['move'] == "5") {
            $status = 5;
        } else {
            // Check if trapped
            $trappedCheck = query("SELECT s.`id` FROM `{$engine->server->prefix}troop_stay` s INNER JOIN `{$engine->server->prefix}units` u ON s.`unit`=u.`id` WHERE s.`owner`=-1 AND u.`wid`=? AND u.`u11`>0 LIMIT 1", [$hero['village']])->fetch(PDO::FETCH_ASSOC);
            if ($trappedCheck) {
                $status = 6;
            }
        }

        $this->checkLevelUp($id, false);

        $playerRow = $engine->account->getById($id);
        $isRoman = ($playerRow && (int)($playerRow['tribe'] ?? 0) === 1);
        $baseStrength = $isRoman ? 400 : 320;
        $perPoint = $isRoman ? 100 : 80;
        $fightStrength = $baseStrength + ((int)($hero['power'] ?? 0) * $perPoint) + (int)($hero['itempower'] ?? 0);
        $isMovingBool = in_array((int)$status, [1, 2, 3, 4], true);

        $r = [
            'name' => 'Hero:' . $id,
            'data' => [
                'playerId' => $id,
                'villageId' => $hero['village'],
                'destVillageId' => $destWid,
                'status' => $status,
                'health' => ($status == 7 || $status == 8) ? 0 : round($hero['health']),
                'lastHealthTime' => $hero['lastupdate'],
                'baseRegenerationRate' => $hero['regen'] * $engine->server->speed_world,
                'regenerationRate' => $hero['regen'] * $engine->server->speed_world,
                'fightStrength' => $fightStrength,
                'fightStrengthPoints' => $hero['power'],
                'attBonusPoints' => $hero['atkBonus'],
                'defBonusPoints' => $hero['defBonus'],
                'resBonusPoints' => $hero['resBonus'],
                'resBonusType' => $hero['resType'],
                'freePoints' => $hero['point'],
                'speed' => $hero['speed'],
                'untilTime' => $untilTime > 0 ? $untilTime : $hero['revive'],
                'bonuses' => [],
                'maxScrollsPerDay' => $hero['max_scroll'],
                'scrollsUsedToday' => $hero['use_scroll'],
                'waterbucketUsedToday' => $hero['use_waterbucket'],
                'ointmentsUsedToday' => $hero['use_ointments'],
                'adventurePointCardUsedToday' => $hero['use_advcard'],
                'resourceChestsUsedToday' => $hero['use_reschest'],
                'cropChestsUsedToday' => $hero['use_cropchest'],
                'artworkUsedToday' => $hero['use_artwork'],
                'isMoving' => $isMovingBool,
                'adventurePoints' => $hero['advPoint'] - $hero['useAdvPoint'],
                'adventurePointTime' => $hero['advNext'],
                'xp' => $hero['xp'],
                'xpThisLevel' => !isset($_hero_levels[$hero['level'] - 1]) ? 0 : $_hero_levels[$hero['level'] - 1],
                'xpNextLevel' => !isset($_hero_levels[$hero['level']]) ? 247500000 : $_hero_levels[$hero['level']],
                'level' => $hero['level'],
                'levelUp' => $hero['levelUp'],
            ],
        ];

        if ($status == 7) {
            $player = $engine->account->getById($id);
            $cost = $_hero_t1;
            if ($player['tribe'] == 1) {
                $cost = $_hero_t1;
            } elseif ($player['tribe'] == 2) {
                $cost = $_hero_t2;
            } elseif ($player['tribe'] == 3) {
                $cost = $_hero_t3;
            }
            if ($hero['level'] > 74) {
                $cost = $cost[73];
            } else {
                $cost = $cost[$hero['level'] - 1];
            }

            $r['data']['reviveCosts'] = [
                1 => $cost['wood'],
                2 => $cost['clay'],
                3 => $cost['iron'],
                4 => $cost['crop'],
            ];
            $r['data']['reviveDuration'] = $cost['time'] / $engine->server->speed_world;
        } elseif ($status == 8) {
            //$r['data']['reviveDuration'] = $hero['revive'];
        }
        return ($head) ? $r : $r['data'];
    }

    public function revive($id, $wid) {
        global $engine, $_hero_t1, $_hero_t2, $_hero_t3;
        $error = [];

        $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$id])->fetch(PDO::FETCH_ASSOC);
        $player = $engine->account->getById($id);
        $cost = $_hero_t1;
        if ($player['tribe'] == 1) {
            $cost = $_hero_t1;
        } elseif ($player['tribe'] == 2) {
            $cost = $_hero_t2;
        } elseif ($player['tribe'] == 3) {
            $cost = $_hero_t3;
        }
        if ($hero['level'] > 74) {
            $cost = $cost[74 - 1];
        } else {
            $cost = $cost[$hero['level'] - 1];
        }
        $finish = time() + $cost['time'] / $engine->server->speed_world;

        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?;", [$wid])->fetch(PDO::FETCH_ASSOC);
        if (($v['wood'] - $cost['wood'] >= 0) && ($v['clay'] - $cost['clay'] >= 0) && ($v['iron'] - $cost['iron'] >= 0) && ($v['crop'] - $cost['crop'] >= 0)) {
            query("UPDATE `{$engine->server->prefix}hero` SET `revive`=?,`village`=? WHERE `owner`=?;", [$finish, $wid, $id]);
            query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`-?,`clay`=`clay`-?,`iron`=`iron`-?,`crop`=`crop`-? WHERE `wid`=?", array($cost['wood'], $cost['clay'], $cost['iron'], $cost['crop'], $wid));
            //$engine->auto->emitCache($hero['']);
        } else {
            $error = [];
        }
        return [
            "cache" => [
                $this->get($id),
                $engine->village->get($wid),
            ],
            "error" => $error,
        ];
    }

    public function create() {
        global $engine;
        $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$_SESSION[$engine->server->prefix . 'uid']])->rowCount();
        if ($hero < 1) {
            $v = query("SELECT wid FROM `{$engine->server->prefix}village` WHERE `owner`=?;", [$_SESSION[$engine->server->prefix . 'uid']])->fetch(PDO::FETCH_ASSOC);
            $wid = !empty($v['wid']) ? $v['wid'] : (isset($_COOKIE['village']) ? $_COOKIE['village'] : 0);
            $short = rand($this->adv_short[0], $this->adv_short[1]);
            $long = rand($this->adv_long[0], $this->adv_long[1]);
            query("INSERT INTO `{$engine->server->prefix}hero` (`owner`,`village`,`advShort`,`advLong`) VALUES (?,?,?,?);", [$_SESSION[$engine->server->prefix . 'uid'], $wid, $short, $long]);
        }
    }

    public function addAttr($param) {
        global $engine;
        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
        if ($uid <= 0) {
            return false;
        }
        $hero = query("SELECT `point`, `resType` FROM `{$engine->server->prefix}hero` WHERE `owner`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        if (!$hero) {
            return false;
        }
        $att = max(0, (int)($param['attBonusPoints'] ?? 0));
        $def = max(0, (int)($param['defBonusPoints'] ?? 0));
        $str = max(0, (int)($param['fightStrengthPoints'] ?? 0));
        $res = max(0, (int)($param['resBonusPoints'] ?? 0));
        $resType = isset($param['resBonusType']) ? (int)$param['resBonusType'] : (int)$hero['resType'];
        if (!in_array($resType, [0, 1, 2, 3, 4], true)) {
            $resType = 0;
        }
        $use = $att + $def + $str + $res;
        if ($use > (int)$hero['point']) {
            return false;
        }
        query("UPDATE `{$engine->server->prefix}hero` SET `point`=`point`-?,`atkBonus`=`atkBonus`+?,`defBonus`=`defBonus`+?,`power`=`power`+?,`resBonus`=`resBonus`+?,`resType`=? WHERE `owner`=?", [$use, $att, $def, $str, $res, $resType, $uid]);
        return true;
    }

    public function getFace($id, $aid = null) {
        global $engine;

        if ($aid === null) {
            $aid = $engine->account->getById($id, 'avatar');
        }

        $avt = query("SELECT * FROM `global_avatar` WHERE `id`=?", array($aid))->fetch(PDO::FETCH_ASSOC);
        if (!$avt) {
            $avt = [
                'gender' => 0,
                'hairColor' => 0,
                'beard' => 0,
                'ear' => 0,
                'eye' => 0,
                'eyebrow' => 0,
                'hair' => 0,
                'mouth' => 0,
                'nose' => 0,
            ];
        } else {
            $avt['gender'] = (isset($avt['gender']) && $avt['gender'] !== null) ? (int)$avt['gender'] : 0;
            $avt['hairColor'] = (isset($avt['hairColor']) && $avt['hairColor'] !== null) ? (int)$avt['hairColor'] : 0;
            $avt['beard'] = (isset($avt['beard']) && $avt['beard'] !== null) ? (int)$avt['beard'] : 0;
            $avt['ear'] = (isset($avt['ear']) && $avt['ear'] !== null) ? (int)$avt['ear'] : 0;
            $avt['eye'] = (isset($avt['eye']) && $avt['eye'] !== null) ? (int)$avt['eye'] : 0;
            $avt['eyebrow'] = (isset($avt['eyebrow']) && $avt['eyebrow'] !== null) ? (int)$avt['eyebrow'] : 0;
            $avt['hair'] = (isset($avt['hair']) && $avt['hair'] !== null) ? (int)$avt['hair'] : 0;
            $avt['mouth'] = (isset($avt['mouth']) && $avt['mouth'] !== null) ? (int)$avt['mouth'] : 0;
            $avt['nose'] = (isset($avt['nose']) && $avt['nose'] !== null) ? (int)$avt['nose'] : 0;
        }

        $r = array(
            'name' => 'HeroFace:' . $id,
            'data' => array(
                'playerId' => $id,
                'gender' => (int)$avt['gender'],
                'hairColor' => (int)$avt['hairColor'],
                'face' => array(
                    'beard' => (int)$avt['beard'],
                    'ear' => (int)$avt['ear'],
                    'eye' => (int)$avt['eye'],
                    'eyebrow' => (int)$avt['eyebrow'],
                    'hair' => (int)$avt['hair'],
                    'mouth' => (int)$avt['mouth'],
                    'nose' => (int)$avt['nose'],
                ),
            )
        );
        return $r;
    }

    public function saveFace($aid, $param) {
        global $engine;

        query("UPDATE `global_avatar` SET `gender`=?,`hairColor`=?,`beard`=?,`ear`=?,`eye`=?,`eyebrow`=?,`hair`=?,`mouth`=?,`nose`=? WHERE `id`=?", array($param['gender'], $param['hairColor'], (isset($param['face']['beard']) ? $param['face']['beard'] : 0), $param['face']['ear'], $param['face']['eye'], $param['face']['eyebrow'], $param['face']['hair'], $param['face']['mouth'], $param['face']['nose'], $aid));
    }

    public function sendAdventure($short = true) {
        global $engine;

        $uid = $_SESSION[$engine->server->prefix . 'uid'];
        $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);
        $v = query("SELECT wid FROM `{$engine->server->prefix}village` WHERE `owner`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);
        $vVillage = (!empty($hero['village']) && query("SELECT wid FROM `{$engine->server->prefix}village` WHERE `wid`=?;", [$hero['village']])->rowCount() > 0) ? $hero['village'] : (!empty($v['wid']) ? $v['wid'] : 0);
        if ($hero['village'] != $vVillage && $vVillage != 0) {
            query("UPDATE `{$engine->server->prefix}hero` SET `village`=? WHERE `owner`=?;", [$vVillage, $uid]);
            $hero['village'] = $vVillage;
        }

        $advDuration = $short ? $hero['advShort'] : $hero['advLong'];
        if (empty($advDuration) || !is_numeric($advDuration) || (int)$advDuration <= 0) {
            $shortVal = rand($this->adv_short[0], $this->adv_short[1]);
            $longVal = rand($this->adv_long[0], $this->adv_long[1]);
            query("UPDATE `{$engine->server->prefix}hero` SET `advShort`=?,`advLong`=? WHERE `owner`=?", [$shortVal, $longVal, $uid]);
            $advDuration = $short ? $shortVal : $longVal;
        }

        $engine->move->send($hero['village'], (int)$advDuration, 20, '', '', [11 => 1]);
        query("UPDATE `{$engine->server->prefix}hero` SET `move`=? WHERE `owner`=?;", [20, $uid]);
        $engine->unit->setUnit($hero['village'], '11', 0);

        $r = [
            $engine->unit->getStay($hero['village']),
            $engine->move->get($hero['village']),
        ];

        return $r;
    }

    public function isHome($uid = null) {
        global $engine;
        $uid === null ? $uid = $_SESSION[$engine->server->prefix . 'uid'] : '';
        $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);
        if ($hero['move'] == '')
            return true;
        else
            return false;
    }

    public function checkLevelUp($uid, $send = true, $dead = false) {
        global $engine, $_hero_levels;

        $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);
        (!$hero) ? $hero = ['level' => 0, 'xp' => 0] : false;
        $nextXpLevel = $_hero_levels[$hero['level']];
        if ($hero['xp'] >= $nextXpLevel) {
            $levelup = 0;
            do {
                $levelup++;
                $nextXpLevel = $_hero_levels[$hero['level'] + $levelup];
            } while ($hero['xp'] >= $nextXpLevel);

            $new_level = $hero['level'] + $levelup;
            $point = $levelup * 4;
            query("UPDATE `{$engine->server->prefix}hero` SET `level`=?,`levelUp`=?,`point`=`point`+?,`health`=? WHERE `owner`=?;", [$new_level, $levelup, $point, ($dead) ? 0 : 100, $uid]);
            ($send) ? $engine->auto->emitCache($uid, $this->get($uid)) : '';
        }
    }

    public function randomReward($hero, $long = false) {
        global $engine;

        $rulesCfg = class_exists('GameRulesConfig') ? GameRulesConfig::get($engine->server->prefix) : [];
        $advCfg = $rulesCfg['adventure'] ?? [];
        $wRes = max(0, (int)($advCfg['res_weight'] ?? 2));
        $wItem = max(0, (int)($advCfg['item_weight'] ?? 3));
        $wNothing = max(0, (int)($advCfg['nothing_weight'] ?? 1));
        $totalW = $wRes + $wItem + $wNothing;
        if ($totalW <= 0) {
            $wRes = 2; $wItem = 3; $wNothing = 1; $totalW = 6;
        }
        $roll = rand(1, $totalW);
        $resMult = max(0.1, (float)($advCfg['res_mult'] ?? 1.0));
        $maxTier = max(1, min(3, (int)($rulesCfg['force_tier_unlocked'] ?? 3)));
        $r = [];

        if ($roll <= $wRes) {
            $lvlF = ($hero['level'] == 0 ? 0.75 : $hero['level']) * $resMult;
            $res = [
                'type' => 3,
                'subType' => null,
                'amount' => [
                    1 => (int)round(rand(1000, 2000) * $lvlF),
                    2 => (int)round(rand(1000, 2000) * $lvlF),
                    3 => (int)round(rand(1000, 2000) * $lvlF),
                    4 => (int)round(rand(1000, 2000) * $lvlF),
                ]
            ];
            array_push($r, $res);
        } elseif ($roll <= ($wRes + $wItem)) {
            $type = rand(1, 142);
            if ($maxTier < 3 && method_exists($engine->item, 'getItemTier')) {
                $tries = 0;
                while ($engine->item->getItemTier($type) > $maxTier && $tries < 15) {
                    $type = rand(1, 142);
                    $tries++;
                }
            }
            $item = [
                'type' => 2,
                'subType' => $type,
                'amount' => 1
            ];
            array_push($r, $item);
            $engine->item->add($hero['owner'], $type, 1);
        }

        if ($long) {
            $r = array_merge($r, $this->randomReward($hero, false));
        }

        return $r;
    }

}
