<?php

class Account {

    public static function verifyPasswordHash($plainPass, $storedHash) {
        $plainPass = (string)$plainPass;
        $storedHash = (string)$storedHash;
        if ($plainPass === '' || $storedHash === '') {
            return false;
        }
        if (strpos($storedHash, '$2y$') === 0 || strpos($storedHash, '$2a$') === 0 || strpos($storedHash, '$2b$') === 0 || strpos($storedHash, '$argon2') === 0) {
            return password_verify($plainPass, $storedHash);
        }
        $decoded = base64_decode($storedHash, true);
        if ($decoded !== false && hash_equals($decoded, $plainPass)) {
            return true;
        }
        return false;
    }

    public function check() {
        global $engine;

        if (!empty($_SESSION['mellon_msid'])) {
            $msid = query("SELECT * FROM `global_msid` WHERE `token`=?;", [$_SESSION['mellon_msid']])->fetch(PDO::FETCH_ASSOC);
            if ($msid && !empty($msid['email'])) {
                $q = query("SELECT * FROM `global_user` WHERE `email`=?;", [$msid['email']]);
                if ($q->rowCount() == 1) {
                    $u = $q->fetch(PDO::FETCH_ASSOC);
                    $engine->session->data = (object) $u;
                    $_SESSION['mellon_uid'] = $u['uid'];
                    $_SESSION['mellon_username'] = $u['username'];
                    $_SESSION['mellon_email'] = $u['email'];
                    return true;
                }
            }
            return false;
        } elseif (!empty($_SESSION['mellon_email'])) {
            $q = query("SELECT * FROM `global_user` WHERE `email`=?;", [$_SESSION['mellon_email']]);
            if ($q->rowCount() == 1) {
                $u = $q->fetch(PDO::FETCH_ASSOC);
                $engine->session->data = (object) $u;
                $_SESSION['mellon_uid'] = $u['uid'];
                $_SESSION['mellon_username'] = $u['username'];
                $_SESSION['mellon_email'] = $u['email'];
                return true;
            }
            return false;
        }
        return false;
    }

    public function Signup($email, $password, $newsletter, $term) {
        global $engine;
        $username = explode("@", $email)[0];
        $hashed = password_hash((string)$password, PASSWORD_BCRYPT);
        return query("INSERT INTO `global_user` (`username`,`email`,`password`,`timed`) VALUES (?,?,?,?);", [$username, $email, $hashed, time()]);
    }

    public function EmailValid($email) {
        global $engine;
        $q = query("SELECT * FROM `global_user` WHERE `email`=?;", array($email))->rowCount();
        if ($q == 1) {
            return true;
        } else {
            return false;
        }
    }

