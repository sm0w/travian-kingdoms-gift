<?php

class Cache {

    public function getAll() {
        global $engine;

        $json = array('cache' => array());

        $ownVillages = $engine->village->getAll('own');
        if (count($ownVillages) > 0) {
            $curVillage = null;
            if (!empty($_COOKIE['village'])) {
                foreach ($ownVillages as $ov) {
                    if (isset($ov['villageId']) && $ov['villageId'] == $_COOKIE['village']) {
                        $curVillage = $_COOKIE['village'];
                        break;
                    }
                }
            }
            if (!$curVillage) {
                $curVillage = $ownVillages[0]['villageId'];
                $_COOKIE['village'] = $curVillage;
                @setcookie('village', $curVillage, time() + 86400 * 30, '/');
            }

            $json['cache'][count($json['cache'])] = $engine->unit->getTraining($curVillage);
            $json['cache'][count($json['cache'])] = $engine->building->getQueue($curVillage);
            $json['cache'][count($json['cache'])] = $engine->building->getBuildings($curVillage);
            $json['cache'][count($json['cache'])] = $engine->unit->getStay($curVillage);
            $json['cache'][count($json['cache'])] = $engine->move->get($curVillage);
            $json['cache'][count($json['cache'])] = array(
                'name' => 'Collection:Troops:trapped:' . $curVillage,
                'data' => array(
                    'cache' => array(),
                    'operation' => 1,
                ),
            );
            $json['cache'][count($json['cache'])] = array(
                'name' => 'Collection:Troops:elsewhere:' . $curVillage,
                'data' => array(
                    'cache' => array(),
                    'operation' => 1,
                ),
            );
            $json['cache'][count($json['cache'])] = $engine->hero->get($_SESSION[$engine->server->prefix . 'uid']);
            $json['cache'][count($json['cache'])] = $engine->hero->getFace($_SESSION[$engine->server->prefix . 'uid'], $_SESSION[$engine->server->prefix . 'avatar']);
        }
        $json['cache'][count($json['cache'])] = array(
            'name' => 'Collection:Village:own',
            'data' => array(
                'cache' => $engine->village->getAll('own'),
                'operation' => 1,
            ),
        );
        $json['cache'][count($json['cache'])] = array(
            'name' => 'Collection:PlayerProgressTrigger:',
            'data' => array(
                'cache' => array(),
                'operation' => 1,
            )
        );
        $json['cache'][count($json['cache'])] = array(
            'name' => 'Collection:Notifications:',
            'data' => array(
                'cache' => $engine->notification->getAll($_SESSION[$engine->server->prefix . 'uid'], false),
                'operation' => 1,
            )
        );
        $json['cache'][count($json['cache'])] = array(
            'name' => 'Collection:Notifications:timed',
            'data' => array(
                'cache' => $engine->notification->getAll($_SESSION[$engine->server->prefix . 'uid'], true),
                'operation' => 1,
            )
        );
        $notes = [];
        if (!empty($_SESSION[$engine->server->prefix . 'uid'])) {
            $nRows = query("SELECT * FROM `{$engine->server->prefix}notepad` WHERE `owner` = ? ORDER BY `id` ASC;", [$_SESSION[$engine->server->prefix . 'uid']])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($nRows as $nr) {
                $notes[] = [
                    'name' => 'Notepad:' . $nr['id'],
                    'data' => [
                        'id' => (int)$nr['id'],
                        'positionX' => (float)$nr['x'],
                        'positionY' => (float)$nr['y'],
                        'sizeX' => (float)$nr['width'],
                        'sizeY' => (float)$nr['height'],
                        'text' => (string)$nr['text'],
                    ],
                ];
            }
        }
        $json['cache'][count($json['cache'])] = array(
            'name' => 'Collection:Notepad:',
            'data' => array(
                'cache' => $notes,
                'operation' => 1,
            )
        );
        $json['cache'][count($json['cache'])] = $engine->account->getAjax($_SESSION[$engine->server->prefix . 'uid']);
        $json['cache'][count($json['cache'])] = $engine->setting->getAll(true);
        $json['cache'][count($json['cache'])] = array(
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
        return $json['cache'];
    }

}
