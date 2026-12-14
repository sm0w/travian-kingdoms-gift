const fs = require('fs');

const src = 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\templates.html';
const dst = 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\templates.php';

let content = fs.readFileSync(src, 'utf8');

// Find userArea template
const userAreaTarget = '<script type="text/ng-template" id="tpl/mainlayout/userArea.html"><div id="userArea" ng-controller="userAreaCtrl" ng-if="loggedIn">';
const userAreaEnd = '</script>';

const userAreaReplacement = `<script type="text/ng-template" id="tpl/mainlayout/userArea.html"><div id="userArea" ng-controller="userAreaCtrl" ng-if="loggedIn">
	<a id="adminButton"
	   class="headerButton"
	   clickable="openAdmin()"
	   ng-if="isAdmin() || (player && (player.isAdmin() || player.data.isAdmin || player.data.role == 'admin'))"
	   tooltip
	   tooltip-class="userAreaTooltip"
	   tooltip-title="Admin Paneli">
		<i class="userArea_settings_small_flat_white" style="filter: brightness(1.2) drop-shadow(0 0 2px #ffd700);"></i>
		<div class="arrow"></div>
	</a>

	<a id="logoutButton"
	   class="headerButton"
	   clickable="doLogout()"
	   tooltip
	   tooltip-class="userAreaTooltip"
	   tooltip-translate="Button.GoToLobby">
		<i class="userArea_logout_small_flat_white"></i>
		<div class="arrow"></div>
	</a>

	 <a id="sitterButton"
		ng-if="isSitter"
		class="headerButton"
		tooltip
		tooltip-class="userAreaTooltip"
		tooltip-url="tpl/user/sitterRightsTooltip.html">
		 <i class="userArea_sitter_small_flat_white"></i>
		 <div class="arrow"></div>
	 </a>

	<a id="userNameButton"
	   class="headerButton"
	   clickable="openProfile('playerProfile')"
	   tooltip
	   tooltip-class="userAreaTooltip"
	   tooltip-translate="Button.OwnProfile">
		<span class="text" ng-bind="player.data.name || playerName || Travian.Player.data.name">{{player.data.name || playerName || Travian.Player.data.name}}</span>
		<i class="userArea_player_small_white"></i>
		<div class="arrow"></div>
	</a>

	<a id="settingsButton"
	   class="headerButton"
	   clickable="openProfile('settings')"
	   tooltip
	   tooltip-class="userAreaTooltip"
	   tooltip-translate="Button.Settings">
		<i class="userArea_settings_small_flat_white"></i>
		<div class="arrow"></div>
	</a>

	<a id="helpButton"
	   class="headerButton"
	   clickable="openWindow('help')"
	   tooltip tooltip-translate="Button.HelpCenter">
		<i class="symbol_questionMark_small_flat_white"></i>
		<div class="arrow"></div>
	</a>

	<a id="soundButton"
	   class="headerButton"
	   tooltip
	   tooltip-class="userAreaTooltip"
	   tooltip-translate-switch="{
			'Settings.Audio.MainTabEnable': {{!!muted}},
			'Settings.Audio.MainTabDisable': {{!muted}}
		}">
		<div class="headerButtonWrapper"
			 on-pointer-over="soundHover = true;" on-pointer-out="soundHover = false; soundClick = false;"
			 clickable="muteSound(); soundClick = true;">
			 <i ng-class="{
					userArea_soundOff_small_flat_white: (muted && (!soundHover || soundClick)) || (!muted && soundHover && !soundClick),
					userArea_soundOn_small_flat_white: (!muted && (!soundHover || soundClick)) || (muted && soundHover && !soundClick)
				}"></i>
			<div class="arrow"></div>
		</div>
	</a>

	<a id="notepadButton"
	   class="headerButton"
	   clickable="toggleNotepads()"
	   tooltip tooltip-translate="Notepad.Toggle">
		<i class="userArea_notepad_small_flat_white"></i>
		<div class="arrow"></div>
	</a>

	<a id="discordButton"
	   class="headerButton"
	   clickable="openDiscord();"
	   tooltip
	   tooltip-class="userAreaTooltip"
	   tooltip-translate="Button.Discord">
		<span class="text" translate>HelpMenu.Discord</span>
		<i class="userArea_discord_small_flat_white"></i>
		<div class="arrow"></div>
	</a>

	<a id="helpCenterButton"
	   ng-if="!isSitter && !isDual"
	   class="headerButton"
	   clickable="openHelpCenter();">
		<span class="text" translate>HelpMenu.HelpCenter</span>
		<i class="userArea_helpCenter_small_flat_white"></i>
		<div class="arrow"></div>
	</a>
</div>`;

const idx = content.indexOf(userAreaTarget);
if (idx !== -1) {
    const endIdx = content.indexOf('</script>', idx);
    content = content.substring(0, idx) + userAreaReplacement + content.substring(endIdx);
    console.log('Replaced userArea template in 0.120.30 templates.php');
} else {
    console.warn('Could not find userAreaTarget!');
}

fs.writeFileSync(dst, content, 'utf8');
console.log(`Saved ${dst} (${content.length} chars)`);
