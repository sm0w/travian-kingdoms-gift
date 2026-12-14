<?php

class Item {

    public $instant = [112, 113, 114, 115, 116, 120, 124, 125, 126, 127, 128, 129, 130, 131, 132, 133, 134, 135, 136, 137, 138, 139, 140, 163, 164, 165];
    public $premium = [137,138,139,140];
    public $upgradeable = [4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20,21,22,23,24,25,26,27,28,29,30,31,32,33,34,35,36,37,38,39,40,41,42,43,44,45,46,47,48,49,50,51,52,53,54,55,56,57,58,59,60,61,62,63,64,65,66,67,68,69,70,71,72,76,77,78,79,80,81,82,83,84,85,86,87,88,89,90,91,92,93,94,95,96,97,98,99,100,101,102,121,122,123];
    public $inventory = [];
    public $helmet = [4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15];
    public $right_hand = [16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34, 35, 36, 37, 38, 39, 40, 41, 42, 43, 44, 45, 46, 47, 48, 49, 50, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60];
    public $left_hand = [61, 62, 63, 64, 65, 66, 67, 68, 69, 70, 71, 72, 76, 77, 78, 79, 80, 81];
    public $body = [82, 83, 84, 85, 86, 87, 88, 89, 90, 91, 92, 93];
    public $shoes = [94, 95, 96, 97, 98, 99, 100, 101, 102, 121, 122, 123];
    public $horse = [103, 104, 105, 106, 107, 108, 109, 110, 111];
    public $bag = [73, 74, 75, 117, 118, 119, 141, 142];
    public $icon = [
        4 => 'helmet1_0',
        5 => 'helmet1_1',
        6 => 'helmet1_2',
        7 => 'helmet2_0',
        8 => 'helmet2_1',
        9 => 'helmet2_2',
        10 => 'helmet3_0',
        11 => 'helmet3_1',
        12 => 'helmet3_2',
        13 => 'helmet4_0',
        14 => 'helmet4_1',
        15 => 'helmet4_2',
        16 => 'sword0_0',
        17 => 'sword0_1',
        18 => 'sword0_2',
        19 => 'sword1_0',
        20 => 'sword1_1',
        21 => 'sword1_2',
        22 => 'sword2_0',
        23 => 'sword2_1',
        24 => 'sword2_2',
        25 => 'sword3_0',
        26 => 'sword3_1',
        27 => 'sword3_2',
        28 => 'lance0_1',
        29 => 'lance0_2',
        30 => 'lance0_3',
        31 => 'spear0_0',
        32 => 'spear0_1',
        33 => 'spear0_2',
        34 => 'sword4_0',
        35 => 'sword4_1',
        36 => 'sword4_2',
        37 => 'bow0_0',
        38 => 'bow0_1',
        39 => 'bow0_2',
        40 => 'staff0_0',
        41 => 'staff0_1',
        42 => 'staff0_2',
        43 => 'spear1_0',
        44 => 'spear1_1',
        45 => 'spear1_2',
        46 => 'club0_0',
        47 => 'club0_1',
        48 => 'club0_2',
        49 => 'spear2_0',
        50 => 'spear2_1',
        51 => 'spear2_2',
        52 => 'axe0_0',
        53 => 'axe0_1',
        54 => 'axe0_2',
        55 => 'hammer0_0',
        56 => 'hammer0_1',
        57 => 'hammer0_2',
        58 => 'sword5_0',
        59 => 'sword5_1',
        60 => 'sword5_2',
        61 => 'map0_0',
        62 => 'map0_1',
        63 => 'map0_2',
        64 => 'flag0_0',
        65 => 'flag0_1',
        66 => 'flag0_2',
        67 => 'flag1_0',
        68 => 'flag1_1',
        69 => 'flag1_2',
        70 => 'telescope0_0',
        71 => 'telescope0_1',
        72 => 'telescope0_2',
        73 => 'sack0_0',
        74 => 'sack0_1',
        75 => 'sack0_2',
        76 => 'shield0_0',
        77 => 'shield0_1',
        78 => 'shield0_2',
        79 => 'horn0_0',
        80 => 'horn0_1',
        81 => 'horn0_2',
        82 => 'shirt0_0',
        83 => 'shirt0_1',
        84 => 'shirt0_2',
        85 => 'shirt1_0',
        86 => 'shirt1_1',
        87 => 'shirt1_2',
        88 => 'shirt2_0',
        89 => 'shirt2_1',
        90 => 'shirt2_2',
        91 => 'shirt3_0',
        92 => 'shirt3_1',
        93 => 'shirt3_2',
        94 => 'shoes0_0',
        95 => 'shoes0_1',
        96 => 'shoes0_2',
        97 => 'shoes1_0',
        98 => 'shoes1_1',
        99 => 'shoes1_2',
        100 => 'shoes2_0',
        101 => 'shoes2_1',
        102 => 'shoes2_2',
        103 => 'horse1_0',
        104 => 'horse1_1',
        105 => 'horse1_2',
        106 => 'horse2_0',
        107 => 'horse2_1',
        108 => 'horse2_2',
        109 => 'horse0_0',
        110 => 'horse0_1',
        111 => 'horse0_2',
        112 => 'ointment',
        113 => 'scroll',
        114 => 'water_bucket',
        115 => 'book',
        116 => 'artwork',
        117 => 'small_bandage',
        118 => 'bandage',
        119 => 'cage',
        120 => 'treasures',
        121 => 'shoes3_0',
        122 => 'shoes3_1',
        123 => 'shoes3_2',
        124 => 'healing_potion',
        125 => 'upgrade_armor',
        126 => 'upgrade_weapon',
        127 => 'upgrade_accessory',
        128 => 'upgrade_helmet',
        129 => 'upgrade_shoes',
        130 => ['resourceChest3', 'resourceChest4'],
        131 => ['resourceChest4', 'resourceChest5'],
        132 => ['resourceChest5'],
        133 => ['cropChest3', 'cropChest4'],
        134 => ['cropChest4', 'cropChest5'],
        135 => ['cropChest5'],
        136 => 'adventure_point',
        137 => 'building_ground',
        138 => 'finishImmediately',
        139 => 'npcTrader',
        140 => 'instantDelivery',
        141 => 'small_bandage',
        142 => 'bandage',
        163 => 'tabletClay',
        164 => 'tabletWood',
        165 => 'tabletBronze'
    ];

