const fs = require('fs');
const path = require('path');

const srcDir = 'C:/laragon/www/travian5/cdn/0.120.30';
const dstDir = 'C:/laragon/www/travian5/cdn/0.66';

let copiedCount = 0;
let skippedCount = 0;

function copyMissing(relSub) {
    const s = path.join(srcDir, relSub);
    const d = path.join(dstDir, relSub);

    if (!fs.existsSync(s)) return;
    const items = fs.readdirSync(s);

    for (const item of items) {
        const srcItem = path.join(s, item);
        const dstItem = path.join(d, item);
        const stat = fs.statSync(srcItem);

        if (stat.isDirectory()) {
            if (!fs.existsSync(dstItem)) {
                fs.mkdirSync(dstItem, { recursive: true });
            }
            copyMissing(path.join(relSub, item));
        } else {
            // Don't overwrite existing files (to keep sprite coordinate compatibility with 0.66 CSS)
            if (!fs.existsSync(dstItem)) {
                fs.mkdirSync(path.dirname(dstItem), { recursive: true });
                fs.copyFileSync(srcItem, dstItem);
                copiedCount++;
            } else {
                skippedCount++;
            }
        }
    }
}

// Copy missing images and audio
copyMissing('layout/images');
copyMissing('audio');
copyMissing('layout/favicons');

console.log(`Copied ${copiedCount} new/missing assets from 0.120.30 to 0.66! (Skipped ${skippedCount} existing files)`);
