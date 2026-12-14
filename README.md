# Travian Kingdoms Gift

🌐 **Dil / Language:** **Türkçe** | [English](README.en.md)

Açık kaynaklı **Travian Kingdoms** özel sunucu projesi. Masaüstü ve `<= 820px` mobil arayüz (1:1 APK uyumlu HUD, Kahraman ve Mağaza modalları), gerçek zamanlı WebSocket sohbet/bildirim sunucuları, çoklu dil destekli Admin Paneli ve tam çevrimdışı (yerel CDN/vendor) çalışma desteği içerir.

---

## Yapılan Eklemeler, Düzeltmeler ve Yenilikler

### 1. Mobil Arayüz & 1:1 APK Uyumluluğu (`<= 820px`)
- **Mobil Lobi ve Oyun HUD:** Masaüstü görünümünü bozmadan `<= 820px` ekranlar için 1:1 mobil üst hammadde çubuğu, sol menü rayı, alt dock ve kaydırılabilir `optionsBar` tasarlandı.
- **Mobil Kahraman Modalı:** Envanter, Özellikler, Açık Artırmalar, Maceralar ve Kahraman Editörü 1:1 mobil arayüzle eklendi.
- **Mobil Mağaza Modalı:** Seçkin Özellikler ve Muhteşem Teklifler sekmeleri 1:1 mobil kart tasarımına geçirildi.
- **Dokunmatik Hata Düzeltmeleri:** `game.js` içindeki tek parmak `touchmove` `clientX` `TypeError` hatası, HUD dokunma yayılımı ve `touchend` scroll-in-progress uyarıları giderildi.

### 2. Temalar, Etkinlikler ve Görsel Varlıklar
- **Mevsimsel Temalar:** Halloween, Doğum Günü (Birthday) ve Kış (Winter / kar yağışı) temaları ile tüm Özel Paketler (Special Bundles) Admin Paneli kontrolleriyle tamamlandı.
- **Topluluk Görevleri (Community Challenges):** Modal arayüzü, ilerleme çubukları, `balancing.challenge` sınıfı, `1020px` iframe yüksekliği ve kazanılmış ödül buton durumları düzeltildi.
- **0.120.33 Kahraman Varlıkları:** 5.032 adet Halloween `heroAvatar` görseli (LTR ve RTL), eksik küçük resimler, `_back` kozmetik katmanları, `hair17`, `lightgrey` renkleri ve `heroCustomizations` (kozmetik 105, saç 12–16, pembe/mavi/mor renkler) senkronize edildi.

### 3. Admin Paneli Yenilikleri ve Çoklu Dil (i18n)
- **Çoklu Dil Desteği:** Admin Panelinin tüm sayfaları ve sekmeleri `tr`, `en`, `de` ve `th` dilleri için çeviri sözlüğüne bağlandı; oyun ve lobi çevirileri `cdn/0.120.30/lang` altında merkezileştirilip Admin Paneli içine çeviri düzenleyici eklendi.
- **7 Yeni Oyun-Entegreli Yönetim Modülü:** Sezonlar, Etkinlikler, Oyun Kuralları, Haydutlar (Robbers), Diplomasi, Savaş Geri Alma (Battle Rollback) ve Prestij yönetimi eklendi.
- **Oyuncu & Sunucu Yönetimi:**
  - Oyuncu düzenlemede (`edit_player`) `admin` rolünün korunması ve düzenlenebilmesi sağlandı.
  - Başlangıç koruması yönetimi, toplu işlemler, hızlı oyuncu aksiyonları ve sunucu bölge/bayrak seçici eklendi.
  - Dünya sıfırlama (`world reset`) yaşam döngüsü bayrakları, dual/sitter temizliği, tablo eşleştirme ve `server_meta` önbellek temizleme düzeltildi.