    /*
      HeroItem.SLOT_INSTANT_USE = -1;
      HeroItem.SLOT_INVENTORY = 0;
      HeroItem.SLOT_HELMET = 1;
      HeroItem.SLOT_RIGHT_HAND = 2;
      HeroItem.SLOT_LEFT_HAND = 3;
      HeroItem.SLOT_BODY = 4;
      HeroItem.SLOT_SHOES = 5;
      HeroItem.SLOT_HORSE = 6;
      HeroItem.SLOT_BAG = 7;

      HeroItem.BONUS_XP = 1;
      HeroItem.BONUS_BARRACKS = 2;
      HeroItem.BONUS_STABLE = 3;
      HeroItem.BONUS_WORKSHOP = 4;
      HeroItem.BONUS_SPEED_RETURN = 5;
      HeroItem.BONUS_SPEED_OWN_VILLAGES = 6;
      HeroItem.BONUS_SPEED_KINGDOM_VILLAGES = 7;
      HeroItem.BONUS_SPEED_STAMINA = 8;
      HeroItem.BONUS_RAID = 9;
      HeroItem.BONUS_NATARS = 10;
      HeroItem.BONUS_UNIT_ID = 11;
      HeroItem.BONUS_UNIT_STRENGTH = 12;
      HeroItem.BONUS_FIGHT_STRENGTH = 13;
      HeroItem.BONUS_HEALTH_REGEN = 14;
      HeroItem.BONUS_CULTURE_POINTS = 15;
      HeroItem.BONUS_ARMOR = 16;
      HeroItem.BONUS_SPEED_HERO = 17;
      HeroItem.BONUS_SPEED_HORSE = 18;
      HeroItem.BONUS_RESKILL = 20;
      HeroItem.BONUS_TROOP_HEALING = 21;
      HeroItem.BONUS_EYESIGHT = 22;
      HeroItem.BONUS_CHICKEN = 23;
      HeroItem.BONUS_RESOURCES = 24;
      HeroItem.BONUS_CROP = 25;
      HeroItem.BONUS_POTION = 26;


      HeroItem.TYPE_OINTMENT = 112;
      HeroItem.TYPE_SCROLLS = 113;
      HeroItem.TYPE_WATERBUCKET = 114;
      HeroItem.TYPE_BOOK = 115;
      HeroItem.TYPE_ARTWORK = 116;
      HeroItem.TYPE_BANDAGE_25 = 117;
      HeroItem.TYPE_BANDAGE_33 = 118;
      HeroItem.TYPE_CAGES = 119;
      HeroItem.TYPE_TREASURES = 120;
      HeroItem.TYPE_HEALING_POTION = 124;
      HeroItem.TYPE_ARMOR_UPGRADE = 125;
      HeroItem.TYPE_WEAPON_UPGRADE = 126;
      HeroItem.TYPE_LEFT_HAND_UPGRADE = 127;
      HeroItem.TYPE_HELMET_UPGRADE = 128;
      HeroItem.TYPE_SHOE_UPGRADE = 129;
      HeroItem.TYPE_RESOURCE_BONUS_3 = 130;
      HeroItem.TYPE_RESOURCE_BONUS_4 = 131;
      HeroItem.TYPE_RESOURCE_BONUS_5 = 132;
      HeroItem.TYPE_CROP_BONUS_3 = 133;
      HeroItem.TYPE_CROP_BONUS_4 = 134;
      HeroItem.TYPE_CROP_BONUS_5 = 135;
      HeroItem.TYPE_ADVENTURE_POINT = 136;
      HeroItem.TYPE_BUILDING_GROUND = 137;
      HeroItem.TYPE_FINISH_IMMEDIATELY = 138;
      HeroItem.TYPE_NPC_TRADER = 139;
      HeroItem.TYPE_INSTANT_TRADE_DELIVERY = 140;
      HeroItem.TYPE_BANDAGE_25_UPGRADED = 141;
      HeroItem.TYPE_BANDAGE_33_UPGRADED = 142;

     */

