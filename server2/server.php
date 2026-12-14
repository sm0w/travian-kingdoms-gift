<?php

$ignoreLoad = true;
$_SERVER['HTTP_HOST'] = 'game_service';

$initAttempts = 0;
while (true) {
    try {
        include __DIR__ . '/../game/s1/engine/engine.php';
        break;
    } catch (Throwable $e) {
        $initAttempts++;
        echo "Init Error (attempt {$initAttempts}): " . $e->getMessage() . "\n";
        if ($initAttempts >= 15) {
            throw $e;
        }
        sleep(1);
    }
}

$interval = 0.5;

function msleep($time) {
    usleep($time * 1000000);
}

function reconnectEngineSql($engine) {
    $engine->sql = new PDO("mysql:host=" . SQL_HOST . "; dbname=" . SQL_DATB . ";", SQL_USER, SQL_PASS);
    $engine->sql->exec("SET CHARACTER SET utf8");
}

$lastRefresh = 0;
$installedServers = [];

while (true) {
    try {
        $now = time();
        if ($now - $lastRefresh >= 5 || empty($installedServers)) {
            $rows = query("SELECT * FROM `global_server_data` WHERE `installed`=1 ORDER BY `sid` ASC")->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($rows)) {
                foreach ($rows as &$r) {
                    $r['ww_position'] = !empty($r['ww_position']) ? json_decode($r['ww_position']) : [];
                }
                unset($r);
                $installedServers = $rows;
            }
            $lastRefresh = $now;
        }
        foreach ($installedServers as $srvRow) {
            $engine->server = (object)$srvRow;
            $engine->auto->work();
        }
    } catch (PDOException $e) {
        echo "DB Worker Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
        sleep(1);
        try {
            reconnectEngineSql($engine);
            echo "DB Reconnected.\n";
        } catch (Throwable $re) {
            echo "DB Reconnect failed: " . $re->getMessage() . "\n";
        }
    } catch (Throwable $e) {
        echo "Worker Error: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine() . "\n";
        echo $e->getTraceAsString() . "\n";
    }
    msleep($interval);
}
