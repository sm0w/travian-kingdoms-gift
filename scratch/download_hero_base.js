const https = require('https');
const fs = require('fs');
const path = require('path');

const baseCdn = 'https://static.kingdoms.com/game/0.120.30/layout/images/heroAvatar/';
const localBase = 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\layout\\images\\heroAvatar\\';

const genders = ['male', 'female'];
const sizes = ['125x125', '350x350'];
const baseFiles = ['head.png', 'neck.png', 'dead.png'];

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
    for (const gender of genders) {
        for (const size of sizes) {
            for (const file of baseFiles) {
                const rel = path.join(gender, 'head', size, file);
                await downloadFile(rel);
            }
        }
    }
    console.log('Finished downloading base heroAvatar head files.');
}

run();
