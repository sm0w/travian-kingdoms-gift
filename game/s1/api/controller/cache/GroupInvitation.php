<?php
$r = [
    "name" => "Collection:GroupInvitation:{$action[2]}:{$action[3]}",
    "data" => [
        "operation" => 1,
        "cache" => $engine->kingdom->getInvitations($action[2], $action[3]),
    ],
];
