<?php

class Ranking {

    public function getWorldStats() {
        global $engine;
        $prefix = $engine->server->prefix;
        $now = time();

        $registered = (int)query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `tribe` IN (1,2,3)")->fetchColumn();
        $active = (int)query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `tribe` IN (1,2,3) AND (`online`=1 OR CAST(`lastLogin` AS UNSIGNED) >= ?)", array($now - 7 * 86400))->fetchColumn();
        $online = (int)query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `tribe` IN (1,2,3) AND (`online`=1 OR CAST(`lastLogin` AS UNSIGNED) >= ?)", array($now - 900))->fetchColumn();

        $kings = (int)query("SELECT COUNT(*) FROM `{$prefix}kingdom`")->fetchColumn();
        $dukes = (int)query("SELECT SUM((CASE WHEN CAST(`duke1` AS UNSIGNED) > 0 THEN 1 ELSE 0 END) + (CASE WHEN CAST(`duke2` AS UNSIGNED) > 0 THEN 1 ELSE 0 END) + (CASE WHEN CAST(`duke3` AS UNSIGNED) > 0 THEN 1 ELSE 0 END) + (CASE WHEN CAST(`duke4` AS UNSIGNED) > 0 THEN 1 ELSE 0 END)) FROM `{$prefix}kingdom`")->fetchColumn();
        $governors = max(0, $registered - $kings - $dukes);

        $tribes = array();
        $troops = array();
        foreach (array(1, 2, 3) as $tid) {
            $tribes[(string)$tid] = (int)query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `tribe`=?", array($tid))->fetchColumn();
            $trow = query(
                "SELECT COALESCE(SUM(un.`u1`),0) AS u1, COALESCE(SUM(un.`u2`),0) AS u2, COALESCE(SUM(un.`u3`),0) AS u3, COALESCE(SUM(un.`u4`),0) AS u4, COALESCE(SUM(un.`u5`),0) AS u5, COALESCE(SUM(un.`u6`),0) AS u6, COALESCE(SUM(un.`u7`),0) AS u7, COALESCE(SUM(un.`u8`),0) AS u8, COALESCE(SUM(un.`u9`),0) AS u9, COALESCE(SUM(un.`u10`),0) AS u10 "
                . "FROM `{$prefix}units` un "
                . "INNER JOIN `{$prefix}village` v ON un.`wid` = v.`wid` "
                . "INNER JOIN `{$prefix}user` u ON v.`owner` = u.`uid` "
                . "WHERE u.`tribe`=?",
                array($tid)
            )->fetch(PDO::FETCH_ASSOC);
            $troops[(string)$tid] = array();
            for ($i = 1; $i <= 10; $i++) {
                $troops[(string)$tid][(string)$i] = (int)($trow['u' . $i] ?? 0);
            }
        }

        $startTime = (int)($engine->server->start ?: $now);
        $speedWorld = max(1, (int)($engine->server->speed_world ?? 1));
        $wwSpawnAt = (int)($engine->server->ww_spawn_at ?? 0);
        $wwSpawnDays = (int)($engine->server->ww_spawn_days ?? 0);
        $wondersTime = ($wwSpawnAt >= $startTime && $wwSpawnAt > 0)
            ? $wwSpawnAt
            : ($startTime + ($wwSpawnDays > 0 ? $wwSpawnDays : 111) * 86400);

        $rulesCfg = class_exists('GameRulesConfig') ? GameRulesConfig::get($prefix) : [];
        $cfgT2 = (int)($rulesCfg['tier2_days'] ?? 0);
        $cfgT3 = (int)($rulesCfg['tier3_days'] ?? 0);
        if ($cfgT2 > 0) {
            $tier2Time = $startTime + ($cfgT2 * 86400);
        } elseif ($wwSpawnDays > 0 && $wwSpawnDays < 30) {
            $tier2Time = $startTime + max(1, (int)round($wwSpawnDays * 86400 * 0.35));
        } else {
            $tier2Days = ($speedWorld >= 3) ? 14 : 40;
            $tier2Time = $startTime + ($tier2Days * 86400);
        }

        if ($cfgT3 > 0) {
            $tier3Time = $startTime + ($cfgT3 * 86400);
        } elseif ($wwSpawnDays > 0 && $wwSpawnDays < 30) {
            $tier3Time = $startTime + max(2, (int)round($wwSpawnDays * 86400 * 0.70));
        } else {
            $tier3Days = ($speedWorld >= 3) ? 27 : 80;
            $tier3Time = $startTime + ($tier3Days * 86400);
        }

        $r = array(
            "players" => array(
                "registered" => $registered,
                "active" => $active,
                "online" => $online,
            ),
            "kingdoms" => array(
                "kings" => $kings,
                "vicekings" => 0,
                "dukes" => $dukes,
                "governors" => $governors,
            ),
            "tribes" => $tribes,
            "world" => array(
                "startTime" => $startTime,
                "speed" => $speedWorld,
                "speedTroops" => (int)$engine->server->speed_unit,
                "tier2Time" => $tier2Time,
                "tier3Time" => $tier3Time,
                "wondersTime" => $wondersTime,
            ),
            "troops" => $troops,
        );
        return $r;
    }

