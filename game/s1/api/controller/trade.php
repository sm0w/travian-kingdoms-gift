<?php

if ($data['action'] == "getOfferList") {
    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => $engine->market->getOffer($data['params']['villageId'], $data['params']),
    ]);
} elseif ($data['action'] == "createOffer") {
    $engine->market->createOffer($data['params']['villageId'], $data['params']['offeredAmount'], $data['params']['offeredResource'], $data['params']['searchedAmount'], $data['params']['searchedResource'], $data['params']['kingdomOnly']);

    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => [
            $engine->village->get($data['params']['villageId']),
            [
                "name" => "Merchants:{$data['params']['villageId']}",
                "data" => $engine->market->get($data['params']['villageId']),
            ],
            [
                "name" => "Collection:TradeOffer:own:{$data['params']['villageId']}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getOffer($data['params']['villageId'], ['own' => true]),
                ]
            ]
        ],
    ]);
} elseif ($data['action'] == "cancelOffer") {
    $wid = $engine->market->cancelOffer($data['params']['offerId']);

    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => [
            $engine->village->get($wid),
            [
                "name" => "Merchants:{$wid}",
                "data" => $engine->market->get($wid),
            ],
            [
                "name" => "Collection:TradeOffer:own:{$wid}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getOffer($wid, ['own' => true]),
                ]
            ]
        ],
    ]);
} elseif ($data['action'] == "checkTarget") {
    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => $engine->market->checkTarget($data['params']['sourceVillageId'], $data['params']['destVillageId']),
    ]);
} elseif ($data['action'] == "sendResources") {
    $unit = $engine->market->send($data['params']['sourceVillageId'],$data['params']['destVillageId'],$data['params']['recurrences'],$data['params']['resources']);
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    if ($uid > 0 && isset($engine->quest)) {
        $resArr = is_array($data['params']['resources'] ?? null) ? $data['params']['resources'] : [];
        $resSum = 0;
        foreach ($resArr as $val) {
            $resSum += (int)$val;
        }
        $engine->quest->recordProgress($uid, 'trade', 1);
        if ($resSum > 0) {
            $engine->quest->recordProgress($uid, 'trade_res', $resSum);
        }
    }

    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [
            'troopId' => $unit,
        ],
        "cache" => [
            $engine->unit->getUnit($unit),
            $engine->village->get($data['params']['sourceVillageId']),
            [
                "name" => "Merchants:{$data['params']['sourceVillageId']}",
                "data" => $engine->market->get($data['params']['sourceVillageId']),
            ],
        ],
    ]);
} elseif ($data['action'] == "acceptOffer") {
    $offerId = $data['params']['offerId'];
    $buyerWid = $data['params']['villageId'];
    $sellerWid = $engine->market->acceptOffer($offerId, $buyerWid);
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    if ($uid > 0 && isset($engine->quest)) {
        $engine->quest->recordProgress($uid, 'trade', 1);
    }

    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => [
            $engine->village->get($buyerWid),
            [
                "name" => "Merchants:{$buyerWid}",
                "data" => $engine->market->get($buyerWid),
            ],
            [
                "name" => "Collection:TradeOffer:own:{$buyerWid}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getOffer($buyerWid, ['own' => true]),
                ]
            ]
        ],
    ]);
} elseif ($data['action'] == "createTradeRoute") {
    $wid = (int)($data['params']['sourceVillageId'] ?? 0);
    $destWid = (int)($data['params']['destVillageId'] ?? 0);
    $res = $data['params']['resources'] ?? [];
    $times = (int)($data['params']['times'] ?? 0);
    $minOff = (int)($data['params']['minutesOffset'] ?? 0);
    $rec = (int)($data['params']['recurrences'] ?? 1);
    $editId = (int)($data['params']['editId'] ?? 0);
    $engine->market->createTradeRoute($wid, $destWid, $res, $times, $minOff, $rec, $editId);
    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => [
            [
                "name" => "Collection:TradeRoute:{$wid}",
                "data" => [
                    "operation" => 1,
                    "cache" => $engine->market->getTradeRoutes($wid),
                ]
            ]
        ],
    ]);
} elseif ($data['action'] == "changeTradeRouteStatus") {
    $id = (int)($data['params']['id'] ?? 0);
    $status = (int)($data['params']['status'] ?? 1);
    $wid = $engine->market->changeTradeRouteStatus($id, $status);
    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => $wid ? [[
            "name" => "Collection:TradeRoute:{$wid}",
            "data" => ["operation" => 1, "cache" => $engine->market->getTradeRoutes($wid)]
        ]] : [],
    ]);
} elseif ($data['action'] == "deleteTradeRoute") {
    $id = (int)($data['params']['id'] ?? 0);
    $wid = $engine->market->deleteTradeRoute($id);
    echo json_encode([
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [],
        "cache" => $wid ? [[
            "name" => "Collection:TradeRoute:{$wid}",
            "data" => ["operation" => 1, "cache" => $engine->market->getTradeRoutes($wid)]
        ]] : [],
    ]);
}