# Travian Kingdoms Gift

🌐 **Language / Dil:** [Türkçe](README.md) | **English**

An open-source **Travian Kingdoms** private server project featuring desktop and `<= 820px` mobile UI (1:1 APK-style HUD, Hero, and Shop modals), real-time WebSocket chat/push servers, a multi-language Admin Panel, and full offline support with locally hosted CDN/vendor assets.

---

## Changelog: Additions, Fixes & Improvements

### 1. Mobile UI & 1:1 APK Compatibility (`<= 820px`)
- **Mobile Lobby & Game HUD:** Added a 1:1 mobile top resource bar, left rail, bottom dock, and scrollable `optionsBar` for `<= 820px` viewports without altering the desktop layout.
- **Mobile Hero Modal:** Implemented 1:1 mobile Hero views (Inventory, Attributes, Auctions, Adventures, and Hero Editor).
- **Mobile Shop Modal:** Implemented 1:1 mobile Shop card UI (Featured Features / Special Offers).
- **Touch Interaction Fixes:** Resolved single-touch `touchmove` `clientX` `TypeError` in `game.js`, HUD touch event propagation, and `touchend` scroll-in-progress intervention warnings.

### 2. Themes, Events & Visual Assets
- **Seasonal Themes:** Completed Halloween, Birthday, and Winter (snowfall) themes along with all Special Bundles and Admin Panel toggles.
- **Community Challenges:** Fixed the modal layout, progress bars, `balancing.challenge` class binding, `1020px` iframe height, and achieved reward button states.
- **0.120.33 Hero Assets:** Synced 5,032 Halloween `heroAvatar` assets (LTR & RTL), missing thumbnails, `_back` cosmetic layers, `hair17`, `lightgrey` variants, and `heroCustomizations` (cosmetic 105, hair 12–16, pink/blue/purple colors).

### 3. Admin Panel Features & Multi-Language (i18n)
- **Full Multi-Language Support:** Translated all Admin Panel pages and tabs for `tr`, `en`, `de`, and `th`; centralized game and lobby translations under `cdn/0.120.30/lang` with an in-panel translation editor.
- **7 Game-Integrated Admin Modules:** Added Seasons, Events, Game Rules, Robbers, Diplomacy, Battle Rollback, and Prestige management.
- **Player & Server Management:**
  - Preserved and enabled editing the `admin` role in `edit_player`.
  - Added beginner protection management, bulk actions, quick player actions, and a server region/flag selector synced with the lobby.
  - Fixed world reset lifecycle flags, dual/sitter cleanup, table matching, and `server_meta` cache invalidation.
- **Authentication, Registration & Payments:**
  - Added Admin-configurable Social OAuth (Google, Facebook, Instagram, GitHub, Apple), Remember Me, Password Confirmation, Captcha, and Registration Legal Modals (`mellon-dialog`).
  - Fixed Guest Login button alignment and `pointer-events` clickability on the start page.
  - Added Bank Transfer checkout, notifications, and Admin approval workflow to the Buy Gold modal.

### 4. Engine, Security, Performance & Offline Support
- **Client & Server Fixes:** Registered `Travian.Filter.translate`, added `tier2Time`/`tier3Time`/`wondersTime` to `getWorldStats`, and fixed language cookie persistence across subdomains (`lobby`, `game`, `admin`).
- **Reports & Map Guards:** Fixed Reports tabs (Own, Kingdom, Secret Society, Favorites, Search), pagination totals, and favorite toggles; guarded `VillageService.pc()` and map cell settler checks against undefined home troops.
- **100% Offline Operation:** Hosted Bootstrap and Font Awesome locally under `cdn/vendor/` and removed legacy Google+ scripts.
- **Windows Launchers & Tick Engine Resilience:** Added `oyunu-başlat.bat` and `oyunu-durdur.bat` with MySQL port `3306` readiness wait and PowerShell process checks, plus `server2/server.php` startup retries and automatic MySQL reconnection (`reconnectEngineSql`) on `2006 MySQL server has gone away`.

---

## Requirements

- **PHP** 8.1+ (`pdo_mysql`, `mbstring`, `curl`, `xml`, `zip`, `gd`, `intl`)
- **MySQL** 8.0+ or **MariaDB** 10.6+
- **Apache 2.4** (`mod_rewrite`, `mod_headers`, `mod_proxy`, `mod_proxy_http`, `mod_proxy_wstunnel` enabled)
- **Node.js** 18+ & **npm**