    public function getAll($owner, $head = false) {
        global $engine;

        if ($owner == "own") {
            $owner = $engine->session->data->uid;
        }

        $items = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `owner`=?;", [$owner])->fetchAll(PDO::FETCH_ASSOC);
        $r = [];

        foreach ($items as $item) {
            array_push($r, [
                "name" => "HeroItem:" . $item['id'],
                "data" => $this->get($item['id'])
            ]);
        }
        if ($head) {
            return [
                "name" => "Collection:HeroItem:own",
                "data" => [
                    "operation" => 1,
                    "cache" => $r,
                ],
            ];
        } else {
            return $r;
        }
    }

    private function getSlot($type) {
        if (in_array($type, $this->instant)) {
            return -1;
        } elseif (in_array($type, $this->inventory)) {
            return 0;
        } elseif (in_array($type, $this->helmet)) {
            return 1;
        } elseif (in_array($type, $this->right_hand)) {
            return 2;
        } elseif (in_array($type, $this->left_hand)) {
            return 3;
        } elseif (in_array($type, $this->body)) {
            return 4;
        } elseif (in_array($type, $this->shoes)) {
            return 5;
        } elseif (in_array($type, $this->horse)) {
            return 6;
        } elseif (in_array($type, $this->bag)) {
            return 7;
        }
    }

    public function getIcon($type) {
        if (!isset($this->icon[$type])) {
            return 'treasures';
        }
        if (is_array($this->icon[$type])) {
            return $this->icon[$type][0];
        } else {
            return $this->icon[$type];
        }
    }

    public function getItemTier($type) {
        $ic = $this->getIcon($type);
        if (preg_match('/_(\d+)$/', (string)$ic, $m)) {
            return max(1, min(3, (int)$m[1] + 1));
        }
        return 1;
    }

    public function computeItemStats($type, $upgradeLvl = 0) {
        $type = (int)$type;
        $tier = $this->getItemTier($type);
        $upg = max(0, (int)$upgradeLvl);
        $strength = 0;
        $regen = 0;
        $speed = 0;
        if (in_array($type, $this->right_hand, true)) {
            $strength = ($tier === 1 ? 500 : ($tier === 2 ? 1000 : 1500)) + ($upg * 100);
        } elseif (in_array($type, [76, 77, 78], true)) { // Shield
            $strength = ($tier === 1 ? 500 : ($tier === 2 ? 1000 : 1500)) + ($upg * 100);
        } elseif (in_array($type, $this->body, true)) {
            $strength = ($tier === 1 ? 250 : ($tier === 2 ? 500 : 1000)) + ($upg * 75);
            $regen = ($tier === 1 ? 10 : ($tier === 2 ? 15 : 20));
        } elseif (in_array($type, $this->helmet, true)) {
            $regen = ($tier === 1 ? 5 : ($tier === 2 ? 10 : 15)) + ($upg * 2);
        } elseif (in_array($type, $this->horse, true)) {
            $speed = ($tier === 1 ? 14 : ($tier === 2 ? 17 : 20));
        } elseif (in_array($type, $this->shoes, true)) {
            $regen = ($tier === 1 ? 5 : ($tier === 2 ? 10 : 15));
        }
        return ['tier' => $tier, 'strength' => $strength, 'regen' => $regen, 'speed' => $speed];
    }

