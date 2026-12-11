<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Deploy di Linux dengan Docker dan Nginx host

```text
Browser ── HTTPS ── Nginx host ── 127.0.0.1:8003 ── Caddy/FrankenPHP ── shared-network ── MySQL
```

Nginx host menangani TLS. Image aplikasi membangun aset Vite dan memasang
dependensi Composer, lalu melayani Laravel dengan Caddy dan FrankenPHP (PHP 8.4).
Volume `app-storage` menyimpan berkas Laravel, termasuk QR code.

### Siapkan MySQL dan jaringan

Gunakan jaringan bridge Docker yang sama untuk MySQL dan aplikasi, dengan akses
keluar ke Keycloak. Jika jaringan atau koneksinya sudah tersedia, gunakan nama
jaringan dan alias MySQL yang ada.
Untuk membuat jaringan dan menghubungkan container MySQL yang sudah berjalan,
ganti `mysql-container` dengan namanya.

```sh
docker network create shared-network
docker network connect --alias mysql shared-network mysql-container
docker network inspect shared-network --format '{{range .IPAM.Config}}{{println .Gateway}}{{end}}'
```

Gunakan gateway IPv4 yang ditampilkan untuk `TRUSTED_PROXY_IP`. Nginx host
muncul sebagai alamat ini ketika Docker meneruskan koneksi dari port loopback.
Siapkan database dan akun MySQL khusus untuk aplikasi, dengan izin migrasi
pada database tersebut. Laravel menggunakan alias jaringan MySQL sebagai
`DB_HOST` dan port internal MySQL (biasanya `3306`).

Jika MySQL belum ada, buat file privat di luar direktori repo dengan variabel
`MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`, dan `MYSQL_ROOT_PASSWORD`.
Ganti path contoh berikut dengan path file tersebut. Volume `mysql-data`
menyimpan data MySQL. Gunakan nama volume tersendiri untuk instance baru.

```sh
docker run -d --name mysql --restart unless-stopped \
  --network shared-network --network-alias mysql \
  --env-file /path/to/mysql.env -v mysql-data:/var/lib/mysql mysql:8.4
```

### Build dan jalankan aplikasi

Buat `.env` dari `.env.example` untuk instalasi baru, lalu isi nilai berikut
sesuai server. Gunakan tanda kutip tunggal pada nilai literal yang mengandung
`$`, agar Compose tidak menginterpolasinya.

```dotenv
APP_URL=https://karyawan.example.com
SESSION_SECURE_COOKIE=true
MYSQL_NETWORK=shared-network
TRUSTED_PROXY_IP=172.20.0.1
APP_PORT=8003
DB_CONNECTION=mysql
DB_HOST=mysql
DB_PORT=3306
DB_DATABASE=employee_info
DB_USERNAME=employee_info
DB_PASSWORD='ganti-dengan-password-mysql'
KEYCLOAK_REDIRECT_URI=https://karyawan.example.com/auth/keycloak/callback
```

