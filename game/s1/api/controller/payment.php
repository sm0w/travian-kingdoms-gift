<?php
include_once dirname(__FILE__) . '/../../../../shop_config_helper.php';
$shopCfg = loadShopConfig();
$prefix = $engine->server->prefix;
$uid = isset($_SESSION[$prefix . 'uid']) ? (int)$_SESSION[$prefix . 'uid'] : 0;
$reqLang = $data['params']['country'] ?? ($data['params']['lang'] ?? '');
$playerLang = getShopPlayerLang($prefix, $uid, $reqLang);
$uiStr = getShopUiStrings($playerLang);
$gameLangs = getShopGameLanguages();

$shopScheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$shopHost = $_SERVER['HTTP_HOST'] ?? ('ks1.' . ($domain ?? 'localtest.me'));
$shopBaseUrl = $shopScheme . '://' . $shopHost . '/shop.php';
$shopExp = time() + 3600;
$shopToken = $uid > 0 ? ($uid . '.' . $shopExp . '.' . hash_hmac('sha256', $prefix . '|' . $uid . '|' . $shopExp, 'tk_shop_hmac_2026')) : '';

if ($data['action'] == "getPaymentShopUrl") {
    echo json_encode(array(
        "response" => array(
            "data" => $shopBaseUrl . '?lang=' . urlencode($playerLang) . ($shopToken !== '' ? '&stoken=' . urlencode($shopToken) : ''),
        ),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "setReceipt") {
    echo json_encode(array(
        "response" => array("success" => true),
        "serialNo" => $engine->session->serialNo(),
        "time" => round(microtime(true) * 1000),
    ));
} elseif ($data['action'] == "getSmallestPackage") {
    $pkg = null;
    foreach ($shopCfg['creditPackages'] as $cp) {
        if (!empty($cp['active'])) {
            $pkg = $cp;
            break;
        }
    }
    if (!$pkg) {
        $pkg = getDefaultShopConfig()['creditPackages'][0];
    }
    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => [
            "product_id" => (int)($pkg['productId'] ?? 1001),
            "currency" => $pkg['priceCurrency'] ?? 'TRY',
            "is_bestdeal" => false,
            "is_promo" => "",
            "original_units" => "",
            "percentage" => "",
            "price" => (string)($pkg['price'] ?? "49.99"),
            "units" => (string)($pkg['gold'] ?? 100),
            "product_image_url" => $pkg['iconUrl'] ?? '',
            "product_locale" => $playerLang . '_' . strtoupper($playerLang),
            "product_name" => shopResolveI18n($pkg, 'name', $playerLang),
            "service_type" => "0",
            "unit_type_text" => $uiStr['gold'],
        ],
    ]);
} elseif ($data['action'] == "getShopData") {
    $dealBooked = $uid ? getShopBookedCounts($prefix, $uid, 'deal') : [];

    // Dynamic countries/languages list from languages.json
    $countries = [];
    foreach ($gameLangs['languages'] as $code => $langName) {
        $countries[] = ["code" => (string)$code, "name" => (string)$langName];
    }

    // Credit packages (Buy Gold)
    $creditPackages = [];
    foreach ($shopCfg['creditPackages'] as $idx => $cp) {
        if (empty($cp['active'])) continue;
        $entry = [
            "productId" => (int)($cp['productId'] ?? (1001 + $idx)),
            "productKey" => (string)($cp['productKey'] ?? ('gold_' . ($idx + 1))),
            "name" => shopResolveI18n($cp, 'name', $playerLang),
            "nameLoca" => shopResolveI18n($cp, 'name', $playerLang),
            "gold" => (int)$cp['gold'],
            "price" => (string)$cp['price'],
            "priceCurrency" => (string)($cp['priceCurrency'] ?? ($shopCfg['currency'] ?? 'TRY')),
            "currencyFormat" => (string)($cp['currencyFormat'] ?? ($shopCfg['currencyFormat'] ?? 'x ₺')),
            "iconUrl" => (string)($cp['iconUrl'] ?? (($cdn_url ?? 'http://cdn.localtest.me/') . '0.120.30/layout/images/payment/package_1.png')),
            "bgUrl" => (string)($cp['bgUrl'] ?? ''),
            "tags" => is_array($cp['tags'] ?? null) ? $cp['tags'] : [],
        ];
        if (!empty($cp['originalGold']) && (int)$cp['originalGold'] > 0) {
            $entry['originalGold'] = (int)$cp['originalGold'];
        }
        if (!empty($cp['goldSavingsPercent']) && (int)$cp['goldSavingsPercent'] > 0) {
            $entry['goldSavingsPercent'] = (int)$cp['goldSavingsPercent'];
        }
        $creditPackages[] = $entry;
    }

    // Boosts — normalize item keys (TK_I_STORAGE_PLUS -> storagePlus) so icons & native i18n always render
    $boosts = [];
    foreach ($shopCfg['boosts'] as $b) {
        if (empty($b['active'])) continue;
        $normItems = [];
        foreach (($b['items'] ?? []) as $bi) {
            if (!empty($bi['key']) && empty($bi['name'])) {
                $raw = preg_replace('/^TK_I_/i', '', (string)$bi['key']);
                $parts = explode('_', strtolower($raw));
                $camel = array_shift($parts);
                foreach ($parts as $pt) {
                    $camel .= ucfirst($pt);
                }
                $bi['name'] = $camel;
            }
            $normItems[] = $bi;
        }
        $boosts[] = [
            "boost" => true,
            "name" => (string)$b['name'],
            "nameLoca" => shopResolveI18n($b, 'nameLoca', $playerLang),
            "price" => (int)$b['price'],
            "priceCurrency" => "Gold",
            "duration" => max(1, (int)($b['durationDays'] ?? 7)) * 86400,
            "priceDiscount" => (int)($b['priceDiscount'] ?? 0),
            "bookableWholeGameRound" => !empty($b['bookableWholeGameRound']),
            "items" => $normItems,
            "tags" => is_array($b['tags'] ?? null) ? $b['tags'] : [],
        ];
    }

    // Deals (Great Offers)
    $deals = [];
    foreach ($shopCfg['deals'] as $d) {
        if (empty($d['active'])) continue;
        $pkey = (string)($d['productKey'] ?? $d['name']);
        $deals[] = [
            "productKey" => $pkey,
            "name" => (string)($d['name'] ?? $pkey),
            "nameLoca" => shopResolveI18n($d, 'nameLoca', $playerLang),
            "price" => ($d['priceCurrency'] ?? 'Gold') === 'Gold' ? (int)$d['price'] : (string)$d['price'],
            "priceCurrency" => (string)($d['priceCurrency'] ?? 'Gold'),
            "currencyFormat" => (string)($d['currencyFormat'] ?? ($shopCfg['currencyFormat'] ?? 'x ₺')),
            "priceDiscount" => (int)($d['priceDiscount'] ?? 0),
            "limitation" => (int)($d['limitation'] ?? 0),
            "booked" => (int)($dealBooked[$pkey] ?? 0),
            "tags" => is_array($d['tags'] ?? null) ? $d['tags'] : [],
            "iconUrl" => (string)($d['iconUrl'] ?? ''),
            "bgUrl" => (string)($d['bgUrl'] ?? ''),
            "items" => is_array($d['items'] ?? null) ? $d['items'] : [],
        ];
    }

    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => [
            "playerCountry" => $playerLang,
            "countries" => $countries,
            "creditPackages" => $creditPackages,
            "deals" => $deals,
            "boosts" => $boosts,
        ]
    ]);
} elseif ($data['action'] == "addToCart") {
    $price = $data['params']['price'] ?? "49.99";
    $productKey = $data['params']['productKey'] ?? "gold_1";
    $goldAmount = $data['params']['goldAmount'] ?? 0;

    $_SESSION['shop_cart'] = [
        'productKey' => (string)$productKey,
        'price' => (string)$price,
        'goldAmount' => (int)$goldAmount,
    ];

    $providers = [];
    foreach ($shopCfg['providers'] as $p) {
        if (empty($p['active'])) continue;
        $durStr = shopResolveI18n($p, 'transactionDuration', $playerLang);
        $isDelayed = (preg_match('/[1-9]/', $durStr) === 1);
        $providers[] = [
            "code" => (string)$p['code'],
            "name" => shopResolveI18n($p, 'name', $playerLang),
            "icon" => (string)$p['icon'],
            "status" => (string)($p['status'] ?? 'online'),
            "transactionDuration" => $durStr,
            "transaction_duration" => $isDelayed ? [5, 15] : [0, 0],
        ];
    }

    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => [
            "price" => (string)$price,
            "currency" => (string)($shopCfg['currency'] ?? 'TRY'),
            "productKey" => (string)$productKey,
            "providers" => $providers,
        ]
    ]);
} elseif ($data['action'] == "initPaymentRequest") {
    $method = trim((string)($data['params']['paymentMethod'] ?? 'creditcard'));
    $cart = $_SESSION['shop_cart'] ?? ['productKey' => 'gold_1'];
    $productKey = $data['params']['productKey'] ?? ($cart['productKey'] ?? 'gold_1');
    $uInfo = ['username' => '', 'email' => ''];
    if ($uid > 0) {
        $ur = query("SELECT `username`, `email` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
        if ($ur) {
            $uInfo['username'] = (string)($ur['username'] ?? '');
            $uInfo['email'] = (string)($ur['email'] ?? '');
        }
        if ($uInfo['email'] === '' && $uInfo['username'] !== '') {
            try {
                $gu = query("SELECT `email` FROM `global_user` WHERE `username`=? LIMIT 1", [$uInfo['username']])->fetch(PDO::FETCH_ASSOC);
                if ($gu && !empty($gu['email'])) $uInfo['email'] = (string)$gu['email'];
            } catch (Throwable $e) {}
        }
    }

    if ($method === 'banktransfer') {
        $prodSummary = ['productKey' => $productKey, 'name' => $productKey, 'gold' => (int)($cart['goldAmount'] ?? 0), 'price' => (string)($cart['price'] ?? '0'), 'currencyFormat' => ($shopCfg['currencyFormat'] ?? 'x ₺')];
        foreach (($shopCfg['creditPackages'] ?? []) as $cp) {
            if (($cp['productKey'] ?? '') === $productKey) {
                $prodSummary = [
                    'productKey' => $cp['productKey'],
                    'name' => shopResolveI18n($cp, 'name', $playerLang),
                    'gold' => (int)$cp['gold'],
                    'price' => (string)$cp['price'],
                    'currency' => (string)($cp['priceCurrency'] ?? ($shopCfg['currency'] ?? 'TRY')),
                    'currencyFormat' => (string)($cp['currencyFormat'] ?? ($shopCfg['currencyFormat'] ?? 'x ₺')),
                ];
                break;
            }
        }
        if ($prodSummary['gold'] <= 0) {
            foreach (($shopCfg['deals'] ?? []) as $dl) {
                if (($dl['productKey'] ?? '') === $productKey) {
                    $prodSummary = [
                        'productKey' => $dl['productKey'],
                        'name' => shopResolveI18n($dl, 'nameLoca', $playerLang),
                        'gold' => (int)($dl['gold'] ?? 0),
                        'price' => (string)$dl['price'],
                        'currency' => (string)($dl['priceCurrency'] ?? ($shopCfg['currency'] ?? 'TRY')),
                        'currencyFormat' => (string)($dl['currencyFormat'] ?? ($shopCfg['currencyFormat'] ?? 'x ₺')),
                    ];
                    break;
                }
            }
        }
        $banks = [];
        foreach (($shopCfg['bankAccounts'] ?? []) as $ba) {
            if (!isset($ba['active']) || !empty($ba['active'])) {
                $banks[] = [
                    'id' => (string)($ba['id'] ?? ''),
                    'bankName' => (string)($ba['bankName'] ?? ''),
                    'accountHolder' => (string)($ba['accountHolder'] ?? ''),
                    'iban' => (string)($ba['iban'] ?? ''),
                    'branch' => (string)($ba['branch'] ?? ''),
                ];
            }
        }
        echo json_encode([
            "time" => round(microtime(true) * 1000),
            "serialNo" => $engine->session->serialNo(),
            "response" => [
                "bankTransfer" => true,
                "playerInfo" => $uInfo,
                "referenceCode" => "TK-" . $uid . "-" . date('dHi'),
                "product" => $prodSummary,
                "bankAccounts" => $banks,
            ]
        ]);
    } else {
        echo json_encode([
            "time" => round(microtime(true) * 1000),
            "serialNo" => $engine->session->serialNo(),
            "response" => [
                "bankTransfer" => false,
                "url" => $shopBaseUrl . "?single=1&embed=1&productKey=" . urlencode($productKey) . "&method=" . urlencode($method) . "&lang=" . urlencode($playerLang) . ($shopToken !== '' ? "&stoken=" . urlencode($shopToken) : '')
            ]
        ]);
    }
} elseif ($data['action'] == "submitBankTransfer") {
    $params = $data['params'] ?? [];
    $productKey = trim((string)($params['productKey'] ?? ($_SESSION['shop_cart']['productKey'] ?? '')));
    $fullName = trim((string)($params['fullName'] ?? ''));
    $bankName = trim((string)($params['bankName'] ?? ''));
    $tcNo = preg_replace('/[^0-9]/', '', (string)($params['tcNo'] ?? ''));
    $note = mb_substr(trim((string)($params['note'] ?? '')), 0, 240);
    $refCode = trim((string)($params['referenceCode'] ?? ('TK-' . $uid . '-' . date('dHi'))));

    if ($uid <= 0) {
        echo json_encode(["time" => round(microtime(true) * 1000), "serialNo" => $engine->session->serialNo(), "response" => ["error" => "SessionRequired"]]);
        exit;
    }
    if ($fullName === '' || mb_strlen($fullName) < 3 || $bankName === '' || $tcNo === '') {
        echo json_encode(["time" => round(microtime(true) * 1000), "serialNo" => $engine->session->serialNo(), "response" => ["error" => tk_t('Custom.BankTransfer.ErrRequired', 'Please fill in all mandatory fields.')]]);
        exit;
    }
    if (!preg_match('/^[1-9][0-9]{10}$/', $tcNo)) {
        echo json_encode(["time" => round(microtime(true) * 1000), "serialNo" => $engine->session->serialNo(), "response" => ["error" => tk_t('Custom.BankTransfer.ErrInvalidTc', 'Invalid 11-digit National ID.')]]);
        exit;
    }

    $foundPkg = null;
    foreach (($shopCfg['creditPackages'] ?? []) as $cp) {
        if (($cp['productKey'] ?? '') === $productKey && !empty($cp['active'])) {
            $foundPkg = [
                'productKey' => $cp['productKey'],
                'name' => shopResolveI18n($cp, 'name', $playerLang),
                'gold' => (int)$cp['gold'],
                'price' => (string)$cp['price'],
                'currency' => (string)($cp['priceCurrency'] ?? ($shopCfg['currency'] ?? 'TRY')),
            ];
            break;
        }
    }
    if (!$foundPkg) {
        foreach (($shopCfg['deals'] ?? []) as $dl) {
            if (($dl['productKey'] ?? '') === $productKey && !empty($dl['active']) && ($dl['priceCurrency'] ?? 'Gold') !== 'Gold') {
                $foundPkg = [
                    'productKey' => $dl['productKey'],
                    'name' => shopResolveI18n($dl, 'nameLoca', $playerLang),
                    'gold' => (int)($dl['gold'] ?? 0),
                    'price' => (string)$dl['price'],
                    'currency' => (string)($dl['priceCurrency'] ?? ($shopCfg['currency'] ?? 'TRY')),
                ];
                break;
            }
        }
    }
    if (!$foundPkg) {
        echo json_encode(["time" => round(microtime(true) * 1000), "serialNo" => $engine->session->serialNo(), "response" => ["error" => tk_t('Custom.BankTransfer.ErrInvalidProduct', 'Selected product was not found.')]]);
        exit;
    }

    $ur = query("SELECT `username`, `email` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
    $accName = (string)($ur['username'] ?? '');
    $accEmail = (string)($ur['email'] ?? '');
    if ($accEmail === '' && $accName !== '') {
        try {
            $gu = query("SELECT `email` FROM `global_user` WHERE `username`=? LIMIT 1", [$accName])->fetch(PDO::FETCH_ASSOC);
            if ($gu && !empty($gu['email'])) $accEmail = (string)$gu['email'];
        } catch (Throwable $e) {}
    }

    ensureBankTransferTable();
    $sidVal = (int)($engine->server->sid ?? 1);
    query(
        "INSERT INTO `global_bank_transfers` (`sid`, `prefix`, `uid`, `username`, `email`, `product_key`, `product_name`, `gold_amount`, `price`, `currency`, `full_name`, `bank_name`, `tc_no`, `reference_code`, `note`, `status`, `created_at`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)",
        [$sidVal, $prefix, $uid, $accName, $accEmail, $foundPkg['productKey'], $foundPkg['name'], $foundPkg['gold'], $foundPkg['price'], $foundPkg['currency'], $fullName, $bankName, $tcNo, $refCode, $note, time()]
    );
    $transferId = (int)$engine->sql->lastInsertId();
    unset($_SESSION['shop_cart']);

    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => [
            "success" => true,
            "transferId" => $transferId,
            "goldAmount" => $foundPkg['gold'],
            "productName" => $foundPkg['name'],
            "price" => $foundPkg['price'],
            "currency" => $foundPkg['currency'],
            "status" => "pending",
        ]
    ]);
} elseif ($data['action'] == "getMyBankTransfers") {
    $list = [];
    if ($uid > 0) {
        ensureBankTransferTable();
        $sidVal = (int)($engine->server->sid ?? 1);
        $list = query("SELECT `id`, `product_name`, `gold_amount`, `price`, `currency`, `bank_name`, `full_name`, `tc_no`, `reference_code`, `status`, `admin_note`, `created_at`, `processed_at` FROM `global_bank_transfers` WHERE `sid`=? AND `uid`=? ORDER BY `id` DESC LIMIT 10", [$sidVal, $uid])->fetchAll(PDO::FETCH_ASSOC);
    }
    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => ["transfers" => $list]
    ]);
} elseif ($data['action'] == "abortPendingPayment") {
    unset($_SESSION['shop_cart']);
    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => [
            "success" => true
        ]
    ]);
} elseif ($data['action'] == "getPaymentErrors") {
    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => []
    ]);
} elseif ($data['action'] == "getVipShopOffers") {
    $vipBooked = $uid ? getShopBookedCounts($prefix, $uid, 'vip') : [];
    $offers = [];
    foreach ($shopCfg['vipOffers'] as $o) {
        if (empty($o['active'])) continue;
        $oid = (string)$o['id'];
        // Note: VipShop.html translates Shop.Offer.Name_<name> natively using the game's lang/<lang>.js!
        $offers[] = [
            "id" => $oid,
            "name" => (string)$o['name'],
            "featured" => !empty($o['featured']),
            "currency" => (string)($o['currency'] ?? 'gold'),
            "price" => (int)($o['price'] ?? 0),
            "limitation" => max(1, (int)($o['limitation'] ?? 1)),
            "booked" => (int)($vipBooked[$oid] ?? 0),
            "minPrestigeLvl" => (int)($o['minPrestigeLvl'] ?? 0),
            "minPrestige" => (int)($o['minPrestige'] ?? 0),
            "cooldownTime" => 0,
            "icon" => (string)($o['icon'] ?? 'shop_feature_silver_large_illu'),
            "content" => [
                "amount" => (int)($o['amount'] ?? 1),
            ],
        ];
    }
    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => $offers
    ]);
} elseif ($data['action'] == "getPspList") {
    $providers = [];
    foreach ($shopCfg['providers'] as $p) {
        if (empty($p['active'])) continue;
        $durStr = shopResolveI18n($p, 'transactionDuration', $playerLang);
        $isDelayed = (preg_match('/[1-9]/', $durStr) === 1);
        $providers[] = [
            "code" => (string)$p['code'],
            "name" => shopResolveI18n($p, 'name', $playerLang),
            "icon" => (string)$p['icon'],
            "status" => (string)($p['status'] ?? 'online'),
            "transactionDuration" => $durStr,
            "transaction_duration" => $isDelayed ? [5, 15] : [0, 0],
        ];
    }
    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => $providers
    ]);
} elseif ($data['action'] == "getHistory") {
    $history = [];
    if ($uid) {
        ensureShopLogTable($prefix);
        $rows = query("SELECT * FROM `{$prefix}shop_log` WHERE `uid`=? ORDER BY `id` DESC LIMIT 25", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $history[] = [
                "id" => (int)$r['id'],
                "date" => (int)$r['created_at'],
                "product" => $r['item_key'],
                "price" => $r['price'],
                "currency" => $r['currency'],
                "status" => "completed",
            ];
        }
    }
    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => $history
    ]);
} elseif ($data['action'] == "getAllMobileRealMoneyProductCodes") {
    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "response" => [
            "productCodes" => []
        ]
    ]);
} elseif ($data['action'] == "redeemOffer") {
    $offerId = $data['params']['offerId'] ?? '';
    $found = null;
    foreach ($shopCfg['vipOffers'] as $o) {
        if ((string)$o['id'] === (string)$offerId && !empty($o['active'])) {
            $found = $o;
            break;
        }
    }
    if (!$found || !$uid) {
        echo json_encode([
            "time" => round(microtime(true) * 1000),
            "serialNo" => $engine->session->serialNo(),
            "response" => ["error" => $uiStr['err_not_found']]
        ]);
        exit;
    }

    $vipBooked = getShopBookedCounts($prefix, $uid, 'vip');
    $curBooked = (int)($vipBooked[$offerId] ?? 0);
    if ($curBooked >= (int)$found['limitation']) {
        echo json_encode([
            "time" => round(microtime(true) * 1000),
            "serialNo" => $engine->session->serialNo(),
            "response" => ["error" => $uiStr['err_limit']]
        ]);
        exit;
    }

    $userRow = query("SELECT * FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
    $currency = (string)($found['currency'] ?? 'free');
    $price = (int)($found['price'] ?? 0);

    if ($currency === 'silver') {
        if ((int)$userRow['silver'] < $price) {
            echo json_encode([
                "time" => round(microtime(true) * 1000),
                "serialNo" => $engine->session->serialNo(),
                "response" => ["error" => $uiStr['err_silver']]
            ]);
            exit;
        }
        $engine->account->edit('silver', (int)$userRow['silver'] - $price, $uid);
    }

    $rewardType = $found['rewardType'] ?? 'silver';
    $amount = max(1, (int)($found['amount'] ?? 1));
    if ($rewardType === 'silver') {
        $uNow = query("SELECT silver FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetchColumn();
        $engine->account->edit('silver', (int)$uNow + $amount, $uid);
    } elseif ($rewardType === 'gold') {
        $uNow = query("SELECT gold FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetchColumn();
        $engine->account->edit('gold', (int)$uNow + $amount, $uid);
    } elseif ($rewardType === 'heroItem' && !empty($found['heroItemType'])) {
        $engine->item->add($uid, (int)$found['heroItemType'], $amount);
    }

    recordShopPurchase($prefix, $uid, 'vip', $offerId, $price, $currency);

    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "cache" => [
            $engine->account->getAjax($uid),
            $engine->item->getAll($uid, true),
        ],
        "response" => [
            "booked" => $curBooked + 1,
            "cooldownTime" => 0,
        ]
    ]);
} elseif ($data['action'] == "redeemVoucher") {
    $code = strtoupper(trim($data['params']['voucherCode'] ?? ($data['params']['code'] ?? '')));
    $found = null;
    foreach (($shopCfg['vouchers'] ?? []) as $v) {
        if (!empty($v['active']) && strtoupper(trim($v['code'])) === $code) {
            $found = $v;
            break;
        }
    }
    if (!$found || !$uid) {
        echo json_encode([
            "time" => round(microtime(true) * 1000),
            "serialNo" => $engine->session->serialNo(),
            "response" => [
                "error" => $uiStr['err_voucher_invalid']
            ]
        ]);
        exit;
    }

    $used = getShopBookedCounts($prefix, $uid, 'voucher');
    if (!empty($used[$code])) {
        echo json_encode([
            "time" => round(microtime(true) * 1000),
            "serialNo" => $engine->session->serialNo(),
            "response" => [
                "error" => $uiStr['err_voucher_used']
            ]
        ]);
        exit;
    }

    $userRow = query("SELECT gold, silver FROM `{$prefix}user` WHERE `uid`=?", [$uid])->fetch(PDO::FETCH_ASSOC);
    if (!empty($found['gold'])) {
        $engine->account->edit('gold', (int)$userRow['gold'] + (int)$found['gold'], $uid);
    }
    if (!empty($found['silver'])) {
        $engine->account->edit('silver', (int)$userRow['silver'] + (int)$found['silver'], $uid);
    }
    recordShopPurchase($prefix, $uid, 'voucher', $code, 0, 'Voucher');

    echo json_encode([
        "time" => round(microtime(true) * 1000),
        "serialNo" => $engine->session->serialNo(),
        "cache" => [
            $engine->account->getAjax($uid),
        ],
        "response" => [
            "success" => true,
            "gold" => (int)($found['gold'] ?? 0),
            "silver" => (int)($found['silver'] ?? 0),
        ]
    ]);
}
