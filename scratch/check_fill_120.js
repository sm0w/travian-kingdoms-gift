const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.original.js', 'utf8');

const idx = content.indexOf('this.fill = function');
if (idx !== -1) {
    console.log(content.substring(idx, idx + 1000));
} else {
    console.log('Not found');
}
