const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\templates.php', 'utf8');

const pos = content.indexOf('id="tpl/mainlayout/userArea.html"');
console.log(content.substring(pos, pos + 1000));
