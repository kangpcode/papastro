# Panduan Deploy Papastro Framework di cPanel & aaPanel (SQLite Default)

Papastro Framework dirancang agar **100% kompatibel langsung (out-of-the-box)** di shared hosting **cPanel** (Apache/LiteSpeed) maupun **VPS Panel aaPanel** (Nginx/Apache) menggunakan database bawaan **SQLite** tanpa memerlukan instalasi server MySQL, swoole, atau ekstensi C tambahan.

---

## 1. Deploy di cPanel (Shared Hosting / Apache / LiteSpeed)

1. **Upload File Project:**
   - Upload seluruh folder project Papastro ke hosting Anda (misal ke `/home/username/papastro-app/` atau langsung ke `/home/username/public_html/`).
2. **Konfigurasi Document Root (Disarankan):**
   - Arahkan Document Root domain/subdomain Anda ke folder `public/` (contoh: `/home/username/papastro-app/public`).
   - File `public/.htaccess` sudah tersedia otomatis untuk menangani routing URL bersih dan meneruskan header `Authorization`.
   - **Jika upload langsung ke `public_html/` (primary domain):** File root `.htaccess` bawaan Papastro otomatis memblokir akses langsung ke `.env`, `database/`, `storage/`, `app/`, `config/`, serta meneruskan request dengan aman ke `public/index.php`.
3. **Database SQLite Bawaan:**
   - Pastikan PHP Selector di cPanel mengaktifkan ekstensi `pdo` dan `pdo_sqlite` (aktif secara default hampir di semua cPanel PHP 8.1–8.4).
   - File database berada di `database/database.sqlite`. Pastikan folder `database/` dan `storage/` memiliki izin tulis (`chmod 755` atau `775`).
   - Untuk performa tinggi di CageFS/NFS shared hosting, jika `WAL` mode tidak didukung filesystem hosting, Papastro otomatis melakukan fallback aman ke mode jurnal standar `DELETE` tanpa error.
4. **Jalankan Migrasi & Key:**
   ```bash
   php papastro hosting:prepare --cpanel
   php papastro doctor
   php papastro migrate
   ```

---

## 2. Deploy di aaPanel (Nginx / Apache + PHP-FPM)

1. **Buat Website di aaPanel:**
   - Upload project ke `/www/wwwroot/domainanda.com`.
   - Masuk ke **Website Settings -> Site directory -> Running directory**, pilih **`/public`** lalu klik Save.
2. **Penting — Pengaturan Anti-XSS (`open_basedir`) aaPanel:**
   - Secara default aaPanel mengaktifkan opsi *"Anti-XSS attack"* yang mengunci PHP hanya bisa membaca folder `/public`.
   - **Nonaktifkan (uncheck)** opsi tersebut pada **Site directory**, ATAU pastikan `open_basedir` mengarah ke folder root project `/www/wwwroot/domainanda.com/` agar `public/index.php` dapat mengakses `bootstrap/`, `app/`, `libs/`, dan `database/database.sqlite`.
3. **URL Rewrite Nginx:**
   - Masuk ke **Website Settings -> URL Rewrite**, lalu tempel isi file `deploy/aapanel-nginx.conf`:
     ```nginx
     location / {
         try_files $uri $uri/ /index.php?$query_string;
     }
     ```
4. **Database SQLite & Izin Folder (`www` user):**
   - Di aaPanel, pastikan owner folder `database/` dan `storage/` adalah user `www`:
     ```bash
     chown -R www:www database storage
     chmod -R 755 database storage
     php papastro hosting:prepare --aapanel
     php papastro doctor
     php papastro migrate
     ```
