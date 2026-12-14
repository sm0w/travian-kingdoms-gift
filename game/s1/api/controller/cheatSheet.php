<?php

$action = $data['action'] ?? '';
$response = [];
if ($action === 'getColorTable') {
    $response = ["colors" => []];
} elseif ($action === 'getSprites') {
    $response = ["sprites" => []];
}

echo json_encode([
    "response" => $response,
    "serialNo" => $engine->session->serialNo(),
    "time" => round(microtime(true) * 1000),
]);
