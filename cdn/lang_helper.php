<?php

if (!function_exists('tk_cdn_lang_dir')) {
    function tk_cdn_lang_dir() {
        return __DIR__ . '/0.120.30/lang';
    }

    function tk_cookie_domain() {
        global $domain;
        $host = isset($_SERVER['HTTP_HOST']) ? strtolower(explode(':', $_SERVER['HTTP_HOST'])[0]) : '';
        if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP)) {
            return '';
        }
        $cfgDomain = (!empty($domain) && is_string($domain)) ? strtolower(ltrim(trim($domain), '.')) : '';
        if ($cfgDomain !== '' && ($host === $cfgDomain || substr($host, -(strlen($cfgDomain) + 1)) === '.' . $cfgDomain)) {
            return '.' . $cfgDomain;
        }
        if (stripos($host, 'localtest.me') !== false) {
            return '.localtest.me';
        }
        if (stripos($host, 't5.ph') !== false) {
            return '.t5.ph';
        }
        return '';
    }

    function tk_set_lang_cookies($langCode, $serverPrefix = '') {
        if (PHP_SAPI === 'cli' || headers_sent()) {
            return;
        }
        $langCode = strtolower(trim((string)$langCode));
        if (!preg_match('/^[a-z]{2,5}$/', $langCode)) {
            return;
        }
        $cookieDomain = tk_cookie_domain();
        $exp = time() + 86400 * 365;
        $names = ['lobby_lang', 'language', 'lang'];
        if ($serverPrefix !== '') {
            $names[] = $serverPrefix . 'lang';
        }
        $names = array_values(array_unique($names));
        foreach ($names as $cname) {
            if ($cookieDomain !== '') {
                @setcookie($cname, '', time() - 3600, '/');
                @setcookie($cname, $langCode, $exp, '/', $cookieDomain);
            } else {
                @setcookie($cname, $langCode, $exp, '/');
            }
            $_COOKIE[$cname] = $langCode;
        }
    }

    function tk_resolve_lang($prefix = 's1_', $fallback = 'tr') {
        $candidates = [];
        if ($prefix !== '' && !empty($_COOKIE[$prefix . 'lang'])) {
            $candidates[] = $_COOKIE[$prefix . 'lang'];
        }
        foreach (['s1_lang', 'lobby_lang', 'language', 'lang'] as $ck) {
            if (!empty($_COOKIE[$ck])) {
                $candidates[] = $_COOKIE[$ck];
            }
        }
        if (defined('LANGUAGE')) {
            $candidates[] = LANGUAGE;
        }
        $candidates[] = $fallback;

        foreach ($candidates as $raw) {
            $code = strtolower(trim((string)$raw));
            if (preg_match('/^[a-z]{2,5}$/', $code)) {
                return $code;
            }
        }
        return 'tr';
    }

    function tk_decode_js_literal($escaped, $quoteChar = '"') {
        if ($quoteChar === "'") {
            // Normalize single-quoted JS literal into JSON string safely
            $escaped = str_replace(["\\'", '"'], ["'", '\\"'], $escaped);
        }
        $decoded = json_decode('"' . $escaped . '"');
        if (is_string($decoded)) {
            return $decoded;
        }
        return stripcslashes($escaped);
    }

    function tk_parse_cdn_lang($langCode, $forceReload = false) {
        static $memCache = [];
        $langCode = strtolower(trim((string)$langCode));
        if (!preg_match('/^[a-z]{2,5}$/', $langCode)) {
            $langCode = 'en';
        }
        if (!$forceReload && isset($memCache[$langCode])) {
            return $memCache[$langCode];
        }

        $jsPath = tk_cdn_lang_dir() . '/' . $langCode . '.js';
        if (!file_exists($jsPath)) {
            if ($langCode !== 'en' && file_exists(tk_cdn_lang_dir() . '/en.js')) {
                return tk_parse_cdn_lang('en', $forceReload);
            }
            return [];
        }

        $mtime = @filemtime($jsPath) ?: 0;
        $cachePath = rtrim(sys_get_temp_dir(), '/\\') . '/tk_lang_' . md5($jsPath) . '.json';
        if (!$forceReload && file_exists($cachePath) && (@filemtime($cachePath) ?: 0) >= $mtime) {
            $cached = @json_decode((string)@file_get_contents($cachePath), true);
            if (is_array($cached)) {
                $memCache[$langCode] = $cached;
                return $cached;
            }
        }

        $content = @file_get_contents($jsPath);
        if ($content === false || $content === '') {
            return [];
        }

        $map = [];
        $pattern = '/Travian\.txt(?:\[\s*(?:"([^"\\\\]+)"|\'([^\'\\\\]+)\')\s*\]|\.([a-zA-Z0-9_]+))\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\')/s';
        if (preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $k = $m[1] !== '' ? $m[1] : ($m[2] !== '' ? $m[2] : $m[3]);
                if ($k === '') continue;
                if (isset($m[5]) && $m[5] !== '') {
                    $map[$k] = tk_decode_js_literal($m[5], "'");
                } else {
                    $map[$k] = tk_decode_js_literal($m[4] ?? '', '"');
                }
            }
        }

        @file_put_contents($cachePath, json_encode($map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $memCache[$langCode] = $map;
        return $map;
    }

    function tk_t($key, $fallback = '', $lang = null, $params = []) {
        global $engine;
        if ($lang === null || $lang === '') {
            $pfx = (isset($engine->server->prefix) && is_string($engine->server->prefix)) ? $engine->server->prefix : 's1_';
            $lang = tk_resolve_lang($pfx);
        }
        $dict = tk_parse_cdn_lang($lang);
        if (isset($dict[$key]) && $dict[$key] !== '') {
            $val = $dict[$key];
        } else {
            $enDict = ($lang !== 'en') ? tk_parse_cdn_lang('en') : [];
            if (isset($enDict[$key]) && $enDict[$key] !== '') {
                $val = $enDict[$key];
            } else {
                $val = ($fallback !== '') ? $fallback : $key;
            }
        }
        if (!empty($params) && is_array($params)) {
            foreach ($params as $pk => $pv) {
                $val = str_replace('{{' . $pk . '}}', (string)$pv, $val);
            }
        }
        return $val;
    }

    function tk_set_cdn_lang_entries($langCode, array $entries, $syncLegacy = true) {
        $langCode = strtolower(trim((string)$langCode));
        if (!preg_match('/^[a-z]{2,5}$/', $langCode) || empty($entries)) {
            return false;
        }
        $jsPath = tk_cdn_lang_dir() . '/' . $langCode . '.js';
        if (!file_exists($jsPath)) {
            $enPath = tk_cdn_lang_dir() . '/en.js';
            if (file_exists($enPath)) {
                @copy($enPath, $jsPath);
            } else {
                @file_put_contents($jsPath, "window.Travian=window.Travian||{};Travian.txt=Travian.txt||{};\n");
            }
        }

        $content = (string)@file_get_contents($jsPath);
        foreach ($entries as $key => $val) {
            $key = trim((string)$key);
            if ($key === '' || !preg_match('/^[a-zA-Z0-9_.-]+$/', $key)) {
                continue;
            }
            $encodedVal = json_encode((string)$val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $newAssign = 'Travian.txt[' . json_encode($key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ']=' . $encodedVal . ';';

            $qKey = preg_quote($key, '/');
            $replaceRegex = '/Travian\.txt(?:\[\s*(?:"' . $qKey . '"|\'' . $qKey . '\')\s*\]|\.' . $qKey . ')\s*=\s*(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')\s*;?/';
            if (preg_match($replaceRegex, $content)) {
                $content = preg_replace($replaceRegex, '', $content);
            }
            $content = rtrim($content, "\r\n") . "\n" . $newAssign;
        }
        $content .= "\n";
        $ok = (@file_put_contents($jsPath, $content) !== false);

        if ($ok && $syncLegacy) {
            $legacyPath = __DIR__ . '/0.66/lang/' . $langCode . '.js';
            if (file_exists($legacyPath)) {
                $lContent = (string)@file_get_contents($legacyPath);
                foreach ($entries as $key => $val) {
                    $key = trim((string)$key);
                    if ($key === '' || !preg_match('/^[a-zA-Z0-9_.-]+$/', $key)) continue;
                    $encodedVal = json_encode((string)$val, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $newAssign = 'Travian.txt[' . json_encode($key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ']=' . $encodedVal . ';';
                    $qKey = preg_quote($key, '/');
                    $replaceRegex = '/Travian\.txt(?:\[\s*(?:"' . $qKey . '"|\'' . $qKey . '\')\s*\]|\.' . $qKey . ')\s*=\s*(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')\s*;?/';
                    if (preg_match($replaceRegex, $lContent)) {
                        $lContent = preg_replace($replaceRegex, '', $lContent);
                    }
                    $lContent = rtrim($lContent, "\r\n") . "\n" . $newAssign;
                }
                @file_put_contents($legacyPath, $lContent . "\n");
            }
        }

        // Refresh cache immediately
        @unlink(rtrim(sys_get_temp_dir(), '/\\') . '/tk_lang_' . md5($jsPath) . '.json');
        tk_parse_cdn_lang($langCode, true);
        return $ok;
    }

    function tk_delete_cdn_lang_key($langCode, $key) {
        $langCode = strtolower(trim((string)$langCode));
        $key = trim((string)$key);
        if (!preg_match('/^[a-z]{2,5}$/', $langCode) || $key === '' || !preg_match('/^[a-zA-Z0-9_.-]+$/', $key)) {
            return false;
        }
        $jsPath = tk_cdn_lang_dir() . '/' . $langCode . '.js';
        if (!file_exists($jsPath)) {
            return false;
        }
        $content = (string)@file_get_contents($jsPath);
        $qKey = preg_quote($key, '/');
        $replaceRegex = '/Travian\.txt(?:\[\s*(?:"' . $qKey . '"|\'' . $qKey . '\')\s*\]|\.' . $qKey . ')\s*=\s*(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\')\s*;?/';
        $newContent = preg_replace($replaceRegex, '', $content);
        if ($newContent !== null && $newContent !== $content) {
            @file_put_contents($jsPath, rtrim($newContent, "\r\n") . "\n");
            @unlink(rtrim(sys_get_temp_dir(), '/\\') . '/tk_lang_' . md5($jsPath) . '.json');
            tk_parse_cdn_lang($langCode, true);
            return true;
        }
        return false;
    }
}