---

## Installation Guide

### 1. Import the Database
1. Create a MySQL database named `travian5_new` (`utf8mb4_unicode_ci`).
2. Import `admin/sql.sql` into it:
   ```bash
   mysql -u root -p travian5_new < admin/sql.sql
   ```
3. Update database and domain settings in `config.php`:
   ```php
   define('SQL_HOST', '127.0.0.1');
   define('SQL_USER', 'root');
   define('SQL_PASS', '');
   define('SQL_DATB', 'travian5_new');
   ```
4. Update the `mysql.createPool` credentials in `server/app2.js` and `server_lobby/app.js` to match your MySQL user and password.

### 2. Install Node.js Dependencies
```bash
cd server && npm install --omit=dev
cd ../server_lobby && npm install --omit=dev
```

### 3. Configure Apache VirtualHosts & Subdomains
The game routes modules via subdomains. For local development (e.g., Laragon), `localtest.me` resolves to `127.0.0.1` automatically; in production, replace it with your own domain:

| Subdomain | DocumentRoot | Extra Configuration |
| :--- | :--- | :--- |
| `kingdoms.<domain>` | `/path/to/travian5/index` | — |
| `mellon.<domain>` | `/path/to/travian5/mellon` | `AllowEncodedSlashes On` + CORS |
| `cdn.<domain>` | `/path/to/travian5/cdn` | CORS (`Access-Control-Allow-Origin: *`) |
| `lobby.<domain>` | `/path/to/travian5/lobby` | `/chat/` -> `127.0.0.1:8082` (HTTP + WS Proxy) |
| `ks1.<domain>` | `/path/to/travian5/game/s1` | `Alias /admin /path/to/travian5/admin` and `/chat/` -> `127.0.0.1:8081` |

### 4. Start Services
- **Windows (Laragon):** Run `oyunu-başlat.bat` in the root directory (starts MySQL, Apache, Node `8081`/`8082`, and `server2/server.php`). Use `oyunu-durdur.bat` to stop all services.
- **Linux (Ubuntu/Debian):** Run the following 3 background services (via `systemd` or `pm2`):
  ```bash
  node server/app2.js        # Game Chat/Push (Port 8081)
  node server_lobby/app.js   # Lobby Socket (Port 8082)
  php server2/server.php     # PHP Tick Engine (quests, building, production loop)
  ```

---

## Demo Admin Account

Importing `admin/sql.sql` creates a ready-to-use demo administrator account:

| Field | Value |
| :--- | :--- |
| **Username** | `admin` |
| **Email** | `admin@localtest.me` |
| **Password** | `Admin1234!` |
| **Admin Panel URL** | `http://ks1.localtest.me/admin/` |

> **Security Note:** Change the demo admin password before exposing the server publicly, and optionally configure IP whitelisting or an Admin PIN lock in `admin/admin_access.json`.

---

## How to Create a New Admin Account

### Method 1: Via Admin Panel (Recommended)
1. Register a regular account on the portal (`http://kingdoms.localtest.me/`) and join `World 1` (`ks1`).
2. Sign in to `http://ks1.localtest.me/admin/` with an existing admin account.
3. Open **Player Management & List**, edit the target player, and set **Role** to `Admin` (updates `role='admin'` and `is_admin=1` in both `s1_user` and `global_user`).

### Method 2: Via SQL (Database)
1. Register a normal account first (or insert one directly via SQL).
2. Grant admin privileges by email in MySQL:
   ```sql
   UPDATE `global_user` SET `role`='admin', `is_admin`=1, `level`=9 WHERE `email`='user@example.com';
   UPDATE `s1_user` SET `role`='admin', `is_admin`=1 WHERE `email`='user@example.com';
   ```
3. To insert a brand-new admin directly into `global_user`, generate a bcrypt hash with PHP first:
   ```bash
   php -r "echo password_hash('YourStrongPassword', PASSWORD_BCRYPT);"
   ```
   Then run:
   ```sql
   INSERT INTO `global_user` (`uid`, `username`, `password`, `email`, `timed`, `prestige`, `level`, `role`, `is_admin`)
   VALUES (2, 'newadmin', '$2y$10$GENERATED_BCRYPT_HASH', 'newadmin@example.com', UNIX_TIMESTAMP(), 0, 9, 'admin', 1);
   ```
