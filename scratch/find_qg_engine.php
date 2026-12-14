<?php
$files = glob('C:/laragon/www/travian5/game/s1/engine/*.php');
foreach ($files as $file) {
    $c = file_get_contents($file);
    if (strpos($c, 'questGiver') !== false) {
        echo basename($file) . " has questGiver\n";
    }
}
