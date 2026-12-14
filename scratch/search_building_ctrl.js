const fs = require('fs');
const code = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/js/game.original.js', 'utf8');

const regex = /["']building["']\s*:\s*\{[^}]*template/g;
let m;
while ((m = regex.exec(code)) !== null) {
    console.log(m.index, m[0]);
}

const regex2 = /buildingCtrl/g;
while ((m = regex2.exec(code)) !== null) {
    console.log("buildingCtrl:", m.index, code.substring(m.index - 50, m.index + 100));
}