- **Kayıt, Giriş & Ödeme Sistemleri:**
  - Admin üzerinden yapılandırılabilir Sosyal OAuth (Google, Facebook, Instagram, GitHub, Apple), Beni Hatırla, Şifre Onayı, Captcha ve Kayıt Yasal Modalları (`mellon-dialog`) eklendi.
  - Misafir Girişi butonu hizalama ve `pointer-events` tıklanabilirlik sorunu çözüldü.
  - Altın Satın Alma modalına Banka Havalesi, bildirim ve Admin onay akışı eklendi.

### 4. Motor, Güvenlik, Performans ve Çevrimdışı Çalışma
- **İstemci & Sunucu Düzeltmeleri:** `Travian.Filter.translate` Angular filtresi kaydedildi, `getWorldStats` içine `tier2Time`/`tier3Time`/`wondersTime` eklendi, alt alan adları arası dil çerezi kalıcılığı sağlandı.
- **Raporlar & Harita:** Rapor sekmeleri (Kendi, Krallık, Gizli Cemiyet, Favoriler, Arama), sayfalama ve favori ekleme/çıkarma düzeltildi; `VillageService.pc()` ve harita hücresi göçmen kontrolleri güvenli hale getirildi.
- **%100 Çevrimdışı Destek:** Bootstrap ve Font Awesome dosyaları `cdn/vendor/` altına yerel olarak taşındı, eski Google+ scripti kaldırıldı.
- **Windows Başlatıcı & Tick Motoru Dayanıklılığı:** `oyunu-başlat.bat` ve `oyunu-durdur.bat` oluşturuldu; MySQL `3306` portu hazır olana kadar bekleme, PowerShell süreç kontrolü ve `server2/server.php` içinde `MySQL server has gone away` (`2006`) hatalarına karşı otomatik yeniden bağlanma eklendi.

---

## Gereksinimler

- **PHP** 8.1+ (`pdo_mysql`, `mbstring`, `curl`, `xml`, `zip`, `gd`, `intl`)
- **MySQL** 8.0+ veya **MariaDB** 10.6+
- **Apache 2.4** (`mod_rewrite`, `mod_headers`, `mod_proxy`, `mod_proxy_http`, `mod_proxy_wstunnel` aktif)
- **Node.js** 18+ ve **npm**

---

## Kurulum Rehberi

### 1. Veritabanını İçe Aktarın
1. MySQL üzerinde `travian5_new` adında bir veritabanı oluşturun (`utf8mb4_unicode_ci`).
2. `admin/sql.sql` dosyasını bu veritabanına içe aktarın:
   ```bash
   mysql -u root -p travian5_new < admin/sql.sql
   ```
3. Kök dizindeki `config.php` dosyasında veritabanı ve alan adı ayarlarını düzenleyin:
   ```php
   define('SQL_HOST', '127.0.0.1');
   define('SQL_USER', 'root');
   define('SQL_PASS', '');
   define('SQL_DATB', 'travian5_new');
   ```
4. `server/app2.js` ve `server_lobby/app.js` dosyalarındaki MySQL havuz (`mysql.createPool`) bağlantı bilgilerini kendi MySQL kullanıcı/şifrenizle güncelleyin.

### 2. Node.js Bağımlılıklarını Yükleyin
```bash
cd server && npm install --omit=dev
cd ../server_lobby && npm install --omit=dev
```

### 3. Apache VirtualHost ve Subdomain Yapılandırması
Oyun alt alan adları üzerinden çalışır. Yerel kurulumda (ör. Laragon) `localtest.me` wildcard DNS otomatik olarak `127.0.0.1`'e yönlenir; canlı sunucuda kendi alan adınızı (ör. `example.com`) kullanın:

