<?php

session_start();
include_once(dirname(__FILE__) . "/../../config.php");
include_once(dirname(__FILE__) . "/avatar.php");
include_once(dirname(__FILE__) . "/account.php");
include_once(dirname(__FILE__) . "/achievement.php");
include_once(dirname(__FILE__) . "/cache.php");
include_once(dirname(__FILE__) . "/notification.php");
include_once(dirname(__FILE__) . "/prestige.php");
include_once(dirname(__FILE__) . "/database.php");
include_once(dirname(__FILE__) . "/server.php");
include_once(dirname(__FILE__) . "/essentials.php");

class Session {

    public $data = null;

    public function get() {
        global $engine;

        $sLang = 'tr';
        if (isset($_COOKIE['lobby_lang']) && preg_match('/^[a-z]{2,5}$/', $_COOKIE['lobby_lang'])) {
            $sLang = strtolower($_COOKIE['lobby_lang']);
        } elseif (isset($_COOKIE['language']) && preg_match('/^[a-z]{2,5}$/', $_COOKIE['language'])) {
            $sLang = strtolower($_COOKIE['language']);
        } elseif (defined('LANGUAGE')) {
            $sLang = strtolower(LANGUAGE);
        }

        return [
            "name" => "Session:" . $_SESSION['mellon_msid'],
            "data" => [
                "sessionId" => $_SESSION['mellon_msid'],
                "type" => 0,
                "country" => $sLang
            ]
        ];
    }

    public function checkLogin() {
        global $engine;

        if (empty($_SESSION['lobby_uid'])) {
            if (!empty($_COOKIE['gl5SessionKey'])) {
                $sess = json_decode(stripslashes($_COOKIE['gl5SessionKey']), true);
                if (!empty($sess['key'])) {
                    $msidRow = query("SELECT * FROM `global_msid` WHERE `token`=?;", [$sess['key']])->fetch(PDO::FETCH_ASSOC);
                    if ($msidRow) {
                        $uRow = query("SELECT * FROM `global_user` WHERE `email`=?;", [$msidRow['email']])->fetch(PDO::FETCH_ASSOC);
                        if ($uRow) {
                            $_SESSION['lobby_uid'] = $uRow['uid'];
                        }
                    }
                }
            }
            if (empty($_SESSION['lobby_uid']) && !empty($_COOKIE['gl5PlayerId'])) {
                $pid = intval($_COOKIE['gl5PlayerId']);
                if ($pid > 0) {
                    $uRow = query("SELECT * FROM `global_user` WHERE `uid`=?;", [$pid])->fetch(PDO::FETCH_ASSOC);
                    if ($uRow) {
                        $_SESSION['lobby_uid'] = $uRow['uid'];
                    }
                }
            }
            if (empty($_SESSION['lobby_uid']) && !empty($_SESSION['mellon_uid'])) {
                $_SESSION['lobby_uid'] = $_SESSION['mellon_uid'];
            }
        }

        if (isset($_SESSION['lobby_uid']) && $_SESSION['lobby_uid'] != "" && $_SESSION['lobby_uid'] != null) {
            $u = query("SELECT * FROM `global_user` WHERE `uid`=?;", [$_SESSION['lobby_uid']])->fetch(PDO::FETCH_ASSOC);
            if ($u) {
                $u['islogin'] = true;
                $this->data = (object) $u;
                $_SESSION['lobby_uid'] = $u['uid'];
                $_SESSION['lobby_username'] = $u['username'];
                $_SESSION['lobby_email'] = $u['email'];
                $_SESSION['mellon_uid'] = $u['uid'];
                $_SESSION['mellon_username'] = $u['username'];
                $_SESSION['mellon_email'] = $u['email'];
                if (empty($_SESSION['mellon_msid'])) {
                    $ms = query("SELECT token FROM `global_msid` WHERE `email`=? ORDER BY id DESC LIMIT 1;", [$u['email']])->fetch(PDO::FETCH_ASSOC);
                    if ($ms) {
                        $_SESSION['mellon_msid'] = $ms['token'];
                    }
                }
            } else {
                $this->data = (object) array(
                            "uid" => 0,
                            "username" => "",
                            "email" => "",
                            "islogin" => false,
                );
            }
        } else {
            $this->data = (object) array(
                        "uid" => 0,
                        "username" => "",
                        "email" => "",
                        "islogin" => false,
            );
        }
    }

}

$engine = (object) array(
            "sql" => new PDO("mysql:host=" . SQL_HOST . "; dbname=" . SQL_DATB . ";", SQL_USER, SQL_PASS),
            "session" => new Session(),
            "database" => new Database(),
            "account" => new Account(),
            "avatar" => new Avatar(),
            "noti" => new Notification(),
            "achv" => new Achievement(),
            "prestige" => new Prestige(),
    "server" => new Server(),
);
$engine->sql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$engine->sql->exec("SET CHARACTER SET utf8");
$engine->sql->exec("SET character_set_results=utf8");
$engine->sql->exec("SET character_set_client=utf8");
$engine->sql->exec("SET character_set_connection=utf8");

$engine->session->checkLogin();
