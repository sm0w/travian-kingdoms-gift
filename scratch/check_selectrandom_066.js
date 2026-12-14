const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game.js', 'utf8');

const pos = content.indexOf('this.selectRandomFace = function');
console.log(content.substring(pos, pos + 600));
