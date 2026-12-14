<?php

/*
 * Develop by Phumin Chanthalert from Thailand
 * Facebook : http://fb.com/phoomin2012
 * Tel. : 091-8585234 (Thai mobile)
 * Copy Rigth © Phumin Chanthalert.
 */
if (empty($sessionAlreadyLoaded) && session_status() === PHP_SESSION_NONE) {
    @session_start();
}
if (!defined('SERVER_TAG')) {
    define('SERVER_TAG', 'Dünya');
}
date_default_timezone_set('Asia/Bangkok');
include_once(dirname(__FILE__) . "/../../../config.php");

if (!class_exists('EngineContainer')) {
    class EngineContainer {
        private static $lazyMap = [
            'kingdom'      => ['file' => 'kingdom.php',      'class' => 'Kingdom'],
            'cache'        => ['file' => 'cache.php',        'class' => 'Cache'],
            'session'      => ['file' => 'session.php',      'class' => 'Session'],
            'database'     => ['file' => 'database.php',     'class' => 'Database'],
            'account'      => ['file' => 'account.php',      'class' => 'Account'],
            'world'        => ['file' => 'world.php',        'class' => 'World'],
            'unit'         => ['file' => 'unit.php',         'class' => 'Unit',     'deps' => ['data/unitdata.php']],
            'oasis'        => ['file' => 'oasis.php',        'class' => 'Oasis'],
            'battle'       => ['file' => 'battle.php',       'class' => 'Battle',   'deps' => ['data/unitdata.php', 'data/buidata.php']],
            'building'     => ['file' => 'building.php',     'class' => 'Building', 'deps' => ['data/buidata.php', 'data/resdata.php']],
            'ranking'      => ['file' => 'ranking.php',      'class' => 'Ranking'],
            'setting'      => ['file' => 'setting.php',      'class' => 'Setting'],
            'item'         => ['file' => 'item.php',         'class' => 'Item',     'deps' => ['data/hero_full.php']],
            'market'       => ['file' => 'market.php',       'class' => 'Market'],
            'report'       => ['file' => 'report.php',       'class' => 'Report'],
            'quest'        => ['file' => 'quest.php',        'class' => 'Quest'],
            'celebrate'    => ['file' => 'celebrate.php',    'class' => 'Celebrate'],
            'page'         => ['file' => 'page.php',         'class' => 'Page'],
            'notification' => ['file' => 'notification.php', 'class' => 'Notification'],
            'tech'         => ['file' => 'technology.php',   'class' => 'Technology', 'deps' => ['data/unitdata.php']],
            'move'         => ['file' => 'movement.php',     'class' => 'Movement'],
            'auction'      => ['file' => 'auction.php',      'class' => 'Auction'],
            'botAi'        => ['file' => 'bot_ai.php',       'class' => 'BotAI'],
            'village'      => ['file' => 'village.php',      'class' => 'Village',  'deps' => ['data/buidata.php', 'data/cpdata.php']],
            'hero'         => ['file' => 'hero.php',         'class' => 'Hero',     'deps' => ['data/hero_full.php']],
            'gen'          => ['file' => 'generater.php',    'class' => 'Generater'],
            'auto'         => ['file' => 'auto.php',         'class' => 'Auto',     'deps' => ['data/buidata.php']],
        ];

        public function __get($name) {
            if ($name === 'data') {
                include_once(__DIR__ . '/data/buidata.php');
                $this->data = (object)['building' => new BuildingData()];
                return $this->data;
            }
            if (isset(self::$lazyMap[$name])) {
                $cfg = self::$lazyMap[$name];
                if (!empty($cfg['deps'])) {
                    foreach ($cfg['deps'] as $dep) {
                        include_once(__DIR__ . '/' . $dep);
                    }
                }
                include_once(__DIR__ . '/' . $cfg['file']);
                $cls = $cfg['class'];
                $inst = ($name === 'page' && !isset($_SERVER['REQUEST_URI'])) ? null : new $cls();
                $this->{$name} = $inst;
                return $inst;
            }
            return null;
        }
    }
}

