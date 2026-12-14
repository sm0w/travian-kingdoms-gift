const fs = require('fs');
const lines = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.original.js', 'utf8').split('\n');
console.log('--- Lines 6590-6625 ---');
console.log(lines.slice(6590, 6625).join('\n'));
console.log('--- Lines 6745-6775 ---');
console.log(lines.slice(6745, 6775).join('\n'));
