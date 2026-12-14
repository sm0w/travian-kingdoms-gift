<?php

class SancakUpdater {
    private static function rootDir(): string {
        return dirname(__DIR__);
    }

    private static function configPath(): string {
        return __DIR__ . '/updater_config.json';
    }

    private static function historyPath(): string {
        return __DIR__ . '/updater_history.json';
    }

    private static function versionPath(): string {
        return self::rootDir() . '/version.json';
    }

    public static function getConfig(): array {
        $ver = self::getLocalVersion();
        $defaults = [
            'repo' => $ver['repo'] ?? 'sm0w/travian-kingdoms-gift',
            'branch' => $ver['branch'] ?? 'main',
            'token' => '',
            'check_mode' => 'manual',      // 'manual' | 'auto'
            'install_mode' => 'manual',    // 'manual' | 'auto'
            'check_interval' => 1800,      // seconds (30 min)
            'last_checked_at' => 0,
            'last_check_result' => null,
        ];
        $path = self::configPath();
        if (file_exists($path)) {
            $data = json_decode((string)file_get_contents($path), true);
            if (is_array($data)) {
                return array_merge($defaults, $data);
            }
        }
        return $defaults;
    }

    private static function writeConfig(array $cfg): bool {
        return file_put_contents(
            self::configPath(),
            json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        ) !== false;
    }

    public static function saveConfig(
        string $repo,
        string $branch,
        string $token = '',
        string $checkMode = 'manual',
        string $installMode = 'manual',
        int $checkInterval = 1800
    ): bool {
        $cur = self::getConfig();
        $repo = preg_replace('/[^a-zA-Z0-9._\/-]/', '', trim($repo));
        $branch = preg_replace('/[^a-zA-Z0-9._\/-]/', '', trim($branch)) ?: 'main';
        $finalToken = ($token !== '') ? trim($token) : ($cur['token'] ?? '');
        $cur['repo'] = $repo ?: 'sm0w/travian-kingdoms-gift';
        $cur['branch'] = $branch;
        $cur['token'] = $finalToken;
        $cur['check_mode'] = ($checkMode === 'auto') ? 'auto' : 'manual';
        $cur['install_mode'] = ($installMode === 'auto') ? 'auto' : 'manual';
        $cur['check_interval'] = max(300, min(86400, $checkInterval));
        return self::writeConfig($cur);
    }

    public static function getHistory(): array {
        $path = self::historyPath();
        if (!file_exists($path)) return [];
        $data = json_decode((string)file_get_contents($path), true);
        return is_array($data) ? $data : [];
    }

    public static function hasAppliedCommit(string $sha): bool {
        if ($sha === '') return false;
        foreach (self::getHistory() as $row) {
            if (!empty($row['commit']) && strcasecmp((string)$row['commit'], $sha) === 0) {
                return true;
            }
        }
        return false;
    }

