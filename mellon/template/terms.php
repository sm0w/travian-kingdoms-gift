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
        <style>
            body.mellon-dialog.c-account-terms {
                width: 440px;
                margin: 0 auto;
                padding: 18px 24px 20px;
                background: #f4f2ef;
                color: #463f39;
                font-family: Arial, Helvetica, sans-serif;
                box-sizing: border-box;
            }
            .c-account-terms .terms-title {
                margin: 0 0 14px;
                font-size: 20px;
                font-weight: 700;
                line-height: 1.25;
                text-align: center;
                color: #463f39;
            }
            .c-account-terms .terms-body {
                max-height: 420px;
                overflow-y: auto;
                padding-right: 6px;
                font-size: 13px;
                line-height: 1.5;
                color: #463f39;
                text-align: left;
                margin-bottom: 18px;
            }
            .c-account-terms .terms-body p {
                margin: 0 0 10px;
                text-align: left;
                color: #463f39;
                text-shadow: none;
            }
            .c-account-terms .terms-body ul {
                margin: 6px 0 12px 20px;
                padding: 0;
            }
            .c-account-terms .terms-body li {
                margin-bottom: 4px;
            }
            .c-account-terms .terms-body a {
                color: #799000;
                font-weight: 700;
                text-decoration: none;
            }
            .c-account-terms .terms-body a:hover {
                text-decoration: underline;
            }
            .c-account-terms .terms-actions {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 12px;
                padding-top: 4px;
            }
            .c-account-terms .btn-terms-cancel {
                min-width: 118px;
                padding: 10px 18px;
                border: none;
                border-radius: 3px;
                background: #8c8c8c;
                color: #ffffff;
                font-size: 13px;
                font-weight: 700;
                text-transform: uppercase;
                cursor: pointer;
            }
            .c-account-terms .btn-terms-cancel:hover {
                background: #777777;
            }
            .c-account-terms .btn-terms-accept {
                min-width: 118px;
                padding: 10px 18px;
                border: 1px solid #799000;
                border-radius: 3px;
                background: linear-gradient(180deg, #b5d600 0%, #8eb300 100%);
                color: #ffffff;
                font-size: 13px;
                font-weight: 700;
                text-transform: uppercase;
                cursor: pointer;
                text-shadow: 0 1px 1px rgba(0,0,0,0.2);
            }
            .c-account-terms .btn-terms-accept:hover {
                background: linear-gradient(180deg, #c1e300 0%, #99c000 100%);
            }
        </style>
        <script type="text/javascript">
            $(function () {
                $('body').width('440px');
                if (window.parent && window.parent.bridge) {
                    var bridge = window.parent.bridge;
                    bridge.event("loaded");
                    var body = $('body');
                    setTimeout(function () {
                        bridge.resize(body.outerWidth(true), body.outerHeight(true));
                        setTimeout(function () {
                            bridge.resize(body.outerWidth(true), body.outerHeight(true));
                        }, 300);
                    }, 30);
                }
            });
        </script>
    </head>
    <body class="mellon-dialog c-account-terms ltr">
        <div class="container" style="width:auto;padding:0;">
            <h1 class="terms-title"><?= htmlspecialchars($termsTitle) ?></h1>
            <div class="terms-body">
                <?= $termsContentHtml ?>
            </div>
            <form method="POST" action="/account/terms?msid=<?= htmlspecialchars($msid) ?>&amp;msname=msid" style="width:auto;margin:0;">
                <div class="terms-actions">
                    <button type="submit" name="terms_action" value="cancel" class="btn-terms-cancel">
                        <?= htmlspecialchars($termsCancelText) ?>
                    </button>
                    <button type="submit" name="terms_action" value="accept" class="btn-terms-accept">
                        <?= htmlspecialchars($termsAcceptText) ?>
                    </button>
                </div>
            </form>
        </div>
    </body>
</html>
