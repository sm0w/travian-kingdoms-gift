<?php

if (!function_exists('getShopConfigPath')) {
    function getShopConfigPath() {
        return __DIR__ . '/shop_config.json';
    }
}

if (!function_exists('getShopGameLanguages')) {
    function getShopGameLanguages() {
        $langFile = __DIR__ . '/languages.json';
        $defaultLang = 'tr';
        $langs = [
            'tr' => 'Türkçe',
            'en' => 'English',
        ];
        if (file_exists($langFile)) {
            $lc = json_decode(file_get_contents($langFile), true);
            if (is_array($lc)) {
                if (!empty($lc['default_language'])) {
                    $defaultLang = (string)$lc['default_language'];
                }
                if (!empty($lc['languages']) && is_array($lc['languages'])) {
                    $langs = [];
                    foreach ($lc['languages'] as $code => $info) {
                        if (!isset($info['enabled']) || $info['enabled']) {
                            $langs[$code] = $info['name'] ?? strtoupper($code);
                        }
                    }
                }
            }
        }
        return ['default' => $defaultLang, 'languages' => $langs];
    }
}

if (!function_exists('getShopPlayerLang')) {
    function getShopPlayerLang($prefix = 's1_', $uid = 0, $requestedLang = '') {
        $langInfo = getShopGameLanguages();
        $enabled = $langInfo['languages'];
        $default = $langInfo['default'];

        $req = strtolower(trim((string)$requestedLang));
        if ($req !== '' && isset($enabled[$req])) {
            return $req;
        }
        if ($uid > 0 && function_exists('query')) {
            try {
                $dbLang = query("SELECT `lang` FROM `{$prefix}setting` WHERE `uid`=? AND `lang` IS NOT NULL AND `lang`<>'' ORDER BY `id` DESC LIMIT 1", [$uid])->fetchColumn();
                $dbLang = strtolower(trim((string)$dbLang));
                if ($dbLang !== '' && isset($enabled[$dbLang])) {
                    return $dbLang;
                }
            } catch (Exception $e) {
            }
        }
        if (!empty($_COOKIE[$prefix . 'lang'])) {
            $ck = strtolower(trim((string)$_COOKIE[$prefix . 'lang']));
            if (isset($enabled[$ck])) {
                return $ck;
            }
        }
        return isset($enabled[$default]) ? $default : 'en';
    }
}

if (!function_exists('shopResolveI18n')) {
    function shopResolveI18n($item, $field, $lang) {
        $i18nKey = $field . '_i18n';
        if (isset($item[$i18nKey]) && is_array($item[$i18nKey])) {
            if (!empty($item[$i18nKey][$lang])) {
                return (string)$item[$i18nKey][$lang];
            }
            if (!empty($item[$i18nKey]['en'])) {
                return (string)$item[$i18nKey]['en'];
            }
            foreach ($item[$i18nKey] as $val) {
                if (!empty($val)) return (string)$val;
            }
        }
        return (string)($item[$field] ?? '');
    }
}

if (!function_exists('getShopUiStrings')) {
    function getShopUiStrings($lang = 'en') {
        $all = [
            'tr' => [
                'page_title' => 'Travian Kingdoms - Mağaza & Ödeme',
                'gold' => 'Altın',
                'silver' => 'Gümüş',
                'payment_method' => 'Ödeme Yöntemi',
                'gold_packages' => 'Altın Paketleri',
                'special_deals' => 'Muhteşem Teklifler',
                'savings' => 'Kazanç',
                'discount' => 'İndirim',
                'buy_now' => 'Satın Al',
                'buy_pack' => 'Paketi Al',
                'test_instant' => '(Test / Anında)',
                'msg_gold_ok' => 'Tebrikler! <b>%s (+%d Altın)</b> hesabınıza tanımlandı. Yeni bakiye: <b>%d Altın</b>',
                'msg_deal_ok' => 'Tebrikler! <b>%s</b> paketi hesabınıza başarıyla tanımlandı!',
                'err_not_found' => 'Teklif bulunamadı!',
                'err_limit' => 'Satın alma limitine ulaşıldı!',
                'err_silver' => 'Yetersiz gümüş!',
                'err_voucher_invalid' => 'Geçersiz veya süresi dolmuş kod!',
                'err_voucher_used' => 'Bu kupon kodunu zaten kullandınız!',
                'footer_note' => 'Tüm paketler, fiyatlar ve ödeme yöntemleri Admin Panel > Mağaza Yönetimi üzerinden yönetilebilir.',
            ],
            'en' => [
                'page_title' => 'Travian Kingdoms - Shop & Payment',
                'gold' => 'Gold',
                'silver' => 'Silver',
                'payment_method' => 'Payment Method',
                'gold_packages' => 'Gold Packages',
                'special_deals' => 'Great Offers',
                'savings' => 'Bonus',
                'discount' => 'Off',
                'buy_now' => 'Buy Now',
                'buy_pack' => 'Get Bundle',
                'test_instant' => '(Test / Instant)',
                'msg_gold_ok' => 'Congratulations! <b>%s (+%d Gold)</b> credited to your account. New balance: <b>%d Gold</b>',
                'msg_deal_ok' => 'Congratulations! <b>%s</b> bundle has been credited to your account!',
                'err_not_found' => 'Offer not found!',
                'err_limit' => 'Purchase limit reached!',
                'err_silver' => 'Not enough Silver!',
                'err_voucher_invalid' => 'Invalid or expired voucher code!',
                'err_voucher_used' => 'You have already redeemed this voucher code!',
                'footer_note' => 'All packages, prices, and payment methods can be managed from Admin Panel > Shop.',
            ],
            'de' => [
                'page_title' => 'Travian Kingdoms - Shop & Zahlung',
                'gold' => 'Gold',
                'silver' => 'Silber',
                'payment_method' => 'Zahlungsmethode',
                'gold_packages' => 'Gold-Pakete',
                'special_deals' => 'Tolle Angebote',
                'savings' => 'Ersparnis',
                'discount' => 'Rabatt',
                'buy_now' => 'Jetzt kaufen',
                'buy_pack' => 'Paket kaufen',
                'test_instant' => '(Test / Sofort)',
                'msg_gold_ok' => 'Glückwunsch! <b>%s (+%d Gold)</b> wurde gutgeschrieben. Neues Guthaben: <b>%d Gold</b>',
                'msg_deal_ok' => 'Glückwunsch! Das Paket <b>%s</b> wurde deinem Account gutgeschrieben!',
                'err_not_found' => 'Angebot nicht gefunden!',
                'err_limit' => 'Kauflimit erreicht!',
                'err_silver' => 'Nicht genügend Silber!',
                'err_voucher_invalid' => 'Ungültiger oder abgelaufener Gutscheincode!',
                'err_voucher_used' => 'Du hast diesen Gutscheincode bereits eingelöst!',
                'footer_note' => 'Alle Pakete, Preise und Zahlungsmethoden können im Admin-Panel verwaltet werden.',
            ],
            'th' => [
                'page_title' => 'Travian Kingdoms - ร้านค้าและการชำระเงิน',
                'gold' => 'ทอง',
                'silver' => 'เงิน',
                'payment_method' => 'วิธีการชำระเงิน',
                'gold_packages' => 'แพ็คเกจทอง',
                'special_deals' => 'ข้อเสนอพิเศษ',
                'savings' => 'โบนัส',
                'discount' => 'ส่วนลด',
                'buy_now' => 'ซื้อเลย',
                'buy_pack' => 'รับแพ็คเกจ',
                'test_instant' => '(ทดสอบ / ทันที)',
                'msg_gold_ok' => 'ยินดีด้วย! เพิ่ม <b>%s (+%d ทอง)</b> เรียบร้อยแล้ว ยอดคงเหลือใหม่: <b>%d ทอง</b>',
                'msg_deal_ok' => 'ยินดีด้วย! แพ็คเกจ <b>%s</b> ถูกเพิ่มเข้าบัญชีของคุณแล้ว!',
                'err_not_found' => 'ไม่พบข้อเสนอนี้!',
                'err_limit' => 'ถึงขีดจำกัดการซื้อแล้ว!',
                'err_silver' => 'เงินไม่เพียงพอ!',
                'err_voucher_invalid' => 'รหัสคูปองไม่ถูกต้องหรือหมดอายุ!',
                'err_voucher_used' => 'คุณใช้รหัสคูปองนี้ไปแล้ว!',
                'footer_note' => 'จัดการแพ็คเกจ ราคา และช่องทางชำระเงินทั้งหมดได้จากแผงผู้ดูแลระบบ',
            ],
        ];
        return $all[$lang] ?? $all['en'];
    }
}

