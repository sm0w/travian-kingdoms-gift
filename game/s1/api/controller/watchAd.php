<?php

$prefix = $engine->server->prefix;
$uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
$action = $data['action'] ?? '';
$response = ["success" => true];
$cache = [];

if ($action === 'generateVideoUrl') {
    $token = ($uid > 0) ? hash_hmac('sha256', $uid . '|' . date('Y-m-d') . '|' . time(), 'tk_watch_ad_local_key') : '';
    if ($token !== '') {
        $_SESSION[$prefix . 'watch_ad_hash'] = $token;
        $_SESSION[$prefix . 'watch_ad_ts'] = time();
    }
    $response = ["url" => "", "hash" => $token, "disabled" => true];
} elseif ($action === 'verifyVideoHash') {
    $hash = (string)($data['params']['hash'] ?? '');
    $sessHash = (string)($_SESSION[$prefix . 'watch_ad_hash'] ?? '');
    $sessTs = (int)($_SESSION[$prefix . 'watch_ad_ts'] ?? 0);
    $verified = ($uid > 0 && $hash !== '' && $sessHash !== '' && hash_equals($sessHash, $hash) && (time() - $sessTs) >= 5);
    if ($verified) {
        unset($_SESSION[$prefix . 'watch_ad_hash'], $_SESSION[$prefix . 'watch_ad_ts']);
        try {
            query("CREATE TABLE IF NOT EXISTS `{$prefix}player_meta` (`id` INT AUTO_INCREMENT PRIMARY KEY, `uid` INT NOT NULL, `meta_key` VARCHAR(100) NOT NULL, `meta_val` VARCHAR(255) NOT NULL DEFAULT '', `created_at` INT NOT NULL DEFAULT 0, KEY `idx_uid_key` (`uid`, `meta_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            $todayKey = 'ad_' . date('Ymd');
            $cnt = (int)query("SELECT COUNT(*) FROM `{$prefix}player_meta` WHERE `uid`=? AND `meta_key`=?", [$uid, $todayKey])->fetchColumn();
            if ($cnt < 3) {
                query("UPDATE `{$prefix}user` SET `silver`=`silver`+25 WHERE `uid`=?", [$uid]);
                query("INSERT INTO `{$prefix}player_meta` (`uid`, `meta_key`, `created_at`) VALUES (?, ?, ?)", [$uid, $todayKey, time()]);
                $cache[] = $engine->account->getAjax($uid);
            } else {
                $verified = false;
            }
        } catch (Throwable $e) {
            $verified = false;
        }
    }
    $response = ["verified" => $verified];
}

echo json_encode([
    "cache" => $cache,
    "response" => $response,
    "serialNo" => $engine->session->serialNo(),
    "time" => round(microtime(true) * 1000),
]);
