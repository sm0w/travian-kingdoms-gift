<?php

class Database {

    function listServer() {
        global $engine;
        $sql = "SELECT * FROM `global_server_data` WHERE `installed`=1";
        $s = query($sql)->fetchAll();
        $r = array();
        for ($i = 0; $i < count($s); $i++) {
            $pop = 0;
            try {
                $pop = (string) query("SELECT COUNT(*) FROM `".$s[$i]['prefix']."user`")->fetchColumn();
            } catch (Exception $e) {}
            $r[$i] = array(
                "applicationId" => "travian-ks",
                "applicationCountryId" => "en",
                "applicationInstanceId" => $s[$i]['tag'],
                "title" => $s[$i]['name'],
                "status" => "active",
                "serverAge" => round((time()-$s[$i]['start'])/86400),
                "population" => (string) $pop,
                "isInMaintenance" => (int) $s[$i]['maintenance'],
                "recommended" => (int) $s[$i]['recommended'],
                "additionalInfo" => array($s[$i]),
                "beta" => 0,
            );
        }
        return $r;
    }
    
    public function msid($email="abcdefghijklmnopqrstuvwxyz") {
        $token = rand(0,1000);
        $token = $token.$email.rand(1000,10000);
        $token = hash('adler32', $token);
        $token = time() . $token;
        $token = hash('crc32b', $token);
        if (empty($email)) {
            // If email is empty, look up active user by IP or return false
            $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';
            $fallback = query("SELECT * FROM `global_msid` WHERE `ip`=? ORDER BY `id` DESC LIMIT 1;", [$ip])->fetch(PDO::FETCH_ASSOC);
            if ($fallback) {
                return $fallback['token'];
            }
            $firstUser = query("SELECT `email` FROM `global_user` ORDER BY `uid` ASC LIMIT 1;")->fetch(PDO::FETCH_ASSOC);
            if ($firstUser) {
                $email = $firstUser['email'];
            } else {
                return false;
            }
        }

        $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';
        $token = $token . hash('crc32', $token);
        
        $q = query("SELECT * FROM `global_msid` WHERE `email`=? AND `ip`=?", array($email, $ip));
        if ($q->rowCount() >= 1) {
            $t = $q->fetch(PDO::FETCH_ASSOC);
            $token = $t['token'];
        } else {
            query("DELETE FROM `global_msid` WHERE `email`=? AND `ip`=?", array($email, $ip));
            query("INSERT INTO `global_msid` (`token`,`email`,`ip`) VALUES (?,?,?);", array($token, $email, $ip));
        }
        return $token;
    }
    
    public function getServerInfo($world){
        global $engine;
        return query("SELECT * FROM `global_server_data` WHERE `sid`=?;",array($world))->fetch();
    }
}

