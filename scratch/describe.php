<?php
$p = new PDO('mysql:host=127.0.0.1;dbname=travian5_new', 'root', '');
echo "=== s1_nodejs columns ===\n";
foreach ($p->query('DESCRIBE s1_nodejs') as $r) {
    echo "{$r['Field']} ({$r['Type']})\n";
}
