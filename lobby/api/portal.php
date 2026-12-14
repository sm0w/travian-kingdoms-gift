<?php
header('Content-Type: application/json; charset=utf-8');
include_once __DIR__ . '/../engine/session.php';

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = [];
}
if (!empty($_POST)) {
    $input = array_merge($input, $_POST);
}
$action = $_REQUEST['action'] ?? ($input['action'] ?? '');

function portalHandleImageUpload($field = 'image_file', $subDir = 'forum', $fallbackUrl = '') {
    $url = trim((string)$fallbackUrl);
    if (!empty($_FILES[$field]['name']) && ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $uploadDir = dirname(__DIR__) . '/uploads/' . $subDir;
            if (!is_dir($uploadDir)) {
                @mkdir($uploadDir, 0775, true);
            }
            $fname = $subDir . '_' . time() . '_' . mt_rand(1000, 9999) . '.' . $ext;
            if (@move_uploaded_file($_FILES[$field]['tmp_name'], $uploadDir . '/' . $fname)) {
                return 'http://lobby.localtest.me/uploads/' . $subDir . '/' . $fname;
            }
        }
    }
    return $url !== '' ? $url : null;
}

$currUid = isset($_SESSION['lobby_uid']) ? (int)$_SESSION['lobby_uid'] : 0;
$currUser = $_SESSION['lobby_username'] ?? '';
if ($currUid > 0 && $currUser === '') {
    $uRow = query("SELECT `username` FROM `global_user` WHERE `uid`=?", [$currUid])->fetch(PDO::FETCH_ASSOC);
    if ($uRow) $currUser = $uRow['username'];
}

