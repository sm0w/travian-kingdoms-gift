<?php

if ($data['action'] == "getRunningAuctionAmount") {
    echo json_encode([
        "response" => [
            "data" => $engine->auction->runningCount($data['params'] ?? []),
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getRunningAuctionPage") {
    echo json_encode([
        "cache" => [
            [
                "name" => "Collection:Auction:running",
                "data" => $engine->auction->runningPage($data['params'] ?? []),
            ]
        ],
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "getSellerPayout") {
    echo json_encode([
        "response" => $engine->auction->getPrice($data['params'] ?? []),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($data['action'] == "placeBid") {
    $resp = $engine->auction->placeBid($data['params'] ?? []);
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? ($engine->session->data->uid ?? 0));
    $payload = [
        "cache" => [
            [
                "name" => "Collection:Auction:running",
                "data" => $engine->auction->runningPage(['page' => 0]),
            ],
            $engine->auction->getBidden($uid),
            $engine->auction->getOwnBids($uid),
            $engine->account->getAjax($uid),
        ],
        "response" => $resp,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ];
    if (!empty($resp['errors'])) {
        $payload['errors'] = $resp['errors'];
    }
    echo json_encode($payload);
} elseif ($data['action'] == "sellItem") {
    $resp = $engine->auction->sellItem($data['params'] ?? []);
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? ($engine->session->data->uid ?? 0));
    $payload = [
        "cache" => [
            $engine->item->getAll("own", true),
            $engine->account->getAjax($uid),
            $engine->quest->get('', $uid),
            $engine->quest->get(-1, $uid),
        ],
        "response" => $resp,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ];
    if (!empty($resp['errors'])) {
        $payload['errors'] = $resp['errors'];
    }
    echo json_encode($payload);
}
