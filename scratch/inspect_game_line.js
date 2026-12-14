const fs = require('fs');
const g = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/js/game.js', 'utf8');
const lines = g.split('\n');
console.log('Total lines:', lines.length);
for (let i = 6585; i <= 6610 && i < lines.length; i++) {
    console.log(i + ': ' + lines[i].substring(0, 140));
}
