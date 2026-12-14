const https = require('https');
const fs = require('fs');
const path = require('path');

const targets = [
    {
        url: 'https://www.kingdoms.com/css/ltr/mellonModal.css',
        dest: 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\layout\\css\\mellonModal.css',
        extraDest: 'C:\\laragon\\www\\travian5\\mellon\\tk\\mellonModal.css'
    },
    {
        url: 'https://mellon-t5.traviangames.com/game-assets/js/min/sdk-js.js',
        dest: 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\sdk-js.js',
        extraDest: 'C:\\laragon\\www\\travian5\\mellon\\tk\\sdk-js.js'
    },
    {
        url: 'https://static.kingdoms.com/game/0.120.30/lang/tr.js',
        dest: 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\lang\\tr.js'
    },
    {
        url: 'https://static.kingdoms.com/game/0.120.30/lang/tr_quests_version2.js',
        dest: 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\lang\\tr_quests_version2.js'
    },
    {
        url: 'https://static.kingdoms.com/game/0.120.30/js/quests_version2.js',
        dest: 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\quests_version2.js'
    },
    {
        url: 'https://static.kingdoms.com/game/0.120.30/js/game.js',
        dest: 'C:\\laragon\\www\\travian5\\cdn\\0.120.30\\js\\game.original.js' // save original first
    }
];

function download(item) {
    return new Promise((resolve, reject) => {
        console.log(`Downloading ${item.url}...`);
        const req = https.get(item.url, {
            headers: {
                'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
            }
        }, (res) => {
            if (res.statusCode >= 300 && res.statusCode < 400 && res.headers.location) {
                console.log(`Redirecting to ${res.headers.location}...`);
                item.url = res.headers.location;
                return download(item).then(resolve).catch(reject);
            }
            if (res.statusCode !== 200) {
                return reject(new Error(`Failed to download ${item.url}, status code: ${res.statusCode}`));
            }
            fs.mkdirSync(path.dirname(item.dest), { recursive: true });
            const file = fs.createWriteStream(item.dest);
            res.pipe(file);
            file.on('finish', () => {
                file.close(() => {
                    console.log(`Saved: ${item.dest} (${fs.statSync(item.dest).size} bytes)`);
                    if (item.extraDest) {
                        fs.mkdirSync(path.dirname(item.extraDest), { recursive: true });
                        fs.copyFileSync(item.dest, item.extraDest);
                        console.log(`Copied to: ${item.extraDest}`);
                    }
                    resolve();
                });
            });
        });
        req.on('error', (err) => {
            reject(err);
        });
    });
}

async function run() {
    for (const t of targets) {
        try {
            await download(t);
        } catch (e) {
            console.error(`Error downloading ${t.url}:`, e.message);
        }
    }
}

run();
