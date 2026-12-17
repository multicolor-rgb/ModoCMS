# Obsługa Modo CMS

[English](../en/usage.md) | **Polski**

Przewodnik administratora: logowanie, publikowanie treści, media, motywy,
użytkownicy, backupy i aktualizacje.

---

## 1. Logowanie

Otwórz `/admin/` (lub `/podkatalog/admin/`). Użyj nazwy użytkownika lub adresu
e-mail i hasła ustawionego podczas instalacji.

- **Nie pamiętasz hasła?** — podaj e-mail na stronie logowania. Otrzymasz link
  ważny godzinę. Reset hasła wylogowuje inne sesje i unieważnia token API.
- **2FA** — jeśli włączone, po haśle wpisz 6-cyfrowy kod z aplikacji
  uwierzytelniającej.
- **Blokada** — pięć nieudanych prób z jednego IP w 15 minut blokuje logowanie.
  Odczekaj lub użyj innej sieci.

W profilu (**awatar w prawym górnym rogu → Mój profil**) zmienisz e-mail, język
panelu, motyw panelu (`Automatyczny`, `Jasny`, `Ciemny`), hasło, 2FA i token API.
Znajdziesz tam też ustawienia wyglądu panelu i kokpitu.

### Dostosowanie panelu

Każde konto może ustawić panel pod siebie:

- **Motyw panelu** — `Automatyczny`, `Jasny` lub `Ciemny`.
- **Schemat kolorów** — `Domyślny`, `WordPress`, `Grav CMS` albo `Bludit`.
- **Układ menu** — pionowy pasek boczny albo poziome menu u góry z rozwijanymi listami.
- **Presety menu** — `Grupy domyślne`, `Płaski pasek`, `Kompaktowy` i `Minimalny`. Możesz też zmienić kolejność pozycji, ukryć wybrane pozycje albo przypisać je do grupy.
- **Ukryte sekcje** — administrator może ukryć wybrane sekcje dla konkretnego konta w **Użytkownicy**. Ukryte pozycje nie pojawiają się w menu.

<figure class="doc-shot">
  <img src="/assets/img/screenshots/admin-profile-pl.webp" alt="Mój profil z ustawieniami wyglądu panelu i menu nawigacji" loading="lazy">
  <figcaption>Mój profil: schemat kolorów, układ menu, presety i przypisanie pozycji do grup.</figcaption>
</figure>

Układ menu i schemat kolorów działają niezależnie. Poniżej ten sam kokpit w pionowym
pasku bocznym i w poziomym menu u góry, w czterech schematach kolorów.

<div class="doc-shots">
  <figure class="doc-shot">
    <img src="/assets/img/screenshots/panel-vertical-default-pl.webp" alt="Panel w pionie, schemat Domyślny" loading="lazy">
    <figcaption>Pionowy panel, schemat Domyślny.</figcaption>
  </figure>
  <figure class="doc-shot">
    <img src="/assets/img/screenshots/panel-vertical-wordpress-pl.webp" alt="Panel w pionie, schemat WordPress" loading="lazy">
    <figcaption>Pionowy panel, schemat WordPress.</figcaption>
  </figure>
  <figure class="doc-shot">
    <img src="/assets/img/screenshots/panel-vertical-grav-pl.webp" alt="Panel w pionie, schemat Grav CMS" loading="lazy">
    <figcaption>Pionowy panel, schemat Grav CMS.</figcaption>
  </figure>
  <figure class="doc-shot">
    <img src="/assets/img/screenshots/panel-vertical-bludit-pl.webp" alt="Panel w pionie, schemat Bludit" loading="lazy">
    <figcaption>Pionowy panel, schemat Bludit.</figcaption>
  </figure>
  <figure class="doc-shot">
    <img src="/assets/img/screenshots/panel-horizontal-default-pl.webp" alt="Panel w poziomie, schemat Domyślny" loading="lazy">
    <figcaption>Poziomy panel, schemat Domyślny.</figcaption>
  </figure>
  <figure class="doc-shot">
    <img src="/assets/img/screenshots/panel-horizontal-wordpress-pl.webp" alt="Panel w poziomie, schemat WordPress" loading="lazy">
    <figcaption>Poziomy panel, schemat WordPress.</figcaption>
  </figure>
  <figure class="doc-shot">
    <img src="/assets/img/screenshots/panel-horizontal-grav-pl.webp" alt="Panel w poziomie, schemat Grav CMS" loading="lazy">
    <figcaption>Poziomy panel, schemat Grav CMS.</figcaption>
  </figure>
  <figure class="doc-shot">
    <img src="/assets/img/screenshots/panel-horizontal-bludit-pl.webp" alt="Panel w poziomie, schemat Bludit" loading="lazy">
    <figcaption>Poziomy panel, schemat Bludit.</figcaption>
  </figure>