try {
    switch ($action) {
        case 'forum_list':
            $cat = trim($_REQUEST['category'] ?? ($input['category'] ?? 'all'));
            $q = trim($_REQUEST['q'] ?? ($input['q'] ?? ''));
            $categories = [];
            try {
                $categories = query("SELECT `id`, `slug`, `name`, `description`, `admin_only`, `sort_order` FROM `global_forum_categories` ORDER BY `sort_order` ASC, `id` ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $e) {
                $categories = [
                    ['slug' => 'duyuru', 'name' => 'Duyurular', 'admin_only' => 1],
                    ['slug' => 'genel', 'name' => 'Genel Sohbet', 'admin_only' => 0],
                    ['slug' => 'strateji', 'name' => 'Strateji & Rehber', 'admin_only' => 0],
                    ['slug' => 'krallik', 'name' => 'Krallık & İttifak', 'admin_only' => 0],
                ];
            }
            $sql = "SELECT t.*, (SELECT COUNT(*) FROM `global_forum_replies` r WHERE r.topic_id = t.id) AS reply_count
                    FROM `global_forum_topics` t WHERE 1=1";
            $params = [];
            if ($cat !== '' && $cat !== 'all') {
                $sql .= " AND t.category = ?";
                $params[] = $cat;
            }
            if ($q !== '') {
                $sql .= " AND (t.title LIKE ? OR t.content LIKE ?)";
                $params[] = "%{$q}%";
                $params[] = "%{$q}%";
            }
            $sql .= " ORDER BY t.is_pinned DESC, t.updated_at DESC LIMIT 60";
            $rows = query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['ok' => true, 'categories' => $categories, 'topics' => $rows], JSON_UNESCAPED_UNICODE);
            break;

        case 'forum_topic':
            $id = (int)($_REQUEST['id'] ?? ($input['id'] ?? 0));
            $topic = query("SELECT * FROM `global_forum_topics` WHERE `id`=?", [$id])->fetch(PDO::FETCH_ASSOC);
            if (!$topic) {
                echo json_encode(['ok' => false, 'error' => 'Konu bulunamadı.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            query("UPDATE `global_forum_topics` SET `views`=`views`+1 WHERE `id`=?", [$id]);
            $topic['views'] = (int)$topic['views'] + 1;
            $replies = query("SELECT * FROM `global_forum_replies` WHERE `topic_id`=? ORDER BY `created_at` ASC", [$id])->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['ok' => true, 'topic' => $topic, 'replies' => $replies], JSON_UNESCAPED_UNICODE);
            break;

        case 'forum_create_topic':
            if ($currUid <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Konu açmak için giriş yapmalısınız.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $cat = trim($input['category'] ?? 'genel');
            $catRow = null;
            try {
                $catRow = query("SELECT `slug`, `admin_only` FROM `global_forum_categories` WHERE `slug`=?", [$cat])->fetch(PDO::FETCH_ASSOC);
                if (!$catRow) {
                    $catRow = query("SELECT `slug`, `admin_only` FROM `global_forum_categories` WHERE `admin_only`=0 ORDER BY `sort_order` ASC, `id` ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                }
            } catch (Exception $e) {}
            if ($catRow) {
                if (!empty($catRow['admin_only'])) {
                    echo json_encode(['ok' => false, 'error' => 'Bu kategoriye yalnızca yöneticiler konu açabilir.'], JSON_UNESCAPED_UNICODE);
                    break;
                }
                $cat = $catRow['slug'];
            } else {
                $allowedCats = ['genel', 'strateji', 'krallik'];
                if (!in_array($cat, $allowedCats)) $cat = 'genel';
            }
            $title = trim($input['title'] ?? '');
            $content = trim($input['content'] ?? '');
            $imageUrl = portalHandleImageUpload('image_file', 'forum', $input['image_url'] ?? '');
            if (mb_strlen($title) < 3 || mb_strlen($content) < 5) {
                echo json_encode(['ok' => false, 'error' => 'Başlık en az 3, içerik en az 5 karakter olmalıdır.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $now = time();
            query(
                "INSERT INTO `global_forum_topics` (`category`, `title`, `content`, `image_url`, `author_uid`, `author_name`, `is_pinned`, `is_locked`, `views`, `created_at`, `updated_at`)
                 VALUES (?, ?, ?, ?, ?, ?, 0, 0, 1, ?, ?)",
                [$cat, $title, $content, $imageUrl, $currUid, $currUser ?: ('Oyuncu #' . $currUid), $now, $now]
            );
            echo json_encode(['ok' => true, 'id' => (int)$engine->sql->lastInsertId()], JSON_UNESCAPED_UNICODE);
            break;

        case 'forum_reply':
            if ($currUid <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Yanıt yazmak için giriş yapmalısınız.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $topicId = (int)($input['topic_id'] ?? 0);
            $content = trim($input['content'] ?? '');
            $topic = query("SELECT `id`, `is_locked` FROM `global_forum_topics` WHERE `id`=?", [$topicId])->fetch(PDO::FETCH_ASSOC);
            if (!$topic) {
                echo json_encode(['ok' => false, 'error' => 'Konu bulunamadı.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (!empty($topic['is_locked'])) {
                echo json_encode(['ok' => false, 'error' => 'Bu konu kilitlenmiştir.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (mb_strlen($content) < 2) {
                echo json_encode(['ok' => false, 'error' => 'Yanıt çok kısa.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $now = time();
            $replyImg = portalHandleImageUpload('image_file', 'forum', $input['image_url'] ?? '');
            query(
                "INSERT INTO `global_forum_replies` (`topic_id`, `content`, `image_url`, `author_uid`, `author_name`, `created_at`) VALUES (?, ?, ?, ?, ?, ?)",
                [$topicId, $content, $replyImg, $currUid, $currUser ?: ('Oyuncu #' . $currUid), $now]
            );
            query("UPDATE `global_forum_topics` SET `updated_at`=? WHERE `id`=?", [$now, $topicId]);
            echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
            break;

        case 'blog_list':
            $posts = query("SELECT * FROM `global_blog_posts` WHERE `is_active`=1 ORDER BY `published_at` DESC LIMIT 40")->fetchAll(PDO::FETCH_ASSOC);
            echo json_encode(['ok' => true, 'posts' => $posts], JSON_UNESCAPED_UNICODE);
            break;

        case 'wiki_list':
            $q = trim($_REQUEST['q'] ?? ($input['q'] ?? ''));
            $cat = trim($_REQUEST['category'] ?? ($input['category'] ?? 'all'));
            $sql = "SELECT * FROM `global_wiki_articles` WHERE 1=1";
            $params = [];
            if ($cat !== '' && $cat !== 'all') {
                $sql .= " AND `category` = ?";
                $params[] = $cat;
            }
            if ($q !== '') {
                $sql .= " AND (`title` LIKE ? OR `content` LIKE ?)";
                $params[] = "%{$q}%";
                $params[] = "%{$q}%";
            }
            $sql .= " ORDER BY `sort_order` ASC, `id` ASC";
            $articles = query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
            $cats = query("SELECT DISTINCT `category` FROM `global_wiki_articles` ORDER BY `category` ASC")->fetchAll(PDO::FETCH_COLUMN);
            echo json_encode(['ok' => true, 'articles' => $articles, 'categories' => $cats], JSON_UNESCAPED_UNICODE);
            break;

        case 'help_list':
            $q = trim($_REQUEST['q'] ?? ($input['q'] ?? ''));
            $sql = "SELECT * FROM `global_help_articles` WHERE 1=1";
            $params = [];
            if ($q !== '') {
                $sql .= " AND (`question` LIKE ? OR `answer` LIKE ?)";
                $params[] = "%{$q}%";
                $params[] = "%{$q}%";
            }
            $sql .= " ORDER BY `sort_order` ASC, `id` ASC";
            $faqs = query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
            $tickets = [];
            if ($currUid > 0) {
                $tickets = query("SELECT * FROM `global_help_tickets` WHERE `uid`=? ORDER BY `created_at` DESC LIMIT 20", [$currUid])->fetchAll(PDO::FETCH_ASSOC);
            }
            echo json_encode(['ok' => true, 'faqs' => $faqs, 'tickets' => $tickets], JSON_UNESCAPED_UNICODE);
            break;

        case 'help_create_ticket':
            if ($currUid <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Destek talebi göndermek için giriş yapmalısınız.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $subject = trim($input['subject'] ?? '');
            $message = trim($input['message'] ?? '');
            if (mb_strlen($subject) < 3 || mb_strlen($message) < 5) {
                echo json_encode(['ok' => false, 'error' => 'Konu ve mesaj alanlarını eksiksiz doldurun.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            query(
                "INSERT INTO `global_help_tickets` (`uid`, `username`, `subject`, `message`, `status`, `created_at`) VALUES (?, ?, ?, ?, 'open', ?)",
                [$currUid, $currUser ?: ('Oyuncu #' . $currUid), $subject, $message, time()]
            );
            echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
            break;

        case 'help_reply_ticket':
            if ($currUid <= 0) {
                echo json_encode(['ok' => false, 'error' => 'Mesaj göndermek için giriş yapmalısınız.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $ticketId = (int)($input['ticket_id'] ?? 0);
            $message = trim($input['message'] ?? '');
            if ($ticketId <= 0 || mb_strlen($message) < 2) {
                echo json_encode(['ok' => false, 'error' => 'Lütfen geçerli bir mesaj yazın.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $tkRow = query("SELECT * FROM `global_help_tickets` WHERE `id`=? AND `uid`=? LIMIT 1", [$ticketId, $currUid])->fetch(PDO::FETCH_ASSOC);
            if (!$tkRow) {
                echo json_encode(['ok' => false, 'error' => 'Destek talebi bulunamadı.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            if (($tkRow['status'] ?? '') === 'closed') {
                echo json_encode(['ok' => false, 'error' => 'Bu destek talebi kapatılmıştır, artık mesaj gönderilemez.'], JSON_UNESCAPED_UNICODE);
                break;
            }
            $senderLabel = $currUser ?: ('Oyuncu #' . $currUid);
            $updatedMsg = rtrim((string)$tkRow['message']) . "\n\n--- [" . date('d.m.Y H:i') . " - " . $senderLabel . "] ---\n" . $message;
            query("UPDATE `global_help_tickets` SET `message`=?, `status`='open' WHERE `id`=? AND `uid`=?", [$updatedMsg, $ticketId, $currUid]);
            echo json_encode(['ok' => true], JSON_UNESCAPED_UNICODE);
            break;

        case 'admin_notif_counts':
            $tkCnt = 0; $tkMax = 0; $rpCnt = 0; $rpMax = 0;
            try {
                $r1 = query("SELECT COUNT(*) AS cnt, COALESCE(MAX(id),0) AS max_id FROM `global_help_tickets` WHERE `status`='open'")->fetch(PDO::FETCH_ASSOC);
                if ($r1) { $tkCnt = (int)$r1['cnt']; $tkMax = (int)$r1['max_id']; }
            } catch (Throwable $e) {}
            try {
                $r2 = query("SELECT COUNT(*) AS cnt, COALESCE(MAX(id),0) AS max_id FROM `global_chat_reports` WHERE `status`='open'")->fetch(PDO::FETCH_ASSOC);
                if ($r2) { $rpCnt = (int)$r2['cnt']; $rpMax = (int)$r2['max_id']; }
            } catch (Throwable $e) {}
            echo json_encode(['ok' => true, 'open_tickets' => $tkCnt, 'latest_ticket_id' => $tkMax, 'open_reports' => $rpCnt, 'latest_report_id' => $rpMax]);
            break;

        default:
            echo json_encode(['ok' => false, 'error' => 'Bilinmeyen işlem.'], JSON_UNESCAPED_UNICODE);
            break;
    }
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
}
