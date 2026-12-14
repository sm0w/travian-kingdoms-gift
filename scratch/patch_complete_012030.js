const fs = require('fs');

const srcPath = 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.original.js';
const dstPath = 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.js';

let code = fs.readFileSync(srcPath, 'utf8');

// 1. WindowCtrl definition
const winCtrlCode = `
window.windowCtrl = function(a) {
  a.setWindowClass = function(c) {
    a.windowClass = c;
  };
};
window.windowCtrl.$inject = ["$scope"];
`;
code = winCtrlCode + '\n' + code;
console.log('Added window.windowCtrl');

// 2. sendTroopsTabCtrl missionTypes
const target1 = '  a.missionTypes = {};\n  a.movementTypeSettle = Troops.MOVEMENT_TYPE_SETTLE;';
if (code.indexOf(target1) !== -1) {
    code = code.replace(target1, '  a.missionTypes = [];\n  a.movementTypeSettle = Troops.MOVEMENT_TYPE_SETTLE;');
    console.log('Patched 1a: missionTypes array initialization');
}

const target1b = 'for(b = 0;b < a.missionTypes.length;b++) {';
let count1b = 0;
while (code.indexOf(target1b) !== -1) {
    code = code.replace(target1b, 'for(b = 0; a.missionTypes && b < a.missionTypes.length; b++) {');
    count1b++;
}
console.log(`Patched 1b: replaced ${count1b} occurrences of missionTypes.length loop`);

// 3. userAreaCtrl
const target2 = 'window.userAreaCtrl = function(a, c, b, f, h) {';
if (code.indexOf(target2) !== -1) {
    const replacement2 = `window.userAreaCtrl = function(a, c, b, f, h) {
  function getLivePlayer() {
    return (c && c.m ? c.m() : null) || Travian.Player || (a.$root && a.$root.player);
  }
  Object.defineProperty(a, 'player', {
    get: function() { return getLivePlayer(); },
    enumerable: true,
    configurable: true
  });
  a.playerName = (Travian.Player && Travian.Player.data && Travian.Player.data.name) || '';
  a.isAdmin = function() {
    var p = getLivePlayer();
    return p ? (p.isAdmin && p.isAdmin()) || (p.data && (p.data.isAdmin || p.data.role === 'admin')) : !1;
  };
  a.openAdmin = function() {
    a.openWindow("adminPanel");
  };
  a.openProfile = function(tab) {
    var p = getLivePlayer();
    var pid = (p && p.data && p.data.playerId) || (c && c.getPlayerId ? c.getPlayerId() : null);
    a.openWindow("profile", {"playerId": pid, "profileTab": tab || "playerProfile"});
  };
  f.$on("login", function() {
    var p = getLivePlayer();
    if (p && p.data) a.playerName = p.data.name;
    requestAngularApply();
  });`;
    code = code.replace(target2, replacement2);
    console.log('Patched 2: userAreaCtrl player, openProfile & admin');
}

// 4. SessionService this.l = this.m
const target3 = '    this.m = function() {\n      return e\n    };';
if (code.indexOf(target3) !== -1) {
    code = code.replace(target3, '    this.m = function() {\n      return e\n    };\n    this.l = this.m;');
    console.log('Patched 3: SessionService this.l alias');
}

// 5. Cache.fill BuildingQueue & cache flattening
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
}

const target4b = 'n || !p.Wb || !c || p.Wb <= c ?';
if (code.indexOf(target4b) !== -1) {
    code = code.replace(target4b, 'n || !p.Wb || !c || p.Wb <= c || (m.name && m.name.indexOf("BuildingQueue") !== -1) ?');
    console.log('Patched 4b: Cache.fill BuildingQueue sequence bypass');
}

// 6. notificationCtrl openNotification null guard
const target5 = '    for(var f = null, n = 0;n < a.notifications.data.length;n++) {\n      var k = a.notifications.data[n];\n      k.data.type == e && (!k.deleted || k.deleted < k.data.time) && (f = k)\n    }';
if (code.indexOf(target5) !== -1) {
    const replacement5 = `    if (!e) return;
    for(var f = null, n = 0; a.notifications && a.notifications.data && n < a.notifications.data.length; n++) {
      var k = a.notifications.data[n];
      k && k.data && k.data.type == e && (!k.deleted || k.deleted < k.data.time) && (f = k);
    }`;
    code = code.replace(target5, replacement5);
    console.log('Patched 5: notificationCtrl openNotification guard');
}

