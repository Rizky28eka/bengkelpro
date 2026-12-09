# Penyebaran (demo publik)

Seluruh aplikasi berjalan di Docker (`compose.yml`): web (FrankenPHP), antrean, penjadwal, Reverb, dan MySQL 8.4.
Di host hanya ada nginx (TLS lewat certbot) yang meneruskan ke `127.0.0.1:8280` (web) dan `8281` (WebSocket).
Alamat server dan rahasia tidak disimpan di repositori.

Sekali saja di server:

    DOMAIN=<domain> bash deploy/setup-env.sh          # membuat /srv/bengkelpro/.env dan db.env
    cp deploy/nginx.conf /etc/nginx/sites-available/<domain>
    ln -s ../sites-available/<domain> /etc/nginx/sites-enabled/
    nginx -t && systemctl reload nginx
    certbot --nginx -d <domain>

Rilis commit HEAD dari komputer pengembang:

    DEPLOY_HOST=pengguna@server deploy/deploy.sh

Data demo pertama dan reset manual (hanya jalan bila `DEMO_MODE=true`):

    cd /srv/bengkelpro/releases/$(cat /srv/bengkelpro/current)/deploy
    TAG=$(cat /srv/bengkelpro/current) docker compose exec web php artisan demo:reset

Kembali ke rilis sebelumnya: jalankan `TAG=<commit lama> docker compose up -d` dari folder rilis lama.
Migrasi tidak diturunkan otomatis.
