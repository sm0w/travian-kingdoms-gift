<?php
header('X-Frame-Options: SAMEORIGIN');
@session_start();
include_once __DIR__ . '/engine/engine.php';
include_once __DIR__ . '/../../shop_config_helper.php';
global $engine;

$prefix = $engine->server->prefix ?? 's1_';
$uid = isset($_SESSION[$prefix . 'uid']) ? (int)$_SESSION[$prefix . 'uid'] : 0;
$stoken = trim((string)($_REQUEST['stoken'] ?? ''));
if ($uid <= 0 && $stoken !== '') {
    $parts = explode('.', $stoken);
    if (count($parts) === 3) {
        $candUid = (int)$parts[0];
        $candExp = (int)$parts[1];
        $candSig = (string)$parts[2];
        if ($candUid > 0 && $candExp >= time()) {
            $expectedSig = hash_hmac('sha256', $prefix . '|' . $candUid . '|' . $candExp, 'tk_shop_hmac_2026');
            if (hash_equals($expectedSig, $candSig)) {
                $uid = $candUid;
                $_SESSION[$prefix . 'uid'] = $uid;
            }
        }
    }
}
if ($uid <= 0) {
    http_response_code(401);
    echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>Oturum Gerekli</title></head>'
        . '<body style="background:#1a1612;color:#f5eedb;font-family:sans-serif;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;">'
        . '<div style="background:#2a2219;border:1px solid #5c472d;padding:24px 32px;border-radius:10px;text-align:center;">'
        . '<h3 style="color:#f2bc3f;margin:0 0 10px;">Oturum Bulunamadı</h3>'
        . '<p style="margin:0;font-size:14px;">Mağazaya erişmek için lütfen oyun içerisinden giriş yapın.</p>'
        . '</div></body></html>';
    exit();
}
if (empty($_SESSION['shop_csrf'])) {
    $_SESSION['shop_csrf'] = bin2hex(random_bytes(16));
}
$shopCsrf = $_SESSION['shop_csrf'];

