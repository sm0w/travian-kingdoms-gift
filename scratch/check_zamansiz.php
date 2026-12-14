<?php
$p = new PDO('mysql:host=127.0.0.1;dbname=travian5_new', 'root', '');
$u = $p->query('SELECT * FROM s1_user WHERE uid=122')->fetch(PDO::FETCH_ASSOC);
print_r($u);
