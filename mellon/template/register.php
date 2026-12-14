<!DOCTYPE html>
<html lang="<?= htmlspecialchars($mellonLang ?? 'tr') ?>">
    <head>
        <meta charset="utf-8">
        <title>Mellon</title><meta name="viewport" content="width=device-width, initial-scale=1.0">
        <link href="/min?g=core-styles" media="screen" rel="stylesheet" type="text/css">
        <link href="/min?g=styles" media="screen" rel="stylesheet" type="text/css">
        <script type="text/javascript" src="/min?g=core-scripts"></script>
        <script type="text/javascript" src="/min?g=scripts"></script>
        <script type="text/javascript">
            //<!--
            $(function () {
                if (!window.parent || !window.parent.bridge) {
                    return;
                }
                var bridge = window.parent.bridge;

                var body = $('body');
                setTimeout(function () {
                    bridge.resize(body.width(), body.height());
                    setTimeout(function () {
                        bridge.resize(body.width(), body.height());
                    }, 400);
                }, 30);

            });
            //-->
        </script>
        <script type="text/javascript">
            //<!--
            $(function () {
                if (!window.parent || !window.parent.bridge) {
                    return;
                }
                var bridge = window.parent.bridge;
                bridge.setCookie("msid", "ji9hmqge85c2nv59plhdlrnhd0", {});
            });
            //-->
        </script>
        <script type="text/javascript">
            //<!--

            $(function () {
                // Internal registration template
            });

            //-->
        </script>
        <script type="text/javascript">
            //<!--
            $(function () {
                if (!window.parent || !window.parent.bridge) {
                    return;
                }
                var bridge = window.parent.bridge;
                bridge.event("registration");
            });
            //-->
        </script>
        <script type="text/javascript">
            //<!--
            window.fbAsyncInit = function () {
                FB.init({"appId": "780743665316084", "version": "v2.8"});
                $(function () {
                    $(document).trigger('fbInit');
                });
            };
            //-->
        </script>
        <script type="text/javascript">
            //<!--
            (function (d) {
                var js, id = 'facebook-jssdk', ref = d.getElementsByTagName('script')[0];
                if (d.getElementById(id)) {
                    return
                }

                js = d.createElement('script');
                js.id = id;
                js.async = true;
                js.src = '//connect.facebook.net/en_US/sdk.js';

                ref.parentNode.insertBefore(js, ref);
            }(document));
            //-->
        </script>
        <script type="text/javascript">
            //<!--
            $(function () {
                if (!window.parent || !window.parent.bridge) {
                    return;
                }
                var bridge = window.parent.bridge;
                bridge.event("loaded");
            });
            //-->
        </script>        <script>
            $(document).ready(function () {
                $.fn.ajaxValidation.defaults.url = "/ajax/form-validate?msid=ji9hmqge85c2nv59plhdlrnhd0&msname=msid";
            });
        </script>
    </head>

    <body class="mellon-dialog c-registration-index ltr">
        <div class="container">
            <?php
                $__regCfgFile = dirname(__FILE__) . '/../../site_settings.json';
                $__regCfg = file_exists($__regCfgFile) ? (json_decode(@file_get_contents($__regCfgFile), true) ?: []) : [];
                $__isTr = ($mellonLang ?? 'tr') === 'tr';
                $__termsTitle = !empty($__regCfg['register_terms_title']) ? $__regCfg['register_terms_title'] : ($__isTr ? 'Genel Şartlar ve Koşullar' : 'Terms and Conditions');
                $__termsBody  = !empty($__regCfg['register_terms_content']) ? $__regCfg['register_terms_content'] : ($__isTr ? '<p>Oyuna kayıt olarak kurallara ve genel şartlara uymayı kabul etmiş olursunuz.</p>' : '<p>By registering, you agree to follow our game rules and general terms.</p>');
                $__privTitle  = !empty($__regCfg['register_privacy_title']) ? $__regCfg['register_privacy_title'] : ($__isTr ? 'Gizlilik Politikası' : 'Privacy Policy');
                $__privBody   = !empty($__regCfg['register_privacy_content']) ? $__regCfg['register_privacy_content'] : ($__isTr ? '<p>E-posta adresiniz ve hesap bilgileriniz yalnızca oyun oturumu ve güvenliği amacıyla saklanır.</p>' : '<p>Your email and account details are stored solely for game session and security purposes.</p>');
            ?>

            <form action="&#x2F;registration&#x2F;index&#x2F;applicationDomain&#x2F;www.kingdoms.com&#x2F;applicationPath&#x2F;&#x25;2Fcom&#x25;2F&#x2F;applicationInGame&#x2F;0&#x2F;applicationId&#x2F;travian-ks&#x2F;applicationCountryId&#x2F;en&#x2F;applicationInstanceId&#x2F;portal-en&#x2F;applicationLanguageId&#x2F;en_US&#x2F;applicationCookieEnabled&#x2F;1&#x3F;msid&#x3D;ji9hmqge85c2nv59plhdlrnhd0&amp;msname&#x3D;msid" method="POST" name="account" class="form-horizontal&#x20;tk-sign-process" id="account">
                <?php include dirname(__FILE__) . '/social_buttons.php'; ?>
                <?php if (!empty($__activeSocials)): ?>
                <fieldset class="social-login">
                    <legend><?= htmlspecialchars($mt['sign_up'] ?? 'Sign up') ?></legend>
                </fieldset>
                <?php endif; ?>
                <?php if (!empty($regError)): ?>
                <div class="alert alert-danger" style="padding:6px 10px;font-size:12px;margin-bottom:8px;"><?= htmlspecialchars($regError) ?></div>
                <?php endif; ?>
                <div class="form-group form-group-type-text">
                    <?php if (!empty($__activeSocials)): ?><label><?= htmlspecialchars($mt['or'] ?? 'or') ?></label><?php endif; ?>

                    <input type="text" name="email" class="form-control" placeholder="<?= htmlspecialchars($mt['email_address'] ?? 'Email address') ?>" data-placement="top" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">        
                </div>
                <fieldset data-placement="bottom">
                    <div class="form-group form-group-type-password">
                        <label><?= htmlspecialchars($mt['password_colon'] ?? 'Password:') ?></label>
                        <input type="password" id="regPassword" name="password&#x5B;password&#x5D;" class="form-control&#x20;icon-lock" data-placement="bottom" placeholder="<?= htmlspecialchars($mt['password'] ?? 'Password') ?>" value="">        
                    </div>
                    <div class="form-group form-group-type-password" style="margin-top:6px;">
                        <input type="password" id="regPasswordConfirm" name="password_confirm" class="form-control&#x20;icon-lock" data-placement="bottom" placeholder="<?= $__isTr ? 'Şifre Tekrar (Doğrulama)' : 'Confirm Password' ?>" value="">
                        <div id="regPassMatchMsg" style="font-size:11px;color:#c62828;margin-top:3px;display:none;"><?= $__isTr ? 'Şifreler eşleşmiyor.' : 'Passwords do not match.' ?></div>
                    </div>
                </fieldset>
                <div class="form-group" style="margin:8px 0;">
                    <div style="display:flex;align-items:center;gap:6px;">
                        <img id="regCaptchaImg" src="/ajax/captcha?t=<?= time() ?>" alt="Captcha" style="height:36px;border-radius:4px;cursor:pointer;" title="<?= $__isTr ? 'Yenilemek için tıklayın' : 'Click to refresh' ?>" onclick="refreshRegCaptcha()">
                        <button type="button" onclick="refreshRegCaptcha()" style="padding:6px 8px;border:1px solid #b8b2a9;border-radius:4px;background:#f7f5f2;cursor:pointer;font-size:12px;" title="<?= $__isTr ? 'Kodu Yenile' : 'Refresh Code' ?>">&#x21bb;</button>
                        <input type="text" name="captcha" class="form-control" style="margin-top:0;flex:1;text-transform:uppercase;" placeholder="<?= $__isTr ? 'Güvenlik Kodu' : 'Security Code' ?>" autocomplete="off" required>
                    </div>
                </div>
                <div class="form-group form-group-type-multi_checkbox">
                    <input type="hidden" name="newsletters" value=""><label><input type="checkbox" name="newsletters&#x5B;&#x5D;" value="4" checked="checked"><?= $mt['newsletter'] ?? '<b>Travian Games</b> newsletter' ?><br/></label>        
                </div>
                <div class="form-group form-group-type-checkbox">
                    <label>
                        <input type="checkbox" name="termsAccepted" data-placement="top" value="1" <?= !empty($_POST['termsAccepted']) ? 'checked' : '' ?>>				<i></i>
                        <?php if ($__isTr): ?>
                            Kaydolarak <a href="javascript:void(0)" onclick="openRegLegalModal('terms')" style="color:#799000;font-weight:bold;">Genel Şartlar &amp; Koşullar</a> ve <a href="javascript:void(0)" onclick="openRegLegalModal('privacy')" style="color:#799000;font-weight:bold;">Gizlilik Politikası</a>'nı kabul ediyorum.
                        <?php else: ?>
                            By signing up, I agree to <a href="javascript:void(0)" onclick="openRegLegalModal('terms')" style="color:#799000;font-weight:bold;">Terms &amp; Conditions</a> and <a href="javascript:void(0)" onclick="openRegLegalModal('privacy')" style="color:#799000;font-weight:bold;">Privacy Policy</a>.
                        <?php endif; ?>
                    </label>

                </div>
                <div class="form-group form-group-type-submit">

                    <input name="submit" type="submit" class="btn&#x20;btn-primary&#x20;tracking" value="<?= htmlspecialchars($mt['sign_up'] ?? 'Sign up') ?>" data-trackingeventname="mellon.registration.click_on_register">        
                </div>
            </form>
            <div id="legalDocModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.55);z-index:9999;align-items:center;justify-content:center;padding:12px;">
                <div style="background:#f7f5f2;border:2px solid #9f8358;border-radius:6px;width:100%;max-width:360px;max-height:85vh;display:flex;flex-direction:column;box-shadow:0 6px 24px rgba(0,0,0,0.4);">
                    <div style="display:flex;justify-content:space-between;align-items:center;padding:10px 14px;border-bottom:1px solid #d5cfc7;background:#ebe6de;">
                        <strong id="legalDocModalTitle" style="font-size:14px;color:#463f39;"></strong>
                        <a href="javascript:void(0)" onclick="closeRegLegalModal()" style="font-size:18px;font-weight:bold;color:#666;text-decoration:none;">&times;</a>
                    </div>
                    <div id="legalDocModalBody" style="padding:12px 14px;overflow-y:auto;font-size:12.5px;line-height:1.5;color:#463f39;text-align:left;"></div>
                    <div style="padding:8px 14px;border-top:1px solid #d5cfc7;text-align:right;">
                        <button type="button" onclick="closeRegLegalModal()" class="btn btn-primary" style="padding:5px 14px;font-size:12px;"><?= $__isTr ? 'Kapat' : 'Close' ?></button>
                    </div>
                </div>
            </div>
            <script>
                var REG_LEGAL_DOCS = {
                    terms: { title: <?= json_encode($__termsTitle, JSON_UNESCAPED_UNICODE) ?>, html: <?= json_encode($__termsBody, JSON_UNESCAPED_UNICODE) ?> },
                    privacy: { title: <?= json_encode($__privTitle, JSON_UNESCAPED_UNICODE) ?>, html: <?= json_encode($__privBody, JSON_UNESCAPED_UNICODE) ?> }
                };
                function openRegLegalModal(key) {
                    var doc = REG_LEGAL_DOCS[key];
                    if (!doc) return;
                    document.getElementById('legalDocModalTitle').textContent = doc.title;
                    document.getElementById('legalDocModalBody').innerHTML = doc.html;
                    document.getElementById('legalDocModal').style.display = 'flex';
                }
                function closeRegLegalModal() {
                    document.getElementById('legalDocModal').style.display = 'none';
                }
                function refreshRegCaptcha() {
                    document.getElementById('regCaptchaImg').src = '/ajax/captcha?t=' + Date.now();
                }
                (function(){
                    var p1 = document.getElementById('regPassword');
                    var p2 = document.getElementById('regPasswordConfirm');
                    var msg = document.getElementById('regPassMatchMsg');
                    function chk() {
                        if (p2.value && p1.value !== p2.value) { msg.style.display = 'block'; }
                        else { msg.style.display = 'none'; }
                    }
                    if (p1 && p2) { p1.addEventListener('input', chk); p2.addEventListener('input', chk); }
                })();
            </script>
            <div class="login-extra">
                <div class="login-extra-login">
                    <span><?= htmlspecialchars($mt['already_registered'] ?? 'Already registered?') ?></span>
                    <a href="/authentication/login/applicationDomain/www.kingdoms.com/applicationPath/%2Fcom%2F/applicationInGame/0/applicationId/travian-ks/applicationCountryId/en/applicationInstanceId/portal-en/applicationLanguageId/en_US/applicationCookieEnabled/1?msid=ji9hmqge85c2nv59plhdlrnhd0&msname=msid">
                        <?= htmlspecialchars($mt['login_btn'] ?? 'Log in') ?></a>
                </div>
            </div>

            <script type="text/javascript">
                $('body').width('386px');

                $(document).ready(function () {
                    var legend = $('.social-login legend');
                    if (legend.length) {
                        legend.replaceWith($('<div class="form-group">' + legend[0].innerHTML + '</div>'));
                    }

                    if ($('.tk-sign-process .form-group-type-text .list-group').length) {
                        $('.list-group').insertBefore('input[name=email]');
                    }

                    $('input[name=email], input[name="password[password]"], input[name=termsAccepted]')
                            .ajaxValidation({
                                formName: "registration",
                                messagesFilter: function (fieldName, messages, data) {
                                    if (fieldName != 'email') {
                                        return messages;
                                    }

                                    var msgs = [];
                                    var existingEmailMessages = [
                                        'emailForRegistrationExists',
                                        'emailForRegistrationWaitsForActivation',
                                        'emailForRegistrationSocialExists'
                                    ];
                                    for (messageName in messages) {
                                        if (!messages.hasOwnProperty(messageName) || existingEmailMessages.indexOf(messageName) >= 0) {
                                            continue;
                                        }

                                        msgs[messageName] = messages[messageName];
                                    }
                                    return msgs;
                                }
                            });
                });
            </script>
        </div> <!-- /container -->

        <!-- facebook layer -->
        <div id="fb-root"></div>
    </body>
</html>
