<?php
$_SERVER['REQUEST_URI'] = '/account/change-email/applicationDomain/lobby.localtest.me/applicationInGame/0/applicationId/travian-ks/applicationCountryId/us/applicationInstanceId/portal-us/applicationLanguageId/en_US/applicationStyles/applicationCookieRead/0/applicationCookieEnabled/1?msname=msid&msid=65944552d265b166';

include_once 'C:/laragon/www/travian5/mellon/engine/page.php';
$p = new Page();
echo "URI(0): " . $p->getURI(0) . "\n";
echo "URI(1): " . $p->getURI(1) . "\n";
echo "URI(2): " . $p->getURI(2) . "\n";
