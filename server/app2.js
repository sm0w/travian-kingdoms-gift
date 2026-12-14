/**************************/
/*        Library         */
/**************************/
process.on('uncaughtException', function (err) {
    console.error('Caught exception in server/app2.js:', err);
});
process.on('unhandledRejection', function (reason, promise) {
    console.error('Unhandled Rejection at:', promise, 'reason:', reason);
});
var async = require("async");
var mysql = require('mysql2');
var express = require('express');
var app = express();
process.env.PORT = 8081;
var server = app.listen(process.env.PORT, function () {
    console.log('Listen on ' + process.env.PORT + '!!');
});
var io = require('socket.io')(server, {path: '/chat'});
var middleware = require('socketio-wildcard')();
io.use(middleware);
config = {
    prefix: 's1_',
    debug: true,
}

var sql = mysql.createPool({
    host: 'localhost',
    user: 'root',
    password: '',
    database: 'travian5_new',
    waitForConnections: true,
    connectionLimit: 10
});
/**************************/
/*         Engine         */
/**************************/

// operation
//  1 = REPLACE
//  2 = ADD
//  3 = REMOVE
//  4 = INNER UPDATE
//  5 = ADD OR REPLACE

var Travian = {}
Travian.socket = {
    clients: {},
    send: function (uid, data) {
        var client = Travian.socket.clients[uid] || Travian.socket.clients[String(uid)] || Travian.socket.clients[parseInt(uid)];
        if (client && client.socket) {
            console.log('[NODE SEND SUCCESS] to uid=' + uid);
            client.socket.emit('message', data);
        } else {
            console.log('[NODE SEND FAILED] uid=' + uid + ' not found in clients: ' + JSON.stringify(Object.keys(Travian.socket.clients)));
        }
    },
    clientsByPrefix: {},
    sendForPrefix: function (prefix, uid, data) {
        var map = (Travian.socket.clientsByPrefix && Travian.socket.clientsByPrefix[prefix]) || {};
        var client = map[uid] || map[String(uid)] || map[parseInt(uid)];
        if (client && client.socket) {
            client.socket.emit('message', data);
            return;
        }
        if (prefix === config.prefix) {
            Travian.socket.send(uid, data);
        }
    },
    sendAllForPrefix: function (prefix, data) {
        var map = (Travian.socket.clientsByPrefix && Travian.socket.clientsByPrefix[prefix]) || {};
        for (var i in map) {
            if (map[i] && map[i].socket) map[i].socket.emit('message', data);
        }
    },
    sendAll: function (data) {
        for (var i in this.clients) {
            Travian.socket.send(i, data);
        }
    },
}

