const fs = require('fs');
const lines = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game.js', 'utf8').replace(/\r/g, '').split('\n');
console.log(lines.slice(1350, 1420).join('\n'));
