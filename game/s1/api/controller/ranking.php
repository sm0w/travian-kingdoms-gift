<?php

if ($data['action'] == "getWorldStats") {
    echo json_encode(array(
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => $engine->ranking->getWorldStats(),
    ));
} elseif ($data['action'] == "getKingdomStats") {
    echo json_encode(array(
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => $engine->ranking->getKingdomStats($data['params']['kingdomId']),
    ));
} elseif ($data['action'] == "getKingdomInternalRanking") {
    $uid = isset($_SESSION[$engine->server->prefix . 'uid']) ? $_SESSION[$engine->server->prefix . 'uid'] : 0;
    $top = $engine->ranking->getWeeklyTop($uid, 'ranking_Player');
    echo json_encode(array(
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [
            'top10Attacker' => $top['top10Attacker'],
            'top10Defender' => $top['top10Defender'],
            'top10Climber' => $top['top10Climber'],
        ],
    ));
} elseif ($data['action'] == "getRankAndCount") {
    $rank = $engine->ranking->getRank($data['params']);
    echo json_encode(array(
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [
            'numberOfItems' => $rank['all'],
            'rank' => $rank['rank'],
        ],
    ));
} elseif ($data['action'] == "getRanking") {
    echo json_encode(array(
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [
            'results' => $engine->ranking->getRanking($data['params']),
        ],
    ));
} elseif ($data['action'] == "getRankingAveragePoints") {
    $res = $engine->ranking->getRankingAveragePoints($data['params'] ?? []);
    echo json_encode(array(
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => $res,
    ));
} elseif ($data['action'] == "getWorldEndStats") {
    echo json_encode(array(
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => $engine->ranking->getWorldEndStats(),
    ));
} elseif ($data['action'] == "getKingdomVictoryPointsWithTreasures") {
    $start = max(0, (int)($data['params']['start'] ?? 0));
    $end = max($start + 1, (int)($data['params']['end'] ?? ($start + 10)));
    $limit = max(1, min(100, $end - $start));
    $rows = query(
        "SELECT k.`id`, k.`tag`, k.`king`, k.`vca`, k.`vcw`, u.`username` AS kingName,
                (SELECT COUNT(*) FROM `{$engine->server->prefix}user` mu WHERE mu.`kingdom` = k.`id`) AS memberCount,
                (SELECT COALESCE(SUM(v.`pop`), 0) FROM `{$engine->server->prefix}village` v INNER JOIN `{$engine->server->prefix}user` mu2 ON v.`owner`=mu2.`uid` WHERE mu2.`kingdom`=k.`id`) AS totalPop
         FROM `{$engine->server->prefix}kingdom` k
         LEFT JOIN `{$engine->server->prefix}user` u ON k.`king` = u.`uid`
         ORDER BY (COALESCE(k.`vca`,0) + COALESCE(k.`vcw`,0)) DESC, totalPop DESC
         LIMIT {$start}, {$limit}"
    )->fetchAll(PDO::FETCH_ASSOC);
    $results = [];
    foreach ($rows as $idx => $rw) {
        $kid = (int)$rw['id'];
        $tr = $engine->kingdom->countKingdomTreasures($kid);
        $results[] = [
            'rank' => $start + $idx + 1,
            'kingdomId' => $kid,
            'groupId' => $kid,
            'tag' => $rw['tag'] ?? '',
            'kingId' => (int)$rw['king'],
            'kingName' => $rw['kingName'] ?? '',
            'members' => (int)$rw['memberCount'],
            'population' => (int)$rw['totalPop'],
            'points' => (int)$rw['vca'],
            'victoryPoints' => (int)$rw['vca'],
            'treasures' => $tr,
        ];
    }
    echo json_encode(array(
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => [
            "results" => $results,
        ],
    ));
} elseif ($data['action'] == "getTop10") {
    $uid = isset($_SESSION[$engine->server->prefix . 'uid']) ? (int)$_SESSION[$engine->server->prefix . 'uid'] : 0;
    $subType = (string)($data['params']['rankingSubtype'] ?? '');
    if ($subType === 'fireworks') {
        $rows = [];
        try {
            $rows = query("SELECT m.uid, CAST(m.meta_val AS UNSIGNED) AS pts, u.username, u.tribe FROM `{$engine->server->prefix}player_meta` m INNER JOIN `{$engine->server->prefix}user` u ON u.uid=m.uid WHERE m.meta_key='fireworks_sent' ORDER BY pts DESC, m.uid ASC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {}
        $list = [];
        $rk = 1;
        foreach ($rows as $rw) {
            $list[] = ['rank' => $rk++, 'id' => (int)$rw['uid'], 'playerId' => (int)$rw['uid'], 'name' => $rw['username'], 'playerName' => $rw['username'], 'tribeId' => (int)$rw['tribe'], 'points' => (int)$rw['pts']];
        }
        $myPts = $uid > 0 ? $engine->account->getPlayerMetaInt($uid, 'fireworks_sent') : 0;
        $myUser = $uid > 0 ? $engine->account->getById($uid) : null;
        $top = [
            'top10Fireworks' => $list,
            'results' => $list,
            'own' => ['rank' => '-', 'id' => $uid, 'name' => $myUser['username'] ?? '', 'points' => $myPts],
        ];
    } else {
        $top = $engine->ranking->getWeeklyTop($uid, $data['params']['rankingType'] ?? 'ranking_Player');
    }
    echo json_encode(array(
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
        "response" => $top,
    ));
}