const fs = require('fs');

const path066 = 'C:/laragon/www/travian5/cdn/0.66/lang/tr.js';
const path120 = 'C:/laragon/www/travian5/cdn/0.120.30/lang/tr.js';

const tr066 = fs.readFileSync(path066, 'utf8');
const tr120 = fs.readFileSync(path120, 'utf8');

// Match keys: Travian.txt["..."] or Travian.txt....
const keyRegex = /Travian\.txt(?:\[["']([^"']+)["']\]|\.([a-zA-Z0-9_]+))\s*=\s*([^;]+);/g;

const keys066 = new Set();
let m;
while ((m = keyRegex.exec(tr066)) !== null) {
    const k = m[1] || m[2];
    keys066.add(k);
}

let addedCount = 0;
let toAppend = '\n\n// ====== ADDED FROM OFFICIAL VERSION 0.120.30 ======\n';

keyRegex.lastIndex = 0;
while ((m = keyRegex.exec(tr120)) !== null) {
    const k = m[1] || m[2];
    if (!keys066.has(k)) {
        toAppend += m[0] + '\n';
        addedCount++;
        keys066.add(k);
    }
}

if (addedCount > 0) {
    fs.writeFileSync(path066, tr066 + toAppend, 'utf8');
    console.log(`Successfully added ${addedCount} new Turkish translation keys from 0.120.30 to lang/tr.js!`);
} else {
    console.log("All Turkish translation keys already exist.");
}
