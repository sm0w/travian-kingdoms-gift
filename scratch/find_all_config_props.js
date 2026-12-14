const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.original.js', 'utf8');

const regex = /Travian\.Config\[['"]([a-zA-Z0-9_]+)['"]\]|Travian\.Config\.([a-zA-Z0-9_]+)/g;
const props = new Set();
let match;
while ((match = regex.exec(content)) !== null) {
    props.add(match[1] || match[2]);
}

console.log('Travian.Config properties accessed in 0.120.30:');
console.log(Array.from(props).sort());
