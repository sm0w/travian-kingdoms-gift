const fs = require('fs');
const code = fs.readFileSync('C:/laragon/www/travian5/cdn/0.120.30/templates.php', 'utf8');
const search = 'id="tpl/user/partials/avatar_image.html"';
const idx = code.indexOf(search);
console.log('Found:', idx);
if (idx !== -1) {
    console.log(code.substring(idx - 20, idx + 400));
}
