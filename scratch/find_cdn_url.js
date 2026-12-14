const fs = require('fs');
const path = require('path');

function search(dir) {
    const list = fs.readdirSync(dir);
    for (const f of list) {
        const full = path.join(dir, f);
        if (f === 'node_modules' || f === '.git' || f === 'scratch') continue;
        const stat = fs.statSync(full);
        if (stat.isDirectory()) {
            search(full);
        } else if (f.endsWith('.php')) {
            const content = fs.readFileSync(full, 'utf8');
            if (content.includes('$cdn_url =') || content.includes('cdn_url =')) {
                console.log(`Found in: ${full}`);
                const lines = content.split('\n');
                lines.forEach((l, idx) => {
                    if (l.includes('cdn_url')) console.log(`  Line ${idx+1}: ${l.trim()}`);
                });
            }
        }
    }
}

search('C:\\laragon\\www\\travian5');
