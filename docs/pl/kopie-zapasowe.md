# Kopie zapasowe i przywracanie

## Tworzenie kopii

W sekcji **Kopie zapasowe** możesz utworzyć:

- **snapshot bazy** (sam plik SQLite) albo
- **pełną kopię** zawierającą `cms.sqlite`, `uploads/`, `themes/`, `plugins/`,
  `modoconfig.php`, `data/installed.lock` oraz małe pliki kluczy z `data/`.

Archiwum pełne powstaje przez `ZipArchive`, a baza jest kopiowana przez
`VACUUM INTO`, więc zmiany z WAL są uwzględnione. Plik trafia do
`data/backups/`, który jest blokowany przed dostępem HTTP przez reguły
`.htaccess` i nginx.

Odpowiedniki w CLI:

```bash
php tools/modo.php backup:create
php tools/modo.php backup:list
php tools/modo.php backup:prune
```

## Przywracanie

Przywracanie jest celowo operacją CLI, ponieważ podmienia działającą bazę i
katalogi aplikacji:

```bash
php tools/modo.php backup:restore modocms-full-backup-2026-12-12-120000.zip
```

Przed podmianą komenda:

1. sprawdza każdą ścieżkę w archiwum (brak `..`, brak ścieżek absolutnych),
2. tworzy świeży snapshot obecnej bazy,
3. podmienia `cms.sqlite` oraz katalogi `uploads/`, `themes/` i `plugins/`,
   zachowując stare wersje do momentu udanej podmiany,
4. kopiuje `modoconfig.php`, `data/installed.lock` i pliki kluczy,
5. generuje ponownie `sitemap.xml` i `robots.txt`.

Zachowaj też kopię obecnego `modoconfig.php` poza katalogiem publicznym:
przywrócona konfiguracja może wskazywać inną domenę lub bazę.

## Retencja

Kopie starsze niż `backup_retention_days` (domyślnie 30 dni) usuwa cron. Kopie
tworzone przez aktualizator są ograniczane do pięciu najnowszych katalogów.
Każdą kopię traktuj jak dane wrażliwe: zawiera dane osobowe i sekrety.