Travian.player = {
    index: {},
    join: function (uid, socket) {
        var pfx = socket.serverPrefix || config.prefix;
        Travian.player.index[socket.id] = uid;
        query("UPDATE `" + pfx + "user` SET `online`=? WHERE `uid`=?", [1, uid]);
        Travian.socket.clients[uid] = {
            socket: socket,
            prefix: pfx
        };
        if (!Travian.socket.clientsByPrefix[pfx]) Travian.socket.clientsByPrefix[pfx] = {};
        Travian.socket.clientsByPrefix[pfx][uid] = { socket: socket };
    },
    left: function (socket) {
        var pfx = socket.serverPrefix || config.prefix;
        query("UPDATE `" + pfx + "user` SET `online`=? WHERE `uid`=?", [0, Travian.player.index[socket.id]]);
    }
};
Travian.world = {
    id2xy: function (a) {
        return 0 > a || null === a ? {x: 0, y: 0} : {x: a % 32768 - 16384, y: Math.floor(a / 32768) - 16384}
    },
    xy2id: function (a, c) {
        return a + 16384 + 32768 * (c + 16384)
    }
};
Travian.user = {
    get: function (uid, cb) {
        var rr = [];
        async.parallel([
            (callback) => {
                query("SELECT * FROM `" + config.prefix + "user` WHERE `uid`=?;", [uid], (err_u, res_u) => {
                    rr = res_u[0];
                    callback();
                });
            }
        ], () => {
            typeof cb == "function" ? cb(rr) : false;
        });
        return rr;
    },
    serial: function (uid, cb) {
        async.parallel([
            (callback) => {
                query("SELECT * FROM `" + config.prefix + "user` WHERE `uid`=?;", [uid], (err_u, res_u) => {
                    callback(null, res_u[0]);
                    query("UPDATE `" + config.prefix + "user` SET `serial`=`serial`+1 WHERE `uid`=?;", [uid]);
                });
            }
        ], (err, res) => {
            typeof cb == "function" ? cb(res[0].serial) : false;
        });
    }
};
//
//["chatCache",{"cache":[{"name":"Collection:ChatInbox:","data":{"cache":[{"name":"ChatInbox:1.9327.2386","data":{"_id":"9327:1.9327.2386","roomId":"1.9327.2386","myPlayerId":"9327","group":"","linePlayerId":"2386","linePlayerName":"phoomin009","line":"tesst","timestamp":1503994474624,"lastTimestamp":1503994474624,"unread":1,"lastOwnRead":1503994417728,"lastOtherRead":1503994120634,"playersRead":{},"closed":false,"closedBy":0,"ignoreUntil":0}}],"operation":5}}]}]
//["chatCache",{"cache":[{"name":"Collection:ChatInbox:","data":{"cache":[{"name":"ChatInbox:1.9327.2386","data":{"_id":"9327:1.9327.2386","roomId":"1.9327.2386","myPlayerId":"9327","group":"","linePlayerId":"2386","linePlayerName":"phoomin009","line":"test","timestamp":1503994487090,"lastTimestamp":1503994487090,"unread":1,"lastOwnRead":1503994475506,"lastOtherRead":1503994475507,"playersRead":{},"closed":false,"closedBy":0,"ignoreUntil":0}}],"operation":5}}]}]
//
//["chatCache",{"cache":[{"name":"ChatInbox:1.9327.2386","data":{"_id":"9327:1.9327.2386","roomId":"1.9327.2386","myPlayerId":"9327","group":"","linePlayerId":"2386","linePlayerName":"phoomin009","line":"tesst","timestamp":1503994474624,"lastTimestamp":1503994474624,"unread":0,"lastOwnRead":1503994475506,"lastOtherRead":1503994475507,"playersRead":{},"closed":false,"closedBy":0,"ignoreUntil":0}}]}]
//["chatCache",{"cache":[{"name":"ChatInbox:1.9327.2386","data":{"_id":"9327:1.9327.2386","roomId":"1.9327.2386","myPlayerId":"9327","group":"","linePlayerId":"2386","linePlayerName":"phoomin009","line":"test","timestamp":1503994487090,"lastTimestamp":1503994487090,"unread":1,"lastOwnRead":1503994475506,"lastOtherRead":1503994487654,"playersRead":{},"closed":false,"closedBy":0,"ignoreUntil":0}}]}]
Travian.chat = {
    joinedRooms: {}, // uid -> Set of roomIds
    roomMembers: {}, // roomId -> Set of uids
    roomLastRead: {}, // uid -> { roomId: timestampMs }
    getRoomLastRead: function (uid, roomId) {
        uid = String(uid);
        roomId = String(roomId);
        if (!this.roomLastRead[uid]) this.roomLastRead[uid] = {};
        if (!this.roomLastRead[uid][roomId]) {
            this.roomLastRead[uid][roomId] = Date.now();
        }
        return this.roomLastRead[uid][roomId];
    },
    setRoomLastRead: function (uid, roomId, ts) {
        uid = String(uid);
        roomId = String(roomId);
        if (!this.roomLastRead[uid]) this.roomLastRead[uid] = {};
        this.roomLastRead[uid][roomId] = ts || Date.now();
        return this.roomLastRead[uid][roomId];
    },
    parsePlayersRead: function (raw) {
        if (!raw) return {};
        if (typeof raw === 'object') return raw;
        try {
            var parsed = JSON.parse(raw);
            return (parsed && typeof parsed === 'object') ? parsed : {};
        } catch (e) {
            return {};
        }
    },
    ensureJoinedRoom: function (uid, roomId) {
        if (!uid || !roomId) return;
        uid = String(uid);
        roomId = String(roomId);
        if (!this.joinedRooms[uid]) this.joinedRooms[uid] = new Set();
        this.joinedRooms[uid].add(roomId);
        if (!this.roomMembers[roomId]) this.roomMembers[roomId] = new Set();
        this.roomMembers[roomId].add(uid);
    },
    removeJoinedRoom: function (uid, roomId) {
        if (!uid || !roomId) return;
        uid = String(uid);
        roomId = String(roomId);
        if (this.joinedRooms[uid]) this.joinedRooms[uid].delete(roomId);
        if (this.roomMembers[roomId]) this.roomMembers[roomId].delete(uid);
    },
    emitJoinedRooms: function (uid, socket) {
        if (!uid || !socket) return;
        uid = String(uid);
        var rooms = this.joinedRooms[uid] ? Array.from(this.joinedRooms[uid]) : [];
        var self = this;
        var cacheList = rooms.map(function (rid) {
            return {
                name: 'ChatRoom:' + rid,
                data: {
                    _id: uid + ':' + rid,
                    roomId: rid,
                    roomType: parseInt(String(rid).split('.')[0], 10) || 4,
                    lastRead: self.getRoomLastRead(uid, rid),
                    closed: false,
                    joined: true,
                    playerId: parseInt(uid, 10) || uid
                }
            };
        });
        socket.emit('chatCache', {
            cache: [
                {
                    name: 'Collection:ChatRoom:',
                    data: {
                        operation: 1,
                        cache: cacheList
                    }
                }
            ]
        });
    },
    emitRoomUsers: function (roomId, targetSocket) {
        if (!roomId) return;
        roomId = String(roomId);
        var members = this.roomMembers[roomId] ? Array.from(this.roomMembers[roomId]) : [];
        var emitToTargets = function (usersCache) {
            var payload = {
                cache: [
                    {
                        name: 'Collection:ChatRoomUser:' + roomId,
                        data: {
                            operation: 1,
                            cache: usersCache
                        }
                    }
                ]
            };
            if (targetSocket) {
                targetSocket.emit('chatCache', payload);
            } else {
                members.forEach(function (muid) {
                    var cl = Travian.socket.clients[muid] || Travian.socket.clients[parseInt(muid, 10)];
                    if (cl && cl.socket) cl.socket.emit('chatCache', payload);
                });
            }
        };
        if (members.length === 0) {
            emitToTargets([]);
            return;
        }
        var intIds = members.map(function (x) { return parseInt(x, 10); }).filter(function (x) { return !isNaN(x); });
        if (intIds.length === 0) {
            emitToTargets([]);
            return;
        }
        query("SELECT `uid`, `username`, `kingdom` FROM `" + config.prefix + "user` WHERE `uid` IN (" + intIds.join(',') + ")", [], function (err, rows) {
            if (err || !rows) {
                emitToTargets([]);
                return;
            }
            var usersCache = rows.map(function (u) {
                return {
                    name: 'ChatRoomUser:' + u.uid,
                    data: {
                        playerId: u.uid,
                        name: u.username,
                        online: true,
                        status: 1,
                        kingStatus: "0",
                        kingdomId: String(u.kingdom || 0),
                        kingdomRole: "0",
                        lastClick: "1"
                    }
                };
            });
            emitToTargets(usersCache);
        });
    },
    broadcastPublicLine: function (roomId, lineId) {
        roomId = String(roomId);
        Travian.chat.getLine(lineId, function (Ldata) {
            if (!Ldata) return;
            Travian.chat.formLine(Ldata, function (form) {
                var payload = {
                    cache: [
                        {
                            name: 'Collection:ChatLine:' + roomId,
                            data: {
                                operation: 5,
                                cache: [form]
                            }
                        }
                    ]
                };
                var members = Travian.chat.roomMembers[roomId] ? Array.from(Travian.chat.roomMembers[roomId]) : [];
                var sentUids = {};
                members.forEach(function (muid) {
                    var cl = Travian.socket.clients[muid] || Travian.socket.clients[parseInt(muid, 10)];
                    if (cl && cl.socket) {
                        cl.socket.emit('chatCache', payload);
                        sentUids[String(muid)] = true;
                    }
                });
                // Always ensure sender receives their own message
                if (Ldata.from && !sentUids[String(Ldata.from)]) {
                    var senderCl = Travian.socket.clients[Ldata.from] || Travian.socket.clients[String(Ldata.from)];
                    if (senderCl && senderCl.socket) senderCl.socket.emit('chatCache', payload);
                }
            });
        });
    },
    formRoom: function (data, uid, cb) {
        var form = {};
        if (!data) {
            typeof cb == "function" ? cb(null) : false;
            return form;
        }
        var uidStr = String(uid);
        var otherUidStr = (String(data.from) === uidStr) ? String(data.to) : String(data.from);
        var playersRead = Travian.chat.parsePlayersRead(data.playersRead);
        var lastOwnRead = parseInt(playersRead[uidStr] || 0, 10) || 0;
        var lastOtherRead = parseInt(playersRead[otherUidStr] || 0, 10) || 0;

        query(
            "SELECT " +
            "(SELECT COUNT(*) FROM `" + config.prefix + "chat_line` WHERE `room`=? AND `from`!=? AND CAST(`time` AS UNSIGNED) > ?) AS unreadCnt, " +
            "(SELECT `from` FROM `" + config.prefix + "chat_line` WHERE `room`=? ORDER BY `id` DESC LIMIT 1) AS lastFrom, " +
            "(SELECT `text` FROM `" + config.prefix + "chat_line` WHERE `room`=? ORDER BY `id` DESC LIMIT 1) AS lastText, " +
            "(SELECT `time` FROM `" + config.prefix + "chat_line` WHERE `room`=? ORDER BY `id` DESC LIMIT 1) AS lastTime",
            [data.roomId, uid, lastOwnRead, data.roomId, data.roomId, data.roomId],
            function (err_cnt, res_cnt) {
                var row = (!err_cnt && res_cnt && res_cnt[0]) ? res_cnt[0] : {};
                var unreadCount = Math.max(0, parseInt(row.unreadCnt || 0, 10) || 0);
                var linePlayerId = row.lastFrom || data.from;
                var lineText = (row.lastText !== null && row.lastText !== undefined) ? row.lastText : (data.line || "");
                var lineTs = parseInt(row.lastTime || data.time || 0, 10) || Date.now();

                Travian.user.get(linePlayerId, (user) => {
                    form = {
                        name: "ChatInbox:" + data.roomId,
                        data: {
                            _id: uid + ":" + data.roomId,
                            roomId: data.roomId,
                            group: "",
                            line: lineText,
                            linePlayerId: String(linePlayerId),
                            linePlayerName: user ? user.username : "Oyuncu",
                            myPlayerId: String(uid),
                            unread: unreadCount,
                            closed: Boolean(parseInt(data.close || 0, 10)),
                            closedBy: parseInt(data.closeby || 0, 10) || 0,
                            ignoreUntil: 0,
                            lastOtherRead: lastOtherRead,
                            lastOwnRead: lastOwnRead,
                            lastTimestamp: lineTs,
                            timestamp: lineTs,
                            playersRead: playersRead,
                        }
                    };
                    typeof cb == "function" ? cb(form) : false;
                });
            }
        );
        return form;
    },
    formLine: function (data, cb) {
        var form = {};
        if (!data) {
            typeof cb == "function" ? cb(null) : false;
            return form;
        }
        Travian.user.get(data.from, (user) => {
            form = {
                name: "ChatLine:" + data.time,
                data: {
                    _id: data.id + "_" + data.room + "_" + data.time,
                    id: data.id,
                    roomId: data.room,
                    isFirst: true,
                    playerId: data.from,
                    playerName: user ? user.username : "Oyuncu",
                    text: data.text,
                    timestamp: parseInt(data.time, 10) || Date.now()
                }
            };
            typeof cb == "function" ? cb(form) : false;
        });
        return form;
    },
    openRoom: function (type, from, to, line, cb) {
        var timestamp = Date.now();
        var roomId = `${type}.${from}.${to}`;
        var playersRead = {};
        playersRead[String(from)] = timestamp;
        query(
            "INSERT INTO `" + config.prefix + "chat_room` (`roomId`,`type`,`from`,`to`,`line`,`close`,`closeby`,`lastOtherRead`,`lastOwnRead`,`time`,`playersRead`) VALUES (?,?,?,?,?,0,0,'0',?,?,?);",
            [roomId, type, from, to, line || '', String(timestamp), String(timestamp), JSON.stringify(playersRead)],
            (err) => {
                if (err) console.log(err);
                if (typeof cb === 'function') cb(err, roomId);
            }
        );
    },
    getRoom: function (roomId, cb) {
        var room = [];
        async.parallel([
            (callback) => {
                query("SELECT * FROM `" + config.prefix + "chat_room` WHERE `roomId`=?;", [roomId], (err, r) => {
                    room = r[0];
                    callback();
                });
            }
        ], () => {
            cb(room);
        });
    },
    getLine: function (id, cb) {
        var rl = [];
        async.parallel([
            (callback) => {
                query("SELECT * FROM `" + config.prefix + "chat_line` WHERE `id`=?;", [id], (err, r) => {
                    rl = r[0];
                    callback();
                });
            }
        ], () => {
            cb(rl);
        });
    },
    addLine: function (room, from, text, cb) {
        var lineId = false;
        var timestamp = Date.now();
        query("INSERT INTO `" + config.prefix + "chat_line` SET ?", {room: room, from: from, text: text, time: timestamp}, (err, res) => {
            if (!err && res) {
                console.log(`Last add ${res.insertId}`);
                lineId = res.insertId;
            }
            var rType = parseInt(String(room).split('.')[0], 10);
            if (rType === 1) {
                Travian.chat.getRoom(room, function (roomData) {
                    if (roomData) {
                        var pr = Travian.chat.parsePlayersRead(roomData.playersRead);
                        pr[String(from)] = timestamp;
                        query(
                            "UPDATE `" + config.prefix + "chat_room` SET `line`=?, `time`=?, `playersRead`=? WHERE `roomId`=?;",
                            [text, String(timestamp), JSON.stringify(pr), room],
                            function () {
                                typeof cb == "function" ? cb(lineId) : false;
                            }
                        );
                    } else {
                        typeof cb == "function" ? cb(lineId) : false;
                    }
                });
            } else {
                Travian.chat.setRoomLastRead(from, room, timestamp);
                typeof cb == "function" ? cb(lineId) : false;
            }
        });
        return lineId;
    },
    getAllLine: async function (room, from, socket, line) {
        if (!room || !socket) return;
        query("SELECT * FROM `" + config.prefix + "chat_line` WHERE `room`=? ORDER BY `id` ASC LIMIT 100;", [room], (err_r, res_l) => {
            var r = [];
            if (err_r || !res_l || res_l.length === 0) {
                socket.emit('chatCache', {
                    cache: [
                        {
                            name: 'Collection:ChatLine:' + room,
                            data: {
                                operation: 1,
                                cache: [],
                            }
                        }
                    ]
                });
                return;
            }
            async.eachSeries(res_l, (item, callback) => {
                Travian.chat.formLine(item, (form) => {
                    if (form) r.push(form);
                    callback();
                });
            }, (err) => {
                socket.emit('chatCache', {
                    cache: [
                        {
                            name: 'Collection:ChatLine:' + room,
                            data: {
                                operation: 1,
                                cache: r,
                            }
                        }
                    ]
                });
            });
        });
    },
    getInbox: function (from, socket) {
        query("SELECT * FROM `" + config.prefix + "chat_room` WHERE `from`=? OR `to`=?;", [from, from], (err_r, res_r) => {
            var r = [];
            async.each(res_r, (item, callback) => {
                query("SELECT * FROM `" + config.prefix + "user` WHERE `uid`=?;", [item.from], (err_u, res_u) => {
                    Travian.chat.formRoom(item, Travian.player.index[socket.id], (form) => {
                        r.push(form);
                        callback();
                    });

                });
            }, (err) => {
                r = {
                    cache: [
                        {
                            name: 'Collection:ChatInbox:',
                            data: {
                                operation: 1,
                                cache: r,
                            },
                        }
                    ]
                };
                socket.emit('chatCache', r);
            });
        });
    },
    sendNotifLine: function (uid, data) {
        if (typeof Travian.socket.clients[uid] != "undefined") {
            if (typeof Travian.socket.clients[uid].socket == "object") {
                if (typeof data != "object") {
                    Travian.chat.getLine(data, (Ldata) => {
                        Travian.chat.getRoom(Ldata.room, (Rdata) => {
                            if (!Rdata) return;
                            Travian.chat.formRoom(Rdata, uid, (form) => {
                                if (!form) return;
                                Travian.socket.clients[uid].socket.emit('chatCache', {
                                    cache: [
                                        {
                                            name: 'Collection:ChatInbox:',
                                            data: {
                                                operation: 5,
                                                cache: [
                                                    form
                                                ],
                                            },
                                        }
                                    ]
                                });
                            });
                            Travian.chat.formLine(Ldata, (form) => {
                                if (!form) return;
                                Travian.socket.clients[uid].socket.emit('chatCache', {
                                    cache: [
                                        {
                                            name: 'Collection:ChatLine:' + Ldata.room,
                                            data: {
                                                operation: 5,
                                                cache: [
                                                    form
                                                ],
                                            }
                                        }
                                    ]
                                });
                            });
                        });
                    });
                } else {
                    var Ldata = data;
                    Travian.chat.formLine(Ldata, (form) => {
                        Travian.socket.clients[uid].socket.emit('chatCache', {
                            cache: [
                                {
                                    name: 'Collection:ChatLine:' + Ldata.room,
                                    data: {
                                        operation: 5,
                                        cache: [
                                            form
                                        ],
                                    }
                                }
                            ]
                        });
                    });
                }
            }
        }
    },
}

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
/**************************/
/*          Start         */
/**************************/

