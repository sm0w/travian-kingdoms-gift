<?php

class Setting {

    public $data = null;

    public function getAll($uid = null, $head = false) {
        global $engine;
        if (is_bool($uid)) {
            $head = $uid;
            $uid = null;
        }
        if ($uid === null) {
            $uid = $_SESSION[$engine->server->prefix . 'uid'] ?? null;
        }
        $isValidUid = ($uid !== null && $uid !== '' && is_numeric($uid) && (int)$uid > 0);
        $return = null;
        if ($isValidUid) {
            $return = query("SELECT * FROM `{$engine->server->prefix}setting` WHERE `uid`=?;", array($uid))->fetch(PDO::FETCH_ASSOC);
            if (!$return) {
                $initLang = tk_resolve_lang($engine->server->prefix, defined('LANGUAGE') ? LANGUAGE : 'tr');
                query("INSERT INTO `{$engine->server->prefix}setting` (`uid`, `lang`, `notpadsVisible`, `WelcomeScreen`, `HelpNotifications`) VALUES (?, ?, 0, 1, 1);", [$uid, $initLang]);
                $return = query("SELECT * FROM `{$engine->server->prefix}setting` WHERE `uid`=?;", array($uid))->fetch(PDO::FETCH_ASSOC);
            }
        }
        if (!$return) {
            $return = [
                'uid' => $uid,
                'notpadsVisible' => 0,
                'TabNotifications' => 1,
                'HelpNotifications' => 1,
                'WelcomeScreen' => 1,
                'disableAnimations' => 0,
                'muteAll' => 0,
                'timeFormat' => 0,
                'timeZone' => '1.00',
                'timeType' => 0,
                'timeZoneSwitcher' => 0,
                'disableVisualEffects' => 0,
                'premiumConfirmation' => 2,
                'onlineStatusFilter' => 0,
                'attacksFilter' => 2,
                'mapFilter' => -1,
                'musicVolume' => 0,
                'soundVolume' => 0,
                'uiSoundVolume' => 50,
            ];
        }
        $return['playerId'] = $return['uid'];
        if ($return['TabNotifications'] == "1") {
            $return['enableTabNotifications'] = true;
            $return['disableTabNotifications'] = false;
        } else {
            $return['enableTabNotifications'] = false;
            $return['disableTabNotifications'] = true;
        }
        if ($return['HelpNotifications'] == "1") {
            $return['enableHelpNotifications'] = true;
            $return['disableHelpNotifications'] = false;
        } else {
            $return['enableHelpNotifications'] = false;
            $return['disableHelpNotifications'] = true;
        }
        if ($return['WelcomeScreen'] === "1" || $return['WelcomeScreen'] === 1 || !isset($return['WelcomeScreen'])) {
            $return['enableWelcomeScreen'] = true;
            $return['disableWelcomeScreen'] = false;
        } else {
            $return['enableWelcomeScreen'] = false;
            $return['disableWelcomeScreen'] = true;
        }

        $return['disableAnimations'] = (!empty($return['disableAnimations']) && $return['disableAnimations'] !== '0' && $return['disableAnimations'] !== 0) ? true : false;
        $return['muteAll'] = (!empty($return['muteAll']) && $return['muteAll'] !== '0' && $return['muteAll'] !== 0) ? true : false;
        $return['notpadsVisible'] = (!empty($return['notpadsVisible']) && $return['notpadsVisible'] !== '0' && $return['notpadsVisible'] !== 0) ? true : false;
        $return['timeFormat'] = isset($return['timeFormat']) ? (int)$return['timeFormat'] : 0;
        $return['timeType'] = isset($return['timeType']) ? (int)$return['timeType'] : 0;
        $return['timeZoneSwitcher'] = isset($return['timeZoneSwitcher']) ? (int)$return['timeZoneSwitcher'] : 0;
        $return['timeZone'] = number_format((float)($return['timeZone'] ?? 1), 2, '.', '');
        $return['disableVisualEffects'] = isset($return['disableVisualEffects']) ? (int)$return['disableVisualEffects'] : 0;
        $return['premiumConfirmation'] = isset($return['premiumConfirmation']) ? (int)$return['premiumConfirmation'] : 2;
        $return['onlineStatusFilter'] = isset($return['onlineStatusFilter']) ? (int)$return['onlineStatusFilter'] : 0;
        $return['attacksFilter'] = isset($return['attacksFilter']) ? (int)$return['attacksFilter'] : 2;
        $return['mapFilter'] = isset($return['mapFilter']) ? (int)$return['mapFilter'] : -1;
        $return['musicVolume'] = isset($return['musicVolume']) ? (int)$return['musicVolume'] : 0;
        $return['soundVolume'] = isset($return['soundVolume']) ? (int)$return['soundVolume'] : 0;
        $return['uiSoundVolume'] = isset($return['uiSoundVolume']) ? (int)$return['uiSoundVolume'] : 50;

        if (empty($return['lang'])) {
            $return['lang'] = tk_resolve_lang($engine->server->prefix, defined('LANGUAGE') ? LANGUAGE : 'tr');
        }

        unset($return['WelcomeScreen']);
        unset($return['TabNotifications']);
        unset($return['HelpNotifications']);
        unset($return['email']);
        unset($return['uid']);
        unset($return['id']);
        $this->data = $return;
        if ($head) {
            return [
                "name" => "Settings:" . $uid,
                "data" => $return,
            ];
        } else {
            return $return;
        }
    }