    public function Login($email, $pass) {
        global $engine;
        $q = query("SELECT * FROM `global_user` WHERE `email`=?;", array($email));
        $n = $q->rowCount();
        if ($n == 1) {
            $u = $q->fetch(PDO::FETCH_ASSOC);
            if (self::verifyPasswordHash($pass, $u['password'])) {
                if (strpos((string)$u['password'], '$2') !== 0 && strpos((string)$u['password'], '$argon2') !== 0) {
                    $upgraded = password_hash((string)$pass, PASSWORD_BCRYPT);
                    query("UPDATE `global_user` SET `password`=? WHERE `uid`=?;", [$upgraded, $u['uid']]);
                    $u['password'] = $upgraded;
                }
                $engine->session->data = (object) $u;
                $_SESSION['mellon_uid'] = $u['uid'];
                $_SESSION['mellon_username'] = $u['username'];
                $_SESSION['mellon_email'] = $u['email'];
                $token = $engine->database->msid($u['email']);
                $_SESSION['mellon_msid'] = $token;
                return true;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }

    public function Logout() {
        global $engine;
        unset($_SESSION['mellon_uid']);
        unset($_SESSION['mellon_username']);
        unset($_SESSION['mellon_email']);
        unset($_SESSION['mellon_msid']);
        setcookie('tk_remember', '', time() - 3600, '/', '', false, true);
    }

    public function setRememberCookie($email) {
        global $engine;
        $q = query("SELECT `uid`, `email`, `password` FROM `global_user` WHERE `email`=? LIMIT 1;", [$email]);
        $u = $q->fetch(PDO::FETCH_ASSOC);
        if (!$u) return false;
        $exp = time() + 86400 * 30;
        $sig = hash_hmac('sha256', $u['email'] . '|' . $exp . '|' . $u['password'], 'sancak_tk_remember_secret_2026');
        $val = base64_encode($u['email'] . '|' . $exp . '|' . $sig);
        setcookie('tk_remember', $val, $exp, '/', '', false, true);
        return true;
    }

    public function checkRememberCookie() {
        global $engine;
        if (empty($_COOKIE['tk_remember'])) return false;
        $raw = base64_decode($_COOKIE['tk_remember'], true);
        if (!$raw || substr_count($raw, '|') !== 2) return false;
        list($email, $exp, $sig) = explode('|', $raw, 3);
        if ((int)$exp < time()) return false;
        $u = query("SELECT * FROM `global_user` WHERE `email`=? LIMIT 1;", [$email])->fetch(PDO::FETCH_ASSOC);
        if (!$u) return false;
        $expected = hash_hmac('sha256', $u['email'] . '|' . $exp . '|' . $u['password'], 'sancak_tk_remember_secret_2026');
        if (!hash_equals($expected, $sig)) return false;
        $engine->session->data = (object) $u;
        $_SESSION['mellon_uid'] = $u['uid'];
        $_SESSION['mellon_username'] = $u['username'];
        $_SESSION['mellon_email'] = $u['email'];
        $token = $engine->database->msid($u['email']);
        $_SESSION['mellon_msid'] = $token;
        return true;
    }

    public function SocialLoginOrSignup($provider, $providerUid, $email, $displayName = '') {
        global $engine;
        $email = trim((string)$email);
        if ($email === '') {
            $email = preg_replace('/[^a-zA-Z0-9._-]/', '', $provider . '_' . $providerUid) . '@' . $provider . '.oauth.local';
        }
        $u = query("SELECT * FROM `global_user` WHERE `email`=? LIMIT 1;", [$email])->fetch(PDO::FETCH_ASSOC);
        $mode = 'login';
        if (!$u) {
            $baseName = trim((string)$displayName);
            if ($baseName === '') {
                $baseName = explode('@', $email)[0];
            }
            $baseName = preg_replace('/[^a-zA-Z0-9_\-]/', '', $baseName);
            if ($baseName === '') $baseName = $provider . '_user';
            $randPass = base64_encode(bin2hex(random_bytes(16)));
            query("INSERT INTO `global_user` (`username`,`email`,`password`,`timed`) VALUES (?,?,?,?);", [$baseName, $email, $randPass, time()]);
            $u = query("SELECT * FROM `global_user` WHERE `email`=? LIMIT 1;", [$email])->fetch(PDO::FETCH_ASSOC);
            $mode = 'signup';
        }
        if ($u) {
            $engine->session->data = (object) $u;
            $_SESSION['mellon_uid'] = $u['uid'];
            $_SESSION['mellon_username'] = $u['username'];
            $_SESSION['mellon_email'] = $u['email'];
            $token = $engine->database->msid($u['email']);
            $_SESSION['mellon_msid'] = $token;
            return $mode;
        }
        return false;
    }

    public function WSignup($world) {
        global $engine;
        if (query("SELECT * FROM `" . $engine->server->prefix . "first_play` WHERE `email`=?", array($_SESSION['mellon_email']))->rowCount() == 0) {
            $sql = "INSERT INTO `" . $engine->server->prefix . "first_play` (`email`,`step`) VALUE (?,?);";
            $array = array($_SESSION['mellon_email'], 0);
            if (query($sql, $array)) {
                return true;
            } else {
                return false;
            }
        } else {
            return true;
        }
    }

}

?>
