<!DOCTYPE html>
<html lang="<?= htmlspecialchars($mellonLang ?? 'tr') ?>">
    <head>
        <meta charset="utf-8">
        <title>Mellon</title>
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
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
                bridge.setCookie("msid", "<?php echo $_SESSION['mellon_msid']; ?>", {});
            });
            //-->
        </script>
        <script type="text/javascript">
            //<!--

            $(function () {
                // Internal login template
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
                bridge.event("login");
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
                bridge.event("loaded");
            });
            //-->
        </script>
        <script>
            $(document).ready(function () {
                $.fn.ajaxValidation.defaults.url = "/ajax/form-validate?msid=<?php echo $_SESSION['mellon_msid']; ?>&msname=msid";
            });
        </script>
    </head>

    <body class="mellon-dialog c-authentication-login ltr">
        <div class="container">
            <form action="/authentication/login/applicationDomain/www.kingdoms.com/applicationPath/&#x25;2Fcom&#x25;2F/applicationInGame/0/applicationId/travian-ks/applicationCountryId/en/applicationInstanceId/portal-en/applicationLanguageId/en_US/applicationCookieEnabled/1?msid=<?php echo $_SESSION['mellon_msid']; ?>&msname=msid" method="POST" name="login" class="form-horizontal tk-sign-process" id="login">
                <?php include dirname(__FILE__) . '/social_buttons.php'; ?>
                <?php if (!empty($__activeSocials)): ?>
                <fieldset class="social-login">
                    <legend><?= htmlspecialchars($mt['login_with'] ?? 'Login with') ?></legend>
                </fieldset>
                <?php endif; ?>
                <?php if (!empty($loginError)): ?>
                <div class="alert alert-danger" style="padding:6px 10px;font-size:12px;margin-bottom:8px;"><?= htmlspecialchars($loginError) ?></div>
                <?php endif; ?>
                <div class="form-group form-group-type-text">
                    <?php if (!empty($__activeSocials)): ?><label><?= htmlspecialchars($mt['or'] ?? 'or') ?></label><?php endif; ?>
                    <input type="text" name="email" class="form-control" placeholder="<?= htmlspecialchars($mt['email_address'] ?? 'Email address') ?>" data-placement="top" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">      
                </div>
                <div class="form-group form-group-type-password">
                    <input type="password" name="password" class="form-control" placeholder="<?= htmlspecialchars($mt['password'] ?? 'Password') ?>" data-placement="bottom" value="">        
                </div>
                <div class="form-group form-group-type-checkbox" style="margin-bottom:8px;">
                    <label style="border-bottom:none;padding-bottom:0;font-size:12.5px;cursor:pointer;">
                        <input type="checkbox" name="rememberMe" value="1" <?= !empty($_POST['rememberMe']) ? 'checked' : '' ?>>
                        <i></i>
                        <?= ($mellonLang ?? 'tr') === 'tr' ? 'Beni hatırla' : 'Remember me' ?>
                    </label>
                </div>
                <div class="form-group form-group-type-submit">

                    <input name="submit" type="submit" class="btn btn-primary tracking" value="<?= htmlspecialchars($mt['login_btn'] ?? 'Log in') ?>" data-trackingeventname="mellon.click_on_login">        
                </div>
            </form>
            <div class="login-extra">
                <div class="login-extra-reset-password left">
                    <a href="/authentication/password-reset-request/applicationDomain/www.kingdoms.com/applicationPath/%2Fcom%2F/applicationInGame/0/applicationId/travian-ks/applicationCountryId/en/applicationInstanceId/portal-en/applicationLanguageId/en_US/applicationCookieEnabled/1?msid=<?php echo $_SESSION['mellon_msid']; ?>&msname=msid">
                        <?= htmlspecialchars($mt['forgot_password'] ?? 'Forgot password') ?>        </a>
                </div>
                <div>&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;</div>
                <div class="login-extra-create-account right">
                    <?= htmlspecialchars($mt['new_player'] ?? 'New player?') ?>        <a href="/registration/index/applicationDomain/www.kingdoms.com/applicationPath/%2Fcom%2F/applicationInGame/0/applicationId/travian-ks/applicationCountryId/en/applicationInstanceId/portal-en/applicationLanguageId/en_US/applicationCookieEnabled/1?msid=<?php echo $_SESSION['mellon_msid']; ?>&msname=msid">
                        <?= htmlspecialchars($mt['sign_up'] ?? 'Sign up') ?>        </a>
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

                    $('input[name=email], input[name=password]').ajaxValidation({formName: 'login'});
                });

            </script>

        </div> <!-- /container -->

        <!-- facebook layer -->
        <div id="fb-root"></div>

    </body>
</html>
