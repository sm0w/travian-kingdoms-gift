<?php

/*
 * Develop by Phumin Chanthalert from Thailand
 * Facebook : http://fb.com/phoomin2012
 * Tel. : 091-8585234 (Thai mobile)
 * Copy Rigth © Phumin Chanthalert.
 */

class Database {

    public function listServer() {
        global $engine;
        $sql = "SELECT * FROM `global_server_data`";
        $q = query($sql, []);
        while ($s = $q->fetch(PDO::FETCH_ASSOC)) {
            $s['ww_position'] = json_decode($s['ww_position']);
            $r[] = $s;
        }
        return $r;
    }

    public function getServer() {
        global $engine;
        $cacheDir = __DIR__ . '/cache_data';
        $cacheFile = $cacheDir . '/server_meta.json';
        if (is_file($cacheFile) && (time() - @filemtime($cacheFile)) <= 3) {
            $raw = @file_get_contents($cacheFile);
            if ($raw) {
                $cached = json_decode($raw, true);
                if (is_array($cached) && !empty($cached['prefix'])) {
                    if (isset($cached['ww_position']) && is_string($cached['ww_position'])) {
                        $cached['ww_position'] = json_decode($cached['ww_position']);
                    }
                    return $cached;
                }
            }
        }

        $s = query("SELECT * FROM `global_server_data` WHERE `tag`=?;", array(SERVER_TAG))->fetch(PDO::FETCH_ASSOC);
        if (!$s && !empty($_SERVER['HTTP_HOST'])) {
            $host = $_SERVER['HTTP_HOST'];
            $s = query("SELECT * FROM `global_server_data` WHERE `folder` LIKE ? LIMIT 1;", ['%' . $host . '%'])->fetch(PDO::FETCH_ASSOC);
        }
        if (!$s) {
            $dirName = basename(dirname(__DIR__));
            $s = query("SELECT * FROM `global_server_data` WHERE `prefix`=? LIMIT 1;", [$dirName . '_'])->fetch(PDO::FETCH_ASSOC);
        }
        if (!$s) {
            $s = query("SELECT * FROM `global_server_data` ORDER BY `sid` ASC LIMIT 1;")->fetch(PDO::FETCH_ASSOC);
        }
        if ($s) {
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0777, true);
            }
            @file_put_contents($cacheFile, json_encode($s));
            if (isset($s['ww_position'])) {
                $s['ww_position'] = json_decode($s['ww_position']);
            }
        }
        return $s;
    }

    public function msid($email = "abcdefghijklmnopqrstuvwxyz") {
        $token = rand(0, 1000);
        $token = $token . $email . rand(1000, 10000);
        $token = hash('adler32', $token);
        $token = time() . $token;
        $token = hash('crc32b', $token);
        $token = $token . hash('crc32', $token);

        $q = query("SELECT * FROM `global_msid` WHERE `email`=? AND `ip`=?", array($email, $_SERVER['REMOTE_ADDR']));
        if ($q->rowCount() == 1) {
            $t = $q->fetch();
            $token = $t['token'];
        } else {
            query("DELETE FROM `global_msid` WHERE `email`=? AND `ip`=?", array($email, $_SERVER['REMOTE_ADDR']));
            query("INSERT INTO `global_msid` (`token`,`email`,`ip`) VALUES (?,?,?);", array($token, $email, $_SERVER['REMOTE_ADDR']));
        }
        return $token;
    }

    public function getmsid($token) {
        $q = query("SELECT * FROM `global_msid` WHERE `token`=?", array($token));
        if ($q->rowCount() == 1) {
            $t = $q->fetch();
            $u = query("SELECT * FROM `global_user` WHERE `email`=?;", array($t['email']))->fetch();
            return $u;
        } else {
            return false;
        }
    }

}

?>
