<?php
$langRaw = strtolower(substr((string)($_GET['lang'] ?? 'en'), 0, 5));
$lang = substr($langRaw, 0, 2);
if (!in_array($lang, ['tr', 'en', 'de'], true)) {
    $lang = 'en';
}

$uid = 0;
$prefix = 's1_';
$totPop = 0;
$attp = 0;
$defp = 0;
$fwSent = 0;
$heroLvl = 0;
$silver = 0;
$candyCount = 0;
$claimed = [];
$chSpec = 'none';

try {
    include_once dirname(__FILE__) . '/../../../config.php';
    if (session_status() === PHP_SESSION_NONE) {
        @session_start(['read_and_close' => true]);
    }
    $sessionAlreadyLoaded = true;
    $ignoreLoad = true;
    $lightweightEngine = true;
    include_once dirname(__FILE__) . '/../engine/engine.php';

    $prefix = $engine->server->prefix;
    $uid = (int)($_SESSION[$prefix . 'uid'] ?? 0);
    $rulesCfgCh = class_exists('GameRulesConfig') ? GameRulesConfig::get($prefix) : [];
    $chSpec = $rulesCfgCh['special_world'] ?? (($rulesCfgCh['season'] ?? '') === 'halloween' ? 'halloween' : 'none');

    if ($uid > 0) {
        $totPop = (int)$engine->village->getAllPop($uid);
        $uRow = query("SELECT `attp`, `defp`, `silver` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
        if ($uRow) {
            $attp = (int)$uRow['attp'];
            $defp = (int)$uRow['defp'];
            $silver = (int)$uRow['silver'];
        }
        $fwSent = $engine->account->getPlayerMetaInt($uid, 'fireworks_sent', 0);
        try {
            $heroLvl = (int)query("SELECT `level` FROM `{$prefix}hero` WHERE `owner`=? LIMIT 1", [$uid])->fetchColumn();
        } catch (Throwable $e) {}
        try {
            $candyCount = (int)query("SELECT COALESCE(SUM(`amount`), 0) FROM `{$prefix}hero_item` WHERE `uid`=? AND `item_id`=162", [$uid])->fetchColumn();
        } catch (Throwable $e) {}
        try {
            $cRows = query("SELECT `meta_key`, `created_at` FROM `{$prefix}player_meta` WHERE `uid`=? AND `meta_key` LIKE 'challenge_claim_%'", [$uid])->fetchAll(PDO::FETCH_ASSOC);
            foreach ($cRows as $cr) {
                $claimed[$cr['meta_key']] = (int)$cr['created_at'];
            }
        } catch (Throwable $e) {}
    }
} catch (Throwable $e) {}

$isHalloween = ($chSpec === 'halloween');
$isBirthday = ($chSpec === 'birthday');

$i18n = [
    'tr' => [
        'title_halloween' => 'Cadılar Bayramı Avı — Topluluk Görevleri',
        'sub_halloween' => 'Nüfus, savaş ve kahraman hedeflerini tamamla; anında Gümüş ve Cadılar Bayramı Şekeri topla!',
        'title_birthday' => 'Doğum Günü Cümbüşü — Özel Dünya Mücadeleleri',
        'sub_birthday' => 'Hedefleri tamamlayarak anında Gümüş ve Havai Fişek ödüllerini topla!',
        'title_default' => 'Özel Dünya Mücadeleleri',
        'sub_default' => 'Kademeli hedefleri tamamla, eşiğe ulaştığında ödülünü hemen topla.',
        'c_pop' => 'Nüfus Gücü',
        'c_off' => 'Saldırı Puanı',
        'c_def' => 'Savunma Puanı',
        'c_hero' => 'Kahraman Seviyesi',
        'c_fw' => 'Havai Fişekler',
        'target' => 'Hedef',
        'silver' => 'Gümüş',
        'candy' => 'Şeker',
        'firework' => 'Havai Fişek',
        'ready' => 'Toplanabilir!',
        'claimed' => 'Toplandı',
        'locked' => 'Kilitli',
        'your_pop' => 'Nüfus',
        'your_silver' => 'Gümüş',
        'your_candy' => 'Şeker',
        'tip_halloween' => 'İpucu: Topladığın Şekerlerle Kahraman Görünümünü Düzenle menüsünden özel Cadılar Bayramı maskelerini açabilir, binaları hayalet temasıyla görebilir ve Cadılar Bayramı Boost\'u kullanabilirsin.',
        'tip_birthday' => 'İpucu: Kazandığın Havai Fişekleri köylerine dağıtarak Doğum Günü İlk 10 sıralamasında yükselebilir ve ek başarılar kazanabilirsin.',
        'tip_default' => 'İpucu: Kademeler tamamlandığında aşağıdaki yeşil "Tahsil et" butonu otomatik olarak aktifleşir.',
    ],
    'en' => [
        'title_halloween' => 'Halloween Hunt — Community Challenges',
        'sub_halloween' => 'Complete population, combat, and hero milestones to claim instant Silver and Halloween Candy!',
        'title_birthday' => 'Birthday Bash — Special World Challenges',
        'sub_birthday' => 'Reach challenge milestones to claim instant Silver and Fireworks rewards!',
        'title_default' => 'Special World Challenges',
        'sub_default' => 'Fill the milestone bars and click Collect once a tier is unlocked.',
        'c_pop' => 'Population',
        'c_off' => 'Offense Points',
        'c_def' => 'Defense Points',
        'c_hero' => 'Hero Level',
        'c_fw' => 'Fireworks',
        'target' => 'Goal',
        'silver' => 'Silver',
        'candy' => 'Candy',
        'firework' => 'Fireworks',
        'ready' => 'Ready!',
        'claimed' => 'Collected',
        'locked' => 'Locked',
        'your_pop' => 'Population',
        'your_silver' => 'Silver',
        'your_candy' => 'Candy',
        'tip_halloween' => 'Tip: Spend Candy in Hero Appearance to unlock exclusive Halloween masks, enable Ghost Buildings, and use the Halloween Boost!',
        'tip_birthday' => 'Tip: Distribute collected Fireworks across your villages to climb the Birthday Top 10 rankings!',
        'tip_default' => 'Tip: Once a milestone is reached, the Collect button underneath turns active automatically.',
    ],
    'de' => [
        'title_halloween' => 'Halloween-Jagd — Gemeinschaftsaufgaben',
        'sub_halloween' => 'Erreiche Bevölkerungs-, Kampf- und Heldenziele für sofortiges Silber und Süßigkeiten!',
        'title_birthday' => 'Geburtstagsfest — Spezialwelt-Herausforderungen',
        'sub_birthday' => 'Schließe Meilensteine ab, um sofort Silber und Feuerwerk zu erhalten!',
        'title_default' => 'Spezialwelt-Herausforderungen',
        'sub_default' => 'Fülle die Fortschrittsbalken und sammle freigeschaltete Belohnungen ein.',
        'c_pop' => 'Bevölkerung',
        'c_off' => 'Angriffspunkte',
        'c_def' => 'Verteidigungspunkte',
        'c_hero' => 'Heldenstufe',
        'c_fw' => 'Feuerwerk',
        'target' => 'Ziel',
        'silver' => 'Silber',
        'candy' => 'Süßes',
        'firework' => 'Feuerwerk',
        'ready' => 'Bereit!',
        'claimed' => 'Gesammelt',
        'locked' => 'Gesperrt',
        'your_pop' => 'Bevölkerung',
        'your_silver' => 'Silber',
        'your_candy' => 'Süßigkeiten',
        'tip_halloween' => 'Tipp: Nutze Süßigkeiten im Helden-Menü für exklusive Halloween-Masken und genieße Geistergebäude & Halloween-Boost!',
        'tip_birthday' => 'Tipp: Verteile dein Feuerwerk auf deine Dörfer, um in die Geburtstags-Top-10 aufzusteigen!',
        'tip_default' => 'Tipp: Sobald ein Ziel erreicht ist, wird der Einsammeln-Button darunter automatisch aktiv.',
    ],
];
$t = $i18n[$lang] ?? $i18n['en'];

$mkLevels = function($id, $name, $defs) use ($claimed) {
    $out = [];
    foreach ($defs as $d) {
        $k1 = 'challenge_claim_' . $name . '_' . $d['level'];
        $k2 = 'challenge_claim_' . $id . '_' . $d['level'];
        $d['collected'] = !empty($claimed[$k1]) || !empty($claimed[$k2]);
        $out[] = $d;
    }
    return $out;
};

$rows = [
    [
        'id' => 1,
        'name' => 'population',
        'title' => $t['c_pop'],
        'icon' => '🏰',
        'current' => $totPop,
        'levels' => $mkLevels(1, 'population', [
            ['level' => 1, 'value' => 100, 'pos' => 25],
            ['level' => 2, 'value' => 500, 'pos' => 60],
            ['level' => 3, 'value' => 1500, 'pos' => 100],
        ]),
    ],
    [
        'id' => 2,
        'name' => 'offPoints',
        'title' => $t['c_off'],
        'icon' => '⚔️',
        'current' => $attp,
        'levels' => $mkLevels(2, 'offPoints', [
            ['level' => 1, 'value' => 100, 'pos' => 30],
            ['level' => 2, 'value' => 1000, 'pos' => 100],
        ]),
    ],
    [
        'id' => 3,
        'name' => 'defPoints',
        'title' => $t['c_def'],
        'icon' => '🛡️',
        'current' => $defp,
        'levels' => $mkLevels(3, 'defPoints', [
            ['level' => 1, 'value' => 100, 'pos' => 30],
            ['level' => 2, 'value' => 1000, 'pos' => 100],
        ]),
    ],
];

if ($isBirthday) {
    $rows[] = [
        'id' => 4,
        'name' => 'fireworks',
        'title' => $t['c_fw'],
        'icon' => '🎆',
        'current' => $fwSent,
        'levels' => $mkLevels(4, 'fireworks', [
            ['level' => 1, 'value' => 5, 'pos' => 33],
            ['level' => 2, 'value' => 25, 'pos' => 66],
            ['level' => 3, 'value' => 100, 'pos' => 100],
        ]),
    ];
} else {
    $rows[] = [
        'id' => 4,
        'name' => 'heroLevels',
        'title' => $t['c_hero'],
        'icon' => '🎃',
        'current' => $heroLvl,
        'levels' => $mkLevels(4, 'heroLevels', [
            ['level' => 1, 'value' => 3, 'pos' => 25],
            ['level' => 2, 'value' => 10, 'pos' => 60],
            ['level' => 3, 'value' => 25, 'pos' => 100],
        ]),
    ];
}

// Compute piecewise progress bar percentage aligned to displayPosition markers
$calcFillPct = function($val, $levels) {
    $prevVal = 0;
    $prevPos = 0;
    foreach ($levels as $lv) {
        $v = (float)$lv['value'];
        $p = (float)$lv['pos'];
        if ($val <= $v) {
            if ($v <= $prevVal) return $p;
            $ratio = max(0.0, ($val - $prevVal) / ($v - $prevVal));
            return round($prevPos + $ratio * ($p - $prevPos), 2);
        }
        $prevVal = $v;
        $prevPos = $p;
    }
    return 100.0;
};

$themeClass = $isHalloween ? 'theme-halloween' : ($isBirthday ? 'theme-birthday' : 'theme-default');
$headerTitle = $isHalloween ? $t['title_halloween'] : ($isBirthday ? $t['title_birthday'] : $t['title_default']);
$headerSub = $isHalloween ? $t['sub_halloween'] : ($isBirthday ? $t['sub_birthday'] : $t['sub_default']);
$footerTip = $isHalloween ? $t['tip_halloween'] : ($isBirthday ? $t['tip_birthday'] : $t['tip_default']);

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($lang) ?>">
<head>
<meta charset="UTF-8">
<style>
  * { box-sizing: border-box; }
  html, body {
    margin: 0;
    padding: 0;
    width: 950px;
    background: transparent;
    font-family: Arial, Helvetica, sans-serif;
    color: #f4efe6;
    overflow: hidden;
  }

  /* Exact 103px header matching .challengeRewards { margin-top: 103px } */
  .topBanner {
    height: 103px;
    padding: 14px 22px 10px 22px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: linear-gradient(180deg, rgba(22, 18, 28, 0.88) 0%, rgba(30, 24, 34, 0.78) 100%);
    border-bottom: 1px solid rgba(255, 166, 61, 0.28);
  }
  .theme-birthday .topBanner {
    background: linear-gradient(180deg, rgba(32, 42, 60, 0.88) 0%, rgba(28, 36, 52, 0.78) 100%);
    border-bottom-color: rgba(255, 215, 110, 0.35);
  }
  .bannerLeft h1 {
    margin: 0 0 5px 0;
    font-size: 19px;
    font-weight: 700;
    color: #ffad42;
    text-shadow: 0 1px 4px rgba(0,0,0,0.7);
  }
  .theme-birthday .bannerLeft h1 { color: #ffd45e; }
  .bannerLeft p {
    margin: 0;
    font-size: 12.5px;
    color: #dfd8cc;
    max-width: 630px;
    line-height: 1.35;
  }
  .bannerStats {
    display: flex;
    gap: 10px;
  }
  .statPill {
    background: rgba(15, 12, 20, 0.65);
    border: 1px solid rgba(255, 173, 66, 0.35);
    border-radius: 6px;
    padding: 7px 12px;
    text-align: center;
    min-width: 82px;
  }
  .statPill .statVal {
    display: block;
    font-size: 15px;
    font-weight: 700;
    color: #fff;
  }
  .statPill .statLbl {
    display: block;
    font-size: 11px;
    color: #cfc6b8;
    margin-top: 2px;
  }

  /* Exact 197px height per challenge matching .challengeRewardContainer.multiStepChallenge */
  .challengeRow {
    position: relative;
    width: 950px;
    height: 197px;
    background: rgba(20, 17, 24, 0.74);
    border-bottom: 1px solid rgba(255, 255, 255, 0.10);
  }
  .challengeRow:nth-child(odd) {
    background: rgba(28, 23, 34, 0.78);
  }
  .theme-birthday .challengeRow {
    background: rgba(24, 31, 46, 0.74);
  }
  .theme-birthday .challengeRow:nth-child(odd) {
    background: rgba(31, 40, 58, 0.78);
  }

  /* Left icon + tooltip circle aligned with .tooltipArea { top: 35px; left: 67px; width: 30px; height: 30px; } */
  .rowLeft {
    position: absolute;
    top: 0;
    left: 0;
    width: 150px;
    height: 197px;
    padding: 16px 10px 12px 14px;
    text-align: center;
    border-right: 1px solid rgba(255, 255, 255, 0.08);
  }
  .iconBadge {
    width: 60px;
    height: 60px;
    margin: 10px auto 8px auto;
    border-radius: 50%;
    background: radial-gradient(circle at 30% 30%, rgba(255, 145, 36, 0.35), rgba(45, 24, 52, 0.9));
    border: 2px solid #d4822a;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 28px;
    box-shadow: 0 3px 10px rgba(0, 0, 0, 0.5);
  }
  .theme-birthday .iconBadge {
    background: radial-gradient(circle at 30% 30%, rgba(255, 214, 92, 0.35), rgba(28, 44, 72, 0.9));
    border-color: #d9a738;
  }
  .helpDot {
    position: absolute;
    top: 35px;
    left: 67px;
    width: 30px;
    height: 30px;
    border-radius: 50%;
    background: rgba(20, 20, 24, 0.85);
    border: 1px solid rgba(255, 205, 115, 0.75);
    color: #ffd37d;
    font-size: 13px;
    font-weight: 700;
    line-height: 28px;
    text-align: center;
    box-shadow: 0 1px 4px rgba(0,0,0,0.6);
  }
  .rowTitle {
    font-size: 13px;
    font-weight: 700;
    color: #fff;
    margin-bottom: 5px;
    line-height: 1.25;
  }
  .rowProgress {
    display: inline-block;
    padding: 3px 8px;
    border-radius: 10px;
    background: rgba(0, 0, 0, 0.45);
    border: 1px solid rgba(255, 255, 255, 0.14);
    font-size: 11.5px;
    font-weight: 700;
    color: #b7eb5c;
  }

  /* Track starts at left:160px, width:685px matching game.js Math.floor(160 + 685 * c) */
  .trackArea {
    position: absolute;
    top: 0;
    left: 160px;
    width: 685px;
    height: 197px;
  }
  .progressRail {
    position: absolute;
    top: 34px;
    left: 0;
    width: 685px;
    height: 16px;
    background: rgba(8, 8, 12, 0.82);
    border: 1px solid rgba(255, 255, 255, 0.22);
    border-radius: 8px;
    overflow: hidden;
    box-shadow: inset 0 2px 4px rgba(0,0,0,0.8);
  }
  .progressFill {
    height: 100%;
    border-radius: 7px;
    background: linear-gradient(90deg, #e06a1b 0%, #ffa82e 55%, #b5d92e 100%);
    box-shadow: 0 0 10px rgba(255, 166, 46, 0.65);
    transition: width 0.3s ease;
  }
  .theme-birthday .progressFill {
    background: linear-gradient(90deg, #3c8ce7 0%, #00e5ff 55%, #b5d92e 100%);
  }

  /* Milestone cards positioned at exact button X centers */
  .milestoneCard {
    position: absolute;
    top: 22px;
    width: 156px;
    transform: translateX(-50%);
    text-align: center;
  }
  .milestoneNode {
    width: 24px;
    height: 24px;
    margin: 0 auto 7px auto;
    border-radius: 50%;
    background: #2b2630;
    border: 2px solid #7d7368;
    color: #cfc6b8;
    font-size: 11px;
    font-weight: 700;
    line-height: 20px;
    position: relative;
    z-index: 2;
  }
  .milestoneCard.unlocked .milestoneNode {
    background: #779f00;
    border-color: #d6f56b;
    color: #fff;
    box-shadow: 0 0 8px rgba(165, 196, 0, 0.8);
  }
  .milestoneCard.done .milestoneNode {
    background: #476810;
    border-color: #a5c400;
    color: #d6f56b;
  }

  .milestoneBox {
    background: rgba(15, 13, 20, 0.82);
    border: 1px solid rgba(255, 255, 255, 0.16);
    border-radius: 6px;
    padding: 7px 6px 8px 6px;
    min-height: 92px;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
  }
  .milestoneCard.unlocked .milestoneBox {
    border-color: rgba(165, 196, 0, 0.72);
    background: rgba(34, 42, 16, 0.86);
    box-shadow: 0 0 12px rgba(165, 196, 0, 0.25);
  }
  .milestoneCard.done .milestoneBox {
    border-color: rgba(165, 196, 0, 0.38);
    background: rgba(20, 26, 15, 0.78);
  }
  .mTarget {
    font-size: 12px;
    font-weight: 700;
    color: #f4efe6;
  }
  .mReward {
    font-size: 11px;
    line-height: 1.35;
    color: #ffd37a;
    margin: 4px 0;
  }
  .mReward span {
    display: block;
  }
  .mStatus {
    font-size: 10.5px;
    font-weight: 700;
    padding: 2px 6px;
    border-radius: 4px;
    display: inline-block;
    margin: 0 auto;
  }
  .milestoneCard.locked .mStatus {
    background: rgba(255, 255, 255, 0.08);
    color: #aca396;
  }
  .milestoneCard.unlocked .mStatus {
    background: rgba(165, 196, 0, 0.25);
    color: #c8f23d;
  }
  .milestoneCard.done .mStatus {
    background: rgba(165, 196, 0, 0.15);
    color: #a5c400;
  }

  /* Bottom strip filling remaining iframe space nicely */
  .bottomTip {
    height: 129px;
    padding: 16px 24px;
    background: rgba(16, 14, 21, 0.82);
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
  }
  .tipBox {
    flex: 1;
    background: rgba(255, 255, 255, 0.05);
    border: 1px solid rgba(255, 173, 66, 0.22);
    border-radius: 6px;
    padding: 12px 16px;
    font-size: 12.5px;
    line-height: 1.45;
    color: #e6dfd4;
  }
</style>
</head>
<body class="<?= htmlspecialchars($themeClass) ?>">
  <div class="topBanner">
    <div class="bannerLeft">
      <h1><?= htmlspecialchars($headerTitle) ?></h1>
      <p><?= htmlspecialchars($headerSub) ?></p>
    </div>
    <div class="bannerStats">
      <div class="statPill">
        <span class="statVal"><?= number_format($totPop) ?></span>
        <span class="statLbl"><?= htmlspecialchars($t['your_pop']) ?></span>
      </div>
      <div class="statPill">
        <span class="statVal"><?= number_format($silver) ?></span>
        <span class="statLbl"><?= htmlspecialchars($t['your_silver']) ?></span>
      </div>
      <?php if ($isHalloween): ?>
      <div class="statPill">
        <span class="statVal"><?= number_format($candyCount) ?></span>
        <span class="statLbl"><?= htmlspecialchars($t['your_candy']) ?></span>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <?php foreach ($rows as $row):
      $maxVal = (int)$row['levels'][count($row['levels']) - 1]['value'];
      $fillPct = $calcFillPct((float)$row['current'], $row['levels']);
  ?>
  <div class="challengeRow">
    <div class="rowLeft">
      <div class="iconBadge"><?= $row['icon'] ?></div>
      <div class="helpDot">?</div>
      <div class="rowTitle"><?= htmlspecialchars($row['title']) ?></div>
      <div class="rowProgress"><?= number_format((int)$row['current']) ?> / <?= number_format($maxVal) ?></div>
    </div>

    <div class="trackArea">
      <div class="progressRail">
        <div class="progressFill" style="width: <?= $fillPct ?>%;"></div>
      </div>

      <?php foreach ($row['levels'] as $lv):
          $lvlNum = (int)$lv['level'];
          $val = (int)$lv['value'];
          $pos = (float)$lv['pos'];
          $isCollected = !empty($lv['collected']);
          $isUnlocked = ((int)$row['current'] >= $val);
          $stateCls = $isCollected ? 'done' : ($isUnlocked ? 'unlocked' : 'locked');
          $stateTxt = $isCollected ? ('✓ ' . $t['claimed']) : ($isUnlocked ? $t['ready'] : ('🔒 ' . $t['locked']));
          $silverAmt = 150 * $lvlNum;
          $bonusHtml = '';
          if ($isHalloween) {
              $bonusHtml = '<span>+ ' . (50 * $lvlNum) . ' ' . htmlspecialchars($t['candy']) . '</span>';
          } elseif ($isBirthday) {
              $bonusHtml = '<span>+ ' . $lvlNum . ' ' . htmlspecialchars($t['firework']) . '</span>';
          }
      ?>
      <div class="milestoneCard <?= $stateCls ?>" style="left: <?= $pos ?>%;">
        <div class="milestoneNode"><?= $isCollected ? '✓' : $lvlNum ?></div>
        <div class="milestoneBox">
          <div class="mTarget"><?= htmlspecialchars($t['target']) ?>: <?= number_format($val) ?></div>
          <div class="mReward">
            <span>+<?= number_format($silverAmt) ?> <?= htmlspecialchars($t['silver']) ?></span>
            <?= $bonusHtml ?>
          </div>
          <div class="mStatus"><?= htmlspecialchars($stateTxt) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>

  <div class="bottomTip">
    <div class="tipBox"><?= htmlspecialchars($footerTip) ?></div>
  </div>
</body>
</html>
