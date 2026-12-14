const fs = require('fs');
const t1 = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/lang/tr.js', 'utf8');
let idx = 0;
while ((idx = t1.indexOf('10000', idx)) !== -1) {
    console.log(t1.slice(Math.max(0, idx - 30), Math.min(t1.length, idx + 50)));
    idx += 5;
}
