const fs = require('fs');
const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.original.js', 'utf8');
const pos = content.indexOf('window.notificationCtrl.$inject');
if (pos !== -1) {
    console.log(content.substring(pos, pos + 200));
}
