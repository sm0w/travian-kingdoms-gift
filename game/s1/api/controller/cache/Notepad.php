<?php
global $engine;
$uid = $_SESSION[$engine->server->prefix . 'uid'] ?? null;
$notes = [];
if ($uid) {
    $rows = query("SELECT * FROM `{$engine->server->prefix}notepad` WHERE `owner` = ? ORDER BY `id` ASC;", [$uid])->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $notes[] = [
            'name' => 'Notepad:' . $row['id'],
            'data' => [
                'id' => (int)$row['id'],
                'positionX' => (float)$row['x'],
                'positionY' => (float)$row['y'],
                'sizeX' => (float)$row['width'],
                'sizeY' => (float)$row['height'],
                'text' => (string)$row['text'],
            ],
        ];
    }
}

$r = array(
    'name' => 'Collection:Notepad:',
    'data' => array(
        'cache' => $notes,
        'operation' => 1,
    ),
);
