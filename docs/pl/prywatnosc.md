# Dane osobowe i retencja

Modo CMS przechowuje możliwie mało danych osobowych, ale niektóre funkcje nadal
przetwarzają adresy IP i zgłoszenia formularzy. Poniżej opisano, co jest
zapisywane i jak ograniczyć ten zakres.

## Adresy IP

Adresy IP nigdy nie są zapisywane w postaci jawnej. Odwiedziny w analityce,
zgłoszenia formularzy i log zgód przechowują skrót HMAC-SHA-256 tworzony przez
`Core\Privacy::hashIp()`.

Kluczem HMAC jest losowa sól generowana przy pierwszym użyciu i zapisywana w
`data/privacy-salt-RRRR-MM-DD.key`. Sól zmienia się codziennie, więc skróty z
różnych dni nie pozwalają na powiązanie użytkownika. Plik jest czytelny tylko
dla użytkownika serwera WWW, a reguły `data/.htaccess` blokują dostęp przez HTTP.

Stare pliki soli są usuwane przez cron po siedmiu dniach.

## Retencja

Harmonogram cron usuwa stare dane osobowe automatycznie:

| Dane | Ustawienie | Domyślnie |
|---|---|---|
| Zgłoszenia formularzy (`modo_form_submissions`) | `form_retention_days` | 90 dni |
| Log zgód (`cookie_consent_log`) | `consent_retention_days` | 365 dni |
| Odwiedziny (`visits`) | `analytics_retention_days` | 365 dni |
| Dziennik audytu (`audit_log`) | `audit_retention_days` | 365 dni |
| Próby logowania (`login_attempts`) | `login_attempts_retention_days` | 30 dni |

Wartość `0` oznacza przechowywanie bezterminowe — nie jest zalecana. Uruchamiaj
`php tools/cron.php` (lub skonfiguruj token HTTP) co najmniej raz dziennie.

## Kopie zapasowe

Pełna kopia zawiera bazę, `uploads/`, motywy, wtyczki, `modoconfig.php` oraz
małe pliki kluczy z `data/`. Każdą kopię traktuj jak dane wrażliwe: może zawierać
dane osobowe i sekrety. Przechowuj kopie poza katalogiem publicznym i korzystaj
z ustawienia `backup_retention_days` (domyślnie 30 dni).

## Usuwanie danych

- Usuń użytkownika w **Użytkownicy**; autorstwo treści zostanie odłączone, a nie
  usunięte.
- Opróżnij kosz w **Treść → Kosz**, aby usunąć dokumenty i rewizje.
- Użyj **Kopie zapasowe → Usuń**, aby skasować stare archiwa.
- Czyszczenie wszystkich odwiedzin jest dostępne w panelu analityki.
