const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.original.js', 'utf8');

const queries = [
    'userAreaCtrl',
    'notepad',
    'masterBuilder',
    'welcomeScreen'
];

queries.forEach(q => {
    let pos = 0;
    console.log(`\n=== SEARCH: ${q} ===`);
    let matches = 0;
    while ((pos = content.indexOf(q, pos)) !== -1) {
        console.log(`Found at char ${pos}:`);
        console.log(content.substring(Math.max(0, pos - 50), Math.min(content.length, pos + 150)));
        pos += q.length;
        matches++;
        if (matches >= 3) break;
    }
    if (matches === 0) console.log('None found');
});