var activeServers = [{ prefix: config.prefix, folder: '' }];
function refreshActiveServers() {
    query("SELECT `prefix`, `folder` FROM `global_server_data` WHERE `installed`=1", [], function (err, rows) {
        if (!err && rows && rows.length > 0) {
            activeServers = rows;
        }
    });
}
refreshActiveServers();
setInterval(refreshActiveServers, 5000);

function resolvePrefixForHost(host) {
    if (!host) return config.prefix;
    var cleanHost = String(host).toLowerCase().split(':')[0];
    for (var i = 0; i < activeServers.length; i++) {
        var f = String(activeServers[i].folder || '').toLowerCase();
        if (f && f.indexOf(cleanHost) !== -1) {
            return activeServers[i].prefix;
        }
    }
    var m = cleanHost.match(/^k([a-z0-9_]+)\./);
    if (m && m[1]) {
        return m[1] + '_';
    }
    return config.prefix;
}

setInterval(function () {
    activeServers.forEach(function (srv) {
        var pfx = srv.prefix;
        query("SELECT * FROM `" + pfx + "nodejs` WHERE `sent`<>1 ORDER BY `id` ASC", [], function (err_n, res_n) {
            if (err_n || !res_n) return;
            for (var c in res_n) {
                var parsed = JSON.parse(res_n[c].data);
                if (res_n[c].uid != "") {
                    Travian.socket.sendForPrefix(pfx, res_n[c].uid, parsed);
                } else {
                    Travian.socket.sendAllForPrefix(pfx, parsed);
                }
                query("DELETE FROM `" + pfx + "nodejs` WHERE `id`=?", [res_n[c].id]);
                config.debug ? console.log('Send node (' + pfx + ') with delete data...') : '';
            }
        });
    });
}, 250);
function logs(msg) {
    var argumentsArray = [].slice.apply(arguments);
    console.log("=============================================");
    argumentsArray.forEach(function (value) {
        console.log(value);
    });
}

