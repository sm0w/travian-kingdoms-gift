const mysql = require('C:/laragon/www/travian5/server/node_modules/mysql2');
const conn = mysql.createConnection({host:'127.0.0.1', user:'root', database:'travian5_new'});
conn.query('DESCRIBE s1_user', (err, rows) => {
    if (err) console.error(err);
    else {
        const questCols = rows.filter(r => r.Field.toLowerCase().includes('quest'));
        console.log(questCols);
    }
    conn.end();
});