</div>

---

## 2. Dashboard

Dashboard pokazuje:

- ocenę **Site Health** z listą problemów do naprawy,
- liczbę stron, wpisów i użytkowników,
- ruch dzisiaj i w wybranym okresie,
- najczęściej odwiedzane strony,
- ostatnio zmienione dokumenty,
- formularz szybkiego szkicu,
- wersję PHP, bazę i aktywny motyw.

Szybki szkic tworzy nieopublikowany wpis blogowy. Edytujesz go później w
**Treść**.

Kokpit dopasowuje się do szerokości ekranu. Na telefonach metryki tworzą
siatkę 2×2, a tabele zachowują tytuł, status i akcję, przewijając się w poziomie
tylko wtedy, gdy to konieczne. Wykresy 14- i 30-dniowe ukrywają etykiety
wartości, aby nie nachodziły na siebie; dokładne liczby pozostają w podpowiedziach
po najechaniu na słupek lub punkt.

Kokpit możesz dostosować dla swojego konta. Przycisk **Dostosuj kokpit**
(na stronie kokpitu) albo **Mój profil → Układ kokpitu** pozwala wybrać liczbę
kolumn, ukryć widżety, zmienić ich kolejność i ustawić pełną szerokość.
Ustawienia zapisują się od razu.

<figure class="doc-shot">
  <img src="/assets/img/screenshots/dashboard-pl.webp" alt="Kokpit Modo CMS z oceną kondycji strony, statystykami i wykresem ruchu" loading="lazy">
  <figcaption>Kokpit: kondycja strony, statystyki, ruch i ostatnio zmienione dokumenty.</figcaption>
</figure>

<figure class="doc-shot">
  <img src="/assets/img/screenshots/dashboard-layout-pl.webp" alt="Układ kokpitu: liczba kolumn, widżety i kolejność" loading="lazy">
  <figcaption>Układ kokpitu: liczba kolumn, ukrywanie widżetów, kolejność i pełna szerokość.</figcaption>
</figure>

---

## 3. Treść

**Treść → Cała treść** listuje strony i wpisy. Filtry pozwalają zawęzić listę po
typie, języku i typie strony. Pasek masowych operacji usuwa wpisy albo zmienia
status, autora i język.

### Strony i wpisy

| Pole | Znaczenie |
|---|---|
| Tytuł | Widoczny nagłówek i domyślne źródło sluga. |
| Slug | Segment URL. Zmiana tworzy automatyczny redirect 301. |
| Treść | Treść z wybranego edytora (TinyMCE, TipTap, Quill lub HTML), media, gridy i snippety. |
| Status | Opublikowany lub szkic. |
| Data publikacji | Opcjonalna przyszła data — wpis jest ukryty do tego czasu. |
| Typ strony | Preset z domyślnymi polami niestandardowymi. |
| Strona nadrzędna | Buduje hierarchiczne adresy, np. `/o-nas/zespol`. |
| Obrazek wyróżniający | Używany przez motywy i karty społecznościowe. |
| Meta / opis | Opis SEO/OG oraz tagi i kategorie. |
| Pola niestandardowe | Dodatkowe wartości czytane przez `get_meta()` w motywie. |

### Drzewo stron

Strony, które mają rodzica, są wyświetlane w **Treść → Cała treść** jako drzewo
z rozwijaniem i zwijaniem. Użyj strzałki obok tytułu, aby pokazać lub ukryć
podstrony; nad tabelą dostępne są przyciski **Rozwiń wszystkie** i **Zwiń
wszystkie**, a stan rozwinięcia jest zapamiętywany w przeglądarce. Filtry zawsze
zachowują pasujące wiersze: jeśli rodzic został odfiltrowany, jego dziecko jest
pokazywane na poziomie głównym. Widok kosza pozostaje płaską listą.

### Ręczne porządkowanie treści

W **Ustawienia → Treść** włącz **Ręczne porządkowanie wpisów i stron**. Po
włączeniu w widoku **Treść → Wpisy** możesz przeciągać wpisy, a w **Treść →
Strony** — strony w obrębie tego samego rodzica. Obok uchwytu dostępne są też
strzałki ↑/↓, wygodniejsze na urządzeniach dotykowych. Nowe dokumenty trafiają
na koniec swojej grupy.

