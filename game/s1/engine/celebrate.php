<?php

class Celebrate {

    public function start($wid, $type) {
        global $engine;

        $type = intval($type);
        if ($type != 1 && $type != 2) {
            return false;
        }

        $thLvl = $engine->building->getTypeLevel($wid, 24);
        if ($thLvl < 1) {
            return false;
        }
        if ($type == 2 && $thLvl < 10) {
            return false;
        }

        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
        if (!$v || ($v['celebrationEnd'] > time() && $v['celebrationType'] > 0)) {
            return false; // Already celebrating
        }

        $engine->auto->procRes($wid);
        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);

        $costs = [
            1 => [1 => 3800, 2 => 4000, 3 => 3030, 4 => 9500],
            2 => [1 => 16200, 2 => 20250, 3 => 17500, 4 => 47700]
        ];

        $req = $costs[$type];
        if ($v['wood'] < $req[1] || $v['clay'] < $req[2] || $v['iron'] < $req[3] || $v['crop'] < $req[4]) {
            return false; // Not enough resources
        }

        // Deduct resources
        query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`-?, `clay`=`clay`-?, `iron`=`iron`-?, `crop`=`crop`-? WHERE `wid`=?", [
            $req[1], $req[2], $req[3], $req[4], $wid
        ]);

        $effect = $engine->building->BuildingEffect(24, $thLvl) / 100;
        if ($effect <= 0) $effect = 1;
        $baseDuration = ($type == 1) ? 86400 : 216000;
        $duration = max(5, round(($baseDuration * $effect) / max(1, $engine->server->speed_world)));

        $endTime = time() + $duration;
        query("UPDATE `{$engine->server->prefix}village` SET `celebrationType`=?, `celebrationEnd`=? WHERE `wid`=?", [
            $type, $endTime, $wid
        ]);

        $vOwner = (int)$v['owner'];
        if ($vOwner > 0 && isset($engine->quest)) {
            $engine->quest->recordProgress($vOwner, 'celebration', 1);
        }

        return [
            'type' => $type,
            'endTime' => $endTime,
            'culturePoints' => ($type == 1 ? 500 : 2000)
        ];
    }

    public function getQueue($wid) {
        global $engine;
        $v = query("SELECT `celebrationType`, `celebrationEnd` FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);
        $queue = [];
        if ($v && $v['celebrationEnd'] > time() && $v['celebrationType'] > 0) {
            $queue[] = [
                "type" => intval($v['celebrationType']),
                "endTime" => intval($v['celebrationEnd']),
                "culturePoints" => ($v['celebrationType'] == 1 ? 500 : 2000)
            ];
        }
        return $queue;
    }

    public function checkComplete() {
        global $engine;
        $finished = query("SELECT `wid`, `owner`, `celebrationType` FROM `{$engine->server->prefix}village` WHERE `celebrationEnd`<=? AND `celebrationType`>0", [time()])->fetchAll(PDO::FETCH_ASSOC);

        foreach ($finished as $f) {
            $baseCp = ($f['celebrationType'] == 1) ? 500 : 2000;
            $cpBonusPct = 0.0;
            $champRow = query("SELECT `level` FROM `{$engine->server->prefix}champion` WHERE `uid`=? AND `villageId`=? AND `type`=10 LIMIT 1", [$f['owner'], $f['wid']])->fetch(PDO::FETCH_ASSOC);
            if ($champRow) {
                // Agrippina: CP bonus (10/20/30% for levels 1/2/3, fallback 5% at level 0)
                $cpBonusPct = [0 => 5, 1 => 10, 2 => 20, 3 => 30][(int)$champRow['level']] ?? 10;
            }
            $cpAward = (int)round($baseCp * (1.0 + ($cpBonusPct / 100.0)));
            query("UPDATE `{$engine->server->prefix}user` SET `cp`=`cp`+? WHERE `uid`=?", [$cpAward, $f['owner']]);
            query("UPDATE `{$engine->server->prefix}village` SET `celebrationType`=0, `celebrationEnd`=0 WHERE `wid`=?", [$f['wid']]);

            $engine->auto->emitCache($f['owner'], $engine->village->get($f['wid']));
            $engine->auto->emitCache($f['owner'], [
                "name" => "CelebrationQueue:{$f['wid']}",
                "data" => [
                    "queues" => [
                        24 => [],
                        33 => []
                    ],
                    "lastFinished" => [
                        24 => time(),
                        33 => time()
                    ]
                ]
            ]);
        }
    }
}
