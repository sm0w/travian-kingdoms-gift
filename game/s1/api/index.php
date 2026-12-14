<?php
if (!headers_sent() && extension_loaded('zlib') && isset($_SERVER['HTTP_ACCEPT_ENCODING']) && strpos($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip') !== false) {
    ob_start('ob_gzhandler');
}
$request_body = file_get_contents('php://input');
$data = json_decode($request_body, true);

$ctrl = $data['controller'] ?? '';
$act = $data['action'] ?? '';
$fastReadOnlySession = false;

if ($ctrl === "map") {
    $ignoreLoad = true;
    $lightweightEngine = true;
    if ($act === 'getByRegionIds' || $act === 'getHeatmapMaximums' || $act === 'getKingdomInfluenceStatistics' || $act === 'getConnectedVillages') {
        $fastReadOnlySession = true;
    }
} elseif ($ctrl === "cache" && $act === "get" && !empty($data['params']['names']) && is_array($data['params']['names'])) {
    $allLightweightCache = true;
    foreach ($data['params']['names'] as $cName) {
        if (
            strpos($cName, 'Collection:FieldMarkerGlobal:') !== 0 &&
            strpos($cName, 'Collection:FieldMarkerPersonal:') !== 0 &&
            strpos($cName, 'Collection:MapMarker:') !== 0 &&
            strpos($cName, 'MapDetails:') !== 0 &&
            strpos($cName, 'Gameworld:') !== 0 &&
            strpos($cName, 'Kingdom:') !== 0
        ) {
            $allLightweightCache = false;
            break;
        }
    }
    if ($allLightweightCache) {
        $ignoreLoad = true;
        $lightweightEngine = true;
        $fastReadOnlySession = true;
    }
}

if ($fastReadOnlySession) {
    include_once dirname(__FILE__) . '/../../../config.php';
    if (session_status() === PHP_SESSION_NONE) {
        @session_start(['read_and_close' => true]);
    }
    $sessionAlreadyLoaded = true;
}

include_once dirname(__FILE__) . '/../engine/engine.php';
if (isset($ignoreLoad) && $ignoreLoad === true) {
    $engine->session->checkLogin($fastReadOnlySession);
}
header('Content-Type: application/json');

$isWorldEnded = !empty($engine->server->ended);
if ($isWorldEnded && $ctrl !== 'login') {
    echo json_encode([
        "error" => [
            "message" => "Bu oyun dünyası sona erdi. Artık giriş yapılamaz.",
            "code" => "WORLD_ENDED"
        ]
    ]);
    exit();
}

if ($data['controller'] == "login") {
    include_once dirname(__FILE__) . '/controller/login.php';
} elseif ($data['controller'] == "cache") {
    include_once dirname(__FILE__) . '/controller/cache.php';
} elseif ($data['controller'] == "troops") {
    include_once dirname(__FILE__) . '/controller/troops.php';
} elseif ($data['controller'] == "village") {
    include_once dirname(__FILE__) . '/controller/village.php';
} elseif ($data['controller'] == "map") {
    include_once dirname(__FILE__) . '/controller/map.php';
} elseif ($data['controller'] == "player") {
    include_once dirname(__FILE__) . '/controller/player.php';
} elseif ($data['controller'] == "quest") {
    include_once dirname(__FILE__) . '/controller/quest.php';
} elseif ($data['controller'] == "building") {
    include_once dirname(__FILE__) . '/controller/building.php';
} elseif ($data['controller'] == "premiumFeature") {
    include_once dirname(__FILE__) . '/controller/premiumFeature.php';
} elseif ($data['controller'] == "hero") {
    include_once dirname(__FILE__) . '/controller/hero.php';
} elseif ($data['controller'] == "ranking") {
    include_once dirname(__FILE__) . '/controller/ranking.php';
} elseif ($data['controller'] == "payment") {
    include_once dirname(__FILE__) . '/controller/payment.php';
} elseif ($data['controller'] == "reports") {
    include_once dirname(__FILE__) . '/controller/report.php';
} elseif ($data['controller'] == "trade") {
    include_once dirname(__FILE__) . '/controller/trade.php';
} elseif ($data['controller'] == "kingdom") {
    include_once dirname(__FILE__) . '/controller/kingdom.php';
} elseif ($data['controller'] == "auctions") {
    include_once dirname(__FILE__) . '/controller/auction.php';
} elseif ($data['controller'] == "farmList") {
    include_once dirname(__FILE__) . '/controller/farmList.php';
} elseif ($data['controller'] == "society") {
    include_once dirname(__FILE__) . '/controller/society.php';
} elseif ($data['controller'] == "kingdomTreaty") {
    include_once dirname(__FILE__) . '/controller/kingdomTreaty.php';
} elseif ($data['controller'] == "champion") {
    include_once dirname(__FILE__) . '/controller/champion.php';
} elseif ($data['controller'] == "messageBoard") {
    include_once dirname(__FILE__) . '/controller/messageBoard.php';
} elseif ($data['controller'] == "watchAd") {
    include_once dirname(__FILE__) . '/controller/watchAd.php';
} elseif ($data['controller'] == "cheat") {
    include_once dirname(__FILE__) . '/controller/cheat.php';
} elseif ($data['controller'] == "cheatSheet") {
    include_once dirname(__FILE__) . '/controller/cheatSheet.php';
}