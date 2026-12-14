<?php
$p = new PDO('mysql:host=127.0.0.1;dbname=travian5_new', 'root', '');
echo "=== global_user ===\n";
foreach ($p->query('SELECT * FROM global_user') as $u) {
    print_r($u);
}
