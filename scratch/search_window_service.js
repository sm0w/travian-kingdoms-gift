const fs = require('fs');
const code = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/js/game.original.js', 'utf8');

const regex = /this\.openWindow\s*=\s*function/g;
let m;
while ((m = regex.exec(code)) !== null) {
    console.log(m.index, code.substring(m.index, m.index + 200).replace(/\n/g, ' '));
}

const regex2 = /\.service\([\"']WindowService[\"']/g;
while ((m = regex2.exec(code)) !== null) {
    console.log(m.index, code.substring(m.index - 50, m.index + 200).replace(/\n/g, ' '));
}
