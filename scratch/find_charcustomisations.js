const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game.js', 'utf8');
const pos = content.indexOf('charCustomisations =');
if (pos !== -1) {
    console.log(content.substring(pos, pos + 1000));
} else {
    const pos2 = content.indexOf('charCustomisations');
    console.log('pos2:', pos2);
    if (pos2 !== -1) console.log(content.substring(pos2 - 100, pos2 + 400));
}