    public function getKingdomStats($kid) {
        global $engine;

        $k = $engine->kingdom->get($kid);
        $kr = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$kid])->fetch(PDO::FETCH_ASSOC);

        $us = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `kingdom`=?;", [$kid])->fetchAll(PDO::FETCH_ASSOC);
        $vc = 0;
        foreach ($us as $u) {
            $v = $engine->village->getAll($u['uid']);
            $vc += count($v);
        }

        $wwLvl = false;
        $wwRow = query("SELECT MAX(f.`level`) AS max_ww FROM `{$engine->server->prefix}field` f INNER JOIN `{$engine->server->prefix}village` v ON f.`wid`=v.`wid` INNER JOIN `{$engine->server->prefix}user` u ON v.`owner`=u.`uid` WHERE f.`type`=40 AND u.`kingdom`=? AND u.`uid`<>3;", [$kid])->fetch(PDO::FETCH_ASSOC);
        if ($wwRow && $wwRow['max_ww'] !== null) {
            $wwLvl = (int)$wwRow['max_ww'];
        }

        $r = [
            "kingId" => $kid,
            "kingName" => $k['tag'],
            "members" => count($k['members']),
            "rank" => false,
            "treasures" => false,
            "victoryPoints" => $kr['vca'] == 0 ? false : $kr['vca'],
            "villages" => $vc,
            "worldWonderLvl" => $wwLvl,
        ];
        return $r;
    }

    public function allUser() {
        global $engine;

        $r = query("SELECT * FROM `{$engine->server->prefix}user`")->rowCount();
        return $r;
    }

    public function getUserRank($uid = null) {
        global $engine;
        $uid === null ? $uid = $_SESSION[$engine->server->prefix . 'uid'] : false;
        
        return $this->getRank([
            "rankingType"=>"ranking_Player",
            "rankingSubtype" => "population",
            "id" => $uid,
        ])['rank'];
    }

    public function getRank($params) {
        global $engine;
        $rank = 0;
        $all = 0;
        if ($params['rankingType'] == "ranking_Player") {
            $us = query("SELECT `{$engine->server->prefix}user`.`uid` `uid`,`{$engine->server->prefix}user`.`username` `username`, (SELECT SUM( `{$engine->server->prefix}village`.`pop` ) FROM `{$engine->server->prefix}village` WHERE `{$engine->server->prefix}village`.`owner` = `uid`)`totalpop` FROM `{$engine->server->prefix}user` WHERE `{$engine->server->prefix}user`.`uid` > 100 AND `{$engine->server->prefix}user`.`tutorial` >= 0 ORDER BY `totalpop` DESC, `uid` ASC")->fetchAll(PDO::FETCH_ASSOC);
            $all = count($us);
            foreach ($us as $u) {
                $rank += 1;
                if ($u['uid'] == $params['id']) {
                    break;
                }
            }
        } elseif ($params['rankingType'] == "ranking_Kingdom") {
            $ks = query("SELECT *,(SELECT COUNT(*) FROM `{$engine->server->prefix}user` WHERE `{$engine->server->prefix}user`.`kingdom`=`{$engine->server->prefix}kingdom`.`id`) AS `memcount` ,(SELECT SUM((SELECT SUM(`{$engine->server->prefix}village`.`pop`) FROM `{$engine->server->prefix}village` WHERE `{$engine->server->prefix}village`.owner=`{$engine->server->prefix}user`.`uid`)) FROM `{$engine->server->prefix}user` WHERE `{$engine->server->prefix}kingdom`.`id`=`{$engine->server->prefix}user`.`kingdom`) AS `totalpop` FROM `{$engine->server->prefix}kingdom` ORDER BY `totalpop` DESC, `id` ASC")->fetchAll(PDO::FETCH_ASSOC);
            $all = count($ks);
            foreach ($ks as $k) {
                $rank += 1;
                if ($k['uid'] == $params['id']) {
                    break;
                }
            }
        } elseif ($params['rankingType'] == "ranking_Villages") {
            $vs = query("SELECT * FROM `{$engine->server->prefix}village`")->fetchAll(PDO::FETCH_ASSOC);
            $all = count($vs);
            foreach ($vs as $v) {
                $rank += 1;
                if ($v['uid'] == $params['id']) {
                    break;
                }
            }
        }
        return ['rank' => $rank, 'all' => $all];
    }

    public function getRanking($params) {
        global $engine;
        $r = [];
        $perpage = 10;

        if ($params['rankingType'] == "ranking_Player") {
            $us = query("SELECT `{$engine->server->prefix}user`.`uid` `uid`,`{$engine->server->prefix}user`.`username` `username`, (SELECT SUM( `{$engine->server->prefix}village`.`pop`) FROM `{$engine->server->prefix}village` WHERE `{$engine->server->prefix}village`.`owner` = `uid`) `totalpop` FROM `{$engine->server->prefix}user` WHERE `{$engine->server->prefix}user`.`uid` > 100  AND `{$engine->server->prefix}user`.`tutorial` >= 0 ORDER BY `totalpop` DESC, `uid` ASC LIMIT {$params['start']},{$params['end']}")->fetchAll(PDO::FETCH_ASSOC);
            $rank = 0;
            if ($params['rankingSubtype'] == "population") {
                foreach ($us as $u) {
                    $ud = $engine->account->getById($u['uid']);
                    $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$u['kingdom']])->fetch(PDO::FETCH_ASSOC);
                    $v = count($engine->village->getAll($u['uid']));
                    $r[] = [
                        'rank' => $rank,
                        'playerId' => $ud['uid'],
                        'playerName' => $ud['username'],
                        'kingdomId' => $ud['kingdom'],
                        'kingdomTag' => $k['tag'],
                        'tribeId' => $ud['tribe'],
                        'village' => $v,
                        'points' => $u['totalpop'],
                        'population' => $u['totalpop'],
                        'stars' => $engine->account->getPrestige($u['uid'], true),
                    ];
                    $rank++;
                }
            } elseif ($params['rankingSubtype'] == "offPoints") {
                foreach ($us as $u) {
                    $ud = $engine->account->getById($u['uid']);
                    $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$u['kingdom']])->fetch(PDO::FETCH_ASSOC);
                    $v = count($engine->village->getAll($u['uid']));
                    $r[] = [
                        'rank' => $rank,
                        'playerId' => $ud['uid'],
                        'playerName' => $ud['username'],
                        'kingdomId' => $ud['kingdom'],
                        'kingdomTag' => $k['tag'],
                        'tribeId' => $ud['tribe'],
                        'village' => $v,
                        'points' => $ud['attp'],
                        'population' => $u['totalpop'],
                        'stars' => $engine->account->getPrestige($u['uid'], true),
                    ];
                    $rank++;
                }
            } elseif ($params['rankingSubtype'] == "deffPoints") {
                foreach ($us as $u) {
                    $ud = $engine->account->getById($u['uid']);
                    $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$u['kingdom']])->fetch(PDO::FETCH_ASSOC);
                    $v = count($engine->village->getAll($u['uid']));
                    $r[] = [
                        'rank' => $rank,
                        'playerId' => $ud['uid'],
                        'playerName' => $ud['username'],
                        'kingdomId' => $ud['kingdom'],
                        'kingdomTag' => $k['tag'],
                        'tribeId' => $ud['tribe'],
                        'village' => $v,
                        'points' => $ud['defp'],
                        'population' => $u['totalpop'],
                        'stars' => $engine->account->getPrestige($u['uid'], true),
                    ];
                    $rank++;
                }
            } elseif ($params['rankingSubtype'] == "heroes") {
                foreach ($us as $u) {
                    $ud = $engine->account->getById($u['uid']);
                    $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$u['kingdom']])->fetch(PDO::FETCH_ASSOC);
                    $h = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=?;", [$u['uid']])->fetch(PDO::FETCH_ASSOC);
                    $r[] = [
                        'rank' => $rank,
                        'playerId' => $ud['uid'],
                        'playerName' => $ud['username'],
                        'kingdomId' => $ud['kingdom'],
                        'kingdomTag' => $k['tag'],
                        'tribeId' => $ud['tribe'],
                        'level' => $h['level'],
                        'points' => $h['xp'],
                        'population' => $u['totalpop'],
                        'stars' => $engine->account->getPrestige($u['uid'], true),
                    ];
                    $rank++;
                }
            } elseif ($params['rankingSubtype'] == "fireworks") {
                $fwRows = [];
                try {
                    $fwRows = query("SELECT m.uid, CAST(m.meta_val AS UNSIGNED) AS fw_pts, u.username, u.kingdom, u.tribe FROM `{$engine->server->prefix}player_meta` m INNER JOIN `{$engine->server->prefix}user` u ON u.uid=m.uid WHERE m.meta_key='fireworks_sent' ORDER BY fw_pts DESC, m.uid ASC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
                } catch (Throwable $e) {}
                $fwRank = 1;
                foreach ($fwRows as $fw) {
                    $kTag = '';
                    if (!empty($fw['kingdom'])) {
                        $kTag = (string)query("SELECT `tag` FROM `{$engine->server->prefix}kingdom` WHERE `id`=? LIMIT 1", [(int)$fw['kingdom']])->fetchColumn();
                    }
                    $r[] = [
                        'rank' => $fwRank++,
                        'playerId' => (int)$fw['uid'],
                        'playerName' => $fw['username'],
                        'kingdomId' => (int)($fw['kingdom'] ?? 0),
                        'kingdomTag' => $kTag,
                        'tribeId' => (int)($fw['tribe'] ?? 1),
                        'points' => (int)$fw['fw_pts'],
                        'stars' => $engine->account->getPrestige((int)$fw['uid'], true),
                    ];
                }
            }
        } elseif ($params['rankingType'] == "ranking_Kingdom") {
            $ks = query("SELECT *,(SELECT COUNT(*) FROM `{$engine->server->prefix}user` WHERE `{$engine->server->prefix}user`.`kingdom`=`{$engine->server->prefix}kingdom`.`id`) AS `memcount` ,(SELECT SUM((SELECT SUM(`{$engine->server->prefix}village`.`pop`) FROM `{$engine->server->prefix}village` WHERE `{$engine->server->prefix}village`.owner=`{$engine->server->prefix}user`.`uid`)) FROM `{$engine->server->prefix}user` WHERE `{$engine->server->prefix}kingdom`.`id`=`{$engine->server->prefix}user`.`kingdom`) AS `totalpop` FROM `{$engine->server->prefix}kingdom` ORDER BY `totalpop` DESC, `id` ASC LIMIT {$params['start']},{$params['end']}")->fetchAll(PDO::FETCH_ASSOC);
            $rank = 0;
            foreach ($ks as $k) {
                $r[] = [
                    'rank' => $rank,
                    'kingdomId' => $k['id'],
                    'name' => $k['tag'],
                    'playerId' => $ud['kingdom'],
                    'membersCount' => $k['memcount'],
                    'village' => 0,
                    'points' => $k['totalpop'],
                    'victoryPointsLastWeek' => 0,
                    'treasuresCurrent' => 0,
                    'treasuresLatestWeek' => 0,
                ];
                $rank++;
            }
        } elseif ($params['rankingType'] == "ranking_Village") {
            $vs = query("SELECT * FROM `{$engine->server->prefix}village` LIMIT {$params['start']},{$params['end']}")->fetchAll(PDO::FETCH_ASSOC);
            $rank = 0;
            foreach ($vs as $v) {
                $ud = $engine->account->getById($v['owner']);
                $r[] = [
                    'rank' => $rank,
                    'kingdomId' => $ud['kingdom'],
                    'name' => $v['name'],
                    'playerId' => $ud['uid'],
                    'playerName' => $ud['username'],
                    'points' => $v['pop'],
                    'coordinates' => [
                        'x' => $engine->world->id2xy($v['wid'])[0],
                        'y' => $engine->world->id2xy($v['wid'])[1],
                    ],
                    'tribeId' => $ud['tribe'],
                    'villageId' => $v['wid'],
                    'villageType' => 3,
                    'isActive' => true,
                ];
                $rank++;
            }
        } elseif ($params['rankingType'] == "ranking_WorldWonder" || $params['rankingType'] == "worldWonder") {
            $start = isset($params['start']) ? max(0, (int)$params['start']) : 0;
            $end = isset($params['end']) ? max(1, (int)$params['end']) : 20;
            $wws = query("SELECT f.`wid`, f.`level`, v.`vname`, v.`owner`, u.`username`, u.`kingdom`, u.`tribe`, COALESCE(k.`tag`, '') AS `ktag` FROM `{$engine->server->prefix}field` f INNER JOIN `{$engine->server->prefix}village` v ON f.`wid`=v.`wid` LEFT JOIN `{$engine->server->prefix}user` u ON v.`owner`=u.`uid` LEFT JOIN `{$engine->server->prefix}kingdom` k ON u.`kingdom`=k.`id` WHERE f.`type`=40 ORDER BY f.`level` DESC, f.`wid` ASC LIMIT {$start},{$end}")->fetchAll(PDO::FETCH_ASSOC);
            $rank = $start;
            foreach ($wws as $w) {
                $xy = $engine->world->id2xy($w['wid']);
                $r[] = [
                    'rank' => $rank,
                    'villageId' => (int)$w['wid'],
                    'name' => $w['vname'],
                    'playerId' => (int)$w['owner'],
                    'playerName' => $w['username'] ?: 'Natarlar',
                    'kingdomId' => (int)($w['kingdom'] ?? 0),
                    'kingdomTag' => $w['ktag'] ?? '',
                    'tribeId' => (int)($w['tribe'] ?? 5),
                    'level' => (int)$w['level'],
                    'points' => (int)$w['level'],
                    'coordinates' => ['x' => $xy[0], 'y' => $xy[1]],
                ];
                $rank++;
            }
        }
        return $r;
    }

    public function getWorldEndStats() {
        global $engine;
        $prefix = $engine->server->prefix;
        $uid = isset($_SESSION[$prefix . 'uid']) ? (int)$_SESSION[$prefix . 'uid'] : 0;

        $popTop = $this->getRanking(['rankingType' => 'ranking_Player', 'rankingSubtype' => 'population', 'start' => 0, 'end' => 3]);
        $offTop = $this->getRanking(['rankingType' => 'ranking_Player', 'rankingSubtype' => 'offPoints', 'start' => 0, 'end' => 3]);
        $defTop = $this->getRanking(['rankingType' => 'ranking_Player', 'rankingSubtype' => 'deffPoints', 'start' => 0, 'end' => 3]);
        $heroTop = $this->getRanking(['rankingType' => 'ranking_Player', 'rankingSubtype' => 'heroes', 'start' => 0, 'end' => 3]);

        $kdPopTop = $this->getRanking(['rankingType' => 'ranking_Kingdom', 'rankingSubtype' => 'population', 'start' => 0, 'end' => 3]);

        $vpKingdoms = [];
        try {
            $kRows = query("SELECT `id`, `tag`, `vca` FROM `{$prefix}kingdom` ORDER BY `vca` DESC, `id` ASC LIMIT 20")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($kRows as $kr) {
                $mRows = query("SELECT `uid` AS `playerId`, `username` AS `name`, `tribe` AS `tribeId` FROM `{$prefix}user` WHERE `kingdom`=?", [$kr['id']])->fetchAll(PDO::FETCH_ASSOC);
                $vpKingdoms[] = [
                    'kingdomId' => (int)$kr['id'],
                    'name' => $kr['tag'],
                    'victoryPoints' => (int)($kr['vca'] ?? 0),
                    'members' => $mRows ?: [],
                ];
            }
        } catch (Throwable $e) {}

        $ownPop = $this->getRank(['rankingType' => 'ranking_Player', 'rankingSubtype' => 'population', 'id' => $uid]);
        $ownOff = $this->getRank(['rankingType' => 'ranking_Player', 'rankingSubtype' => 'offPoints', 'id' => $uid]);
        $ownDef = $this->getRank(['rankingType' => 'ranking_Player', 'rankingSubtype' => 'deffPoints', 'id' => $uid]);
        $ownHero = $this->getRank(['rankingType' => 'ranking_Player', 'rankingSubtype' => 'heroes', 'id' => $uid]);

        return [
            'victoryPoints' => $vpKingdoms,
            'players' => [
                'top3' => [
                    'population' => $popTop,
                    'offPoints' => $offTop,
                    'deffPoints' => $defTop,
                    'heroes' => $heroTop,
                ],
                'own' => [
                    'population' => $ownPop['rank'] ?? 0,
                    'offPoints' => $ownOff['rank'] ?? 0,
                    'deffPoints' => $ownDef['rank'] ?? 0,
                    'heroes' => $ownHero['rank'] ?? 0,
                ],
            ],
            'kingdoms' => [
                'top3' => [
                    'treasures' => $kdPopTop,
                    'population' => $kdPopTop,
                    'size' => $kdPopTop,
                ],
                'own' => [
                    'treasures' => 0,
                    'population' => 0,
                    'size' => 0,
                ],
            ],
            'prestige' => [
                'attackerPrestige' => 0,
                'defenderPrestige' => 0,
                'populationPrestige' => 0,
                'kingdomPrestige' => 0,
                'weeklyPrestige' => 1,
                'wwPrestige' => 0,
                'serverName' => $engine->server->name ?? 'Server 1',
            ],
        ];
    }

    public function getWeeklyTop($targetId, $rankingType = "ranking_Player") {
        global $engine;

        if ($rankingType == "ranking_Kingdom") {
            $ks = query("SELECT `id`, `tag`, (SELECT COALESCE(SUM(`attp`), 0) FROM `{$engine->server->prefix}user` WHERE `kingdom`=`{$engine->server->prefix}kingdom`.`id`) AS `attp`, (SELECT COALESCE(SUM(`defp`), 0) FROM `{$engine->server->prefix}user` WHERE `kingdom`=`{$engine->server->prefix}kingdom`.`id`) AS `defp`, (SELECT COALESCE(SUM((SELECT COALESCE(SUM(`pop`), 0) FROM `{$engine->server->prefix}village` WHERE `owner`=`{$engine->server->prefix}user`.`uid`)), 0) FROM `{$engine->server->prefix}user` WHERE `kingdom`=`{$engine->server->prefix}kingdom`.`id`) AS `totalpop` FROM `{$engine->server->prefix}kingdom`")->fetchAll(PDO::FETCH_ASSOC);

            usort($ks, function($a, $b) { return $b['attp'] - $a['attp']; });
            $topAtk = [];
            $rank = 1;
            foreach (array_slice($ks, 0, 10) as $k) {
                $topAtk[] = ["rank" => $rank++, "name" => $k['tag'], "points" => intval($k['attp']), "id" => $k['id']];
            }

            usort($ks, function($a, $b) { return $b['defp'] - $a['defp']; });
            $topDef = [];
            $rank = 1;
            foreach (array_slice($ks, 0, 10) as $k) {
                $topDef[] = ["rank" => $rank++, "name" => $k['tag'], "points" => intval($k['defp']), "id" => $k['id']];
            }

            usort($ks, function($a, $b) { return $b['totalpop'] - $a['totalpop']; });
            $topClimb = [];
            $rank = 1;
            foreach (array_slice($ks, 0, 10) as $k) {
                $topClimb[] = ["rank" => $rank++, "name" => $k['tag'], "points" => intval($k['totalpop']), "id" => $k['id']];
            }

            return [
                "top10Attacker" => $topAtk,
                "top10Climber" => $topClimb,
                "top10Defender" => $topDef,
                "top10Robber" => $topAtk,
                "top10Attacker_ranking_Kingdom" => $topAtk ? $topAtk[0] : null,
                "top10Climber_ranking_Kingdom" => $topClimb ? $topClimb[0] : null,
                "top10Defender_ranking_Kingdom" => $topDef ? $topDef[0] : null,
                "top10Robber_ranking_Kingdom" => $topAtk ? $topAtk[0] : null,
            ];
        } else {
            $us = query("SELECT `uid`, `username`, `attp`, `defp`, (SELECT COALESCE(SUM(`pop`), 0) FROM `{$engine->server->prefix}village` WHERE `owner`=`{$engine->server->prefix}user`.`uid`) AS `totalpop` FROM `{$engine->server->prefix}user` WHERE `uid` > 100")->fetchAll(PDO::FETCH_ASSOC);

            usort($us, function($a, $b) { return $b['attp'] - $a['attp']; });
            $topAtk = [];
            $rank = 1;
            foreach (array_slice($us, 0, 10) as $u) {
                $topAtk[] = ["rank" => $rank++, "name" => $u['username'], "points" => intval($u['attp']), "id" => $u['uid']];
            }

            usort($us, function($a, $b) { return $b['defp'] - $a['defp']; });
            $topDef = [];
            $rank = 1;
            foreach (array_slice($us, 0, 10) as $u) {
                $topDef[] = ["rank" => $rank++, "name" => $u['username'], "points" => intval($u['defp']), "id" => $u['uid']];
            }

            usort($us, function($a, $b) { return $b['totalpop'] - $a['totalpop']; });
            $topClimb = [];
            $rank = 1;
            foreach (array_slice($us, 0, 10) as $u) {
                $topClimb[] = ["rank" => $rank++, "name" => $u['username'], "points" => intval($u['totalpop']), "id" => $u['uid']];
            }

            return [
                "top10Attacker" => $topAtk,
                "top10Climber" => $topClimb,
                "top10Defender" => $topDef,
                "top10Robber" => $topAtk,
                "top10Attacker_ranking_Player" => $topAtk ? $topAtk[0] : null,
                "top10Climber_ranking_Player" => $topClimb ? $topClimb[0] : null,
                "top10Defender_ranking_Player" => $topDef ? $topDef[0] : null,
                "top10Robber_ranking_Player" => $topAtk ? $topAtk[0] : null,
            ];
        }
    }

    public function getRankingAveragePoints($params) {
        global $engine;
        $type = $params['rankingType'] ?? 'ranking_Player';
        $sub = $params['rankingSubType'] ?? ($params['rankingSubtype'] ?? 'population');

        $avg = 0;
        try {
            if ($sub == 'population') {
                $row = query("SELECT AVG(pop) as avg_val FROM (SELECT SUM(`pop`) as pop FROM `{$engine->server->prefix}village` WHERE `owner` > 0 GROUP BY `owner`) t")->fetch(PDO::FETCH_ASSOC);
                $avg = round($row['avg_val'] ?? 0);
            } elseif ($sub == 'villages') {
                $row = query("SELECT AVG(vc) as avg_val FROM (SELECT COUNT(`wid`) as vc FROM `{$engine->server->prefix}village` WHERE `owner` > 0 GROUP BY `owner`) t")->fetch(PDO::FETCH_ASSOC);
                $avg = round($row['avg_val'] ?? 0);
            } elseif ($sub == 'offPoints') {
                $row = query("SELECT AVG(ap) as avg_val FROM `{$engine->server->prefix}user` WHERE `uid` > 0")->fetch(PDO::FETCH_ASSOC);
                $avg = round($row['avg_val'] ?? 0);
            } elseif ($sub == 'deffPoints') {
                $row = query("SELECT AVG(dp) as avg_val FROM `{$engine->server->prefix}user` WHERE `uid` > 0")->fetch(PDO::FETCH_ASSOC);
                $avg = round($row['avg_val'] ?? 0);
            } elseif ($sub == 'heroes') {
                $row = query("SELECT AVG(level) as avg_val FROM `{$engine->server->prefix}hero`")->fetch(PDO::FETCH_ASSOC);
                $avg = round($row['avg_val'] ?? 0);
            }
        } catch (Exception $e) {
            $avg = 0;
        }
        return ['avgPoints' => (int)$avg];
    }

}
