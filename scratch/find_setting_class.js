const fs = require('fs');
const path = require('path');

function findInDir(dir, pattern) {
    const files = fs.readdirSync(dir);
    for (const f of files) {
        const full = path.join(dir, f);
        if (fs.statSync(full).isDirectory()) {
            findInDir(full, pattern);
        } else if (f.endsWith('.php')) {
            const content = fs.readFileSync(full, 'utf8');
            if (content.includes(pattern)) {
                console.log(`Found "${pattern}" in: ${full}`);
            }
        }
    }
}

findInDir('C:\\laragon\\www\\travian5\\game\\s1\\engine', 'class Setting');