Kolejność jest używana przez pętlę wpisów, archiwa tagów i kategorii,
`get_recent_posts()`, `get_pages()` oraz fallbackowe menu stron. Wyłączenie
opcji przywraca sortowanie według daty (wpisy) lub ID (strony) i nie usuwa
zapisanej kolejności.

### Kolejność pól i slugi

W **Treść → Typy stron** pola domyślne można przesuwać uchwytem `⋮⋮` lub
strzałkami. W edytorze dokumentu zakładka **Ustawienia** pól niestandardowych
oferuje ten sam mechanizm; kolejność jest zapisywana w `page_meta.sort_order`
i używana także przez `get_all_meta()` w motywie.

Slug tworzony z tytułu zastępuje polskie znaki i typowe znaki łacińskie
odpowiednikami ASCII, np. `Zażółć gęślą jaźń` → `zazolc-gesla-jazn`. Istniejące
slugi nie są automatycznie zmieniane, żeby nie psuć zapisanych adresów.

### Kategorie

Kategorie wpisów obsługują wiele poziomów zagnieżdżenia. W **Treść → Kategorie**
wybierz **Kategorię nadrzędną**, aby zagnieździć kategorię; pozostaw pole puste
dla kategorii głównej. Lista jest wyświetlana z wcięciami, a edytor wpisu pokazuje
tę samą hierarchię na liście checkboxów.

Usunięcie kategorii przenosi jej podkategorie do kategorii nadrzędnej. Wpisy
przypisane do usuwanej kategorii zostają odłączone, ale drzewo kategorii nie
zostaje zniszczone. Archiwa kategorii listują wpisy przypisane bezpośrednio do
danej kategorii; sama hierarchia jest dostępna w motywie przez `get_categories()`,
`get_category_tree()` i `get_category_children()`.

### Rewizje i autosave

Edytor prowadzi historię wersji. Otwórz **Historia rewizji**, aby porównać,
przywrócić lub usunąć wersję. Autosave zapisuje szkic co skonfigurowany czas.

### Planowanie publikacji

Ustaw **Datę publikacji** na przyszłość i pozostaw status **Opublikowany**.
Wpis nie pojawi się na stronie, w sitemapie, archiwum ani wyszukiwaniu do tego
dnia. Cache strony jest odświeżany przy zapisie.

### Kosz i podgląd

Usunięcie wpisu przenosi go do **Kosza**; możesz go przywrócić lub usunąć trwale
z widoku Kosza. Przycisk **Podgląd** w edytorze tworzy podpisany link dla
klienta — działa bez konta i pokazuje zapisaną wersję.

### RSS

Strona udostępnia `/feed.xml` (oraz `/pl/feed.xml` w trybie wielojęzycznym).
Odpowiedni `<link rel="alternate">` dodaje automatycznie `theme_head()`.

---

## 4. Edytor

### Wybór edytora

Edytor wybierasz w **Ustawienia → Treści → Silnik edytora**. Wybór dotyczy
całego panelu. Wszystkie edytory działają lokalnie, bez CDN, i zapisują treść
jako HTML — zmiana edytora nie konwertuje istniejącej treści.

| Edytor | Do czego służy |
|---|---|
| TinyMCE | Klasyczny WYSIWYG z presetami paska, builderem gridów, snippetami, podglądem kodu i pełnym ekranem. Domyślny edytor. |
| TipTap | Lekki WYSIWYG z presetami `Podstawowy` i `Rozszerzony`: nagłówki, listy, cytaty, tabele, linki, obrazy, kod i pełny ekran. |
| Quill | WYSIWYG z presetami `Podstawowy`, `Standardowy`, `Zaawansowany` i `Własny` (własny pasek narzędzi z listy tokenów). |
| Kod HTML (CodeMirror) | Surowy HTML z numeracją linii i kolorowaniem składni; bez paska narzędzi. |

Presety paska wybierasz w tym samym miejscu. Pola niestandardowe typu TinyMCE
zawsze używają TinyMCE.

<figure class="doc-shot">
  <img src="/assets/img/screenshots/editor-settings-pl.webp" alt="Ustawienia systemowe, zakładka Treści: wybór silnika edytora i presetu paska" loading="lazy">
  <figcaption>Ustawienia → Treści: silnik edytora i preset paska narzędzi.</figcaption>
</figure>

TinyMCE ma dodatkowo builder gridów (Bootstrap, Bulma, Pico, UIkit, Foundation,
Tailwind, Modo Grid lub własny CSS) oraz snippety przez shortcode
`[snippet:nazwa]`.