    public function change($params) {
        global $engine;
        $uid = $_SESSION[$engine->server->prefix . 'uid'] ?? null;
        if (!$uid || !is_array($params)) return;
        $check = query("SELECT id FROM `{$engine->server->prefix}setting` WHERE `uid`=?;", [$uid])->fetch(PDO::FETCH_ASSOC);
        if (!$check) {
            $initLang = tk_resolve_lang($engine->server->prefix, defined('LANGUAGE') ? LANGUAGE : 'tr');
            query("INSERT INTO `{$engine->server->prefix}setting` (`uid`, `lang`, `notpadsVisible`, `WelcomeScreen`, `HelpNotifications`) VALUES (?, ?, 0, 1, 1);", [$uid, $initLang]);
        }
        $validColumns = [
            'attacksFilter', 'disableAnimations', 'disableVisualEffects', 'HelpNotifications', 'TabNotifications',
            'extendedSimulator', 'lang', 'mapFilter', 'musicVolume', 'muteAll', 'notpadsVisible',
            'onlineStatusFilter', 'premiumConfirmation', 'soundVolume', 'timeFormat', 'timeType', 'timeZone',
            'timeZoneSwitcher', 'uiSoundVolume', 'WelcomeScreen', 'email'
        ];
        $updates = [];
        $values = [];
        foreach ($params as $k => $v) {
            $key = $k;
            $val = $v;
            if ($k == 'enableTabNotifications' || $k == 'disableTabNotifications') {
                $key = 'TabNotifications';
                $val = ($k == 'enableTabNotifications') ? ($v ? 1 : 0) : ($v ? 0 : 1);
            } elseif ($k == 'enableHelpNotifications' || $k == 'disableHelpNotifications') {
                $key = 'HelpNotifications';
                $val = ($k == 'enableHelpNotifications') ? ($v ? 1 : 0) : ($v ? 0 : 1);
            } elseif ($k == 'enableWelcomeScreen' || $k == 'disableWelcomeScreen') {
                $key = 'WelcomeScreen';
                $val = ($k == 'enableWelcomeScreen') ? ($v ? 1 : 0) : ($v ? 0 : 1);
            } elseif ($k == 'notpadsVisible' || $k == 'disableAnimations' || $k == 'muteAll') {
                $val = ($v === true || $v === 1 || $v === '1' || $v === 'true') ? 1 : 0;
            } elseif ($k == 'timeZone') {
                $val = number_format((float)$v, 2, '.', '');
            } elseif ($k == 'timeType' || $k == 'timeZoneSwitcher' || $k == 'timeFormat' || $k == 'disableVisualEffects') {
                $val = (int)$v;
            } elseif ($k == 'lang' && is_string($v) && $v !== '') {
                $val = strtolower(trim($v));
                if (preg_match('/^[a-z]{2,5}$/', $val)) {
                    tk_set_lang_cookies($val, $engine->server->prefix);
                } else {
                    continue;
                }
            }
            if (in_array($key, $validColumns, true)) {
                $updates[] = "`{$key}`=?";
                $values[] = is_bool($val) ? ($val ? 1 : 0) : $val;
            }
        }
        if (!empty($updates)) {
            $sql = "UPDATE `{$engine->server->prefix}setting` SET " . implode(', ', $updates) . " WHERE `uid`=?;";
            $values[] = $uid;
            query($sql, $values);
        }
    }

}
