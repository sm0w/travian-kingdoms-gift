<?php
include_once dirname(__FILE__).'/../engine/session.php';

if (!empty($_GET['msid']) && !empty($_GET['token']) && $_GET['token'] == md5($_GET['msid'])) {
    $engine->account->Login($_GET['msid']);
} elseif (!empty($_SESSION['lobby_uid'])) {
    header("Location: " . $lobby_url);
} else {
    header("Location: " . $index_url);
}