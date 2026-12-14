const fs = require('fs');

const path066 = 'C:/laragon/www/travian5/cdn/0.66/templates.php';
const path120 = 'C:/laragon/www/travian5/cdn/0.120.30/templates.html';

let content066 = fs.readFileSync(path066, 'utf8');
const content120 = fs.readFileSync(path120, 'utf8');

// Parse all templates from 0.120.30: <script type="text/ng-template" id="tpl/...">...</script>
const tplRegex = /<script\s+type=["']text\/ng-template["']\s+id=["']([^"']+)["']>([\s\S]*?)<\/script>/gi;
const templates120 = new Map();
let m;
while ((m = tplRegex.exec(content120)) !== null) {
    templates120.set(m[1], m[0]);
}

// Find existing template IDs in 0.66
const existingIds = new Set();
const tpl066Regex = /id=["'](tpl\/[^"']+)["']/g;
while ((m = tpl066Regex.exec(content066)) !== null) {
    existingIds.add(m[1]);
}

let addedCount = 0;
let toAppend = '\n\n<!-- ====== INTEGRATED FROM OFFICIAL VERSION 0.120.30 ====== -->\n';

for (const [id, tplHtml] of templates120.entries()) {
    if (!existingIds.has(id)) {
        toAppend += tplHtml + '\n\n';
        addedCount++;
    }
}

if (addedCount > 0) {
    fs.writeFileSync(path066, content066 + toAppend, 'utf8');
    console.log(`Successfully merged ${addedCount} new templates from 0.120.30 into templates.php!`);
} else {
    console.log("All templates already exist.");
}
