<?php
$c = file_get_contents('C:/laragon\www\travian5\game\s1\engine\quest.php');
$lines = explode("\n", $c);
for ($i = 0; $i < min(150, count($lines)); $i++) {
    if (strpos($lines[$i], 'function') !== false) {
        echo "Line " . ($i + 1) . ": " . $lines[$i] . "\n";
    }
}
