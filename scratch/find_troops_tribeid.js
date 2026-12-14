const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

const start = content.indexOf(";window['Troops'] = function Troops");
const end = content.indexOf("Troops.prototype = new AbstractModel()", start);
const troopsModelCode = content.substring(start, end);

let pos = 0;
while ((pos = troopsModelCode.indexOf('tribeId', pos)) !== -1) {
    console.log(`tribeId in Troops at ${pos}:`);
    console.log(troopsModelCode.substring(Math.max(0, pos - 50), Math.min(troopsModelCode.length, pos + 100)));
    pos += 7;
}
