<!DOCTYPE html><html lang="<?= htmlspecialchars($mellonLang ?? 'tr') ?>">
    <head>
        <meta charset="utf-8">
        <title>Mellon - <?= htmlspecialchars($mt['reset_sent_title'] ?? 'Reset password') ?></title>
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
                bridge.event("password-reset-sent");
                bridge.event("loaded");
            });
            //-->
        </script>
    </head>

    <body class="mellon-dialog c-authentication-password-reset-request ltr">
        <div class="container" style="padding-bottom: 20px;">
            <div class="pages">
                <span>2/2</span>
            </div>
            <div class="page-header">
                <h1><?= htmlspecialchars($mt['reset_sent_title'] ?? 'Reset Request Received') ?></h1>
            </div>

            <div style="background-color: #dff0d8; border: 1px solid #d6e9c6; color: #3c763d; padding: 12px 15px; border-radius: 4px; margin-bottom: 15px; font-size: 14px; font-weight: bold;">
                <?= htmlspecialchars($mt['success_notice'] ?? 'Your request was received successfully.') ?>
            </div>

            <p class="description" style="font-size: 14px; line-height: 1.5; margin-bottom: 15px;">
                <?= htmlspecialchars($mt['reset_sent_desc'] ?? 'If this email address is registered with us, password reset instructions have been sent to your email address.') ?>
            </p>

            <p style="font-size: 13px; color: #666; margin-bottom: 20px;">
                <?= htmlspecialchars($mt['reset_sent_sub'] ?? 'Please check your inbox and spam folder.') ?>
            </p>

            <?php if (!empty($resetTokenLink)): ?>
            <div style="background:#fcf8e3;border:1px solid #faebcc;color:#8a6d3b;padding:10px 12px;border-radius:4px;margin-bottom:16px;font-size:12px;word-break:break-all;">
                <strong>Geliştirici Modu Sıfırlama Bağlantısı:</strong><br>
                <a href="<?= htmlspecialchars($resetTokenLink) ?>"><?= htmlspecialchars($resetTokenLink) ?></a>
            </div>
            <?php endif; ?>

            <div class="form-group form-group-type-submit" style="text-align: center;">
                <a href="/authentication/login?msid=<?= htmlspecialchars($_SESSION['mellon_msid'] ?? '') ?>&msname=msid" class="btn btn-primary" style="display: inline-block; padding: 9px 26px; font-size: 14px; text-decoration: none;">
                    <?= htmlspecialchars($mt['back_to_login'] ?? 'Back to login') ?>
                </a>
            </div>

            <script type="text/javascript">
                $('body').width('490px');
            </script>
        </div> <!-- /container -->

        <!-- facebook layer -->
        <div id="fb-root"></div>
    </body>
</html>
