<?php

$ignoreLoad = true;
include_once('../engine/engine.php');
$srvEnded = false;
try {
    $srvRow = query("SELECT `ended` FROM `global_server_data` WHERE `sid`=? LIMIT 1", [$engine->server->sid ?? 1])->fetch(PDO::FETCH_ASSOC);
    if ($srvRow && !empty($srvRow['ended'])) {
        $srvEnded = true;
    }
} catch (Throwable $e) {}
if ($srvEnded) {
    header("Location: " . ($lobby_url ?? '/') . "?world_ended=1");
    exit();
}
if ($_GET['token'] == md5($_GET['msid'])) {
    $id = 0;
    $mellon = $engine->database->getmsid($_GET['msid']);
    if ($mellon == false) {
        header("Location: ".$lobby_url);
    }
    $_SESSION['mellon_uid'] = $mellon['uid'];
    $_SESSION['mellon_username'] = $mellon['username'];
    $_SESSION['mellon_email'] = $mellon['email'];
    $_SESSION['mellon_msid'] = $_GET['token'];


    $langConfigFile = dirname(__FILE__) . '/../../../languages.json';
    $langConfig = file_exists($langConfigFile) ? json_decode(file_get_contents($langConfigFile), true) : [];
    $defaultLang = $langConfig['default_language'] ?? 'tr';
    $availableLangs = $langConfig['languages'] ?? ['tr' => ['enabled' => true], 'en' => ['enabled' => true]];
    $loginLang = $defaultLang;
    foreach ([$_GET['lang'] ?? '', $_COOKIE['lobby_lang'] ?? '', $_COOKIE['language'] ?? '', $_COOKIE['lang'] ?? ''] as $candLang) {
        $candLang = strtolower(trim((string)$candLang));
        if ($candLang !== '' && isset($availableLangs[$candLang]) && !empty($availableLangs[$candLang]['enabled'])) {
            $loginLang = $candLang;
            break;
        }
    }

    //$id = $engine->account->FPLogin();
    if (query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `email`=?;", array($_SESSION['mellon_email']))->rowCount() == 0) {
        query("INSERT INTO `global_avatar` (`email`) VALUES (?);", array($_SESSION['mellon_email']));
        $aid = $engine->sql->lastInsertId();
        $_SESSION[$engine->server->prefix . 'avatar'] = $aid;

        $numUser = query("SELECT * FROM `" . $engine->server->prefix . "user`")->rowCount();
        $uid = $numUser + 101;
        query("INSERT INTO `" . $engine->server->prefix . "user` (`uid`,`username`,`email`,`gold`,`silver`,`avatar`,`lastLogin`) VALUES (?,?,?,?,?,?,?);", array($uid, $_SESSION['mellon_username'], $_SESSION['mellon_email'], $engine->account->start_gold, 0, $aid, time()));
        $_SESSION[$engine->server->prefix . 'uid'] = $uid;
        $_SESSION[$engine->server->prefix . 'username'] = $_SESSION['mellon_username'];
        $_SESSION[$engine->server->prefix . 'tribe'] = 0;
        $_SESSION[$engine->server->prefix . 'gold'] = $engine->account->start_gold;
        $_SESSION[$engine->server->prefix . 'silver'] = 0;
        $_SESSION[$engine->server->prefix . 'tutorial'] = 0;
        query("INSERT INTO `" . $engine->server->prefix . "setting` (`email`,`lang`,`uid`,`WelcomeScreen`) VALUES (?,?,?,1);", array($_SESSION['mellon_email'], $loginLang, $uid));
    } else {
        $u = query("SELECT * FROM `" . $engine->server->prefix . "user` WHERE `email`=?;", array($_SESSION['mellon_email']))->fetch();
        $uid = $u['uid'];
        $_SESSION[$engine->server->prefix . 'avatar'] = $u['avatar'];
        $_SESSION[$engine->server->prefix . 'tribe'] = $u['tribe'];
        $_SESSION[$engine->server->prefix . 'uid'] = $u['uid'];
        $_SESSION[$engine->server->prefix . 'username'] = $u['username'];
        $_SESSION[$engine->server->prefix . 'gold'] = $u['gold'];
        $_SESSION[$engine->server->prefix . 'silver'] = $u['silver'];
        $_SESSION[$engine->server->prefix . 'tutorial'] = $u['tutorial'];
        if (!empty($_GET['lang']) || !empty($_COOKIE['lobby_lang'])) {
            query("UPDATE `" . $engine->server->prefix . "setting` SET `lang`=? WHERE `uid`=?;", array($loginLang, $uid));
        } else {
            $dbLang = query("SELECT `lang` FROM `" . $engine->server->prefix . "setting` WHERE `uid`=? LIMIT 1;", [$uid])->fetchColumn();
            if ($dbLang && isset($availableLangs[strtolower(trim((string)$dbLang))]) && !empty($availableLangs[strtolower(trim((string)$dbLang))]['enabled'])) {
                $loginLang = strtolower(trim((string)$dbLang));
            }
        }
    }
    tk_set_lang_cookies($loginLang, $engine->server->prefix);
}

$vRow = query("SELECT wid FROM `{$engine->server->prefix}village` WHERE `owner`=? LIMIT 1;", [$uid])->fetch(PDO::FETCH_ASSOC);
if ($vRow) {
    setcookie('village', $vRow['wid'], time() + 14400, "/");
}

setcookie('t5SessionKey', (json_encode(array("key" => session_id(), "id" => $uid))), time() + 14400, "/");
header("Location: ../#msid=" . $_GET['msid']);
