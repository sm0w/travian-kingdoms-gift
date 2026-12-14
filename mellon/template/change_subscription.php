<?php
include_once dirname(__DIR__) . '/engine/lang.php';
$error = '';
$success = false;

$currEmail = isset($_SESSION['mellon_email']) ? $_SESSION['mellon_email'] : '';
if (empty($currEmail) && isset($_SESSION['lobby_email'])) {
    $currEmail = $_SESSION['lobby_email'];
}

$u = null;
if (!empty($currEmail)) {
    $u = query("SELECT * FROM `global_user` WHERE `email`=?", [$currEmail])->fetch(PDO::FETCH_ASSOC);
} elseif (isset($_SESSION['mellon_uid'])) {
    $u = query("SELECT * FROM `global_user` WHERE `uid`=?", [$_SESSION['mellon_uid']])->fetch(PDO::FETCH_ASSOC);
}
if (empty($u) && !empty($engine->session->data) && !empty($engine->session->data->email)) {
    $u = (array) $engine->session->data;
    $currEmail = $u['email'];
}
if (empty($u) && !empty($_SERVER['REMOTE_ADDR'])) {
    $lastMsid = query("SELECT * FROM `global_msid` WHERE `ip`=? ORDER BY `id` DESC LIMIT 1;", [$_SERVER['REMOTE_ADDR']])->fetch(PDO::FETCH_ASSOC);
    if ($lastMsid) {
        $u = query("SELECT * FROM `global_user` WHERE `email`=?", [$lastMsid['email']])->fetch(PDO::FETCH_ASSOC);
        if ($u) {
            $currEmail = $u['email'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newsletter = isset($_POST['newsletter']) ? 1 : 0;

    if (empty($u)) {
        $error = $mt['err_session_not_found'];
    } else {
        query("UPDATE `global_user` SET `newsletter`=? WHERE `uid`=?", [$newsletter, $u['uid']]);
        $u['newsletter'] = $newsletter;
        $success = true;
    }
}
$isSubscribed = ($u && !empty($u['newsletter'])) ? true : false;
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($mellonLang); ?>">
<head>
    <meta charset="utf-8">
    <title><?php echo htmlspecialchars($mt['subscription_title']); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="/core-styles.css" media="screen" rel="stylesheet" type="text/css">
    <link href="/styles.css" media="screen" rel="stylesheet" type="text/css">
    <script src="/core-scripts.js" type="text/javascript"></script>
    <script src="/scripts.js" type="text/javascript"></script>
    <style>
        * { box-sizing: border-box; }
        html, body {
            width: 100% !important;
            min-height: 100% !important;
            margin: 0 !important;
            padding: 25px !important;
            background: #fff;
            font-family: 'Roboto', sans-serif;
            color: #333;
            overflow-x: hidden;
            overflow-y: auto;
        }
        .page-header h2 { margin: 0 0 15px; font-size: 20px; font-weight: bold; color: #2e3d49; border-bottom: 2px solid #5d9732; padding-bottom: 8px; }
        .form-group { margin-bottom: 16px; }
        input[type="checkbox"] {
            visibility: visible !important;
            display: inline-block !important;
            width: 18px !important;
            height: 18px !important;
            margin: 0 10px 0 0 !important;
            cursor: pointer;
            accent-color: #689f38;
        }
        .checkbox-label { display: flex; align-items: center; cursor: pointer; font-size: 14px; font-weight: 500; color: #444; }
        .btn-submit { background: #689f38; border: none; color: #fff; padding: 10px 20px; font-size: 14px; font-weight: bold; border-radius: 4px; cursor: pointer; }
        .btn-submit:hover { background: #558b2f; }
        .alert-error { background: #ffebee; border: 1px solid #ffcdd2; color: #c62828; padding: 10px 14px; border-radius: 4px; margin-bottom: 15px; font-size: 13px; }
        .alert-success { background: #e8f5e9; border: 1px solid #c8e6c9; color: #2e7d32; padding: 10px 14px; border-radius: 4px; margin-bottom: 15px; font-size: 13px; }
        .desc-text { color: #555; font-size: 13px; line-height: 1.6; margin-bottom: 20px; }
    </style>
    <script type="text/javascript">
        $(function () {
            if (window.parent && window.parent.bridge) {
                var bridge = window.parent.bridge;
                var notifyResize = function() {
                    bridge.resize(520, 360);
                };
                notifyResize();
                setTimeout(notifyResize, 100);
                setTimeout(notifyResize, 300);
                bridge.event("loaded");
                <?php if ($success): ?>
                bridge.event("changeSubscriptionDone");
                setTimeout(function() {
                    bridge.close();
                }, 1200);
                <?php endif; ?>
            }
        });
    </script>
</head>
<body>
    <div class="page-header">
        <h2><?php echo htmlspecialchars($mt['subscription_title']); ?></h2>
    </div>

    <?php if ($error): ?>
        <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert-success"><?php echo htmlspecialchars($mt['subscription_success']); ?></div>
    <?php else: ?>
        <p class="desc-text">
            <?php echo htmlspecialchars($mt['subscription_desc']); ?>
        </p>

        <form method="POST" action="">
            <div class="form-group" style="margin: 20px 0;">
                <label class="checkbox-label" style="display: flex; align-items: center; cursor: pointer; font-size: 14px; font-weight: 500; color: #333;">
                    <input type="checkbox" name="newsletter" value="1" <?php echo $isSubscribed ? 'checked' : ''; ?>>
                    <span><?php echo htmlspecialchars($mt['subscription_checkbox']); ?></span>
                </label>
            </div>
            <div style="margin-top: 30px; text-align: right;">
                <button type="submit" class="btn-submit"><?php echo htmlspecialchars($mt['save_settings_btn']); ?></button>
            </div>
        </form>
    <?php endif; ?>
</body>
</html>
