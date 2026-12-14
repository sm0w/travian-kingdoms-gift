<?php
$settingsFile = __DIR__ . '/../../../site_settings.json';
$helpUrl = 'https://support.kingdoms.com/';
if (file_exists($settingsFile)) {
    $s = json_decode(file_get_contents($settingsFile), true);
    if (is_array($s) && !empty($s['help_center_url'])) {
        $helpUrl = trim($s['help_center_url']);
    }
}
header('Location: ' . $helpUrl, true, 302);
exit;