if (!function_exists('getDefaultShopConfig')) {
    function getDefaultShopConfig() {
        $cdnBase = 'http://cdn.localtest.me/0.120.30/layout/images/payment';
        return [
            'currency' => 'TRY',
            'currencyFormat' => 'x ₺',
            'testMode' => true,
            'creditPackages' => [
                [
                    'productId' => 1001,
                    'productKey' => 'gold_1',
                    'name' => 'Başlangıç Paketi',
                    'name_i18n' => ['tr' => 'Başlangıç Paketi', 'en' => 'Starter Package', 'de' => 'Starter-Paket', 'th' => 'แพ็คเกจเริ่มต้น'],
                    'gold' => 100,
                    'originalGold' => 0,
                    'price' => '49.99',
                    'priceCurrency' => 'TRY',
                    'currencyFormat' => 'x ₺',
                    'goldSavingsPercent' => 0,
                    'tags' => [],
                    'iconUrl' => "{$cdnBase}/package_1.png",
                    'bgUrl' => '',
                    'active' => true,
                ],
                [
                    'productId' => 1002,
                    'productKey' => 'gold_2',
                    'name' => 'Gelişmiş Paket',
                    'name_i18n' => ['tr' => 'Gelişmiş Paket', 'en' => 'Advanced Package', 'de' => 'Erweitertes Paket', 'th' => 'แพ็คเกจขั้นสูง'],
                    'gold' => 250,
                    'originalGold' => 0,
                    'price' => '99.99',
                    'priceCurrency' => 'TRY',
                    'currencyFormat' => 'x ₺',
                    'goldSavingsPercent' => 10,
                    'tags' => [],
                    'iconUrl' => "{$cdnBase}/package_2.png",
                    'bgUrl' => '',
                    'active' => true,
                ],
                [
                    'productId' => 1003,
                    'productKey' => 'gold_3',
                    'name' => 'Bronz Hazine',
                    'name_i18n' => ['tr' => 'Bronz Hazine', 'en' => 'Bronze Treasury', 'de' => 'Bronze-Schatz', 'th' => 'คลังทองแดง'],
                    'gold' => 600,
                    'originalGold' => 500,
                    'price' => '199.99',
                    'priceCurrency' => 'TRY',
                    'currencyFormat' => 'x ₺',
                    'goldSavingsPercent' => 20,
                    'tags' => ['topSeller'],
                    'iconUrl' => "{$cdnBase}/package_3.png",
                    'bgUrl' => '',
                    'active' => true,
                ],
                [
                    'productId' => 1004,
                    'productKey' => 'gold_4',
                    'name' => 'Gümüş Sandık',
                    'name_i18n' => ['tr' => 'Gümüş Sandık', 'en' => 'Silver Chest', 'de' => 'Silbertruhe', 'th' => 'หีบเงิน'],
                    'gold' => 1600,
                    'originalGold' => 1250,
                    'price' => '449.99',
                    'priceCurrency' => 'TRY',
                    'currencyFormat' => 'x ₺',
                    'goldSavingsPercent' => 28,
                    'tags' => [],
                    'iconUrl' => "{$cdnBase}/package_4.png",
                    'bgUrl' => '',
                    'active' => true,
                ],
                [
                    'productId' => 1005,
                    'productKey' => 'gold_5',
                    'name' => 'Altın Kasa',
                    'name_i18n' => ['tr' => 'Altın Kasa', 'en' => 'Gold Vault', 'de' => 'Gold-Tresor', 'th' => 'ตู้เซฟทอง'],
                    'gold' => 3200,
                    'originalGold' => 2500,
                    'price' => '799.99',
                    'priceCurrency' => 'TRY',
                    'currencyFormat' => 'x ₺',
                    'goldSavingsPercent' => 35,
                    'tags' => ['bestValue'],
                    'iconUrl' => "{$cdnBase}/package_5.png",
                    'bgUrl' => '',
                    'active' => true,
                ],
                [
                    'productId' => 1006,
                    'productKey' => 'gold_6',
                    'name' => 'Kraliyet Hazinesi',
                    'name_i18n' => ['tr' => 'Kraliyet Hazinesi', 'en' => 'Royal Hoard', 'de' => 'Königlicher Schatz', 'th' => 'สมบัติหลวง'],
                    'gold' => 6500,
                    'originalGold' => 5000,
                    'price' => '1499.99',
                    'priceCurrency' => 'TRY',
                    'currencyFormat' => 'x ₺',
                    'goldSavingsPercent' => 45,
                    'tags' => ['bestValue'],
                    'iconUrl' => "{$cdnBase}/package_6.png",
                    'bgUrl' => '',
                    'active' => true,
                ],
            ],
            'providers' => [
                [
                    'code' => 'creditcard',
                    'name' => 'Kredi Kartı / Banka Kartı',
                    'name_i18n' => ['tr' => 'Kredi Kartı / Banka Kartı', 'en' => 'Credit / Debit Card', 'de' => 'Kredit- / Debitkarte', 'th' => 'บัตรเครดิต / เดบิต'],
                    'icon' => "{$cdnBase}/creditcard.svg",
                    'status' => 'online',
                    'transactionDuration' => 'Anında',
                    'transactionDuration_i18n' => ['tr' => 'Anında', 'en' => 'Instant', 'de' => 'Sofort', 'th' => 'ทันที'],
                    'active' => true,
                ],
                [
                    'code' => 'papara',
                    'name' => 'Papara',
                    'name_i18n' => ['tr' => 'Papara ile Öde', 'en' => 'Pay with Papara', 'de' => 'Mit Papara zahlen', 'th' => 'ชำระด้วย Papara'],
                    'icon' => "{$cdnBase}/papara.svg",
                    'status' => 'online',
                    'transactionDuration' => 'Anında',
                    'transactionDuration_i18n' => ['tr' => 'Anında', 'en' => 'Instant', 'de' => 'Sofort', 'th' => 'ทันที'],
                    'active' => true,
                ],
                [
                    'code' => 'banktransfer',
                    'name' => 'Banka Havalesi / EFT',
                    'name_i18n' => ['tr' => 'Banka Havalesi / EFT / FAST', 'en' => 'Bank Transfer / Wire', 'de' => 'Banküberweisung', 'th' => 'โอนเงินผ่านธนาคาร'],
                    'icon' => "{$cdnBase}/banktransfer.svg",
                    'status' => 'online',
                    'transactionDuration' => '5-15 Dakika',
                    'transactionDuration_i18n' => ['tr' => '5-15 Dakika', 'en' => '5-15 Minutes', 'de' => '5-15 Minuten', 'th' => '5-15 นาที'],
                    'active' => true,
                ],
                [
                    'code' => 'mobile',
                    'name' => 'Mobil Ödeme',
                    'name_i18n' => ['tr' => 'Mobil Ödeme', 'en' => 'Mobile Payment', 'de' => 'Handy-Zahlung', 'th' => 'ชำระผ่านมือถือ'],
                    'icon' => "{$cdnBase}/mobile.svg",
                    'status' => 'online',
                    'transactionDuration' => 'Anında',
                    'transactionDuration_i18n' => ['tr' => 'Anında', 'en' => 'Instant', 'de' => 'Sofort', 'th' => 'ทันที'],
                    'active' => true,
                ],
                [
                    'code' => 'crypto',
                    'name' => 'Kripto Para (USDT / BTC)',
                    'name_i18n' => ['tr' => 'Kripto Para (USDT / BTC)', 'en' => 'Crypto (USDT / BTC)', 'de' => 'Krypto (USDT / BTC)', 'th' => 'คริปโต (USDT / BTC)'],
                    'icon' => "{$cdnBase}/crypto.svg",
                    'status' => 'online',
                    'transactionDuration' => '2-10 Dakika',
                    'transactionDuration_i18n' => ['tr' => '2-10 Dakika', 'en' => '2-10 Minutes', 'de' => '2-10 Minuten', 'th' => '2-10 นาที'],
                    'active' => true,
                ],
            ],
            'bankAccounts' => [
                [
                    'id' => 'bank_1',
                    'bankName' => 'Ziraat Bankası',
                    'accountHolder' => 'Sancak Oyun Teknolojileri A.Ş.',
                    'iban' => 'TR33 0001 0000 0000 0000 0000 01',
                    'branch' => 'Merkez Şube',
                    'active' => true,
                ],
                [
                    'id' => 'bank_2',
                    'bankName' => 'Garanti BBVA',
                    'accountHolder' => 'Sancak Oyun Teknolojileri A.Ş.',
                    'iban' => 'TR62 0006 2000 0000 0000 0000 02',
                    'branch' => 'İstanbul Şubesi',
                    'active' => true,
                ],
            ],
            'boosts' => [
                [
                    'name' => 'plusAccount',
                    'nameLoca' => 'Travian Plus',
                    'nameLoca_i18n' => ['tr' => 'Travian Plus', 'en' => 'Travian Plus', 'de' => 'Travian Plus', 'th' => 'Travian Plus'],
                    'price' => 50,
                    'durationDays' => 7,
                    'priceDiscount' => 0,
                    'bookableWholeGameRound' => false,
                    'active' => true,
                    'items' => [
                        ['key' => 'TK_I_STORAGE_PLUS', 'value' => 20, 'amount' => 1],
                        ['key' => 'TK_I_MERCH_REPET', 'value' => 2, 'amount' => 2],
                        ['key' => 'TK_I_TRADE_ROUTE_PLUS', 'value' => 1, 'amount' => 1],
                        ['key' => 'TK_I_FARMLIST_PLUS', 'value' => 100, 'amount' => 1],
                        ['key' => 'TK_I_RESEARCH_PLUS', 'value' => 1, 'amount' => 1],
                        ['key' => 'TK_I_CELEBRATION_PLUS', 'value' => 1, 'amount' => 1],
                    ],
                ],
                [
                    'name' => 'productionBonus',
                    'nameLoca' => 'Hammadde Katkısı (+25%)',
                    'nameLoca_i18n' => ['tr' => 'Hammadde Katkısı (+25%)', 'en' => 'Resource Bonus (+25%)', 'de' => 'Rohstoff-Bonus (+25%)', 'th' => 'โบนัสทรัพยากร (+25%)'],
                    'price' => 25,
                    'durationDays' => 7,
                    'priceDiscount' => 0,
                    'bookableWholeGameRound' => false,
                    'active' => true,
                    'items' => [
                        ['key' => 'TK_I_WOOD_BONUS', 'value' => 25, 'amount' => 1],
                        ['key' => 'TK_I_CLAY_BONUS', 'value' => 25, 'amount' => 1],
                        ['key' => 'TK_I_IRON_BONUS', 'value' => 25, 'amount' => 1],
                    ],
                ],
                [
                    'name' => 'cropProductionBonus',
                    'nameLoca' => 'Tahıl Katkısı (+25%)',
                    'nameLoca_i18n' => ['tr' => 'Tahıl Katkısı (+25%)', 'en' => 'Crop Bonus (+25%)', 'de' => 'Getreide-Bonus (+25%)', 'th' => 'โบนัสธัญพืช (+25%)'],
                    'price' => 25,
                    'durationDays' => 7,
                    'priceDiscount' => 0,
                    'bookableWholeGameRound' => false,
                    'active' => true,
                    'items' => [
                        ['key' => 'TK_I_CROP_BONUS', 'value' => 25, 'amount' => 1],
                    ],
                ],
                [
                    'name' => 'fealtyProductionBonus',
                    'nameLoca' => 'Sadakat Güçlendirmesi (+25%)',
                    'nameLoca_i18n' => ['tr' => 'Sadakat Güçlendirmesi (+25%)', 'en' => 'Fealty Boost (+25%)', 'de' => 'Treue-Boost (+25%)', 'th' => 'โบนัสความภักดี (+25%)'],
                    'price' => 30,
                    'durationDays' => 7,
                    'priceDiscount' => 0,
                    'bookableWholeGameRound' => false,
                    'active' => true,
                    'items' => [
                        ['key' => 'TK_I_FEALTY_PRODUCTION_BONUS', 'value' => 25, 'amount' => 1],
                    ],
                ],
            ],
            'deals' => [
                [
                    'productKey' => 'deal_starter',
                    'name' => 'deal_starter',
                    'nameLoca' => 'Başlangıç Teklifi',
                    'nameLoca_i18n' => ['tr' => 'Başlangıç Teklifi', 'en' => 'Starter Offer', 'de' => 'Starter-Angebot', 'th' => 'ข้อเสนอเริ่มต้น'],
                    'price' => 45,
                    'priceCurrency' => 'Gold',
                    'currencyFormat' => 'x ₺',
                    'priceDiscount' => 30,
                    'limitation' => 3,
                    'tags' => ['topSeller'],
                    'iconUrl' => "{$cdnBase}/deal_starter.svg",
                    'bgUrl' => '',
                    'active' => true,
                    'items' => [
                        ['key' => 'TK_I_SILVER', 'amount' => 2500],
                        ['heroItemType' => 138, 'amount' => 5],
                        ['heroItemType' => 112, 'amount' => 15],
                        ['key' => 'TK_I_CARD_ROLLS', 'amount' => 3],
                    ],
                ],
                [
                    'productKey' => 'deal_war',
                    'name' => 'deal_war',
                    'nameLoca' => 'Savaş Lordu Paketi',
                    'nameLoca_i18n' => ['tr' => 'Savaş Lordu Paketi', 'en' => 'Warlord Bundle', 'de' => 'Kriegsherr-Paket', 'th' => 'แพ็คเกจขุนศึก'],
                    'price' => 95,
                    'priceCurrency' => 'Gold',
                    'currencyFormat' => 'x ₺',
                    'priceDiscount' => 35,
                    'limitation' => 5,
                    'tags' => ['bestValue'],
                    'iconUrl' => "{$cdnBase}/deal_war.svg",
                    'bgUrl' => '',
                    'active' => true,
                    'items' => [
                        ['key' => 'TK_I_SILVER', 'amount' => 6000],
                        ['heroItemType' => 117, 'amount' => 30],
                        ['heroItemType' => 119, 'amount' => 20],
                        ['heroItemType' => 139, 'amount' => 5],
                        ['heroItemType' => 132, 'amount' => 2],
                    ],
                ],
                [
                    'productKey' => 'deal_hero',
                    'name' => 'deal_hero',
                    'nameLoca' => 'Kahraman Gelişim Paketi',
                    'nameLoca_i18n' => ['tr' => 'Kahraman Gelişim Paketi', 'en' => 'Hero Mastery Bundle', 'de' => 'Helden-Paket', 'th' => 'แพ็คเกจฮีโร่'],
                    'price' => 120,
                    'priceCurrency' => 'Gold',
                    'currencyFormat' => 'x ₺',
                    'priceDiscount' => 40,
                    'limitation' => 5,
                    'tags' => [],
                    'iconUrl' => "{$cdnBase}/deal_hero.svg",
                    'bgUrl' => '',
                    'active' => true,
                    'items' => [
                        ['heroItemType' => 115, 'amount' => 1],
                        ['heroItemType' => 114, 'amount' => 2],
                        ['heroItemType' => 112, 'amount' => 30],
                        ['heroItemType' => 136, 'amount' => 5],
                        ['key' => 'TK_I_CARD_ROLLS', 'amount' => 5],
                    ],
                ],
                [
                    'productKey' => 'deal_royal',
                    'name' => 'deal_royal',
                    'nameLoca' => 'Kraliyet Mega Paketi',
                    'nameLoca_i18n' => ['tr' => 'Kraliyet Mega Paketi', 'en' => 'Royal Mega Bundle', 'de' => 'Königliches Mega-Paket', 'th' => 'แพ็คเกจเมก้าหลวง'],
                    'price' => '249.99',
                    'priceCurrency' => 'TRY',
                    'currencyFormat' => 'x ₺',
                    'priceDiscount' => 50,
                    'limitation' => 3,
                    'tags' => ['bestValue'],
                    'iconUrl' => "{$cdnBase}/deal_royal.svg",
                    'bgUrl' => '',
                    'active' => true,
                    'items' => [
                        ['key' => 'TK_I_GOLD', 'amount' => 1000],
                        ['key' => 'TK_I_SILVER', 'amount' => 15000],
                        ['heroItemType' => 132, 'amount' => 3],
                        ['heroItemType' => 135, 'amount' => 3],
                        ['heroItemType' => 138, 'amount' => 10],
                        ['key' => 'TK_I_CARD_ROLLS', 'amount' => 10],
                    ],
                ],
            ],
            'vipOffers' => [
                [
                    'id' => 'vip_free_silver',
                    'name' => 'silver',
                    'label' => '1500 Silver (Free)',
                    'featured' => true,
                    'currency' => 'free',
                    'price' => 0,
                    'limitation' => 1,
                    'minPrestigeLvl' => 0,
                    'minPrestige' => 0,
                    'icon' => 'shop_feature_silver_large_illu',
                    'rewardType' => 'silver',
                    'heroItemType' => 0,
                    'amount' => 1500,
                    'active' => true,
                ],
                [
                    'id' => 'vip_silver_pack',
                    'name' => 'silver',
                    'label' => '5000 Silver',
                    'featured' => false,
                    'currency' => 'gold',
                    'price' => 20,
                    'limitation' => 10,
                    'minPrestigeLvl' => 0,
                    'minPrestige' => 0,
                    'icon' => 'shop_feature_silver_large_illu',
                    'rewardType' => 'silver',
                    'heroItemType' => 0,
                    'amount' => 5000,
                    'active' => true,
                ],
                [
                    'id' => 'vip_finish_now',
                    'name' => 'finishImmediately',
                    'label' => '5x Finish Immediately',
                    'featured' => true,
                    'currency' => 'gold',
                    'price' => 15,
                    'limitation' => 10,
                    'minPrestigeLvl' => 0,
                    'minPrestige' => 0,
                    'icon' => 'shop_feature_item138_large_illu',
                    'rewardType' => 'heroItem',
                    'heroItemType' => 138,
                    'amount' => 5,
                    'active' => true,
                ],
                [
                    'id' => 'vip_npc_trader',
                    'name' => 'npcTrader',
                    'label' => '5x NPC Trader',
                    'featured' => false,
                    'currency' => 'gold',
                    'price' => 15,
                    'limitation' => 10,
                    'minPrestigeLvl' => 0,
                    'minPrestige' => 0,
                    'icon' => 'shop_feature_item139_large_illu',
                    'rewardType' => 'heroItem',
                    'heroItemType' => 139,
                    'amount' => 5,
                    'active' => true,
                ],
                [
                    'id' => 'vip_ointment',
                    'name' => 'ointment',
                    'label' => '25x Ointment',
                    'featured' => false,
                    'currency' => 'silver',
                    'price' => 1200,
                    'limitation' => 10,
                    'minPrestigeLvl' => 0,
                    'minPrestige' => 0,
                    'icon' => 'shop_feature_item112_large_illu',
                    'rewardType' => 'heroItem',
                    'heroItemType' => 112,
                    'amount' => 25,
                    'active' => true,
                ],
                [
                    'id' => 'vip_cage',
                    'name' => 'cage',
                    'label' => '15x Cage',
                    'featured' => false,
                    'currency' => 'silver',
                    'price' => 1500,
                    'limitation' => 10,
                    'minPrestigeLvl' => 0,
                    'minPrestige' => 0,
                    'icon' => 'shop_feature_item119_large_illu',
                    'rewardType' => 'heroItem',
                    'heroItemType' => 119,
                    'amount' => 15,
                    'active' => true,
                ],
                [
                    'id' => 'vip_bandage',
                    'name' => 'small_bandage',
                    'label' => '30x Small Bandage',
                    'featured' => false,
                    'currency' => 'silver',
                    'price' => 1000,
                    'limitation' => 10,
                    'minPrestigeLvl' => 0,
                    'minPrestige' => 0,
                    'icon' => 'shop_feature_item117_large_illu',
                    'rewardType' => 'heroItem',
                    'heroItemType' => 117,
                    'amount' => 30,
                    'active' => true,
                ],
                [
                    'id' => 'vip_book',
                    'name' => 'book',
                    'label' => '1x Book of Wisdom',
                    'featured' => false,
                    'currency' => 'gold',
                    'price' => 25,
                    'limitation' => 5,
                    'minPrestigeLvl' => 0,
                    'minPrestige' => 0,
                    'icon' => 'shop_feature_item115_large_illu',
                    'rewardType' => 'heroItem',
                    'heroItemType' => 115,
                    'amount' => 1,
                    'active' => true,
                ],
                [
                    'id' => 'vip_bucket',
                    'name' => 'water_bucket',
                    'label' => '2x Bucket',
                    'featured' => false,
                    'currency' => 'gold',
                    'price' => 20,
                    'limitation' => 5,
                    'minPrestigeLvl' => 0,
                    'minPrestige' => 0,
                    'icon' => 'shop_feature_item114_large_illu',
                    'rewardType' => 'heroItem',
                    'heroItemType' => 114,
                    'amount' => 2,
                    'active' => true,
                ],
            ],
            'vouchers' => [
                [
                    'code' => 'HOSGELDIN',
                    'gold' => 100,
                    'silver' => 2000,
                    'maxUses' => 100,
                    'active' => true,
                ],
            ],
        ];
    }
}