io.on('connect', function (socket) {
    socket.serverPrefix = resolvePrefixForHost(socket.handshake && socket.handshake.headers ? socket.handshake.headers.host : '');
    console.log('[SOCKET CONNECTED]', socket.id, 'prefix=' + socket.serverPrefix);
    socket.on('subscribe', function (data, fn) {
        console.log('[SOCKET SUBSCRIBE]', socket.id, data);
        if (typeof fn === 'function') {
            try { fn(); } catch(e) { console.error('fn error:', e); }
        }
        if (data && data.playerId) {
            Travian.player.join(data.playerId, socket);
            console.log('[SOCKET JOINED] uid=' + data.playerId + ', clients=' + Object.keys(Travian.socket.clients));
        } else {
            console.warn('[SOCKET SUBSCRIBE NO PLAYERID]', data);
        }
    });
    socket.on('*', function (data) {
        logs(data);
    });
    socket.on('disconnect', function () {
        Travian.player.left(socket);
    });
    socket.on('missedPackets', function (data) {
        /*query("UPDATE `" + config.prefix + "user` SET `serial`=? WHERE `uid`=?", [data.to + 1, Travian.player.index[socket.id]], function () {
         socket.emit('message', {
         event: [
         {
         name: 'pong',
         data: 1
         }
         ],
         missedPackets: {
         from: data.from,
         to: data.to
         },
         response: [],
         serial: data.to + 1,
         ts: (new Date()).getTime()
         });
         });*/
    });
    socket.on('chat', function (action, data) {
        var uid = Travian.player.index[socket.id];
        if (!uid) return;
        console.log('[CHAT ACTION]', action, 'uid=' + uid, data);

        if (action == 'joinRoom') {
            var roomId = (typeof data === 'object' && data !== null) ? data.roomId : data;
            if (roomId) {
                Travian.chat.ensureJoinedRoom(uid, roomId);
                Travian.chat.emitJoinedRooms(uid, socket);
                Travian.chat.getAllLine(roomId, uid, socket);
                Travian.chat.emitRoomUsers(roomId, null);
            }
        } else if (action == 'enterRoom') {
            var roomId = (typeof data === 'object' && data !== null) ? data.roomId : data;
            if (roomId) {
                Travian.chat.ensureJoinedRoom(uid, roomId);
                Travian.chat.getAllLine(roomId, uid, socket);
                Travian.chat.emitRoomUsers(roomId, socket);
            }
        } else if (action == 'getRoomOnlinePlayers') {
            var roomId = (typeof data === 'object' && data !== null) ? data.roomId : data;
            if (roomId) {
                Travian.chat.emitRoomUsers(roomId, socket);
            }
        } else if (action == 'leaveRoom') {
            var roomId = (typeof data === 'object' && data !== null) ? data.roomId : data;
            if (roomId) {
                Travian.chat.removeJoinedRoom(uid, roomId);
                Travian.chat.emitJoinedRooms(uid, socket);
                Travian.chat.emitRoomUsers(roomId, null);
            }
        } else if (action == 'markAsRead') {
            var readRoomId = (typeof data === 'object' && data !== null) ? (data.roomId || data.id) : data;
            if (readRoomId && uid) {
                readRoomId = String(readRoomId);
                var nowTs = Date.now();
                Travian.chat.setRoomLastRead(uid, readRoomId, nowTs);
                var rType = parseInt(readRoomId.split('.')[0], 10);
                if (rType === 1) {
                    Travian.chat.getRoom(readRoomId, function (roomData) {
                        if (!roomData) return;
                        var pr = Travian.chat.parsePlayersRead(roomData.playersRead);
                        pr[String(uid)] = nowTs;
                        roomData.playersRead = JSON.stringify(pr);
                        query("UPDATE `" + config.prefix + "chat_room` SET `playersRead`=? WHERE `roomId`=?;", [roomData.playersRead, readRoomId], function () {
                            Travian.chat.formRoom(roomData, uid, function (form) {
                                if (form) {
                                    socket.emit('chatCache', { cache: [form] });
                                }
                            });
                            var otherUid = (String(roomData.from) === String(uid)) ? roomData.to : roomData.from;
                            var otherCl = Travian.socket.clients[otherUid] || Travian.socket.clients[String(otherUid)];
                            if (otherCl && otherCl.socket) {
                                Travian.chat.formRoom(roomData, otherUid, function (formOther) {
                                    if (formOther) {
                                        otherCl.socket.emit('chatCache', { cache: [formOther] });
                                    }
                                });
                            }
                        });
                    });
                } else {
                    socket.emit('chatCache', {
                        cache: [
                            {
                                name: 'ChatRoom:' + readRoomId,
                                data: {
                                    _id: String(uid) + ':' + readRoomId,
                                    roomId: readRoomId,
                                    roomType: rType || 4,
                                    lastRead: nowTs,
                                    closed: false,
                                    joined: true,
                                    playerId: parseInt(uid, 10) || uid
                                }
                            }
                        ]
                    });
                }
            }
        } else if (action == 'closeRoom' || action == 'openRoom' || action == 'setTypingStatus' || action == 'setOnlineStatus' || action == 'hideInboxEntry' || action == 'deleteInboxEntry' || action == 'ignorePlayer') {
            // Handled gracefully
        } else if (action == 'sendPrivMessage') {
            query("SELECT * FROM `" + config.prefix + "chat_room` WHERE (`from`=? AND `to`=?) OR (`from`=? AND `to`=?);", [uid, data.uid, data.uid, uid], (err_r, res_r) => {
                if (!res_r || res_r.length == 0) {
                    var privRoomId = `1.${uid}.${data.uid}`;
                    Travian.chat.openRoom(1, uid, data.uid, data.text, function () {
                        Travian.chat.addLine(privRoomId, uid, data.text, (id) => {
                            Travian.chat.getInbox(uid, socket);
                            Travian.chat.getAllLine(privRoomId, uid, socket);
                            Travian.chat.sendNotifLine(data.uid, id);
                        });
                    });
                } else {
                    var privRoomId = `1.${res_r[0]['from']}.${res_r[0]['to']}`;
                    Travian.chat.addLine(privRoomId, uid, data.text, (id) => {
                        Travian.chat.sendNotifLine(res_r[0]['from'], id);
                        Travian.chat.sendNotifLine(res_r[0]['to'], id);
                    });
                }
            });
        } else if (action == 'sendMessage') {
            var sendToRoom = function (room) {
                if (!room) return;
                var rType = parseInt(String(room).split('.')[0], 10);
                console.log('Add line to', room, 'type=' + rType, 'message:', data.text);
                Travian.chat.addLine(room, uid, data.text, (id) => {
                    if (rType === 1) {
                        Travian.chat.getRoom(room, (roomData) => {
                            if (roomData) {
                                Travian.chat.sendNotifLine(roomData.from, id);
                                Travian.chat.sendNotifLine(roomData.to, id);
                            }
                        });
                    } else {
                        Travian.chat.ensureJoinedRoom(uid, room);
                        Travian.chat.broadcastPublicLine(room, id);
                    }
                });
            };
            if (Array.isArray(data.roomId)) {
                data.roomId.forEach(sendToRoom);
            } else {
                sendToRoom(data.roomId);
            }
        }
    });
    socket.on('chatCache', function (data, callback_ac) {
        var pfx = socket.serverPrefix || config.prefix;
        if (!Array.isArray(data)) return;
        data.forEach(function (v, i) {
            var c_args = String(v).split(':');
            var controller = c_args[1];
            if (c_args[0] == "ChatUser") {
                query("SELECT u.*, k.`king` FROM `" + pfx + "user` u LEFT JOIN `" + pfx + "kingdom` k ON u.`kingdom`=k.`id` WHERE u.`uid`=?;", [c_args[1]], function (err_ap, res_ap) {
                    if (!res_ap || !res_ap[0]) return;
                    var uRow = res_ap[0];
                    var isOnline = Boolean(parseInt(uRow.online || 0, 10));
                    var isKing = (uRow.king && String(uRow.king) === String(uRow.uid)) ? "1" : "0";
                    var userObj = {
                        name: 'ChatUser:' + c_args[1],
                        data: {
                            playerId: uRow.uid,
                            name: uRow.username,
                            online: isOnline,
                            status: isOnline ? 1 : -1,
                            kingStatus: isKing,
                            kingdomId: String(uRow.kingdom || 0),
                            kingdomRole: isKing,
                            lastClick: "1",
                        }
                    };
                    socket.emit('chatCache', { cache: [userObj] });
                    if (typeof callback_ac === "function") {
                        callback_ac(userObj);
                    }
                });
            } else if (c_args[0] == "ChatLine") {
                query("SELECT * FROM `" + pfx + "chat_line` WHERE `id`=? OR `time`=? ORDER BY `id` DESC LIMIT 1", [c_args[1], c_args[1]], function (err_cl, res_cl) {
                    if (err_cl || !res_cl || !res_cl[0]) return;
                    Travian.chat.formLine(res_cl[0], function (form) {
                        if (!form) return;
                        socket.emit('chatCache', {
                            cache: [
                                {
                                    name: 'ChatLine:' + c_args[1],
                                    data: {
                                        operation: 1,
                                        cache: [form],
                                    }
                                }
                            ]
                        });
                    });
                });
            } else if (c_args[0] == "Collection") {
                if (controller == "FriendRequest") {
                    socket.emit('chatCache', {
                        cache: [
                            {
                                name: 'Collection:FriendRequest:',
                                data: {
                                    operation: 1,
                                    cache: [],
                                }
                            }
                        ]
                    });
                } else if (controller == "ChatUser") {
                    socket.emit('chatCache', {
                        cache: [
                            {
                                name: 'Collection:ChatUser:' + c_args[2],
                                data: {
                                    operation: 1,
                                    cache: [],
                                }
                            }
                        ]
                    });
                } else if (controller == "ChatRoom") {
                    Travian.chat.emitJoinedRooms(Travian.player.index[socket.id], socket);
                } else if (controller == "ChatRoomUser") {
                    Travian.chat.emitRoomUsers(c_args[2], socket);
                } else if (controller == "ChatInbox") {
                    Travian.chat.getInbox(Travian.player.index[socket.id], socket);
                } else if (controller == "ChatLine") {
                    Travian.chat.getAllLine(c_args[2], Travian.player.index[socket.id], socket);
                } else if (controller == "chatNotification") {

                }
            }
        });
    });
    socket.on('autocomplete', function (data, callback_ac) {
        if (typeof callback_ac !== 'function') {
            return;
        }
        var pfx = socket.serverPrefix || config.prefix;
        var types = Array.isArray(data && data.type) ? data.type : [String((data && data.type) || '')];
        var term = String((data && data.string) || '').trim();
        var lastSel = (data && data.lastSelected && typeof data.lastSelected === 'object') ? data.lastSelected : null;

        if (lastSel && lastSel.searchType === 'playerVillages' && lastSel.playerId) {
            query("SELECT `wid`, `vname`, `owner` FROM `" + pfx + "village` WHERE `owner`=? AND `wid` > 0 ORDER BY `pop` DESC LIMIT 50", [lastSel.playerId], function (err_v, res_v) {
                var out = [];
                if (Array.isArray(res_v)) {
                    for (var i = 0; i < res_v.length; i++) {
                        var xy = Travian.world.id2xy(res_v[i].wid);
                        out.push({
                            belongsToKing: 0,
                            villageId: res_v[i].wid,
                            name: res_v[i].vname,
                            searchType: 'village',
                            playerId: res_v[i].owner,
                            x: xy.x,
                            y: xy.y
                        });
                    }
                }
                callback_ac(out);
            });
            return;
        }

        if (lastSel && lastSel.searchType === 'kingdomVillages' && lastSel.groupId) {
            query(
                "SELECT v.`wid`, v.`vname`, v.`owner`, k.`king` FROM `" + pfx + "village` v JOIN `" + pfx + "user` u ON v.`owner`=u.`uid` LEFT JOIN `" + pfx + "kingdom` k ON u.`kingdom`=k.`id` WHERE u.`kingdom`=? AND v.`wid` > 0 ORDER BY v.`pop` DESC LIMIT 100",
                [lastSel.groupId],
                function (err_kv, res_kv) {
                    var out = [];
                    if (Array.isArray(res_kv)) {
                        for (var i = 0; i < res_kv.length; i++) {
                            var xy = Travian.world.id2xy(res_kv[i].wid);
                            out.push({
                                belongsToKing: res_kv[i].king || 0,
                                villageId: res_kv[i].wid,
                                name: res_kv[i].vname,
                                searchType: 'village',
                                playerId: res_kv[i].owner,
                                x: xy.x,
                                y: xy.y
                            });
                        }
                    }
                    callback_ac(out);
                }
            );
            return;
        }

        var tasks = [];
        var results = [];

        if ((types.indexOf('coords') >= 0 || types.indexOf('emptyCoords') >= 0) && term.length > 0) {
            var coordMatch = term.match(/^\(?\s*(-?\d{1,3})\s*[|,\/\s:;]\s*(-?\d{1,3})\s*\)?$/);
            if (coordMatch) {
                var cx = parseInt(coordMatch[1], 10);
                var cy = parseInt(coordMatch[2], 10);
                if (cx >= -100 && cx <= 100 && cy >= -100 && cy <= 100) {
                    tasks.push(function (cb) {
                        var wid = Travian.world.xy2id(cx, cy);
                        query("SELECT `wid`, `vname`, `owner` FROM `" + pfx + "village` WHERE `wid`=? LIMIT 1", [wid], function (err_c, res_c) {
                            if (Array.isArray(res_c) && res_c.length > 0) {
                                results.push({
                                    belongsToKing: 0,
                                    villageId: res_c[0].wid,
                                    name: res_c[0].vname,
                                    searchType: 'village',
                                    playerId: res_c[0].owner,
                                    x: cx,
                                    y: cy
                                });
                            } else if (types.indexOf('emptyCoords') >= 0 || types.indexOf('coords') >= 0) {
                                results.push({
                                    villageId: wid,
                                    name: '(' + cx + '|' + cy + ')',
                                    searchType: 'coords',
                                    playerId: 0,
                                    x: cx,
                                    y: cy
                                });
                            }
                            cb();
                        });
                    });
                }
            }
        }

        if (term.length > 0 && (types.indexOf('player') >= 0 || types.indexOf('playerVillages') >= 0)) {
            var pSearchType = types.indexOf('playerVillages') >= 0 ? 'playerVillages' : 'player';
            tasks.push(function (cb) {
                query("SELECT `uid`, `username`, `online`, `kingdom` FROM `" + pfx + "user` WHERE LOCATE(?, `username`) > 0 ORDER BY LOCATE(?, `username`), `username` LIMIT 10", [term, term], function (err_ac, res_ac) {
                    if (Array.isArray(res_ac)) {
                        for (var i = 0; i < res_ac.length; i++) {
                            results.push({
                                playerId: res_ac[i].uid,
                                name: res_ac[i].username,
                                searchType: pSearchType,
                                online: res_ac[i].online || 0,
                                allianceId: 0,
                                allianceRights: 0,
                                kingdomId: res_ac[i].kingdom || 0,
                                kingdomRole: 0,
                                kingStatus: 0,
                                status: -1
                            });
                        }
                    }
                    cb();
                });
            });
        }

        if (term.length > 0 && (types.indexOf('village') >= 0)) {
            tasks.push(function (cb) {
                query("SELECT `wid`, `vname`, `owner` FROM `" + pfx + "village` WHERE `wid` > 0 AND LOCATE(?, `vname`) > 0 ORDER BY LOCATE(?, `vname`), `vname` LIMIT 10", [term, term], function (err_ac, res_ac) {
                    if (Array.isArray(res_ac)) {
                        for (var i = 0; i < res_ac.length; i++) {
                            var xy = Travian.world.id2xy(res_ac[i].wid);
                            results.push({
                                belongsToKing: 0,
                                villageId: res_ac[i].wid,
                                name: res_ac[i].vname,
                                searchType: 'village',
                                playerId: res_ac[i].owner,
                                x: xy.x,
                                y: xy.y
                            });
                        }
                    }
                    cb();
                });
            });
        }

        if (term.length > 0 && (types.indexOf('kingdom') >= 0 || types.indexOf('kingdomVillages') >= 0)) {
            var kSearchType = types.indexOf('kingdomVillages') >= 0 ? 'kingdomVillages' : 'kingdom';
            tasks.push(function (cb) {
                query("SELECT `id`, `tag` FROM `" + pfx + "kingdom` WHERE LOCATE(?, `tag`) > 0 ORDER BY LOCATE(?, `tag`), `tag` LIMIT 10", [term, term], function (err_ac, kingdom_ac) {
                    if (Array.isArray(kingdom_ac)) {
                        for (var i = 0; i < kingdom_ac.length; i++) {
                            results.push({
                                groupId: kingdom_ac[i].id,
                                tag: kingdom_ac[i].tag,
                                name: kingdom_ac[i].tag,
                                searchType: kSearchType
                            });
                        }
                    }
                    cb();
                });
            });
        }

        if (tasks.length === 0) {
            callback_ac([]);
            return;
        }

        async.series(tasks, function () {
            callback_ac(results.slice(0, 15));
        });
    });
    socket.on('nameService', function (data, callback_ns) {
        var pfx = socket.serverPrefix || config.prefix;
        if (data && data.type == "askForName") {
            if (data.nameType == "player") {
                var $return = {
                    id: [],
                    nameType: 'player',
                    name: {},
                    resultType: {},
                };
                async.each(data.query || [], (id, callback) => {
                    query("SELECT * FROM `" + pfx + "user` WHERE `uid`=?", [id], function (err_ap, res_ap) {
                        if (id == "-1") {
                            $return.name[id] = "Haydut";
                        } else if (id == "0") {
                            $return.name[id] = "Doğa";
                        } else if (id == "1" && (!res_ap || !res_ap[0])) {
                            $return.name[id] = "Natarlar";
                        } else {
                            if (!res_ap || typeof res_ap[0] == "undefined") {
                                $return.name[id] = "Bilinmiyor";
                            } else {
                                $return.name[res_ap[0].uid] = res_ap[0].username;
                            }
                        }
                        callback();
                    });
                }, () => {
                    if (typeof callback_ns === "function") callback_ns($return);
                });
            } else if (data.nameType == "village") {
                var $return = {
                    id: [],
                    nameType: 'village',
                    name: {},
                    resultType: {},
                };
                async.each(data.query || [], (id, callback) => {
                    if (id == "536920065") {
                        $return.name[id] = "Haydut Sığınağı";
                        callback();
                    } else {
                        query("SELECT * FROM `" + pfx + "village` WHERE `wid`=?", [id], function (err_av, res_av) {
                            query("SELECT * FROM `" + pfx + "world` WHERE `id`=?", [id], function (err_w_av, res_w_av) {
                                if (!res_w_av || res_w_av[0] == undefined) {
                                    var xy = Travian.world.id2xy(parseInt(id, 10));
                                    $return.name[id] = (res_av && res_av[0]) ? res_av[0].vname : ("(" + xy.x + "|" + xy.y + ")");
                                } else {
                                    if (!res_av || res_av[0] == undefined) {
                                        if (res_w_av[0].oasistype != "0") {
                                            $return.name[id] = "Vaha (" + res_w_av[0].x + "|" + res_w_av[0].y + ")";
                                        } else {
                                            $return.name[id] = "Boş Arazi (" + res_w_av[0].x + "|" + res_w_av[0].y + ")";
                                        }
                                    } else {
                                        $return.name[id] = res_av[0].vname;
                                    }
                                }
                                callback();
                            });
                        });
                    }
                }, (err, res) => {
                    if (typeof callback_ns === "function") callback_ns($return);
                });
            } else if (data.nameType == "kingdom") {
                var $return = {
                    id: [],
                    nameType: 'kingdom',
                    name: {},
                    resultType: {},
                    kingObject: {},
                };
                async.each(data.query || [], (id, callback) => {
                    query("SELECT * FROM `" + pfx + "kingdom` WHERE `id`=?", [id], function (err_ap, res_ak) {
                        if (id == "0") {
                            $return.name[id] = "";
                            $return.kingObject[id] = {};
                        } else {
                            if (!res_ak || typeof res_ak[0] == "undefined") {
                                $return.name[id] = "";
                                $return.kingObject[id] = {};
                            } else {
                                $return.name[res_ak[0].id] = res_ak[0].tag;
                                $return.kingObject[res_ak[0].id] = {};
                            }
                        }
                        callback();
                    });
                }, () => {
                    if (typeof callback_ns === "function") callback_ns($return);
                });
            }
        }
    });
    socket.on('prestigeService', function (data, callback_ns) {
        var pfx = socket.serverPrefix || config.prefix;
        if (data && data.type == "askForPrestige" && data.query && data.query.length > 0) {
            query("SELECT * FROM `" + pfx + "user` WHERE `uid`=?", [data.query[0]], function (err_ap, res_au) {
                if (!res_au || !res_au[0]) {
                    var $return = {
                        id: data.query[0],
                        outdated: false,
                        prestige: 0,
                    };
                    if (typeof callback_ns === "function") callback_ns([$return]);
                    return;
                }
                query("SELECT * FROM `global_user` WHERE `email`=?", [res_au[0]['email']], function (err_ap, res_gu) {
                    var prestigeVal = (res_gu && res_gu[0] && res_gu[0]['prestige']) ? res_gu[0]['prestige'] : 0;
                    var $return = {
                        id: data.query[0],
                        outdated: false,
                        prestige: prestigeVal,
                    };
                    if (typeof callback_ns === "function") callback_ns([$return]);
                });
            });
        }
    });
});