    public function syncHeroEquipmentStats($uid) {
        global $engine;
        $uid = (int)$uid;
        if ($uid <= 0) return;
        $eqItems = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `equip`=1", [$uid])->fetchAll(PDO::FETCH_ASSOC);
        $totalStr = 0;
        $totalRegen = 15;
        $heroSpd = 7;
        foreach ($eqItems as $eq) {
            $upgLvl = is_numeric($eq['upgrade'] ?? null) ? (int)$eq['upgrade'] : 0;
            $st = $this->computeItemStats((int)$eq['type'], $upgLvl);
            $totalStr += $st['strength'];
            $totalRegen += $st['regen'];
            if ($st['speed'] > $heroSpd) {
                $heroSpd = $st['speed'];
            }
        }
        query("UPDATE `{$engine->server->prefix}hero` SET `itempower`=?, `regen`=?, `speed`=? WHERE `owner`=?", [$totalStr, $totalRegen, $heroSpd, $uid]);
    }

    public function get($id, $head = false) {
        global $engine;

        $item = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=?;", [$id])->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            return [];
        }
        $type = (int)$item['type'];
        $upgLvl = is_numeric($item['upgrade'] ?? null) ? (int)$item['upgrade'] : 0;
        $stats = $this->computeItemStats($type, $upgLvl);
        $slotVal = $this->getSlot($type);
        $isUpgradable = in_array($type, $this->upgradeable, true);

