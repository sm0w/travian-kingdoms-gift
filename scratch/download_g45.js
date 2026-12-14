const https = require('https');
const fs = require('fs');
const path = require('path');

const baseCdn = 'https://static.kingdoms.com/game/0.120.30/layout/images/building/';
const localBase = 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\layout\\images\\building\\';

const filesToDownload = [
    'thumb/g45_00.png',
    'thumb/g45_10.png',
    'thumb/g45_20.png',
    'thumb/construction/g45.png',
    'full/general/g45_00.png',
    'full/general/g45_10.png',
    'full/general/g45_20.png',
    'full/general/g45.png',
];

async function downloadFile(relPath) {
    const localPath = path.join(localBase, relPath);
    const dir = path.dirname(localPath);
    if (!fs.existsSync(dir)) fs.mkdirSync(dir, { recursive: true });
    
    const remoteUrl = baseCdn + relPath.replace(/\\/g, '/');
    
    return new Promise((resolve) => {
        https.get(remoteUrl, (res) => {
            if (res.statusCode === 200) {
                const fileStream = fs.createWriteStream(localPath);
                res.pipe(fileStream);
                fileStream.on('finish', () => {
                    fileStream.close();
                    console.log(`[OK 200] Downloaded: ${relPath} (${fs.statSync(localPath).size} bytes)`);
                    resolve(true);
                });
            } else {
                console.log(`[HTTP ${res.statusCode}] Not found: ${remoteUrl}`);
                resolve(false);
            }
        }).on('error', (err) => {
            console.error(`[ERR] ${relPath}: ${err.message}`);
            resolve(false);
        });
    });
}

async function run() {
    for (const f of filesToDownload) {
        await downloadFile(f);
    }
    // Also copy g45_00.png as g45.png in thumb if needed as fallback
    const g45_00 = path.join(localBase, 'thumb', 'g45_00.png');
    const g45_fallback = path.join(localBase, 'thumb', 'g45.png');
    if (fs.existsSync(g45_00) && !fs.existsSync(g45_fallback)) {
        fs.copyFileSync(g45_00, g45_fallback);
        console.log('Created thumb/g45.png fallback from g45_00.png');
    }
    console.log('Done downloading g45 building assets.');
}

run();
