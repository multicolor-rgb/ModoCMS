# Instalacja

**Polski** | [English](../en/installation.md)

Ten przewodnik przeprowadzi Cię przez instalację Modo CMS — od wymagań po działającą stronę. Działa zarówno w **katalogu głównym domeny**, jak i w **podkatalogu**.

Dalej: [Obsługa systemu](obsluga.md) opisuje panel, treść, media, ustawienia i backupy.

---

## 1. Wymagania

| Element | Minimum |
|---|---|
| PHP | **8.0** lub nowszy |
| Rozszerzenia PHP | `pdo_sqlite`, `sqlite3`, `mbstring` |
| Serwer WWW | Apache (z `mod_rewrite`, `.htaccess`) lub Nginx |
| Prawa zapisu | katalogi `data/` i `uploads/` muszą być zapisywalne przez użytkownika serwera WWW |

Sprawdź wersję PHP i rozszerzenia:

```bash
php -v
php -m | grep -E 'pdo_sqlite|sqlite3|mbstring'
```

---

## 2. Pobranie plików

**Instalacja w katalogu głównym** (strona pod `https://example.com/`):

```bash
cd /var/www/html
git clone <adres-repozytorium> .
```

**Instalacja w podkatalogu** (strona pod `https://example.com/modocms/`):

```bash
cd /var/www/html
git clone <adres-repozytorium> modocms
```

---

## 3. Uprawnienia plików

Katalog `data/` przechowuje bazę SQLite, a `uploads/` — pliki multimedialne. Oba muszą być zapisywalne przez użytkownika serwera WWW (często `www-data`).

```bash
# instalacja w katalogu głównym
chmod -R 775 data uploads

# instalacja w podkatalogu
chmod -R 775 modocms/data modocms/uploads
```

> 💡 Pliki `.htaccess` w `data/` i `uploads/` blokują już bezpośredni dostęp HTTP, więc wrażliwe pliki nie zostaną pobrane.

---

## 4. Uruchomienie instalatora

Otwórz instalator w przeglądarce:

* Katalog główny: `https://example.com/install.php`
* Podkatalog: `https://example.com/modocms/install.php`

Przejdź przez kreatora (utworzenie bazy, konto administratora, podstawowe ustawienia). **Po zakończeniu usuń plik `install.php`.**

```bash
rm install.php
```

Po instalacji:

* Frontend: `https://example.com/` (lub `/modocms/`)
* Panel: `https://example.com/admin/` (lub `/modocms/admin/`)

---

## 5. Konfiguracja serwera WWW

### Apache

Modo CMS zawiera plik `.htaccess`, który przepisuje cały ruch na `index.php`. Upewnij się, że nadpisywanie jest dozwolone, a wymagane moduły włączone.

```apache
<Directory /var/www/html>
    AllowOverride All
    Require all granted
</Directory>
```

```bash
# Debian/Ubuntu
sudo a2enmod rewrite headers
sudo systemctl restart apache2
```

> 🔒 **Nigdy nie dodawaj `RewriteBase /nazwa/`** do `.htaccess`. Bazowa ścieżka wykrywa się automatycznie; dodanie `RewriteBase` psuje instalację w katalogu głównym.

### Nginx

Nginx ignoruje `.htaccess`, więc dodaj blok `server`. Instalacja w katalogu głównym:

