const mysql = require('C:/laragon/www/travian5/server/node_modules/mysql');
const conn = mysql.createConnection({host:'127.0.0.1', user:'root', password:'', database:'travian5'});
conn.query('DESCRIBE s1_village', (err, rows) => {
    if (err) console.error(err);
    else console.log(rows.map(r => r.Field + ' (' + r.Type + ')').join('\n'));
    conn.end();
});
