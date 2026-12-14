<?php

ini_set('display_errors', 'Off');
define('SQL_HOST', '127.0.0.1');
define('SQL_USER', 'root');
define('SQL_PASS', '');
define('SQL_DATB', 'travian5_new');
define('LANGUAGE', 'tr');

$domain = "localtest.me";
$index_url = "http://kingdoms.localtest.me/";
$mellon_url = "http://mellon.localtest.me/";
$cdn_url = "http://cdn.localtest.me/";
$lobby_url = "http://lobby.localtest.me/";
$game_dir = "";

if (isset($_SERVER['HTTP_HOST']) && strpos($_SERVER['HTTP_HOST'], 't5.ph') !== false) {
    $domain = "t5.ph";
    $index_url = "http://kingdoms.t5.ph/";
    $mellon_url = "http://mellon.t5.ph/";
    $cdn_url = "http://cdn.t5.ph/";
    $lobby_url = "http://lobby.t5.ph/";
}

if (session_status() === PHP_SESSION_NONE) {
    $hostName = isset($_SERVER['HTTP_HOST']) ? explode(':', $_SERVER['HTTP_HOST'])[0] : '';
    if ($hostName !== 'localhost' && !filter_var($hostName, FILTER_VALIDATE_IP)) {
        ini_set('session.cookie_domain', '.' . $domain);
    }
    ini_set('session.cookie_path', '/');
    ini_set('session.cookie_samesite', 'Lax');
}

function protocalRemove($url) {
    preg_match("/(https|http)\:\/\/([\w]+)[.]+([.\w]+)/", $url, $matches);
    return $matches[2] . "." . $matches[3];
}

set_error_handler('myErrorHandler', E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED & ~E_NOTICE & ~E_USER_NOTICE & ~E_WARNING & ~E_USER_WARNING);
register_shutdown_function('fatalErrorShutdownHandler');

error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE & ~E_WARNING);

function myErrorHandler($code, $message, $file, $line) {
    if ($code === E_DEPRECATED || $code === E_USER_DEPRECATED || $code === E_NOTICE || $code === E_USER_NOTICE || $code === E_WARNING || $code === E_USER_WARNING) {
        return true;
    }
    if (!function_exists('query')) {
        return false;
    }
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'cli';
    try {
        $row = query("SELECT `id` FROM `error_php` WHERE `host`=? AND `code`=? AND `message`=? AND `file`=? AND `line`=? LIMIT 1;",[$host, $code, $message, $file, $line])->fetchAll(PDO::FETCH_ASSOC);
        if(count($row) == 0){
            query("INSERT INTO `error_php` (`host`,`code`,`message`,`file`,`line`,`count`,`last`) VALUES (?,?,?,?,?,?,?);", [$host, $code, $message, $file, $line,1,date('Y-m-d H:i:s')]);
        }else{
            query("UPDATE `error_php` SET `count`=`count`+1, `last`=? WHERE `id`=?;",[date('Y-m-d H:i:s'),$row[0]['id']]);
        }
    } catch (\Throwable $e) {}
    return true;
}

function fatalErrorShutdownHandler() {
    $last_error = error_get_last();
    if (is_array($last_error) && $last_error['type'] === E_ERROR) {
        myErrorHandler(E_ERROR, $last_error['message'], $last_error['file'], $last_error['line']);
    }
}
