const fs = require('fs');
const code = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/js/game.original.js', 'utf8');

const regex = /registerWindow|addWindow|windowParams|windowConfig/g;
let m;
while ((m = regex.exec(code)) !== null) {
    console.log(m.index, code.substring(m.index - 50, m.index + 120).replace(/\n/g, ' '));
}
