const fs = require('fs');
const t066 = fs.readFileSync('C:/laragon/www/travian5/cdn/0.66/templates.php', 'utf8');
const t120 = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/templates.html', 'utf8');

function getIds(txt) {
    const ids = new Set();
    const regex = /id=["'](tpl\/[^"']+)["']/g;
    let m;
    while ((m = regex.exec(txt)) !== null) {
        ids.add(m[1]);
    }
    return ids;
}

const ids066 = getIds(t066);
const ids120 = getIds(t120);

console.log('0.66 count:', ids066.size);
console.log('0.120 count:', ids120.size);

const in120not066 = [...ids120].filter(x => !ids066.has(x));
const in066not120 = [...ids066].filter(x => !ids120.has(x));

console.log('In 120 but not 066 (' + in120not066.length + '):', in120not066.slice(0, 25));
console.log('In 066 but not 120 (' + in066not120.length + '):', in066not120.slice(0, 25));