Isi pengaturan Keycloak lainnya sesuai bagian [Keycloak SSO](#keycloak-sso).
Pertahankan `APP_KEY` dari instalasi lama. Untuk instalasi baru, jalankan perintah
`key:generate` setelah build, lalu simpan hasilnya sebagai `APP_KEY` di `.env`.

```sh
docker compose config --quiet
docker compose build --pull
docker compose run --rm --no-deps app php artisan key:generate --show
```

Jalankan migrasi sesudah MySQL siap. Jalankan dua seeder ini pada database
baru agar peran dan izin bawaan tersedia sebelum login pertama.

```sh
docker compose run --rm --no-deps app php artisan migrate --force
docker compose run --rm --no-deps app php artisan db:seed --class=PermissionSeeder --force
docker compose run --rm --no-deps app php artisan db:seed --class=RoleSeeder --force
docker compose up -d --wait
curl -fsS http://127.0.0.1:8003/up
```

Untuk pindah dari Compose lama, cadangkan database dan volume aplikasi, lalu
hentikan trafik tulis sebelum migrasi. Jika tetap memakai instance MySQL lama,
hubungkan container MySQL tersebut ke jaringan bersama dan salin kredensial
lama dari `DOCKER_DB_*` ke `DB_*` bila sebelumnya memakai variabel tersebut.
Jika pindah ke instance lain, pulihkan database ke instance tujuan
sebelum migrasi. Pertahankan nama proyek Compose agar `app-storage` yang lama
dipakai kembali. Hentikan container `web` lama saat mengalihkan trafik ke Nginx host.
Pertahankan container DB lama bila masih dipakai, termasuk saat Compose memberi
peringatan tentang layanan lama. Hindari opsi `--remove-orphans` dan
`down --volumes` saat transisi.

### Aktifkan Nginx di host

Salin [template Nginx](docker/nginx/employee-info-poho.conf) ke konfigurasi Nginx
host, misalnya `/etc/nginx/conf.d/employee-info-poho.conf`. Ganti domain dan path
sertifikat TLS. Jika host sudah memiliki virtual host HTTPS untuk domain tersebut,
gunakan konfigurasi proxy di blok `location /` pada virtual host itu. Samakan
port `proxy_pass` dan URL pemeriksaan lokal dengan `APP_PORT` bila nilainya
diubah. Format access log dalam template mencatat path tanpa query string callback
Keycloak.

```sh
sudo nginx -t && sudo systemctl reload nginx
curl -fsS https://karyawan.example.com/up
```

Periksa halaman login, alur masuk Keycloak, dan satu QR code melalui domain publik.
Gunakan `docker compose logs --tail=100 app` untuk memeriksa startup. Jika
pemeriksaan dari host mendapat HTTP 403, cocokkan `TRUSTED_PROXY_IP` dengan
gateway IPv4 jaringan yang dipakai aplikasi, lalu jalankan kembali
`docker compose up -d --wait`.

## Keycloak SSO

Configure the `KEYCLOAK_*` settings from `.env.example` in the deployment environment.
Use a confidential OpenID Connect client with Standard Flow, RS256 ID tokens,
and PKCE S256. Register `KEYCLOAK_REDIRECT_URI` as the exact callback URL
(`/auth/keycloak/callback`). Use HTTPS with `SESSION_SECURE_COOKIE=true` and
`APP_DEBUG=false` in production. The ID token must identify this client as
its sole audience and include the verified email claim. Apply the users
migration before deploying SSO and seed roles and permissions on a fresh database.

Set `DEFAULT_ADMIN_EMAIL` to a verified realm email to bootstrap administrator
access. If that email already belongs to a local account, link its existing UUID
to the subject confirmed in Keycloak before signing in:

```sh
php artisan keycloak:link <local-user-uuid> <keycloak-subject>
```

The first sign-in to a prelinked account must also match its verified email.
New non-admin accounts can request access by signing in once. An application
administrator then assigns a role or permission in the User screen. The same
screen can deactivate an account. To send an authorized employee directly to
their public ID card after sign-in, add `--employee=<local-employee-uuid>` to
the link command. This requires matching emails and preserves existing employee
links.

In the Keycloak Admin Console, select realm **company-dev** and open
**Clients → the client configured by `KEYCLOAK_CLIENT_ID` → Settings → Access
settings**. Save the client after adding this exact value under
**Valid Post Logout Redirect URIs**.

```text
https://employee-info.pojokhoreka.com/login
```

Set `KEYCLOAK_POST_LOGOUT_REDIRECT_URI=https://employee-info.pojokhoreka.com/login`
on the production app. If this variable is blank, Laravel uses the host, port,
and base path of `KEYCLOAK_REDIRECT_URI` with the `/login` route. A separate
local client or deployment using callback
`http://localhost:8000/auth/keycloak/callback` needs the exact local entry
`http://localhost:8000/login`.

New sign-ins keep an encrypted ID token in the Laravel session for SSO logout.
Keycloak uses it to return users directly to the application login page when
the client allows automatic redirection. If the Keycloak client has a
**Logout confirmation** setting, disable it for automatic redirection.
Sessions created before this change may still show a confirmation screen on
their first logout.
[Keycloak logout documentation](https://www.keycloak.org/securing-apps/oidc-layers)

## Organization and employees

Pause organization and employee writes while applying the migrations. Each
employee keeps their existing position and division UUIDs. Positions can be
assigned across divisions, and later rows with duplicate position codes receive
a suffix based on their record ID. The independence migration runs forward only.

The earlier hierarchy migration assigned inactive **Belum Ditentukan** records
where divisions or positions were missing and supplied `LEGACY-` identifiers
where employee numbers were missing. For duplicate user links, it kept the
email-matching employee where possible and recorded the previous links in
`legacy_user_uuid`.

Employee spreadsheet imports resolve `posisi` independently by code or unique
name. Use `departemen` to distinguish divisions that share a name or code.
New employees need both a position and a division. Format NIP cells as text to
preserve leading zeros.

Public ID cards and their QR codes use `APP_URL` with the `/id-card/{slug}`
route. Set `APP_URL` to the address visitors use, including the port for local
development (`http://localhost:8000`).
Slugs are assigned from employee names, with a suffix for duplicates, and stay
stable when names change. Employee details and both QR exports generate current
codes. Existing UUID-qualified links redirect to the matching public card.

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
