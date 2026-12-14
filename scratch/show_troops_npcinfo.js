const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

const pos = content.indexOf('this.data.npcInfo.tribeId');
console.log(content.substring(pos - 200, pos + 400));
