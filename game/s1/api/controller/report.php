<?php

if ($data['action'] == "getFullReport") {
    $rep = $engine->report->get($data['params']['id'], $data['params']['collection']);
    if (!$rep || empty($rep['header'])) {
        echo json_encode(array(
            "errors" => [["message" => "NotFound"]],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ));
    } else {
        echo json_encode(array(
            "response" => $rep,
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ));
    }
} elseif ($data['action'] == "getLastReports") {
    $collection = $data['params']['collection'] ?? 'own';
    $start = (int)($data['params']['start'] ?? 0);
    $count = (int)($data['params']['count'] ?? 12);
    $filters = $data['params']['filters'] ?? [];
    $res = $engine->report->queryReports($collection, $start, $count, $filters);

    echo json_encode(array(
        "response" => [
            'totalNumberOfReports' => $res['total'],
            'reports' => $res['reports'],
        ],
        "serialNo" => $engine->session->serialNo(),
    ));
} elseif ($data['action'] == "shareReport") {
    $ref = (string)($data['params']['id'] ?? '');
    $shareWith = (string)($data['params']['shareWith'] ?? '');
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $token = '';
    if ($ref !== '' && $uid > 0) {
        $rh = query("SELECT * FROM `{$engine->server->prefix}report_head` WHERE `ref`=? AND `owner`=? LIMIT 1", [$ref, $uid])->fetch(PDO::FETCH_ASSOC);
        if ($rh) {
            $token = (string)$rh['token'];
            if ($shareWith === 'kingdom') {
                query("UPDATE `{$engine->server->prefix}report_head` SET `collection`='king' WHERE `id`=?", [$rh['id']]);
            } elseif ($shareWith === 'secretSociety') {
                query("UPDATE `{$engine->server->prefix}report_head` SET `collection`='society' WHERE `id`=?", [$rh['id']]);
            }
        }
    }
    echo json_encode([
        "response" => ["data" => ($token !== ''), "token" => $token],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "markAsFavorite" || $data['action'] == "removeFavorite" || $data['action'] == "removeAsFavorite") {
    $ref = (string)($data['params']['id'] ?? '');
    $bodyRef = (string)($data['params']['bodyId'] ?? '');
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $isFav = ($data['action'] === 'markAsFavorite') ? 1 : 0;
    if ($uid > 0) {
        if ($ref !== '') {
            query("UPDATE `{$engine->server->prefix}report_head` SET `favorite`=? WHERE `ref`=? AND `owner`=?", [$isFav, $ref, $uid]);
        } elseif ($bodyRef !== '') {
            query("UPDATE `{$engine->server->prefix}report_head` SET `favorite`=? WHERE `body`=? AND `owner`=?", [$isFav, $bodyRef, $uid]);
        }
    }
    $cache = [];
    include __DIR__ . '/cache/ReportFavorites.php';
    if (isset($r)) {
        $cache[] = $r;
    }
    echo json_encode([
        "cache" => $cache,
        "response" => ["data" => true, "favorite" => (bool)$isFav],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
}