// 7. HeroFace resilience
const target6a = "		var charCustomisations = Travian.Config['heroCustomizations']['options'];\n		var colors = Travian.Config['heroCustomizations']['hairColors'];\n		viewModel['gender'] = genders[this.data['gender']];\n		viewModel['hairColor'] = colors[this.data['hairColor']];";
const replace6a = `		var hc = Travian.Config['heroCustomizations'] || {};
		var charCustomisations = hc['options'] || {
			male: { color: [0,1,2,3,4,5,6,7], beard: ["0","1","10","2","3","4","5","6","7","8","9"], ear: ["0","1","10","11","2","3","4","5","6","7","8","9"], eye: ["0","1","10","11","2","3","4","5","6","7","8","9"], eyebrow: ["0","1","10","11","2","3","4","5","6","7","8","9"], hair: ["0","1","10","11","2","3","4","5","6","7","8","9"], mouth: ["0","1","10","11","2","3","4","5","6","7","8","9"], nose: ["0","1","10","11","2","3","4","5","6","7","8","9"] },
			female: { color: [0,1,2,3,4,5,6,7], ear: ["0","1","10","11","2","3","4","5","6","7","8","9"], eye: ["0","1","10","11","2","3","4","5","6","7","8","9"], eyebrow: ["0","1","10","11","2","3","4","5","6","7","8","9"], hair: ["0","1","10","11","2","3","4","5","6","7","8","9"], mouth: ["0","1","10","11","2","3","4","5","6","7","8","9"], nose: ["0","1","10","11","2","3","4","5","6","7","8","9"] }
		};
		var colors = hc['hairColors'] || ['black', 'brown', 'grey', 'red', 'yellow', 'whiteblonde', 'brightbrown', 'blueblack'];
		var rawGender = (this.data && this.data['gender'] !== undefined) ? this.data['gender'] : 0;
		viewModel['gender'] = (rawGender === 1 || rawGender === 'female' || rawGender === '1') ? 'female' : 'male';
		var rawColor = (this.data && this.data['hairColor'] !== undefined) ? this.data['hairColor'] : 0;
		viewModel['hairColor'] = colors[rawColor] || (typeof rawColor === 'string' ? rawColor : 'black');`;
if (code.indexOf(target6a) !== -1) {
    code = code.replace(target6a, replace6a);
    console.log('Patched 6a: HeroFace.updateViewModel resilience');
}

const target6b = "		var rules = Travian.Config['heroCustomizations']['rules'];";
const replace6b = "		var rules = (Travian.Config['heroCustomizations'] && Travian.Config['heroCustomizations']['rules']) || {};";
if (code.indexOf(target6b) !== -1) {
    code = code.replace(target6b, replace6b);
    console.log('Patched 6b: HeroFace.applyCustomizationRules resilience');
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
}

// 8. bb.Be appendChild guard
const target8 = '    b.appendChild(this.canvas);\n    a.appendChild(b)';
const replace8 = '    b.appendChild(this.canvas);\n    a && a.appendChild && a.appendChild(b)';
if (code.indexOf(target8) !== -1) {
    code = code.replace(target8, replace8);
    console.log('Patched 8: bb.Be appendChild guard');
}

// 9. MapDetails npcInfo tribeId guard
const target9 = '			this.data.troops = this.data.npcInfo.troops;\n			this.data.tribeId = this.data.npcInfo.tribeId;';
const replace9 = '			this.data = this.data || {};\n			this.data.troops = this.data.npcInfo.troops;\n			this.data.tribeId = this.data.npcInfo.tribeId;';
if (code.indexOf(target9) !== -1) {
    code = code.replace(target9, replace9);
    console.log('Patched 9: MapDetails npcInfo tribeId guard');
}

// 10. Building animation addClass guard
const target10 = '(a || ca).addClass("frame" + c)';
const replace10 = '(a || ca) && (a || ca).addClass && (a || ca).addClass("frame" + c)';
if (code.indexOf(target10) !== -1) {
    code = code.replace(target10, replace10);
    console.log('Patched 10: Building animation addClass guard');
}

// 11. Building animation pause guard
const target11 = 'return ia.data.buildingTypes[c] && 0 > ia.data.buildingTypes[c][0].pause';
const replace11 = 'return ia && ia.data && ia.data.buildingTypes && ia.data.buildingTypes[c] && ia.data.buildingTypes[c][0] && (0 > ia.data.buildingTypes[c][0].pause)';
if (code.indexOf(target11) !== -1) {
    code = code.replace(target11, replace11);
    console.log('Patched 11: Building animation pause guard');
}

