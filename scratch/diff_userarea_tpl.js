const fs = require('fs');

function extractTpl(filePath, id) {
    const content = fs.readFileSync(filePath, 'utf8');
    const start = content.indexOf(`id="${id}"`);
    if (start === -1) return 'NOT FOUND';
    const end = content.indexOf('</script>', start);
    return content.substring(start, end);
}

console.log('=== 0.66 ===\n', extractTpl('C:\\laragon\\www\\travian5\\cdn\\0.66\\templates.php', 'tpl/mainlayout/userArea.html'));
console.log('\n=== 0.120.30 ===\n', extractTpl('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\templates.html', 'tpl/mainlayout/userArea.html'));
