const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

let pos = 0;
while ((pos = content.indexOf('selectRandomFace', pos)) !== -1) {
    console.log(`\nMatch at ${pos}:`);
    console.log(content.substring(Math.max(0, pos - 100), Math.min(content.length, pos + 300)));
    pos += 'selectRandomFace'.length;
}
