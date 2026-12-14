const fs = require('fs');

const patchScript = 'C:\\laragon\\www\\travian5\\scratch\\patch_complete_012030.js';
let patchCode = fs.readFileSync(patchScript, 'utf8');

// Add Patch 14: Settings vacationDays safeguard
const patch14 = `
// 14. Settings vacationDays safeguard
const target14 = '    a.vacationDaysDropdown.options = Array.apply(null, {length:Travian.Config.vacation.vacationDays - a.player.data.usedVacationDays + 1}).map(Number.call, Number).slice(1);';
const replace14 = \`    var vacDays = (Travian.Config.vacation && Travian.Config.vacation.vacationDays) || 14;
    var usedVac = (a.player && a.player.data && a.player.data.usedVacationDays) || 0;
    a.vacationDaysDropdown.options = Array.apply(null, {length: Math.max(0, vacDays - usedVac + 1)}).map(Number.call, Number).slice(1);\`;
if (code.indexOf(target14) !== -1) {
    code = code.replace(target14, replace14);
    console.log('Patched 14: Settings vacationDays safeguard');
} else {
    console.warn('Target 14 not found!');
}
`;

// Add Patch 15: Troops tribeId array bounds safeguard
const patch15 = `
// 15. Troops tribeId bounds safeguard
const target15 = '      var k = g.data, h = k.tribeId, m = k.status, l = k.playerId, p = k.villageId;\\n      q[h].tribeId = h;\\n      q[h].tribe = Player.TRIBE_NAME[h];';
const replace15 = \`      var k = g.data, h = k.tribeId, m = k.status, l = k.playerId, p = k.villageId;
      if (!q[h]) { q[h] = angular.copy(b); }
      q[h].tribeId = h;
      q[h].tribe = Player.TRIBE_NAME[h] || "";\`;
if (code.indexOf(target15) !== -1) {
    code = code.replace(target15, replace15);
    console.log('Patched 15: Troops tribeId bounds safeguard');
} else {
    console.warn('Target 15 not found!');
}
`;

patchCode = patchCode.replace('fs.writeFileSync(dstPath, code, \'utf8\');', patch14 + '\n' + patch15 + '\nfs.writeFileSync(dstPath, code, \'utf8\');');
fs.writeFileSync(patchScript, patchCode, 'utf8');
console.log('Updated patch_complete_012030.js with patches 14 and 15');
