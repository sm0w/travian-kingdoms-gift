const fs = require('fs');
const path = require('path');

const srcPath = 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.original.js';
const dstPath = 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js';

let code = fs.readFileSync(srcPath, 'utf8');

console.log('Source length:', code.length);

// Patch 1: sendTroopsTabCtrl missionTypes
// Replace a.missionTypes = {}; with a.missionTypes = [];
const target1 = '  a.missionTypes = {};\n  a.movementTypeSettle = Troops.MOVEMENT_TYPE_SETTLE;';
if (code.indexOf(target1) !== -1) {
    code = code.replace(target1, '  a.missionTypes = [];\n  a.movementTypeSettle = Troops.MOVEMENT_TYPE_SETTLE;');
    console.log('Patched 1a: missionTypes array initialization');
} else {
    console.warn('Target 1a not found!');
}

const target1b = 'for(b = 0;b < a.missionTypes.length;b++) {';
let count1b = 0;
while (code.indexOf(target1b) !== -1) {
    code = code.replace(target1b, 'for(b = 0; a.missionTypes && b < a.missionTypes.length; b++) {');
    count1b++;
}
console.log(`Patched 1b: replaced ${count1b} occurrences of missionTypes.length loop`);

// Patch 2: userAreaCtrl
const target2 = 'window.userAreaCtrl = function(a, c, b, f, h) {';
if (code.indexOf(target2) !== -1) {
    const replacement2 = `window.userAreaCtrl = function(a, c, b, f, h) {
  a.player = (c && c.m ? c.m() : null) || Travian.Player || (a.$root && a.$root.player);
  a.isAdmin = function() {
    var p = a.player || (c && c.m ? c.m() : null) || Travian.Player;
    return p ? (p.isAdmin && p.isAdmin()) || (p.data && (p.data.isAdmin || p.data.role === 'admin')) : !1;
  };
  a.openAdmin = function() {
    a.openWindow("adminPanel");
  };`;
    code = code.replace(target2, replacement2);
    console.log('Patched 2: userAreaCtrl player & admin');
} else {
    console.warn('Target 2 not found!');
}

// Patch 3: SessionService this.l = this.m
const target3 = '    this.m = function() {\n      return e\n    };';
if (code.indexOf(target3) !== -1) {
    code = code.replace(target3, '    this.m = function() {\n      return e\n    };\n    this.l = this.m;');
    console.log('Patched 3: SessionService this.l alias');
} else {
    console.warn('Target 3 not found!');
}

// Patch 4: Cache.fill BuildingQueue & cache flattening
const target4 = '    if("undefined" !== typeof b.cache) {\n      a.Ub++;\n      for(var h = [], g = [], e = 0;e < b.cache.length;e++) {';
if (code.indexOf(target4) !== -1) {
    const replacement4 = `    if("undefined" !== typeof b.cache) {
      a.Ub++;
      var flatCache = [];
      function flattenCache(arr) {
        if (!arr) return;
        if (Array.isArray(arr)) {
          for (var i = 0; i < arr.length; i++) flattenCache(arr[i]);
        } else if (typeof arr === "object") {
          if (arr.name && typeof arr.name === "string") {
            flatCache.push(arr);
          } else if (arr.cache) {
            flattenCache(arr.cache);
          } else {
            for (var k in arr) {
              if (arr.hasOwnProperty(k) && arr[k] && typeof arr[k] === "object") {
                flattenCache(arr[k]);
              }
            }
          }
        }
      }
      flattenCache(b.cache);
      b.cache = flatCache;
      for(var h = [], g = [], e = 0;e < b.cache.length;e++) {`;
    code = code.replace(target4, replacement4);
    console.log('Patched 4a: Cache.fill cache flattening');
} else {
    console.warn('Target 4a not found!');
}

// And building queue bypass in fill:
// n || !p.Wb || !c || p.Wb <= c ?
const target4b = 'n || !p.Wb || !c || p.Wb <= c ?';
if (code.indexOf(target4b) !== -1) {
    code = code.replace(target4b, 'n || !p.Wb || !c || p.Wb <= c || (m.name && m.name.indexOf("BuildingQueue") !== -1) ?');
    console.log('Patched 4b: Cache.fill BuildingQueue sequence bypass');
} else {
    console.warn('Target 4b not found!');
}

