<?php

/*
 * Develop by Phumin Chanthalert from Thailand
 * Facebook : http://fb.com/phoomin2012
 * Tel. : 091-8585234 (Thai mobile)
 * Copy Rigth © Phumin Chanthalert.
 */

class World {

    public $data = null;
    public $worldmax = 100;
    public $radius = 70;
    public $ww_radius = 8;
    private static $staticWorldCache = [];

    public function invalidateStaticWorldCache($prefix = null) {
        global $engine;
        if ($prefix === null) {
            $prefix = $engine->server->prefix ?? 's1_';
        }
        unset(self::$staticWorldCache[$prefix]);
        $safePrefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$prefix);
        foreach (['.bin', '.php'] as $ext) {
            $cacheFile = __DIR__ . '/cache_data/world_' . $safePrefix . $ext;
            if (is_file($cacheFile)) {
                @unlink($cacheFile);
            }
        }
    }

    public function getStaticWorldBin($prefix = null) {
        global $engine;
        if ($prefix === null) {
            $prefix = $engine->server->prefix ?? 's1_';
        }
        if (isset(self::$staticWorldCache[$prefix])) {
            return self::$staticWorldCache[$prefix];
        }
        $safePrefix = preg_replace('/[^a-zA-Z0-9_]/', '', (string)$prefix);
        $cacheDir = __DIR__ . '/cache_data';
        $binFile = $cacheDir . '/world_' . $safePrefix . '.bin';
        $expectedSize = 201 * 201 * 8; // 323,208 bytes for x,y in [-100..100]

        if (is_file($binFile) && filesize($binFile) === $expectedSize) {
            $bin = @file_get_contents($binFile);
            if ($bin !== false && strlen($bin) === $expectedSize) {
                self::$staticWorldCache[$prefix] = $bin;
                return $bin;
            }
        }

        $bin = str_repeat("\0", $expectedSize);
        $count = 0;
        $stmt = $engine->sql->query("SELECT `x`, `y`, `fieldtype`, `oasistype`, `bonus`, `image` FROM `{$prefix}world`");
        while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
            $x = (int)$row[0];
            $y = (int)$row[1];
            if ($x < -100 || $x > 100 || $y < -100 || $y > 100) {
                continue;
            }
            $ft = (int)$row[2];
            $ot = (int)$row[3];
            $bn = (int)$row[4];
            $im = (int)$row[5];
            $crop = ($ft === 11115) ? 2 : (($ft === 3339) ? 1 : 0);
            $off = (($x + 100) * 201 + ($y + 100)) << 3;
            $bin[$off]     = "\x01";
            $bin[$off + 1] = chr($ot & 0xFF);
            $bin[$off + 2] = chr($bn & 0xFF);
            $bin[$off + 3] = chr($crop);
            $bin[$off + 4] = chr($ft & 0xFF);
            $bin[$off + 5] = chr(($ft >> 8) & 0xFF);
            $bin[$off + 6] = chr($im & 0xFF);
            $bin[$off + 7] = chr(($im >> 8) & 0xFF);
            $count++;
        }

        if ($count > 0) {
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0777, true);
            }
            $tmpFile = $binFile . '.' . getmypid() . '.tmp';
            if (@file_put_contents($tmpFile, $bin) === $expectedSize) {
                @rename($tmpFile, $binFile);
            } else {
                @unlink($tmpFile);
            }
        }

        self::$staticWorldCache[$prefix] = $bin;
        return $bin;
    }

    private function setField($id, $image = '0', $field = '0', $oasis = '0', $bonus = '0') {
        global $engine;
        if (is_array($id)) {
            $id = $this->xy2id($id[0], $id[1]);
        }
        $xy = $this->id2xy($id);
        $sql = "INSERT INTO `{$engine->server->prefix}world` (`id`,`x`,`y`,`fieldtype`,`oasistype`,`image`,`bonus`) VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE `fieldtype`=VALUES(`fieldtype`),`oasistype`=VALUES(`oasistype`),`image`=VALUES(`image`),`bonus`=VALUES(`bonus`);";
        query($sql, array($id, $xy[0], $xy[1], $field, $oasis, $image, $bonus));
        $this->invalidateStaticWorldCache($engine->server->prefix);
    }

    public function getWWTile() {
        global $engine;
        $r = [];
        foreach ($engine->server->ww_position as $ww) {
            $x = $ww[0];
            $y = $ww[1];
            for ($x1 = -$this->ww_radius; $x1 <= $this->ww_radius; $x1++)
                for ($y1 = -$this->ww_radius; $y1 <= $this->ww_radius; $y1++)
                    if ($this->getDistance([$x + $x1, $y + $y1], [$x, $y]) <= $this->ww_radius)
                        $r[] = $this->xy2id($x + $x1, $y + $y1);
        }
        return $r;
    }

    public function getWwZoneCenterId($x, $y) {
        global $engine;
        if (empty($engine->server->ww_position) || !is_array($engine->server->ww_position)) {
            return 0;
        }
        foreach ($engine->server->ww_position as $ww) {
            $dx = $x - (int)$ww[0];
            $dy = $y - (int)$ww[1];
            if (($dx * $dx + $dy * $dy) <= 56.25) {
                return $this->xy2id((int)$ww[0], (int)$ww[1]);
            }
        }
        return 0;
    }

    public function getDistance($w1, $w2) {
        if (!is_array($w1)) {
            $w1 = $this->id2xy($w1);
        }
        if (!is_array($w2)) {
            $w2 = $this->id2xy($w2);
        }
        return sqrt(pow($w1[0] - $w2[0], 2) + pow($w1[1] - $w2[1], 2));
    }

    public function getDuration($speed, $w1, $w2) {
        global $engine;

        $dist = $this->getDistance($w1, $w2);
        $duration = $dist / ($speed * $engine->server->speed_unit) * 3600;
        return $duration;
    }

    private function isField($id) {
        global $engine;
        $f = query("SELECT * FROM `{$engine->server->prefix}world` WHERE `id`=?", [$id])->fetch(PDO::FETCH_ASSOC);
        if ($f['oasistype'] == "0" && $f['image'] < 9000)
            return true;
        else
            return false;
    }

    public function id2xy($id) {
        return 0 > $id || null === $id ? array(0, 0) : array($id % 32768 - 16384, ((int) ($id / 32768)) - 16384);
    }

    public function xy2id($x, $y = 0) {
        if (is_array($x)) {
            $y = $x[1];
            $x = $x[0];
        }
        return $x + 16384 + 32768 * ($y + 16384);
    }

    public function bestPosition($sector = 0, $density = 'random') {
        global $engine;

        if ($sector == 0) {
            $sector = rand(1, 4);
        }

        $densityClause = '';
        if ($density === 'sparse') {
            $densityClause = "AND (ABS(`x`) > 20 OR ABS(`y`) > 20)";
        } elseif ($density === 'dense') {
            $densityClause = "AND (ABS(`x`) <= 25 AND ABS(`y`) <= 25)";
        }

        $unselect_village = "AND `id` NOT IN (SELECT `wid` FROM `{$engine->server->prefix}village`)";
        switch ($sector) {
            case 1: $queryit = "`x` < 0 AND `y` > 0 AND `fieldtype` = '4446' {$densityClause} " . $unselect_village . " ORDER BY RAND() LIMIT 50";
                break;
            case 2: $queryit = "`x` > 0 AND `y` > 0 AND `fieldtype` = '4446' {$densityClause} " . $unselect_village . " ORDER BY RAND() LIMIT 50";
                break;
            case 3: $queryit = "`x` > 0 AND `y` < 0 AND `fieldtype` = '4446' {$densityClause} " . $unselect_village . " ORDER BY RAND() LIMIT 50";
                break;
            case 4: $queryit = "`x` < 0 AND `y` < 0 AND `fieldtype` = '4446' {$densityClause} " . $unselect_village . " ORDER BY RAND() LIMIT 50";
                break;
            default:
                $queryit = "`fieldtype` = '4446' " . $unselect_village . " ORDER BY RAND() LIMIT 50";
                break;
        }
        $q = "SELECT `id` FROM `{$engine->server->prefix}world` WHERE " . $queryit;
        $wdata = query($q)->fetchAll(PDO::FETCH_ASSOC);
        if (empty($wdata)) {
            $q = "SELECT `id` FROM `{$engine->server->prefix}world` WHERE `fieldtype` = '4446' " . $unselect_village . " ORDER BY RAND() LIMIT 50";
            $wdata = query($q)->fetchAll(PDO::FETCH_ASSOC);
        }
        $wid = 0;
        $wwr = $this->getWWTile();
        foreach ($wdata as $w) {
            if (!in_array($w['id'], $wwr)) {
                $wid = (int)$w['id'];
                break;
            }
        }
        if ($wid == 0 && !empty($wdata)) {
            $wid = (int)$wdata[0]['id'];
        }
        return [$wid, $q];
    }

    public function getRegionsBatch1($regionIds) {
        global $engine;
        if (!is_array($regionIds) || empty($regionIds)) {
            return [
                'region' => [],
                'player' => [],
                'kingdom' => [],
            ];
        }

        $prefix = $engine->server->prefix;
        $uid = $_SESSION[$prefix . 'uid'] ?? 0;
        if (isset($engine->session->data) && is_object($engine->session->data) && isset($engine->session->data->tutorial)) {
            $player = (array) $engine->session->data;
        } else {
            $player = query("SELECT `uid`, `username`, `tribe`, `tutorial` FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        }

        $isTutorial = (!$player || $player['tutorial'] <= 21);
        $regionsOut = [];
        $p = [];
        $k = [];

        if ($isTutorial) {
            foreach ($regionIds as $id) {
                $r = [];
                if ($id !== "" && $id !== null) {
                    $b = $this->id2xy($id);
                    $bx = $b[0] * 7;
                    $by = $b[1] * 7;
                    for ($x = 0; $x < 7; $x++) {
                        for ($y = 0; $y < 7; $y++) {
                            $now_x = $bx + $x;
                            $now_y = $by + $y;
                            $now_wid = $this->xy2id($now_x, $now_y);
                            if ($now_x == 0 && $now_y == 0) {
                                if ($player && $player['tutorial'] >= 4) {
                                    $pre_r = [
                                        'id' => $now_wid,
                                        'resType' => '4446',
                                        'landscape' => '1055',
                                        'owner' => 0,
                                        'playerId' => $player['uid'],
                                        'village' => [
                                            'villageId' => -10000 - $uid,
                                            'name' => $player['username'] . "'s village",
                                            'population' => '5',
                                            'type' => 1,
                                            'hasActiveTreasury' => false,
                                            'influenceSize' => '0',
                                            'treasures' => '0',
                                        ],
                                    ];
                                } else {
                                    $pre_r = [
                                        'id' => $now_wid,
                                        'landscape' => '1055',
                                        'owner' => 0,
                                        'playerId' => '1',
                                        'village' => [
                                            'villageId' => 1,
                                            'name' => "",
                                            'population' => 15,
                                            'type' => 1,
                                        ],
                                    ];
                                }
                            } else {
                                $pre_r = [
                                    'id' => $now_wid,
                                    'landscape' => '0',
                                    'owner' => 0,
                                ];
                            }
                            $r[] = $pre_r;
                        }
                    }
                }
                $regionsOut[$id] = $r;
            }
            return [
                'region' => $regionsOut,
                'player' => [
                    $uid => [
                        "name" => "",
                        "tribeId" => $_SESSION[$prefix . 'tribe'] ?? 1,
                        "kingdomId" => 0,
                        "kingStatus" => 0,
                    ],
                    "-1" => [
                        "name" => "Robber",
                        "tribeId" => 1,
                        "kingdomId" => 0,
                        "kingStatus" => 0,
                    ],
                    "1" => [
                        "name" => "Natar",
                        "tribeId" => 5,
                        "kingdomId" => 0,
                        "kingStatus" => 0,
                    ],
                ],
                'kingdom' => [],
            ];
        }

        // Static world tiles from 315KB fixed-stride binary grid file (zero SQL queries, zero PHP array parsing)
        $worldBin = $this->getStaticWorldBin($prefix);

        // Collect all unique tile IDs across all requested 7x7 regions
        $regionOrigins = [];
        $widSet = [];
        foreach ($regionIds as $id) {
            if ($id === "" || $id === null) {
                $regionsOut[$id] = [];
                continue;
            }
            $b = $this->id2xy($id);
            $bx = $b[0] * 7;
            $by = $b[1] * 7;
            $regionOrigins[$id] = [$bx, $by];
            for ($x = 0; $x < 7; $x++) {
                $now_x = $bx + $x;
                $base = $now_x + 16384;
                for ($y = 0; $y < 7; $y++) {
                    $now_wid = $base + 32768 * ($by + $y + 16384);
                    $widSet[$now_wid] = true;
                }
            }
        }

        $villageMap = [];
        $robberMap = [];
        $infMap = [];
        $userMap = [];
        $kingdomMap = [];
        $curUid = isset($_SESSION[$prefix . 'uid']) ? (int)$_SESSION[$prefix . 'uid'] : 0;

        if (!empty($widSet)) {
            $uniqueWids = array_keys($widSet);

            if ($curUid > 0) {
                $stmtRb = $engine->sql->prepare("SELECT * FROM `{$prefix}robber` WHERE `owner`=?");
                $stmtRb->execute([(string)$curUid]);
                while ($row = $stmtRb->fetch(PDO::FETCH_ASSOC)) {
                    $robberMap[(int)$row['wid']] = $row;
                }
            }

            // Batch fetch villages and influences in chunks of 1000
            foreach (array_chunk($uniqueWids, 1000) as $chunk) {
                $intIn = implode(',', array_map('intval', $chunk));
                $strIn = "'" . implode("','", array_map('intval', $chunk)) . "'";

                $stmt = $engine->sql->query("SELECT `wid`, `owner`, `vname`, `pop`, `town`, `area` FROM `{$prefix}village` WHERE `wid` IN ({$intIn})");
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $villageMap[(int)$row['wid']] = $row;
                }

                $stmt = $engine->sql->query("SELECT `wid`, `owner`, `kingdom` FROM `{$prefix}influence` WHERE `wid` IN ({$strIn})");
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $decoded = json_decode($row['kingdom'], true);
                    $infMap[(int)$row['wid']] = [
                        'owner' => $row['owner'],
                        'kingdom' => is_array($decoded) ? $decoded : [],
                    ];
                }
            }

            // Batch fetch owners of all villages found
            if (!empty($villageMap)) {
                $ownerIds = [];
                foreach ($villageMap as $v) {
                    if (!empty($v['owner'])) {
                        $ownerIds[(int)$v['owner']] = true;
                    }
                }
                if (!empty($ownerIds)) {
                    $ownerIn = implode(',', array_keys($ownerIds));
                    $stmt = $engine->sql->query("SELECT `uid`, `username`, `tribe`, `kingdom` FROM `{$prefix}user` WHERE `uid` IN ({$ownerIn})");
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $userMap[(int)$row['uid']] = $row;
                    }
                }

                // Batch fetch kingdoms of all owners found
                $kingdomIds = [];
                foreach ($userMap as $uRow) {
                    if (!empty($uRow['kingdom'])) {
                        $kingdomIds[(int)$uRow['kingdom']] = true;
                    }
                }
                if (!empty($kingdomIds)) {
                    $kIn = implode(',', array_keys($kingdomIds));
                    $stmt = $engine->sql->query("SELECT `id`, `tag`, `king`, `duke1`, `duke2`, `duke3`, `duke4` FROM `{$prefix}kingdom` WHERE `id` IN ({$kIn})");
                    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                        $kingdomMap[(int)$row['id']] = $row;
                    }
                }
            }
        }

        $wwCenters = [];
        if (!empty($engine->server->ww_position) && is_array($engine->server->ww_position)) {
            foreach ($engine->server->ww_position as $ww) {
                $wx = (int)$ww[0];
                $wy = (int)$ww[1];
                $wwCenters[] = [$wx, $wy, $this->xy2id($wx, $wy)];
            }
        }

        $images = ["1055", "1555", "1655", "3055", "3455", "3555", "3655", "1055", "1555", "1655"];
        $rbName = tk_t('Custom.RobberHideout', 'Robber hideout');

        foreach ($regionOrigins as $id => $origin) {
            $bx = $origin[0];
            $by = $origin[1];
            $r = [];

            for ($x = 0; $x < 7; $x++) {
                $now_x = $bx + $x;
                $base = $now_x + 16384;
                for ($y = 0; $y < 7; $y++) {
                    $now_y = $by + $y;
                    $now_wid = $base + 32768 * ($now_y + 16384);
                    $sw = null;
                    if ($now_x >= -100 && $now_x <= 100 && $now_y >= -100 && $now_y <= 100) {
                        $off = (($now_x + 100) * 201 + ($now_y + 100)) << 3;
                        if ($worldBin[$off] === "\x01") {
                            $sw = [
                                (string)(ord($worldBin[$off + 4]) | (ord($worldBin[$off + 5]) << 8)),
                                (string)ord($worldBin[$off + 1]),
                                ord($worldBin[$off + 2]),
                                (string)(ord($worldBin[$off + 6]) | (ord($worldBin[$off + 7]) << 8)),
                            ];
                        }
                    }
                    $v = $villageMap[$now_wid] ?? false;
                    $infRow = $infMap[$now_wid] ?? null;
                    $inf = $infRow ? $infRow['owner'] : 0;
                    $infs = $infRow ? $infRow['kingdom'] : [];

                    if ($v) {
                        $pD = $userMap[(int)$v['owner']] ?? null;
                        $kD = null;
                        if ($pD && !empty($pD['kingdom'])) {
                            $kD = $kingdomMap[(int)$pD['kingdom']] ?? null;
                            if ($kD) {
                                $k[$pD['kingdom']] = [
                                    "tag" => $kD['tag'],
                                ];
                            }
                        }

                        $pre_r = [
                            'id' => $now_wid,
                            'resType' => $sw ? $sw[0] : '0',
                            'landscape' => $sw ? $sw[3] : '0',
                            'owner' => $inf,
                            'playerId' => $v['owner'],
                            'village' => [
                                'villageId' => $v['wid'],
                                'name' => $v['vname'],
                                'population' => $v['pop'],
                                'type' => ($v['town'] == 1 ? 2 : 1),
                                'hasActiveTreasury' => $v['area'] != -1 ? false : true,
                            ],
                            'influence' => $infs,
                            'tributeInfluences' => $infs,
                        ];

                        if ($v['area'] == -1) {
                            $infSize = 4.2;
                            if ($v['pop'] < 500) {
                                $infSize = 3.2;
                            }
                            if ($v['pop'] < 250) {
                                $infSize = 2.3;
                            }
                            if ($v['pop'] < 100) {
                                $infSize = 1.3;
                            }
                            $pre_r['village']['treasures'] = 1;
                            $pre_r['village']['influenceSize'] = $infSize;
                        }

                        if ($pD && !isset($p[$pD['uid']])) {
                            $kRole = '0';
                            $kingStatus = false;
                            $kingdomIdOut = '0';
                            $kingIdOut = '0';
                            if (!empty($pD['kingdom']) && $kD) {
                                $isKing = ($kD['king'] == $pD['uid']);
                                $isDuke = ($kD['duke1'] == $pD['uid'] || $kD['duke2'] == $pD['uid'] || $kD['duke3'] == $pD['uid'] || $kD['duke4'] == $pD['uid']);
                                $kRole = ($isKing || $isDuke) ? 1 : 0;
                                $kingStatus = $isKing;
                                $kingdomIdOut = $kD['id'];
                                $kingIdOut = $kD['king'];
                            }
                            $p[$pD['uid']] = [
                                'name' => $pD['username'],
                                'tribeId' => $pD['tribe'],
                                "kingdomRole" => $kRole,
                                "kingStatus" => $kingStatus,
                                "kingdomId" => $kingdomIdOut,
                                "kingId" => $kingIdOut,
                                "spawnedOnMap" => "1471436593",
                                "active" => "1",
                            ];
                        }
                    } elseif (isset($robberMap[$now_wid])) {
                        $rb = $robberMap[$now_wid];
                        $pre_r = [
                            'id' => $now_wid,
                            'resType' => $sw ? $sw[0] : '4446',
                            'landscape' => $sw ? $sw[3] : '0',
                            'owner' => $inf,
                            'playerId' => '-1',
                            'village' => [
                                'villageId' => $now_wid,
                                'name' => $rbName,
                                'population' => '15',
                                'type' => 5,
                                'hasActiveTreasury' => false,
                                'treasures' => (int)($rb['treasure'] ?? 2),
                            ],
                            'influence' => $infs,
                            'tributeInfluences' => $infs,
                        ];
                    } else {
                        if ($sw && $sw[0] == "0") {
                            $ot = $sw[1];
                            $bn = $sw[2];
                            if ($ot != "0" && $bn != 0) {
                                $pre_r = [
                                    'id' => $now_wid,
                                    'landscape' => $sw[3],
                                    'oasis' => [
                                        "bonus" => [
                                            "1" => ($ot == 1 && ($bn == 25 || $bn == 50)) ? 25 : 0,
                                            "2" => ($ot == 2 && ($bn == 25 || $bn == 50)) ? 25 : 0,
                                            "3" => ($ot == 3 && ($bn == 25 || $bn == 50)) ? 25 : 0,
                                            "4" => ($bn == 50) ? (($ot == 4) ? 50 : 25) : (($bn == 25 && $ot == 4 ? 25 : 0)),
                                        ],
                                        "units" => [],
                                        "type" => $ot . (($bn == 50) ? "1" : "0"),
                                        "oasisStatus" => "3",
                                        "kingdomId" => "0",
                                        "kingId" => "0",
                                    ],
                                    'owner' => $inf,
                                    'influence' => $infs,
                                    'tributeInfluences' => $infs,
                                ];
                            } else {
                                $pre_r = [
                                    'id' => $now_wid,
                                    'landscape' => $sw[3],
                                    'owner' => $inf,
                                    'influence' => $infs,
                                    'tributeInfluences' => $infs,
                                ];
                            }
                        } else {
                            if ($sw !== null) {
                                $pre_r = [
                                    'id' => $now_wid,
                                    'resType' => $sw[0],
                                    'landscape' => $sw[3],
                                    'owner' => $inf,
                                    'influence' => $infs,
                                    'tributeInfluences' => $infs,
                                ];
                            } else {
                                $image = $images[(($now_x + 16384 + 32768 * ($by - $y + 16384)) % 10)];
                                $pre_r = [
                                    'id' => $now_wid,
                                    'landscape' => $image,
                                    'owner' => $inf,
                                    'influence' => $infs,
                                    'tributeInfluences' => $infs,
                                ];
                            }
                        }
                    }

                    if (!empty($wwCenters)) {
                        foreach ($wwCenters as $wwc) {
                            $dx = $now_x - $wwc[0];
                            $dy = $now_y - $wwc[1];
                            if (($dx * $dx + $dy * $dy) <= 56.25) {
                                $pre_r['wwZone'] = $wwc[2];
                                break;
                            }
                        }
                    }
                    $r[] = $pre_r;
                }
            }
            $regionsOut[$id] = $r;
        }

        return [
            'region' => $regionsOut,
            'player' => $p,
            'kingdom' => $k,
        ];
    }

    public function getRegionDetail1($id = null) {
        $id == null ? $id = $this->xy2id(0, 0) : false;
        $batch = $this->getRegionsBatch1([$id]);
        return [
            'region' => $batch['region'][$id] ?? [],
            'player' => $batch['player'],
            'kingdom' => $batch['kingdom'],
        ];
    }

    public function getRegionsBatch3($regionIds) {
        global $engine;
        if (!is_array($regionIds) || empty($regionIds)) {
            return [];
        }

        $prefix = $engine->server->prefix;
        $worldBin = $this->getStaticWorldBin($prefix);
        $regionOrigins = [];

        foreach ($regionIds as $id) {
            if ($id === "" || $id === null) {
                continue;
            }
            $b = $this->id2xy($id);
            $regionOrigins[$id] = [$b[0] * 21, $b[1] * 21];
        }

        $villageMap = [];
        $infMap = [];

        if (!empty($regionOrigins)) {
            $stmt = $engine->sql->query(
                "SELECT v.`wid`, v.`owner`, v.`pop`, v.`town`, u.`uid`, u.`tribe` FROM `{$prefix}village` v LEFT JOIN `{$prefix}user` u ON v.`owner` = u.`uid` WHERE v.`wid` > 0"
            );
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $villageMap[(int)$row['wid']] = $row;
            }

            $stmt = $engine->sql->query("SELECT `wid`, `owner` FROM `{$prefix}influence`");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $infMap[(int)$row['wid']] = $row['owner'];
            }
        }

        $images = ["1055", "1555", "1655", "3055", "3455", "3555", "3655", "1055", "1555", "1655"];
        $regionsOut = [];

        foreach ($regionIds as $id) {
            if (!isset($regionOrigins[$id])) {
                $regionsOut[$id] = [];
                continue;
            }
            $bx = $regionOrigins[$id][0];
            $by = $regionOrigins[$id][1];
            $r = [];

            for ($x = 0; $x < 21; $x++) {
                $now_x = $bx + $x;
                $base = $now_x + 16384;
                $col = [];
                $xInBounds = ($now_x >= -100 && $now_x <= 100);
                $xOffBase = ($now_x + 100) * 201;
                for ($y = 0; $y < 21; $y++) {
                    $now_y = $by + $y;
                    $now_wid = $base + 32768 * ($now_y + 16384);
                    $inf = $infMap[$now_wid] ?? 0;
                    $hasSw = false;
                    $cropAmount = 0;
                    $swImg = '0';
                    if ($xInBounds && $now_y >= -100 && $now_y <= 100) {
                        $off = ($xOffBase + ($now_y + 100)) << 3;
                        if ($worldBin[$off] === "\x01") {
                            $hasSw = true;
                            $cropAmount = ord($worldBin[$off + 3]);
                            $swImg = (string)(ord($worldBin[$off + 6]) | (ord($worldBin[$off + 7]) << 8));
                        }
                    }

                    if (isset($villageMap[$now_wid])) {
                        $v = $villageMap[$now_wid];
                        $tribe = max(1, (int)($v['tribe'] ?? 1));
                        $pop = (int)($v['pop'] ?? 1);
                        $vSize = ($pop >= 500 ? 3 : ($pop >= 250 ? 2 : ($pop >= 100 ? 1 : 0)));
                        $vType = ((int)($v['town'] ?? 0) === 1) ? 2 : 1;
                        $encodedVillage = $vType * 100 + $vSize * 10 + $tribe;
                        $col[] = [0, $inf, $encodedVillage, $cropAmount, (int)($v['uid'] ?? $v['owner'])];
                    } else {
                        if ($hasSw) {
                            $col[] = [$swImg, $inf, 0, $cropAmount];
                        } else {
                            $image = $images[(($now_x + 16384 + 32768 * ($by - $y + 16384)) % 10)];
                            $col[] = [$image, $inf, 0, 0];
                        }
                    }
                }
                $r[$x] = $col;
            }
            $regionsOut[$id] = $r;
        }

        return $regionsOut;
    }

    public function getHeatmapMaximums() {
        global $engine;
        $prefix = $engine->server->prefix;
        $maxPop = 500;
        $maxFight = 1000;
        $maxTreasures = 10;
        try {
            $rowPop = $engine->sql->query("SELECT MAX(`pop`) FROM `{$prefix}village` WHERE `wid` > 0")->fetchColumn();
            if ($rowPop && (int)$rowPop > 0) {
                $maxPop = (int)$rowPop;
            }
            $rowFight = $engine->sql->query("SELECT MAX(`attp` + `defp`) FROM `{$prefix}user`")->fetchColumn();
            if ($rowFight && (int)$rowFight > 0) {
                $maxFight = (int)$rowFight;
            }
            $cntTreas = $engine->sql->query("SELECT COUNT(*) FROM `{$prefix}village` WHERE `wid` > 0 AND `area` = -1")->fetchColumn();
            if ($cntTreas && (int)$cntTreas > 0) {
                $maxTreasures = max(1, (int)$cntTreas);
            }
        } catch (Throwable $e) {}

        return [
            4 => $maxPop,
            5 => $maxFight,
            6 => $maxTreasures,
        ];
    }

    public function getRegionsBatchHeatmap($regionIds, $heatmapType) {
        global $engine;
        if (!is_array($regionIds) || empty($regionIds)) {
            return [];
        }
        $prefix = $engine->server->prefix;
        $valMap = [];

        try {
            if ($heatmapType == 4) {
                $stmt = $engine->sql->query("SELECT `wid`, `pop` FROM `{$prefix}village` WHERE `wid` > 0");
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $valMap[(int)$row['wid']] = max(1, (int)$row['pop']);
                }
            } elseif ($heatmapType == 5) {
                $stmt = $engine->sql->query(
                    "SELECT v.`wid`, (COALESCE(u.`attp`,0) + COALESCE(u.`defp`,0)) AS `fp` FROM `{$prefix}village` v LEFT JOIN `{$prefix}user` u ON v.`owner` = u.`uid` WHERE v.`wid` > 0"
                );
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $fp = (int)$row['fp'];
                    if ($fp > 0) {
                        $valMap[(int)$row['wid']] = $fp;
                    }
                }
            } elseif ($heatmapType == 6) {
                $stmt = $engine->sql->query("SELECT `wid` FROM `{$prefix}village` WHERE `wid` > 0 AND `area` = -1");
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    $valMap[(int)$row['wid']] = 1;
                }
            }
        } catch (Throwable $e) {}

        $regionsOut = [];
        foreach ($regionIds as $id) {
            if ($id === "" || $id === null) {
                $regionsOut[$id] = [];
                continue;
            }
            $b = $this->id2xy($id);
            $bx = $b[0] * 21;
            $by = $b[1] * 21;
            $r = [];
            for ($x = 0; $x < 21; $x++) {
                $base = ($bx + $x) + 16384;
                $col = [];
                for ($y = 0; $y < 21; $y++) {
                    $now_wid = $base + 32768 * ($by + $y + 16384);
                    $col[] = $valMap[$now_wid] ?? 0;
                }
                $r[$x] = $col;
            }
            $regionsOut[$id] = $r;
        }
        return $regionsOut;
    }

    public function getRegionDetail3($id) {
        $batch = $this->getRegionsBatch3([$id]);
        return [
            'region' => $batch[$id] ?? [],
            'player' => [],
            'kingdom' => [],
        ];
    }

    public function getMapDetail($id) {
        global $engine;
        $id = (int)$id;
        $prefix = $engine->server->prefix;
        $worldBin = $this->getStaticWorldBin($prefix);
        $xy = $this->id2xy($id);
        $w = false;
        if ($xy[0] >= -100 && $xy[0] <= 100 && $xy[1] >= -100 && $xy[1] <= 100) {
            $off = (($xy[0] + 100) * 201 + ($xy[1] + 100)) << 3;
            if ($worldBin[$off] === "\x01") {
                $w = [
                    'id' => $id,
                    'fieldtype' => (string)(ord($worldBin[$off + 4]) | (ord($worldBin[$off + 5]) << 8)),
                    'oasistype' => (string)ord($worldBin[$off + 1]),
                    'bonus' => ord($worldBin[$off + 2]),
                    'image' => (string)(ord($worldBin[$off + 6]) | (ord($worldBin[$off + 7]) << 8)),
                ];
            }
        }
        if (!$w && ($xy[0] < -100 || $xy[0] > 100 || $xy[1] < -100 || $xy[1] > 100)) {
            $w = query("SELECT * FROM `{$prefix}world` WHERE `id`=?", array($id))->fetch(PDO::FETCH_ASSOC);
        }

        if (!$w) {
            $images = ["1055", "1555", "1655", "3055", "3455", "3555", "3655", "1055", "1555", "1655"];
            $xy = $this->id2xy($id);
            $img = $images[($this->xy2id($xy[0], -$xy[1]) % 10)];
            return [
                "hasNPC" => 0,
                "hasVillage" => 0,
                "isHabitable" => 0,
                "isOasis" => false,
                "isWonder" => false,
                "oasisType" => "0",
                "landscape" => $img,
                "resType" => "0",
            ];
        }

        $v = query("SELECT * FROM `{$prefix}village` WHERE `wid`=?", array($w['id']))->fetch(PDO::FETCH_ASSOC);
        $curUid = isset($_SESSION[$prefix . 'uid']) ? (int)$_SESSION[$prefix . 'uid'] : 0;
        $rb = (!$v && $curUid > 0) ? query("SELECT * FROM `{$prefix}robber` WHERE `wid`=? AND `owner`=? LIMIT 1", array($w['id'], (string)$curUid))->fetch(PDO::FETCH_ASSOC) : false;
        if (!$v && $rb) {
            $rbName = tk_t('Custom.RobberHideout', 'Robber hideout');
            $rbUnits = json_decode($rb['troop'], true);
            if (!is_array($rbUnits)) {
                $rbUnits = [1 => 2];
            }
            $rbTribe = !empty($rb['tribe']) ? (string)$rb['tribe'] : "1";
            return [
                "hasNPC" => 1,
                "hasVillage" => 0,
                "isHabitable" => 0,
                "isOasis" => false,
                "isWonder" => false,
                "oasisType" => "0",
                "landscape" => $w['image'],
                "resType" => $w['fieldtype'],
                "kingdomId" => "0",
                "playerId" => "-1",
                "playerName" => "Robber",
                "population" => "15",
                "village" => $rbName,
                "villageType" => 5,
                "tribe" => $rbTribe,
                "npcInfo" => [
                    "villageId" => (int)$w['id'],
                    "name" => $rbName,
                    "type" => 5,
                    "playerId" => "-1",
                    "tribeId" => $rbTribe,
                    "loot" => [
                        "1" => (int)($rb['wood'] ?? 0),
                        "2" => (int)($rb['clay'] ?? 0),
                        "3" => (int)($rb['iron'] ?? 0),
                        "4" => (int)($rb['crop'] ?? 0),
                    ],
                    "treasures" => (int)($rb['treasure'] ?? 0),
                    "troops" => [
                        "tribeId" => (int)$rbTribe,
                        "units" => $rbUnits,
                    ],
                ],
            ];
        }
        if ($v) {
            $u = query("SELECT `uid`, `username`, `tribe`, `kingdom` FROM `{$prefix}user` WHERE `uid`=?", array($v['owner']))->fetch(PDO::FETCH_ASSOC);
            $isWwPeak = ((string)$w['image'] === '9013');
            if (!$isWwPeak && !empty($engine->server->ww_position) && is_array($engine->server->ww_position)) {
                $pxy = $this->id2xy($id);
                foreach ($engine->server->ww_position as $wwPos) {
                    if ((int)$wwPos[0] === (int)$pxy[0] && (int)$wwPos[1] === (int)$pxy[1]) {
                        $isWwPeak = true;
                        break;
                    }
                }
            }
            return [
                "hasNPC" => 0,
                "hasVillage" => "1",
                "isHabitable" => 0,
                "isOasis" => false,
                "isWonder" => $isWwPeak,
                "oasisType" => "0",
                "landscape" => $w['image'],
                "resType" => $w['fieldtype'],
                "kingdomId" => $u ? (string)($u['kingdom'] ?? "0") : "0",
                "playerId" => $u ? $u['uid'] : $v['owner'],
                "playerName" => $u ? $u['username'] : "",
                "population" => $v['pop'],
                "village" => $v['vname'],
                "tribe" => $u ? $u['tribe'] : "1",
            ];
        } else {
            if ($w['fieldtype'] == "0") {
                if ($w['oasistype'] != "0" && $w['bonus'] != "0") {
                    $unit = query("SELECT `unit` FROM `{$prefix}troop_stay` WHERE `wid`=? AND `owner`=? LIMIT 1;", [(string)$id, '0'])->fetch(PDO::FETCH_ASSOC);
                    $troop = ['units' => [], 'tribeId' => 4];
                    if ($unit && !empty($unit['unit'])) {
                        $uData = $engine->unit->getUnit($unit['unit']);
                        if (is_array($uData) && isset($uData['data']) && is_array($uData['data'])) {
                            $troop = $uData['data'];
                            $troop['tribeId'] = 4;
                        }
                    }

                    return array(
                        "hasNPC" => 0,
                        "hasVillage" => 0,
                        "isHabitable" => 0,
                        "isOasis" => true,
                        "oasisType" => $w['oasistype'] . (($w['bonus'] == "50") ? "1" : "0"),
                        "oasisBonus" => array(
                            "1" => ($w['oasistype'] == 1 && ($w['bonus'] == "25" || $w['bonus'] == "50")) ? 25 : 0,
                            "2" => ($w['oasistype'] == 2 && ($w['bonus'] == "25" || $w['bonus'] == "50")) ? 25 : 0,
                            "3" => ($w['oasistype'] == 3 && ($w['bonus'] == "25" || $w['bonus'] == "50")) ? 25 : 0,
                            "4" => ($w['bonus'] == "50") ? (($w['oasistype'] == 4) ? 50 : 25) : (($w['bonus'] == "25" && $w['oasistype'] == 4 ? 25 : 0)),
                        ),
                        "troops" => $troop,
                        "landscape" => $w['image'],
                        "resType" => "0",
                        "kingdomId" => 0,
                        "ownKingdomInfluence" => 0,
                        "defBonus" => 0,
                        "ownRank" => 0,
                        "playersWithTroops" => array(),
                        "oasisStatus" => "1",
                        "ownTroops" => null,
                    );
                } else {
                    $isWwPeak = ((string)$w['image'] === '9013');
                    if (!$isWwPeak && !empty($engine->server->ww_position) && is_array($engine->server->ww_position)) {
                        $pxy = $this->id2xy($id);
                        foreach ($engine->server->ww_position as $wwPos) {
                            if ((int)$wwPos[0] === (int)$pxy[0] && (int)$wwPos[1] === (int)$pxy[1]) {
                                $isWwPeak = true;
                                break;
                            }
                        }
                    }
                    return array(
                        "hasNPC" => 0,
                        "hasVillage" => 0,
                        "isHabitable" => 0,
                        "isOasis" => false,
                        "isWonder" => $isWwPeak,
                        "oasisType" => "0",
                        "landscape" => $w['image'],
                        "resType" => $w['fieldtype'],
                    );
                }
            } else {
                if ($id == 536887296) {
                    return [
                        "hasNPC" => 0,
                        "hasVillage" => 0,
                        "isHabitable" => 0,
                        "isOasis" => false,
                        "isWonder" => true,
                        "oasisType" => "0",
                        "landscape" => $w['image'],
                        "resType" => $w['fieldtype'],
                    ];
                } else {
                    return [
                        "hasNPC" => 0,
                        "hasVillage" => 0,
                        "isHabitable" => $w['fieldtype'] == 0 ? 0 : 1,
                        "isOasis" => false,
                        "oasisType" => "0",
                        "landscape" => $w['image'],
                        "resType" => $w['fieldtype'],
                    ];
                }
            }
        }
    }

    public function calInf($wid) {
        global $engine;

        $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$wid])->fetch(PDO::FETCH_ASSOC);

        $now_wid = $wid;
        $now_x = $this->id2xy($wid)[0];
        $now_y = $this->id2xy($wid)[1];
        $now_village = $v;

        //Get Player data
        $pD = $engine->account->getByVillage($v['wid']);

        //Prepare Kingdom data
        if ($pD['kingdom'] != 0) {
            $kD = $engine->kingdom->getData($pD['kingdom']);
            $k[$pD['kingdom']] = [
                "tag" => $kD['tag']
            ];

            //Prepare influence
            if ($now_village['area'] == -1) {
                $infSize = 4.2;
                if ($now_village['pop'] < 500) {
                    $infSize = 3.2;
                }
                if ($now_village['pop'] < 250) {
                    $infSize = 2.3;
                }
                if ($now_village['pop'] < 100) {
                    $infSize = 1.3;
                }
                $infPoint = $now_village['pop'];
            } else {
                $infSize = 0;
                $infPoint = 0;
            }

            //Calculate influence point & owner
            for ($xi = -$infSize; $xi < $infSize; $xi++) {
                for ($yi = -$infSize; $yi < $infSize; $yi++) {
                    $now_inf_wid = $this->xy2id(round($now_x + $xi), round($now_y + $yi));
                    $have_data = ($this->getInf($now_inf_wid)) ? true : false;
                    $field_in_inf = $this->getInf($now_inf_wid);
                    $owner = 0;
                    $point_inf_max = 0;

                    if ($this->getDistance($now_inf_wid, $now_wid) < $infSize) {
                        if ($now_village['area'] == -1) {
                            //Check for have king array
                            if (!isset($field_in_inf['kingdom'][$kD['king']])) {
                                $field_in_inf['kingdom'][$kD['king']] = [];
                            }
                            //Calculate this village influence point
                            $field_in_inf['kingdom'][$kD['king']][$now_wid] = ($infPoint == 0 || $this->getDistance($now_inf_wid, $now_wid) == 0) ? 0 : $infPoint / $this->getDistance($now_inf_wid, $now_wid);
                            $owner = $kD['king'];
                            $point_inf_max = $field_in_inf['kingdom'][$kD['king']][$now_wid];
                        } else {
                            //Delete village from influence list
                            if (isset($field_in_inf['kingdom'][$kD['king']])) {
                                if (isset($field_in_inf['kingdom'][$kD['king']][$now_wid])) {
                                    unset($field_in_inf['kingdom'][$kD['king']][$now_wid]);
                                }
                            }
                        }

                        //Calculate all village influence point
                        foreach ($field_in_inf['kingdom'] as $king => $villageIds) {
                            $king_inf_point = 0;
                            foreach ($villageIds as $villageId) {
                                $v = query("SELECT * FROM `{$engine->server->prefix}village` WHERE `wid`=?", [$villageId])->fetch(PDO::FETCH_ASSOC);
                                if ($v['area'] == -1) {
                                    $infPoint = $v['pop'];
                                    $field_in_inf['kingdom'][$king][$villageId] = ($infPoint == 0 || $this->getDistance($now_inf_wid, $now_wid) == 0) ? 0 : $infPoint / $this->getDistance($now_inf_wid, $villageId);
                                    $king_inf_point += $field_in_inf['kingdom'][$king][$villageId];
                                } else {
                                    unset($field_in_inf['kingdom'][$king][$villageId]);
                                }
                            }
                            if ($point_inf_max < $king_inf_point) {
                                $owner = $king;
                                $point_inf_max = $king_inf_point;
                            }
                        }
                        if ($have_data) {
                            query("UPDATE `{$engine->server->prefix}influence` SET `owner`=?,`kingdom`=? WHERE `wid`=?;", [$owner, json_encode($field_in_inf['kingdom']), $now_inf_wid]);
                        } else {
                            query("INSERT INTO `{$engine->server->prefix}influence` (`wid`,`owner`,`kingdom`) VALUES (?,?,?);", [$now_inf_wid, $owner, json_encode($field_in_inf['kingdom'])]);
                        }
                        if ($field_in_inf['owner'] != $owner) {
                            $engine->auto->emitEvent([
                                "name" => "invalidateCache",
                                "data" => "MapDetails:{$now_inf_wid}",
                            ]);
                            $engine->auto->emitEvent([
                                "name" => "mapChanged",
                                "data" => $now_inf_wid,
                            ]);
                        }
                    }
                }
            }
        }
    }

    public function getInf($wid, $field = null) {
        global $engine;

        $r = query("SELECT * FROM `{$engine->server->prefix}influence` WHERE `wid`=?;", [$wid])->fetch(PDO::FETCH_ASSOC);
        if ($r) {
            $r['kingdom'] = json_decode($r['kingdom'], true);
            if (!$r['kingdom']) {
                $r['kingdom'] = [];
            }
        }
        if ($field === null) {
            return $r;
        } else {
            if (isset($r[$field])) {
                return $r[$field];
            } else {
                if ($field == 'owner') {
                    return 0;
                } elseif ($field == 'kingdom') {
                    return [];
                }
            }
        }
    }

}
