<?php

header('Access-Control-Allow-Origin: *');
include_once dirname(__FILE__) . '/../config.php';
include_once dirname(__FILE__) . '/engine/session.php';
include_once dirname(__FILE__) . '/engine/lang.php';

$page = new Page();

if ($page->getURI(0) == "authentication") {
    if ($page->getURI(1) == "login") {
        if ($_POST) {
            if ($engine->account->Login($_POST['email'], $_POST['password'])) {
                if (!empty($_POST['rememberMe'])) {
                    $engine->account->setRememberCookie($_POST['email']);
                }
                header("Location: /account/welcome?msid={$_SESSION['mellon_msid']}&msname=msid");
            } else {
                $loginError = ($mellonLang ?? 'tr') === 'tr' ? 'E-posta veya şifre hatalı.' : 'Invalid email or password.';
                include_once dirname(__FILE__) . '/template/login.php';
            }
        } else {
            if ($engine->account->checkRememberCookie()) {
                header("Location: /account/welcome?msid={$_SESSION['mellon_msid']}&msname=msid");
                exit();
            }
            include_once dirname(__FILE__) . '/template/login.php';
        }
    } elseif ($page->getURI(1) == "password-reset-request") {
        query("CREATE TABLE IF NOT EXISTS `global_password_reset` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(190) NOT NULL,
            `token` VARCHAR(96) NOT NULL,
            `expires_at` INT NOT NULL,
            `used` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` INT NOT NULL,
            INDEX `idx_token` (`token`),
            INDEX `idx_email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $resetTokenLink = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['email'])) {
            $reqEmail = trim((string)$_POST['email']);
            if (filter_var($reqEmail, FILTER_VALIDATE_EMAIL)) {
                $existingUser = query("SELECT `uid`, `email` FROM `global_user` WHERE `email`=? LIMIT 1", [$reqEmail])->fetch(PDO::FETCH_ASSOC);
                if ($existingUser) {
                    $token = bin2hex(random_bytes(24));
                    $now = time();
                    query("UPDATE `global_password_reset` SET `used`=1 WHERE `email`=? AND `used`=0", [$reqEmail]);
                    query("INSERT INTO `global_password_reset` (`email`, `token`, `expires_at`, `used`, `created_at`) VALUES (?, ?, ?, 0, ?)", [$reqEmail, $token, $now + 3600, $now]);
                    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
                    $host = $_SERVER['HTTP_HOST'] ?? ('mellon.' . ($domain ?? 'localtest.me'));
                    $resetUrl = $scheme . '://' . $host . '/authentication/password-reset-confirm?token=' . urlencode($token);
                    $subj = (($mellonLang ?? 'tr') === 'tr') ? 'Şifre Sıfırlama Bağlantısı' : 'Password Reset Link';
                    $body = (($mellonLang ?? 'tr') === 'tr')
                        ? "Şifrenizi sıfırlamak için aşağıdaki bağlantıya tıklayın (1 saat geçerlidir):\r\n" . $resetUrl
                        : "Click the link below to reset your password (valid for 1 hour):\r\n" . $resetUrl;
                    @mail($reqEmail, $subj, $body, "Content-Type: text/plain; charset=UTF-8\r\n");
                    if (stripos($host, 'localtest.me') !== false || stripos($host, 'localhost') !== false || ($host === '127.0.0.1')) {
                        $resetTokenLink = $resetUrl;
                    }
                }
            }
            include_once dirname(__FILE__) . '/template/forgot2.php';
        } elseif (!empty($_GET['step']) && $_GET['step'] == '2') {
            include_once dirname(__FILE__) . '/template/forgot2.php';
        } else {
            include_once dirname(__FILE__) . '/template/forgot1.php';
        }
    } elseif ($page->getURI(1) == "password-reset-confirm") {
        $token = trim((string)($_GET['token'] ?? ($_POST['token'] ?? '')));
        $isTr = ($mellonLang ?? 'tr') === 'tr';
        $resetErr = '';
        $resetOk = false;
        $row = null;
        if ($token !== '') {
            try {
                $row = query("SELECT * FROM `global_password_reset` WHERE `token`=? AND `used`=0 AND `expires_at`>=? LIMIT 1", [$token, time()])->fetch(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {}
        }
        if (!$row) {
            $resetErr = $isTr ? 'Şifre sıfırlama bağlantısı geçersiz veya süresi dolmuş.' : 'Password reset link is invalid or expired.';
        } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $np = (string)($_POST['new_password'] ?? '');
            $cp = (string)($_POST['confirm_password'] ?? '');
            if (strlen($np) < 4) {
                $resetErr = $isTr ? 'Şifre en az 4 karakter olmalıdır.' : 'Password must be at least 4 characters.';
            } elseif ($np !== $cp) {
                $resetErr = $isTr ? 'Şifreler eşleşmiyor.' : 'Passwords do not match.';
            } else {
                $hashed = password_hash($np, PASSWORD_BCRYPT);
                query("UPDATE `global_user` SET `password`=? WHERE `email`=?", [$hashed, $row['email']]);
                query("UPDATE `global_password_reset` SET `used`=1 WHERE `id`=?", [$row['id']]);
                $resetOk = true;
            }
        }
        echo '<!DOCTYPE html><html lang="' . htmlspecialchars($mellonLang ?? 'tr') . '"><head><meta charset="utf-8"><title>'
            . ($isTr ? 'Yeni Şifre Belirle' : 'Set New Password') . '</title>'
            . '<link href="/min?g=core-styles" rel="stylesheet"><link href="/min?g=styles" rel="stylesheet"></head>'
            . '<body class="mellon-dialog ltr"><div class="container" style="max-width:460px;padding:24px;">'
            . '<div class="page-header"><h1>' . ($isTr ? 'Yeni Şifre Belirle' : 'Set New Password') . '</h1></div>';
        if ($resetOk) {
            echo '<div style="background:#dff0d8;border:1px solid #d6e9c6;color:#3c763d;padding:12px;border-radius:4px;margin-bottom:16px;">'
                . ($isTr ? 'Şifreniz başarıyla güncellendi. Artık giriş yapabilirsiniz.' : 'Your password has been updated. You can now log in.') . '</div>'
                . '<a href="/authentication/login" class="btn btn-primary">' . ($isTr ? 'Giriş Ekranına Dön' : 'Back to Login') . '</a>';
        } elseif ($resetErr !== '' && !$row) {
            echo '<div style="background:#f2dede;border:1px solid #ebccd1;color:#a94442;padding:12px;border-radius:4px;margin-bottom:16px;">' . htmlspecialchars($resetErr) . '</div>'
                . '<a href="/authentication/password-reset-request" class="btn btn-primary">' . ($isTr ? 'Yeni Bağlantı İste' : 'Request New Link') . '</a>';
        } else {
            if ($resetErr !== '') {
                echo '<div style="background:#f2dede;border:1px solid #ebccd1;color:#a94442;padding:10px;border-radius:4px;margin-bottom:12px;">' . htmlspecialchars($resetErr) . '</div>';
            }
            echo '<form method="POST" action=""><input type="hidden" name="token" value="' . htmlspecialchars($token) . '">'
                . '<div class="form-group"><label>' . ($isTr ? 'Yeni Şifre:' : 'New Password:') . '</label>'
                . '<input type="password" name="new_password" class="form-control" required minlength="4"></div>'
                . '<div class="form-group" style="margin-top:10px;"><label>' . ($isTr ? 'Yeni Şifre (Tekrar):' : 'Confirm New Password:') . '</label>'
                . '<input type="password" name="confirm_password" class="form-control" required minlength="4"></div>'
                . '<div class="form-group" style="margin-top:16px;"><button type="submit" class="btn btn-primary">' . ($isTr ? 'Şifreyi Kaydet' : 'Save Password') . '</button></div></form>';
        }
        echo '</div></body></html>';
        exit();
    } elseif ($page->getURI(1) == "logout") {
        include_once dirname(__FILE__) . '/template/logout.php';
    }
} elseif ($page->getURI(0) == "registration") {
    if ($page->getURI(1) == "index") {
        if ($_POST) {
            $email = trim($_POST['email'] ?? '');
            $term = isset($_POST['termsAccepted']) ? true : false;
            $pass = is_array($_POST['password']) ? ($_POST['password']['password'] ?? '') : ($_POST['password'] ?? '');
            $passConfirm = is_array($_POST['password']) ? ($_POST['password']['confirm'] ?? ($_POST['password_confirm'] ?? '')) : ($_POST['password_confirm'] ?? '');
            $captchaInput = strtoupper(trim($_POST['captcha'] ?? ''));
            $captchaExpected = strtoupper(trim((string)($_SESSION['mellon_captcha'] ?? '')));
            $isTrReg = ($mellonLang ?? 'tr') === 'tr';

            $regError = '';
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $regError = $isTrReg ? 'Geçerli bir e-posta adresi giriniz.' : 'Please enter a valid email address.';
            } elseif ($engine->account->EmailValid($email)) {
                $regError = $isTrReg ? 'Bu e-posta adresi zaten kayıtlı.' : 'This email address is already registered.';
            } elseif (strlen($pass) < 4) {
                $regError = $isTrReg ? 'Şifre en az 4 karakter olmalıdır.' : 'Password must be at least 4 characters.';
            } elseif ($pass !== $passConfirm) {
                $regError = $isTrReg ? 'Şifreler eşleşmiyor.' : 'Passwords do not match.';
            } elseif ($captchaExpected === '' || $captchaInput !== $captchaExpected) {
                $regError = $isTrReg ? 'Güvenlik doğrulama kodu hatalı.' : 'Security verification code is incorrect.';
            } elseif (!$term) {
                $regError = $isTrReg ? 'Devam etmek için sözleşmeleri kabul etmelisiniz.' : 'You must accept the terms and privacy policy.';
            }

            if ($regError === '' && $engine->account->Signup($email, $pass, false, $term)) {
                unset($_SESSION['mellon_captcha']);
                $engine->account->Login($email, $pass);
                $siteCfgFile = dirname(__FILE__) . '/../site_settings.json';
                $siteCfg = file_exists($siteCfgFile) ? (json_decode(@file_get_contents($siteCfgFile), true) ?: []) : [];
                $termsEnabled = !isset($siteCfg['account_terms_enabled']) || !empty($siteCfg['account_terms_enabled']);
                if ($termsEnabled) {
                    $_SESSION['mellon_terms_pending'] = true;
                    header("Location: /account/terms?msid={$_SESSION['mellon_msid']}&msname=msid");
                } else {
                    header("Location: /account/welcome?msid={$_SESSION['mellon_msid']}&msname=msid");
                }
            } else {
                include_once dirname(__FILE__) . '/template/register.php';
            }
        } else {
            include_once dirname(__FILE__) . '/template/register.php';
        }
    }
} elseif ($page->getURI(0) == "account") {
    if ($page->getURI(1) == "change-email") {
        include_once dirname(__FILE__) . '/template/change_email.php';
    } elseif ($page->getURI(1) == "change-password") {
        include_once dirname(__FILE__) . '/template/change_password.php';
    } elseif ($page->getURI(1) == "change-subscription") {
        include_once dirname(__FILE__) . '/template/change_subscription.php';
    } elseif ($page->getURI(1) == "terms") {
        $msid = !empty($_SESSION['mellon_msid']) ? $_SESSION['mellon_msid'] : (!empty($_GET['msid']) ? $_GET['msid'] : '');
        $siteCfgFile = dirname(__FILE__) . '/../site_settings.json';
        $siteCfg = file_exists($siteCfgFile) ? (json_decode(@file_get_contents($siteCfgFile), true) ?: []) : [];
        $termsTitle = !empty($siteCfg['account_terms_title']) ? $siteCfg['account_terms_title'] : 'Sancak Savaşları kullanım koşullarını güncelledi';
        $defaultTermsHtml = '<p>Merhaba oyuncu,</p>'
            . '<p>Son aylarda, size daha iyi bir oyun deneyimi sunmamızı sağlayan, oyunlarımızda ve sistemlerimizde geçerli olan bir dizi yeni işlev ve kural tanıttık.</p>'
            . '<p>Bu nedenle Genel Şart &amp; Koşullarımızı güncelliyoruz; böylece bu belge artık heyecan verici yeni özellikleri olduğu kadar en son mevzuat ve düzenlemelerdeki son geliştirmeleri de göz önünde bulunduruyor.</p>'
            . '<p>İzleyen metinlerde belgede yapılan değişikliklerin özetini bulabilirsiniz:</p>'
            . '<ul>'
            . '<li>Yeni yasal hükümler gereğince iptal hakkı değişikliği</li>'
            . '<li>Kayıt işlemlerimizdeki ilaveler</li>'
            . '<li>Yeni ödeme mağazalarında ücretlendirmelerle ilgili sipariş işlemi güncellemesi</li>'
            . '<li>Edinilmiş varlıkların kullanım haklarına ilaveler</li>'
            . '<li>Yükümlülük feragatına ilaveler</li>'
            . '</ul>'
            . '<p>Lütfen, bu bilgilendirmeyi ve yeni belgeyi dikkatlice okuyun.</p>'
            . '<p>Yeni Genel Şart &amp; Koşullar\'ı kabul ediyorsanız, oyuna devam etmek için lütfen &quot;Kabul et&quot;e tıklayın.</p>';
        $termsContentHtml = !empty($siteCfg['account_terms_content']) ? $siteCfg['account_terms_content'] : $defaultTermsHtml;
        $termsCancelText = !empty($siteCfg['account_terms_cancel_text']) ? $siteCfg['account_terms_cancel_text'] : 'İPTAL ET';
        $termsAcceptText = !empty($siteCfg['account_terms_accept_text']) ? $siteCfg['account_terms_accept_text'] : 'KABUL ET';

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $act = $_POST['terms_action'] ?? '';
            if ($act === 'accept') {
                unset($_SESSION['mellon_terms_pending']);
                header("Location: /account/welcome?msid={$msid}&msname=msid");
                exit();
            } else {
                unset($_SESSION['mellon_terms_pending']);
                if (isset($engine->account) && method_exists($engine->account, 'Logout')) {
                    @$engine->account->Logout();
                }
                @session_destroy();
                echo '<!DOCTYPE html><html><head><meta charset="utf-8"><script>'
                    . 'if (window.parent && window.parent.bridge && typeof window.parent.bridge.close === "function") {'
                    . '  window.parent.bridge.close();'
                    . '} else if (window.parent && window.parent !== window) {'
                    . '  window.parent.location.reload();'
                    . '} else {'
                    . '  window.location.href = "/";'
                    . '}'
                    . '</script></head><body></body></html>';
                exit();
            }
        }
        include_once dirname(__FILE__) . '/template/terms.php';
    } elseif ($page->getURI(1) == "welcome") {
        $msid = !empty($_SESSION['mellon_msid']) ? $_SESSION['mellon_msid'] : (!empty($_GET['msid']) ? $_GET['msid'] : '');
        if (!empty($_SESSION['mellon_terms_pending'])) {
            header("Location: /account/terms?msid={$msid}&msname=msid");
            exit();
        }
        $forwardTarget = rtrim($lobby_url, '/') . '/api/login.php?token=' . md5($msid);
        header("Location: /page/redirect/forward/" . urlencode(base64_encode($forwardTarget)) . "?msid={$msid}&msname=msid");
    } elseif ($page->getURI(1) == "logout") {
        include_once dirname(__FILE__) . '/template/logout.php';
    }
} elseif ($page->getURI(0) == "page") {
    if ($page->getURI(1) == "redirect") {
        if ($page->getURI(2) == "forward") {
            include_once dirname(__FILE__) . '/template/redirect.php';
        }
    } elseif ($page->getURI(1) == "logout") {
        include_once dirname(__FILE__) . '/template/logout.php';
    }
} elseif ($page->getURI(0) == "logout") {
    include_once dirname(__FILE__) . '/template/logout.php';
} elseif ($page->getURI(0) == "ajax") {
    if ($page->getURI(1) == "form-validate") {
        if ($_POST['_name_'] == "registration") {
            if (!$engine->account->EmailValid($_POST['email'])) {
                if ($_POST['password'] == "") {
                    header("Content-type: text/json", true);
                    echo json_encode([
                        'success' => false,
                        'isValid' => false,
                        'messages' => [
                            'password' => [
                                'isEmpty' => "Please enter your password"
                            ]
                        ]
                    ]);
                } else {
                    header("Content-type: text/json", true);
                    echo json_encode([
                        'success' => false,
                        'isValid' => false,
                        'messages' => [
                            'password' => [
                                'passwordMatchNotMatch' => "Wrong password"
                            ]
                        ]
                    ]);
                }
            } else {
                header("Content-type: text/json", true);
                echo json_encode([
                    'success' => true,
                    'isValid' => true,
                ]);
            }
        } else {
            if ($engine->account->Login($_POST['email'], $_POST['password'])) {
                header("Content-type: text/json", true);
                echo json_encode([
                    'success' => true,
                    'isValid' => true,
                    'messages' => []
                ]);
            } else {
                if ($engine->account->EmailValid($_POST['email'])) {
                    if ($_POST['password'] == "") {
                        header("Content-type: text/json", true);
                        echo json_encode([
                            'success' => true,
                            'isValid' => false,
                            'messages' => [
                                'password' => [
                                    'isEmpty' => "Please enter your password"
                                ]
                            ]
                        ]);
                    } else {
                        header("Content-type: text/json", true);
                        echo json_encode([
                            'success' => true,
                            'isValid' => false,
                            'messages' => [
                                'password' => [
                                    'passwordMatchNotMatch' => "Wrong password"
                                ]
                            ]
                        ]);
                    }
                } else {
                    header("Content-type: text/json", true);
                    echo json_encode([
                        'success' => true,
                        'isValid' => false,
                        'messages' => [
                            'email' => [
                                'emailForLoginNoEmail' => "Unknown emaill address"
                            ]
                        ]
                    ]);
                }
            }
        }
    } elseif ($page->getURI(1) == "captcha") {
        $chars = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $code = '';
        for ($ci = 0; $ci < 5; $ci++) {
            $code .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $_SESSION['mellon_captcha'] = $code;
        header('Content-Type: image/svg+xml; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="136" height="36" viewBox="0 0 136 36">'
            . '<rect width="136" height="36" rx="4" fill="#f1ede6" stroke="#b8b2a9"/>';
        for ($li = 0; $li < 4; $li++) {
            $y1 = random_int(4, 32);
            $y2 = random_int(4, 32);
            $svg .= '<line x1="0" y1="' . $y1 . '" x2="136" y2="' . $y2 . '" stroke="#c7bfb4" stroke-width="1"/>';
        }
        for ($ci = 0; $ci < 5; $ci++) {
            $x = 14 + $ci * 24;
            $y = random_int(22, 27);
            $rot = random_int(-14, 14);
            $svg .= '<text x="' . $x . '" y="' . $y . '" transform="rotate(' . $rot . ' ' . $x . ' ' . $y . ')" font-family="monospace" font-size="20" font-weight="bold" fill="#463f39">' . $code[$ci] . '</text>';
        }
        $svg .= '</svg>';
        echo $svg;
        exit();
    } elseif ($page->getURI(1) == "session-validate") {
        header("Content-type: text/json", true);
        echo json_encode(['isValid' => true]);
    } elseif ($page->getURI(1) == "game-world-list") {
        header("Content-type: text/json");
        echo json_encode([
            'success' => true,
            'list' => $engine->database->listServer(),
        ]);
    } else {
        echo json_encode($page->getURI());
    }
} elseif ($page->getURI(0) == "oauth") {
    $action = $page->getURI(1);
    $provider = strtolower((string)$page->getURI(2));
    $allowedProviders = ['google', 'facebook', 'instagram', 'github', 'apple'];
    $siteCfgFile = dirname(__FILE__) . '/../site_settings.json';
    $siteCfg = file_exists($siteCfgFile) ? (json_decode(@file_get_contents($siteCfgFile), true) ?: []) : [];
    $provCfg = $siteCfg['social_oauth'][$provider] ?? [];
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'mellon.localtest.me';
    $redirectUri = $scheme . '://' . $host . '/oauth/callback/' . $provider;

    if (!in_array($provider, $allowedProviders, true) || empty($provCfg['enabled']) || empty($provCfg['client_id'])) {
        die('Social login provider is not enabled or configured.');
    }

    if ($action === 'start') {
        $state = bin2hex(random_bytes(16));
        $_SESSION['mellon_oauth_state'] = $state;
        $cid = urlencode($provCfg['client_id']);
        $ruri = urlencode($redirectUri);
        $authUrl = '';
        switch ($provider) {
            case 'google':
                $authUrl = "https://accounts.google.com/o/oauth2/v2/auth?client_id={$cid}&redirect_uri={$ruri}&response_type=code&scope=" . urlencode('openid email profile') . "&state={$state}";
                break;
            case 'facebook':
                $authUrl = "https://www.facebook.com/v18.0/dialog/oauth?client_id={$cid}&redirect_uri={$ruri}&response_type=code&scope=" . urlencode('email,public_profile') . "&state={$state}";
                break;
            case 'instagram':
                $authUrl = "https://api.instagram.com/oauth/authorize?client_id={$cid}&redirect_uri={$ruri}&response_type=code&scope=" . urlencode('user_profile') . "&state={$state}";
                break;
            case 'github':
                $authUrl = "https://github.com/login/oauth/authorize?client_id={$cid}&redirect_uri={$ruri}&scope=" . urlencode('user:email read:user') . "&state={$state}";
                break;
            case 'apple':
                $authUrl = "https://appleid.apple.com/auth/authorize?client_id={$cid}&redirect_uri={$ruri}&response_type=code&response_mode=form_post&scope=" . urlencode('name email') . "&state={$state}";
                break;
        }
        header('Location: ' . $authUrl);
        exit();
    } elseif ($action === 'callback') {
        $code = $_REQUEST['code'] ?? '';
        $state = $_REQUEST['state'] ?? '';
        if ($code === '' || empty($_SESSION['mellon_oauth_state']) || !hash_equals($_SESSION['mellon_oauth_state'], $state)) {
            die('OAuth state/code verification failed.');
        }
        unset($_SESSION['mellon_oauth_state']);

        $httpPost = function($url, $params, $headers = []) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            $headers[] = 'Accept: application/json';
            $headers[] = 'User-Agent: SancakKingdoms-OAuth/1.0';
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            $res = curl_exec($ch);
            curl_close($ch);
            return json_decode((string)$res, true) ?: [];
        };
        $httpGet = function($url, $headers = []) {
            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            $headers[] = 'Accept: application/json';
            $headers[] = 'User-Agent: SancakKingdoms-OAuth/1.0';
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            $res = curl_exec($ch);
            curl_close($ch);
            return json_decode((string)$res, true) ?: [];
        };

        $provUid = '';
        $email = '';
        $displayName = '';
        $cid = $provCfg['client_id'];
        $csec = $provCfg['client_secret'] ?? '';

        if ($provider === 'google') {
            $tok = $httpPost('https://oauth2.googleapis.com/token', [
                'code' => $code, 'client_id' => $cid, 'client_secret' => $csec,
                'redirect_uri' => $redirectUri, 'grant_type' => 'authorization_code'
            ]);
            if (!empty($tok['access_token'])) {
                $prof = $httpGet('https://www.googleapis.com/oauth2/v2/userinfo', ['Authorization: Bearer ' . $tok['access_token']]);
                $provUid = $prof['id'] ?? '';
                $email = $prof['email'] ?? '';
                $displayName = $prof['name'] ?? '';
            }
        } elseif ($provider === 'facebook') {
            $tok = $httpGet('https://graph.facebook.com/v18.0/oauth/access_token?client_id=' . urlencode($cid) . '&redirect_uri=' . urlencode($redirectUri) . '&client_secret=' . urlencode($csec) . '&code=' . urlencode($code));
            if (!empty($tok['access_token'])) {
                $prof = $httpGet('https://graph.facebook.com/me?fields=id,name,email&access_token=' . urlencode($tok['access_token']));
                $provUid = $prof['id'] ?? '';
                $email = $prof['email'] ?? '';
                $displayName = $prof['name'] ?? '';
            }
        } elseif ($provider === 'instagram') {
            $tok = $httpPost('https://api.instagram.com/oauth/access_token', [
                'client_id' => $cid, 'client_secret' => $csec,
                'grant_type' => 'authorization_code', 'redirect_uri' => $redirectUri, 'code' => $code
            ]);
            if (!empty($tok['access_token'])) {
                $provUid = (string)($tok['user_id'] ?? '');
                $prof = $httpGet('https://graph.instagram.com/me?fields=id,username&access_token=' . urlencode($tok['access_token']));
                $displayName = $prof['username'] ?? ('ig_' . $provUid);
            }
        } elseif ($provider === 'github') {
            $tok = $httpPost('https://github.com/login/oauth/access_token', [
                'client_id' => $cid, 'client_secret' => $csec, 'code' => $code, 'redirect_uri' => $redirectUri
            ]);
            if (!empty($tok['access_token'])) {
                $prof = $httpGet('https://api.github.com/user', ['Authorization: Bearer ' . $tok['access_token']]);
                $provUid = (string)($prof['id'] ?? '');
                $displayName = $prof['login'] ?? ($prof['name'] ?? '');
                $email = $prof['email'] ?? '';
                if ($email === '') {
                    $emails = $httpGet('https://api.github.com/user/emails', ['Authorization: Bearer ' . $tok['access_token']]);
                    if (is_array($emails)) {
                        foreach ($emails as $em) {
                            if (!empty($em['primary']) && !empty($em['email'])) {
                                $email = $em['email'];
                                break;
                            }
                        }
                        if ($email === '' && !empty($emails[0]['email'])) $email = $emails[0]['email'];
                    }
                }
            }
        } elseif ($provider === 'apple') {
            $tok = $httpPost('https://appleid.apple.com/auth/token', [
                'client_id' => $cid, 'client_secret' => $csec, 'code' => $code,
                'grant_type' => 'authorization_code', 'redirect_uri' => $redirectUri
            ]);
            if (!empty($tok['id_token'])) {
                $parts = explode('.', $tok['id_token']);
                if (count($parts) === 3) {
                    $claims = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true) ?: [];
                    $provUid = $claims['sub'] ?? '';
                    $email = $claims['email'] ?? '';
                }
            }
        }

        if ($provUid === '' && $email === '') {
            die('OAuth login failed: unable to retrieve user profile.');
        }

        $mode = $engine->account->SocialLoginOrSignup($provider, $provUid, $email, $displayName);
        if ($mode) {
            $termsEnabled = !isset($siteCfg['account_terms_enabled']) || !empty($siteCfg['account_terms_enabled']);
            if ($mode === 'signup' && $termsEnabled) {
                $_SESSION['mellon_terms_pending'] = true;
                header("Location: /account/terms?msid={$_SESSION['mellon_msid']}&msname=msid");
            } else {
                header("Location: /account/welcome?msid={$_SESSION['mellon_msid']}&msname=msid");
            }
            exit();
        }
        die('OAuth login failed.');
    }
} elseif ($page->getURI(0) == "game-world") {
    if ($page->getURI(1) == "join") {
        $serverSid = $page->getURI(3);
        $serverInfo = $engine->database->getServerInfo($serverSid);
        if (!$serverInfo) {
            $serverInfo = $engine->database->getServerInfo(1);
        }
        $engine->server = (object) $serverInfo;

        $email = isset($_SESSION['mellon_email']) ? $_SESSION['mellon_email'] : '';
        if (empty($email) && isset($_SESSION['lobby_email'])) {
            $email = $_SESSION['lobby_email'];
        }
        $msid = $engine->database->msid($email);
        if (empty($_SESSION['mellon_msid']) && !empty($msid)) {
            $_SESSION['mellon_msid'] = $msid;
        }
        $redirect = $engine->server->folder . "/api/login.php?token=" . md5($msid) . "&msid=" . $msid . "&msname=msid";
        include_once dirname(__FILE__) . '/template/join.php';
    }
} elseif ($page->getURI(0) == "min") {
    if ($_GET['g'] == "core-styles") {
        header("Content-type: text/css", true);
        echo file_get_contents(__DIR__ . '/css/core-styles.css');
    } elseif ($_GET['g'] == "styles") {
        header("Content-type: text/css", true);
        echo file_get_contents(__DIR__ . '/css/styles.css');
    } elseif ($_GET['g'] == "core-scripts") {
        header("Content-Type: application/javascript; charset=UTF-8", true);
        echo file_get_contents(__DIR__ . '/js/core-scripts.js');
    } elseif ($_GET['g'] == "scripts") {
        header("Content-Type: application/javascript; charset=UTF-8", true);
        echo file_get_contents(__DIR__ . '/js/scripts.js');
    }
} elseif ($page->getURI(0) == "instant") {
    $error = "<div class=\"page-header\"><h1>Feature unavaliable</h1></div>";
    include_once __DIR__ . '/template/error.php';
} elseif ($page->getURI(0) == "easyxdm") {
    include_once __DIR__ . '/easyXDM/index.php';
} else {
    if ($page->getURI(0) == "core-scripts.js" || $page->getURI(0) == "scripts.js" || $page->getURI(0) == "fenster-js.js") {
        header("Content-Type: application/javascript; charset=UTF-8");
        $file = __DIR__ . '/js/' . $page->getURI(0);
        if (!file_exists($file)) $file = __DIR__ . '/tk/' . $page->getURI(0);
        if (file_exists($file)) echo file_get_contents($file);
        exit();
    } elseif ($page->getURI(0) == "core-styles.css" || $page->getURI(0) == "styles.css" || $page->getURI(0) == "fenster-css.css") {
        header("Content-Type: text/css; charset=UTF-8");
        $file = __DIR__ . '/css/' . $page->getURI(0);
        if (!file_exists($file)) $file = __DIR__ . '/tk/' . $page->getURI(0);
        if (file_exists($file)) echo file_get_contents($file);
        exit();
    } elseif ($page->getURI(0) == "sdk-js.js") {
        header("Content-Type: application/javascript; charset=UTF-8");
        $file = file_exists(__DIR__ . '/js/sdk-js.js') ? __DIR__ . '/js/sdk-js.js' : __DIR__ . '/tk/sdk-js.js';
        if (file_exists($file)) echo file_get_contents($file);
        exit();
    } else {
        echo "<pre>";
        var_dump($page->getURI());
        echo "</pre>";
    }
}