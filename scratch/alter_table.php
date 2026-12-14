<?php
$p = new PDO('mysql:host=127.0.0.1;dbname=travian5_new', 'root', '');
$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
try {
    $p->exec("ALTER TABLE `s1_village` MODIFY `wood` DOUBLE NOT NULL DEFAULT '0'");
    $p->exec("ALTER TABLE `s1_village` MODIFY `clay` DOUBLE NOT NULL DEFAULT '0'");
    $p->exec("ALTER TABLE `s1_village` MODIFY `iron` DOUBLE NOT NULL DEFAULT '0'");
    $p->exec("ALTER TABLE `s1_village` MODIFY `crop` DOUBLE NOT NULL DEFAULT '0'");
    $p->exec("ALTER TABLE `s1_village` MODIFY `maxstore` BIGINT NOT NULL DEFAULT '800'");
    $p->exec("ALTER TABLE `s1_village` MODIFY `maxcrop` BIGINT NOT NULL DEFAULT '800'");
    echo "SUCCESS: Altered columns to DOUBLE and BIGINT!\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
