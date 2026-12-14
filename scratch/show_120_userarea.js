const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\templates.html', 'utf8');
const start = content.indexOf('id="tpl/mainlayout/userArea.html"');
const end = content.indexOf('</script>', start);
console.log(content.substring(start, end));
