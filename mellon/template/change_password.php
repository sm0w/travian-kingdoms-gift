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
    $oldPw = isset($_POST['old_password']) ? $_POST['old_password'] : '';
    $newPw = isset($_POST['new_password']) ? $_POST['new_password'] : '';
    $confirmPw = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

    if (empty($u)) {
        $error = $mt['err_session_not_found'];
    } elseif (empty($oldPw) || empty($newPw)) {
        $error = $mt['err_fill_all_fields'];
    } else {
        $validOld = Account::verifyPasswordHash($oldPw, $u['password']);
        if (!$validOld) {
            $error = $mt['err_invalid_old_pw'];
        } elseif (strlen($newPw) < 4) {
            $error = $mt['err_short_new_pw'];
        } elseif ($newPw !== $confirmPw) {
            $error = $mt['err_pw_mismatch'];
        } else {
            $hashedNew = password_hash($newPw, PASSWORD_BCRYPT);
            query("UPDATE `global_user` SET `password`=? WHERE `uid`=?", [$hashedNew, $u['uid']]);
            $success = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($mellonLang); ?>">
<head>
    <meta charset="utf-8">
    <title><?php echo htmlspecialchars($mt['change_password_title']); ?></title>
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
    </style>
    <script type="text/javascript">
        $(function () {
            if (window.parent && window.parent.bridge) {
                var bridge = window.parent.bridge;
                var notifyResize = function() {
                    bridge.resize(520, 480);
                };
                notifyResize();
                setTimeout(notifyResize, 100);
                setTimeout(notifyResize, 300);
                bridge.event("loaded");
                <?php if ($success): ?>
                setTimeout(function() {
                    bridge.event("changePasswordDone");
                }, 1200);
                <?php endif; ?>
            }
        });
    </script>
</head>
<body>
    <div class="page-header">
        <h2><?php echo htmlspecialchars($mt['change_password_title']); ?></h2>
    </div>

    <?php if ($error): ?>
        <div class="alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert-success"><?php echo htmlspecialchars($mt['change_password_success']); ?></div>
    <?php else: ?>
        <form method="POST" action="">
            <div class="form-group">
                <label for="old_password"><?php echo htmlspecialchars($mt['current_password_label']); ?></label>
                <input type="password" id="old_password" name="old_password" class="form-control" placeholder="<?php echo htmlspecialchars($mt['current_password_placeholder']); ?>" required>
            </div>
            <div class="form-group">
                <label for="new_password"><?php echo htmlspecialchars($mt['new_password_label']); ?></label>
                <input type="password" id="new_password" name="new_password" class="form-control" placeholder="<?php echo htmlspecialchars($mt['new_password_placeholder']); ?>" required>
            </div>
            <div class="form-group">
                <label for="confirm_password"><?php echo htmlspecialchars($mt['confirm_password_label']); ?></label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="<?php echo htmlspecialchars($mt['confirm_password_placeholder']); ?>" required>
            </div>
            <div style="margin-top: 15px; text-align: right;">
                <button type="submit" class="btn-submit"><?php echo htmlspecialchars($mt['change_password_btn']); ?></button>
            </div>
        </form>
    <?php endif; ?>
</body>
</html>
