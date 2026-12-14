const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

const pos = content.indexOf('selectRandomFace');
if (pos !== -1) {
    console.log(content.substring(Math.max(0, pos - 500), Math.min(content.length, pos + 1000)));
} else {
    console.log('Not found');
}