<figure class="doc-shot">
  <img src="/assets/img/screenshots/editor-tiptap-pl.webp" alt="Edycja strony w TipTap z paskiem narzędzi i panelem ustawień z boku" loading="lazy">
  <figcaption>TipTap: pasek narzędzi, wgrywanie obrazów, pełny ekran i panel ustawień z boku.</figcaption>
</figure>

<figure class="doc-shot">
  <img src="/assets/img/screenshots/editor-quill-pl.webp" alt="Edycja strony w Quill z paskiem narzędzi" loading="lazy">
  <figcaption>Quill: presety paska, wstawianie obrazów i pełny ekran.</figcaption>
</figure>

<figure class="doc-shot">
  <img src="/assets/img/screenshots/editor-html-pl.webp" alt="Edycja strony w edytorze kodu HTML opartym na CodeMirror" loading="lazy">
  <figcaption>Kod HTML (CodeMirror): surowy HTML z numeracją linii.</figcaption>
</figure>

### Obrazy

W TipTap i Quill wstawisz obraz na trzy sposoby:

- przyciskiem **⇪** (wgranie pliku z dysku),
- przeciągając plik na edytor,
- wklejając obraz ze schowka.

Pliki trafiają przez `upload.php` — ten sam mechanizm co w TinyMCE. Wgrane
zdjęcia otrzymują miniatury, a przy włączonej opcji także kopię WebP. Przycisk
**Media** / **Obraz** otwiera bibliotekę mediów.

### Pełny ekran

TipTap i Quill mają przycisk **⛶**. Pełny ekran można też zamknąć klawiszem
`Esc`.

### Układ edycji dokumentu

Przycisk **Panel pod edytorem** / **Panel z boku** (na górze strony edycji)
przenosi panel ustawień dokumentu pod edytor albo z powrotem na bok. Wybór jest
zapamiętywany dla konta i działa przy następnym otwarciu edytora.

---

## 5. Biblioteka mediów

**Media** obsługuje foldery, przeciąganie plików, wyszukiwanie/filtrowanie,
ALT i podpisy, masową edycję oraz obróbkę zdjęć.

- Edytor pojedynczego zdjęcia korzysta z Cropper.js: crop, obrót ±90°, odbicie
  poziome/pionowe, zoom i proporcje.
- Transformacje wykonuje serwer (auto-orient EXIF, obrót, odbicie, crop,
  skalowanie), więc edycja nie wysyła pełnego zdjęcia z przeglądarki.
- Masowa obróbka działa po ścieżkach plików, z ograniczoną równoległością i
  paskiem postępu; nie blokuje przeglądarki przy dużych plikach.
- ALT jest ważny dla dostępności i SEO.
- **Wymuś regenerację miniatur** w Ustawienia → Wydajność odtwarza podglądy,
  rozmiary galerii i kopie WebP.
- Pliki trafiają do `uploads/`, metadane do bazy.
- Nie usuwaj plików bezpośrednio z dysku — rób to z biblioteki.

---

## 6. Menu

**Nawigacja** zarządza jednym lub kilkoma menu. Każde menu ma nazwę, slug i
drzewo linków. Link może prowadzić do strony, wpisu, archiwum kategorii/taga,
własnej ścieżki lub zewnętrznego URL. Menu nagłówka ustawisz w **Ustawienia →
Ogólne → Menu nagłówka**.

Motywy renderują menu przez `get_theme_menu()` lub `menu('slug')`.

---

## 7. Wygląd

### Motywy

**Wygląd → Motywy** listuje katalogi w `themes/`. Wybór motywu od razu zmienia
stronę publiczną. Customizer zawsze edytuje aktywny motyw.

### Theme Customizer

Otwórz **Wygląd → Customizer** albo panel **Edytuj ustawienia szablonu** na
stronie. Możesz:

- edytować pola motywu/pluginów oraz pola utworzone w builderze,
- używać rich text (`tinymce`), linków wewnętrznych (`pagelink`), menu i dat,
- podejrzeć zmiany na żywo, opublikować lub zresetować,
- tworzyć sekcje/pola w **Zarządzaj ustawieniami** (zapis w bazie).

Pełna dokumentacja: [Ustawienia theme customizera](customizer.md).

### Edytor motywu

**Wygląd → Edytor motywu** edytuje pliki PHP/CSS/JS/JSON/HTML aktywnego motywu.
Edytuj tylko to, co rozumiesz — błąd PHP może położyć stronę. Przed większymi
zmianami zrób backup.

---

## 8. Ustawienia

