const fs = require('fs');
const code = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/templates.php', 'utf8');

const search = 'id="tpl/building/hiddenTreasury/hiddenTreasury_main.html"';
const idx = code.indexOf(search);
console.log('Found:', idx);
if (idx !== -1) {
    console.log(code.substring(idx, idx + 1000));
}
