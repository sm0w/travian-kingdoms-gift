<?php

if ($data['action'] == "checkCode") {
    echo json_encode(array(
        "respone" => array(
            "data" => array(1)
        ),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "setDeviceDimension") {
    echo json_encode(array("time" => round(microtime(true) * 1000), "response" => array()));
} elseif ($data['action'] == "clearBrowserCache") {
    echo json_encode(array(
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => array("cleared" => true),
    ));
} elseif ($data['action'] == "loginWithToken" || $data['action'] == "playWithoutAccount" || $data['action'] == "reportPerformance" || $data['action'] == "createCheatAccount") {
    echo json_encode(array(
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => array("success" => true),
    ));
} elseif ($data['action'] == "logout") {
    $msid = $_SESSION['mellon_msid'] ?? '';
    if ($msid !== '') {
        $validMsid = query("SELECT `token` FROM `global_msid` WHERE `token`=? LIMIT 1", [$msid])->fetchColumn();
        if (!$validMsid) {
            $msid = '';
        }
    }
    if ($msid === '' && !empty($_SESSION[$engine->server->prefix . 'uid'])) {
        $uEmail = query("SELECT `email` FROM `{$engine->server->prefix}user` WHERE `uid`=?", [$_SESSION[$engine->server->prefix . 'uid']])->fetchColumn();
        if ($uEmail) {
            $msid = query("SELECT `token` FROM `global_msid` WHERE `email`=? ORDER BY `id` DESC LIMIT 1", [$uEmail])->fetchColumn() ?: '';
            if ($msid === '') {
                $msid = bin2hex(random_bytes(8));
                query("INSERT INTO `global_msid` (`email`, `token`, `ip`) VALUES (?, ?, ?)", [$uEmail, $msid, $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1']);
            }
        }
    }
    if ($msid !== '') {
        $targetUrl = $lobby_url . 'api/login.php?msid=' . urlencode($msid) . '&token=' . md5($msid);
    } else {
        $targetUrl = $lobby_url;
    }
    echo json_encode(array(
        "time" => round(microtime(true) * 1000),
        "response" => array(
            'data' => $targetUrl
        )
    ));
}