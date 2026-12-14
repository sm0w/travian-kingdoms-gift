const fs = require('fs');
const path = require('path');

const baseDir = 'C:\\laragon\\www\\travian5\\cdn\\0.120.30';
const filesToCheck = [
    'lang/tr.js',
    'lang/tr_quests_version2.js',
    'js/quests_version2.js',
    'js/game.js',
    'layout/css/mellonModal.css',
    'js/sdk-js.js'
];

filesToCheck.forEach(f => {
    const full = path.join(baseDir, f);
    if (fs.existsSync(full)) {
        console.log(`FOUND: ${f} (${fs.statSync(full).size} bytes)`);
    } else {
        console.log(`MISSING: ${f}`);
    }
});
