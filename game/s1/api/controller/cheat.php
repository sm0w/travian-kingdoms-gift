<?php

$prefix = $engine->server->prefix;
$uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
$uRow = $uid > 0 ? query("SELECT `is_admin`, `role` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC) : null;
$isAdmin = ($uRow && (!empty($uRow['is_admin']) || ($uRow['role'] ?? '') === 'admin'));

if (!$isAdmin) {
    http_response_code(403);
    echo json_encode([
        "errors" => [["message" => "PermissionDenied", "params" => []]],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
    return;
}

$action = $data['action'] ?? '';
$response = ["success" => true];
if ($action === 'getAllConfigOverwrites') {
    $response = ["overwrites" => []];
} elseif ($action === 'createVillage') {
    $response = ["created" => false];
} elseif ($action === 'setOfflineFor24h' || $action === 'toggleAllShopDealsActive') {
    $response = ["success" => true];
}

echo json_encode([
    "response" => $response,
    "serialNo" => $engine->session->serialNo(),
    "time" => round(microtime(true) * 1000),
]);
