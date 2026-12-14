<?php

class Session {

    public $data = null;

    public function MakeLogin() {
        global $engine;
        $q = query("SELECT * FROM `global_user` WHERE `username`=?;", array($_GET['username']));
        if ($q->rowCount() == 1) {
            $q2 = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `username`=?;", array($_GET['username']));
            if ($q2->rowCount() == 0) {
                $u = $q->fetch();
                if ($engine->account->Signup($_GET['username'])) {
                    $engine->account->Login($_GET['username']);
                    header("Location: ?token=");
                } else {
                    header("Location: ../../?lobby");
                }
            } else {
                $engine->account->Login($_GET['username']);
                header("Location: ?token=");
            }
        } else {
            header("Location: ../../?lobby");
        }
    }

    public function checkLogin($fastReadOnly = false) {
        global $engine;
        $prefix = $engine->server->prefix;
        if (isset($_SESSION[$prefix . 'uid']) && $_SESSION[$prefix . 'uid'] != "") {
            if ($fastReadOnly && isset($_SESSION[$prefix . 'tutorial']) && (int)$_SESSION[$prefix . 'tutorial'] > 21) {
                $this->data = (object)[
                    'uid' => $_SESSION[$prefix . 'uid'],
                    'username' => $_SESSION[$prefix . 'username'] ?? '',
                    'avatar' => $_SESSION[$prefix . 'avatar'] ?? '',
                    'gold' => $_SESSION[$prefix . 'gold'] ?? 0,
                    'tribe' => $_SESSION[$prefix . 'tribe'] ?? 1,
                    'tutorial' => (int)$_SESSION[$prefix . 'tutorial'],
                    'serial' => (int)($_SESSION[$prefix . 'serial'] ?? 1),
                ];
                return true;
            }
            $u = query("SELECT * FROM `" . $prefix . "user` WHERE `uid`=?;", array($_SESSION[$prefix . 'uid']))->fetch(PDO::FETCH_ASSOC);
            if (!$u) {
                return false;
            }
            $this->data = (object) $u;
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION[$prefix . 'uid'] = $u['uid'];
                $_SESSION[$prefix . 'username'] = $u['username'];
                $_SESSION[$prefix . 'avatar'] = $u['avatar'];
                $_SESSION[$prefix . 'gold'] = $u['gold'];
                $_SESSION[$prefix . 'tribe'] = $u['tribe'];
                $_SESSION[$prefix . 'tutorial'] = $u['tutorial'];
                $_SESSION[$prefix . 'serial'] = $u['serial'];
            }
            return true;
        }
        return false;
    }

    public function serialNo($uid = null) {
        global $engine;
        $prefix = $engine->server->prefix;
        if ($uid === null) {
            $uid = $_SESSION[$prefix . 'uid'] ?? 0;
        }
        if (!$uid) {
            return 1;
        }
        query("UPDATE `" . $prefix . "user` SET `serial`=LAST_INSERT_ID(`serial`+1) WHERE `uid`=?;", array($uid));
        $newSerial = (int)$engine->sql->lastInsertId();
        if ($newSerial <= 0) {
            $u = query("SELECT `serial` FROM `" . $prefix . "user` WHERE `uid`=?;", array($uid))->fetch(PDO::FETCH_ASSOC);
            $newSerial = $u ? (int)$u['serial'] : 1;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION[$prefix . 'serial'] = $newSerial;
        }
        return $newSerial;
    }

}

?>