if (!function_exists('loadShopConfig')) {
    function loadShopConfig() {
        $path = getShopConfigPath();
        $defaults = getDefaultShopConfig();
        if (!file_exists($path)) {
            @file_put_contents($path, json_encode($defaults, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return $defaults;
        }
        $raw = json_decode(file_get_contents($path), true);
        if (!is_array($raw)) {
            return $defaults;
        }
        $cfg = array_merge($defaults, $raw);
        // Backfill i18n defaults onto existing items if not yet populated
        $defByKey = [];
        foreach ($defaults['creditPackages'] as $d) $defByKey['pkg_' . $d['productKey']] = $d;
        foreach ($defaults['boosts'] as $d) $defByKey['boost_' . $d['name']] = $d;
        foreach ($defaults['deals'] as $d) $defByKey['deal_' . $d['productKey']] = $d;
        foreach ($defaults['providers'] as $d) $defByKey['prov_' . $d['code']] = $d;

        foreach ($cfg['creditPackages'] as &$cp) {
            if (empty($cp['name_i18n']) && isset($defByKey['pkg_' . ($cp['productKey'] ?? '')])) {
                $cp['name_i18n'] = $defByKey['pkg_' . $cp['productKey']]['name_i18n'];
            }
        }
        unset($cp);
        foreach ($cfg['boosts'] as &$b) {
            if (empty($b['nameLoca_i18n']) && isset($defByKey['boost_' . ($b['name'] ?? '')])) {
                $b['nameLoca_i18n'] = $defByKey['boost_' . $b['name']]['nameLoca_i18n'];
            }
        }
        unset($b);
        foreach ($cfg['deals'] as &$d) {
            if (empty($d['nameLoca_i18n']) && isset($defByKey['deal_' . ($d['productKey'] ?? '')])) {
                $d['nameLoca_i18n'] = $defByKey['deal_' . $d['productKey']]['nameLoca_i18n'];
            }
        }
        unset($d);
        foreach ($cfg['providers'] as &$p) {
            if (empty($p['name_i18n']) && isset($defByKey['prov_' . ($p['code'] ?? '')])) {
                $p['name_i18n'] = $defByKey['prov_' . $p['code']]['name_i18n'];
            }
            if (empty($p['transactionDuration_i18n']) && isset($defByKey['prov_' . ($p['code'] ?? '')])) {
                $p['transactionDuration_i18n'] = $defByKey['prov_' . $p['code']]['transactionDuration_i18n'];
            }
        }
        unset($p);
        if (empty($cfg['bankAccounts']) || !is_array($cfg['bankAccounts'])) {
            $cfg['bankAccounts'] = $defaults['bankAccounts'];
        }

        return $cfg;
    }
}

if (!function_exists('saveShopConfig')) {
    function saveShopConfig($cfg) {
        $path = getShopConfigPath();
        return file_put_contents($path, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) !== false;
    }
}

if (!function_exists('ensureShopLogTable')) {
    function ensureShopLogTable($prefix) {
        global $engine;
        try {
            $engine->sql->exec("CREATE TABLE IF NOT EXISTS `{$prefix}shop_log` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `uid` INT NOT NULL,
                `category` VARCHAR(32) NOT NULL,
                `item_key` VARCHAR(64) NOT NULL,
                `price` VARCHAR(32) NOT NULL DEFAULT '0',
                `currency` VARCHAR(16) NOT NULL DEFAULT 'Gold',
                `created_at` INT NOT NULL,
                KEY `idx_uid_cat_key` (`uid`, `category`, `item_key`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Exception $e) {
        }
    }
}

if (!function_exists('getShopBookedCounts')) {
    function getShopBookedCounts($prefix, $uid, $category) {
        ensureShopLogTable($prefix);
        $rows = query("SELECT `item_key`, COUNT(*) as cnt FROM `{$prefix}shop_log` WHERE `uid`=? AND `category`=? GROUP BY `item_key`", [$uid, $category])->fetchAll(PDO::FETCH_ASSOC);
        $map = [];
        foreach ($rows as $r) {
            $map[$r['item_key']] = (int)$r['cnt'];
        }
        return $map;
    }
}

if (!function_exists('recordShopPurchase')) {
    function recordShopPurchase($prefix, $uid, $category, $itemKey, $price, $currency = 'Gold') {
        ensureShopLogTable($prefix);
        query("INSERT INTO `{$prefix}shop_log` (`uid`, `category`, `item_key`, `price`, `currency`, `created_at`) VALUES (?, ?, ?, ?, ?, ?)", [
            (int)$uid, (string)$category, (string)$itemKey, (string)$price, (string)$currency, time()
        ]);
    }
}

if (!function_exists('ensureBankTransferTable')) {
    function ensureBankTransferTable() {
        global $engine;
        try {
            $engine->sql->exec("CREATE TABLE IF NOT EXISTS `global_bank_transfers` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `sid` INT NOT NULL DEFAULT 1,
                `prefix` VARCHAR(16) NOT NULL DEFAULT 's1_',
                `uid` INT NOT NULL,
                `username` VARCHAR(64) NOT NULL,
                `email` VARCHAR(120) NOT NULL DEFAULT '',
                `product_key` VARCHAR(64) NOT NULL,
                `product_name` VARCHAR(128) NOT NULL DEFAULT '',
                `gold_amount` INT NOT NULL DEFAULT 0,
                `price` VARCHAR(32) NOT NULL DEFAULT '0',
                `currency` VARCHAR(16) NOT NULL DEFAULT 'TRY',
                `full_name` VARCHAR(120) NOT NULL,
                `bank_name` VARCHAR(120) NOT NULL,
                `tc_no` VARCHAR(11) NOT NULL,
                `reference_code` VARCHAR(64) NOT NULL DEFAULT '',
                `note` VARCHAR(255) NOT NULL DEFAULT '',
                `status` VARCHAR(16) NOT NULL DEFAULT 'pending',
                `admin_note` VARCHAR(255) NOT NULL DEFAULT '',
                `created_at` INT NOT NULL DEFAULT 0,
                `processed_at` INT NOT NULL DEFAULT 0,
                `processed_by` VARCHAR(64) NOT NULL DEFAULT '',
                KEY `idx_status_created` (`status`, `created_at`),
                KEY `idx_sid_uid` (`sid`, `uid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        } catch (Exception $e) {
        }
    }
}

if (!function_exists('getSeasonalBundleTemplates')) {
    function getSeasonalBundleTemplates() {
        $cdnBase = 'http://cdn.localtest.me/custom_shop';
        return [
            [
                'productKey' => 'deal_winter_bundle',
                'name' => 'deal_winter_bundle',
                'nameLoca' => 'Kış Paketi (Winter Bundle)',
                'nameLoca_i18n' => ['tr' => 'Kış Paketi (Winter Bundle)', 'en' => 'The Winter Bundle', 'de' => 'Winter-Paket', 'th' => 'แพ็คเกจฤดูหนาว'],
                'price' => 110,
                'priceCurrency' => 'Gold',
                'currencyFormat' => 'x ₺',
                'priceDiscount' => 35,
                'limitation' => 1,
                'tags' => ['winter'],
                'iconUrl' => "{$cdnBase}/deal_hero.svg",
                'bgUrl' => '',
                'active' => true,
                'unlockCosmetics' => [80, 105],
                'items' => [
                    ['heroItemType' => 126, 'amount' => 1],
                    ['heroItemType' => 125, 'amount' => 1],
                    ['heroItemType' => 128, 'amount' => 1],
                    ['heroItemType' => 127, 'amount' => 1],
                    ['heroItemType' => 129, 'amount' => 1],
                    ['heroItemType' => 139, 'amount' => 1],
                    ['heroItemType' => 132, 'amount' => 1],
                    ['heroItemType' => 135, 'amount' => 1],
                ],
            ],
            [
                'productKey' => 'deal_wiesn_bundle',
                'name' => 'deal_wiesn_bundle',
                'nameLoca' => 'Wiesn / Festival Paketi',
                'nameLoca_i18n' => ['tr' => 'Wiesn / Festival Paketi', 'en' => 'The Wiesn Bundle', 'de' => 'Wiesn-Paket', 'th' => 'แพ็คเกจเทศกาล'],
                'price' => 75,
                'priceCurrency' => 'Gold',
                'currencyFormat' => 'x ₺',
                'priceDiscount' => 30,
                'limitation' => 1,
                'tags' => ['wiesn'],
                'iconUrl' => "{$cdnBase}/deal_starter.svg",
                'bgUrl' => '',
                'active' => true,
                'unlockCosmetics' => [95, 96, 97],
                'items' => [
                    ['heroItemType' => 135, 'amount' => 2],
                    ['key' => 'TK_I_CARD_ROLLS', 'amount' => 3],
                ],
            ],
            [
                'productKey' => 'deal_summer_package',
                'name' => 'deal_summer_package',
                'nameLoca' => 'Yaz Paketi (Flamingo)',
                'nameLoca_i18n' => ['tr' => 'Yaz Paketi (Flamingo)', 'en' => 'Summer Package', 'de' => 'Sommer-Paket', 'th' => 'แพ็คเกจฤดูร้อน'],
                'price' => 95,
                'priceCurrency' => 'Gold',
                'currencyFormat' => 'x ₺',
                'priceDiscount' => 35,
                'limitation' => 1,
                'tags' => ['summer'],
                'iconUrl' => "{$cdnBase}/deal_hero.svg",
                'bgUrl' => '',
                'active' => true,
                'unlockCosmetics' => [92],
                'items' => [
                    ['key' => 'TK_I_CARD_ROLLS', 'amount' => 5],
                    ['heroItemType' => 136, 'amount' => 1],
                    ['heroItemType' => 132, 'amount' => 1],
                    ['heroItemType' => 135, 'amount' => 1],
                ],
            ],
            [
                'productKey' => 'deal_summer_feeling',
                'name' => 'deal_summer_feeling',
                'nameLoca' => 'Yaz Esintisi (Summer Feeling)',
                'nameLoca_i18n' => ['tr' => 'Yaz Esintisi (Summer Feeling)', 'en' => 'Summer Feeling', 'de' => 'Sommergefühl', 'th' => 'ซัมเมอร์ฟีลลิ่ง'],
                'price' => 65,
                'priceCurrency' => 'Gold',
                'currencyFormat' => 'x ₺',
                'priceDiscount' => 30,
                'limitation' => 1,
                'tags' => ['summer'],
                'iconUrl' => "{$cdnBase}/deal_starter.svg",
                'bgUrl' => '',
                'active' => true,
                'unlockCosmetics' => [93, 94, 71],
                'items' => [
                    ['key' => 'TK_I_CARD_ROLLS', 'amount' => 3],
                    ['heroItemType' => 112, 'amount' => 15],
                ],
            ],
            [
                'productKey' => 'deal_easter_bundle',
                'name' => 'deal_easter_bundle',
                'nameLoca' => 'Paskalya Paketi (Easter Deal)',
                'nameLoca_i18n' => ['tr' => 'Paskalya Paketi (Easter Deal)', 'en' => 'Easter Deal', 'de' => 'Oster-Angebot', 'th' => 'แพ็คเกจอีสเตอร์'],
                'price' => 90,
                'priceCurrency' => 'Gold',
                'currencyFormat' => 'x ₺',
                'priceDiscount' => 40,
                'limitation' => 5,
                'tags' => ['easter'],
                'iconUrl' => "{$cdnBase}/deal_royal.svg",
                'bgUrl' => '',
                'active' => true,
                'randomCosmeticFrom' => [82, 83, 84, 85, 86],
                'items' => [
                    ['heroItemType' => 137, 'amount' => 1],
                    ['heroItemType' => 132, 'amount' => 1],
                    ['heroItemType' => 138, 'amount' => 2],
                    ['heroItemType' => 139, 'amount' => 1],
                ],
            ],
            [
                'productKey' => 'deal_valentine_bundle',
                'name' => 'deal_valentine_bundle',
                'nameLoca' => 'Sevgililer Günü Paketi',
                'nameLoca_i18n' => ['tr' => 'Sevgililer Günü Paketi', 'en' => 'Valentine Package', 'de' => 'Valentins-Paket', 'th' => 'แพ็คเกจวาเลนไทน์'],
                'price' => 105,
                'priceCurrency' => 'Gold',
                'currencyFormat' => 'x ₺',
                'priceDiscount' => 35,
                'limitation' => 1,
                'tags' => ['valentine'],
                'iconUrl' => "{$cdnBase}/deal_hero.svg",
                'bgUrl' => '',
                'active' => true,
                'unlockCosmetics' => [64],
                'items' => [
                    ['heroItemType' => 126, 'amount' => 1],
                    ['heroItemType' => 125, 'amount' => 1],
                    ['heroItemType' => 128, 'amount' => 1],
                    ['heroItemType' => 127, 'amount' => 1],
                    ['heroItemType' => 129, 'amount' => 1],
                    ['heroItemType' => 139, 'amount' => 1],
                    ['heroItemType' => 132, 'amount' => 1],
                    ['heroItemType' => 135, 'amount' => 1],
                ],
            ],
            [
                'productKey' => 'deal_bemine_bundle',
                'name' => 'deal_bemine_bundle',
                'nameLoca' => 'Be Mine Paketi (Bina Alanı)',
                'nameLoca_i18n' => ['tr' => 'Be Mine Paketi (Bina Alanı)', 'en' => 'Be Mine Package', 'de' => 'Be-Mine-Paket', 'th' => 'แพ็คเกจบีมายน์'],
                'price' => 85,
                'priceCurrency' => 'Gold',
                'currencyFormat' => 'x ₺',
                'priceDiscount' => 35,
                'limitation' => 1,
                'tags' => ['valentine'],
                'iconUrl' => "{$cdnBase}/deal_royal.svg",
                'bgUrl' => '',
                'active' => true,
                'unlockCosmetics' => [65],
                'items' => [
                    ['heroItemType' => 137, 'amount' => 1],
                    ['heroItemType' => 138, 'amount' => 5],
                    ['heroItemType' => 139, 'amount' => 1],
                ],
            ],
            [
                'productKey' => 'deal_spring_bundle',
                'name' => 'deal_spring_bundle',
                'nameLoca' => 'Bahar Teklifi (Spring Deal)',
                'nameLoca_i18n' => ['tr' => 'Bahar Teklifi (Spring Deal)', 'en' => 'Spring Deal', 'de' => 'Frühlings-Angebot', 'th' => 'แพ็คเกจฤดูใบไม้ผลิ'],
                'price' => 75,
                'priceCurrency' => 'Gold',
                'currencyFormat' => 'x ₺',
                'priceDiscount' => 30,
                'limitation' => 2,
                'tags' => ['spring'],
                'iconUrl' => "{$cdnBase}/deal_starter.svg",
                'bgUrl' => '',
                'active' => true,
                'items' => [
                    ['heroItemType' => 137, 'amount' => 1],
                    ['heroItemType' => 132, 'amount' => 1],
                    ['heroItemType' => 139, 'amount' => 1],
                    ['heroItemType' => 138, 'amount' => 2],
                ],
            ],
            [
                'productKey' => 'halloweenPackage',
                'name' => 'halloweenPackage',
                'nameLoca' => 'Cadılar Bayramı Av Paketi (Halloween Hunt)',
                'nameLoca_i18n' => ['tr' => 'Cadılar Bayramı Av Paketi', 'en' => 'Halloween Hunt Bundle', 'de' => 'Halloween-Jagd-Paket', 'th' => 'แพ็คเกจฮาโลวีน'],
                'price' => 115,
                'priceCurrency' => 'Gold',
                'currencyFormat' => 'x ₺',
                'priceDiscount' => 40,
                'limitation' => 3,
                'tags' => ['halloween'],
                'iconUrl' => "{$cdnBase}/deal_war.svg",
                'bgUrl' => '',
                'active' => true,
                'randomCosmeticFrom' => [0,1,2,3,4,5,6,7,8,9,17,18,19,20,21,22,23,24,25,26,32,33,34,35,36],
                'grantHalloweenBoostDays' => 7,
                'items' => [
                    ['heroItemType' => 162, 'amount' => 250],
                    ['heroItemType' => 112, 'amount' => 20],
                    ['heroItemType' => 119, 'amount' => 15],
                    ['heroItemType' => 142, 'amount' => 15],
                ],
            ],
            [
                'productKey' => 'birthdayPackage',
                'name' => 'birthdayPackage',
                'nameLoca' => 'Doğum Günü Kutlama Paketi (Birthday Bash)',
                'nameLoca_i18n' => ['tr' => 'Doğum Günü Kutlama Paketi', 'en' => 'Birthday Bash Bundle', 'de' => 'Geburtstags-Paket', 'th' => 'แพ็คเกจวันเกิด'],
                'price' => 125,
                'priceCurrency' => 'Gold',
                'currencyFormat' => 'x ₺',
                'priceDiscount' => 45,
                'limitation' => 1,
                'tags' => ['birthday'],
                'iconUrl' => "{$cdnBase}/deal_royal.svg",
                'bgUrl' => '',
                'active' => true,
                'unlockCosmetics' => [87, 88, 89, 90, 91],
                'items' => [
                    ['heroItemType' => 136, 'amount' => 2],
                    ['heroItemType' => 114, 'amount' => 1],
                    ['heroItemType' => 115, 'amount' => 1],
                    ['key' => 'TK_I_CARD_ROLLS', 'amount' => 5],
                    ['heroItemType' => 155, 'amount' => 3],
                ],
            ],
        ];
    }
}

if (!function_exists('applyDealRewards')) {
    function applyDealRewards($prefix, $uid, array $deal) {
        global $engine;
        $uid = (int)$uid;
        if ($uid <= 0) return;
        $userRow = query("SELECT `gold`, `silver`, `plus` FROM `{$prefix}user` WHERE `uid`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
        if (!$userRow) return;
        $curGold = (int)$userRow['gold'];
        $curSilver = (int)$userRow['silver'];

        foreach (($deal['items'] ?? []) as $it) {
            $amt = max(1, (int)($it['amount'] ?? 1));
            if (!empty($it['heroItemType'])) {
                $engine->item->add($uid, (int)$it['heroItemType'], $amt);
            } elseif (!empty($it['key'])) {
                $k = strtoupper((string)$it['key']);
                if ($k === 'TK_I_GOLD') {
                    $curGold += $amt;
                    $engine->account->edit("gold", $curGold, $uid);
                } elseif ($k === 'TK_I_SILVER') {
                    $curSilver += $amt;
                    $engine->account->edit("silver", $curSilver, $uid);
                } elseif ($k === 'TK_I_CARD_ROLLS') {
                    $engine->account->getCardgameRolls($uid);
                    query("UPDATE `{$prefix}gamecard` SET `bonus_rolls`=`bonus_rolls`+? WHERE `owner`=?", [$amt, $uid]);
                } elseif ($k === 'TK_I_TPLUS') {
                    $days = max(1, (int)($it['value'] ?? 7)) * $amt;
                    $base = max(time(), (int)$userRow['plus']);
                    $engine->account->edit("plus", $base + ($days * 86400), $uid);
                } elseif ($k === 'TK_I_CANDY') {
                    $engine->item->add($uid, 162, $amt);
                } elseif ($k === 'TK_I_FIREWORKS') {
                    $engine->item->add($uid, 155, $amt);
                } elseif ($k === 'TK_I_HALLOWEEN_BOOST') {
                    $days = max(1, (int)($it['value'] ?? 7)) * $amt;
                    $curHb = method_exists($engine->account, 'getPlayerMetaInt') ? $engine->account->getPlayerMetaInt($uid, 'halloween_boost_until', 0) : 0;
                    $base = max(time(), $curHb);
                    if (method_exists($engine->account, 'setPlayerMeta')) {
                        $engine->account->setPlayerMeta($uid, 'halloween_boost_until', $base + ($days * 86400));
                    }
                }
            }
        }

        if (!empty($deal['grantHalloweenBoostDays']) && method_exists($engine->account, 'setPlayerMeta')) {
            $days = max(1, (int)$deal['grantHalloweenBoostDays']);
            $curHb = $engine->account->getPlayerMetaInt($uid, 'halloween_boost_until', 0);
            $engine->account->setPlayerMeta($uid, 'halloween_boost_until', max(time(), $curHb) + ($days * 86400));
        }

        $cosToUnlock = [];
        if (!empty($deal['unlockCosmetics']) && is_array($deal['unlockCosmetics'])) {
            $cosToUnlock = array_merge($cosToUnlock, array_map('intval', $deal['unlockCosmetics']));
        }
        if (!empty($deal['randomCosmeticFrom']) && is_array($deal['randomCosmeticFrom']) && method_exists($engine->account, 'getUnlockedCosmetics')) {
            $owned = $engine->account->getUnlockedCosmetics($uid);
            $pool = array_values(array_diff(array_map('intval', $deal['randomCosmeticFrom']), $owned));
            if (empty($pool)) $pool = array_map('intval', $deal['randomCosmeticFrom']);
            if (!empty($pool)) {
                $cosToUnlock[] = $pool[array_rand($pool)];
            }
        }
        if (!empty($cosToUnlock) && method_exists($engine->account, 'unlockCosmetics')) {
            $engine->account->unlockCosmetics($uid, $cosToUnlock);
        }
    }
}
