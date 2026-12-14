const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

const regex = /([a-zA-Z0-9_$.]+)(\.tribeId|\['tribeId'\])\s*=/g;
let m;
while ((m = regex.exec(content)) !== null) {
    const snippet = content.substring(Math.max(0, m.index - 50), Math.min(content.length, m.index + 100));
    console.log(`Match at ${m.index}: ${m[0]}`);
    console.log('   Snippet:', snippet.replace(/\n/g, ' '));
}
