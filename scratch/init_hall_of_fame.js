const mysql = require('C:/laragon/www/travian5/server/node_modules/mysql2');
const conn = mysql.createConnection({ host: '127.0.0.1', user: 'root', database: 'travian5_new' });

const schema = `
CREATE TABLE IF NOT EXISTS global_hall_of_fame (
  id int NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  category varchar(20) NOT NULL DEFAULT 'tr',
  image_type varchar(30) NOT NULL DEFAULT 'standard',
  start_date varchar(30) NOT NULL,
  end_date varchar(30) NOT NULL,
  players_count varchar(30) NOT NULL DEFAULT '0',
  winner_alliance varchar(100) DEFAULT '',
  winner_player varchar(100) DEFAULT '',
  top_attacker varchar(100) DEFAULT '',
  top_defender varchar(100) DEFAULT '',
  sort_order int NOT NULL DEFAULT 0,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
`;

conn.query(schema, (err) => {
    if (err) {
        console.error('Error creating table:', err);
        conn.end();
        return;
    }
    console.log('Table global_hall_of_fame created/verified.');

    conn.query('SELECT COUNT(*) as count FROM global_hall_of_fame', (err, rows) => {
        if (rows && rows[0] && rows[0].count === 0) {
            const initialData = [
                ['TR2, Nisan 2026', 'tr', 'standard', '28.04.2026', '14.10.2026', '536', 'LEGION', 'Spartacus (Seviye 100)', 'Nero', 'Leonidas', 1],
                ['TR1X3, Ağustos 2026', 'tr', 'speed', '11.08.2026', '04.10.2026', '633', 'ANADOLU', 'Sultan (Seviye 100)', 'AlpArslan', 'Fatih', 2],
                ['TR1NX3, Haziran 2026', 'tr', 'night', '09.06.2026', '13.08.2026', '941', 'GÖKTÜRK', 'BilgeKağan (Seviye 100)', 'Kürşad', 'Bumin', 3],
                ['TR1, Şubat 2026', 'tr', 'standard', '10.02.2026', '07.07.2026', '768', 'OTTOMAN', 'Barbaros (Seviye 100)', 'Yavuz', 'Kanuni', 4],
                ['TR2X3, Mart 2026', 'tr', 'speed', '24.03.2026', '18.05.2026', '1.388', 'BOZKURT', 'Asena (Seviye 100)', 'Attila', 'MeteHan', 5],
                ['TR2, Ekim 2025', 'tr', 'standard', '21.10.2025', '15.03.2026', '733', 'SELÇUKLU', 'Melikşah (Seviye 100)', 'ÇağrıBey', 'TuğrulBey', 6],
                ['COM1, Ocak 2026', 'com', 'standard', '15.01.2026', '20.06.2026', '2.450', 'IMPERIUM', 'Caesar (Seviye 100)', 'Maximus', 'Commodus', 7],
                ['COM2X3, Nisan 2026', 'com', 'speed', '10.04.2026', '12.06.2026', '3.120', 'VIKINGS', 'Ragnar (Seviye 100)', 'Bjorn', 'Ivar', 8]
            ];
            const insertSql = 'INSERT INTO global_hall_of_fame (name, category, image_type, start_date, end_date, players_count, winner_alliance, winner_player, top_attacker, top_defender, sort_order) VALUES ?';
            conn.query(insertSql, [initialData], (err) => {
                if (err) console.error('Insert error:', err);
                else console.log('Inserted default Hall of Fame records.');
                conn.end();
            });
        } else {
            console.log('Records exist in global_hall_of_fame:', rows[0].count);
            conn.end();
        }
    });
});
