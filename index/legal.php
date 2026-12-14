<?php
include_once __DIR__ . "/../config.php";

$settingsFile = dirname(__FILE__) . '/../site_settings.json';
$settings = [];
if (file_exists($settingsFile)) {
    $settings = json_decode(file_get_contents($settingsFile), true) ?: [];
}

$page = isset($_GET['page']) ? strtolower(trim($_GET['page'])) : 'imprint';
$allowedPages = ['imprint', 'rules', 'terms', 'privacy'];
if (!in_array($page, $allowedPages)) {
    $page = 'imprint';
}

$legalData = $settings['legal_pages'][$page] ?? [
    'title' => ucfirst($page),
    'mode' => 'custom',
    'url' => '',
    'content' => '<p>Bu sayfa için içerik henüz girilmemiş.</p>'
];

$title = $legalData['title'] ?? ucfirst($page);
$mode = $legalData['mode'] ?? 'custom';
$url = $legalData['url'] ?? '';
$content = $legalData['content'] ?? '';

// If mode is URL and not embedded or requested to redirect
if ($mode === 'url' && !empty($url)) {
    if (isset($_GET['redirect']) || empty($_GET['iframe'])) {
        header("Location: " . $url);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?> - Travian Kingdoms</title>
    <link rel="stylesheet" href="http://cdn.localtest.me/vendor/fontawesome/css/all.min.css">
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: Roboto, -apple-system, BlinkMacSystemFont, "Segoe UI", Arial, sans-serif;
            background: #fbf8f2 url('<?= $cdn_url ?>startpage/live/img/ltr/bgPattern.png') repeat;
            color: #43372c;
            line-height: 1.6;
            padding: 24px;
        }
        .legal-card {
            max-width: 860px;
            margin: 0 auto;
            background: #fffdf9;
            border: 2px solid #d4c6b5;
            border-radius: 8px;
            box-shadow: 0 4px 16px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        .legal-header {
            background: linear-gradient(180deg, #ede3d2 0%, #dfd3bd 100%);
            border-bottom: 2px solid #c8b79e;
            padding: 20px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .legal-header h1 {
            font-size: 22px;
            font-weight: 700;
            color: #3e3328;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .legal-header h1 i {
            color: #7da100;
        }
        .legal-badge {
            display: inline-block;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            padding: 4px 10px;
            border-radius: 4px;
            background: #7da100;
            color: #fff;
            letter-spacing: 0.5px;
        }
        .legal-body {
            padding: 32px 36px;
            font-size: 14.5px;
            color: #4a3e33;
        }
        .legal-body h2 {
            font-size: 19px;
            color: #2b221a;
            margin-top: 18px;
            margin-bottom: 12px;
            padding-bottom: 6px;
            border-bottom: 1px dashed #d9cbba;
        }
        .legal-body h3 {
            font-size: 16px;
            color: #554433;
            margin-top: 16px;
            margin-bottom: 8px;
        }
        .legal-body p {
            margin-bottom: 14px;
        }
        .legal-body ul, .legal-body ol {
            margin-left: 24px;
            margin-bottom: 14px;
        }
        .legal-body strong {
            color: #2b221a;
        }
        .legal-body a {
            color: #689f38;
            text-decoration: underline;
        }
        .legal-footer {
            background: #f7f0e3;
            border-top: 1px solid #e0d2be;
            padding: 14px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12px;
            color: #8c7e6f;
        }
        .btn-tk {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: linear-gradient(180deg, #8cb838 0%, #689f38 50%, #548926 100%);
            border: 1px solid #3c6519;
            color: #fff !important;
            text-decoration: none !important;
            padding: 8px 16px;
            border-radius: 4px;
            font-weight: 600;
            font-size: 13px;
            cursor: pointer;
            box-shadow: 0 2px 4px rgba(0,0,0,0.15);
        }
        .btn-tk:hover {
            background: linear-gradient(180deg, #99cc3d 0%, #75b33f 50%, #5e992b 100%);
        }
        .external-redirect-box {
            text-align: center;
            padding: 40px 20px;
        }
        .external-redirect-box i {
            font-size: 48px;
            color: #8cb838;
            margin-bottom: 16px;
        }
    </style>
</head>
<body>
    <div class="legal-card">
        <div class="legal-header">
            <h1><i class="fa-solid fa-scroll"></i> <?= htmlspecialchars($title) ?></h1>
            <span class="legal-badge">Travian Kingdoms</span>
        </div>

        <div class="legal-body">
            <?php if ($mode === 'url' && !empty($url)): ?>
                <div class="external-redirect-box">
                    <div><i class="fa-solid fa-up-right-from-square"></i></div>
                    <h2 style="border:none;"><?= htmlspecialchars($title) ?></h2>
                    <p>Bu yasal doküman harici bir bağlantıda veya PDF formatında barındırılmaktadır.</p>
                    <p style="margin: 20px 0;">
                        <a href="<?= htmlspecialchars($url) ?>" target="_blank" class="btn-tk">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i> Dokümanı Aç: <?= htmlspecialchars($url) ?>
                        </a>
                    </p>
                </div>
            <?php else: ?>
                <?= $content ?>
            <?php endif; ?>
        </div>

        <div class="legal-footer">
            <span>&copy; <?= date('Y') ?> Travian Games GmbH &bull; Tüm hakları saklıdır.</span>
            <?php if (!empty($url)): ?>
                <a href="<?= htmlspecialchars($url) ?>" target="_blank" style="color: #689f38; text-decoration:none;">
                    <i class="fa-solid fa-link me-1"></i> Orjinal Bağlantı
                </a>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