| Zakładka | Co ustawia |
|---|---|
| Ogólne | Tytuł, opis, domena, strona główna, motyw, języki, branding, menu nagłówka, domyślne ustawienia customizera. |
| Treść | Silnik edytora i presety paska, grid, rewizje, autosave, ręczne porządkowanie. |
| SEO i social | Format tytułu, hreflang, domyślne Open Graph, skrypty head/footer. |
| Bezpieczeństwo | Limity brute-force na konto i na IP, nagłówki/CSP, 2FA, timeout sesji, ważność tokenu API, zaufane hosty/proxy, link do dziennika logowań i wyjątków IP. |
| Wydajność | Cache pełnostronicowy i TTL, retencja statystyk/audytu, media/WebP/miniatury. |
| E-mail | `mail()` lub SMTP, dane nadawcy, wiadomość testowa. |
| Statystyki | Tryb liczenia, typ/kolor/okres wykresu, reset. |
| Narzędzia | Czyszczenie cache, redirecty, dziennik aktywności, migracja domeny. |
| System | Wymagania, uprawnienia, reguły `.htaccess`/nginx, aktualizacje, plik konfiguracyjny. |

Ustawienia zapisują się per sekcja; wybrana zakładka jest pamiętana w adresie
URL i w przeglądarce.

---

## 9. Użytkownicy i role

| Rola | Może |
|---|---|
| Administrator | Wszystko: ustawienia, pluginy, użytkownicy, treść, media, motywy. |
| Redaktor | Zarządza całą treścią, publikuje/usuwa, media, taksonomie, rewizje. |
| Autor | Tworzy i edytuje własną treść, używa mediów, widzi własne rewizje; nie publikuje. |

**Użytkownicy → Utwórz użytkownika** dodaje konto. Nie można usunąć własnego
konta. Używaj silnych haseł (min. 8 znaków) i włącz 2FA dla administratorów.

---

## 10. Backupy i aktualizacje

- **Backupy** tworzą snapshot bazy lub pełny pakiet (baza + uploads) w
  `data/backups/`. Pobieraj je regularnie i przechowuj poza serwerem.
- **System → Aktualizacje** sprawdza wydania GitHub, weryfikuje sumę kontrolną,
  robi backup podmienianych plików i wycofuje zmiany przy błędzie. Treść,
  uploads, `modoconfig.php` i własne motywy/pluginy nie są podmieniane.
- Po instalacji usuń lub zablokuj `install.php`.

---

## 11. Dostęp do API

Token wygenerujesz w **Mój profil → Dostęp do REST API**. Surowy token jest
pokazywany raz; w bazie jest tylko hash SHA-256. Użycie:

```http
Authorization: Bearer cms_...
```

Endpointy, uprawnienia, przykłady i kody błędów: [API treści](api.md).

---

## 12. Konserwacja i rozwiązywanie problemów

- **Tryb konserwacji** konfiguruje się w `modoconfig.php`; dozwolone IP i
  zalogowani administratorzy nadal widzą stronę.
- **Biała strona** — włącz `debug` lub `debug_log` w `modoconfig.php` i sprawdź
  `data/logs/app.log`.
- **Zmiany niewidoczne** — wyczyść cache w **Ustawienia → Narzędzia**.
- **Upload nie działa** — sprawdź uprawnienia `uploads/` i limity PHP.
- **Zepsute linki po przeniesieniu** — użyj **Ustawienia → Narzędzia →
  Migracja domeny**.
- **Utracone 2FA** — administrator może wyłączyć je w bazie
  (`totp_enabled = 0`, `totp_secret = NULL`) albo przywrócić backup.
- **Blokada logowania** — otwórz **Ustawienia → Bezpieczeństwo → Otwórz
  dziennik bezpieczeństwa** (albo pozycję **Bezpieczeństwo** w menu). Strona
  pokazuje aktywne blokady z adresem IP, kontem, liczbą prób i User-Agentem.
  Użyj **Odblokuj konto**, aby wyczyścić parę konto/IP, **Odblokuj IP**, aby
  wyczyścić cały adres, albo **Zaufaj IP**, aby dodać wyjątek. Możesz też
  odczekać okno brute-force. Nieudane próby są przechowywane przez skonfigurowany
  okres retencji; odblokowanie oznacza je jako rozwiązane bez usuwania historii.
- **Błąd motywu** — przełącz motyw w bazie (`active_theme`) lub przywróć
  katalog motywu z backupu.

Problemy serwerowe: [Instalacja](instalacja.md).

Zobacz [Automatyzacja i konserwacja](automatyzacja.md) — Site Health, kosz,
podglądy, RSS i cron.
