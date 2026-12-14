const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

// Find all occurrences of '.tribeId' being assigned
const re = /([a-zA-Z0-9_$.\[\]'"]+)\.tribeId\s*=/g;
let match;
while ((match = re.exec(content)) !== null) {
    const start = Math.max(0, match.index - 80);
    const end = Math.min(content.length, match.index + 80);
    console.log(`Pos: ${match.index} -> ${match[0]}`);
    console.log(`   ${content.substring(start, end).replace(/\n/g, ' ')}`);
}