| Subdomain | DocumentRoot | Ek Ayar |
| :--- | :--- | :--- |
| `kingdoms.<domain>` | `/path/to/travian5/index` | — |
| `mellon.<domain>` | `/path/to/travian5/mellon` | `AllowEncodedSlashes On` + CORS |
| `cdn.<domain>` | `/path/to/travian5/cdn` | CORS (`Access-Control-Allow-Origin: *`) |
| `lobby.<domain>` | `/path/to/travian5/lobby` | `/chat/` -> `127.0.0.1:8082` (HTTP + WS Proxy) |
| `ks1.<domain>` | `/path/to/travian5/game/s1` | `Alias /admin /path/to/travian5/admin` ve `/chat/` -> `127.0.0.1:8081` |

### 4. Servisleri Başlatın
- **Windows (Laragon):** Kök dizindeki `oyunu-başlat.bat` dosyasını çalıştırın (MySQL, Apache, Node `8081`/`8082` ve `server2/server.php` otomatik başlar). Durdurmak için `oyunu-durdur.bat` kullanın.
- **Linux (Ubuntu/Debian):** Aşağıdaki 3 arka plan sürecini (`systemd` veya `pm2` ile) çalıştırın:
  ```bash
  node server/app2.js        # Oyun Chat/Push (Port 8081)
  node server_lobby/app.js   # Lobi Socket (Port 8082)
  php server2/server.php     # PHP Tick Engine (Görev, inşaat, üretim döngüsü)
  ```

---

## Demo Admin Hesabı

`admin/sql.sql` dosyasını içe aktardığınızda aşağıdaki hazır demo yönetici hesabı oluşturulur:

| Alan | Değer |
| :--- | :--- |
| **Kullanıcı Adı** | `admin` |
| **E-posta** | `admin@localtest.me` |
| **Şifre** | `Admin1234!` |
| **Admin Paneli** | `http://ks1.localtest.me/admin/` |

> **Güvenlik Uyarısı:** Sunucuyu herkese açık yayınlamadan önce mutlaka demo admin şifresini değiştirin ve isteğe bağlı olarak `admin/admin_access.json` üzerinden IP kısıtlaması veya Admin PIN kilidi tanımlayın.

---

## Yeni Admin Hesabı Nasıl Oluşturulur?

### Yöntem 1: Admin Paneli Üzerinden (Önerilen)
1. Önce oyun portalından (`http://kingdoms.localtest.me/`) normal bir oyuncu hesabı ile kayıt olup `Dünya 1` (`ks1`) dünyasına giriş yapın.
2. Mevcut admin hesabıyla `http://ks1.localtest.me/admin/` adresine girin.
3. **Oyuncu Yönetimi & Listesi** sekmesinden ilgili oyuncuyu bulup **Düzenle**'ye tıklayın ve **Rol** seçeneğini `Admin` olarak kaydedin (hem `s1_user` hem `global_user` tablolarında `role='admin'` ve `is_admin=1` güncellenir).

### Yöntem 2: Veritabanı (SQL) Üzerinden
1. Önce site üzerinden normal bir hesapla kayıt olun (veya doğrudan SQL ile ekleyin).
2. Ardından MySQL üzerinde ilgili kullanıcının e-posta adresine göre yetki verin:
   ```sql
   UPDATE `global_user` SET `role`='admin', `is_admin`=1, `level`=9 WHERE `email`='kullanici@example.com';
   UPDATE `s1_user` SET `role`='admin', `is_admin`=1 WHERE `email`='kullanici@example.com';
   ```
3. Sıfırdan SQL ile şifreli bir admin hesabı eklemek isterseniz önce PHP ile bcrypt hash üretin:
   ```bash
   php -r "echo password_hash('GucluSifreniz', PASSWORD_BCRYPT);"
   ```
   Ardından çıkan hash değerini `global_user` tablosuna ekleyin:
   ```sql
   INSERT INTO `global_user` (`uid`, `username`, `password`, `email`, `timed`, `prestige`, `level`, `role`, `is_admin`)
   VALUES (2, 'yeniadmin', '$2y$10$URETILEN_BCRYPT_HASH', 'yeniadmin@example.com', UNIX_TIMESTAMP(), 0, 9, 'admin', 1);
   ```