// 12. window error listener stack guard
const target12 = 'window.addEventListener("error", function(a) {\n  logJsErrorToBackend(a.error.stack)\n});';
const replace12 = 'window.addEventListener("error", function(a) {\n  if (a && a.error && a.error.stack) logJsErrorToBackend(a.error.stack)\n});';
if (code.indexOf(target12) !== -1) {
    code = code.replace(target12, replace12);
    console.log('Patched 12: window error listener stack guard');
}


// 13. mapCellDetails k(b) troopData guard
const target13 = '    function k(b) {\n      a.troopData = m;\n      a.troopData.originalTroops = b.data.originalTroops;\n      a.troopData.playerId = b.data.playerId;\n      a.troopData.playerName = b.data.playerName;\n      a.troopData.villageId = b.data.villageId;\n      a.troopData.tribeId = b.data.tribeId;';
const replace13 = `    function k(b) {
      if (!b || !b.data) return;
      a.troopData = a.troopData || m || {};
      a.troopData.originalTroops = b.data.originalTroops || b.data.units || {};
      a.troopData.playerId = b.data.playerId;
      a.troopData.playerName = b.data.playerName;
      a.troopData.villageId = b.data.villageId;
      a.troopData.tribeId = b.data.tribeId;`;
if (code.indexOf(target13) !== -1) {
    code = code.replace(target13, replace13);
    console.log('Patched 13: mapCellDetails k(b) troopData guard');
}


// 14. Settings vacationDays safeguard
const target14 = '    a.vacationDaysDropdown.options = Array.apply(null, {length:Travian.Config.vacation.vacationDays - a.player.data.usedVacationDays + 1}).map(Number.call, Number).slice(1);';
const replace14 = `    var vacDays = (Travian.Config.vacation && Travian.Config.vacation.vacationDays) || 14;
    var usedVac = (a.player && a.player.data && a.player.data.usedVacationDays) || 0;
    a.vacationDaysDropdown.options = Array.apply(null, {length: Math.max(0, vacDays - usedVac + 1)}).map(Number.call, Number).slice(1);`;
if (code.indexOf(target14) !== -1) {
    code = code.replace(target14, replace14);
    console.log('Patched 14: Settings vacationDays safeguard');
} else {
    console.warn('Target 14 not found!');
}


// 15. Troops tribeId bounds safeguard
const target15 = '      var k = g.data, h = k.tribeId, m = k.status, l = k.playerId, p = k.villageId;\n      q[h].tribeId = h;\n      q[h].tribe = Player.TRIBE_NAME[h];';
const replace15 = `      var k = g.data, h = k.tribeId, m = k.status, l = k.playerId, p = k.villageId;
      if (!q[h] || typeof q[h] !== "object") { q[h] = {sum: 0, tribe: "", units: []}; }
      q[h].units = q[h].units || [];
      q[h].tribeId = h;
      q[h].tribe = (typeof Player !== "undefined" && Player.TRIBE_NAME && Player.TRIBE_NAME[h]) || "";`;
if (code.indexOf(target15) !== -1) {
    code = code.replace(target15, replace15);
    console.log('Patched 15: Troops tribeId bounds safeguard');
} else {
    console.warn('Target 15 not found!');
}

const target15b = 'var c = q[h].units[a] || angular.copy(f);';
const replace15b = 'q[h].units = q[h].units || []; var c = q[h].units[a] || angular.copy(f);';
if (code.indexOf(target15b) !== -1) {
    code = code.replace(target15b, replace15b);
    console.log('Patched 15b: Troops units array safeguard');
} else {
    console.warn('Target 15b not found!');
}

const target15c = 'for(var c = null, f = 0;f < a.troopsStationed.length;f++) {';
const replace15c = 'for(var c = null, f = 0; a.troopsStationed && f < a.troopsStationed.length; f++) {';
if (code.indexOf(target15c) !== -1) {
    code = code.replace(target15c, replace15c);
    console.log('Patched 15c: Troops troopsStationed length safeguard');
} else {
    console.warn('Target 15c not found!');
}

