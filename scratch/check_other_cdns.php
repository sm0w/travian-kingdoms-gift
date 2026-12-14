<?php
$files = [
    'cdn/0.48/js/game.js' => 'C:/laragon/www/travian5/cdn/0.48/js/game.js',
    'cdn/0.66/js/game.js' => 'C:/laragon/www/travian5/cdn/0.66/js/game.js'
];
foreach ($files as $name => $path) {
    if (file_exists($path)) {
        $c = file_get_contents($path);
        preg_match_all('/questGiver\s*[:=]\s*[0-9]+/i', $c, $m);
        echo "$name matches: " . count($m[0]) . "\n";
    }
}
