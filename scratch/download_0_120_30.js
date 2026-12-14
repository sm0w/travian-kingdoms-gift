const fs = require('fs');
const path = require('path');

const BASE_URL = 'https://static.kingdoms.com/game/0.120.30/';
const TARGET_DIR = 'C:\\laragon\\www\\travian5\\cdn\\0.120.30';

const coreFiles = [
    'templates.html',
    'js/game.js',
    'js/quests_version2.js',
    'js/ie-min.js',
    'lang/en.js',
    'lang/tr.js',
    'lang/de.js',
    'lang/ru.js',
    'lang/en_quests_version2.js',
    'lang/tr_quests_version2.js',
    'layout/css/ltr.css',
    'layout/css/rtl.css',
    'layout/css/ie.css',
    'layout/css/cheatSheetConfig.css'
];

async function ensureDir(filePath) {
    const dir = path.dirname(filePath);
    await fs.promises.mkdir(dir, { recursive: true });
}

async function downloadFile(relPath) {
    // clean relPath
    let clean = relPath.replace(/^(\.\.\/)+/, '').replace(/^\/+/, '');
    if (clean.includes('?')) clean = clean.split('?')[0];
    if (clean.includes('#')) clean = clean.split('#')[0];

    const outPath = path.join(TARGET_DIR, clean.replace(/\//g, path.sep));
    if (fs.existsSync(outPath) && fs.statSync(outPath).size > 0) {
        return { path: clean, status: 'exists' };
    }

    const url = BASE_URL + clean;
    try {
        const res = await fetch(url);
        if (!res.ok) {
            return { path: clean, status: `HTTP ${res.status}` };
        }
        const buf = Buffer.from(await res.arrayBuffer());
        await ensureDir(outPath);
        await fs.promises.writeFile(outPath, buf);
        return { path: clean, status: 'downloaded', size: buf.length };
    } catch (e) {
        return { path: clean, status: `error: ${e.message}` };
    }
}

async function main() {
    console.log("=== Phase 1: Downloading core files ===");
    for (const f of coreFiles) {
        const res = await downloadFile(f);
        console.log(`[Core] ${f}: ${res.status} ${res.size ? '(' + res.size + ' bytes)' : ''}`);
    }

    console.log("\n=== Phase 2: Scanning for asset URLs ===");
    const discoveredAssets = new Set();

    // 1. Scan ltr.css
    const ltrPath = path.join(TARGET_DIR, 'layout', 'css', 'ltr.css');
    if (fs.existsSync(ltrPath)) {
        const cssContent = fs.readFileSync(ltrPath, 'utf8');
        // Match url(...)
        const urlMatches = cssContent.matchAll(/url\s*\(\s*['"]?([^'")]+)['"]?\s*\)/gi);
        for (const m of urlMatches) {
            let u = m[1].trim();
            if (u.startsWith('data:')) continue;
            // CSS files are in layout/css/, so ../images/ becomes layout/images/
            if (u.startsWith('../')) {
                u = path.posix.normalize('layout/css/' + u);
            } else if (u.startsWith('/layout/') || u.startsWith('layout/')) {
                u = u.replace(/^\/+/, '');
            } else if (!u.startsWith('http')) {
                u = path.posix.normalize('layout/css/' + u);
            }
            if (u.includes('?')) u = u.split('?')[0];
            if (u.includes('#')) u = u.split('#')[0];
            discoveredAssets.add(u);
        }
    }

    // 2. Scan templates.html
    const tplPath = path.join(TARGET_DIR, 'templates.html');
    if (fs.existsSync(tplPath)) {
        const tplContent = fs.readFileSync(tplPath, 'utf8');
        const imgMatches = tplContent.matchAll(/(?:src|ng-src|background|url)\s*[:=]\s*['"]([^'"]+\.(?:png|jpg|jpeg|gif|svg|mp3|ogg|wav))['"]/gi);
        for (const m of imgMatches) {
            let u = m[1].trim();
            if (u.startsWith('data:')) continue;
            if (u.startsWith('http://') || u.startsWith('https://')) {
                if (u.includes('/0.120.30/')) {
                    u = u.split('/0.120.30/')[1];
                    discoveredAssets.add(u);
                }
            } else {
                u = u.replace(/^\/+/, '');
                discoveredAssets.add(u);
            }
        }
    }

    // 3. Scan game.js for common sprite/image paths
    const gamePath = path.join(TARGET_DIR, 'js', 'game.js');
    if (fs.existsSync(gamePath)) {
        const jsContent = fs.readFileSync(gamePath, 'utf8');
        const jsImgMatches = jsContent.matchAll(/['"]([a-zA-Z0-9_\-\/]+\.(?:png|jpg|jpeg|gif|svg|mp3|ogg|wav))['"]/gi);
        for (const m of jsImgMatches) {
            let u = m[1].trim();
            if (u.startsWith('layout/') || u.startsWith('audio/') || u.startsWith('favicons/')) {
                discoveredAssets.add(u);
            }
        }
    }

    // 4. Also add all known assets from cdn/0.66
    const base066 = 'C:\\laragon\\www\\travian5\\cdn\\0.66';
    function walk066(dir) {
        if (!fs.existsSync(dir)) return;
        const list = fs.readdirSync(dir);
        for (const item of list) {
            const full = path.join(dir, item);
            const stat = fs.statSync(full);
            if (stat.isDirectory()) {
                walk066(full);
            } else {
                const rel = path.relative(base066, full).replace(/\\/g, '/');
                if (!rel.startsWith('js/') && !rel.startsWith('lang/') && !rel.endsWith('.DS_Store')) {
                    discoveredAssets.add(rel);
                }
            }
        }
    }
    walk066(base066);

    console.log(`Discovered ${discoveredAssets.size} asset paths to download.`);

    console.log("\n=== Phase 3: Downloading assets concurrently ===");
    const assets = Array.from(discoveredAssets);
    const CONCURRENCY = 10;
    let completed = 0;
    let success = 0;
    let failed = 0;
    let existed = 0;

    async function worker(items) {
        for (const item of items) {
            const r = await downloadFile(item);
            completed++;
            if (r.status === 'downloaded') success++;
            else if (r.status === 'exists') existed++;
            else failed++;

            if (completed % 50 === 0 || completed === assets.length) {
                console.log(`Progress: ${completed}/${assets.length} (${success} downloaded, ${existed} cached, ${failed} failed)`);
            }
        }
    }

    const chunks = [];
    for (let i = 0; i < CONCURRENCY; i++) {
        chunks.push([]);
    }
    assets.forEach((item, idx) => {
        chunks[idx % CONCURRENCY].push(item);
    });

    await Promise.all(chunks.map(chunk => worker(chunk)));

    console.log("\n=== Download Complete! ===");
    console.log(`Total: ${completed}, Downloaded: ${success}, Cached: ${existed}, Failed/404: ${failed}`);
}

main().catch(console.error);
