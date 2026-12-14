<?php

$action = $data['action'] ?? '';
$params = $data['params'] ?? [];
$uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);

if ($action === 'deleteThread' && $uid > 0) {
    $threadId = trim((string)($params['threadId'] ?? ($params['roomId'] ?? '')));
    $boardType = strtolower((string)($params['boardType'] ?? ''));
    $boardId = (int)($params['boardId'] ?? 0);
    $allowed = false;
    if ($boardType === 'kingdom' && $boardId > 0) {
        $role = (int)$engine->kingdom->getRole($boardId, $uid);
        $allowed = ($role === 1 || $role === 2);
    } elseif ($threadId !== '') {
        $allowed = true;
    }
    if ($allowed && $threadId !== '') {
        try {
            query("DELETE FROM `{$engine->server->prefix}chat_line` WHERE `room`=?", [$threadId]);
            query("DELETE FROM `{$engine->server->prefix}chat_room` WHERE `roomId`=?", [$threadId]);
        } catch (Throwable $e) {}
    }
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
} else {
    echo json_encode([
        "response" => ["success" => true],
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ]);
}
