const fs = require('fs');

const f1 = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game_full.js', 'utf8').split('\n');
const f2 = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game.js', 'utf8').split('\n');

console.log('f1 (game_full.js) lines:', f1.length);
console.log('f2 (game.js) lines:', f2.length);

// Compare lines and print differences
let diffCount = 0;
const maxDiffs = 20;
for (let i = 0; i < Math.max(f1.length, f2.length); i++) {
    const l1 = f1[i] || '';
    const l2 = f2[i] || '';
    if (l1 !== l2) {
        console.log(`Line ${i + 1}:`);
        console.log(`  OLD: ${l1.substring(0, 100)}`);
        console.log(`  NEW: ${l2.substring(0, 100)}`);
        diffCount++;
        if (diffCount >= maxDiffs) break;
    }
}
