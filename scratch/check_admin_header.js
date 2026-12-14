const fs = require('fs');
const lines = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game.js', 'utf8').split('\n');
console.log(lines.slice(10140, 10170).join('\n'));
