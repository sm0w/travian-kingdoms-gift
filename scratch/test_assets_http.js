const http = require('http');

function fetch(url) {
    return new Promise((resolve, reject) => {
        http.get(url, (res) => {
            let data = '';
            res.on('data', chunk => data += chunk);
            res.on('end', () => resolve({ status: res.statusCode, data }));
        }).on('error', reject);
    });
}

async function test() {
    console.log('Testing http://ks1.localtest.me/ ...');
    const page = await fetch('http://ks1.localtest.me/');
    console.log('Index status:', page.status);
    
    // Check key assets
    const assets = [
        'http://ks1.localtest.me/cdn/0.120.30/js/game.js',
        'http://ks1.localtest.me/cdn/0.120.30/js/quests_version2.js',
        'http://ks1.localtest.me/cdn/0.120.30/lang/tr.js',
        'http://ks1.localtest.me/cdn/0.120.30/lang/tr_quests_version2.js',
        'http://ks1.localtest.me/cdn/0.120.30/layout/css/ltr.css',
        'http://ks1.localtest.me/cdn/0.120.30/templates.php',
        'http://mellon.localtest.me/tk/mellonModal.css',
        'http://mellon.localtest.me/tk/sdk-js.js'
    ];

    for (const a of assets) {
        try {
            const r = await fetch(a);
            console.log(`${r.status} : ${a} (${r.data.length} bytes)`);
        } catch (e) {
            console.error(`ERR: ${a} - ${e.message}`);
        }
    }
}

test();
