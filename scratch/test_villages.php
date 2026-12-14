<?php
$p = new PDO('mysql:host=127.0.0.1;dbname=travian5_new', 'root', '');
$prefix = 's1_';
$list = $p->query("SELECT v.wid, v.owner, v.vname, u.username, u.is_admin FROM `{$prefix}village` v LEFT JOIN `{$prefix}user` u ON v.owner=u.uid ORDER BY u.is_admin DESC, u.uid ASC, v.wid ASC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
echo "Count: " . count($list) . "\n";
print_r($list);
