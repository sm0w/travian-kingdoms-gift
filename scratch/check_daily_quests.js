const fs = require('fs');
const tr = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/lang/tr.js', 'utf8');
for (let id = 10000; id <= 10018; id++) {
    const key = '"QuestHeader_' + id + '":';
    const idx = tr.indexOf(key);
    if (idx !== -1) {
        const line = tr.slice(idx, idx + 100);
        console.log(id, line.split('"')[3]);
    }
}
