<?php

/*
 * Develop by Phumin Chanthalert from Thailand
 * Facebook : http://fb.com/phoomin2012
 * Tel. : 091-8585234 (Thai mobile)
 * Copy Rigth © Phumin Chanthalert.
 */
@session_start();
date_default_timezone_set('Asia/Bangkok');
define('PREFIX', 'admin_');
include_once(dirname(__FILE__) . "/../../config.php");
include_once(dirname(__FILE__) . "/database.php");
include_once(dirname(__FILE__) . "/essentials.php");
include_once(dirname(__FILE__) . "/oasis.php");
include_once(dirname(__FILE__) . "/session.php");
include_once(dirname(__FILE__) . "/unit.php");
include_once(dirname(__FILE__) . "/village.php");
include_once(dirname(__FILE__) . "/world.php");

$engine = (object) array(
            "sql" => new PDO("mysql:host=" . SQL_HOST . "; dbname=" . SQL_DATB . ";", SQL_USER, SQL_PASS),
            "error" => (object) array(
                "sql" => null
            ),
            "server" => null,
            "session" => new Session(),
            "database" => new Database(),
            "world" => new World(),
            "unit" => new Unit(),
            "oasis" => new Oasis(),
            "math" => new Field_calculate(),
);
$engine->sql->exec("SET CHARACTER SET utf8");
$engine->sql->exec("SET character_set_results=utf8");
$engine->sql->exec("SET character_set_client=utf8");
$engine->sql->exec("SET character_set_connection=utf8");
$engine->sql->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

if (!function_exists('tk_server_flag_options')) {
    function tk_server_flag_options() {
        return [
            'en' => ['label' => 'Uluslararası (COM / EN)', 'emoji' => '🌐', 'region' => 'international'],
            'tr' => ['label' => 'Türkiye (TR)', 'emoji' => '🇹🇷', 'region' => 'turkey'],
            'de' => ['label' => 'Almanya (DE)', 'emoji' => '🇩🇪', 'region' => 'europe'],
            'us' => ['label' => 'Amerika (US)', 'emoji' => '🇺🇸', 'region' => 'america'],
            'fr' => ['label' => 'Fransa (FR)', 'emoji' => '🇫🇷', 'region' => 'europe'],
            'es' => ['label' => 'İspanya (ES)', 'emoji' => '🇪🇸', 'region' => 'europe'],
            'it' => ['label' => 'İtalya (IT)', 'emoji' => '🇮🇹', 'region' => 'europe'],
            'pt' => ['label' => 'Portekiz (PT)', 'emoji' => '🇵🇹', 'region' => 'europe'],
            'nl' => ['label' => 'Hollanda (NL)', 'emoji' => '🇳🇱', 'region' => 'europe'],
            'pl' => ['label' => 'Polonya (PL)', 'emoji' => '🇵🇱', 'region' => 'europe'],
            'ru' => ['label' => 'Rusya (RU)', 'emoji' => '🇷🇺', 'region' => 'russia'],
            'cz' => ['label' => 'Çekya (CZ)', 'emoji' => '🇨🇿', 'region' => 'europe'],
            'hu' => ['label' => 'Macaristan (HU)', 'emoji' => '🇭🇺', 'region' => 'europe'],
            'dk' => ['label' => 'Danimarka (DK)', 'emoji' => '🇩🇰', 'region' => 'europe'],
            'no' => ['label' => 'Norveç (NO)', 'emoji' => '🇳🇴', 'region' => 'europe'],
            'se' => ['label' => 'İsveç (SE)', 'emoji' => '🇸🇪', 'region' => 'europe'],
            'fi' => ['label' => 'Finlandiya (FI)', 'emoji' => '🇫🇮', 'region' => 'europe'],
            'ae' => ['label' => 'Arapça / BAE (AE)', 'emoji' => '🇦🇪', 'region' => 'arabia'],
        ];
    }

    function tk_normalize_server_country($code, $fallback = 'en') {
        $code = strtolower(trim((string)$code));
        $opts = tk_server_flag_options();
        return isset($opts[$code]) ? $code : $fallback;
    }

    function tk_default_region_for_country($code) {
        $opts = tk_server_flag_options();
        $code = tk_normalize_server_country($code);
        return $opts[$code]['region'] ?? 'international';
    }

    function tk_ensure_server_country_columns($pdo) {
        static $done = false;
        if ($done || !$pdo) return;
        $done = true;
        try {
            $cols = $pdo->query("SHOW COLUMNS FROM `global_server_data`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('country', $cols, true)) {
                $pdo->exec("ALTER TABLE `global_server_data` ADD COLUMN `country` VARCHAR(10) NOT NULL DEFAULT 'en' AFTER `tag`");
            }
            if (!in_array('region', $cols, true)) {
                $pdo->exec("ALTER TABLE `global_server_data` ADD COLUMN `region` VARCHAR(32) NOT NULL DEFAULT 'international' AFTER `country`");
            }
        } catch (Throwable $e) {}
    }
}
