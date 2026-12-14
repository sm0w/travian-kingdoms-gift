<?php

include_once(dirname(__FILE__) . "/../../config.php");
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}
include_once(dirname(__FILE__) . "/account.php");
include_once(dirname(__FILE__) . "/database.php");
include_once(dirname(__FILE__) . "/page.php");
include_once(dirname(__FILE__) . "/essentials.php");

//include_once(dirname(__FILE__) . "/language/en.php");

class Session {

    public $data = null;

    public function checkLogin() {
        global $engine;

        if (empty($_SESSION['mellon_msid'])) {
            if (!empty($_GET['msid'])) {
                $_SESSION['mellon_msid'] = $_GET['msid'];
            } elseif (!empty($_COOKIE['msid'])) {
                $_SESSION['mellon_msid'] = $_COOKIE['msid'];
            }
        }

        if (empty($_SESSION['mellon_uid'])) {
            if (!empty($_COOKIE['gl5SessionKey'])) {
                $sess = json_decode(stripslashes($_COOKIE['gl5SessionKey']), true);
                if (!empty($sess['key'])) {
                    $msidRow = query("SELECT * FROM `global_msid` WHERE `token`=?;", [$sess['key']])->fetch(PDO::FETCH_ASSOC);
                    if ($msidRow) {
                        $uRow = query("SELECT * FROM `global_user` WHERE `email`=?;", [$msidRow['email']])->fetch(PDO::FETCH_ASSOC);
                        if ($uRow) {
                            $_SESSION['mellon_uid'] = $uRow['uid'];
                            $_SESSION['mellon_username'] = $uRow['username'];
                            $_SESSION['mellon_email'] = $uRow['email'];
                            $_SESSION['mellon_msid'] = $sess['key'];
                        }
                    }
                }
            }
            if (empty($_SESSION['mellon_uid']) && !empty($_COOKIE['gl5PlayerId'])) {
                $pid = intval($_COOKIE['gl5PlayerId']);
                if ($pid > 0) {
                    $uRow = query("SELECT * FROM `global_user` WHERE `uid`=?;", [$pid])->fetch(PDO::FETCH_ASSOC);
                    if ($uRow) {
                        $_SESSION['mellon_uid'] = $uRow['uid'];
                        $_SESSION['mellon_username'] = $uRow['username'];
                        $_SESSION['mellon_email'] = $uRow['email'];
                    }
                }
            }
            if (empty($_SESSION['mellon_uid']) && !empty($_SESSION['lobby_uid'])) {
                $_SESSION['mellon_uid'] = $_SESSION['lobby_uid'];
                $_SESSION['mellon_username'] = isset($_SESSION['lobby_username']) ? $_SESSION['lobby_username'] : '';
                $_SESSION['mellon_email'] = isset($_SESSION['lobby_email']) ? $_SESSION['lobby_email'] : '';
            }
            if (empty($_SESSION['mellon_uid']) && !empty($_SERVER['REMOTE_ADDR'])) {
                $latestMsid = query("SELECT * FROM `global_msid` WHERE `ip`=? ORDER BY `id` DESC LIMIT 1;", [$_SERVER['REMOTE_ADDR']])->fetch(PDO::FETCH_ASSOC);
                if ($latestMsid) {
                    $uRow = query("SELECT * FROM `global_user` WHERE `email`=?;", [$latestMsid['email']])->fetch(PDO::FETCH_ASSOC);
                    if ($uRow) {
                        $_SESSION['mellon_uid'] = $uRow['uid'];
                        $_SESSION['mellon_username'] = $uRow['username'];
                        $_SESSION['mellon_email'] = $uRow['email'];
                        $_SESSION['mellon_msid'] = $latestMsid['token'];
                    }
                }
            }
        }

        if (isset($_SESSION['mellon_msid']) && $_SESSION['mellon_msid'] != "") {
            $msid = query("SELECT * FROM `global_msid` WHERE `token`=?;", [$_SESSION['mellon_msid']])->fetch(PDO::FETCH_ASSOC);
            if ($msid) {
                $u = query("SELECT * FROM `global_user` WHERE `email`=?;", [$msid['email']])->fetch(PDO::FETCH_ASSOC);
                if ($u) {
                    $u['islogin'] = true;
                    $this->data = (object) $u;
                    $_SESSION['mellon_uid'] = $u['uid'];
                    $_SESSION['mellon_username'] = $u['username'];
                    $_SESSION['mellon_email'] = $u['email'];
                    return true;
                }
            }
        }

        if (isset($_SESSION['mellon_username']) && $_SESSION['mellon_username'] != "") {
            $u = query("SELECT * FROM `global_user` WHERE `username`=?;", [$_SESSION['mellon_username']])->fetch(PDO::FETCH_ASSOC);
            if ($u) {
                $u['islogin'] = true;
                $this->data = (object) $u;
                $_SESSION['mellon_uid'] = $u['uid'];
                $_SESSION['mellon_username'] = $u['username'];
                $_SESSION['mellon_email'] = $u['email'];
                if (empty($_SESSION['mellon_msid'])) {
                    $ms = query("SELECT token FROM `global_msid` WHERE `email`=? ORDER BY id DESC LIMIT 1;", [$u['email']])->fetch(PDO::FETCH_ASSOC);
                    if ($ms) {
                        $_SESSION['mellon_msid'] = $ms['token'];
                    }
                }
                return true;
            }
        }

        if (isset($_SESSION['mellon_email']) && $_SESSION['mellon_email'] != "") {
            $u = query("SELECT * FROM `global_user` WHERE `email`=?;", [$_SESSION['mellon_email']])->fetch(PDO::FETCH_ASSOC);
            if ($u) {
                $u['islogin'] = true;
                $this->data = (object) $u;
                $_SESSION['mellon_uid'] = $u['uid'];
                $_SESSION['mellon_username'] = $u['username'];
                $_SESSION['mellon_email'] = $u['email'];
                if (empty($_SESSION['mellon_msid'])) {
                    $ms = query("SELECT token FROM `global_msid` WHERE `email`=? ORDER BY id DESC LIMIT 1;", [$u['email']])->fetch(PDO::FETCH_ASSOC);
                    if ($ms) {
                        $_SESSION['mellon_msid'] = $ms['token'];
                    }
                }
                return true;
            }
        }

        $this->data = (object) array(
            "uid" => 0,
            "username" => "",
            "email" => "",
            "islogin" => false,
        );
        return false;
    }

}

$engine = (object) array(
            "sql" => new PDO("mysql:host=" . SQL_HOST . "; dbname=" . SQL_DATB . ";", SQL_USER, SQL_PASS),
            "session" => new Session,
            "database" => new Database,
            "account" => new Account,
            "server" => null,
);
$engine->sql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$engine->sql->exec("SET CHARACTER SET utf8");
$engine->sql->exec("SET character_set_results=utf8");
$engine->sql->exec("SET character_set_client=utf8");
$engine->sql->exec("SET character_set_connection=utf8");

$engine->session->checkLogin();
?>
