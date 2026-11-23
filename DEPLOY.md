# Deploy Portal ATK-RTK ke Server Linux

Panduan untuk Ubuntu/Debian dengan Nginx + PHP-FPM + MySQL/MariaDB. Kode diambil dari
GitHub (`hendyagrofarm/atk-rtk`, branch `main`).

## Kebutuhan server

- PHP 8.2 atau lebih baru (8.3 disarankan) dengan ekstensi: `mbstring`, `xml`, `curl`,
  `zip`, `gd`, `mysql`, `bcmath`, `intl`
- Composer 2
- MySQL 8 / MariaDB 10.6+
- Node.js 20+ (untuk build aset Vite). Bisa dilewati dengan `SKIP_ASSETS=1`, tapi aset
  harus dibangun di tempat lain.
- Nginx dan **HTTPS** (wajib agar kamera scan barcode bisa dipakai di HP)

## Pemasangan pertama

```bash
# 1. Paket (Ubuntu 24.04)
sudo apt update
sudo apt install -y nginx mysql-server git unzip curl \
  php8.3-fpm php8.3-cli php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip \
  php8.3-gd php8.3-mysql php8.3-bcmath php8.3-intl
# Composer: https://getcomposer.org/download/  |  Node.js 20: https://nodejs.org

# 2. Database
sudo mysql -e "CREATE DATABASE atk_rtk_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sudo mysql -e "CREATE USER 'atk_rtk'@'localhost' IDENTIFIED BY 'GANTI_PASSWORD_KUAT';"
sudo mysql -e "GRANT ALL PRIVILEGES ON atk_rtk_db.* TO 'atk_rtk'@'localhost'; FLUSH PRIVILEGES;"

# 3. Kode (repo privat: pakai deploy key SSH, lihat bagian bawah)
sudo mkdir -p /var/www/atk-rtk && sudo chown $USER:www-data /var/www/atk-rtk
git clone git@github.com:hendyagrofarm/atk-rtk.git /var/www/atk-rtk
cd /var/www/atk-rtk

# 4. Konfigurasi
cp .env.example .env
php artisan key:generate   # setelah composer install bila gagal
nano .env                  # isi sesuai contoh di bawah

# 5. Hak akses folder tulis
sudo chown -R $USER:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache

# 6. Deploy pertama
chmod +x deploy.sh
./deploy.sh
```

Contoh isi `.env` produksi:

```dotenv
APP_NAME="Portal ATK-RTK"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://atk.domain-anda.id
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=atk_rtk_db
DB_USERNAME=atk_rtk
DB_PASSWORD=GANTI_PASSWORD_KUAT

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
```

### Pindahkan data dari komputer lokal (opsional)

Kode di GitHub **tidak** membawa data. Bila data lokal mau dipakai:

1. Export database lokal (phpMyAdmin → Export, atau `mysqldump atk_rtk_db > atk.sql`),
   lalu impor di server: `mysql -u atk_rtk -p atk_rtk_db < atk.sql`, kemudian `./deploy.sh`
   (migrasi yang belum jalan akan diterapkan).
2. Salin juga folder **`storage/app/`** (tanda tangan digital, kop surat, logo perusahaan).
   Folder ini sengaja tidak masuk git:
   `scp -r storage/app/ user@server:/var/www/atk-rtk/storage/`

## Nginx

`/etc/nginx/sites-available/atk-rtk`:

```nginx
server {
    listen 80;
    server_name atk.domain-anda.id;
    root /var/www/atk-rtk/public;
    index index.php;

    client_max_body_size 10M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/atk-rtk /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d atk.domain-anda.id     # HTTPS gratis (Let's Encrypt)
```

Tanpa domain publik (hanya jaringan kantor), HTTPS tetap dibutuhkan untuk kamera:
gunakan sertifikat internal / self-signed, atau input kode manual dan scanner USB.

## Update berikutnya

Di komputer lokal: commit lalu `git push origin main`. Di server:

```bash
cd /var/www/atk-rtk && ./deploy.sh
```

Sebelum update yang berisi migrasi, backup dulu:
`mysqldump -u atk_rtk -p atk_rtk_db > ~/backup-$(date +%F).sql`

## Akses GitHub dari server (repo privat)

```bash
ssh-keygen -t ed25519 -C "deploy atk-rtk" -f ~/.ssh/atk_rtk_deploy -N ""
cat ~/.ssh/atk_rtk_deploy.pub
```

Tempel kunci publik di GitHub → repo → **Settings → Deploy keys → Add deploy key**
(read-only). Lalu di `~/.ssh/config` server:

```
Host github.com
    IdentityFile ~/.ssh/atk_rtk_deploy
    IdentitiesOnly yes
```

## Akun awal

Bila data lokal diimpor, akun yang ada ikut terbawa.

Untuk server kosong, **jangan jalankan `php artisan db:seed` begitu saja**: `DatabaseSeeder`
membuat akun uji (`admin@example.com`, `staff@example.com`, `approver@example.com`) dengan
password bawaan yang tertulis di kode. Seeder master saja bisa dijalankan terpisah, misalnya
`php artisan db:seed --class=CategorySeeder --force`.

Buat super admin pertama lewat tinker (password diketik sendiri, jangan disimpan di file):

```bash
php artisan tinker
>>> App\Models\User::forceCreate(['name' => 'Super Admin', 'email' => 'nama@perusahaan.id',
...   'password' => bcrypt('PASSWORD_KUAT'), 'role' => 'super_admin', 'is_active' => true,
...   'email_verified_at' => now()]);
```
