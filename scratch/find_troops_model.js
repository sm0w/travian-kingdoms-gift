const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js', 'utf8');

// Find Troops model definition and search for .tribeId
const posTroops = content.indexOf(";window['Troops'] = function Troops");
console.log('Troops model pos:', posTroops);
if (posTroops !== -1) {
    console.log(content.substring(posTroops, posTroops + 2500));
}