// 16. Hero stationed distribution & unitValues safeguard
const target16 = 'b == Travian.Player.data.playerId && (a.troopsStationed[c].units[Troops.TYPE_HERO] && 1 == a.troopsStationed[c].units[Troops.TYPE_HERO].sum && (f = parseInt(r.data.fightStrength + (r.data.bonuses[HeroItem.BONUS_FIGHT_STRENGTH] || 0), 10)), "undefined" !== typeof a.troopsStationed[c].units[Troops.TYPE_HERO].distribution.own && (a.troopsStationed[c].units[Troops.TYPE_HERO].distribution.own.heroLvl = r.data.level, g = !0));\n              if(!g) {\n                for(g = 0;g < a.troopsStationed[c].units[Troops.TYPE_HERO].distribution.support.length;g++) {\n                  a.troopsStationed[c].units[Troops.TYPE_HERO].distribution.support[g].player == b && (a.troopsStationed[c].units[Troops.TYPE_HERO].distribution.support[g].heroLvl = r.data.level)\n                }\n              }';
const replace16 = `var heroUnit = a.troopsStationed[c] && a.troopsStationed[c].units && a.troopsStationed[c].units[Troops.TYPE_HERO];
              if (heroUnit && heroUnit.distribution) {
                b == (Travian.Player && Travian.Player.data && Travian.Player.data.playerId) && (1 == heroUnit.sum && (f = parseInt(r.data.fightStrength + ((r.data.bonuses && r.data.bonuses[HeroItem.BONUS_FIGHT_STRENGTH]) || 0), 10)), typeof heroUnit.distribution.own !== "undefined" && (heroUnit.distribution.own.heroLvl = r.data.level, g = !0));
                if(!g && heroUnit.distribution.support) {
                  for(g = 0; g < heroUnit.distribution.support.length; g++) {
                    heroUnit.distribution.support[g].player == b && (heroUnit.distribution.support[g].heroLvl = r.data.level);
                  }
                }
              }`;
if (code.indexOf(target16) !== -1) {
    code = code.replace(target16, replace16);
    console.log('Patched 16: Hero stationed distribution safeguard');
} else {
    console.warn('Target 16 not found!');
}

const target16b = 'a.troopsStationed[c].unitValues[Troops.TYPE_HERO] = {attack:f, defence:f, defenceCavalry:f}';
const replace16b = 'a.troopsStationed[c].unitValues = a.troopsStationed[c].unitValues || {}; a.troopsStationed[c].unitValues[Troops.TYPE_HERO] = {attack:f, defence:f, defenceCavalry:f}';
if (code.indexOf(target16b) !== -1) {
    code = code.replace(target16b, replace16b);
    console.log('Patched 16b: a.troopsStationed[c].unitValues safeguard');
} else {
    console.warn('Target 16b not found!');
}

const target16c = 'c.troopData.unitValues[Troops.TYPE_HERO] = {heroLvl:e.data.level, attack:a, defence:a, defenceCavalry:a}';
const replace16c = 'c.troopData.unitValues = c.troopData.unitValues || {}; c.troopData.unitValues[Troops.TYPE_HERO] = {heroLvl:e.data.level, attack:a, defence:a, defenceCavalry:a}';
if (code.indexOf(target16c) !== -1) {
    code = code.replace(target16c, replace16c);
    console.log('Patched 16c: c.troopData.unitValues safeguard');
} else {
    console.warn('Target 16c not found!');
}

// 17. hiddenTreasuryCtrl safeguards
const target17a = 'Travian.request("village/getTreasuriesCapacity", {villageId:c.i().data.villageId}, function(b) {\n      a.treasuriesStorageCapacity = b.data\n    })';
const replace17a = `var vid = (c && c.i && c.i().data && c.i().data.villageId) || 0;
    Travian.request("village/getTreasuriesCapacity", {villageId: vid}, function(b) {
      a.treasuriesStorageCapacity = (b && typeof b.data !== "undefined") ? b.data : ((b && typeof b === "number") ? b : 4000);
    })`;
if (code.indexOf(target17a) !== -1) {
    code = code.replace(target17a, replace17a);
    console.log('Patched 17a: getTreasuriesCapacity safeguard');
} else {
    console.warn('Target 17a not found!');
}

const target17b = 'a.transformationFinished = 0;\n      for(var c = a.abortButtonShowTime = 0;c < b.length;c++) {';
const replace17b = `b = Array.isArray(b) ? b : (b && b.response ? b.response : []);
      a.transformationFinished = 0;
      for(var c = a.abortButtonShowTime = 0;c < b.length;c++) {`;
if (code.indexOf(target17b) !== -1) {
    code = code.replace(target17b, replace17b);
    console.log('Patched 17b: getTreasuryTransformations array safeguard');
} else {
    console.warn('Target 17b not found!');
}

fs.writeFileSync(dstPath, code, 'utf8');
console.log(`Saved completely patched file: ${dstPath} (${code.length} chars)`);
