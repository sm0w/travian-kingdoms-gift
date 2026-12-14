const fs = require('fs');
const code = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/js/game.original.js', 'utf8');

const t1 = 'Travian.request("village/getTreasuriesCapacity", {villageId:c.i().data.villageId}, function(b) {\n      a.treasuriesStorageCapacity = b.data\n    })';
console.log('t1:', code.indexOf(t1));

const t2 = 'a.transformationFinished = 0;\n      for(var c = a.abortButtonShowTime = 0;c < b.length;c++) {';
console.log('t2:', code.indexOf(t2));
