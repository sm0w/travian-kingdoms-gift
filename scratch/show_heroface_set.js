const fs = require('fs');
const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');
const pos = 2827066;
console.log(content.substring(pos - 400, pos + 400));
