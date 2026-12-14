const fs = require('fs');

const patchScript = 'C:\\laragon\\www\\travian5\\scratch\\patch_complete_012030.js';
let patchCode = fs.readFileSync(patchScript, 'utf8');

// Update userAreaCtrl in patch_complete_012030.js
const oldUserArea = `window.userAreaCtrl = function(a, c, b, f, h) {
  function updatePlayerInfo() {
    a.player = (c && c.m ? c.m() : null) || Travian.Player || (a.$root && a.$root.player);
    if (a.player && a.player.data && a.player.data.name) {
      a.playerName = a.player.data.name;
    }
  }
  updatePlayerInfo();
  a.isAdmin = function() {
    var p = a.player || (c && c.m ? c.m() : null) || Travian.Player;
    return p ? (p.isAdmin && p.isAdmin()) || (p.data && (p.data.isAdmin || p.data.role === 'admin')) : !1;
  };
  a.openAdmin = function() {
    a.openWindow("adminPanel");
  };
  a.openProfile = function(tab) {
    var pid = (a.player && a.player.data && a.player.data.playerId) || (c && c.getPlayerId ? c.getPlayerId() : null) || (Travian.Player && Travian.Player.data && Travian.Player.data.playerId);
    a.openWindow("profile", {"playerId": pid, "profileTab": tab || "playerProfile"});
  };
  f.$on("login", function() {
    updatePlayerInfo();
    requestAngularApply();
  });`;

const newUserArea = `window.userAreaCtrl = function(a, c, b, f, h) {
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

patchCode = patchCode.replace(oldUserArea, newUserArea);

// Add patch 13 for k(b) in mapCellDetails
const patch13 = `
// 13. mapCellDetails k(b) troopData guard
const target13 = '    function k(b) {\\n      a.troopData = m;\\n      a.troopData.originalTroops = b.data.originalTroops;\\n      a.troopData.playerId = b.data.playerId;\\n      a.troopData.playerName = b.data.playerName;\\n      a.troopData.villageId = b.data.villageId;\\n      a.troopData.tribeId = b.data.tribeId;';
const replace13 = \`    function k(b) {
      if (!b || !b.data) return;
      a.troopData = a.troopData || m || {};
      a.troopData.originalTroops = b.data.originalTroops || b.data.units || {};
      a.troopData.playerId = b.data.playerId;
      a.troopData.playerName = b.data.playerName;
      a.troopData.villageId = b.data.villageId;
      a.troopData.tribeId = b.data.tribeId;\`;
if (code.indexOf(target13) !== -1) {
    code = code.replace(target13, replace13);
    console.log('Patched 13: mapCellDetails k(b) troopData guard');
}
`;

patchCode = patchCode.replace('fs.writeFileSync(dstPath, code, \'utf8\');', patch13 + '\nfs.writeFileSync(dstPath, code, \'utf8\');');
fs.writeFileSync(patchScript, patchCode, 'utf8');
console.log('Updated patch_complete_012030.js');
