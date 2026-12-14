<?php

class Server {

    function listServer($full = false) {
        global $engine;
        $ss = query("SELECT * FROM `global_server_data` WHERE `installed`=1 AND (`ended`=0 OR `ended` IS NULL)")->fetchAll(PDO::FETCH_ASSOC);
        $r = [];
        $email = !empty($_SESSION['lobby_email']) ? $_SESSION['lobby_email'] : '';
        foreach ($ss as $s) {
            try {
                if (!empty($email)) {
                    $sdq = query("SELECT * FROM `{$s['prefix']}user` WHERE `email`=?;", [$email]);
                    if ($sdq && $sdq->rowCount() == 0) {
                        $r[] = $this->getInfo($s);
                    }
                } else {
                    $r[] = $this->getInfo($s);
                }
            } catch (Exception $e) {}
        }
        return $r;
    }

    public function getInfo($world) {
        global $engine;

        if (!is_array($world)) {
            $world = query("SELECT * FROM `global_server_data` WHERE `sid`=?;", [$world])->fetch(PDO::FETCH_ASSOC);
        }
        if (!$world) {
            return [];
        }

        $reg = 0;
        $t1 = 0;
        $t2 = 0;
        $t3 = 0;
        $activePlayers = 0;
        $onlinePlayers = 0;
        $wwLevel = 0;

        try {
            $prefix = $world['prefix'];
            $reg = (int) query("SELECT COUNT(*) FROM `{$prefix}user`")->fetchColumn();
            $t1 = (int) query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `tribe`=1")->fetchColumn();
            $t2 = (int) query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `tribe`=2")->fetchColumn();
            $t3 = (int) query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `tribe`=3")->fetchColumn();

            $activePlayers = (int) query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `lastLogin` > (UNIX_TIMESTAMP() - 86400 * 7)")->fetchColumn();
            $onlinePlayers = (int) query("SELECT COUNT(*) FROM `{$prefix}user` WHERE `lastLogin` > (UNIX_TIMESTAMP() - 3600)")->fetchColumn();

            $wwRes = query("SELECT COALESCE(MAX(level), 0) FROM `{$prefix}field` WHERE `type`=40")->fetchColumn();
            $wwLevel = intval($wwRes);
        } catch (Exception $e) {}

        if ($activePlayers <= 0) $activePlayers = max(1, $reg);
        if ($onlinePlayers <= 0) $onlinePlayers = max(1, min(15, $activePlayers));

        $speedGame = !empty($world['speed_world']) ? intval($world['speed_world']) : 1;
        $speedTroops = !empty($world['speed_unit']) ? intval($world['speed_unit']) : 1;
        $baseUrl = !empty($world['folder']) ? rtrim($world['folder'], '/') : 'http://ks1.localtest.me';
        $startTime = !empty($world['start']) ? intval($world['start']) : time();
        $daysSinceStart = max(1, round((time() - $startTime) / 86400));

        $srvCountry = !empty($world['country']) ? strtolower(trim((string)$world['country'])) : 'en';
        $srvRegion = !empty($world['region']) ? trim((string)$world['region']) : ($srvCountry === 'en' ? 'international' : $srvCountry);

        $r = [
            "consumersId" => (int) $world['sid'],
            "identifier" => "travian-ks-" . $srvCountry . "-" . $world['tag'],
            "country" => $srvCountry,
            "region" => $srvRegion,
            "status" => 2,
            "gameId" => 30,
            "applicationId" => "travian-ks",
            "applicationCountryId" => $srvCountry,
            "applicationInstanceId" => $world['tag'],
            "worldName" => $world['name'],
            "worldStartTime" => $startTime,
            "playersRegistered" => $reg,
            "playersActive" => $activePlayers,
            "playersOnline" => $onlinePlayers,
            "worldCapacity" => 5000,
            "recommended" => (int) $world['recommended'],
            "blacklisted" => 0,
            "baseUrl" => $baseUrl,
            "daysSinceStart" => $daysSinceStart,
            "speedGame" => $speedGame,
            "speedTroops" => $speedTroops,
            "specialRules" => ["none"],
            "canTransferMoney" => 1,
            "tribes" => [
                "1" => $t1,
                "2" => $t2,
                "3" => $t3,
            ],
            "wwIsActivated" => ($wwLevel > 0 ? 1 : 0),
            "currentWWLevel" => $wwLevel,
            "maxWWLevel" => 100,
        ];
        return $r;
    }

    public function getServerInfo($world) {
        global $engine;
        return query("SELECT * FROM `global_server_data` WHERE `sid`=?;", array($world))->fetch(PDO::FETCH_ASSOC);
    }

    public function sittler($world) {
        global $engine;
    }

}
