const fs = require('fs');

const css = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.120.30\\layout\\css\\ltr.css', 'utf8');

let pos = 0;
while ((pos = css.indexOf('#userNameButton', pos)) !== -1) {
    console.log(`userNameButton in CSS at ${pos}:`);
    console.log(css.substring(Math.max(0, pos - 50), Math.min(css.length, pos + 250)));
    pos += 15;
}
