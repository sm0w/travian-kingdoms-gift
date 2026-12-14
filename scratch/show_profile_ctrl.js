const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

const pos = content.indexOf('window.profileWindowCtrl = function');
console.log(content.substring(pos, pos + 1000));
