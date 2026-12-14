const fs = require('fs');

function findTpl(filePath) {
    const content = fs.readFileSync(filePath, 'utf8');
    const start = content.indexOf('id="tpl/header.html"');
    if (start === -1) return 'NOT FOUND';
    const end = content.indexOf('</script>', start);
    return content.substring(start, end);
}

console.log('=== 0.66 tpl/header.html ===');
console.log(findTpl('C:\\laragon\\www\\travian5\\cdn\\0.66\\templates.php'));

console.log('\n=== 0.120.30 tpl/header.html ===');
console.log(findTpl('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\templates.html'));
