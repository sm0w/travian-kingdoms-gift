const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

const lines = content.split('\n');
console.log(lines.slice(28945, 28970).join('\n'));
