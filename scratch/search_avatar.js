const fs = require('fs');
const code = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/js/game.original.js', 'utf8');

const regex = /Travian\.Directive\.avatarImage/g;
let m;
while ((m = regex.exec(code)) !== null) {
    console.log("Found at:", m.index);
    console.log(code.substring(m.index - 50, m.index + 500));
}
