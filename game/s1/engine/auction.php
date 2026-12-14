<?php
class Auction {

    public function get() {
        global $engine;
    }

    private function ensureBidTable() {
        global $engine;
        query("CREATE TABLE IF NOT EXISTS `{$engine->server->prefix}auction_bid` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `auctionId` INT NOT NULL,
            `uid` INT NOT NULL,
            `maxBid` INT NOT NULL DEFAULT 0,
            `updatedAt` INT NOT NULL DEFAULT 0,
            UNIQUE KEY `uniq_auc_uid` (`auctionId`, `uid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    private function matchesFilter($itemTypeId, $filterItemType, $filterSlot) {
        global $engine;
        if ($filterItemType > 0 && $itemTypeId !== $filterItemType) {
            return false;
        }
        if ($filterSlot !== -2) {
            $itemSlot = (int)$engine->item->getSlot($itemTypeId);
            if ($filterSlot === -1 || $filterSlot === 0) {
                if ($itemSlot > 0) return false;
            } elseif ($itemSlot !== $filterSlot) {
                return false;
            }
        }
        return true;
    }

    public function runningCount($params) {
        global $engine;
        $now = time();
        $rows = query("SELECT `item` FROM `{$engine->server->prefix}auction` WHERE `end`>?;", [$now])->fetchAll(PDO::FETCH_ASSOC);
        $filterItemType = isset($params['filterItemType']) ? (int)$params['filterItemType'] : 0;
        $filterSlot = isset($params['filterSlot']) ? (int)$params['filterSlot'] : -2;
        if ($filterItemType <= 0 && $filterSlot === -2) {
            return count($rows);
        }
        $count = 0;
        foreach ($rows as $row) {
            $parts = explode(':', (string)$row['item']);
            $itemTypeId = (int)($parts[0] ?? 0);
            if ($this->matchesFilter($itemTypeId, $filterItemType, $filterSlot)) {
                $count++;
            }
        }
        return $count;
    }

    public function runningPage($params) {
        global $engine;
        $now = time();
        $uid = isset($_SESSION[$engine->server->prefix . 'uid']) ? (int)$_SESSION[$engine->server->prefix . 'uid'] : (isset($engine->session->data->uid) ? (int)$engine->session->data->uid : 0);
        $page = max(0, (int)($params['page'] ?? 0));
        $perPage = 10;
        $filterItemType = isset($params['filterItemType']) ? (int)$params['filterItemType'] : 0;
        $filterSlot = isset($params['filterSlot']) ? (int)$params['filterSlot'] : -2;

        $rows = query("SELECT * FROM `{$engine->server->prefix}auction` WHERE `end`>? ORDER BY `end` ASC;", [$now])->fetchAll(PDO::FETCH_ASSOC);
        if ($filterItemType > 0 || $filterSlot !== -2) {
            $rows = array_values(array_filter($rows, function($r) use ($filterItemType, $filterSlot) {
                $parts = explode(':', (string)$r['item']);
                return $this->matchesFilter((int)($parts[0] ?? 0), $filterItemType, $filterSlot);
            }));
        }

        $slice = array_slice($rows, $page * $perPage, $perPage);
        $cacheItems = [];
        foreach ($slice as $row) {
            $cacheItems[] = $this->formatAuctionRow($row, $uid);
        }

        return [
            "operation" => 1,
            "cache" => $cacheItems,
        ];
    }

    private function formatAuctionRow($row, $uid) {
        global $engine;
        $parts = explode(':', (string)$row['item']);
        $itemTypeId = (int)($parts[0] ?? 0);
        $amount = max(1, (int)($parts[1] ?? 1));
        $bidder = (int)($row['bidder'] ?? 0);
        $bidderName = '';
        $bidderKingdom = '';
        if ($bidder > 0) {
            $bu = query("SELECT `username`, `kingdom` FROM `{$engine->server->prefix}user` WHERE `uid`=?;", [$bidder])->fetch(PDO::FETCH_ASSOC);
            if ($bu) {
                $bidderName = $bu['username'];
                if (!empty($bu['kingdom'])) {
                    $bk = query("SELECT `tag` FROM `{$engine->server->prefix}kingdom` WHERE `id`=?;", [$bu['kingdom']])->fetchColumn();
                    if ($bk) $bidderKingdom = $bk;
                }
            }
        }
        $curBid = (int)($row['bid'] ?: $row['price']);
        $minNext = $bidder > 0 ? ($curBid + 1) : $curBid;
        $now = time();
        $bidCount = 0;
        try {
            $this->ensureBidTable();
            $bidCount = (int)query("SELECT COUNT(*) FROM `{$engine->server->prefix}auction_bid` WHERE `auctionId`=?", [$row['id']])->fetchColumn();
        } catch (Throwable $e) {}
        if ($bidCount === 0 && $bidder > 0) $bidCount = 1;

        return [
            "name" => "Auction:" . $row['id'],
            "data" => [
                "id" => (int)$row['id'],
                "itemTypeId" => $itemTypeId,
                "amount" => $amount,
                "stackable" => $amount > 1,
                "timeEnd" => (int)$row['end'],
                "finished" => ((int)$row['end'] <= $now),
                "bids" => $bidCount,
                "price" => $curBid,
                "pricePerItem" => round($curBid / $amount, 2),
                "highestBidderPlayerId" => $bidder,
                "highestBidderName" => $bidderName,
                "highestBidderKingdom" => $bidderKingdom,
                "highestBid" => ($bidder > 0 && $bidder === $uid) ? $curBid : 0,
                "bidPlaceholder" => (string)$minNext,
            ]
        ];
    }

    public function getBidden($uid = null) {
        global $engine;
        $uid = $uid ? (int)$uid : (int)($_SESSION[$engine->server->prefix . 'uid'] ?? ($engine->session->data->uid ?? 0));
        $items = [];
        if ($uid > 0) {
            try {
                $this->ensureBidTable();
                $bidIds = query("SELECT DISTINCT `auctionId` FROM `{$engine->server->prefix}auction_bid` WHERE `uid`=?", [$uid])->fetchAll(PDO::FETCH_COLUMN);
                $bidIds = array_values(array_filter(array_map('intval', $bidIds)));
                if (!empty($bidIds)) {
                    $bPh = implode(',', array_fill(0, count($bidIds), '?'));
                    $rows = query(
                        "SELECT * FROM `{$engine->server->prefix}auction` WHERE `bidder`=? OR `id` IN ({$bPh}) ORDER BY `end` ASC",
                        array_merge([$uid], $bidIds)
                    )->fetchAll(PDO::FETCH_ASSOC);
                } else {
                    $rows = query(
                        "SELECT * FROM `{$engine->server->prefix}auction` WHERE `bidder`=? ORDER BY `end` ASC",
                        [$uid]
                    )->fetchAll(PDO::FETCH_ASSOC);
                }
                foreach ($rows as $row) {
                    $items[] = $this->formatAuctionRow($row, $uid);
                }
            } catch (Throwable $e) {}
        }
        return [
            "name" => "Collection:Auction:bidden",
            "data" => [
                "operation" => 1,
                "cache" => $items,
            ],
        ];
    }

    public function getOwnBids($uid = null) {
        global $engine;
        $uid = $uid ? (int)$uid : (int)($_SESSION[$engine->server->prefix . 'uid'] ?? ($engine->session->data->uid ?? 0));
        $items = [];
        if ($uid > 0) {
            try {
                $this->ensureBidTable();
                $rows = query("SELECT * FROM `{$engine->server->prefix}auction_bid` WHERE `uid`=?", [$uid])->fetchAll(PDO::FETCH_ASSOC);
                $seenAuc = [];
                foreach ($rows as $row) {
                    $aid = (int)$row['auctionId'];
                    $seenAuc[$aid] = true;
                    $items[] = [
                        "name" => "Bid:" . $aid,
                        "data" => [
                            "id" => (int)$row['id'],
                            "auctionId" => $aid,
                            "maxBid" => (int)$row['maxBid'],
                            "playerId" => $uid,
                        ],
                    ];
                }
                $aucRows = query("SELECT `id`, `bid` FROM `{$engine->server->prefix}auction` WHERE `bidder`=?", [$uid])->fetchAll(PDO::FETCH_ASSOC);
                foreach ($aucRows as $ar) {
                    $aid = (int)$ar['id'];
                    if (!isset($seenAuc[$aid])) {
                        $items[] = [
                            "name" => "Bid:" . $aid,
                            "data" => [
                                "id" => $aid,
                                "auctionId" => $aid,
                                "maxBid" => (int)$ar['bid'],
                                "playerId" => $uid,
                            ],
                        ];
                    }
                }
            } catch (Throwable $e) {}
        }
        return [
            "name" => "Collection:Bid:own",
            "data" => [
                "operation" => 1,
                "cache" => $items,
            ],
        ];
    }

    public function placeBid($params) {
        global $engine;
        $auctionId = (int)($params['auctionId'] ?? 0);
        $bidAmount = (int)($params['bidAmount'] ?? 0);
        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? ($engine->session->data->uid ?? 0));
        $now = time();

        if ($uid <= 0 || $auctionId <= 0) {
            return ["errors" => [["message" => "AuctionNotFound"]]];
        }

        $row = query("SELECT * FROM `{$engine->server->prefix}auction` WHERE `id`=? AND `end`>?;", [$auctionId, $now])->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return ["errors" => [["message" => "AuctionNotFound"]]];
        }

        $this->ensureBidTable();
        $curPrice = max(1, (int)($row['bid'] ?: $row['price']));
        $oldBidder = (int)$row['bidder'];
        $minBid = ($oldBidder > 0) ? ($curPrice + 1) : $curPrice;

        // If user is already highest bidder, let them raise their proxy maxBid
        if ($oldBidder === $uid) {
            $myPrevMax = (int)query("SELECT `maxBid` FROM `{$engine->server->prefix}auction_bid` WHERE `auctionId`=? AND `uid`=? LIMIT 1", [$auctionId, $uid])->fetchColumn();
            if ($myPrevMax <= 0) $myPrevMax = $curPrice;
            if ($bidAmount <= $myPrevMax) {
                return ["errors" => [["message" => "BidTooLow"]]];
            }
            $userSilver = (int)query("SELECT `silver` FROM `{$engine->server->prefix}user` WHERE `uid`=?;", [$uid])->fetchColumn();
            $diff = $bidAmount - $myPrevMax;
            if ($userSilver < $diff) {
                return ["errors" => [["message" => "NotEnoughSilver"]]];
            }
            query("UPDATE `{$engine->server->prefix}user` SET `silver`=`silver`-? WHERE `uid`=?;", [$diff, $uid]);
            query("INSERT INTO `{$engine->server->prefix}auction_bid` (`auctionId`, `uid`, `maxBid`, `updatedAt`) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE `maxBid`=VALUES(`maxBid`), `updatedAt`=VALUES(`updatedAt`)", [
                $auctionId, $uid, $bidAmount, $now
            ]);
            return ["success" => true];
        }

        if ($bidAmount < $minBid) {
            return ["errors" => [["message" => "BidTooLow"]]];
        }

        $userSilver = (int)query("SELECT `silver` FROM `{$engine->server->prefix}user` WHERE `uid`=?;", [$uid])->fetchColumn();
        if ($userSilver < $bidAmount) {
            return ["errors" => [["message" => "NotEnoughSilver"]]];
        }

        $newEnd = ((int)$row['end'] - $now < 300) ? ($now + 300) : (int)$row['end'];

        if ($oldBidder > 0) {
            $oldMaxBid = (int)query("SELECT `maxBid` FROM `{$engine->server->prefix}auction_bid` WHERE `auctionId`=? AND `uid`=? LIMIT 1", [$auctionId, $oldBidder])->fetchColumn();
            if ($oldMaxBid <= 0) $oldMaxBid = $curPrice;

            if ($oldMaxBid >= $bidAmount) {
                // Existing highest bidder wins proxy battle automatically
                $raisedPrice = min($oldMaxBid, $bidAmount + 1);
                query("UPDATE `{$engine->server->prefix}auction` SET `bid`=?, `end`=? WHERE `id`=?;", [$raisedPrice, $newEnd, $auctionId]);
                query("INSERT INTO `{$engine->server->prefix}auction_bid` (`auctionId`, `uid`, `maxBid`, `updatedAt`) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE `maxBid`=VALUES(`maxBid`), `updatedAt`=VALUES(`updatedAt`)", [
                    $auctionId, $uid, $bidAmount, $now
                ]);
                return ["errors" => [["message" => "OutbidImmediately"]]];
            }

            // Challenger wins: refund old bidder's full reserved maxBid, reserve challenger's maxBid, set price = min($bidAmount, $oldMaxBid + 1)
            $newPrice = min($bidAmount, $oldMaxBid + 1);
            query("UPDATE `{$engine->server->prefix}user` SET `silver`=`silver`+? WHERE `uid`=?;", [$oldMaxBid, $oldBidder]);
            query("UPDATE `{$engine->server->prefix}user` SET `silver`=`silver`-? WHERE `uid`=?;", [$bidAmount, $uid]);
            query("UPDATE `{$engine->server->prefix}auction` SET `bid`=?, `bidder`=?, `end`=? WHERE `id`=?;", [$newPrice, $uid, $newEnd, $auctionId]);
            $engine->auto->emitCache($oldBidder, $engine->account->getAjax($oldBidder));
        } else {
            // First bid: reserve bidAmount (proxy max), visible price starts at base price
            query("UPDATE `{$engine->server->prefix}user` SET `silver`=`silver`-? WHERE `uid`=?;", [$bidAmount, $uid]);
            query("UPDATE `{$engine->server->prefix}auction` SET `bid`=?, `bidder`=?, `end`=? WHERE `id`=?;", [$curPrice, $uid, $newEnd, $auctionId]);
        }

        query("INSERT INTO `{$engine->server->prefix}auction_bid` (`auctionId`, `uid`, `maxBid`, `updatedAt`) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE `maxBid`=VALUES(`maxBid`), `updatedAt`=VALUES(`updatedAt`)", [
            $auctionId, $uid, $bidAmount, $now
        ]);

        if (isset($engine->quest) && method_exists($engine->quest, 'recordProgress')) {
            $engine->quest->recordProgress($uid, 'place_bid', 1);
        }

        return ["success" => true];
    }

    public function getPrice($params) {
        global $engine;

        $itemId = isset($params['itemId']) ? (int)$params['itemId'] : 0;
        $item = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=?;", [$itemId])->fetch(PDO::FETCH_ASSOC);

        $amount = $item ? (int)$item['amount'] : 1;
        $tier = $item ? max(1, (int)$engine->item->getItemTier((int)$item['type'])) : 1;
        $quality = $item ? max(1, (int)$item['quality']) : 1;
        $price = 500;

        if ($item) {
            $type = (int)$item['type'];
            if (in_array($type, [130, 131, 132, 133, 134, 135], true)) {
                $price = 400 * $tier;
            } elseif (in_array($type, [112, 113, 117, 118, 119, 141, 142], true)) {
                $price = 100;
            } elseif (in_array($type, [114, 115, 116, 124, 136], true)) {
                $price = 350;
            } elseif (in_array($type, [163, 164, 165], true)) {
                $price = 1000 * ($type - 162);
            } elseif ($type >= 125 && $type <= 129) {
                $price = 250;
            } elseif ($type >= 73 && $type <= 75) {
                $price = 600 * ($type - 72);
            } else {
                $price = 750 * $tier;
            }
        }

        return [
            "amount" => $amount,
            "isNpcBuying" => true,
            "pricePerItem" => $price,
            "quality" => $quality,
            "strengthFactor" => 1.0,
            "tier" => $tier,
        ];
    }

    public function sellItem($params) {
        global $engine;
        $itemId = isset($params['itemId']) ? (int)$params['itemId'] : 0;
        $amount = isset($params['amount']) ? (int)$params['amount'] : 1;
        if ($amount < 1) $amount = 1;

        $uid = (int)($_SESSION[$engine->server->prefix . 'uid'] ?? ($engine->session->data->uid ?? 0));
        $item = query("SELECT * FROM `{$engine->server->prefix}hero_item` WHERE `id`=? AND `owner`=?;", [$itemId, $uid])->fetch(PDO::FETCH_ASSOC);
        if (!$item) {
            return ["errors" => [["message" => "ItemNotFound"]]];
        }

        if ($amount > (int)$item['amount']) {
            $amount = (int)$item['amount'];
        }

        $priceInfo = $this->getPrice(['itemId' => $itemId]);
        $silverEarned = (int)($priceInfo['pricePerItem'] * $amount);

        if ((int)$item['amount'] <= $amount) {
            query("DELETE FROM `{$engine->server->prefix}hero_item` WHERE `id`=?;", [$itemId]);
        } else {
            query("UPDATE `{$engine->server->prefix}hero_item` SET `amount`=`amount`-? WHERE `id`=?;", [$amount, $itemId]);
        }

        query("UPDATE `{$engine->server->prefix}user` SET `silver`=`silver`+? WHERE `uid`=?;", [$silverEarned, $uid]);
        try {
            query("INSERT INTO `{$engine->server->prefix}shop_log` (`uid`, `category`, `item_key`, `price`, `currency`, `created_at`) VALUES (?, 'auction_sell', ?, ?, 'silver', ?)", [
                $uid, (string)$item['type'], $silverEarned, time()
            ]);
        } catch (Throwable $e) {}

        if (isset($engine->quest) && method_exists($engine->quest, 'recordProgress')) {
            $engine->quest->recordProgress($uid, 'sell_item', 1);
        }

        return [
            "success" => true,
            "silverEarned" => $silverEarned
        ];
    }

    public function processEndedAuctions() {
        global $engine;
        $now = time();
        $prefix = $engine->server->prefix;
        $ended = query("SELECT * FROM `{$prefix}auction` WHERE `end`<=? ORDER BY `end` ASC LIMIT 25", [$now])->fetchAll(PDO::FETCH_ASSOC);
        if (empty($ended)) {
            return;
        }
        $this->ensureBidTable();
        foreach ($ended as $au) {
            $del = query("DELETE FROM `{$prefix}auction` WHERE `id`=? AND `end`<=?", [$au['id'], $now]);
            if ($del->rowCount() === 0) {
                continue;
            }
            $winnerUid = (int)($au['bidder'] ?? 0);
            if ($winnerUid > 0) {
                $pts = explode(':', (string)$au['item']);
                $itemType = (int)($pts[0] ?? 112);
                $amt = max(1, (int)($pts[1] ?? 1));
                $finalPrice = (int)($au['bid'] ?: $au['price']);
                $winnerMax = (int)query("SELECT `maxBid` FROM `{$prefix}auction_bid` WHERE `auctionId`=? AND `uid`=? LIMIT 1", [$au['id'], $winnerUid])->fetchColumn();
                if ($winnerMax > $finalPrice) {
                    $refundDiff = $winnerMax - $finalPrice;
                    query("UPDATE `{$prefix}user` SET `silver`=`silver`+? WHERE `uid`=?", [$refundDiff, $winnerUid]);
                }
                $engine->item->add($winnerUid, $itemType, $amt);
                try {
                    query("INSERT INTO `{$prefix}shop_log` (`uid`, `category`, `item_key`, `price`, `currency`, `created_at`) VALUES (?, 'auction_win', ?, ?, 'silver', ?)", [
                        $winnerUid, (string)$itemType, -$finalPrice, $now
                    ]);
                } catch (Throwable $e) {}
                if (isset($engine->quest) && method_exists($engine->quest, 'recordProgress')) {
                    $engine->quest->recordProgress($winnerUid, 'win_auction', 1);
                }
                if (isset($engine->auto)) {
                    $engine->auto->emitCache($winnerUid, $engine->item->getAll('own', true));
                    $engine->auto->emitCache($winnerUid, $engine->account->getAjax($winnerUid));
                    $engine->auto->emitCache($winnerUid, $engine->quest->get(-1, $winnerUid));
                }
            }
            query("DELETE FROM `{$prefix}auction_bid` WHERE `auctionId`=?", [$au['id']]);
        }
    }
}