include_once(dirname(__FILE__) . "/essentials.php");
include_once(dirname(__FILE__) . "/session.php");
include_once(dirname(__FILE__) . "/database.php");
include_once(dirname(__FILE__) . "/world.php");

if (empty($lightweightEngine)) {
    include_once(dirname(__FILE__) . "/building.php");
    include_once(dirname(__FILE__) . "/village.php");
    include_once(dirname(__FILE__) . "/account.php");
    include_once(dirname(__FILE__) . "/unit.php");
    include_once(dirname(__FILE__) . "/generater.php");
    include_once(dirname(__FILE__) . "/setting.php");
    include_once(dirname(__FILE__) . "/page.php");
    include_once(dirname(__FILE__) . "/ranking.php");
    include_once(dirname(__FILE__) . "/hero.php");
    include_once(dirname(__FILE__) . "/item.php");
    include_once(dirname(__FILE__) . "/notification.php");
    include_once(dirname(__FILE__) . "/technology.php");
    include_once(dirname(__FILE__) . "/movement.php");
    include_once(dirname(__FILE__) . "/cache.php");
    include_once(dirname(__FILE__) . "/report.php");
    include_once(dirname(__FILE__) . "/market.php");
    include_once(dirname(__FILE__) . "/battle.php");
    include_once(dirname(__FILE__) . "/oasis.php");
    include_once(dirname(__FILE__) . "/auto.php");
    include_once(dirname(__FILE__) . "/quest.php");
    include_once(dirname(__FILE__) . "/kingdom.php");
    include_once(dirname(__FILE__) . "/celebrate.php");
    include_once(dirname(__FILE__) . "/auction.php");
    include_once(dirname(__FILE__) . "/bot_ai.php");

    include_once(dirname(__FILE__) . "/data/buidata.php");
    include_once(dirname(__FILE__) . "/data/hero_full.php");
    include_once(dirname(__FILE__) . "/data/unitdata.php");
    include_once(dirname(__FILE__) . "/data/resdata.php");
    include_once(dirname(__FILE__) . "/data/cpdata.php");
}

$engine = new EngineContainer();
$engine->sql = new PDO(
    "mysql:host=" . SQL_HOST . ";dbname=" . SQL_DATB . ";charset=utf8",
    SQL_USER,
    SQL_PASS,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET sql_mode = ''",
    ]
);
$engine->error = (object)["sql" => null];
$engine->server = null;
$engine->session = new Session();
$engine->database = new Database();
$engine->world = new World();

if (empty($lightweightEngine)) {
    $engine->kingdom = new Kingdom();
    $engine->cache = new Cache();
    $engine->account = new Account();
    $engine->unit = new Unit();
    $engine->oasis = new Oasis();
    $engine->battle = new Battle();
    $engine->building = new Building();
    $engine->ranking = new Ranking();
    $engine->setting = new Setting();
    $engine->item = new Item();
    $engine->market = new Market();
    $engine->report = new Report();
    $engine->quest = new Quest();
    $engine->celebrate = new Celebrate();
    $engine->page = (isset($_SERVER['REQUEST_URI'])) ? new Page() : null;
    $engine->notification = new Notification();
    $engine->tech = new Technology();
    $engine->move = new Movement();
    $engine->auction = new Auction();
    $engine->botAi = new BotAI();
    $engine->data = (object)["building" => new BuildingData()];
    $engine->village = new Village();
    $engine->hero = new Hero();
    $engine->gen = new Generater();
    $engine->auto = new Auto();
}

$engine->server = (object) $engine->database->getServer();
if (!defined('TB_PREFIX')) {
    define('TB_PREFIX', $engine->server->tag);
}

if (!isset($ignoreLoad) || $ignoreLoad !== true) {
    $engine->session->checkLogin();
    $engine->village->LoadData();
}