    private static function recordHistory(array $entry): void {
        $hist = self::getHistory();
        // Deduplicate by commit SHA
        $hist = array_values(array_filter($hist, function ($r) use ($entry) {
            return empty($r['commit']) || strcasecmp((string)$r['commit'], (string)($entry['commit'] ?? '')) !== 0;
        }));
        array_unshift($hist, $entry);
        $hist = array_slice($hist, 0, 50);
        file_put_contents(
            self::historyPath(),
            json_encode($hist, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );
    }

    public static function getLocalVersion(): array {
        $defaults = [
            'name' => 'Sancak Kingdoms',
            'version' => '1.0.0',
            'repo' => 'sm0w/travian-kingdoms-gift',
            'branch' => 'main',
            'updated_at' => '-',
            'commit' => '',
        ];
        $path = self::versionPath();
        if (file_exists($path)) {
            $d = json_decode((string)file_get_contents($path), true);
            if (is_array($d)) {
                $defaults = array_merge($defaults, $d);
            }
        }
        if (empty($defaults['commit']) && is_dir(self::rootDir() . '/.git')) {
            $out = @shell_exec('git -C ' . escapeshellarg(self::rootDir()) . ' rev-parse HEAD 2>&1');
            if ($out && preg_match('/^[0-9a-f]{40}$/i', trim($out))) {
                $defaults['commit'] = trim($out);
            }
        }
        return $defaults;
    }

    private static function githubRequest(string $url, string $token = '', bool $binary = false): array {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'error' => 'PHP cURL eklentisi aktif değil.'];
        }
        $ch = curl_init($url);
        $headers = [
            'User-Agent: Sancak-Kingdom-Updater/1.0',
            'Accept: application/vnd.github+json',
        ];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => $binary ? 120 : 15,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($body === false || $err) {
            return ['ok' => false, 'code' => $code, 'error' => $err ?: 'Bağlantı hatası'];
        }
        return ['ok' => ($code >= 200 && $code < 300), 'code' => $code, 'body' => $body];
    }

    private static function githubDownloadToFile(string $url, string $destFile, string $token = ''): array {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'code' => 0, 'error' => 'PHP cURL eklentisi aktif değil.'];
        }
        $fp = @fopen($destFile, 'wb');
        if (!$fp) {
            return ['ok' => false, 'code' => 0, 'error' => 'Geçici ZIP dosyası oluşturulamadı.'];
        }
        $ch = curl_init($url);
        $headers = [
            'User-Agent: Sancak-Kingdom-Updater/1.0',
            'Accept: application/vnd.github+json',
        ];
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        curl_setopt_array($ch, [
            CURLOPT_FILE => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        $ok = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        fclose($fp);
        if (!$ok || $err || $code < 200 || $code >= 300 || !file_exists($destFile) || filesize($destFile) < 100) {
            return ['ok' => false, 'code' => $code, 'error' => $err ?: ("HTTP {$code}")];
        }
        return ['ok' => true, 'code' => $code];
    }

    public static function checkRemoteUpdate(): array {
        $cfg = self::getConfig();
        $local = self::getLocalVersion();
        $repo = $cfg['repo'];
        $branch = $cfg['branch'];
        $url = "https://api.github.com/repos/{$repo}/commits/{$branch}";
        $res = self::githubRequest($url, $cfg['token'] ?? '');
        if (!$res['ok']) {
            $msg = "GitHub API hatası (HTTP {$res['code']}).";
            if ($res['code'] === 404 || $res['code'] === 401 || $res['code'] === 403) {
                $msg .= " Gizli (Private) repo için geçerli bir GitHub Personal Access Token girmeniz gerekir.";
            }
            $out = ['ok' => false, 'error' => $msg, 'checked_at' => time()];
            $cfg['last_checked_at'] = time();
            $cfg['last_check_result'] = $out;
            self::writeConfig($cfg);
            return $out;
        }
        $data = json_decode($res['body'], true);
        if (!is_array($data) || empty($data['sha'])) {
            return ['ok' => false, 'error' => 'GitHub yanıtı çözümlenemedi.'];
        }
        $remoteSha = $data['sha'];
        $localSha = (string)($local['commit'] ?? '');
        $alreadyLocal = ($localSha !== '' && strcasecmp($remoteSha, $localSha) === 0);
        $alreadyHist = self::hasAppliedCommit($remoteSha);
        $hasUpdate = (!$alreadyLocal && !$alreadyHist);

        $out = [
            'ok' => true,
            'local_commit' => $localSha,
            'remote_commit' => $remoteSha,
            'remote_short' => substr($remoteSha, 0, 7),
            'remote_message' => $data['commit']['message'] ?? '',
            'remote_author' => $data['commit']['author']['name'] ?? '',
            'remote_date' => $data['commit']['author']['date'] ?? '',
            'has_update' => $hasUpdate,
            'checked_at' => time(),
        ];
        $cfg['last_checked_at'] = time();
        $cfg['last_check_result'] = $out;
        self::writeConfig($cfg);
        return $out;
    }

    public static function applyUpdate(): array {
        $check = self::checkRemoteUpdate();
        if (empty($check['ok'])) {
            return $check;
        }
        if (empty($check['has_update'])) {
            return [
                'ok' => true,
                'already_up_to_date' => true,
                'copied' => 0,
                'commit' => $check['remote_short'],
                'message' => 'Sistem zaten güncel, aynı güncelleme tekrar yüklenmedi.',
            ];
        }

        $cfg = self::getConfig();
        $repo = $cfg['repo'];
        $branch = $cfg['branch'];

        if (!class_exists('ZipArchive')) {
            return ['ok' => false, 'error' => 'PHP ZipArchive eklentisi aktif değil.'];
        }
        @set_time_limit(300);

        $tmpBase = sys_get_temp_dir() . '/sancak_upd_' . time() . '_' . mt_rand(100, 999);
        @mkdir($tmpBase, 0775, true);
        $zipFile = $tmpBase . '/update.zip';

        $zipUrl = "https://api.github.com/repos/{$repo}/zipball/{$branch}";
        $dl = self::githubDownloadToFile($zipUrl, $zipFile, $cfg['token'] ?? '');
        if (empty($dl['ok'])) {
            self::rrmdir($tmpBase);
            return ['ok' => false, 'error' => 'Güncelleme paketi indirilemedi (' . ($dl['error'] ?? ('HTTP ' . ($dl['code'] ?? 0))) . ').'];
        }

        $zip = new ZipArchive();
        if ($zip->open($zipFile) !== true) {
            self::rrmdir($tmpBase);
            return ['ok' => false, 'error' => 'İndirilen ZIP paketi açılamadı.'];
        }
        $extractDir = $tmpBase . '/extracted';
        @mkdir($extractDir, 0775, true);
        $zip->extractTo($extractDir);
        $zip->close();

        $entries = array_values(array_diff(scandir($extractDir) ?: [], ['.', '..']));
        $srcRoot = (count($entries) === 1 && is_dir($extractDir . '/' . $entries[0]))
            ? ($extractDir . '/' . $entries[0])
            : $extractDir;

        $protectedPrefixes = [
            '.git',
            'config.php',
            'site_settings.json',
            'languages.json',
            'admin/updater_config.json',
            'admin/updater_history.json',
            'admin/admin_access.json',
            'lobby/uploads',
            'backups',
        ];

        $copied = 0;
        $dstRoot = self::rootDir();
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($srcRoot, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $item) {
            $relPath = str_replace('\\', '/', substr($item->getPathname(), strlen($srcRoot) + 1));
            $skip = false;
            foreach ($protectedPrefixes as $p) {
                if ($relPath === $p || strpos($relPath, $p . '/') === 0) {
                    $skip = true;
                    break;
                }
            }
            if ($skip) continue;
            $target = $dstRoot . '/' . $relPath;
            if ($item->isDir()) {
                if (!is_dir($target)) @mkdir($target, 0775, true);
            } else {
                $parent = dirname($target);
                if (!is_dir($parent)) @mkdir($parent, 0775, true);
                if (@copy($item->getPathname(), $target)) {
                    $copied++;
                }
            }
        }

        $ver = self::getLocalVersion();
        $ver['repo'] = $repo;
        $ver['branch'] = $branch;
        $ver['commit'] = $check['remote_commit'];
        $ver['updated_at'] = date('Y-m-d H:i:s');
        file_put_contents(self::versionPath(), json_encode($ver, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        self::recordHistory([
            'commit' => $check['remote_commit'],
            'short' => $check['remote_short'],
            'message' => $check['remote_message'] ?? '',
            'author' => $check['remote_author'] ?? '',
            'copied' => $copied,
            'applied_at' => date('Y-m-d H:i:s'),
            'mode' => ($cfg['install_mode'] === 'auto') ? 'auto' : 'manual',
        ]);

        // Refresh last_check_result to reflect up-to-date state
        $cfg = self::getConfig();
        $cfg['last_checked_at'] = time();
        $cfg['last_check_result'] = array_merge($check, ['has_update' => false, 'local_commit' => $check['remote_commit']]);
        self::writeConfig($cfg);

        self::rrmdir($tmpBase);
        return [
            'ok' => true,
            'already_up_to_date' => false,
            'copied' => $copied,
            'commit' => $check['remote_short'],
            'message' => $check['remote_message'] ?? '',
        ];
    }

    public static function runAutoTick(): ?array {
        $cfg = self::getConfig();
        if (($cfg['check_mode'] ?? 'manual') !== 'auto') {
            return null;
        }
        $interval = max(300, (int)($cfg['check_interval'] ?? 1800));
        $last = (int)($cfg['last_checked_at'] ?? 0);
        if ((time() - $last) < $interval) {
            return null;
        }
        $chk = self::checkRemoteUpdate();
        if (!empty($chk['ok']) && !empty($chk['has_update']) && ($cfg['install_mode'] ?? 'manual') === 'auto') {
            return self::applyUpdate();
        }
        return $chk;
    }

    private static function rrmdir(string $dir): void {
        if (!is_dir($dir)) return;
        $items = array_diff(scandir($dir) ?: [], ['.', '..']);
        foreach ($items as $item) {
            $p = $dir . '/' . $item;
            is_dir($p) ? self::rrmdir($p) : @unlink($p);
        }
        @rmdir($dir);
    }
}
