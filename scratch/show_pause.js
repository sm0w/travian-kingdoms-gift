const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

const lines = content.split('\n');
console.log('Total lines:', lines.length);
if (lines.length > 24950) {
    console.log(lines.slice(24950, 25000).join('\n'));
} else {
    // If minified or fewer lines, let's search for pause
    let pos = 0;
    while ((pos = content.indexOf('.pause()', pos)) !== -1) {
        console.log(`pause at ${pos}:`);
        console.log(content.substring(pos - 100, pos + 100));
        pos += 8;
    }
}
