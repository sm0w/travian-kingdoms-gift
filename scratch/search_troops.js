const fs = require('fs');
const code = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/js/game.js', 'utf8');

const regex = /q\[h\]\.tribeId/g;
let m;
while ((m = regex.exec(code)) !== null) {
    console.log("Found q[h].tribeId at:", m.index);
    console.log(code.substring(Math.max(0, m.index - 200), Math.min(code.length, m.index + 300)));
}
