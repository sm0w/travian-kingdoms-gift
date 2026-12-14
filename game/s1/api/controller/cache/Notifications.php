<?php

if ($action[2] == "") {
    $r = array(
        "name" => "Collection:Notifications:",
        "data" => array(
            "operation" => 1,
            "cache" => $engine->notification->getAll(),
        ),
    );
} else {
    if ($action[2] == "inGameHelp") {
        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
        $helpCache = [];
        if ($uid > 0) {
            try {
                $rows = query("SELECT * FROM `{$engine->server->prefix}in_game_help` WHERE `uid`=? AND `dismissed`=0 ORDER BY `id` ASC", [$uid])->fetchAll(PDO::FETCH_ASSOC);
                foreach ($rows as $row) {
                    $helpCache[] = [
                        'name' => 'Notifications:' . $row['helpType'],
                        'data' => [
                            'pId' => (string)$uid,
                            'type' => $row['helpType'],
                            'count' => 1,
                            'time' => (string)$row['createdAt'],
                            'itemId' => 0,
                        ],
                    ];
                }
            } catch (Throwable $e) {}
        }
        $r = array(
            'name' => 'Collection:Notifications:inGameHelp',
            'data' => array(
                'operation' => 1,
                'cache' => $helpCache,
            ),
        );
    } elseif ($action[2] == "timed") {
        $r = array(
            'name' => 'Collection:Notifications:timed',
            'data' => array(
                'cache' => array(
                    /*array(
                        'name' => 'Notifications:73',
                        'data' => array(
                            'pId' => $_SESSION[$engine->server->prefix.'uid'],
                            'type' => 73,
                            'count' => 1,
                            'time' => '1455804000',
                            'itemId' => 0,
                            'expireTime' => time() + 3600,
                        ),
                    ),
                    array(
                        'name' => 'Notifications:74',
                        'data' => array(
                            'pId' => $_SESSION[$engine->server->prefix.'uid'],
                            'type' => 74,
                            'count' => 1,
                            'time' => '1455804000',
                            'itemId' => 0,
                            'expireTime' => time() + 3600,
                        ),
                    ),
                    array(
                        'name' => 'Notifications:75',
                        'data' => array(
                            'pId' => $_SESSION[$engine->server->prefix.'uid'],
                            'type' => 75,
                            'count' => 1,
                            'time' => '1455804000',
                            'itemId' => 0,
                            'expireTime' => time() + 3600,
                        ),
                    ),
                    array(
                        'name' => 'Notifications:76',
                        'data' => array(
                            'pId' => $_SESSION[$engine->server->prefix.'uid'],
                            'type' => 76,
                            'count' => 1,
                            'time' => '1455804000',
                            'itemId' => 0,
                            'expireTime' => time() + 3600,
                        ),
                    ),
                    array(
                        'name' => 'Notifications:78',
                        'data' => array(
                            'pId' => $_SESSION[$engine->server->prefix.'uid'],
                            'type' => 78,
                            'count' => 1,
                            'time' => '1455804000',
                            'itemId' => 0,
                            'expireTime' => time() + 3600,
                        ),
                    ),
                    array(
                        'name' => 'Notifications:79',
                        'data' => array(
                            'pId' => $_SESSION[$engine->server->prefix.'uid'],
                            'type' => 79,
                            'count' => 1,
                            'time' => '1455804000',
                            'itemId' => 0,
                            'expireTime' => time() + 3600,
                        ),
                    ),
                    array(
                        'name' => 'Notifications:80',
                        'data' => array(
                            'pId' => $_SESSION[$engine->server->prefix.'uid'],
                            'type' => 80,
                            'count' => 1,
                            'time' => '1455804000',
                            'itemId' => 0,
                            'expireTime' => time() + 3600,
                        ),
                    ),
                    array(
                        'name' => 'Notifications:81',
                        'data' => array(
                            'pId' => $_SESSION[$engine->server->prefix.'uid'],
                            'type' => 81,
                            'count' => 1,
                            'time' => '1455804000',
                            'itemId' => 0,
                            'expireTime' => time() + 3600,
                        ),
                    ),*/
                    array(
                        'name' => 'Notifications:82',
                        'data' => array(
                            'pId' => $_SESSION[$engine->server->prefix.'uid'],
                            'type' => 82,
                            'count' => 1,
                            'time' => '1455374466',
                            'itemId' => 0,
                            'expireTime' => 0,
                        ),
                    ),
                ),
                'operation' => 1,
            ),
        );
    } else {
        $r = array(
            "name" => "Collection:Notifications:" . $action[2],
            "data" => array(
                "operation" => 1,
                "cache" => array()
            )
        );
    }
}

//["message",{"response":[],"cache":[{"name":"Collection:Notifications:inGameHelp","data":{"cache":[{"name":"Notifications:Kingdom_MapAndDetailView","data":""}],"operation":3}}]
