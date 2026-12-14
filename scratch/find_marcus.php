<?php
$files = [
    'tr.js' => 'C:/laragon/www/travian5/cdn/0.120.30/lang/tr.js',
    'en.js' => 'C:/laragon/www/travian5/cdn/0.120.30/lang/en.js',
    'game.js' => 'C:/laragon/www/travian5/cdn/0.120.30/js/game.js'
];
foreach ($files as $name => $path) {
    $c = file_get_contents($path);
    $pos = stripos($c, 'Marcus');
    if ($pos !== false) {
        echo "$name has Marcus at $pos: " . substr($c, max(0, $pos - 50), 100) . "\n";
    } else {
        echo "$name does not have Marcus\n";
    }
}
