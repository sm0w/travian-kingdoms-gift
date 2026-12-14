const fs = require('fs');
const t1 = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/lang/tr.js', 'utf8');
for (let i = 10000; i <= 10025; i++) {
    const key = 'Travian.txt.QuestHeader_' + i + '=';
    const idx = t1.indexOf(key);
    if (idx !== -1) {
        const val = t1.slice(idx + key.length, t1.indexOf(';', idx));
        console.log(i, val);
    }
}