$user = query("SELECT * FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
$shopCfg = loadShopConfig();
$playerLang = getShopPlayerLang($prefix, $uid, $_REQUEST['lang'] ?? '');
$ui = getShopUiStrings($playerLang);
$gameLangs = getShopGameLanguages();

$selectedKey = $_REQUEST['productKey'] ?? '';
$selectedMethod = $_REQUEST['method'] ?? 'creditcard';
$isEmbed = !empty($_REQUEST['embed']);
$isSingle = !empty($_REQUEST['single']);

$msg = "";
$completedPayload = null;
$isSandboxAllowed = !isset($shopCfg['testMode']) || !empty($shopCfg['testMode']);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    $postedCsrf = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($shopCsrf, $postedCsrf)) {
        $msg = ($playerLang === 'tr') ? 'Güvenlik doğrulaması başarısız oldu, lütfen sayfayı yenileyin.' : 'Security validation failed, please reload.';
        $act = '';
    } elseif (!$isSandboxAllowed) {
        $msg = ($playerLang === 'tr') ? 'Canlı ödeme sağlayıcısı doğrulanmadı.' : 'Payment provider callback required.';
        $act = '';
    } else {
        $act = $_POST['action'] ?? '';
    }
    if ($act === 'buy_gold_pkg') {
        $pkey = $_POST['productKey'] ?? '';
        $foundPkg = null;
        foreach ($shopCfg['creditPackages'] as $cp) {
            if (($cp['productKey'] ?? '') === $pkey && !empty($cp['active'])) {
                $foundPkg = $cp;
                break;
            }
        }
        if ($foundPkg) {
            $goldAmount = (int)$foundPkg['gold'];
            $newGold = (int)$user['gold'] + $goldAmount;
            query("UPDATE `{$prefix}user` SET `gold`=? WHERE `uid`=?", [(string)$newGold, $uid]);
            $user['gold'] = (string)$newGold;
            recordShopPurchase($prefix, $uid, 'gold', $pkey, $foundPkg['price'], $foundPkg['priceCurrency'] ?? 'TRY');

            $pMsg = [
                "cache" => [[
                    "name" => "Player:" . $uid,
                    "data" => ["playerId" => (string)$uid, "gold" => (string)$newGold, "silver" => (int)$user['silver']]
                ]],
                "response" => [],
                "serial" => time(),
                "serialNo" => time(),
                "ts" => round(microtime(true) * 1000),
            ];
            query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$uid, json_encode($pMsg)]);
            $pkgTitle = htmlspecialchars(shopResolveI18n($foundPkg, 'name', $playerLang));
            $msg = sprintf($ui['msg_gold_ok'], $pkgTitle, $goldAmount, $newGold);
            $completedPayload = ['productName' => shopResolveI18n($foundPkg, 'name', $playerLang), 'gold' => $goldAmount, 'newBalance' => $newGold];
        }
    } elseif ($act === 'buy_deal_pkg') {
        $pkey = $_POST['productKey'] ?? '';
        $foundDeal = null;
        foreach ($shopCfg['deals'] as $d) {
            if (($d['productKey'] ?? '') === $pkey && !empty($d['active'])) {
                $foundDeal = $d;
                break;
            }
        }
        if ($foundDeal) {
            applyDealRewards($prefix, $uid, $foundDeal);
            $uAfter = query("SELECT `gold`, `silver` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
            $user['gold'] = (string)($uAfter['gold'] ?? $user['gold']);
            $user['silver'] = (int)($uAfter['silver'] ?? $user['silver']);
            recordShopPurchase($prefix, $uid, 'deal', $pkey, $foundDeal['price'], $foundDeal['priceCurrency'] ?? 'TRY');
            $pMsg = [
                "cache" => [
                    $engine->account->getAjax($uid),
                    $engine->account->getPrivilegesCache($uid),
                    $engine->item->getAll($uid, true),
                ],
                "response" => [],
                "serial" => time(),
                "serialNo" => time(),
                "ts" => round(microtime(true) * 1000),
            ];
            query("INSERT INTO `{$prefix}nodejs` (`uid`, `data`) VALUES (?, ?)", [$uid, json_encode($pMsg)]);
            $dealTitle = htmlspecialchars(shopResolveI18n($foundDeal, 'nameLoca', $playerLang));
            $msg = sprintf($ui['msg_deal_ok'], $dealTitle);
            $completedPayload = ['productName' => shopResolveI18n($foundDeal, 'nameLoca', $playerLang), 'gold' => 0, 'newBalance' => $curGold];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($playerLang) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?= htmlspecialchars($ui['page_title']) ?></title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { background: #1a1612; color: #f5eedb; padding: 20px; }
        .shop-container { max-width: 920px; margin: 0 auto; }
        .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #544430; padding-bottom: 15px; margin-bottom: 20px; flex-wrap: wrap; gap: 10px; }
        .header h2 { color: #f2bc3f; font-size: 24px; text-shadow: 1px 1px 3px rgba(0,0,0,0.8); }
        .header-right { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .lang-switch { display: flex; gap: 4px; }
        .lang-btn { background: #261f17; border: 1px solid #544430; color: #e8d7be; padding: 4px 9px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: bold; }
        .lang-btn.active { background: #f2bc3f; color: #1a1612; border-color: #ffd700; }
        .balance-badge { background: #2e2418; border: 1px solid #7c6442; border-radius: 20px; padding: 8px 18px; display: flex; align-items: center; gap: 10px; font-weight: bold; color: #ffd700; font-size: 15px; }
        .alert { background: #2d4522; border: 1px solid #528c3b; color: #d4fcd0; padding: 14px 18px; border-radius: 8px; margin-bottom: 20px; font-size: 14px; }
        .section-title { color: #f2bc3f; font-size: 18px; margin: 22px 0 12px; border-left: 4px solid #f2bc3f; padding-left: 10px; }
        .providers-bar { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 20px; }
        .provider-pill { background: #261f17; border: 2px solid #544430; border-radius: 8px; padding: 8px 12px; display: flex; align-items: center; gap: 8px; cursor: pointer; text-decoration: none; color: #e8d7be; font-size: 13px; }
        .provider-pill.active, .provider-pill:hover { border-color: #f2bc3f; background: #362a1d; }
        .provider-pill img { height: 28px; width: auto; }
        .packages-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 16px; }
        .package-card { background: linear-gradient(180deg, #2a2219 0%, #1c1610 100%); border: 2px solid #5c472d; border-radius: 12px; padding: 18px; text-align: center; position: relative; transition: all 0.2s ease; box-shadow: 0 4px 12px rgba(0,0,0,0.5); }
        .package-card:hover, .package-card.highlighted { border-color: #f2bc3f; transform: translateY(-3px); box-shadow: 0 8px 20px rgba(242, 188, 63, 0.25); }
        .badge-tag { position: absolute; top: -10px; right: 12px; background: #c53030; color: #fff; font-size: 11px; font-weight: bold; padding: 3px 10px; border-radius: 10px; }
        .pkg-icon { height: 78px; margin: 6px auto 10px; display: block; }
        .pkg-title { font-size: 16px; font-weight: bold; color: #e8d7be; margin-bottom: 6px; }
        .pkg-gold { font-size: 28px; font-weight: 800; color: #ffd700; margin-bottom: 4px; }
        .pkg-price { font-size: 15px; font-weight: 700; color: #9ccc65; margin-bottom: 14px; }
        .btn-buy { background: linear-gradient(180deg, #7cb342 0%, #558b2f 100%); color: #fff; border: 1px solid #9ccc65; font-size: 14px; font-weight: bold; padding: 10px 18px; border-radius: 6px; cursor: pointer; width: 100%; }
        .btn-buy:hover { filter: brightness(1.15); }
        .footer-note { margin-top: 25px; text-align: center; font-size: 12px; color: #7a6e60; }
        @media (max-width: 640px) {
            body { padding: 10px; }
            .header { flex-direction: column; align-items: stretch; gap: 10px; }
            .header h2 { font-size: 18px; text-align: center; }
            .header-right { justify-content: space-between; }
            .balance-badge { width: 100%; justify-content: center; flex-wrap: wrap; font-size: 13px; padding: 8px 10px; }
            .providers-bar { flex-direction: column; }
            .provider-pill { width: 100%; }
            .packages-grid { grid-template-columns: 1fr; gap: 12px; }
            .btn-buy { min-height: 44px; font-size: 15px; }
        }
        <?= $isEmbed ? 'body { padding: 10px; } .header { padding-bottom: 8px; margin-bottom: 12px; } .header h2 { font-size: 18px; } .packages-grid { grid-template-columns: repeat(auto-fit, minmax(185px, 1fr)); gap: 10px; } .package-card { padding: 12px; } .pkg-icon { height: 54px; }' : '' ?>
    </style>
</head>
<body>
<?php if ($completedPayload): ?>
<script>
if (window.parent && window.parent !== window) {
    window.parent.postMessage(<?= json_encode(array_merge(['type' => 'tkShopPaymentCompleted'], $completedPayload), JSON_UNESCAPED_UNICODE) ?>, '*');
}
</script>
<?php endif; ?>
    <div class="shop-container">
        <div class="header">
            <h2><?= htmlspecialchars($ui['page_title']) ?></h2>
            <div class="header-right">
                <div class="lang-switch">
                    <?php foreach ($gameLangs['languages'] as $lCode => $lName): ?>
                        <a class="lang-btn <?= $playerLang === $lCode ? 'active' : '' ?>" href="?productKey=<?= urlencode($selectedKey) ?>&method=<?= urlencode($selectedMethod) ?>&lang=<?= urlencode($lCode) ?><?= $isEmbed ? '&embed=1' : '' ?><?= $isSingle ? '&single=1' : '' ?><?= $stoken !== '' ? '&stoken=' . urlencode($stoken) : '' ?>"><?= strtoupper(htmlspecialchars($lCode)) ?></a>
                    <?php endforeach; ?>
                </div>
                <div class="balance-badge">
                    <span>👤 <?= htmlspecialchars($user['username'] ?? 'Player'); ?></span>
                    <span>🪙 <?= (int)($user['gold'] ?? 0); ?> <?= htmlspecialchars($ui['gold']) ?></span>
                    <span style="color:#cfd8dc;">⚪ <?= (int)($user['silver'] ?? 0); ?> <?= htmlspecialchars($ui['silver']) ?></span>
                </div>
            </div>
        </div>

        <?php if ($msg): ?>
            <div class="alert"><?= $msg; ?></div>
        <?php endif; ?>

        <?php if (!$isSingle): ?>
        <div class="section-title"><?= htmlspecialchars($ui['payment_method']) ?></div>
        <div class="providers-bar">
            <?php foreach ($shopCfg['providers'] as $p): if (empty($p['active'])) continue; ?>
                <a href="?productKey=<?= urlencode($selectedKey) ?>&method=<?= urlencode($p['code']) ?>&lang=<?= urlencode($playerLang) ?><?= $isEmbed ? '&embed=1' : '' ?><?= $stoken !== '' ? '&stoken=' . urlencode($stoken) : '' ?>" class="provider-pill <?= $selectedMethod === $p['code'] ? 'active' : '' ?>">
                    <img src="<?= htmlspecialchars($p['icon']) ?>" alt="<?= htmlspecialchars(shopResolveI18n($p, 'name', $playerLang)) ?>">
                    <div>
                        <div style="font-weight:bold;"><?= htmlspecialchars(shopResolveI18n($p, 'name', $playerLang)) ?></div>
                        <div style="font-size:11px;color:#a89885;"><?= htmlspecialchars(shopResolveI18n($p, 'transactionDuration', $playerLang)) ?></div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <div class="section-title"><?= htmlspecialchars($ui['gold_packages']) ?></div>
        <div class="packages-grid">
            <?php foreach ($shopCfg['creditPackages'] as $cp): if (empty($cp['active'])) continue;
                if ($isSingle && $selectedKey !== '' && ($cp['productKey'] ?? '') !== $selectedKey) continue;
                $fmtPrice = str_replace('x', $cp['price'], $cp['currencyFormat'] ?? 'x ₺');
                $isSel = ($selectedKey === $cp['productKey']);
            ?>
                <div class="package-card <?= $isSel ? 'highlighted' : '' ?>">
                    <?php if (!empty($cp['goldSavingsPercent'])): ?>
                        <div class="badge-tag">+<?= (int)$cp['goldSavingsPercent'] ?>% <?= htmlspecialchars($ui['savings']) ?></div>
                    <?php endif; ?>
                    <img class="pkg-icon" src="<?= htmlspecialchars($cp['iconUrl']) ?>" alt="">
                    <div class="pkg-title"><?= htmlspecialchars(shopResolveI18n($cp, 'name', $playerLang)) ?></div>
                    <div class="pkg-gold">+<?= (int)$cp['gold'] ?> <span style="font-size:15px;"><?= htmlspecialchars($ui['gold']) ?></span></div>
                    <div class="pkg-price"><?= htmlspecialchars($fmtPrice) ?> <?= !empty($shopCfg['testMode']) ? htmlspecialchars($ui['test_instant']) : '' ?></div>
                    <form method="POST">
                        <input type="hidden" name="action" value="buy_gold_pkg">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($shopCsrf) ?>">
                        <input type="hidden" name="stoken" value="<?= htmlspecialchars($stoken) ?>">
                        <input type="hidden" name="productKey" value="<?= htmlspecialchars($cp['productKey']) ?>">
                        <input type="hidden" name="method" value="<?= htmlspecialchars($selectedMethod) ?>">
                        <input type="hidden" name="lang" value="<?= htmlspecialchars($playerLang) ?>">
                        <input type="hidden" name="embed" value="<?= $isEmbed ? '1' : '0' ?>">
                        <input type="hidden" name="single" value="<?= $isSingle ? '1' : '0' ?>">
                        <button type="submit" class="btn-buy"><?= htmlspecialchars($ui['buy_now']) ?></button>
                    </form>
                </div>
            <?php endforeach; ?>
        </div>

        <?php
        $realDeals = array_filter($shopCfg['deals'], function($d) use ($isSingle, $selectedKey) {
            if (empty($d['active']) || ($d['priceCurrency'] ?? 'Gold') === 'Gold') return false;
            if ($isSingle && $selectedKey !== '' && ($d['productKey'] ?? '') !== $selectedKey) return false;
            return true;
        });
        if (!empty($realDeals)):
        ?>
            <div class="section-title"><?= htmlspecialchars($ui['special_deals']) ?></div>
            <div class="packages-grid">
                <?php foreach ($realDeals as $d):
                    $fmtPrice = str_replace('x', $d['price'], $d['currencyFormat'] ?? 'x ₺');
                    $isSel = ($selectedKey === $d['productKey']);
                ?>
                    <div class="package-card <?= $isSel ? 'highlighted' : '' ?>">
                        <?php if (!empty($d['priceDiscount'])): ?>
                            <div class="badge-tag">-<?= (int)$d['priceDiscount'] ?>% <?= htmlspecialchars($ui['discount']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($d['iconUrl'])): ?>
                            <img class="pkg-icon" src="<?= htmlspecialchars($d['iconUrl']) ?>" alt="">
                        <?php endif; ?>
                        <div class="pkg-title"><?= htmlspecialchars(shopResolveI18n($d, 'nameLoca', $playerLang)) ?></div>
                        <div class="pkg-price"><?= htmlspecialchars($fmtPrice) ?></div>
                        <form method="POST">
                            <input type="hidden" name="action" value="buy_deal_pkg">
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($shopCsrf) ?>">
                            <input type="hidden" name="stoken" value="<?= htmlspecialchars($stoken) ?>">
                            <input type="hidden" name="productKey" value="<?= htmlspecialchars($d['productKey']) ?>">
                            <input type="hidden" name="lang" value="<?= htmlspecialchars($playerLang) ?>">
                            <input type="hidden" name="embed" value="<?= $isEmbed ? '1' : '0' ?>">
                            <button type="submit" class="btn-buy"><?= htmlspecialchars($ui['buy_pack']) ?></button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="footer-note"><?= htmlspecialchars($ui['footer_note']) ?></div>
    </div>
</body>
</html>
