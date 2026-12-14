const fs = require('fs');

const f1 = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game_full.js', 'utf8').replace(/\r/g, '').split('\n');
const f2 = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game.js', 'utf8').replace(/\r/g, '').split('\n');

// Find all disjoint blocks of differences
let i1 = 0, i2 = 0;
let blocks = [];
while (i1 < f1.length && i2 < f2.length) {
    if (f1[i1] !== f2[i2]) {
        // search sync ahead
        let syncFound = false;
        for (let look1 = 1; look1 < 200 && (i1 + look1) < f1.length; look1++) {
            for (let look2 = 1; look2 < 200 && (i2 + look2) < f2.length; look2++) {
                if (f1[i1 + look1] === f2[i2 + look2] && f1[i1 + look1].length > 10) {
                    blocks.push({
                        oldLines: `${i1 + 1}..${i1 + look1}`,
                        newLines: `${i2 + 1}..${i2 + look2}`,
                        oldContent: f1.slice(i1, i1 + look1).join('\n'),
                        newContent: f2.slice(i2, i2 + look2).join('\n')
                    });
                    i1 += look1;
                    i2 += look2;
                    syncFound = true;
                    break;
                }
            }
            if (syncFound) break;
        }
        if (!syncFound) {
            i1++;
            i2++;
        }
    } else {
        i1++;
        i2++;
    }
}

console.log(`Found ${blocks.length} changed blocks:`);
blocks.forEach((b, idx) => {
    console.log(`\n=== BLOCK ${idx + 1} (old: ${b.oldLines}, new: ${b.newLines}) ===`);
    console.log('--- NEW CONTENT ---');
    console.log(b.newContent.substring(0, 300));
});
