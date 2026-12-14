const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

const pos = 1775677;
console.log(content.substring(pos - 1000, pos + 1000));
