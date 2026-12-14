const fs = require('fs');
const code = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/js/game.original.js', 'utf8');

const target = 'b == Travian.Player.data.playerId && (a.troopsStationed[c].units[Troops.TYPE_HERO] && 1 == a.troopsStationed[c].units[Troops.TYPE_HERO].sum && (f = parseInt(r.data.fightStrength + (r.data.bonuses[HeroItem.BONUS_FIGHT_STRENGTH] || 0), 10)), "undefined" !== typeof a.troopsStationed[c].units[Troops.TYPE_HERO].distribution.own && (a.troopsStationed[c].units[Troops.TYPE_HERO].distribution.own.heroLvl = r.data.level, g = !0));\n              if(!g) {\n                for(g = 0;g < a.troopsStationed[c].units[Troops.TYPE_HERO].distribution.support.length;g++) {\n                  a.troopsStationed[c].units[Troops.TYPE_HERO].distribution.support[g].player == b && (a.troopsStationed[c].units[Troops.TYPE_HERO].distribution.support[g].heroLvl = r.data.level)\n                }\n              }';

console.log('Target found index:', code.indexOf(target));
