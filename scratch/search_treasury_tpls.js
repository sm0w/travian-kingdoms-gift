const fs = require('fs');
const code = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/templates.php', 'utf8');

const regex = /id=["'][^"']*hiddenTreasury[^"']*["']/gi;
let m;
while ((m = regex.exec(code)) !== null) {
    console.log(m[0]);
}

const regex2 = /id=["'][^"']*treasury[^"']*["']/gi;
while ((m = regex2.exec(code)) !== null) {
    console.log(m[0]);
}