        $r = [
            "id" => $item['id'],
            "playerId" => $item['owner'],
            "tribeId" => 0,
            "inSlot" => $item['equip'] == 1 ? $slotVal : "0",
            "itemId" => $type,
            "itemType" => $type,
            "amount" => (int)$item['amount'],
            "strength" => (string)$stats['strength'],
            "images" => [$this->getIcon($type)],
            "bonuses" => json_decode($item['bonus'], true) ?: [],
            "stackable" => ($slotVal <= 0 || in_array($type, [117, 118, 119, 141, 142], true) || (int)$item['amount'] > 1),
            "slot" => $slotVal,
            "lastChange" => $item['lastChange'],
            "hasSpeedBonus" => ($stats['speed'] > 0),
            "inventorySlotNr" => $item['equip'] == 1 ? "0" : $item['slot'],
            "previousOwners" => (int)$item['previousOwners'],
            "upgradeLevel" => (string)$upgLvl,
            "upgradableItemType" => $isUpgradable,
            "itemQuality" => $item['quality'] ?: 1,
            "itemTier" => $stats['tier'],
            "baseUpgradeBonus" => json_decode($item['bonus'], true) ?: [],
            "cardGameItem" => ($slotVal == -1 && $type != 120),
            "premiumItem" => $slotVal == -1 ? in_array($type, $this->premium, true) : false,
            "upgradedItem" => ($upgLvl > 0)
        ];
        return $head ? ["name" => "HeroItem:" . $item['id'], "data" => $r] : $r;
    }

    public function swap($param) {
        global $engine;

        if ($param['id2'] != 0) {
            $item1 = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=?;", [$param['id1']])->fetch(PDO::FETCH_ASSOC);
            $item2 = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=?;", [$param['id2']])->fetch(PDO::FETCH_ASSOC);

            query("UPDATE `{$engine->server->prefix}hero_item` SET `slot`=? WHERE `id`=?;", [$item2['slot'], $item1['id']]);
            query("UPDATE `{$engine->server->prefix}hero_item` SET `slot`=? WHERE `id`=?;", [$item1['slot'], $item2['id']]);
        } else {
            query("UPDATE `{$engine->server->prefix}hero_item` SET `slot`=? WHERE `id`=?;", [$param['newSlotNr'], $param['id1']]);
        }
    }

    public function add($owner, $type, $amount = 1) {
        global $engine;

        $items = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `equip`=? ORDER BY `slot` ASC;", [$owner,0])->fetchAll(PDO::FETCH_ASSOC);
        $slot = 1;
        for ($i = 0; $i < count($items); $i++) {
            if ($items[$i]['slot'] == $slot) {
                $slot++;
            }
        }

        $have = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `type`=?;", [$owner, $type])->rowCount();
        if ($have >= 1 && $this->getSlot($type) <= 0) {
            query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`+? WHERE `owner`=? AND `type`=?;", [$amount, $owner, $type]);
        } else {
            $params = [$owner, $type, $amount, $slot, 1, 1, "[]", "[]", time()];
            query("INSERT INTO `{$engine->server->prefix}hero_item` (`owner`,`type`,`amount`,`slot`,`quality`,`tier`,`bonus`,`upgrade`,`lastChange`) VALUES (?,?,?,?,?,?,?,?,?);", $params);
        }
    }

    public function useItem($param) {
        /*
          HeroItem.SLOT_INSTANT_USE = -1;
          HeroItem.SLOT_INVENTORY = 0;
          HeroItem.SLOT_HELMET = 1;
          HeroItem.SLOT_RIGHT_HAND = 2;
          HeroItem.SLOT_LEFT_HAND = 3;
          HeroItem.SLOT_BODY = 4;
          HeroItem.SLOT_SHOES = 5;
          HeroItem.SLOT_HORSE = 6;
          HeroItem.SLOT_BAG = 7;
         */
        global $engine;
        $return = [
            "cache" => [],
            "response" => [],
        ];
        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? 0);
        $item = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=? AND `owner`=? LIMIT 1;", [$param['id'] ?? 0, $uid])->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            return $return;
        }
        $amount = isset($param['amount']) ? max(1, (int)$param['amount']) : 1;
        $village = (int)($param['villageId'] ?? ($_COOKIE['village'] ?? 0));
        $iType = (int)$item['type'];

        if ($this->getSlot($iType) > 0) {
            if ($item['equip'] == 1) {
                $items = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `equip`=? ORDER BY `slot` ASC;", [$uid, 0])->fetchAll(PDO::FETCH_ASSOC);
                $slot = 1;
                for ($a = 0; $a < count($items); $a++) {
                    if ($items[$a]['slot'] == $slot) {
                        $slot++;
                    }
                }
                query("UPDATE `{$engine->server->prefix}hero_item` SET `equip`=?,`slot`=? WHERE `id`=?;", [0, $slot, $item['id']]);
            } else {
                $items = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `equip`=? ORDER BY `slot` ASC;", [$uid, 1])->fetchAll(PDO::FETCH_ASSOC);
                foreach ($items as $i) {
                    if ($this->getSlot($iType) == $this->getSlot($i['type'])) {
                        query("UPDATE `{$engine->server->prefix}hero_item` SET `equip`=?,`slot`=? WHERE `id`=?;", [0, $item['slot'], $i['id']]);
                    }
                }
                query("UPDATE `{$engine->server->prefix}hero_item` SET `equip`=?,`slot`=? WHERE `id`=?;", [1, 0, $item['id']]);
            }
            $this->syncHeroEquipmentStats($uid);
            $return['cache'] = [
                $engine->item->getAll('own', true),
                $engine->hero->get($uid)
            ];
        } else {
            $consumeItem = function($cnt) use ($item) {
                global $engine;
                if ((int)$item['amount'] > $cnt) {
                    query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`-? WHERE `id`=?", [$cnt, $item['id']]);
                } else {
                    query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$item['id']]);
                }
            };

            if ($iType == 112) { // Ointment (+1% HP per ointment)
                $hero = query("SELECT `health`, `dead` FROM `{$engine->server->prefix}hero` WHERE `owner`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
                if ($hero && empty($hero['dead']) && (float)$hero['health'] < 100) {
                    $need = max(1, (int)ceil(100 - (float)$hero['health']));
                    $useAmt = min((int)$item['amount'], $amount, $need);
                    $newHp = min(100, (float)$hero['health'] + $useAmt);
                    query("UPDATE `{$engine->server->prefix}hero` SET `health`=?, `use_ointments`=`use_ointments`+? WHERE `owner`=?", [$newHp, $useAmt, $uid]);
                    $consumeItem($useAmt);
                }
                $return['cache'] = [$engine->item->getAll('own', true), $engine->hero->get($uid)];
            } elseif ($iType == 124) { // Healing Potion (+25% HP)
                $hero = query("SELECT `health`, `dead` FROM `{$engine->server->prefix}hero` WHERE `owner`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
                if ($hero && empty($hero['dead']) && (float)$hero['health'] < 100) {
                    $useAmt = min((int)$item['amount'], $amount, max(1, (int)ceil((100 - (float)$hero['health']) / 25)));
                    $newHp = min(100, (float)$hero['health'] + ($useAmt * 25));
                    query("UPDATE `{$engine->server->prefix}hero` SET `health`=? WHERE `owner`=?", [$newHp, $uid]);
                    $consumeItem($useAmt);
                }
                $return['cache'] = [$engine->item->getAll('own', true), $engine->hero->get($uid)];
            } elseif ($iType == 113) { // Scrolls (+10 XP * speed per scroll)
                $useAmt = min((int)$item['amount'], $amount);
                $xpGain = $useAmt * 10 * max(1, (int)$engine->server->speed_world);
                query("UPDATE `{$engine->server->prefix}hero` SET `xp`=`xp`+?, `use_scroll`=`use_scroll`+? WHERE `owner`=?", [$xpGain, $useAmt, $uid]);
                $engine->hero->checkLevelUp($uid, false, false);
                $consumeItem($useAmt);
                $return['cache'] = [$engine->item->getAll('own', true), $engine->hero->get($uid)];
            } elseif ($iType == 114) { // Waterbucket (instant hero revival)
                $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
                if ($hero && !empty($hero['dead'])) {
                    $targetWid = $village > 0 ? $village : (int)$hero['village'];
                    query("UPDATE `{$engine->server->prefix}hero` SET `dead`=0, `revive`=0, `health`=100, `move`='', `village`=?, `use_waterbucket`=`use_waterbucket`+1 WHERE `owner`=?", [$targetWid, $uid]);
                    if ($targetWid > 0) {
                        $engine->unit->setUnit($targetWid, 11, 1);
                    }
                    $consumeItem(1);
                    if ($targetWid > 0) {
                        $return['cache'][] = $engine->unit->getStay($targetWid);
                    }
                }
                $return['cache'][] = $engine->item->getAll('own', true);
                $return['cache'][] = $engine->hero->get($uid);
            } elseif ($iType == 115) { // Book of Wisdom (reset attribute points)
                $hero = query("SELECT * FROM `{$engine->server->prefix}hero` WHERE `owner`=? LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
                if ($hero) {
                    $totalPts = (int)$hero['point'] + (int)$hero['power'] + (int)$hero['atkBonus'] + (int)$hero['defBonus'] + (int)$hero['resBonus'];
                    query("UPDATE `{$engine->server->prefix}hero` SET `point`=?, `power`=0, `atkBonus`=0, `defBonus`=0, `resBonus`=0 WHERE `owner`=?", [$totalPts, $uid]);
                    $consumeItem(1);
                }
                $return['cache'] = [$engine->item->getAll('own', true), $engine->hero->get($uid)];
            } elseif ($iType == 116) { // Artwork (+CP)
                $useAmt = min((int)$item['amount'], $amount);
                $dailyCp = max(250, min(2000 * max(1, (int)$engine->server->speed_world), (int)$engine->account->getCPproduce($uid)));
                $cpGain = $dailyCp * $useAmt;
                query("UPDATE `{$engine->server->prefix}user` SET `cp`=`cp`+? WHERE `uid`=?", [$cpGain, $uid]);
                query("UPDATE `{$engine->server->prefix}hero` SET `use_artwork`=`use_artwork`+? WHERE `owner`=?", [$useAmt, $uid]);
                $consumeItem($useAmt);
                $return['cache'] = [$engine->item->getAll('own', true), $engine->hero->get($uid), $engine->account->getAjax($uid)];
            } elseif ($iType == 136) { // Adventure Point Card
                $useAmt = min((int)$item['amount'], $amount);
                query("UPDATE `{$engine->server->prefix}hero` SET `advPoint`=`advPoint`+?, `use_advcard`=`use_advcard`+? WHERE `owner`=?", [$useAmt, $useAmt, $uid]);
                $consumeItem($useAmt);
                $return['cache'] = [$engine->item->getAll('own', true), $engine->hero->get($uid)];
            } elseif ($iType == 120) {
                $useAmt = max(1, min((int)$item['amount'], (int)$amount > 0 ? (int)$amount : 1));
                $resWood = $useAmt * 100;
                $resClay = $useAmt * 100;
                $resIron = $useAmt * 100;
                $resCrop = 0;
                $uid = (int)$_SESSION[$engine->server->prefix . 'uid'];
                $uRow = $engine->account->getById($uid);
                if (!empty($uRow['kingdom'])) {
                    $resCrop = $useAmt * 100;
                }
                if ($village) {
                    $engine->auto->procRes($village);
                    query("UPDATE `{$engine->server->prefix}village` SET `wood`=LEAST(`maxstore`, `wood`+?), `clay`=LEAST(`maxstore`, `clay`+?), `iron`=LEAST(`maxstore`, `iron`+?), `crop`=LEAST(`maxcrop`, `crop`+?) WHERE `wid`=?", [$resWood, $resClay, $resIron, $resCrop, $village]);
                }
                if ((int)$item['amount'] > $useAmt) {
                    query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`-? WHERE `id`=?", [$useAmt, $item['id']]);
                } else {
                    query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$item['id']]);
                }
                if ((int)($uRow['tutorial'] ?? 0) == 27) {
                    $engine->account->edit('tutorial', 28, $uid);
                    $return['cache'][] = $engine->quest->get('', $uid);
                    $return['cache'][] = $engine->quest->giver($uid);
                    $return['cache'][] = $engine->account->getAjax($uid);
                }
                $return['cache'][] = $engine->item->getAll('own', true);
                $return['cache'][] = $engine->hero->get($uid);
                if ($village) {
                    $return['cache'][] = $engine->village->get($village);
                }
                $return['response'] = [
                    "amount" => $useAmt,
                    "destTime" => time(),
                    "troopId" => 0,
                    "resources" => [
                        1 => $resWood,
                        2 => $resClay,
                        3 => $resIron,
                        4 => $resCrop,
                    ]
                ];
            } elseif (in_array($item['type'], [130, 131, 132])) {
                $base = ($item['type'] == 130 ? 1000 : ($item['type'] == 131 ? 2500 : 5000));
                query("UPDATE `{$engine->server->prefix}village` SET `wood`=`wood`+?, `clay`=`clay`+?, `iron`=`iron`+?, `crop`=`crop`+? WHERE `wid`=?", [$base, $base, $base, $base, $village]);
                if ($item['amount'] > 1) {
                    query("UPDATE `{$engine->server->prefix}hero_item` SET `amount` = `amount` - 1 WHERE `id`=?", [$item['id']]);
                } else {
                    query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$item['id']]);
                }
                $return['cache'][] = $engine->item->getAll('own', true);
                $return['cache'][] = $engine->hero->get($_SESSION[$engine->server->prefix . 'uid']);
                $return['cache'][] = $engine->village->get($village);
            } elseif (in_array($item['type'], [133, 134, 135])) {
                $base = ($item['type'] == 133 ? 2000 : ($item['type'] == 134 ? 5000 : 10000));
                query("UPDATE `{$engine->server->prefix}village` SET `crop`=`crop`+? WHERE `wid`=?", [$base, $village]);
                if ($item['amount'] > 1) {
                    query("UPDATE `{$engine->server->prefix}hero_item` SET `amount` = `amount` - 1 WHERE `id`=?", [$item['id']]);
                } else {
                    query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [$item['id']]);
                }
                $return['cache'][] = $engine->item->getAll('own', true);
                $return['cache'][] = $engine->hero->get($_SESSION[$engine->server->prefix . 'uid']);
                $return['cache'][] = $engine->village->get($village);
            } elseif (in_array($iType, [163, 164, 165], true)) {
                // Champion upgrade tablets (163: Lvl 0->1, 164: Lvl 1->2, 165: Lvl 2->3)
                $reqLvl = $iType - 163;
                $cParams = is_array($param['params'] ?? null) ? $param['params'] : [];
                $cType = isset($cParams['championType']) ? (int)$cParams['championType'] : (isset($param['championType']) ? (int)$param['championType'] : -1);
                if ($cType >= 0 && $cType <= 11) {
                    query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}champion` (
                        `id` INT AUTO_INCREMENT PRIMARY KEY,
                        `uid` INT NOT NULL,
                        `type` INT NOT NULL,
                        `level` INT NOT NULL DEFAULT 0,
                        `villageId` INT NOT NULL DEFAULT 0,
                        `slot` TINYINT NOT NULL DEFAULT 0,
                        UNIQUE KEY `uniq_uid_type` (`uid`, `type`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
                    $cRow = query("SELECT * FROM `{$engine->server->prefix}champion` WHERE `uid`=? AND `type`=? LIMIT 1", [$uid, $cType])->fetch(PDO::FETCH_ASSOC);
                    $curLvl = $cRow ? (int)$cRow['level'] : 0;
                    if ($curLvl === $reqLvl && $curLvl < 3) {
                        if ($cRow) {
                            query("UPDATE `{$engine->server->prefix}champion` SET `level`=`level`+1 WHERE `id`=?", [$cRow['id']]);
                        } else {
                            query("INSERT INTO `{$engine->server->prefix}champion` (`uid`, `type`, `level`, `villageId`, `slot`) VALUES (?, ?, 1, 0, 0)", [$uid, $cType]);
                        }
                        $consumeItem(1);
                        if ($cRow && (int)$cRow['villageId'] > 0) {
                            $return['cache'][] = $engine->village->get((int)$cRow['villageId']);
                        }
                        $return['cache'][] = $engine->item->getAll('own', true);
                        include __DIR__ . '/../api/controller/cache/Champion.php';
                        if (isset($r)) $return['cache'][] = $r;
                    }
                }
            } elseif (in_array($iType, [125, 126, 127, 128, 129], true)) {
                // Equipment upgrades: 125=body, 126=right, 127=left, 128=helmet, 129=shoes
                $slotMap = [125 => 2, 126 => 3, 127 => 4, 128 => 1, 129 => 5];
                $targetSlot = $slotMap[$iType];
                $tParams = is_array($param['params'] ?? null) ? $param['params'] : [];
                $targetItemId = (int)($tParams['targetItemId'] ?? ($tParams['itemId'] ?? ($param['targetItemId'] ?? 0)));
                $eqItem = null;
                if ($targetItemId > 0) {
                    $eqItem = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=? AND `owner`=? LIMIT 1", [$targetItemId, $uid])->fetch(PDO::FETCH_ASSOC);
                }
                if (!$eqItem) {
                    $eqItem = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `slot`=? LIMIT 1", [$uid, -$targetSlot])->fetch(PDO::FETCH_ASSOC);
                }
                if (!$eqItem) {
                    $eqItem = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `slot`=? LIMIT 1", [$uid, $targetSlot])->fetch(PDO::FETCH_ASSOC);
                }
                if ($eqItem && in_array((int)$eqItem['type'], $this->upgradeable, true) && (int)($eqItem['upgrade'] ?? 0) < 5) {
                    query("UPDATE `{$engine->server->prefix}hero_item` SET `upgrade`=`upgrade`+1, `lastChange`=? WHERE `id`=?", [time(), (int)$eqItem['id']]);
                    $consumeItem(1);
                    $return['cache'][] = $engine->item->getAll('own', true);
                    $return['cache'][] = $engine->hero->get($uid);
                }
            } elseif ($iType == 137 && $village > 0) {
                // Extra Building Ground (up to 2 per village at location 42 & 43)
                $has42 = query("SELECT `id` FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `location`=42 LIMIT 1", [$village])->fetchColumn();
                $has43 = query("SELECT `id` FROM `{$engine->server->prefix}field` WHERE `wid`=? AND `location`=43 LIMIT 1", [$village])->fetchColumn();
                $newLoc = !$has42 ? 42 : (!$has43 ? 43 : 0);
                if ($newLoc > 0) {
                    query("INSERT INTO `{$engine->server->prefix}field` (`wid`, `type`, `level`, `location`, `rubble`) VALUES (?, 0, 0, ?, 0)", [$village, $newLoc]);
                    $consumeItem(1);
                    $return['cache'][] = $engine->item->getAll('own', true);
                    $return['cache'][] = $engine->building->getBuildings($village, false);
                    $return['cache'][] = $engine->village->get($village);
                    $return['response'] = ['locationId' => $newLoc];
                }
            } elseif ($iType == 155 || $iType == 156) {
                // Fireworks & Super Fireworks
                $useAmt = max(1, min((int)$item['amount'], (int)$amount > 0 ? (int)$amount : 1));
                $perUnit = ($iType == 156) ? 500 : 250;
                $ptsPer = ($iType == 156) ? 3 : 1;
                $bonusRes = $useAmt * $perUnit;
                if ($village > 0) {
                    $engine->auto->procRes($village);
                    query("UPDATE `{$engine->server->prefix}village` SET `wood`=LEAST(`maxstore`, `wood`+?), `clay`=LEAST(`maxstore`, `clay`+?), `iron`=LEAST(`maxstore`, `iron`+?), `crop`=LEAST(`maxcrop`, `crop`+?) WHERE `wid`=?", [$bonusRes, $bonusRes, $bonusRes, $bonusRes, $village]);
                    $return['cache'][] = $engine->village->get($village);
                }
                $curFw = $engine->account->getPlayerMetaInt($uid, 'fireworks_sent', 0);
                $engine->account->setPlayerMeta($uid, 'fireworks_sent', $curFw + ($useAmt * $ptsPer));
                $consumeItem($useAmt);
                $return['cache'][] = $engine->item->getAll('own', true);
                $return['response'] = ['type' => $iType, 'amount' => $useAmt, 'villageId' => $village];
            } elseif ($iType == 157) {
                // Black Powder upgrades regular Fireworks (155) to Super Fireworks (156)
                $useAmt = max(1, min((int)$item['amount'], (int)$amount > 0 ? (int)$amount : 1));
                $fwRow = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `owner`=? AND `type`='155' AND `amount`>0 LIMIT 1", [$uid])->fetch(PDO::FETCH_ASSOC);
                if ($fwRow) {
                    $conv = min($useAmt, (int)$fwRow['amount']);
                    if ((int)$fwRow['amount'] > $conv) {
                        query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`-? WHERE `id`=?", [$conv, (int)$fwRow['id']]);
                    } else {
                        query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?", [(int)$fwRow['id']]);
                    }
                    $this->add($uid, 156, $conv);
                    $consumeItem($conv);
                    $return['cache'][] = $engine->item->getAll('own', true);
                }
            } elseif ($iType == 162) {
                // Candy: can convert directly to Silver (100 silver per candy) if used directly
                $useAmt = max(1, min((int)$item['amount'], (int)$amount > 0 ? (int)$amount : 1));
                query("UPDATE `{$engine->server->prefix}user` SET `silver`=`silver`+? WHERE `uid`=?", [$useAmt * 100, $uid]);
                $consumeItem($useAmt);
                $return['cache'][] = $engine->item->getAll('own', true);
                $return['cache'][] = $engine->account->getAjax($uid);
            }
        }

        return $return;
    }

}
