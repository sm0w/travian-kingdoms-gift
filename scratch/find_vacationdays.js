const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

let pos = 0;
while ((pos = content.indexOf('vacationDays', pos)) !== -1) {
    console.log(`vacationDays at ${pos}:`);
    console.log(content.substring(Math.max(0, pos - 100), Math.min(content.length, pos + 200)));
    pos += 12;
}
