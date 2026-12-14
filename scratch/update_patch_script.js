const fs = require('fs');

const patchScript = 'C:\\laragon\\www\\travian5\\scratch\\patch_012030_game.js';
let patchCode = fs.readFileSync(patchScript, 'utf8');

// Add HeroFace patch before fs.writeFileSync
const heroFacePatch = `
// Patch 6: HeroFace resilience and heroCustomizations fallback
const target6a = "		var charCustomisations = Travian.Config['heroCustomizations']['options'];\\n		var colors = Travian.Config['heroCustomizations']['hairColors'];";
const replace6a = \`		var hc = Travian.Config['heroCustomizations'] || {};
		var charCustomisations = hc['options'] || {
			male: { color: [0,1,2,3,4,5,6,7], beard: ["0","1","10","2","3","4","5","6","7","8","9"], ear: ["0","1","10","11","2","3","4","5","6","7","8","9"], eye: ["0","1","10","11","2","3","4","5","6","7","8","9"], eyebrow: ["0","1","10","11","2","3","4","5","6","7","8","9"], hair: ["0","1","10","11","2","3","4","5","6","7","8","9"], mouth: ["0","1","10","11","2","3","4","5","6","7","8","9"], nose: ["0","1","10","11","2","3","4","5","6","7","8","9"] },
			female: { color: [0,1,2,3,4,5,6,7], ear: ["0","1","10","11","2","3","4","5","6","7","8","9"], eye: ["0","1","10","11","2","3","4","5","6","7","8","9"], eyebrow: ["0","1","10","11","2","3","4","5","6","7","8","9"], hair: ["0","1","10","11","2","3","4","5","6","7","8","9"], mouth: ["0","1","10","11","2","3","4","5","6","7","8","9"], nose: ["0","1","10","11","2","3","4","5","6","7","8","9"] }
		};
		var colors = hc['hairColors'] || ['black', 'brown', 'grey', 'red', 'yellow', 'whiteblonde', 'brightbrown', 'blueblack'];\`;

if (code.indexOf(target6a) !== -1) {
    code = code.replace(target6a, replace6a);
    console.log('Patched 6a: HeroFace.updateViewModel resilience');
} else {
    console.warn('Target 6a not found!');
}

const target6b = "		var rules = Travian.Config['heroCustomizations']['rules'];";
const replace6b = "		var rules = (Travian.Config['heroCustomizations'] && Travian.Config['heroCustomizations']['rules']) || {};";
if (code.indexOf(target6b) !== -1) {
    code = code.replace(target6b, replace6b);
    console.log('Patched 6b: HeroFace.applyCustomizationRules resilience');
} else {
    console.warn('Target 6b not found!');
}

const target6c = "	this.selectRandomFace = function () {\\n		var attributes = Travian.Config['heroCustomizations']['options'][genders[this.data['gender']]];\\n		var externs = Travian.Config['heroCustomizations']['externs'] || {};\\n		var locked = Travian.Config['heroCustomizations']['locked'] || {};";
const replace6c = \`	this.selectRandomFace = function () {
		var hc = Travian.Config['heroCustomizations'] || {};
		var opts = hc['options'] || {
			male: { color: [0,1,2,3,4,5,6,7], beard: ["0","1","10","2","3","4","5","6","7","8","9"], ear: ["0","1","10","11","2","3","4","5","6","7","8","9"], eye: ["0","1","10","11","2","3","4","5","6","7","8","9"], eyebrow: ["0","1","10","11","2","3","4","5","6","7","8","9"], hair: ["0","1","10","11","2","3","4","5","6","7","8","9"], mouth: ["0","1","10","11","2","3","4","5","6","7","8","9"], nose: ["0","1","10","11","2","3","4","5","6","7","8","9"] },
			female: { color: [0,1,2,3,4,5,6,7], ear: ["0","1","10","11","2","3","4","5","6","7","8","9"], eye: ["0","1","10","11","2","3","4","5","6","7","8","9"], eyebrow: ["0","1","10","11","2","3","4","5","6","7","8","9"], hair: ["0","1","10","11","2","3","4","5","6","7","8","9"], mouth: ["0","1","10","11","2","3","4","5","6","7","8","9"], nose: ["0","1","10","11","2","3","4","5","6","7","8","9"] }
		};
		var genderKey = genders[this.data['gender']] || 'male';
		var attributes = opts[genderKey] || opts['male'];
		var externs = hc['externs'] || {};
		var locked = hc['locked'] || {};\`;

if (code.indexOf(target6c) !== -1) {
    code = code.replace(target6c, replace6c);
    console.log('Patched 6c: HeroFace.selectRandomFace resilience');
} else {
    console.warn('Target 6c not found!');
}
`;

patchCode = patchCode.replace('// Write destination file', heroFacePatch + '\n// Write destination file');
fs.writeFileSync(patchScript, patchCode, 'utf8');
console.log('Updated patch_012030_game.js');
