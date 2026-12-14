const fs = require('fs');

const content = fs.readFileSync('C:\\laragon\\www\\travian5\\cdn\\0.66\\js\\game.js', 'utf8');

const pos = content.indexOf("this.name = 'HeroFace'");
if (pos !== -1) {
    console.log(content.substring(pos - 600, pos + 800));
} else {
    console.log('HeroFace name not found in 0.66');
}
