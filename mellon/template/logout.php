<?php
include_once dirname(__DIR__) . '/engine/lang.php';

$langCountryMap = [
    'tr' => ['country' => 'tr', 'instance' => 'portal-tr', 'lang' => 'tr_TR'],
    'de' => ['country' => 'de', 'instance' => 'portal-de', 'lang' => 'de_DE'],
    'ru' => ['country' => 'ru', 'instance' => 'portal-ru', 'lang' => 'ru_RU'],
    'th' => ['country' => 'th', 'instance' => 'portal-th', 'lang' => 'th_TH'],
    'en' => ['country' => 'us', 'instance' => 'portal-us', 'lang' => 'en_US'],
];

$activeLang = $mellonLang ?? 'tr';
$mapping = $langCountryMap[$activeLang] ?? $langCountryMap['en'];
$countryCode = $mapping['country'];
$instanceCode = $mapping['instance'];
$fullLangCode = $mapping['lang'];
$msidVal = htmlspecialchars($_SESSION['mellon_msid'] ?? ($_GET['msid'] ?? ''));
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($activeLang); ?>">
    <head>
        <meta charset="utf-8">
        <title>Mellon - <?php echo htmlspecialchars($mt['logout_success'] ?? 'Logout'); ?></title>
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
                bridge.setCookie("msid", "<?php echo $msidVal; ?>", {"expires": 14});
            });
            //-->
        </script>
        <script type="text/javascript">
            //<!--

            $(function () {
                // Internal logout template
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
                bridge.event("login-repeat");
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
                $.fn.ajaxValidation.defaults.url = "/ajax/form-validate?msid=<?php echo $msidVal; ?>&msname=msid";
            });
        </script>
    </head>

    <body class="mellon-dialog c-authentication-login-repeat ltr">
        <div class="container"><div class="page-header-logout">
                <div class="row">
                    <h1><?php echo htmlspecialchars($mt['logout_success']); ?></h1>
                </div>
                <div class="row">
                    <p class="alert alert-success"><?php echo htmlspecialchars($mt['logout_desc']); ?></p>
                </div>
            </div>

            <div class="logout-btn-wrapper">
                <div class="form-group form-group-type-submit">
                    <form class="form-horizontal" method="get"
                          action="/authentication/login/applicationInstanceId/<?php echo $instanceCode; ?>/applicationLanguageId/<?php echo $fullLangCode; ?>/applicationCountryId/<?php echo $countryCode; ?>/applicationId/travian-ks?msid=<?php echo $msidVal; ?>&msname=msid">
                        <input type="submit" class="btn btn-primary" value="<?php echo htmlspecialchars($mt['login_btn']); ?>">
                    </form>
                </div>
            </div>

            <script type="text/javascript">
                $('body').width('386px');
            </script>
        </div> <!-- /container -->
    </body>
</html>