// Patch 5: notificationCtrl openNotification null guard
const target5 = '    for(var f = null, n = 0;n < a.notifications.data.length;n++) {\n      var k = a.notifications.data[n];\n      k.data.type == e && (!k.deleted || k.deleted < k.data.time) && (f = k)\n    }';
if (code.indexOf(target5) !== -1) {
    const replacement5 = `    if (!e) return;
    for(var f = null, n = 0; a.notifications && a.notifications.data && n < a.notifications.data.length; n++) {
      var k = a.notifications.data[n];
      k && k.data && k.data.type == e && (!k.deleted || k.deleted < k.data.time) && (f = k);
    }`;
    code = code.replace(target5, replacement5);
    console.log('Patched 5: notificationCtrl openNotification guard');
} else {
    console.warn('Target 5 not found!');
}


// Patch 6: HeroFace resilience and heroCustomizations fallback
const target6a = "		var charCustomisations = Travian.Config['heroCustomizations']['options'];\n		var colors = Travian.Config['heroCustomizations']['hairColors'];";
const replace6a = `		var hc = Travian.Config['heroCustomizations'] || {};
		var charCustomisations = hc['options'] || {
			male: { color: [0,1,2,3,4,5,6,7], beard: ["0","1","10","2","3","4","5","6","7","8","9"], ear: ["0","1","10","11","2","3","4","5","6","7","8","9"], eye: ["0","1","10","11","2","3","4","5","6","7","8","9"], eyebrow: ["0","1","10","11","2","3","4","5","6","7","8","9"], hair: ["0","1","10","11","2","3","4","5","6","7","8","9"], mouth: ["0","1","10","11","2","3","4","5","6","7","8","9"], nose: ["0","1","10","11","2","3","4","5","6","7","8","9"] },
			female: { color: [0,1,2,3,4,5,6,7], ear: ["0","1","10","11","2","3","4","5","6","7","8","9"], eye: ["0","1","10","11","2","3","4","5","6","7","8","9"], eyebrow: ["0","1","10","11","2","3","4","5","6","7","8","9"], hair: ["0","1","10","11","2","3","4","5","6","7","8","9"], mouth: ["0","1","10","11","2","3","4","5","6","7","8","9"], nose: ["0","1","10","11","2","3","4","5","6","7","8","9"] }
		};
		var colors = hc['hairColors'] || ['black', 'brown', 'grey', 'red', 'yellow', 'whiteblonde', 'brightbrown', 'blueblack'];`;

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

const target6c = "	this.selectRandomFace = function () {\n		var attributes = Travian.Config['heroCustomizations']['options'][genders[this.data['gender']]];\n		var externs = Travian.Config['heroCustomizations']['externs'] || {};\n		var locked = Travian.Config['heroCustomizations']['locked'] || {};";
const replace6c = `	this.selectRandomFace = function () {
		var hc = Travian.Config['heroCustomizations'] || {};
		var opts = hc['options'] || {
			male: { color: [0,1,2,3,4,5,6,7], beard: ["0","1","10","2","3","4","5","6","7","8","9"], ear: ["0","1","10","11","2","3","4","5","6","7","8","9"], eye: ["0","1","10","11","2","3","4","5","6","7","8","9"], eyebrow: ["0","1","10","11","2","3","4","5","6","7","8","9"], hair: ["0","1","10","11","2","3","4","5","6","7","8","9"], mouth: ["0","1","10","11","2","3","4","5","6","7","8","9"], nose: ["0","1","10","11","2","3","4","5","6","7","8","9"] },
			female: { color: [0,1,2,3,4,5,6,7], ear: ["0","1","10","11","2","3","4","5","6","7","8","9"], eye: ["0","1","10","11","2","3","4","5","6","7","8","9"], eyebrow: ["0","1","10","11","2","3","4","5","6","7","8","9"], hair: ["0","1","10","11","2","3","4","5","6","7","8","9"], mouth: ["0","1","10","11","2","3","4","5","6","7","8","9"], nose: ["0","1","10","11","2","3","4","5","6","7","8","9"] }
		};
		var genderKey = genders[this.data['gender']] || 'male';
		var attributes = opts[genderKey] || opts['male'];
		var externs = hc['externs'] || {};
		var locked = hc['locked'] || {};`;

if (code.indexOf(target6c) !== -1) {
    code = code.replace(target6c, replace6c);
    console.log('Patched 6c: HeroFace.selectRandomFace resilience');
} else {
    console.warn('Target 6c not found!');
}

// Write destination file
fs.writeFileSync(dstPath, code, 'utf8');
console.log(`Saved patched file: ${dstPath} (${code.length} chars)`);
