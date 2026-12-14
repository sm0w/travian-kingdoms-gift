const fs = require('fs');

const f1 = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game_full.js', 'utf8').replace(/\r/g, '').split('\n');
const f2 = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game.js', 'utf8').replace(/\r/g, '').split('\n');

let diffs = [];
for (let i = 0; i < Math.min(f1.length, f2.length); i++) {
    if (f1[i] !== f2[i]) {
        diffs.push({
            line: i + 1,
            l1: f1[i].substring(0, 100),
            l2: f2[i].substring(0, 100)
        });
        if (diffs.length >= 10) break;
    }
}
console.log('Diff count:', diffs.length);
console.log(JSON.stringify(diffs, null, 2));
