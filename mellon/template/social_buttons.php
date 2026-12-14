<?php
$__siteCfgFile = dirname(__FILE__) . '/../../site_settings.json';
$__siteCfg = file_exists($__siteCfgFile) ? (json_decode(@file_get_contents($__siteCfgFile), true) ?: []) : [];
$__oauthCfg = $__siteCfg['social_oauth'] ?? [];
$__oauthDefs = [
    'google'    => ['label' => 'Google',    'bg' => '#ffffff', 'fg' => '#333333', 'border' => '#cccccc', 'svg' => '<svg width="16" height="16" viewBox="0 0 24 24"><path fill="#EA4335" d="M12 10.2v3.9h5.4c-.2 1.3-1.5 3.9-5.4 3.9-3.2 0-5.9-2.7-5.9-6s2.7-6 5.9-6c1.8 0 3.1.8 3.8 1.5l2.6-2.5C16.7 3.4 14.6 2.5 12 2.5 6.8 2.5 2.5 6.8 2.5 12s4.3 9.5 9.5 9.5c5.5 0 9.1-3.8 9.1-9.2 0-.6-.1-1.1-.2-1.6H12z"/></svg>'],
    'facebook'  => ['label' => 'Facebook',  'bg' => '#1877f2', 'fg' => '#ffffff', 'border' => '#166fe5', 'svg' => '<svg width="16" height="16" viewBox="0 0 24 24"><path fill="#fff" d="M13.5 21v-7.5h2.5l.4-3h-2.9V8.6c0-.9.3-1.5 1.5-1.5h1.6V4.4c-.3 0-1.3-.1-2.4-.1-2.4 0-4 1.4-4 4.1v2.1H8v3h2.2V21h3.3z"/></svg>'],
    'instagram' => ['label' => 'Instagram', 'bg' => '#e1306c', 'fg' => '#ffffff', 'border' => '#c13584', 'svg' => '<svg width="16" height="16" viewBox="0 0 24 24"><path fill="#fff" d="M7.5 2h9A5.5 5.5 0 0 1 22 7.5v9a5.5 5.5 0 0 1-5.5 5.5h-9A5.5 5.5 0 0 1 2 16.5v-9A5.5 5.5 0 0 1 7.5 2zm0 2A3.5 3.5 0 0 0 4 7.5v9A3.5 3.5 0 0 0 7.5 20h9a3.5 3.5 0 0 0 3.5-3.5v-9A3.5 3.5 0 0 0 16.5 4h-9zm4.5 3.5A4.5 4.5 0 1 1 7.5 12 4.5 4.5 0 0 1 12 7.5zm0 2A2.5 2.5 0 1 0 14.5 12 2.5 2.5 0 0 0 12 9.5zm5.25-3.25a1 1 0 1 1-1 1 1 1 0 0 1 1-1z"/></svg>'],
    'github'    => ['label' => 'GitHub',    'bg' => '#24292e', 'fg' => '#ffffff', 'border' => '#1b1f23', 'svg' => '<svg width="16" height="16" viewBox="0 0 24 24"><path fill="#fff" d="M12 2C6.48 2 2 6.58 2 12.26c0 4.54 2.87 8.39 6.84 9.75.5.09.68-.22.68-.49 0-.24-.01-.88-.01-1.73-2.78.62-3.37-1.37-3.37-1.37-.45-1.18-1.11-1.5-1.11-1.5-.91-.64.07-.63.07-.63 1 .07 1.53 1.06 1.53 1.06.9 1.57 2.35 1.12 2.92.86.09-.67.35-1.12.63-1.38-2.22-.26-4.56-1.14-4.56-5.08 0-1.12.39-2.04 1.03-2.76-.1-.26-.45-1.31.1-2.72 0 0 .84-.28 2.75 1.05A9.3 9.3 0 0 1 12 6.84c.85 0 1.71.12 2.51.35 1.91-1.33 2.75-1.05 2.75-1.05.55 1.41.2 2.46.1 2.72.64.72 1.03 1.64 1.03 2.76 0 3.95-2.34 4.82-4.57 5.07.36.32.68.94.68 1.9 0 1.37-.01 2.48-.01 2.82 0 .27.18.59.69.49A10.27 10.27 0 0 0 22 12.26C22 6.58 17.52 2 12 2z"/></svg>'],
    'apple'     => ['label' => 'Apple',     'bg' => '#000000', 'fg' => '#ffffff', 'border' => '#000000', 'svg' => '<svg width="16" height="16" viewBox="0 0 24 24"><path fill="#fff" d="M16.36 12.77c-.02-2.22 1.81-3.29 1.89-3.34-1.03-1.51-2.63-1.72-3.2-1.74-1.36-.14-2.66.8-3.35.8-.69 0-1.76-.78-2.9-.76-1.49.02-2.86.87-3.63 2.21-1.55 2.69-.4 6.67 1.11 8.85.74 1.07 1.62 2.27 2.78 2.23 1.11-.04 1.54-.72 2.89-.72 1.34 0 1.73.72 2.9.69 1.2-.02 1.96-1.09 2.69-2.16.85-1.24 1.2-2.44 1.22-2.5-.03-.01-2.38-.91-2.4-3.46zM14.15 6.33c.61-.74 1.03-1.78.91-2.81-.88.04-1.95.59-2.58 1.33-.56.65-1.06 1.7-.93 2.71.99.08 1.99-.5 2.6-1.23z"/></svg>'],
];
$__activeSocials = [];
foreach ($__oauthDefs as $__pk => $__pd) {
    if (!empty($__oauthCfg[$__pk]['enabled']) && !empty($__oauthCfg[$__pk]['client_id'])) {
        $__activeSocials[$__pk] = $__pd;
    }
}
?>
<?php if (!empty($__activeSocials)): ?>
<style>
    .tk-social-btn-row {
        display: flex;
        flex-wrap: wrap;
        justify-content: center;
        gap: 6px;
        margin: 8px 0 4px;
    }
    .tk-social-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 5px;
        padding: 6px 10px;
        border-radius: 4px;
        font-size: 12px;
        font-weight: 700;
        text-decoration: none !important;
        cursor: pointer;
        border: 1px solid;
        transition: opacity 0.15s;
    }
    .tk-social-btn:hover { opacity: 0.88; }
</style>
<div class="tk-social-btn-row">
    <?php foreach ($__activeSocials as $__pk => $__pd): ?>
    <a href="/oauth/start/<?= htmlspecialchars($__pk) ?>?msid=<?= htmlspecialchars($_SESSION['mellon_msid'] ?? '') ?>&amp;msname=msid"
       class="tk-social-btn"
       style="background:<?= $__pd['bg'] ?>;color:<?= $__pd['fg'] ?>;border-color:<?= $__pd['border'] ?>;"
       title="<?= htmlspecialchars($__pd['label']) ?>">
        <?= $__pd['svg'] ?>
        <span><?= htmlspecialchars($__pd['label']) ?></span>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>