```nginx
# ---------------------------------------------------------------------------
# ModoCMS - nginx equivalent of the shipped .htaccess rules
# Paste this inside the "server { ... }" block of your site and adjust the
# fastcgi_pass socket to your PHP-FPM version.
# ---------------------------------------------------------------------------

# 1. Never serve these directories or files directly
location ~ ^/(data|languages|core)/  { deny all; }
location ~ ^/(plugins|tests)/.*\.php$ { deny all; }
location ~ ^/uploads/cache/         { deny all; }
location ~ /\.(?!well-known)        { deny all; }
location ~* \.(sqlite3?|db|sql|log|ini|lock|bak|orig|old|dist)$ { deny all; }
location ~ ^/uploads/.*\.(php|phtml|php[0-9]|phps|pht|phar|cgi|pl|py|sh|shtml)$ { deny all; }
location = /modoconfig.php          { deny all; }
location = /composer.lock           { deny all; }

# 2. Front controller (works in the document root and in a subfolder)
location / {
    try_files $uri $uri/ /index.php?$query_string;
}

# 3. PHP execution
location ~ \.php$ {
    try_files $uri =404;
    include fastcgi_params;
    fastcgi_pass unix:/run/php/php8.2-fpm.sock;   # adjust to your socket
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_param HTTPS $https if_not_empty;
    client_max_body_size 16m;                     # keep >= upload_max_size
}

# 4. Security headers (mirror of the .htaccess rules)
add_header X-Content-Type-Options nosniff always;
add_header X-Frame-Options SAMEORIGIN always;
add_header X-Permitted-Cross-Domain-Policies none always;
add_header Content-Security-Policy "default-src 'self' https: data: blob:; script-src 'self' 'unsafe-inline' 'unsafe-eval' blob: https:; style-src 'self' 'unsafe-inline' https:; img-src 'self' data: blob: https:; font-src 'self' data: https:; connect-src 'self' https:; worker-src 'self' blob:; media-src 'self' data: blob: https:; frame-src 'self' https:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'" always;
add_header Referrer-Policy "strict-origin-when-cross-origin" always;
add_header Permissions-Policy "geolocation=(), microphone=(), camera=()" always;
add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;


# 5b. Static asset caching
location ~* \.(css|js|mjs|woff2?)$ { expires 30d; add_header Cache-Control "public"; }
location ~* \.(jpg|jpeg|png|gif|webp|svg)$ { expires 7d; add_header Cache-Control "public"; }

# 5. Compression
gzip on;
gzip_types text/html text/css text/plain text/xml application/javascript application/json image/svg+xml;

# NOTE: the plugin asset rewrite rules from .htaccess are not needed here -
# "try_files" already resolves the physical files.
```

Poniższy blok jest generowany z `Core\Setup::webServerRules()` (widoczny też w **Ustawienia → System**). Wypisz go przez `php tools/modo.php nginx`, wklej do bloku `server { ... }` i dopasuj `fastcgi_pass`.

Instalacja w podkatalogu — zmień regułę routingu:

```nginx
    location /modocms/ {
        try_files $uri $uri/ /modocms/index.php?$query_string;
    }
```

### Wbudowany serwer PHP (tylko do developmentu)

```bash
# katalog główny
php -S localhost:8000 -t /var/www/html

# podkatalog
cd /var/www/html
php -S localhost:8000
# otwórz http://localhost:8000/modocms/
```

Wbudowany serwer nie odczytuje `.htaccess`. Dla czystych URL-i użyj Apache/Nginx albo dołącz własny router-skrypt: `php -S localhost:8000 router.php`.

---

## 6. Rozwiązywanie problemów

| Objaw | Prawdopodobna przyczyna / rozwiązanie |
|---|---|
| Biała strona / HTTP 500 | Sprawdź log błędów PHP; upewnij się, że PHP ≥ 8.0 i `pdo_sqlite` jest włączone. |
| Instalator nie może zapisać | Katalogi `data/` i `uploads/` nie są zapisywalne. Powtórz `chmod` i sprawdź właściciela. |
| „404” na każdej stronie poza główną | Wyłączone przepisywanie URL. Włącz `mod_rewrite`/`AllowOverride All` (Apache) lub dodaj blok Nginx. |
| Style/obrazy 404 w podkatalogu | Źle wykryta baza — upewnij się, że `.htaccess` **nie** ma `RewriteBase`. |
| Brak zasobów edytora | Sprawdź, czy istnieje `admin/assets/vendor/`; wszystkie biblioteki są dołączone lokalnie (bez CDN). |

---

## Kolejne kroki

* [Tworzenie pluginów (natywne Modo)](pluginy.md)
* [Tworzenie wtyczek w stylu GetSimple](wtyczki.md)
* [Funkcje motywu — referencja](funkcje-motywu.md)
* [Hooki — referencja](hooki.md)
* [Przykłady](przyklady.md)
