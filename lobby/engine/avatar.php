<?php

class Avatar {

    public function get($data) {
        global $engine;

        return [
            "name" => "AvatarInformation:{$data['avatarId']}",
            "data" => [
                "avatarIdentifier" => $data['avatarId'],
                "userAccountIdentifier" => $data['userId'],
                "population" => isset($data['pop']) ? (string)$data['pop'] : "0",
                "ranking" => isset($data['rank']) ? intval($data['rank']) : 1,
                "villages" => isset($data['villages']) ? intval($data['villages']) : 1,
                "lastLogin" => $data['login'],
                "lastClick" => $data['login'],
                "buildingQueue" => 0,
                "buildingQueueMaster" => 0,
                "incomingAttacks" => 0,
                "nextIncomingAttack" => 0,
                "signupTime" => "1",
                "deletionTime" => "0",
                "spawnedOnMap" => intval($data['spawn'])
            ],
        ];
    }

    public function getAll() {
        global $engine;

        $servers = query("SELECT * FROM `global_server_data` WHERE `installed`=1")->fetchAll(PDO::FETCH_ASSOC);
        $collection = [];
        $r = [];

        $uid = isset($_SESSION['lobby_uid']) ? intval($_SESSION['lobby_uid']) : 1;
        $email = !empty($_SESSION['lobby_email']) ? $_SESSION['lobby_email'] : '';
        if (empty($email) && $uid > 0) {
            $uRow = query("SELECT email FROM `global_user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
            if ($uRow) {
                $email = $uRow['email'];
                $_SESSION['lobby_email'] = $email;
            }
        }
        $u = $uid > 0 ? query("SELECT avatar_id FROM `global_user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC) : null;
        $userAvatarId = !empty($u['avatar_id']) ? intval($u['avatar_id']) : 0;

        foreach ($servers as $s) {
            // Always push GameWorld:sid into cache
            $gwInfo = $engine->server->getInfo($s);
            $r[] = [
                "name" => "GameWorld:{$s['sid']}",
                "data" => $gwInfo
            ];

            if (empty($email)) continue;
            try {
                $sdq = query("SELECT * FROM `{$s['prefix']}user` WHERE `email`=?;", [$email]);
                if ($sdq && $sdq->rowCount() >= 1) {
                    $sd = $sdq->fetch(PDO::FETCH_ASSOC);
                    $avatar = !empty($sd['avatar']) ? intval($sd['avatar']) : ($userAvatarId > 0 ? $userAvatarId : intval($sd['uid']));

                    $vRow = query("SELECT COUNT(*) as vcount, COALESCE(SUM(pop), 0) as totalpop FROM `{$s['prefix']}village` WHERE `owner`=?", [$sd['uid']])->fetch(PDO::FETCH_ASSOC);
                    $pop = $vRow ? intval($vRow['totalpop']) : 0;
                    $villages = $vRow ? intval($vRow['vcount']) : 1;

                    $rank = 1;
                    try {
                        $rankRow = query("SELECT COUNT(*) + 1 as `pos` FROM `{$s['prefix']}village` WHERE `pop` > ?", [$pop])->fetch(PDO::FETCH_ASSOC);
                        if ($rankRow && isset($rankRow['pos'])) {
                            $rank = intval($rankRow['pos']);
                        }
                    } catch (Exception $re) {}

                    $loginTime = !empty($sd['lastLogin']) ? intval($sd['lastLogin']) : time();
                    $spawnVal = intval($sd['spawn'] ?? 0);
                    $tutVal = intval($sd['tutorial'] ?? 0);
                    if ($spawnVal <= 0 && ($tutVal >= 20 || $villages > 0)) {
                        $spawnVal = $loginTime > 0 ? $loginTime : time();
                        try {
                            query("UPDATE `{$s['prefix']}user` SET `spawn`=? WHERE `uid`=?", [(string)$spawnVal, $sd['uid']]);
                        } catch (Exception $se) {}
                    }

                    $data = [
                        "avatarId" => $avatar,
                        "userId" => $uid,
                        "spawn" => $spawnVal,
                        "login" => $loginTime,
                        "pop" => $pop,
                        "villages" => $villages,
                        "rank" => $rank
                    ];

                    $srvCountry = !empty($s['country']) ? strtolower(trim((string)$s['country'])) : 'en';
                    $infoItem = $this->get($data);
                    $avatarItem = [
                        "name" => "Avatar:$avatar",
                        "data" => [
                            "consumersId" => intval($s['sid']),
                            "userAccountIdentifier" => $uid,
                            "avatarIdentifier" => $avatar,
                            "avatarName" => $sd['username'],
                            "accountName" => $sd['username'],
                            "worldName" => $s['name'],
                            "country" => $srvCountry,
                            "isBanned" => false,
                            "isSuspended" => false,
                            "limitation" => 0,
                            "suspensionTime" => 0,
                            "banReason" => 0,
                            "banPaymentProvider" => ""
                        ],
                    ];

                    $r[] = $infoItem;
                    $r[] = $avatarItem;
                    $collection[] = $avatarItem;
                }
            } catch (Exception $e) {}
        }

        $r[] = [
            "name" => "Collection:Avatar:",
            "data" => [
                "operation" => 1,
                "cache" => $collection,
            ]
        ];

        return $r;
    }

    public function getImage() {
        global $engine;

        $email = !empty($_SESSION['lobby_email']) ? $_SESSION['lobby_email'] : '';
        if (empty($email) && !empty($_SESSION['lobby_uid'])) {
            $uRow = query("SELECT email FROM `global_user` WHERE `uid`=?", [$_SESSION['lobby_uid']])->fetch(PDO::FETCH_ASSOC);
            if ($uRow) $email = $uRow['email'];
        }

        $avatars = query("SELECT * FROM `global_avatar` WHERE `email`=?", [$email])->fetchAll(PDO::FETCH_ASSOC);
        $cache = [];
        foreach ($avatars as $avt) {
            $cache[] = [
                "name" => "AvatarImage:{$avt['id']}",
                "data" => [
                    "avatarIdentifier" => intval($avt['id']),
                    "gender" => intval($avt['gender']),
                    "hairColor" => intval($avt['hairColor']),
                    "face" => [
                        "beard" => intval($avt['beard']),
                        "ear" => intval($avt['ear']),
                        "eye" => intval($avt['eye']),
                        "eyebrow" => intval($avt['eyebrow']),
                        "hair" => intval($avt['hair']),
                        "mouth" => intval($avt['mouth']),
                        "nose" => intval($avt['nose']),
                    ]
                ]
            ];
        }
        return [
            "name" => "Collection:AvatarImage:",
            "data" => [
                "cache" => $cache,
                "operation" => 1
            ]
        ];
    }

    public function getAvatarImage($aid) {
        $avt = query("SELECT * FROM `global_avatar` WHERE `id`=?", [$aid])->fetch(PDO::FETCH_ASSOC);
        if (!$avt) {
            $avt = ['id' => $aid, 'gender' => 0, 'hairColor' => 0, 'beard' => 0, 'ear' => 0, 'eye' => 0, 'eyebrow' => 0, 'hair' => 0, 'mouth' => 0, 'nose' => 0];
        }
        return [
            "name" => "AvatarImage:{$aid}",
            "data" => [
                "avatarIdentifier" => intval($avt['id']),
                "gender" => intval($avt['gender']),
                "hairColor" => intval($avt['hairColor']),
                "face" => [
                    "beard" => intval($avt['beard']),
                    "ear" => intval($avt['ear']),
                    "eye" => intval($avt['eye']),
                    "eyebrow" => intval($avt['eyebrow']),
                    "hair" => intval($avt['hair']),
                    "mouth" => intval($avt['mouth']),
                    "nose" => intval($avt['nose']),
                ]
            ]
        ];
    }

    public function getUserAccountImage($uid) {
        $u = query("SELECT * FROM `global_user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
        $aid = !empty($u['avatar_id']) ? intval($u['avatar_id']) : 0;
        $avt = null;
        if ($aid > 0) {
            $avt = query("SELECT * FROM `global_avatar` WHERE `id`=?", [$aid])->fetch(PDO::FETCH_ASSOC);
        }
        if (!$avt && !empty($u['email'])) {
            $avt = query("SELECT * FROM `global_avatar` WHERE `email`=? ORDER BY `id` ASC LIMIT 1", [$u['email']])->fetch(PDO::FETCH_ASSOC);
            if ($avt) {
                $aid = intval($avt['id']);
                query("UPDATE `global_user` SET `avatar_id`=? WHERE `uid`=?", [$aid, $uid]);
            }
        }
        if (!$avt) {
            $avt = ['id' => 1, 'gender' => 0, 'hairColor' => 0, 'beard' => 0, 'ear' => 0, 'eye' => 0, 'eyebrow' => 0, 'hair' => 0, 'mouth' => 0, 'nose' => 0];
            $aid = 1;
        }
        return [
            "name" => "UserAccountImage:{$uid}",
            "data" => [
                "avatarIdentifier" => intval($aid),
                "userAccountIdentifier" => intval($uid),
                "gender" => intval($avt['gender']),
                "hairColor" => intval($avt['hairColor']),
                "face" => [
                    "beard" => intval($avt['beard']),
                    "ear" => intval($avt['ear']),
                    "eye" => intval($avt['eye']),
                    "eyebrow" => intval($avt['eyebrow']),
                    "hair" => intval($avt['hair']),
                    "mouth" => intval($avt['mouth']),
                    "nose" => intval($avt['nose']),
                ]
            ]
        ];
    }

    public function renderPortrait($aid, $size = '125') {
        $avt = query("SELECT * FROM `global_avatar` WHERE `id`=?", [$aid])->fetch(PDO::FETCH_ASSOC);
        if (!$avt) {
            $avt = ['id' => $aid, 'gender' => 0, 'hairColor' => 1, 'beard' => 0, 'ear' => 0, 'eye' => 0, 'eyebrow' => 0, 'hair' => 0, 'mouth' => 0, 'nose' => 0];
        }

        $colors = ['black', 'brown', 'grey', 'red', 'yellow', 'whiteblonde', 'brightbrown', 'blueblack'];
        $genders = ['male', 'female'];

        $gender = isset($genders[$avt['gender']]) ? $genders[$avt['gender']] : 'male';
        $hairColor = isset($colors[$avt['hairColor']]) ? $colors[$avt['hairColor']] : 'brown';
        $subDir = ($size == '350' || $size == 'big') ? '350x350' : '125x125';
        $baseDir = dirname(__FILE__) . "/../../cdn/0.66/layout/images/heroAvatar/{$gender}/head/{$subDir}";

        $layers = [];
        $layers[] = "{$baseDir}/ear/ear{$avt['ear']}.png";
        $layers[] = "{$baseDir}/face0.png";
        $layers[] = "{$baseDir}/eye/eye{$avt['eye']}.png";
        $layers[] = "{$baseDir}/eyebrow/eyebrow{$avt['eyebrow']}.png";
        $layers[] = "{$baseDir}/mouth/mouth{$avt['mouth']}.png";
        if ($gender == 'male' && $avt['beard'] > 0) {
            $layers[] = "{$baseDir}/beard/beard{$avt['beard']}-{$hairColor}.png";
        }
        $layers[] = "{$baseDir}/nose/nose{$avt['nose']}.png";
        $layers[] = "{$baseDir}/hair/hair{$avt['hair']}-{$hairColor}.png";

        $w = ($subDir == '350x350') ? 350 : 125;
        $h = $w;
        $canvas = imagecreatetruecolor($w, $h);
        imagesavealpha($canvas, true);
        $trans = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefill($canvas, 0, 0, $trans);

        foreach ($layers as $file) {
            if (file_exists($file)) {
                $img = imagecreatefrompng($file);
                imagecopy($canvas, $img, 0, 0, 0, 0, $w, $h);
                imagedestroy($img);
            }
        }

        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=86400');
        imagepng($canvas);
        imagedestroy($canvas);
        exit();
    }
}
