(function() {
    var PORTAL_HASHES = {
        '#/forum': 'forum',
        '#/blog': 'blog',
        '#/wiki': 'wiki',
        '#/help': 'help'
    };

    var state = {
        forumCat: 'all',
        forumSearch: '',
        forumTopicId: 0,
        forumNewOpen: false,
        blogPostId: 0,
        blogCache: [],
        wikiCat: 'all',
        wikiSearch: '',
        wikiArticleId: 0,
        wikiCache: [],
        helpSearch: '',
        helpTab: 'faq',
        helpCache: { faqs: [], tickets: [] }
    };

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function fmtDate(ts) {
        if (!ts) return '-';
        var d = new Date(parseInt(ts, 10) * 1000);
        return d.toLocaleDateString('tr-TR') + ' ' + d.toLocaleTimeString('tr-TR', { hour: '2-digit', minute: '2-digit' });
    }

    function fmtBody(text) {
        return esc(text).replace(/\n/g, '<br>');
    }

    window.tkOpenPortal = function(kind) {
        var cfg = (window.__PORTAL_CONFIG__ && window.__PORTAL_CONFIG__[kind]) || { mode: 'internal', url: '' };
        if (cfg.mode === 'external' && cfg.url) {
            window.open(cfg.url, '_blank');
            return;
        }
        var targetHash = '#/' + kind;
        if (window.location.hash !== targetHash) {
            window.location.hash = targetHash;
        } else {
            renderActivePortal();
        }
    };

    function isMobileLobbyActive() {
        return window.innerWidth <= 820 && !!document.getElementById('tkMobilePortalHost');
    }

    function getPortalHost() {
        if (isMobileLobbyActive()) {
            return document.getElementById('tkMobilePortalHost');
        }
        var cw = document.querySelector('.container-window');
        if (!cw) return null;
        var host = cw.querySelector('#tkPortalCenterView');
        if (!host) {
            host = document.createElement('div');
            host.id = 'tkPortalCenterView';
            host.className = 'content-wrapper';
            host.style.cssText = 'width: 646px; max-width: 96%; margin: 64px auto 0; display: none;';
            cw.appendChild(host);
        }
        return host;
    }

    function getPortalTitle(suffix) {
        var base = (window.__SITE_TITLE__ && String(window.__SITE_TITLE__).trim()) ? String(window.__SITE_TITLE__).trim() : 'Travian Kingdoms';
        return base + ' - ' + suffix;
    }

    function renderPortalShell(title, iconClass, innerHtml) {
        return '' +
            '<div class="content-header" style="background:transparent !important;">' +
                '<h1 style="min-width:260px;">' + esc(title) + '</h1>' +
            '</div>' +
            '<div class="transparent-bg-wrapper">' +
                '<div class="content-window tk-portal-window" style="padding:14px 18px;max-height:600px;overflow-y:auto;">' +
                    innerHtml +
                '</div>' +
            '</div>';
    }

    // ==================== FORUM ====================
    function loadForum() {
        var host = getPortalHost();
        if (!host) return;
        if (state.forumTopicId > 0) {
            loadForumTopic(state.forumTopicId);
            return;
        }
        host.innerHTML = renderPortalShell(getPortalTitle('Forum'), 'fa-solid fa-comments', '<div class="tk-p-loading"><i class="fa-solid fa-spinner fa-spin"></i> Yükleniyor...</div>');
        var url = '/api/portal.php?action=forum_list&category=' + encodeURIComponent(state.forumCat) + '&q=' + encodeURIComponent(state.forumSearch);
        fetch(url).then(function(r) { return r.json(); }).then(function(res) {
            var topics = (res && res.topics) ? res.topics : [];
            var cats = (res && Array.isArray(res.categories) && res.categories.length) ? res.categories : [
                { slug: 'duyuru', name: 'Duyurular', admin_only: 1 },
                { slug: 'genel', name: 'Genel Sohbet', admin_only: 0 },
                { slug: 'strateji', name: 'Strateji & Rehber', admin_only: 0 },
                { slug: 'krallik', name: 'Krallık & İttifak', admin_only: 0 }
            ];
            var catLabels = { all: 'Tümü' };
            cats.forEach(function(c) { catLabels[c.slug] = c.name; });

            var catBtns = '<button type="button" class="tk-p-chip' + (state.forumCat === 'all' ? ' active' : '') + '" onclick="window._tkForumCat(\'all\')">Tümü</button>' +
                cats.map(function(c) {
                    var act = state.forumCat === c.slug ? ' active' : '';
                    return '<button type="button" class="tk-p-chip' + act + '" onclick="window._tkForumCat(\'' + esc(c.slug) + '\')">' + esc(c.name) + '</button>';
                }).join('');

            var userCats = cats.filter(function(c) { return !parseInt(c.admin_only, 10); });
            if (!userCats.length) userCats = cats;
            var newCatOptions = userCats.map(function(c) {
                return '<option value="' + esc(c.slug) + '">' + esc(c.name) + '</option>';
            }).join('');

            var newForm = state.forumNewOpen ? (
                '<div class="tk-p-card" style="border-left:3px solid #7b9e28;margin-bottom:14px;">' +
                    '<div style="font-weight:800;color:#3b2817;margin-bottom:8px;"><i class="fa-solid fa-pen-nib" style="color:#7b9e28;margin-right:6px;"></i>Yeni Konu Başlat</div>' +
                    '<div style="display:flex;gap:8px;margin-bottom:8px;">' +
                        '<select id="tkNewTopicCat" class="tk-p-input" style="max-width:190px;">' +
                            newCatOptions +
                        '</select>' +
                        '<input type="text" id="tkNewTopicTitle" class="tk-p-input" placeholder="Konu başlığı..." style="flex:1;">' +
                    '</div>' +
                    '<textarea id="tkNewTopicContent" class="tk-p-input" rows="4" placeholder="Mesajınızı buraya yazın..." style="width:100%;margin-bottom:8px;"></textarea>' +
                    '<div style="display:flex;gap:8px;margin-bottom:8px;flex-wrap:wrap;align-items:center;">' +
                        '<input type="file" id="tkNewTopicImage" accept="image/*" class="tk-p-input" style="flex:1;min-width:180px;">' +
                        '<input type="text" id="tkNewTopicImageUrl" class="tk-p-input" placeholder="veya Görsel URL (opsiyonel)" style="flex:1;min-width:180px;">' +
                    '</div>' +
                    '<div style="display:flex;gap:8px;justify-content:flex-end;">' +
                        '<button type="button" class="tk-p-btn-sec" onclick="window._tkForumToggleNew(false)">Vazgeç</button>' +
                        '<button type="button" class="tk-p-btn" onclick="window._tkForumSubmitTopic()"><i class="fa-solid fa-paper-plane"></i> Yayınla</button>' +
                    '</div>' +
                '</div>'
            ) : '';

            var listHtml = topics.length ? topics.map(function(t) {
                var pin = parseInt(t.is_pinned, 10) ? '<span class="tk-badge tk-badge-warning" style="margin-right:5px;"><i class="fa-solid fa-thumbtack"></i> Sabit</span>' : '';
                var lock = parseInt(t.is_locked, 10) ? '<span class="tk-badge tk-badge-dark" style="margin-right:5px;"><i class="fa-solid fa-lock"></i> Kilitli</span>' : '';
                var imgIcon = t.image_url ? ' <i class="fa-regular fa-image" style="color:#799000;margin-left:4px;" title="Görsel içerir"></i>' : '';
                return '<div class="tk-p-card tk-p-clickable" onclick="window._tkForumOpen(' + t.id + ')">' +
                    '<div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">' +
                        '<div>' +
                            '<div style="font-weight:800;font-size:13px;color:#463f39;margin-bottom:4px;">' + pin + lock + esc(t.title) + imgIcon + '</div>' +
                            '<div style="font-size:11px;color:#7b6d5c;">' +
                                '<span class="tk-badge tk-badge-info" style="margin-right:6px;">' + esc(catLabels[t.category] || t.category) + '</span>' +
                                '<i class="fa-solid fa-user"></i> ' + esc(t.author_name) + ' &bull; ' + fmtDate(t.updated_at) +
                            '</div>' +
                        '</div>' +
                        '<div style="text-align:right;font-size:11px;color:#6b5c49;white-space:nowrap;">' +
                            '<div><i class="fa-solid fa-reply" style="color:#7b9e28;"></i> <b>' + (t.reply_count || 0) + '</b> yanıt</div>' +
                            '<div><i class="fa-regular fa-eye"></i> ' + (t.views || 0) + '</div>' +
                        '</div>' +
                    '</div>' +
                '</div>';
            }).join('') : '<div class="tk-p-empty">Bu kategoride henüz konu yok. İlk konuyu siz açabilirsiniz!</div>';

            var html = '' +
                '<div class="tk-p-toolbar">' +
                    '<div style="display:flex;flex-wrap:wrap;gap:5px;">' + catBtns + '</div>' +
                    '<button type="button" class="tk-p-btn" onclick="window._tkForumToggleNew(true)"><i class="fa-solid fa-plus"></i> Yeni Konu</button>' +
                '</div>' +
                newForm +
                listHtml;
            host.innerHTML = renderPortalShell(getPortalTitle('Forum'), 'fa-solid fa-comments', html);
        });
    }

    function loadForumTopic(id) {
        var host = getPortalHost();
        if (!host) return;
        host.innerHTML = renderPortalShell(getPortalTitle('Forum'), 'fa-solid fa-comments', '<div class="tk-p-loading"><i class="fa-solid fa-spinner fa-spin"></i> Konu yükleniyor...</div>');
        fetch('/api/portal.php?action=forum_topic&id=' + id).then(function(r) { return r.json(); }).then(function(res) {
            if (!res || !res.ok) {
                state.forumTopicId = 0;
                loadForum();
                return;
            }
            var t = res.topic;
            var replies = res.replies || [];
            var repliesHtml = replies.length ? replies.map(function(rp) {
                var rImg = rp.image_url ? '<div style="margin-top:8px;"><img src="' + esc(rp.image_url) + '" alt="" style="max-width:100%;max-height:280px;border:1px solid #b8b2a9;border-radius:2px;"></div>' : '';
                return '<div class="tk-p-card" style="background:#fffdf8;margin-left:14px;border-left:3px solid #a5c400;">' +
                    '<div style="display:flex;justify-content:space-between;font-size:11px;color:#766a5c;margin-bottom:5px;">' +
                        '<b><i class="fa-solid fa-user" style="color:#799000;"></i> ' + esc(rp.author_name) + '</b>' +
                        '<span>' + fmtDate(rp.created_at) + '</span>' +
                    '</div>' +
                    '<div style="font-size:12px;color:#463f39;line-height:1.55;">' + fmtBody(rp.content) + '</div>' +
                    rImg +
                '</div>';
            }).join('') : '<div style="font-size:12px;color:#8c7b66;text-align:center;padding:10px;">Henüz yanıt yok. İlk yanıtı yazın!</div>';

            var replyBox = parseInt(t.is_locked, 10)
                ? '<div class="tk-p-empty"><i class="fa-solid fa-lock"></i> Bu konu yöneticiler tarafından kilitlenmiştir.</div>'
                : '<div class="tk-p-card" style="margin-top:12px;">' +
                      '<div style="font-weight:700;font-size:12px;color:#463f39;margin-bottom:6px;">Yanıt Yaz</div>' +
                      '<textarea id="tkReplyContent" class="tk-p-input" rows="3" placeholder="Yanıtınızı yazın..." style="width:100%;margin-bottom:8px;"></textarea>' +
                      '<div style="display:flex;gap:8px;margin-bottom:8px;flex-wrap:wrap;align-items:center;">' +
                          '<input type="file" id="tkReplyImage" accept="image/*" class="tk-p-input" style="flex:1;min-width:180px;">' +
                          '<input type="text" id="tkReplyImageUrl" class="tk-p-input" placeholder="veya Görsel URL (opsiyonel)" style="flex:1;min-width:180px;">' +
                      '</div>' +
                      '<div style="text-align:right;"><button type="button" class="tk-p-btn" onclick="window._tkForumReply(' + t.id + ')"><i class="fa-solid fa-reply"></i> Yanıt Gönder</button></div>' +
                  '</div>';

            var tImg = t.image_url ? '<div style="margin-top:10px;"><img src="' + esc(t.image_url) + '" alt="" style="max-width:100%;max-height:340px;border:1px solid #b8b2a9;border-radius:2px;"></div>' : '';
            var html = '' +
                '<div style="margin-bottom:10px;"><button type="button" class="tk-p-btn-sec" onclick="window._tkForumBack()"><i class="fa-solid fa-arrow-left"></i> Konulara Dön</button></div>' +
                '<div class="tk-p-card" style="border-left:4px solid #a5c400;">' +
                    '<div style="font-size:16px;font-weight:800;color:#463f39;margin-bottom:4px;">' + esc(t.title) + '</div>' +
                    '<div style="font-size:11px;color:#766a5c;margin-bottom:10px;border-bottom:1px solid #e2ddd5;padding-bottom:6px;">' +
                        '<i class="fa-solid fa-user"></i> <b>' + esc(t.author_name) + '</b> &bull; ' + fmtDate(t.created_at) + ' &bull; <i class="fa-regular fa-eye"></i> ' + t.views +
                    '</div>' +
                    '<div style="font-size:13px;color:#463f39;line-height:1.65;">' + fmtBody(t.content) + '</div>' +
                    tImg +
                '</div>' +
                '<div style="font-size:12px;font-weight:800;color:#4a341e;margin:12px 0 6px;">Yanıtlar (' + replies.length + ')</div>' +
                repliesHtml +
                replyBox;
            host.innerHTML = renderPortalShell(getPortalTitle('Forum'), 'fa-solid fa-comments', html);
        });
    }

    window._tkForumCat = function(c) { state.forumCat = c; state.forumTopicId = 0; loadForum(); };
    window._tkForumOpen = function(id) { state.forumTopicId = id; loadForumTopic(id); };
    window._tkForumBack = function() { state.forumTopicId = 0; loadForum(); };
    window._tkForumToggleNew = function(v) { state.forumNewOpen = v; loadForum(); };
    window._tkForumSubmitTopic = function() {
        var fd = new FormData();
        fd.append('action', 'forum_create_topic');
        fd.append('category', document.getElementById('tkNewTopicCat').value);
        fd.append('title', document.getElementById('tkNewTopicTitle').value.trim());
        fd.append('content', document.getElementById('tkNewTopicContent').value.trim());
        var fEl = document.getElementById('tkNewTopicImage');
        if (fEl && fEl.files && fEl.files[0]) fd.append('image_file', fEl.files[0]);
        var uEl = document.getElementById('tkNewTopicImageUrl');
        if (uEl && uEl.value.trim()) fd.append('image_url', uEl.value.trim());
        fetch('/api/portal.php', {
            method: 'POST',
            body: fd
        }).then(function(r) { return r.json(); }).then(function(res) {
            if (res && res.ok) {
                state.forumNewOpen = false;
                state.forumTopicId = res.id;
                loadForumTopic(res.id);
            } else {
                alert((res && res.error) || 'Konu açılamadı.');
            }
        });
    };
    window._tkForumReply = function(topicId) {
        var fd = new FormData();
        fd.append('action', 'forum_reply');
        fd.append('topic_id', topicId);
        fd.append('content', document.getElementById('tkReplyContent').value.trim());
        var fEl = document.getElementById('tkReplyImage');
        if (fEl && fEl.files && fEl.files[0]) fd.append('image_file', fEl.files[0]);
        var uEl = document.getElementById('tkReplyImageUrl');
        if (uEl && uEl.value.trim()) fd.append('image_url', uEl.value.trim());
        fetch('/api/portal.php', {
            method: 'POST',
            body: fd
        }).then(function(r) { return r.json(); }).then(function(res) {
            if (res && res.ok) {
                loadForumTopic(topicId);
            } else {
                alert((res && res.error) || 'Yanıt gönderilemedi.');
            }
        });
    };

    // ==================== BLOG ====================
    function loadBlog() {
        var host = getPortalHost();
        if (!host) return;
        host.innerHTML = renderPortalShell(getPortalTitle('Blog'), 'fa-solid fa-feather-pointed', '<div class="tk-p-loading"><i class="fa-solid fa-spinner fa-spin"></i> Yükleniyor...</div>');
        fetch('/api/portal.php?action=blog_list').then(function(r) { return r.json(); }).then(function(res) {
            state.blogCache = (res && res.posts) ? res.posts : [];
            renderBlogView();
        });
    }

    function renderBlogView() {
        var host = getPortalHost();
        if (!host) return;
        if (state.blogPostId > 0) {
            var post = state.blogCache.find(function(p) { return parseInt(p.id, 10) === state.blogPostId; });
            if (post) {
                var postImg = post.image_url ? '<div style="margin-bottom:10px;"><img src="' + esc(post.image_url) + '" alt="" style="width:100%;max-height:260px;object-fit:cover;border:1px solid #b8b2a9;border-radius:2px;"></div>' : '';
                var detail = '' +
                    '<div style="margin-bottom:10px;"><button type="button" class="tk-p-btn-sec" onclick="window._tkBlogOpen(0)"><i class="fa-solid fa-arrow-left"></i> Tüm Yazılar</button></div>' +
                    '<div class="tk-p-card" style="border-left:4px solid #a5c400;">' +
                        '<div style="margin-bottom:6px;"><span class="tk-badge tk-badge-warning">' + esc(post.tag) + '</span> <span style="font-size:11px;color:#766a5c;margin-left:6px;"><i class="fa-regular fa-clock"></i> ' + fmtDate(post.published_at) + ' &bull; ' + esc(post.author_name) + '</span></div>' +
                        '<h3 style="margin:6px 0 12px;font-size:18px;color:#463f39;font-weight:800;">' + esc(post.title) + '</h3>' +
                        postImg +
                        '<div style="font-size:13px;line-height:1.7;color:#463f39;">' + fmtBody(post.content) + '</div>' +
                    '</div>';
                host.innerHTML = renderPortalShell(getPortalTitle('Blog'), 'fa-solid fa-feather-pointed', detail);
                return;
            }
        }
        var cards = state.blogCache.length ? state.blogCache.map(function(p) {
            var thumb = p.image_url ? '<div style="margin-bottom:8px;"><img src="' + esc(p.image_url) + '" alt="" style="width:100%;max-height:170px;object-fit:cover;border:1px solid #d8d3cb;border-radius:2px;"></div>' : '';
            return '<div class="tk-p-card tk-p-clickable" onclick="window._tkBlogOpen(' + p.id + ')">' +
                '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:5px;">' +
                    '<span class="tk-badge tk-badge-warning">' + esc(p.tag) + '</span>' +
                    '<span style="font-size:11px;color:#766a5c;"><i class="fa-regular fa-clock"></i> ' + fmtDate(p.published_at) + '</span>' +
                '</div>' +
                thumb +
                '<div style="font-size:15px;font-weight:800;color:#463f39;margin-bottom:5px;">' + esc(p.title) + '</div>' +
                '<div style="font-size:12px;color:#766a5c;line-height:1.5;margin-bottom:6px;">' + esc(p.summary) + '</div>' +
                '<div style="text-align:right;font-size:11px;font-weight:700;color:#6b8714;">Devamını oku <i class="fa-solid fa-arrow-right"></i></div>' +
            '</div>';
        }).join('') : '<div class="tk-p-empty">Henüz blog yazısı yayınlanmamış.</div>';
        host.innerHTML = renderPortalShell(getPortalTitle('Blog'), 'fa-solid fa-feather-pointed', cards);
    }
    window._tkBlogOpen = function(id) { state.blogPostId = id; renderBlogView(); };

    // ==================== WIKI ====================
    function loadWiki() {
        var host = getPortalHost();
        if (!host) return;
        host.innerHTML = renderPortalShell(getPortalTitle('Wiki & Rehber'), 'fa-solid fa-book-open', '<div class="tk-p-loading"><i class="fa-solid fa-spinner fa-spin"></i> Yükleniyor...</div>');
        var url = '/api/portal.php?action=wiki_list&category=' + encodeURIComponent(state.wikiCat) + '&q=' + encodeURIComponent(state.wikiSearch);
        fetch(url).then(function(r) { return r.json(); }).then(function(res) {
            state.wikiCache = (res && res.articles) ? res.articles : [];
            var cats = (res && res.categories) ? res.categories : [];
            renderWikiView(cats);
        });
    }

    function renderWikiView(cats) {
        var host = getPortalHost();
        if (!host) return;
        if (state.wikiArticleId > 0) {
            var art = state.wikiCache.find(function(a) { return parseInt(a.id, 10) === state.wikiArticleId; });
            if (art) {
                var detail = '' +
                    '<div style="margin-bottom:10px;"><button type="button" class="tk-p-btn-sec" onclick="window._tkWikiOpen(0)"><i class="fa-solid fa-arrow-left"></i> Wiki Listesine Dön</button></div>' +
                    '<div class="tk-p-card" style="border-left:4px solid #2779bd;">' +
                        '<span class="tk-badge tk-badge-info">' + esc(art.category) + '</span>' +
                        '<h3 style="margin:8px 0 12px;font-size:18px;color:#3b2817;font-weight:800;">' + esc(art.title) + '</h3>' +
                        '<div style="font-size:13px;line-height:1.7;color:#2f2114;">' + fmtBody(art.content) + '</div>' +
                    '</div>';
                host.innerHTML = renderPortalShell(getPortalTitle('Wiki & Rehber'), 'fa-solid fa-book-open', detail);
                return;
            }
        }
        var chips = '<button type="button" class="tk-p-chip' + (state.wikiCat === 'all' ? ' active' : '') + '" onclick="window._tkWikiCat(\'all\')">Tümü</button>' +
            (cats || []).map(function(c) {
                return '<button type="button" class="tk-p-chip' + (state.wikiCat === c ? ' active' : '') + '" onclick="window._tkWikiCat(\'' + esc(c) + '\')">' + esc(c) + '</button>';
            }).join('');

        var list = state.wikiCache.length ? state.wikiCache.map(function(a) {
            return '<div class="tk-p-card tk-p-clickable" onclick="window._tkWikiOpen(' + a.id + ')">' +
                '<div style="display:flex;justify-content:space-between;align-items:center;">' +
                    '<div><span class="tk-badge tk-badge-info" style="margin-right:8px;">' + esc(a.category) + '</span><b style="font-size:13px;color:#3b2817;">' + esc(a.title) + '</b></div>' +
                    '<i class="fa-solid fa-chevron-right" style="color:#9a8567;"></i>' +
                '</div>' +
            '</div>';
        }).join('') : '<div class="tk-p-empty">Aramanıza uygun Wiki makalesi bulunamadı.</div>';

        var html = '' +
            '<div class="tk-p-toolbar">' +
                '<div style="display:flex;flex-wrap:wrap;gap:5px;">' + chips + '</div>' +
                '<input type="text" class="tk-p-input" style="max-width:190px;" placeholder="Wiki\'de ara..." value="' + esc(state.wikiSearch) + '" onkeydown="if(event.key===\'Enter\') window._tkWikiSearch(this.value)">' +
            '</div>' +
            list;
        host.innerHTML = renderPortalShell(getPortalTitle('Wiki & Rehber'), 'fa-solid fa-book-open', html);
    }
    window._tkWikiCat = function(c) { state.wikiCat = c; state.wikiArticleId = 0; loadWiki(); };
    window._tkWikiSearch = function(q) { state.wikiSearch = q; state.wikiArticleId = 0; loadWiki(); };
    window._tkWikiOpen = function(id) { state.wikiArticleId = id; if (id === 0) loadWiki(); else renderWikiView([]); };

    // ==================== HELP CENTER ====================
    function loadHelp() {
        var host = getPortalHost();
        if (!host) return;
        host.innerHTML = renderPortalShell('YARDIM MERKEZİ & DESTEK', 'fa-solid fa-life-ring', '<div class="tk-p-loading"><i class="fa-solid fa-spinner fa-spin"></i> Yükleniyor...</div>');
        fetch('/api/portal.php?action=help_list&q=' + encodeURIComponent(state.helpSearch)).then(function(r) { return r.json(); }).then(function(res) {
            state.helpCache = {
                faqs: (res && res.faqs) ? res.faqs : [],
                tickets: (res && res.tickets) ? res.tickets : []
            };
            renderHelpView();
        });
    }

    function renderHelpView() {
        var host = getPortalHost();
        if (!host) return;
        var tabs = '' +
            '<div class="tk-p-toolbar">' +
                '<div style="display:flex;gap:6px;">' +
                    '<button type="button" class="tk-p-chip' + (state.helpTab === 'faq' ? ' active' : '') + '" onclick="window._tkHelpTab(\'faq\')"><i class="fa-solid fa-circle-question"></i> Sık Sorulan Sorular</button>' +
                    '<button type="button" class="tk-p-chip' + (state.helpTab === 'ticket' ? ' active' : '') + '" onclick="window._tkHelpTab(\'ticket\')"><i class="fa-solid fa-headset"></i> Destek Taleplerim (' + state.helpCache.tickets.length + ')</button>' +
                '</div>' +
            '</div>';

        var body = '';
        if (state.helpTab === 'faq') {
            body = state.helpCache.faqs.length ? state.helpCache.faqs.map(function(f) {
                return '<div class="tk-p-card">' +
                    '<div style="font-weight:800;font-size:13px;color:#3b2817;margin-bottom:5px;">' +
                        '<span class="tk-badge tk-badge-success" style="margin-right:6px;">' + esc(f.category) + '</span>' + esc(f.question) +
                    '</div>' +
                    '<div style="font-size:12px;color:#524333;line-height:1.6;">' + fmtBody(f.answer) + '</div>' +
                '</div>';
            }).join('') : '<div class="tk-p-empty">Henüz yardım makalesi eklenmemiş.</div>';
        } else {
            var ticketForm = '' +
                '<div class="tk-p-card" style="border-left:3px solid #7b9e28;margin-bottom:14px;">' +
                    '<div style="font-weight:800;color:#3b2817;margin-bottom:8px;"><i class="fa-solid fa-envelope-open-text" style="color:#7b9e28;margin-right:6px;"></i>Yeni Destek Talebi Gönder</div>' +
                    '<input type="text" id="tkTicketSubject" class="tk-p-input" placeholder="Konu başlığı..." style="width:100%;margin-bottom:8px;">' +
                    '<textarea id="tkTicketMsg" class="tk-p-input" rows="3" placeholder="Yaşadığınız sorunu veya sorunuzu detaylandırın..." style="width:100%;margin-bottom:8px;"></textarea>' +
                    '<div style="text-align:right;"><button type="button" class="tk-p-btn" onclick="window._tkHelpSubmitTicket()"><i class="fa-solid fa-paper-plane"></i> Talebi Gönder</button></div>' +
                '</div>';
            var myTickets = state.helpCache.tickets.length ? state.helpCache.tickets.map(function(tk) {
                var stBadge = tk.status === 'closed' ? '<span class="tk-badge tk-badge-dark">Kapalı</span>' : (tk.status === 'answered' ? '<span class="tk-badge tk-badge-success">Yanıtlandı</span>' : '<span class="tk-badge tk-badge-warning">Açık</span>');
                var rep = tk.admin_reply ? '<div style="margin-top:8px;padding:8px 10px;background:#eef6e4;border-left:3px solid #689f38;border-radius:2px;font-size:12px;"><b><i class="fa-solid fa-shield-halved"></i> Destek Yanıtı:</b><br>' + fmtBody(tk.admin_reply) + '</div>' : '';
                var replyBox = tk.status !== 'closed'
                    ? '<div style="margin-top:10px;padding-top:8px;border-top:1px dashed #d8d3cb;">' +
                          '<textarea id="tkReplyMsg_' + tk.id + '" class="tk-p-input" rows="2" placeholder="Bu açık talebe yeni mesaj yazın..." style="width:100%;margin-bottom:6px;"></textarea>' +
                          '<div style="text-align:right;"><button type="button" class="tk-p-btn" onclick="window._tkHelpReplyTicket(' + tk.id + ')"><i class="fa-solid fa-reply"></i> Mesaj Gönder</button></div>' +
                      '</div>'
                    : '<div style="margin-top:8px;font-size:11px;color:#766a5c;"><i class="fa-solid fa-lock"></i> Bu destek talebi kapatılmıştır.</div>';
                return '<div class="tk-p-card">' +
                    '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:4px;">' +
                        '<b style="font-size:13px;color:#463f39;">#' + tk.id + ' ' + esc(tk.subject) + '</b>' + stBadge +
                    '</div>' +
                    '<div style="font-size:11px;color:#766a5c;margin-bottom:6px;">' + fmtDate(tk.created_at) + '</div>' +
                    '<div style="font-size:12px;color:#463f39;">' + fmtBody(tk.message) + '</div>' +
                    rep +
                    replyBox +
                '</div>';
            }).join('') : '<div class="tk-p-empty">Henüz gönderilmiş destek talebiniz yok.</div>';
            body = ticketForm + myTickets;
        }
        host.innerHTML = renderPortalShell('YARDIM MERKEZİ & DESTEK', 'fa-solid fa-life-ring', tabs + body);
    }

    window._tkHelpTab = function(t) { state.helpTab = t; renderHelpView(); };
    window._tkHelpSubmitTicket = function() {
        var subject = document.getElementById('tkTicketSubject').value.trim();
        var message = document.getElementById('tkTicketMsg').value.trim();
        fetch('/api/portal.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'help_create_ticket', subject: subject, message: message })
        }).then(function(r) { return r.json(); }).then(function(res) {
            if (res && res.ok) {
                alert('Destek talebiniz başarıyla gönderildi!');
                loadHelp();
            } else {
                alert((res && res.error) || 'Talep gönderilemedi.');
            }
        });
    };
    window._tkHelpReplyTicket = function(ticketId) {
        var el = document.getElementById('tkReplyMsg_' + ticketId);
        var message = el ? el.value.trim() : '';
        if (message.length < 2) {
            alert('Lütfen mesajınızı yazın.');
            return;
        }
        fetch('/api/portal.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'help_reply_ticket', ticket_id: ticketId, message: message })
        }).then(function(r) { return r.json(); }).then(function(res) {
            if (res && res.ok) {
                loadHelp();
            } else {
                alert((res && res.error) || 'Mesaj gönderilemedi.');
            }
        });
    };

    // ==================== ROUTER SYNC ====================
    var activeRenderedPortal = '';
    function renderActivePortal() {
        var hash = window.location.hash;
        var kind = PORTAL_HASHES[hash] || '';
        if (isMobileLobbyActive()) {
            var mobModal = document.getElementById('tkMobilePortalModal');
            var mobHost = document.getElementById('tkMobilePortalHost');
            if (kind) {
                if (mobModal) mobModal.style.display = 'flex';
                if (activeRenderedPortal !== kind || (mobHost && !mobHost.innerHTML)) {
                    activeRenderedPortal = kind;
                    if (kind === 'forum') loadForum();
                    else if (kind === 'blog') loadBlog();
                    else if (kind === 'wiki') loadWiki();
                    else if (kind === 'help') loadHelp();
                }
            } else {
                activeRenderedPortal = '';
                if (mobModal) mobModal.style.display = 'none';
            }
            return;
        }
        var cw = document.querySelector('.container-window');
        if (!cw) return;

        if (kind) {
            var host = getPortalHost();
            Array.from(cw.children).forEach(function(ch) {
                ch.style.display = (ch.id === 'tkPortalCenterView') ? 'block' : 'none';
            });
            if (activeRenderedPortal !== kind || !host.innerHTML) {
                activeRenderedPortal = kind;
                if (kind === 'forum') loadForum();
                else if (kind === 'blog') loadBlog();
                else if (kind === 'wiki') loadWiki();
                else if (kind === 'help') loadHelp();
            }
        } else {
            activeRenderedPortal = '';
            var existing = cw.querySelector('#tkPortalCenterView');
            if (existing) existing.style.display = 'none';
        }
    }

    window.tkSyncPortalViews = renderActivePortal;
    window.addEventListener('hashchange', renderActivePortal);
    window.addEventListener('popstate', renderActivePortal);
    setTimeout(renderActivePortal, 250);
    setInterval(renderActivePortal, 1200);
})();
