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
    if ($u) {
        $currEmail = $u['email'];
    }
}
if (empty($u) && !empty($engine->session->data) && !empty($engine->session->data->email)) {
    $u = (array) $engine->session->data;
    $currEmail = $u['email'];
}
if (empty($u) && !empty($_GET['msid'])) {
    $msRow = query("SELECT * FROM `global_msid` WHERE `token`=? LIMIT 1;", [$_GET['msid']])->fetch(PDO::FETCH_ASSOC);
    if ($msRow && !empty($msRow['email'])) {
        $u = query("SELECT * FROM `global_user` WHERE `email`=?", [$msRow['email']])->fetch(PDO::FETCH_ASSOC);
        if ($u) {
            $currEmail = $u['email'];
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newEmail = isset($_POST['new_email']) ? trim($_POST['new_email']) : '';
    $password = isset($_POST['password']) ? $_POST['password'] : '';

    if (empty($u)) {
        $error = $mt['err_session_not_found'];
    } elseif (empty($newEmail) || !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        $error = $mt['err_invalid_email'];
    } elseif ($newEmail === $currEmail) {
        $error = $mt['err_same_email'];
    } else {
        $validPw = Account::verifyPasswordHash($password, $u['password']);
        if (!$validPw) {
            $error = $mt['err_invalid_old_pw'];
        } else {
            $exist = query("SELECT `uid` FROM `global_user` WHERE `email`=? AND `uid`!=?", [$newEmail, $u['uid']])->fetch(PDO::FETCH_ASSOC);
            if ($exist) {
                $error = $mt['err_email_taken'];
            } else {
                query("UPDATE `global_user` SET `email`=? WHERE `uid`=?", [$newEmail, $u['uid']]);
                query("UPDATE `global_avatar` SET `email`=? WHERE `email`=?", [$newEmail, $currEmail]);
                query("UPDATE `global_msid` SET `email`=? WHERE `email`=?", [$newEmail, $currEmail]);

                $servers = query("SELECT `prefix` FROM `global_server_data`")->fetchAll(PDO::FETCH_ASSOC);
                foreach ($servers as $s) {
                    query("UPDATE `{$s['prefix']}user` SET `email`=? WHERE `email`=?", [$newEmail, $currEmail]);
                }

                $_SESSION['mellon_email'] = $newEmail;
                $_SESSION['lobby_email'] = $newEmail;
                $currEmail = $newEmail;
                $success = true;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($mellonLang); ?>">
<head>
    <meta charset="utf-8">
    <title><?php echo htmlspecialchars($mt['change_email_title']); ?></title>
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
            padding: 20px 25px !important;
            background: #fff;
            font-family: 'Roboto', sans-serif;
            color: #333;
            overflow-x: hidden;
            overflow-y: auto;
        }
        .page-header h2 { margin: 0 0 15px; font-size: 20px; font-weight: bold; color: #2e3d49; border-bottom: 2px solid #5d9732; padding-bottom: 8px; }
        .form-group { margin-bottom: 12px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 6px; font-size: 13px; color: #555; }
        .form-control { width: 100% !important; box-sizing: border-box; padding: 9px 12px; border: 1px solid #ccc; border-radius: 4px; font-size: 14px; }
        .form-control:focus { border-color: #5d9732; outline: none; box-shadow: 0 0 5px rgba(93,151,50,0.4); }
        .btn-submit { background: #689f38; border: none; color: #fff; padding: 10px 20px; font-size: 14px; font-weight: bold; border-radius: 4px; cursor: pointer; }
        .btn-submit:hover { background: #558b2f; }
        .alert-error { background: #ffebee; border: 1px solid #ffcdd2; color: #c62828; padding: 10px 14px; border-radius: 4px; margin-bottom: 15px; font-size: 13px; }
        .alert-success { background: #e8f5e9; border: 1px solid #c8e6c9; color: #2e7d32; padding: 10px 14px; border-radius: 4px; margin-bottom: 15px; font-size: 13px; }
        .curr-info { background: #f5f5f5; padding: 8px 12px; border-radius: 4px; font-size: 13px; color: #666; margin-bottom: 15px; }
    </style>
    <script type="text/javascript">
        $(function () {
            if (window.parent && window.parent.bridge) {
                var bridge = window.parent.bridge;
                var notifyResize = function() {
                    bridge.resize(520, 440);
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
        <h2><?php echo htmlspecialchars($mt['change_email_title']); ?></h2>
    </div>

    <?php if ($error): ?>
        <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert-success"><?php echo htmlspecialchars($mt['change_email_success']); ?></div>
    <?php else: ?>
        <div class="curr-info">
            <?php echo htmlspecialchars($mt['current_email_info']); ?> <strong><?php echo htmlspecialchars($currEmail); ?></strong>
        </div>

        <form method="POST" action="">
            <div class="form-group">
                <label for="new_email"><?php echo htmlspecialchars($mt['new_email_label']); ?></label>
                <input type="email" id="new_email" name="new_email" class="form-control" placeholder="<?php echo htmlspecialchars($mt['new_email_placeholder']); ?>" required>
            </div>
            <div class="form-group">
                <label for="password"><?php echo htmlspecialchars($mt['account_password_label']); ?></label>
                <input type="password" id="password" name="password" class="form-control" placeholder="<?php echo htmlspecialchars($mt['account_password_placeholder']); ?>" required>
            </div>
            <div style="margin-top: 15px; text-align: right;">
                <button type="submit" class="btn-submit"><?php echo htmlspecialchars($mt['change_email_btn']); ?></button>
            </div>
        </form>
    <?php endif; ?>
</body>
</html>
