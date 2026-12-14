const http = require('http');

const postData = JSON.stringify({
    controller: 'player',
    action: 'changeSettings',
    params: {
        newSettings: {
            notpadsVisible: true,
            enableTabNotifications: true
        }
    },
    session: ''
});

// We can test calling PHP setting change directly
const { execSync } = require('child_process');
const out = execSync(`& 'C:\\laragon\\bin\\php\\php-8.3.30-Win32-vs16-x64\\php.exe' -r "
session_start();
include 'C:/laragon/www/travian5/game/s1/engine/engine.php';
$_SESSION['s1_uid'] = 122;
\\$engine->setting->change(['notpadsVisible' => true, 'enableTabNotifications' => true, 'playerId' => 122]);
echo json_encode(\\$engine->setting->getAll(true));
"`, { shell: 'powershell' });

console.log('Result:', out.toString());
