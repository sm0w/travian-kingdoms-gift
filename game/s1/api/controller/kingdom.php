<?php

$action = $data['action'] ?? '';
$uid = isset($_SESSION[$engine->server->prefix . 'uid']) ? (int)$_SESSION[$engine->server->prefix . 'uid'] : 0;

if ($action == "startCoronationCeremony") {
    $kid = $engine->kingdom->create($data['params']['tag']);
    echo json_encode(array(
        "response" => [],
        "cache" => [
            $engine->village->get($data['params']['villageId']),
            $engine->account->getAjax($uid),
            $engine->kingdom->get($kid, true),
            $engine->kingdom->getStats($kid, true),
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($action == "changeTag") {
    $u = query("SELECT kingdom FROM `{$engine->server->prefix}user` WHERE uid=?", [$uid])->fetch(PDO::FETCH_ASSOC);
    $kid = (int)($u['kingdom'] ?? 0);
    $newTag = trim($data['params']['tag'] ?? '');
    if ($kid > 0 && !empty($newTag)) {
        $engine->kingdom->changeTag($kid, $newTag);
    }
    echo json_encode([
        "response" => [],
        "cache" => [
            $engine->kingdom->get($kid, true),
            $engine->account->getAjax($uid),
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "changeDescription" || $action == "changeInternalDescription") {
    $u = query("SELECT kingdom FROM `{$engine->server->prefix}user` WHERE uid=?", [$uid])->fetch(PDO::FETCH_ASSOC);
    $kid = !empty($data['params']['groupId']) ? (int)$data['params']['groupId'] : (int)($u['kingdom'] ?? 0);

    $pub = isset($data['params']['publicDescription']);
    $desc = $pub ? ($data['params']['publicDescription'] ?? '') : ($data['params']['internalDescription'] ?? '');
    if ($kid > 0) {
        $engine->kingdom->changeDesc($kid, $desc, $pub);
    }

    echo json_encode(array(
        "response" => [],
        "cache" => [
            $engine->kingdom->get($kid, true),
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($action == "cancelKingdom") {
    // King abdicates / disbands
    $u = query("SELECT kingdom FROM `{$engine->server->prefix}user` WHERE uid=?", [$uid])->fetch(PDO::FETCH_ASSOC);
    $kid = (int)($u['kingdom'] ?? 0);
    $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE id=? AND king=?", [$kid, $uid])->fetch(PDO::FETCH_ASSOC);

    if ($k) {
        $candidateId = 0;
        if (!empty($k['duke1'])) $candidateId = (int)$k['duke1'];
        elseif (!empty($k['duke2'])) $candidateId = (int)$k['duke2'];
        elseif (!empty($k['duke3'])) $candidateId = (int)$k['duke3'];
        elseif (!empty($k['duke4'])) $candidateId = (int)$k['duke4'];

        if ($candidateId > 0) {
            $dukeField = 'duke1';
            for ($i = 1; $i <= 4; $i++) {
                if ($k['duke' . $i] == $candidateId) {
                    $dukeField = 'duke' . $i;
                    break;
                }
            }
            query("UPDATE `{$engine->server->prefix}kingdom` SET `king`=?, `{$dukeField}`=? WHERE `id`=?", [$candidateId, $uid, $kid]);
        } else {
            query("UPDATE `{$engine->server->prefix}user` SET `kingdom`=0 WHERE `kingdom`=?", [$kid]);
            query("DELETE FROM `{$engine->server->prefix}kingdom` WHERE `id`=?", [$kid]);
            $kid = 0;
        }
    }

    echo json_encode([
        "response" => [],
        "cache" => array_merge([
            $engine->account->getAjax($uid),
            $engine->kingdom->get($kid, true),
        ], $engine->cache->getAll()),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "cancelGovernor") {
    $targetUid = (!empty($data['params']['playerId']) && $data['params']['playerId'] != -1) ? (int)$data['params']['playerId'] : $uid;
    $u = query("SELECT kingdom FROM `{$engine->server->prefix}user` WHERE uid=?", [$targetUid])->fetch(PDO::FETCH_ASSOC);
    $kid = (int)($u['kingdom'] ?? 0);
    query("UPDATE `{$engine->server->prefix}user` SET `kingdom`=0 WHERE `uid`=?", [$targetUid]);

    echo json_encode([
        "response" => [],
        "cache" => array_merge([
            $engine->account->getAjax($uid),
            $engine->kingdom->get($kid, true),
        ], $engine->cache->getAll()),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "cancelDuke") {
    $targetUid = (!empty($data['params']['playerId']) && $data['params']['playerId'] != -1) ? (int)$data['params']['playerId'] : $uid;
    $u = query("SELECT kingdom FROM `{$engine->server->prefix}user` WHERE uid=?", [$targetUid])->fetch(PDO::FETCH_ASSOC);
    $kid = (int)($u['kingdom'] ?? 0);
    $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE id=?", [$kid])->fetch(PDO::FETCH_ASSOC);
    if ($k) {
        for ($i = 1; $i <= 4; $i++) {
            if ($k['duke' . $i] == $targetUid) {
                query("UPDATE `{$engine->server->prefix}kingdom` SET `duke{$i}`='' WHERE `id`=?", [$kid]);
                break;
            }
        }
    }

    echo json_encode([
        "response" => [],
        "cache" => array_merge([
            $engine->account->getAjax($uid),
            $engine->kingdom->get($kid, true),
        ], $engine->cache->getAll()),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "cancelViceKing") {
    $targetUid = (!empty($data['params']['playerId']) && (int)$data['params']['playerId'] > 0) ? (int)$data['params']['playerId'] : $uid;
    $u = query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
    $kid = (int)($u['kingdom'] ?? 0);
    $cache = [$engine->account->getAjax($uid)];
    if ($kid > 0) {
        $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=? LIMIT 1", [$kid])->fetch(PDO::FETCH_ASSOC);
        if ($k && ((int)$k['king'] === $uid || $targetUid === $uid)) {
            $changed = false;
            for ($i = 1; $i <= 4; $i++) {
                if ((int)($k['duke' . $i] ?? 0) === $targetUid) {
                    query("UPDATE `{$engine->server->prefix}kingdom` SET `duke{$i}`='' WHERE `id`=?", [$kid]);
                    $changed = true;
                }
            }
            if ($changed && $targetUid !== $uid) {
                $engine->auto->emitCache($targetUid, $engine->account->getAjax($targetUid));
            }
        }
        $cache[] = $engine->kingdom->get($kid, true);
    }
    echo json_encode([
        "response" => [],
        "cache" => $cache,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "getDukeCandidate") {
    $kingdomId = isset($data['params']['kingdomId']) ? (int)$data['params']['kingdomId'] : 0;
    $k = query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$kingdomId])->fetch(PDO::FETCH_ASSOC);
    $candidateId = 0;
    if ($k) {
        if (!empty($k['duke1'])) $candidateId = (int)$k['duke1'];
        elseif (!empty($k['duke2'])) $candidateId = (int)$k['duke2'];
        elseif (!empty($k['duke3'])) $candidateId = (int)$k['duke3'];
        elseif (!empty($k['duke4'])) $candidateId = (int)$k['duke4'];
    }

    echo json_encode(array(
        "response" => [
            "playerId" => $candidateId
        ],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($action == "getNews") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $uRow = $uid > 0 ? query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC) : null;
    $kid = $uRow ? (int)$uRow['kingdom'] : 0;
    $start = (int)($data['params']['start'] ?? 0);
    $count = (int)($data['params']['count'] ?? 20);
    echo json_encode(array(
        "response" => $engine->kingdom->getNews($kid, $start, $count),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($action == "offerPromotion") {
    $fromUid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $toUid = (int)($data['params']['playerId'] ?? 0);
    $role = (int)($data['params']['kingdomRole'] ?? 2);
    $txt = (string)($data['params']['customText'] ?? '');
    $res = $engine->kingdom->offerPromotion($fromUid, $toUid, $role, $txt);
    if (empty($res['ok'])) {
        echo json_encode(["errors" => [["message" => $res['error'] ?? 'Error']], "serialNo" => $engine->session->serialNo(), "time" => round(microtime(true) * 1000)]);
    } else {
        echo json_encode(["response" => [], "serialNo" => $engine->session->serialNo(), "time" => round(microtime(true) * 1000)]);
    }
} elseif ($action == "offerUnion") {
    $fromUid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $kingId = (int)($data['params']['kingId'] ?? 0);
    $res = $engine->kingdom->offerUnion($fromUid, $kingId);
    if (empty($res['ok'])) {
        echo json_encode(["errors" => [["message" => $res['error'] ?? 'Error']], "serialNo" => $engine->session->serialNo(), "time" => round(microtime(true) * 1000)]);
    } else {
        echo json_encode(["response" => [], "serialNo" => $engine->session->serialNo(), "time" => round(microtime(true) * 1000)]);
    }
} elseif ($action == "getFightStrengthRanks") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $uRow = $uid > 0 ? query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC) : null;
    $kid = $uRow ? (int)$uRow['kingdom'] : 0;
    echo json_encode(array(
        "response" => $engine->kingdom->getFightStrengthRanks($kid),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($action == "acceptInvitation") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $invId = (int)($data['params']['id'] ?? 0);
    $res = $engine->kingdom->acceptInvitation($invId, $uid);
    $cache = [
        [
            "name" => "Collection:GroupInvitation:player:{$uid}",
            "data" => ["operation" => 1, "cache" => $engine->kingdom->getInvitations('player', $uid)],
        ],
        $engine->account->getAjax($uid),
    ];
    if (!empty($res['kingdomId'])) {
        $cache[] = $engine->kingdom->get($res['kingdomId']);
    }
    echo json_encode([
        "response" => $res,
        "cache" => $cache,
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "declineInvitation") {
    $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $invId = (int)($data['params']['id'] ?? 0);
    $engine->kingdom->declineInvitation($invId, $uid);
    echo json_encode([
        "response" => [],
        "cache" => [[
            "name" => "Collection:GroupInvitation:player:{$uid}",
            "data" => ["operation" => 1, "cache" => $engine->kingdom->getInvitations('player', $uid)],
        ]],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "checkUnion") {
    $myUid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $targetKingId = (int)($data['params']['kingId'] ?? 0);
    $myUser = $myUid > 0 ? query("SELECT `uid`, `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$myUid])->fetch(PDO::FETCH_ASSOC) : null;
    $myKid = $myUser ? (int)$myUser['kingdom'] : 0;
    $myKingdom = $myKid > 0 ? query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=? LIMIT 1", [$myKid])->fetch(PDO::FETCH_ASSOC) : null;
    $targetUser = $targetKingId > 0 ? query("SELECT `uid`, `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$targetKingId])->fetch(PDO::FETCH_ASSOC) : null;
    $targetKid = $targetUser ? (int)$targetUser['kingdom'] : 0;
    $targetKingdom = $targetKid > 0 ? query("SELECT * FROM `{$engine->server->prefix}kingdom` WHERE `id`=? LIMIT 1", [$targetKid])->fetch(PDO::FETCH_ASSOC) : null;

    if (!$myKingdom || (int)$myKingdom['king'] !== $myUid) {
        echo json_encode([
            "errors" => [["message" => "Kingdom.Union.Error.NotKing", "params" => []]],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } elseif (!$targetKingdom || (int)$targetKingdom['king'] !== $targetKingId || $targetKid === $myKid) {
        echo json_encode([
            "errors" => [["message" => "Kingdom.Union.Error.InvalidTargetKingdom", "params" => []]],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } else {
        echo json_encode([
            "response" => ["canUnify" => true, "kingdomId" => $targetKid],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    }
} elseif ($action == "assignTreasurySlot" || $action == "deleteTreasurySlotPermission") {
    $cache = [];
    include __DIR__ . '/cache/TreasurySlot.php';
    if (isset($r)) $cache[] = $r;
    echo json_encode([
        "cache" => $cache,
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "cancelInvitationReservation") {
    $invId = (int)($data['params']['id'] ?? ($data['params']['invitationId'] ?? 0));
    if ($invId > 0) {
        try {
            query("DELETE FROM `{$engine->server->prefix}kingdom_invite` WHERE `id`=?", [$invId]);
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "checkRelocation") {
    $myUid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cellId = (int)($data['params']['cellId'] ?? 0);
    $targetPid = (int)($data['params']['playerId'] ?? $myUid);
    $myU = $myUid > 0 ? query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$myUid])->fetch(PDO::FETCH_ASSOC) : null;
    $targetU = $targetPid > 0 ? query("SELECT `uid`, `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$targetPid])->fetch(PDO::FETCH_ASSOC) : null;
    $cellOccupied = $cellId > 0 ? (bool)query("SELECT `wid` FROM `{$engine->server->prefix}village` WHERE `wid`=? LIMIT 1", [$cellId])->fetchColumn() : true;
    $tile = $cellId > 0 ? query("SELECT `fieldtype` FROM `{$engine->server->prefix}world` WHERE `id`=? LIMIT 1", [$cellId])->fetch(PDO::FETCH_ASSOC) : null;
    $canReloc = ($targetU && $myU && (int)$myU['kingdom'] > 0 && (int)$targetU['kingdom'] === (int)$myU['kingdom'] && !$cellOccupied && $tile && (string)$tile['fieldtype'] !== '0');
    if (!$canReloc) {
        echo json_encode([
            "errors" => [["message" => "Kingdom.Relocation.NotPossible", "params" => []]],
            "response" => ["canRelocate" => false],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    } else {
        echo json_encode([
            "response" => ["canRelocate" => true, "cellId" => $cellId, "playerId" => $targetPid],
            "serialNo" => $engine->session->serialNo(),
            "time" => round(microtime(true) * 1000),
        ]);
    }
} elseif ($action == "offerRelocation") {
    $myUid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
    $cellId = (int)($data['params']['cellId'] ?? 0);
    $targetPid = (int)($data['params']['playerId'] ?? 0);
    $sent = false;
    if ($myUid > 0 && $targetPid > 0 && $cellId > 0) {
        $myU = query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$myUid])->fetch(PDO::FETCH_ASSOC);
        $targetU = query("SELECT `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=? LIMIT 1", [$targetPid])->fetch(PDO::FETCH_ASSOC);
        if ($myU && $targetU && (int)$myU['kingdom'] > 0 && (int)$myU['kingdom'] === (int)$targetU['kingdom']) {
            try {
                query("INSERT INTO `{$engine->server->prefix}map_marker` (`owner`, `type`, `color`, `targetId`, `editText`, `data`) VALUES (?, 4, 2, ?, ?, ?)", [
                    $targetPid,
                    $cellId,
                    "relocate {$cellId}",
                    json_encode(['isGlobal' => 1, 'creatorPlayerId' => $myUid, 'kingdomId' => (int)$myU['kingdom'], 'cellId' => $cellId])
                ]);
                $engine->notification->add($targetPid, 37, (string)$cellId, 'radialMenu_kingdomInvite_small_flat_black', time() + 86400);
                $sent = true;
            } catch (Throwable $e) {}
        }
    }
    echo json_encode([
        "response" => ["success" => $sent],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "getDukeDismissalInformation") {
    echo json_encode([
        "response" => ["canDismiss" => true, "cooldown" => 0],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} elseif ($action == "getTop3NearbyKings") {
    $kings = [];
    try {
        $rows = query("SELECT k.`id` AS kingdomId, k.`tag`, k.`king`, u.`username` FROM `{$engine->server->prefix}kingdom` k LEFT JOIN `{$engine->server->prefix}user` u ON k.`king`=u.`uid` LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $kings[] = [
                'kingdomId' => (int)$row['kingdomId'],
                'kingId' => (int)$row['king'],
                'kingName' => $row['username'] ?? '',
                'tag' => $row['tag'] ?? '',
            ];
        }
    } catch (Throwable $e) {}
    echo json_encode([
        "response" => ["kings" => $kings],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} else {
    echo json_encode(array(
        "response" => [],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
}
