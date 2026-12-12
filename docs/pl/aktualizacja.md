# Aktualizacja z 3.9.x do 4.0.x

## Przed aktualizacją

1. **Zrób kopię bazy i całego katalogu aplikacji.** Updater tworzy własny
   snapshot bazy, ale pełna kopia to najbezpieczniejszy rollback.
2. **Nadaj użytkownikowi serwera WWW prawo zapisu do drzewa aplikacji.**
   Updater 3.9 sprawdza tylko część katalogów; pakiet 4.0 zapisuje również
   `assets/` i `api/`:

   ```bash
   chmod -R u+w assets api core admin languages themes plugins data
   ```

3. Jeśli modyfikowałeś pliki wbudowanego motywu lub wtyczki, przenieś zmiany
   do osobnego motywu/wtyczki. Updater nadpisuje pliki dostarczane w pakiecie,
   w tym wbudowane motywy i wtyczki.

## Uruchomienie aktualizacji

Otwórz **Ustawienia → System → Aktualizacje** i zainstaluj najnowsze wydanie.
Updater pobiera ZIP, weryfikuje SHA-256, gdy GitHub je udostępnia, tworzy
kopię plików i snapshot bazy, a następnie podmienia pakiet.

Pierwsze żądanie po aktualizacji uruchamia migrację schematu:

- `PRAGMA user_version` zmienia się z `0` na `3`,
- do `pages` i `page_revisions` dodawane są nowe kolumny,
- lokalne daty publikacji są konwertowane do UTC.

Jeśli aktualizacja się nie powiedzie, nie powtarzaj jej bezmyślnie: przywróć
snapshot bazy i katalog aplikacji z własnej kopii. W wersji 3.9 raport
rollbacku może pokazać `rolled_back: false`, mimo że większość plików została
przywrócona.

## Po aktualizacji

4.0.1 automatycznie zmienia nazwy starego instalatora i katalogu testów przy
pierwszym żądaniu HTTP:

- `install.php` → `install.php.disabled`,
- `tests/` → `tests.disabled`.

Dostarczone reguły `.htaccess` i nginx blokują `/tests/` oraz pliki
`*.disabled`. Jeśli pliki nadal działają, usuń je lub zmień nazwy ręcznie.
Plik `install.php.disabled` zachowaj tylko wtedy, gdy może być potrzebna
ponowna instalacja; w przeciwnym razie go usuń.

## Tokeny API

Tokeny zapisane jako hash SHA-256 działają bez zmian. Tokeny plaintext
utworzone przed 3.0.9 nie są już akceptowane (to poprawka bezpieczeństwa);
wygeneruj nowy token w **Mój profil → Dostęp do API**.
