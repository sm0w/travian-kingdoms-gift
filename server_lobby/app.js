/**************************/
/*        Library         */
/**************************/
process.on('uncaughtException', function (err) {
    console.error('Caught exception in server_lobby/app.js:', err);
});
process.on('unhandledRejection', function (reason, promise) {
    console.error('Unhandled Rejection at:', promise, 'reason:', reason);
});

var mysql = require('mysql2');
var express = require('express');
var app = express();
process.env.PORT = 8082;
var server = app.listen(process.env.PORT, function () {
    console.log('Listen on ' + process.env.PORT + '!!');
});
var io = require('socket.io')(server, {path: '/chat'});
var middleware = require('socketio-wildcard')();

io.use(middleware);
var config = {
    prefix: 'global_',
    debug: false,
};

var sql = mysql.createPool({
    host: 'localhost',
    user: 'root',
    password: '',
    database: 'travian5_new',
    waitForConnections: true,
    connectionLimit: 5
});

/**************************/
/*         Engine         */
/**************************/

var Travian = {};
Travian.socket = {
    clients: {},
    send: function (uid, data) {
        var cl = Travian.socket.clients[uid] || Travian.socket.clients[String(uid)];
        if (cl && cl.socket) {
            cl.socket.emit('message', data);
        }
    },
    sendAll: function (data) {
        for (var i in this.clients) {
            Travian.socket.send(i, data);
        }
    },
};

Travian.player = {
    index: {},
    join: function (uid, socket) {
        if (!uid) return;
        Travian.player.index[socket.id] = uid;
        Travian.socket.clients[uid] = {
            socket: socket
        };
    },
    left: function (socket) {
        var uid = Travian.player.index[socket.id];
        delete Travian.player.index[socket.id];
        if (uid && Travian.socket.clients[uid] && Travian.socket.clients[uid].socket === socket) {
            delete Travian.socket.clients[uid];
        }
    }
};

function query($sql, $params, $callback) {
    if (typeof $callback == "undefined") {
        if (typeof $params == "function") {
            $callback = $params;
            $params = [];
        } else {
            $callback = function () {};
        }
    }
    sql.query($sql, $params, $callback);
}

// Ensure global_nodejs queue table exists so lobby notifications work cleanly
query("CREATE TABLE IF NOT EXISTS `global_nodejs` (`id` INT AUTO_INCREMENT PRIMARY KEY, `uid` VARCHAR(32) NOT NULL DEFAULT '', `data` MEDIUMTEXT NOT NULL, `sent` TINYINT(1) NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

/**************************/
/*          Start         */
/**************************/

setInterval(function () {
    query("SELECT * FROM `" + config.prefix + "nodejs` WHERE `sent`<>1 ORDER BY `id` ASC LIMIT 50", [], function (err_n, res_n) {
        if (err_n || !res_n) return;
        for (var c = 0; c < res_n.length; c++) {
            try {
                var parsed = JSON.parse(res_n[c].data);
                if (res_n[c].uid != "") {
                    Travian.socket.send(res_n[c].uid, parsed);
                } else {
                    Travian.socket.sendAll(parsed);
                }
            } catch (e) {}
            query("DELETE FROM `" + config.prefix + "nodejs` WHERE `id`=?", [res_n[c].id]);
        }
    });
}, 500);

io.on('connect', function (socket) {
    socket.on('subscribe', function (data, fn) {
        if (typeof fn === 'function') {
            try { fn("ok"); } catch (e) {}
        }
        if (data && data.playerId) {
            Travian.player.join(data.playerId, socket);
        }
    });

    socket.on('chatCache', function (names, cb) {
        if (!Array.isArray(names)) return;
        var out = [];
        names.forEach(function (nm) {
            if (nm.indexOf('Collection:') === 0) {
                out.push({ name: nm, data: { operation: 1, cache: [] } });
            }
        });
        if (out.length > 0) {
            socket.emit('chatCache', { cache: out });
        }
        if (typeof cb === 'function') {
            try { cb({ cache: out }); } catch (e) {}
        }
    });

    socket.on('disconnect', function () {
        Travian.player.left(socket);
    });
});
