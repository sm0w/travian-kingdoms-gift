<?php

class Kingdom {

    public function get($id = 0, $head = false) {
        global $engine;

        $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$id])->fetch(PDO::FETCH_ASSOC);
        if ($k && $id != 0) {
            $ms = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `kingdom`=?;", [$id])->fetchAll(PDO::FETCH_ASSOC);
            $treaties = [];
            $ownOffers = [];
            $foreignOffers = [];
            try {
                $tRows = query("SELECT t.*, k1.`tag` AS fromTag, k2.`tag` AS toTag FROM `{$engine->server->prefix}kingdom_treaty` t LEFT JOIN `{$engine->server->prefix}kingdom` k1 ON t.`fromKingdomId`=k1.`id` LEFT JOIN `{$engine->server->prefix}kingdom` k2 ON t.`toKingdomId`=k2.`id` WHERE t.`fromKingdomId`=? OR t.`toKingdomId`=?", [$id, $id])->fetchAll(PDO::FETCH_ASSOC);
                foreach ($tRows as $tr) {
                    $isOwnFrom = ((int)$tr['fromKingdomId'] === (int)$id);
                    $otherKid = $isOwnFrom ? (int)$tr['toKingdomId'] : (int)$tr['fromKingdomId'];
                    $otherTag = $isOwnFrom ? ($tr['toTag'] ?? '') : ($tr['fromTag'] ?? '');
                    $entry = [
                        'id' => (int)$tr['id'],
                        'type' => (int)$tr['type'],
                        'otherKingdomId' => $otherKid,
                        'kingdomId' => $otherKid,
                        'tag' => $otherTag,
                        'time' => (int)$tr['createdAt'],
                    ];
                    if ((int)$tr['status'] === 1) {
                        $treaties[] = $entry;
                    } elseif ($isOwnFrom) {
                        $ownOffers[] = $entry;
                    } else {
                        $foreignOffers[] = $entry;
                    }
                }
            } catch (Throwable $e) {}

            $r = [
                "name" => "Kingdom:" . $id,
                "data" => [
                    "groupId" => $id,
                    "tag" => $k['tag'],
                    "kingId" => (int)$k['king'],
                    "creationTime" => isset($k['time']) ? (int)$k['time'] : (time() - 86400 * 30),
                    "kingdomType" => isset($k['type']) ? (int)$k['type'] : 0,
                    "members" => $this->formMember1($ms, $k),
                    "description" => [
                        "groupId" => $id,
                        "internalDescription" => $k['indesc'],
                        "publicDescription" => $k['pubdesc'],
                    ],
                    "diplomacy" => [
                        "foreignOffers" => $foreignOffers,
                        "ownOffers" => $ownOffers,
                        "treaties" => $treaties,
                    ],
                ]
            ];
        } else {
            $r = [
                "name" => "Kingdom:0",
                "data" => [
                    "groupId" => "0",
                    "tag" => null,
                    "kingdomType" => 0,
                    "members" => [],
                    "description" => [
                        "groupId" => "0",
                        "internalDescription" => null,
                        "publicDescription" => null,
                    ],
                    "diplomacy" => [
                        "foreignOffers" => [],
                        "ownOffers" => [],
                        "treaties" => [],
                    ],
                ]
            ];
        }

        if ($head)
            return $r;
        else
            return $r['data'];
    }

    public function countKingdomTreasures($id) {
        global $engine;
        $id = (int)$id;
        if ($id <= 0) {
            return 0;
        }
        $trCount = (int)query(
            "SELECT COALESCE(SUM(hi.`amount`), 0)
             FROM `{$engine->server->prefix}hero_item` hi
             INNER JOIN `{$engine->server->prefix}user` u ON hi.`owner`=u.`uid`
             WHERE u.`kingdom`=? AND hi.`type`=120",
            [$id]
        )->fetchColumn();
        return $trCount;
    }

    public function getStats($id = 0, $head = false) {
        global $engine;

        $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$id])->fetch(PDO::FETCH_ASSOC);
        if ($k && $id != 0) {
            $trCur = $this->countKingdomTreasures($id);
            $r = [
                "name" => "KingdomStats:$id",
                "data" => [
                    "kingdomId" => $id,
                    "treasuresCurrent" => $trCur,
                    "treasuresLatestWeek" => $trCur,
                    "victoryPointsCurrent" => (int)$k['vca'],
                    "victoryPointsLatestWeek" => (int)$k['vcw'],
                    "victoryPointsLastWeek" => (int)$k['vcw'],
                ]
            ];
        } else {
            $r = [
                "name" => "KingdomStats:0",
                "data" => [
                    "kingdomId" => "0",
                    "treasuresCurrent" => 0,
                    "treasuresLatestWeek" => 0,
                    "victoryPointsCurrent" => 0,
                    "victoryPointsLatestWeek" => 0,
                    "victoryPointsLastWeek" => 0,
                ]
            ];
        }

        if ($head)
            return $r;
        else
            return $r['data'];
    }

    public function getTreasures($id = 0) {
        global $engine;

        $trCur = $this->countKingdomTreasures($id);

        return [
            "name" => "KingdomTreasures",
            "data" => [
                'kingdomId' => $id,
                'treasuresLatestWeek' => $trCur,
                'treasuresCurrent' => $trCur
            ],
        ];
    }

    public function getData($id = 0, $field = null) {
        global $engine;

        $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$id])->fetch(PDO::FETCH_ASSOC);

        return $field === null ? $k : $k[$field];
    }

    public function getRole($kid, $uid) {
        global $engine;
        $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$kid])->fetch(PDO::FETCH_ASSOC);
        $u = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);

        if ($k['king'] == $uid) {
            return 1;
        } elseif ($k['duke1'] == $uid || $k['duke2'] == $uid || $k['duke3'] == $uid || $k['duke4'] == $uid) {
            return 2;
        } else {
            return 0;
        }
    }

    public function getVillage($id = null) {
        global $engine;
        if ($id === null) {
            $p = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `uid`=?", array($_SESSION[$engine->server->prefix . 'uid']))->fetch(PDO::FETCH_ASSOC);
            $id = $p['kingdom'];
        }
        $us = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `kingdom`=?;", [$id])->fetchAll(PDO::FETCH_ASSOC);
        $vs = [];
        foreach ($us as $u) {
            $v = $engine->village->getAll($u['uid']);
            $vs = array_merge($vs, $v);
        }
        return $vs;
    }

    public function getVillageAttack($id = 0) {
        global $engine;
        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
        if ($id <= 0 && $uid > 0) {
            $uRow = query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
            $id = $uRow ? (int)$uRow['kingdom'] : 0;
        }
        $villages = [];
        if ($id > 0) {
            $rows = query(
                "SELECT m.`to` AS wid, COUNT(*) AS cnt
                 FROM `{$engine->server->prefix}troop_move` m
                 INNER JOIN `{$engine->server->prefix}village` v ON m.`to` = v.`wid`
                 INNER JOIN `{$engine->server->prefix}user` u ON v.`owner` = u.`uid`
                 WHERE u.`kingdom`=? AND m.`type` IN (3, 4, 47) AND m.`end`>?
                 GROUP BY m.`to`",
                [$id, time()]
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $rw) {
                $villages[(string)$rw['wid']] = (string)$rw['cnt'];
            }
        }
        return ['villages' => $villages];
    }

    public function formMember1($ms, $kingdom) {
        global $engine;

        $r = [];
        foreach ($ms as $m) {
            $isKing = ($kingdom['king'] == $m['uid']);
            $isDuke = ($kingdom['duke1'] == $m['uid'] || $kingdom['duke2'] == $m['uid'] || $kingdom['duke3'] == $m['uid'] || $kingdom['duke4'] == $m['uid']);
            $role = $isKing ? 1 : ($isDuke ? 2 : 0);
            array_push($r, [
                'kingdomId' => (int)$kingdom['id'],
                'kingdomRole' => $role,
                'role' => $role,
                'isDuke' => $isDuke,
                'isKing' => $isKing,
                'playerId' => (int)$m['uid'],
                'name' => $m['username'],
                'population' => (int)$engine->village->getAllPop($m['uid']),
                'victoryPoints' => 0,
                'villages' => count($engine->village->getAll($m['uid'], false)),
            ]);
        }

        return $r;
    }

    public function create($tag) {
        global $engine;


        query("INSERT INTO `{$engine->server->prefix}kingdom` (`king`,`tag`) VALUES (?,?);", [$_SESSION[$engine->server->prefix . 'uid'], $tag]);
        $kid = $engine->sql->lastInsertId();
        $this->join($_SESSION[$engine->server->prefix . 'uid'], $kid);
        return $kid;
    }

    public function join($id, $kingdom) {
        global $engine;

        query("UPDATE `{$engine->server->prefix}user` SET `kingdom`=? WHERE `uid`=?;", [$kingdom, $id]);
    }

    public function changeTag($id, $tag) {
        global $engine;
        query("UPDATE `{$engine->server->prefix}kingdom` SET `tag`=? WHERE `id`=?;", [$tag, $id]);
    }

    public function changeDesc($id, $desc, $pub = true) {
        global $engine;
        if ($pub) {
            query("UPDATE `{$engine->server->prefix}kingdom` SET `pubdesc`=? WHERE `id`=?;", [$desc, $id]);
        } else {
            query("UPDATE `{$engine->server->prefix}kingdom` SET `indesc`=? WHERE `id`=?;", [$desc, $id]);
        }
    }

    public function getByPlayer($uid, $field = null) {
        global $engine;

        $p = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);
        if ($p['kingdom'] != 0) {
            $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$p['kingdom']])->fetch(PDO::FETCH_ASSOC);
            return $field === null ? $k : $k[$field];
        } else {
            return false;
        }
    }

    public function getInf() {
        global $engine;

        $k = $this->getByPlayer($_SESSION[$engine->server->prefix . 'uid']);

        //Get duke & king data
        $dk = query("SELECT * FROM `{$engine->server->prefix}user` WHERE `uid`=? OR `uid`=? OR `uid`=? OR `uid`=? OR `uid`=? ;", [$k['king'], $k['duke1'], $k['duke2'], $k['duke3'], $k['duke4']])->fetchAll(PDO::FETCH_ASSOC);
        $r = [];
        foreach ($dk as $p) {
            $vs = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `owner`=? AND `area`=?;", [$p['uid'], -1])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($vs as $v) {

                $infLevel = 4;
                $infSize = 4.2;
                $infFull = 10000;
                if ($v['pop'] < 1000) {
                    $infLevel = 3;
                    $infSize = 4.2;
                    $infFull = 1000;
                }
                if ($v['pop'] < 500) {
                    $infLevel = 2;
                    $infSize = 3.2;
                    $infFull = 500;
                }
                if ($v['pop'] < 250) {
                    $infLevel = 1;
                    $infSize = 2.3;
                    $infFull = 250;
                }
                if ($v['pop'] < 100) {
                    $infLevel = 0;
                    $infSize = 1.3;
                    $infFull = 100;
                }

                $prepare = [
                    $v['wid'] => [
                        "villageId" => $v['wid'],
                        "villageName" => $v['vname'],
                        "population" => $v['pop'],
                        "influence" => $v['pop'],
                        "treasureBonus" => 1,
                        "size" => $infSize,
                        "level" => $infLevel,
                        "currentCells" => 21,
                        "nextCells" => 21,
                        "playerId" => $p['uid'],
                        "players" => [
                            $p['uid'] => [
                                "name" => $p['username'],
                                "cells" => 21
                            ]
                        ],
                        "currentFrom" => $v['pop'],
                        "currentTo" => $infFull
                    ]
                ];
                $r = $r + $prepare;
            }
        }
        return $r;
    }

    private function ensureInviteTable() {
        global $engine;
        query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}kingdom_invite` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `kingdomId` INT NOT NULL,
            `fromPlayerId` INT NOT NULL,
            `toPlayerId` INT NOT NULL,
            `villageId` INT NOT NULL DEFAULT 0,
            `type` TINYINT NOT NULL DEFAULT 1,
            `createdAt` INT NOT NULL DEFAULT 0,
            INDEX `idx_to` (`toPlayerId`),
            INDEX `idx_kid` (`kingdomId`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function invitePlayer($fromUid, $villageId) {
        global $engine;
        $this->ensureInviteTable();
        $fromUid = (int)$fromUid;
        $villageId = (int)$villageId;
        $fromUser = query("SELECT `uid`, `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$fromUid])->fetch(PDO::FETCH_ASSOC);
        $targetVill = query("SELECT `wid`, `owner` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$villageId])->fetch(PDO::FETCH_ASSOC);
        if (!$fromUser || empty($fromUser['kingdom']) || !$targetVill || empty($targetVill['owner'])) {
            return ['ok' => false, 'error' => 'InvalidTarget'];
        }
        $kid = (int)$fromUser['kingdom'];
        $toUid = (int)$targetVill['owner'];
        if ($toUid === $fromUid) {
            return ['ok' => false, 'error' => 'CannotInviteSelf'];
        }
        $exists = query("SELECT `id` FROM `{$engine->server->prefix}kingdom_invite` WHERE `kingdomId`=? AND `toPlayerId`=? LIMIT 1", [$kid, $toUid])->fetch(PDO::FETCH_ASSOC);
        if (!$exists) {
            query("INSERT INTO `{$engine->server->prefix}kingdom_invite` (`kingdomId`, `fromPlayerId`, `toPlayerId`, `villageId`, `type`, `createdAt`) VALUES (?, ?, ?, ?, 1, ?)", [
                $kid, $fromUid, $toUid, $villageId, time()
            ]);
        }
        $kData = $this->getData($kid);
        $engine->notification->add($toUid, 1, $kData['tag'] ?? '', 'kingdom');
        $engine->auto->emitCache($toUid, [
            "name" => "Collection:GroupInvitation:player:{$toUid}",
            "data" => ["operation" => 1, "cache" => $this->getInvitations('player', $toUid)]
        ]);
        return ['ok' => true, 'kingdomId' => $kid, 'toUid' => $toUid];
    }

    public function getInvitations($scope, $scopeId) {
        global $engine;
        $this->ensureInviteTable();
        $scopeId = (int)$scopeId;
        if ($scope === 'kingdom') {
            $rows = query("SELECT * FROM `{$engine->server->prefix}kingdom_invite` WHERE `kingdomId`=? ORDER BY `id` DESC", [$scopeId])->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $rows = query("SELECT * FROM `{$engine->server->prefix}kingdom_invite` WHERE `toPlayerId`=? ORDER BY `id` DESC", [$scopeId])->fetchAll(PDO::FETCH_ASSOC);
        }
        $out = [];
        foreach ($rows as $row) {
            $kData = $this->getData((int)$row['kingdomId']);
            $out[] = [
                "name" => "GroupInvitation:" . $row['id'],
                "data" => [
                    "id" => (int)$row['id'],
                    "kingdomId" => (int)$row['kingdomId'],
                    "kingdomTag" => $kData['tag'] ?? '',
                    "fromPlayerId" => (int)$row['fromPlayerId'],
                    "toPlayerId" => (int)$row['toPlayerId'],
                    "villageId" => (int)$row['villageId'],
                    "type" => (int)$row['type'],
                    "createdAt" => (int)$row['createdAt'],
                ]
            ];
        }
        return $out;
    }

    public function acceptInvitation($inviteId, $uid) {
        global $engine;
        $this->ensureInviteTable();
        $inviteId = (int)$inviteId;
        $uid = (int)$uid;
        $inv = query("SELECT * FROM `{$engine->server->prefix}kingdom_invite` WHERE `id`=? AND `toPlayerId`=? LIMIT 1", [$inviteId, $uid])->fetch(PDO::FETCH_ASSOC);
        if (!$inv) return ['ok' => false];
        $kid = (int)$inv['kingdomId'];
        $invType = (int)($inv['type'] ?? 1);
        query("UPDATE `{$engine->server->prefix}user` SET `kingdom`=? WHERE `uid`=?", [$kid, $uid]);
        if ($invType === 2) {
            $kRow = query("SELECT `duke1`,`duke2`,`duke3`,`duke4` FROM `{$engine->server->prefix}kingdom` WHERE `id`=? LIMIT 1", [$kid])->fetch(PDO::FETCH_ASSOC);
            if ($kRow) {
                foreach (['duke1', 'duke2', 'duke3', 'duke4'] as $col) {
                    if (empty($kRow[$col]) || (int)$kRow[$col] === $uid) {
                        query("UPDATE `{$engine->server->prefix}kingdom` SET `{$col}`=? WHERE `id`=?", [$uid, $kid]);
                        break;
                    }
                }
            }
        }
        query("DELETE FROM `{$engine->server->prefix}kingdom_invite` WHERE `id`=?", [$inviteId]);
        $this->addNews($kid, 1, $uid);
        return ['ok' => true, 'kingdomId' => $kid];
    }

    public function offerPromotion($fromUid, $toUid, $role, $customText = '') {
        global $engine;
        $this->ensureInviteTable();
        $fromUid = (int)$fromUid;
        $toUid = (int)$toUid;
        $role = (int)$role;
        $fromUser = query("SELECT `uid`, `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$fromUid])->fetch(PDO::FETCH_ASSOC);
        $toUser = query("SELECT `uid`, `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$toUid])->fetch(PDO::FETCH_ASSOC);
        if (!$fromUser || !$toUser || empty($fromUser['kingdom']) || (int)$fromUser['kingdom'] !== (int)$toUser['kingdom']) {
            return ['ok' => false, 'error' => 'NotInSameKingdom'];
        }
        $kid = (int)$fromUser['kingdom'];
        $kRow = query("SELECT `king` FROM `{$engine->server->prefix}kingdom` WHERE `id`=? LIMIT 1", [$kid])->fetch(PDO::FETCH_ASSOC);
        if (!$kRow || (int)$kRow['king'] !== $fromUid) {
            return ['ok' => false, 'error' => 'NotKing'];
        }
        query("INSERT INTO `{$engine->server->prefix}kingdom_invite` (`kingdomId`, `fromPlayerId`, `toPlayerId`, `villageId`, `type`, `createdAt`) VALUES (?, ?, ?, 0, ?, ?)", [
            $kid, $fromUid, $toUid, $role, time()
        ]);
        $engine->auto->emitCache($toUid, [
            "name" => "Collection:GroupInvitation:player:{$toUid}",
            "data" => ["operation" => 1, "cache" => $this->getInvitations('player', $toUid)]
        ]);
        return ['ok' => true, 'kingdomId' => $kid];
    }

    public function offerUnion($fromUid, $otherKingId) {
        global $engine;
        $this->ensureInviteTable();
        $fromUid = (int)$fromUid;
        $otherKingId = (int)$otherKingId;
        $fromUser = query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$fromUid])->fetch(PDO::FETCH_ASSOC);
        $toUser = query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$otherKingId])->fetch(PDO::FETCH_ASSOC);
        if (!$fromUser || !$toUser || empty($fromUser['kingdom']) || empty($toUser['kingdom'])) {
            return ['ok' => false, 'error' => 'InvalidKingdom'];
        }
        query("INSERT INTO `{$engine->server->prefix}kingdom_invite` (`kingdomId`, `fromPlayerId`, `toPlayerId`, `villageId`, `type`, `createdAt`) VALUES (?, ?, ?, 0, 5, ?)", [
            (int)$fromUser['kingdom'], $fromUid, $otherKingId, time()
        ]);
        return ['ok' => true];
    }

    private function ensureNewsTable() {
        global $engine;
        query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}kingdom_news` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `kingdomId` INT NOT NULL,
            `type` INT NOT NULL DEFAULT 1,
            `playerId` INT NOT NULL DEFAULT 0,
            `data` TEXT NULL,
            `createdAt` INT NOT NULL DEFAULT 0,
            INDEX `idx_kid` (`kingdomId`, `id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function addNews($kid, $type, $playerId = 0, $data = []) {
        global $engine;
        try {
            $this->ensureNewsTable();
            query("INSERT INTO `{$engine->server->prefix}kingdom_news` (`kingdomId`, `type`, `playerId`, `data`, `createdAt`) VALUES (?, ?, ?, ?, ?)", [
                (int)$kid, (int)$type, (int)$playerId, json_encode($data), time()
            ]);
        } catch (Throwable $e) {}
    }

    public function getNews($kid, $start = 0, $count = 20) {
        global $engine;
        try {
            $this->ensureNewsTable();
            $kid = (int)$kid;
            if ($kid <= 0) return [];
            $rows = query("SELECT * FROM `{$engine->server->prefix}kingdom_news` WHERE `kingdomId`=? ORDER BY `id` DESC LIMIT " . max(1, (int)$count) . " OFFSET " . max(0, (int)$start), [$kid])->fetchAll(PDO::FETCH_ASSOC);
            $out = [];
            foreach ($rows as $r) {
                $out[] = [
                    'id' => (int)$r['id'],
                    'type' => (int)$r['type'],
                    'playerId' => (int)$r['playerId'],
                    'timestamp' => (int)$r['createdAt'],
                    'data' => json_decode($r['data'] ?? '[]', true) ?: [],
                ];
            }
            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }

    public function declineInvitation($inviteId, $uid) {
        global $engine;
        $this->ensureInviteTable();
        $inviteId = (int)$inviteId;
        $uid = (int)$uid;
        query("DELETE FROM `{$engine->server->prefix}kingdom_invite` WHERE `id`=? AND (`toPlayerId`=? OR `fromPlayerId`=?)", [$inviteId, $uid, $uid]);
        return ['ok' => true];
    }

    public function getFightStrengthRanks($kingdomId) {
        global $engine;
        $kingdomId = (int)$kingdomId;
        if ($kingdomId <= 0) return [];
        $rows = query("SELECT `uid`, `username`, `attp`, `defp`, (`attp` + `defp`) AS `total` FROM `{$engine->server->prefix}user` WHERE `kingdom`=? ORDER BY `total` DESC, `uid` ASC", [$kingdomId])->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        $rank = 1;
        foreach ($rows as $r) {
            $out[] = [
                'rank' => $rank++,
                'playerId' => (int)$r['uid'],
                'playerName' => $r['username'],
                'attackPoints' => (int)$r['attp'],
                'defensePoints' => (int)$r['defp'],
                'totalPoints' => (int)$r['total'],
            ];
        }
        return $out;
    }

}
