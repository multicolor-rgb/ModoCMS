# Modo CMS

[English](README.md) | **Polski**

[![Strona](assets/badges/website.svg)](https://modocms.top/)
![PHP 8](assets/badges/php.svg)
![SQLite3](assets/badges/sqlite.svg)
![Licencja MIT](assets/badges/license.svg)

**🌐 Strona na żywo:** <https://modocms.top/>

**Modo CMS** to lekki, szybki i modułowy system zarządzania treścią (CMS) oparty na **PHP 8.x** oraz bazie danych **SQLite3**. Zaprojektowany z myślą o programistach ceniących czytelną architekturę opartą na prostych funkcjach proceduralnych, brak zbędnego narzutu obiektowego oraz pełną kontrolę nad kodem szablonów i wtyczek.

---

## 📚 Dokumentacja

| Dokument | English | Polski |
|---|---|---|
| Instalacja | [docs/en/installation.md](docs/en/installation.md) | [docs/pl/instalacja.md](docs/pl/instalacja.md) |
| Tworzenie pluginów (natywne Modo) | [docs/en/plugins.md](docs/en/plugins.md) | [docs/pl/pluginy.md](docs/pl/pluginy.md) |
| Tworzenie wtyczek w stylu GetSimple | [docs/en/getsimple-plugins.md](docs/en/getsimple-plugins.md) | [docs/pl/wtyczki.md](docs/pl/wtyczki.md) |
| Funkcje motywu (opis dla laika) | [docs/en/theme-functions.md](docs/en/theme-functions.md) | [docs/pl/funkcje-motywu.md](docs/pl/funkcje-motywu.md) |
| Hooki (akcje i filtry) | [docs/en/hooks.md](docs/en/hooks.md) | [docs/pl/hooki.md](docs/pl/hooki.md) |
| Typy stron | [docs/en/page-types.md](docs/en/page-types.md) | [docs/pl/typy-stron.md](docs/pl/typy-stron.md) |
| Przykłady | [docs/en/examples.md](docs/en/examples.md) | [docs/pl/przyklady.md](docs/pl/przyklady.md) |
| Obsługa systemu | [docs/en/usage.md](docs/en/usage.md) | [docs/pl/obsluga.md](docs/pl/obsluga.md) |
| Tworzenie motywów | [docs/en/themes.md](docs/en/themes.md) | [docs/pl/motywy.md](docs/pl/motywy.md) |
| Styl motywu w edytorze | [docs/en/theme-editor-styles.md](docs/en/theme-editor-styles.md) | [docs/pl/styl-motywu-w-edytorze.md](docs/pl/styl-motywu-w-edytorze.md) |
| API treści | [docs/en/api.md](docs/en/api.md) | [docs/pl/api.md](docs/pl/api.md) |
| Dane osobowe i retencja | [docs/en/privacy.md](docs/en/privacy.md) | [docs/pl/prywatnosc.md](docs/pl/prywatnosc.md) |
| Kopie zapasowe i przywracanie | [docs/en/backups.md](docs/en/backups.md) | [docs/pl/kopie-zapasowe.md](docs/pl/kopie-zapasowe.md) |
| Aktualizacja z 3.9.x | [docs/en/upgrading.md](docs/en/upgrading.md) | [docs/pl/aktualizacja.md](docs/pl/aktualizacja.md) |
| Ustawienia motywu (Customizer) | [docs/en/customizer.md](docs/en/customizer.md) | [docs/pl/customizer.md](docs/pl/customizer.md) |
| Automatyzacja i konserwacja | [docs/en/automation.md](docs/en/automation.md) | [docs/pl/automatyzacja.md](docs/pl/automatyzacja.md) |
| Changelog | [CHANGELOG.en.md](CHANGELOG.en.md) | [CHANGELOG.md](CHANGELOG.md) |

---

## 🚀 Główne cechy

* **Prosta architektura:** Minimalistyczne, łatwe do zapamiętania funkcje szablonu.
* **Baza SQLite3:** Brak konieczności konfiguracji zewnętrznych serwerów bazodanowych – baza w jednym pliku, łatwa do migracji i kopii zapasowych.
* **Dynamiczny Theme Customizer:** Konfiguracja wyglądu z podglądem na żywo. Sekcje i pola (wiele typów) deklaruje się w `theme.json`, przez hooki wtyczek (`modo_customize_register`) lub tworzy bezpośrednio w panelu (builder GUI zapisywany w bazie).
* **Wbudowane pola niestandardowe (Custom Fields):** Obsługa różnych typów pól (tekst, textarea, tekst sformatowany / TinyMCE, galerie z kolumnami, odstępem, lightboxem i podpisami, liczba, checkbox, kolor, obrazek).
* **Typy stron:** Twórz gotowe szablony treści dla stron i wpisów z domyślnymi polami niestandardowymi, dostępne w edytorze i udostępniane motywom przez `get_page_type()` / `is_page_type()`.
* **Architektura wtyczek (Hooks):** System akcji i filtrów pozwalający na łatwą rozbudowę panelu admina oraz frontendu.
* **Edytor treści (bez CDN):** klasyczny WYSIWYG (TinyMCE 6.8.3) dołączony lokalnie. Presety paska narzędzi, biblioteka mediów, kreator siatek i przyciski wtyczek działają od razu.
* **Siatki / frameworki CSS (bez CDN):** Wybór popularnego systemu siatek (Bootstrap, Bulma, Pico, UIkit, Foundation, Tailwind, własny „Modo Grid” lub Custom). Ten sam bundled CSS trafia na frontend i do edytora treści, więc siatka ułożona w edytorze wygląda identycznie na stronie.
* **Bezpieczeństwo:** Ochrona przed SQL Injection (PDO Prepared Statements), CSRF, weryfikacja uprawnień i sanityzacja danych wyjściowych.

---

## 🆕 Co nowego w 3.2.0

* **Site Health:** ocena instalacji i lista problemów do naprawy na dashboardzie.
* **Kosz i podglądy:** przywracanie usuniętych treści oraz podpisane linki do szkiców.
* **RSS i cron:** kanał `/feed.xml`, zadania cykliczne, czyszczenie kosza i odświeżanie sitemapy.
* **Dokumentacja:** nowy przewodnik po automatyzacji i konserwacji na GitHub Pages.

---

## 🆕 Co nowego w 3.1.1

* **Motyw panelu per konto:** ciemny/jasny/auto zapisuje się w bazie i działa po ponownym logowaniu oraz na innych urządzeniach.
* **Poprawka przełącznika:** ujednolicone klucze `localStorage`, migracja starych wartości i właściwy skin TinyMCE.
* **Dokumentacja:** przewodnik po tworzeniu motywów, obsłudze systemu i pełne API treści na GitHub Pages.

---

## 🆕 Co nowego w 3.1.0

* **Theme Customizer:** nowe pola `tinymce`, `pagelink` (link do strony/wpisu), `menu` i `date`.
* **Linki wewnętrzne:** wybór z listy opublikowanych stron/wpisy oraz helpery `get_theme_mod_link()` / `the_theme_mod_link()`.
* **Rich text:** pole TinyMCE z sanityzacją HTML i helperami `get_theme_mod_html()` / `the_theme_mod_html()`.
* **Dokumentacja:** pełny przewodnik po ustawieniach motywu, typach pól i builderze na GitHub Pages.

---

## 🆕 Co nowego w 4.1.1

* **Lista treści:** naprawione stronicowanie i stopka listy treści przy więcej niż 50 dokumentach. Przełącznik jasnego i ciemnego motywu działa ponownie na tym ekranie.

## 🆕 Co nowego w 4.1.0

* **Edytory:** TipTap, Quill i edytor kodu HTML na CodeMirror dołączają do TinyMCE. Domyślny edytor wybierasz w Ustawieniach → Treści, ustawiasz presety paska, wgrywasz obrazy przyciskiem, przez przeciąganie i wklejanie oraz włączasz pełny ekran.
* **Panel administracyjny:** ukrywanie sekcji per konto, układ widżetów kokpitu, presety i grupy menu, poziome menu z rozwijanymi listami oraz schematy kolorów. Edycja dokumentu może przenieść panel ustawień pod edytor i zapamiętuje ten wybór.
* **Aktualizacje:** schemat bazy 10 migruje automatycznie z 4.0.x i zachowuje istniejącą treść oraz ustawienia.

## 🆕 Co nowego w 4.0.1

* **Bezpieczniejsza aktualizacja z 3.9.x:** updater sprawdza `assets/` i `api/`, pierwsze żądanie wyłącza stary instalator i `tests/`, a reguły serwera blokują oba. Przewodnik opisuje uprawnienia, kopie zapasowe i stare tokeny API.

## 🆕 Co nowego w 4.0.0

* **Bezpieczeństwo:** sesje oparte na bazie, serwerowa sanityzacja HTML z `unfiltered_html`, własność mediów, ponowne uwierzytelnienie zmian konta, podgląd w sandboxie, CSRF instalatora, lista dozwolonych originów API oraz aktualizacje fail-closed z SHA-256/Ed25519.
* **Spójność danych:** daty publikacji w UTC, ochrona przed cyklami rodziców, transakcyjny zapis z wykrywaniem konfliktów, pełne snapshoty rewizji, kaskadowy kosz, przekierowania wpisów bloga i bezpieczna migracja domeny.
* **Wydajność:** migracje tylko przy zmianie schematu, kolejka analityki, paginacja panelu, AJAX-owa biblioteka mediów, pamięć podręczna ustawień i ograniczony cache stron.
* **Operacje:** pełne kopie zapasowe z przywracaniem CLI, retencja, lokalne zasoby motywów (bez CDN), generowane reguły nginx i testy regresji po audycie 3.9.0.

## 🆕 Co nowego w 3.0.9

* **Bezpieczeństwo:** ochrona przed zatruciem nagłówka Host, bramka instalacji, hash tokenów API, limity 2FA/resetu, CSRF w uploadzie, sanityzacja SVG i CSP.
* **API treści:** pełny CRUD, terminy ważności tokenów, limity żądań, uprawnienia i dokumentacja OpenAPI.
* **Nowe funkcje:** dziennik aktywności, wyszukiwarka `/search`, planowanie publikacji i testowy e-mail.
* **Narzędzia:** CLI `tools/modo.php`, CI dla PHP 8.0–8.4, test dymny, indeksy bazy i retencja danych.

## 🆕 Co nowego w 3.0.8

* **Customizer bez przeładowywania sidebara:** panel ustawień i podgląd strony to teraz osobne dokumenty. Zmiana ustawienia odświeża wyłącznie iframe podglądu, więc panel zachowuje przewinięcie, rozwinięte sekcje i fokus.
* **Szybszy podgląd CSS:** zmienne CSS są aplikowane bezpośrednio w dokumencie podglądu i ponownie po każdym odświeżeniu ramki.
* **Przewidywalna publikacja i reset:** publikacja oraz reset nadal przeładowują cały edytor, aby każde pole od razu pokazywało zapisane wartości.

---

## 🆕 Co nowego w 3.0.7

* **Helpery miniatur w motywie:** `post_thumbnail_image()` / `page_thumbnail_image()` oraz `post_image_srcset()` / `page_image_srcset()` korzystają z miniatur wybranego obrazka wyróżniającego.
* **Poprawiona orientacja zdjęć z telefonu:** EXIF Orientation jest stosowany także przy tworzeniu WebP, więc pionowe zdjęcia 9:16 pozostają pionowe.
* **Poprawka istniejących mediów:** wymuszone generowanie odtwarza miniatury i kopie WebP; `webp_url()` wraca do oryginału, gdy stara kopia WebP ma złą orientację.
* **Kompletne tłumaczenia:** uzupełniono brakujące klucze EN/PL/DE/ES, a `tools/i18n-audit.php` raportuje przyszłe braki.

---

## 🆕 Co nowego w 3.0.6

* **Zaznacz wszystko w oknie wyboru mediów:** tryb wielokrotnego wyboru ma checkbox „Zaznacz wszystkie”, który respektuje aktualny filtr folderu.
* **Masowa edycja mediów:** zmiana ALT i podpisów, obróbka zaznaczonych zdjęć (obrót, odbicie, rozmiar, jakość) oraz regeneracja ich miniatur.
* **Wymuszone generowanie wszystkich miniatur:** Ustawienia → Wydajność może odtworzyć wszystkie podglądy i miniatury galerii dla całej biblioteki.
* **Automatyczna migracja ALT/podpis:** nowe kolumny w tabeli `media` są dodawane przy aktualizacji.
* **Natychmiastowe odtwarzanie miniatur po edycji:** edycja zdjęcia generuje ponownie wszystkie rozmiary, w tym galeryjne.

---

## 🆕 Co nowego w 3.0.5

* **Podgląd galerii w panelu:** elementy pola gallery korzystają teraz z systemowych miniatur (`thumb.php`, 160 px) zamiast ładować oryginalne obrazy.
* **Obsługa podkatalogów:** `admin/thumb.php` przyjmuje teraz ścieżki zawierające base subdirectory instalacji (np. `/cms/uploads/...`).
* **Bezpieczny fallback:** jeśli miniatury nie da się wygenerować, podgląd wraca do oryginalnego obrazu.
* **Bez zmian w bazie:** aktualizacja z 3.0.4 nie wymaga migracji.

---

## 🆕 Co nowego w 3.0.4

* **TinyMCE jest teraz jedynym edytorem treści:** edytor blokowy Editor.js oraz jego ustawienia, zasoby i mostek dla wtyczek zostały usunięte. Stara treść JSON jest automatycznie konwertowana do HTML przy pierwszym wejściu do panelu; dostępny jest też skrypt CLI `tools/migrate-editorjs.php`.
* **Wygodniejsze edytowanie siatek:** przerywane prowadnice wierszy i kolumn w edytorze, padding kanwy 10 px, automatyczne owijanie treści w `<p>` i normalizacja, dzięki czemu zmiana `h1 → p` nie psuje siatki.
* **Brak poziomego paska przewijania:** `box-sizing: border-box` dla kontenerów i kolumn siatek oraz `overflow-x: hidden` na kanwie edytora.
* **Poprawka trybu ciemnego:** kanwa TinyMCE zawsze pozostaje biała; ciemny motyw obejmuje tylko pasek narzędzi i dialogi.

---

## 🆕 Co nowego w 3.0.3

* **Miniatury galerii:** galerie pól niestandardowych i plugin Modo Gallery ładują teraz miniatury przez `srcset`/`sizes` (domyślnie 480 i 960 px) zamiast pełnych obrazów, a lightbox nadal otwiera oryginał. Istniejące miniatury 240/320 px są wykorzystywane od razu, więc galerie korzystają z miniaturek jeszcze przed pełnym backfillem.
* **Ustawienia miniatur galerii:** *Ustawienia → Wydajność → Miniatury galerii* pozwalają włączyć lub wyłączyć miniatury, przełączyć automatyczne generowanie, ustawić szerokości (domyślnie `480,960`) oraz jakość (domyślnie `78`). Panel pokazuje też licznik brakujących miniaturek galerii i przycisk **Generuj miniatury galerii**, który przetwarza wyłącznie zdjęcia używane w galeriach.
* **Duże zdjęcia:** gdy obraz przekracza limit 20 MP GD, automatycznie używany jest ImageMagick CLI (`/usr/bin/convert`), jeśli jest dostępny — dzięki temu zdjęcia 6000×8000 również dostają miniatury.
* **Diagnostyka:** backfill zwraca liczbę wygenerowanych, pominiętych i nieudanych plików; interfejs pokazuje błędy zamiast fałszywego sukcesu, a błędy generowania trafiają do logu PHP.
* **Pełne URL-e i podkatalogi:** lokalne ścieżki typu `https://example.com/uploads/...` oraz instalacje w podkatalogu (`/cms/uploads/...`) są rozpoznawane poprawnie.
* **Narzędzia biblioteki mediów:** zbiorcze usuwanie zaznaczonych plików i zawartości folderów, lightbox z zoomem i nawigacją oraz edytor obrazów z obrotem, odbiciem, kadrowaniem, zapisem kopii i nadpisaniem.
* **Aktualizator jednym kliknięciem:** *Ustawienia → System* sprawdza najnowsze publiczne wydanie przez GitHub API (z 12-godzinnym cache i ręcznym odświeżaniem), pobiera je po HTTPS, weryfikuje SHA-256, tworzy kopię bazy i każdego podmienianego pliku, a następnie instaluje w trybie konserwacji z automatycznym rollbackiem. Po wyczerpaniu anonimowego limitu API używany jest publiczny kanał wydań, a opcjonalny token GitHub podnosi limit. Katalogi `data/`, `uploads/`, `modoconfig.php` i `install.php` nie są ruszane.
* **Źródło wersji:** `core/Version.php` jest teraz jedynym źródłem wersji aplikacji.
* **Poprawka lightboxa:** kontener `.modo-gallery` nie jest już traktowany jako trigger lightboxa motywu, więc na wpisach „Realizacje” działa tylko GLightbox z pola niestandardowego.
* **Cookie Consent 1.0.1:** baner nie blokuje już przewijania strony w układach `bar`, `card`, `bottom-left` i `bottom-right`; przewijanie blokuje wyłącznie pełnoekranowy modal, którego treść można przewijać.
* **Bezpieczny fallback:** bez GD, Imagicka lub ImageMagick CLI galerie korzystają z oryginalnych obrazów i nic się nie psuje. Panel ostrzega, gdy brakuje backendu lub katalog `uploads/thumbs` nie jest zapisywalny.

---

## 🆕 Co nowego w 3.0.2

* **Opcjonalne style motywu w edytorze treści:** motyw może dostarczyć plik `themes/<motyw>/assets/css/editor.css`, który stylizuje wyłącznie kanwę TinyMCE. Plik jest wykrywany automatycznie — bez nowego ustawienia, bez fallbacku na `style.css` i bez zmian na frontendzie. W `theme.json` można opcjonalnie dodać `editor.body_class` i `editor.content_style`. Zobacz [docs/pl/styl-motywu-w-edytorze.md](docs/pl/styl-motywu-w-edytorze.md).

---

## 🆕 Co nowego w 3.0.1

* **Panel ustawień szablonu:** sekcje są domyślnie zwinięte, a rozwinięte podczas edycji pozostają otwarte po przeładowaniu podglądu; pisanie w polach tekstowych nie odświeża już strony (podgląd aktualizuje się po zakończeniu edycji), a szkic jest zapisywany przed każdym przeładowaniem. **Publikuj** i **Reset** nie odtwarzają już szkicu.

---

## 🆕 Co nowego w 3.0.0

* **Typy stron:** gotowe presety dla stron statycznych i wpisów bloga z domyślnymi polami niestandardowymi — osobny ekran w panelu, funkcje motywu `get_page_type()` / `is_page_type()`, obsługa w API oraz rewizje zachowujące typ dokumentu.
* **Foldery w bibliotece mediów:** jednopoziomowe, fizyczne foldery w `uploads/` z uploadem do wybranego folderu, przenoszeniem pojedynczym i zbiorczym, zmianą nazwy, filtrowaniem z breadcrumbem oraz automatyczną aktualizacją adresów URL w stronach, wpisach, snippetach, ustawieniach, motywie, rewizjach i danych pluginów.
* **Miniatury mediów i galerii:** lekkie podglądy 80/160/240 px w panelu oraz konfigurowalne miniatury galerii 480/960 px generowane przy uploadzie, edycji obrazu i zapisie galerii; narzędzie uzupełniania, `srcset`/`sizes`, leniwe ładowanie, a lightbox nadal otwiera oryginał.
* **Bogatsze pola niestandardowe:** tekst sformatowany (TinyMCE) oraz galerie z kolumnami, odstępem, lightboxem i podpisami.
* **Formularze 1.2.0:** powiadomienia e-mail HTML domyślnie włączone, łańcuch fallbacku odbiorcy, opcjonalne Reply-To na adres nadawcy i przeprojektowany szablon wiadomości.
* **Automatyczne slugi:** zajęty slug nie blokuje już zapisu — w obrębie języka dopisywane jest `-1`, `-2` itd. w edytorze, szybkim szkicu, API i przywracaniu rewizji.

Pełna lista zmian: [CHANGELOG.md](CHANGELOG.md).

---

## 🏷️ Kategorie wpisów (blog)

Wpisy blogowe można grupować w **hierarchiczne kategorie** z wieloma poziomami zagnieżdżenia. Istniejące kategorie stają się kategoriami głównymi, więc migracja jest zgodna wstecz. Obsługa obejmuje panel, motyw i SEO:

* **Panel:** *Kategorie* (`admin/categories.php`, uprawnienie `manage_pages`) — dodawanie, edycja (nazwa, slug, opis, kategoria nadrzędna) i usuwanie kategorii wraz z liczbą przypisanych wpisów. Lista jest wyświetlana hierarchicznie z wcięciami. Slug generuje się automatycznie z nazwy, gdy pole pozostanie puste.
* **Przypisywanie:** w edytorze wpisu (`page-edit.php`) w kolumnie bocznej znajduje się sekcja **Kategorie** (widoczna tylko dla typu *Wpis*) — lista checkboxów z filtrem wyszukiwania, zachowująca kolejność i wcięcia drzewa.
* **Usuwanie:** usunięcie kategorii przenosi jej podkategorie do kategorii nadrzędnej usuwanej kategorii — nie są osierocane ani usuwane. Wpisy przypisane do usuwanej kategorii są automatycznie odłączane (`page_categories` z `ON DELETE CASCADE`).
* **Frontend (funkcje motywu):**
  * `get_post_categories(?int $pageId = null): array` — tablica kategorii wpisu (`id`, `parent_id`, `name`, `slug`, `description`, `depth`).
  * `has_categories(?int $pageId = null): bool` — czy wpis ma przypisane kategorie.
  * `post_categories(?int $pageId = null, string $cssClass = 'post-categories', bool $echo = true)` — linki do archiwów kategorii (klasa `category-badge`).
  * `get_categories(array $args = []): array` — cała hierarchia jako płaska lista pre-order z wcięciem (`parent_id`, `depth`).
  * `get_category_tree(array $args = []): array` — hierarchia jako zagnieżdżone tablice z `children`.
  * `get_category_children(int $parentId = 0, array $args = []): array` — bezpośrednie dzieci kategorii.
* **Archiwum:** `/{slug-strony-bloga}/category/{slug}` (np. `/blog/category/technology`) z paginacją (`?page=N`) i nagłówkiem `Kategoria: {nazwa}`. Archiwum listuje wpisy przypisane bezpośrednio do kategorii; hierarchia jest dostępna w motywie do budowy nawigacji. Opis w `<meta name="description">` pochodzi z pola *Opis* kategorii, w razie braku jest generowany automatycznie. Nieznany slug zwraca 404.
* **Sitemap:** archiwa kategorii trafiają do `sitemap.xml` (priorytet `0.5`), analogicznie do archiwów tagów.

---

## 🌳 Drzewo stron w liście treści

Strony zachowują istniejące relacje rodzic–dziecko. **Treść → Cała treść** wyświetla je teraz jako drzewo z rozwijaniem i zwijaniem, wcięciami, zapamiętywaniem stanu oraz przyciskami **Rozwiń wszystkie** / **Zwiń wszystkie**. Filtry nie ukrywają pasujących wierszy: dziecko, którego rodzic został odfiltrowany, jest pokazywane na poziomie głównym. Widok kosza pozostaje płaski, aby nie mieszać stanów usuniętych i przywróconych dokumentów.

---

## ⚙️ Wymagania systemowe

* PHP **8.0** lub nowszy
* Rozszerzenia PHP: **pdo_sqlite**, **sqlite3**, **mbstring**
* Serwer WWW: **Apache** (z `mod_rewrite` i obsługą `.htaccess`) lub **Nginx**
* Wbudowany aktualizator wymaga rozszerzenia **ZipArchive** oraz wychodzącego połączenia HTTPS (cURL lub `allow_url_fopen`).
* Backend miniaturek (opcjonalny, ale zalecany): rozszerzenie **GD** lub **Imagick** albo ImageMagick CLI (`convert`). Bez żadnego z nich podglądy mediów i galerie korzystają z oryginalnych obrazów.
* Katalog `uploads/` musi być zapisywalny przez PHP, w tym `uploads/thumbs/` na wygenerowane miniatury.

---

## 🌍 Obsługiwane lokalizacje instalacji

Modo CMS działa zarówno w **katalogu głównym domeny**, jak i w **podkatalogu (subfolderze)** — bez ręcznej zmiany konfiguracji:

* katalog główny: `https://example.com/`
* podkatalog: `https://example.com/modocms/`

Bazowa ścieżka jest wykrywana dynamicznie (na podstawie `SCRIPT_NAME` / lokalizacji plików przez `Router::getBaseSubdirectory()`), a plik `.htaccess` **nie zawiera `RewriteBase`** — Apache sam wylicza bazę z katalogu, w którym leży plik. Dzięki temu te same pliki działają w obu przypadkach.

> 🔒 **Nie dodawaj `RewriteBase /nazwa/`** do `.htaccess` — to zepsułoby instalację w katalogu głównym. Pozostaw plik bez tej dyrektywy.

---

## 📦 Instalacja w katalogu głównym (Root)

1. Skopiuj lub sklonuj zawartość projektu **bezpośrednio** do katalogu głównego serwera WWW:
   ```bash
   cd /var/www/html
   git clone <adres-repozytorium> .
   ```
2. Nadaj prawa zapisu katalogom `data/` i `uploads/`:
   ```bash
   chmod -R 775 data uploads
   ```
3. Otwórz w przeglądarce `https://example.com/install.php` i przejdź przez kreator instalacji.
4. Po zakończeniu instalacji usuń plik `install.php`.

Adresy po instalacji: strona główna `https://example.com/`, panel `https://example.com/admin/`.

---

## 📁 Instalacja w podkatalogu (Subfolder)

1. Skopiuj lub sklonuj projekt do podkatalogu:
   ```bash
   cd /var/www/html
   mkdir modocms
   git clone <adres-repozytorium> modocms
   # lub po prostu skopiuj pliki do: /var/www/html/modocms
   ```
2. Nadaj prawa zapisu katalogom `data/` i `uploads/`:
   ```bash
   chmod -R 775 modocms/data modocms/uploads
   ```
3. Otwórz `https://example.com/modocms/install.php` i przejdź przez kreator.

Adresy po instalacji: strona główna `https://example.com/modocms/`, panel `https://example.com/modocms/admin/`. Nie trzeba nic zmieniać — `.htaccess` i runtime wykryją podkatalog automatycznie.

---

## 🛠️ Konfiguracja serwera WWW

### Apache

Plik `.htaccess` (dołączony do projektu) obsługuje przepisywanie ruchu na front controller (`index.php`) zarówno w root, jak i w subfolderze. Upewnij się, że vhost ma włączone nadpisywanie oraz że aktywne są moduły `mod_rewrite` i `mod_headers`:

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

### Nginx

Nginx **nie czyta** `.htaccess`. Wspierana konfiguracja jest generowana z
jednego źródła, `Core\Setup::webServerRules()`, i widoczna w
**Ustawienia → System**. Aktualny blok wypiszesz przez:

```bash
php tools/modo.php nginx
```

Wklej go do bloku `server { ... }` i dopasuj `fastcgi_pass` do swojego gniazda
PHP-FPM. Wygenerowane reguły blokują `data/`, `core/`, `languages/`, `tests/`
oraz pliki PHP w `plugins/` i `uploads/`, więc są surowsze niż stary przykład.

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

Dla instalacji w **podkatalogu** blok `location /` musi wskazywać na front
controller podkatalogu, na przykład:

```nginx
    location /modocms/ {
        try_files $uri $uri/ /modocms/index.php?$query_string;
    }
```

### PHP – wbudowany serwer (tylko do developmentu)

Katalog główny:
```bash
php -S localhost:8000 -t /var/www/html
```

Podkatalog:
```bash
cd /var/www/html
php -S localhost:8000
# otwórz: http://localhost:8000/modocms/
```

> Wbudowany serwer PHP nie odczytuje `.htaccess`. Dla „czystych” URL-i (bez `index.php` w adresie) użyj Apache lub Nginx; w prostym dev-ie można też dołączyć własny router-skrypt (`php -S localhost:8000 router.php`).

---

## 🔐 Uprawnienia i bezpieczeństwo

* Katalogi `data/` oraz `uploads/` muszą być zapisywalne przez użytkownika serwera WWW (np. `www-data`).
* Pliki `.htaccess` w `data/` i `uploads/` blokują bezpośredni dostęp HTTP do bazy i plików wykonywalnych.
* Silnik blokuje (w `.htaccess`) bezpośredni dostęp do plików `.sqlite`, `.db`, `.log`, `.ini`, `.json` oraz do katalogów `data/` i `languages/`.

---

## 🎨 Theme Customizer

Panel w backendzie: **Wygląd → Customizer** (`/admin/customize.php`) służy **wyłącznie do zarządzania ustawieniami** (builder sekcji i pól zapisywany w bazie). Nie zawiera podglądu szablonu ani edycji wartości — te czynności wykonuje się na froncie.

Edycja wartości (z podglądem na żywo) dostępna jest bezpośrednio na froncie: link **„Edytuj ustawienia szablonu”** w pasku administratora otwiera wysuwaną z lewej strony sekcję z ustawieniami motywu na **żywej stronie**. Panel i podgląd są osobnymi dokumentami — witryna renderuje się w iframe obok sidebara — więc odświeżenie podglądu podczas edycji nigdy nie odtwarza panelu: jego przewinięcie, rozwinięte sekcje i fokus pozostają nienaruszone. Kontrolki powiązane ze zmienną CSS (`css_var`) aktualizują wygląd natychmiast, pozostałe odświeżają wyłącznie iframe podglądu z nałożonym szkicem dopiero po zakończeniu edycji (po wyjściu z pola tekstowego lub przełączeniu kontrolki), więc pisanie nie wywołuje przeładowania. Sekcje ustawień są domyślnie zwinięte. Zmiany zapisują się jako szkic, a przycisk **Opublikuj** utrwala je w bazie (publikacja i reset celowo przeładowują cały edytor, aby pola pokazały zapisane wartości). Klasa `Core\CustomizerPanel` obsługuje powłokę edytora i jest wpięta w `theme-header`/`theme-footer` dla podglądu, więc działa w każdym motywie.

### Typy pól

`text`, `textarea`, `code`, `number`, `range` (suwak), `checkbox`/`toggle`, `select`, `radio`, `color`, `image`, `url`, `email` oraz elementy układu `heading` i `hr`.

### Źródła definicji ustawień

Schemat jest scalany z trzech źródeł (późniejsze nadpisuje wcześniejsze przy tym samym `id`):

1. **Motyw** — blok `customize` w `themes/<motyw>/theme.json`.
2. **Wtyczki** — hook `modo_customize_register` (rejestracja przez `Customizer::registerSection()` / `registerControl()`), opcjonalnie filtr `modo_customize_schema`.
3. **Builder GUI** — sekcje/pola utworzone w zakładce „Zarządzaj ustawieniami” (tabela `customize_schema`).

#### Przykład w `theme.json`

```json
"customize": {
  "sections": [
    {
      "id": "branding",
      "title": "Branding",
      "priority": 10,
      "controls": [
        {
          "id": "modo_primary_color",
          "type": "color",
          "label": "Kolor akcentu",
          "default": "#0d6efd",
          "css_var": "modo-primary"
        },
        { "id": "modo_footer_text", "type": "text", "label": "Tekst w stopce", "default": "Modo CMS" }
      ]
    }
  ]
}
```

#### Przykład wtyczki

```php
use Core\Hooks;
use Core\Customizer;

Hooks::addAction('modo_customize_register', function () {
    Customizer::registerSection(['id' => 'plugin', 'title' => 'Wtyczka']);
    Customizer::registerControl([
        'id' => 'plugin_show_banner',
        'type' => 'checkbox',
        'label' => 'Pokaż banner',
        'section' => 'plugin',
        'default' => '1',
    ]);
});
```

### Odczyt wartości w motywie

```php
<?php the_theme_mod('modo_footer_text'); // wypisuje wartość z escapowaniem ?>
<?php $v = get_theme_mod('modo_footer_text', 'Domyślny tekst'); // zwraca wartość ?>
```

Pola z kluczem `css_var` są automatycznie wypisywane w `<head>` jako zmienne CSS `:root` (funkcja `customizer_css()`, wywoływana w `theme_head()`), co daje natychmiastowy podgląd zmian kolorów i rozmiarów bez przeładowania strony. Wartości publikowane są w tabeli `theme_mods`, a szkic podglądu trzymany jest w sesji zalogowanego administratora.

---

## ✍️ Edytor treści (TinyMCE)

Strony, wpisy i snippety używają dołączonego lokalnie edytora **TinyMCE 6.8.3**. Wszystko działa bez CDN i bez builda.

* Treść jest zapisywana jako HTML w polu `content`.
* Presety paska narzędzi i własny ciąg narzędzi ustawisz w **Ustawienia → zakładka „Treści” → Content Editor**.
* Wtyczki dodają swoje przyciski przez patche `tinymce.init`: **Gallery / Form / Carousel** wstawiają shortcode w miejscu kursora.
* Obrazy są wgrywane przez `admin/upload.php`, a przycisk biblioteki mediów otwiera istniejący modal.
* Motyw może dostarczyć `themes/<motyw>/assets/css/editor.css`, który stylizuje wyłącznie kanwę edytora; zobacz [docs/pl/styl-motywu-w-edytorze.md](docs/pl/styl-motywu-w-edytorze.md).
* Stara treść zapisana przez usunięty edytor blokowy Editor.js jest automatycznie konwertowana do HTML przy pierwszym wejściu do panelu po aktualizacji.

---

## 🧮 Siatki / frameworki CSS (bez CDN)

Modo CMS potrafi wczytać popularny system siatek **lokalnie (bez CDN)** i użyć go zarówno na frontendzie, jak i w edytorze treści — dzięki temu siatka ułożona w TinyMCE wygląda dokładnie tak samo na opublikowanej stronie.

### Wybór frameworka

W panelu **Ustawienia → zakładka „Treści” → CSS Grid / Framework** wybierasz:

* **Grid framework** — `None`, `Bootstrap 5`, `Bulma`, `Pico CSS`, `UIkit`, `Foundation`, `Tailwind CSS`, `Modo Grid` (własna, wbudowana siatka) lub `Custom`.
* **Load the grid CSS on the frontend** — czy dołączyć arkusz siatki na stronie.
* **Load the grid CSS in the content editor** — czy dołączyć ten sam arkusz do kanwy edytora.
* **Custom grid CSS (optional)** — dodatkowy CSS doklejany po wybranym frameworku (przydatne przy `Custom`).

Wszystkie arkusze są dołączone do repozytorium w katalogu `assets/grids/<framework>/grid.css` — **żadne zasoby nie są pobierane z CDN**.

### Frontend

Gdy framework jest wybrany i włączone jest wstrzykiwanie na frontend, `Core\CssFramework` (wpięty w hook `theme_head`) wypisuje `<link rel="stylesheet">` w `<head>`. Działa automatycznie w każdym motywie, który wywołuje `theme_head()`. Motyw może też odczytać aktywny framework przez `active_grid()` / `grid_css_urls()`.

### Edytor treści

Ten sam arkusz jest przekazywany do TinyMCE jako `content_css`, a dodatkowo przycisk **„Wstaw siatkę / kolumny”** (token `modo_grid`) na pasku narzędzi otwiera kreator, który generuje **poprawny dla wybranego frameworka** markup:

| Framework  | Wiersz             | Kolumna                          |
|------------|--------------------|----------------------------------|
| Bootstrap  | `.row`             | `.col-md-6`                      |
| Bulma      | `.columns`         | `.column.is-6`                   |
| Pico       | `.grid`            | `<div>` (auto)                   |
| UIkit      | `.uk-grid`         | `.uk-child-width-1-2@s`          |
| Foundation | `.grid-x`          | `.cell.medium-6`                 |
| Tailwind   | `.grid.grid-cols-2`| `<div>`                          |
| Modo Grid  | `.modo-grid`       | `.modo-col-md-6`                 |
| Custom     | `.grid-row`        | `.grid-col`                      |

Kreator pozwala wybrać liczbę kolumn, responsywny punkt przerwania, opcjonalny kontener oraz treść kolumn (jedna linia = jedna kolumna). Skrypty obsługujące przycisk: `admin/assets/js/grid-editor.js` + `window.MODO_GRID` (konfiguracja z serwera). Generowanie HTML po stronie serwera, używane przy konwersji starych bloków siatki, robi `CssFramework::gridMarkup()`.

W edytorze siatka jest widoczna dzięki przerywanym prowadnicom: wiersz ma niebieską ramkę, a kolumny pomarańczową (widoczne tylko na kanwie edytora, nigdy na froncie). Treść każdej kolumny jest automatycznie owijana w `<p>`, także w istniejących siatkach przy otwarciu edytora — dzięki temu zmiana formatu bloku (np. `h1 → p`) nie zamienia `<div>` kolumny w nagłówek i nie niszczy struktury siatki. Kanwa TinyMCE ma też 10 px wewnętrznego odstępu.

### Zmiana frameworka

Zmiana ustawienia jest natychmiastowa — modyfikuje wyłącznie ładowany arkusz. Aby uniknąć podwójnego ładowania, gdy motyw sam dostarcza dany framework (np. Bootstrap z CDN), pozostaw `None`.

---

## 🧭 Frontend Admin Bar

Zalogowani użytkownicy widzą na stronie (frontend) pasek administratora analogiczny do WordPressa. Renderuje go klasa `Core\AdminBar` (wpięta w `theme-header`/`theme-footer`), więc działa automatycznie w każdym motywie, który wywołuje `theme_head()` i `theme_footer()`.

Skróty: **Dashboard**, **+ Nowy** *(manage_pages)*, **Edytuj** (bieżącą stronę/wpis), **Edytuj ustawienia szablonu** *(manage_settings)* — otwiera frontendowy sidebar Customizera na bieżącej stronie, profil użytkownika oraz **Wyloguj**. Pasek domyślnie wypycha treść strony (`margin-top`) i można go zwinąć (stan zapamiętywany w `localStorage`). Nie jest wyświetlany w panelu admina ani dla niezalogowanych/gości.

---

## 🧩 Pluginy i wtyczki GetSimple

Modo CMS obsługuje **dwa sposoby** rozbudowy systemu:

1. **Natywne pluginy Modo** — oparte na klasie `Core\Hooks` (`Hooks::addAction()` / `Hooks::addFilter()`). Ładowane automatycznie z `plugins/`. Zobacz [docs/pl/pluginy.md](docs/pl/pluginy.md).
2. **Wtyczki w stylu GetSimple** — oparte na warstwie zgodności (`register_plugin()`, `add_action()`, `createSideMenu()`, `i18n_merge()`). Wygodne przy przenoszeniu istniejących wtyczek GetSimple. Zobacz [docs/pl/wtyczki.md](docs/pl/wtyczki.md).

Oba typy aktywuje się w panelu: **Wtyczki** (`/admin/plugins.php`), który przełącza flagę `is_active` w tabeli `plugins`. W tym samym panelu działa **Katalog wtyczek** — pobieranie, instalacja, aktualizacja i usuwanie wtyczek z organizacji [ModoCMS-Plugins](https://github.com/ModoCMS-Plugins) na GitHubie.

Minimalny przykład natywnego pluginu (`plugins/hello-world.php`):

```php
<?php
/**
 * Plugin Name: Hello World Filter
 * Description: Demonstruje hooki i filtrowanie treści w Modo CMS.
 */
use Core\Hooks;

Hooks::addFilter('the_content', function (string $content) {
    return $content . '<p>Powered by Modo CMS</p>';
});
```

Dołączone wtyczki: **Modo Form**, **Modo Gallery**, **Modo Carousel** oraz **Cookie Consent**.

---

## 📧 Wysyłka e-mail (Mail / SMTP)

Globalną metodę wysyłki wiadomości konfiguruje się w **Ustawienia systemu → E-mail**. Do wyboru są dwa transporty:

- **PHP `mail()`** – korzysta z funkcji `mail()` (wymaga działającego MTA np. Postfix/sendmail po stronie serwera).
- **SMTP (PHPMailer)** – wysyłka przez serwer SMTP z użyciem dołączonej biblioteki [PHPMailer](https://github.com/PHPMailer/PHPMailer) (`core/vendor/PHPMailer`). Zalecane dla niezawodnej dostarczalności. Obsługuje TLS/SSL, uwierzytelnianie i konfigurowalny port.

Dostępne opcje: adres i nazwa nadawcy, host/port SMTP, szyfrowanie (brak / TLS / SSL), uwierzytelnianie (użytkownik + hasło) oraz limit czasu połączenia.

Wszystkie wiadomości wychodzące przechodzą przez klasę `Core\Mailer` (`core/Mailer.php`), więc **wtyczki (np. Modo Form) automatycznie korzystają z tych ustawień**. Modo Form wywołuje `\Core\Mailer::send()` przy powiadomieniach o zgłoszeniach; własny „E-mail nadawcy” ustawiony we wtyczce nadpisuje globalnego nadawcę, a gdy jest pusty — użyty zostaje adres globalny.

Użycie w kodzie:

```php
\Core\Mailer::send(
    ['odbiorca@example.com' => 'Odbiorca'],
    'Temat',
    'Treść wiadomości',
    ['from_email' => 'sklep@example.com', 'html' => false]
);
```

---

## 🙏 Podziękowania

Wydanie 4.0 powstało na podstawie niezależnego audytu ModoCMS 3.9.0
przygotowanego przez [@hawrylewicz](https://github.com/hawrylewicz).
Dziękujemy za szczegółowe ustalenia, powtarzalne raporty i konkretne
propozycje poprawek — miały bezpośredni wpływ na zmiany w bezpieczeństwie,
spójności danych i wydajności w tym wydaniu.

---

## 🤝 Współpraca

Zasady zgłaszania zmian i błędów opisuje [CONTRIBUTING.md](CONTRIBUTING.md) (polski i angielski).

---

## 📝 Licencja

Projekt jest dystrybuowany na licencji **MIT**. Zobacz plik [LICENSE](LICENSE).

Copyright (c) 2026 Modo CMS.
