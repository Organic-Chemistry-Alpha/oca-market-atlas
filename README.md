<p align="center">
  <a href="https://organicchemistryalpha.com/"><img src="media/organic-chemistry-alpha-banner.svg" width="1600" alt="Organic Chemistry Alpha — przejdź do witryny"></a>
</p>

<p align="center">
  <a href="https://github.com/user-attachments/assets/45520884-6dec-4de6-835a-070d9e9fe9cc"><img src="media/ocamol-mainnet.webp" width="960" alt="Organic Chemistry Alpha Coin — film o emisji OCAMOL na Solana Mainnet"></a>
</p>

<details>
<summary>Odtwórz film o emisji OCAMOL na Solana Mainnet (8 s)</summary>

https://github.com/user-attachments/assets/45520884-6dec-4de6-835a-070d9e9fe9cc

[Pobierz film o OCAMOL](https://github.com/Organic-Chemistry-Alpha/ocamol-solana-guide/raw/refs/heads/main/alphacoin-banner.mp4)

</details>

<p align="center">
  <a href="https://github.com/Organic-Chemistry-Alpha/ocamol-solana-guide"><img src="media/alphacoin-avatar.webp" width="384" alt="Złota moneta OCAMOL z atomem"></a>
</p>

<p align="center">
  <a href="https://github.com/user-attachments/assets/93b951bf-2a3a-4285-83f1-c748f69da0e4"><img src="media/oca-universal-store-engine-en.webp" width="1152" alt="Universal Store Engine — English presentation, 18 industry profiles"></a>
</p>

<p align="center">
  <a href="https://github.com/user-attachments/assets/7bf79034-387e-486b-a8ec-1d1ca386b05a"><img src="media/oca-universal-store-engine-pl.webp" width="1152" alt="Uniwersalny silnik sklepu — polska prezentacja, 18 profili branżowych"></a>
</p>

### OCA Market Atlas · Polski

<p align="center">
  <a href="https://github.com/Organic-Chemistry-Alpha/oca-market-atlas/releases/download/v1.0.0/OCA-Market-Atlas-demo-PL.mp4"><img src="media/atlas-pl.webp" width="1152" alt="Pełna prezentacja Market Atlas po polsku, odtwarzana w pętli. Kliknij, aby pobrać MP4."></a>
</p>

[Film MP4 po polsku · 2 min 10 s](https://github.com/Organic-Chemistry-Alpha/oca-market-atlas/releases/download/v1.0.0/OCA-Market-Atlas-demo-PL.mp4)

### OCA Market Atlas · English

<p align="center">
  <a href="https://github.com/Organic-Chemistry-Alpha/oca-market-atlas/blob/main/media/OCA-Market-Atlas-demo-EN.mp4"><img src="media/atlas-en.webp" width="1152" alt="Full English presentation of Market Atlas on repeat. Click to open the MP4."></a>
</p>

[English MP4 · 2 min 10 s](https://github.com/Organic-Chemistry-Alpha/oca-market-atlas/blob/main/media/OCA-Market-Atlas-demo-EN.mp4)

# OCA Market Atlas

[Licencja GPL-2.0-or-later](LICENSE) · [Autorstwo i licencje zewnętrzne](NOTICES.md) · [Sumy kontrolne](SHA256SUMS) · [Spis plików źródłowych](SOURCE.md)

Panel operacyjny WooCommerce dla właściciela sklepu. Wybierz kraj na mapie, zobacz produkty i sprzedaż, sprawdź dostawę i metody płatności, obsłuż zwrot lub sprawdź numer VAT UE. Atlas współpracuje z OCA Universal Store Engine i może działać również w samodzielnym sklepie WooCommerce.


**[Pobierz wtyczkę WordPress 1.0.0](https://github.com/Organic-Chemistry-Alpha/oca-market-atlas/releases/download/v1.0.0/oca-market-atlas-1.0.0.zip)** · [Pliki wydania](https://github.com/Organic-Chemistry-Alpha/oca-market-atlas/releases/tag/v1.0.0) · **[Pełna wycena agencyjna](WYCENA.md)**

Szacowany koszt odtworzenia wtyczki przez polską firmę wynosi **85 000 zł netto** w wariancie bazowym (340 h × 250 zł/h). Z dwujęzyczną prezentacją i publikacją na dwóch istniejących witrynach budżet bazowy wynosi **90 000 zł netto**. Instalator jest bezpłatny.

## Instalacja i pierwszy przebieg

1. Włącz WooCommerce. Pobierz **oca-market-atlas-1.0.0.zip** z wydania.
2. W panelu WordPress wybierz **Wtyczki → Dodaj wtyczkę → Wyślij wtyczkę na serwer**, wybierz ZIP, zainstaluj i włącz.
3. Otwórz **WooCommerce → Market Atlas**. Wybierz tryb automatyczny lub ręczny. W zakładce rynków wybierz kraj i produkt. Dane sprzedażowe pochodzą z zamówień. Pomiar ruchu zaczyna się po uruchomieniu i zgodzie.
4. Włącz potrzebne integracje w ich zakładkach. Dla automatycznych zadań, w tym kalendarzy, VIES i szkiców, zapewnij działanie WP-Cron. Przy pierwszej konfiguracji dostawy sprawdź adres nadania, czas przygotowania, czas przewozu i godzinę graniczną na kopii testowej sklepu.

## Co zawiera wtyczka

| Moduł | Tryb pracy i konfiguracja |
|---|---|
| Rynki i analityka sprzedaży | Interaktywna mapa oraz lista ponad 60 krajów z WooCommerce. Wybór kraju, produktu, regionu i kodu pocztowego pokazuje dopuszczone kierunki, strefę, metody dostawy i bazową walutę. W trybie ręcznym można przypiąć rynki. Ostateczne metody płatności i dostawy wynikają z rzeczywistego koszyka. |
| Statystyki rozszerzone | Bieżący i poprzedni okres, odsłony, odwiedzający, sesje i etapy zakupów, źródła, region lub miasto przy dostępnych danych, urządzenia, przeglądarki i godziny. Raport sprzedaży pokazuje opłacone zamówienia, kwoty i zwroty osobno dla każdej waluty. Dziennik pobrań WooCommerce i kliknięcia linków prowadzących do GitHuba mają odrębne liczniki. |
| VAT e-commerce i VIES | Rejestr zamówień i zwrotów z podatkiem wyliczonym przez WooCommerce, według miesiąca i waluty. Włącz pole VAT UE dla kasy klasycznej i blokowej. VIES można wywołać automatycznie po zamówieniu albo ręcznie dla wybranej transakcji. Stawki, zwolnienia, rozliczenia OSS i deklaracje ustala sprzedawca w swoim procesie podatkowym. |
| Płatność odroczona B2B | Aktywuj dedykowaną bramkę, ustaw termin i maksymalną kwotę jednego zamówienia oraz zatwierdź konta firmowe. Zamówienie kwalifikującego się klienta otrzymuje osobny status i termin płatności, aż operator rozliczy należność. |
| Paczka u Ciebie | Dni robocze, godzina graniczna, kalendarze świąt nadania i dostawy, także święta regionalne przy odpowiednim adresie. Można wskazać datę ręcznie oraz dodać wyłączenia. Bez potwierdzonego kalendarza pojawia się komunikat o terminie do potwierdzenia. |
| Zwroty online | Klient wybiera pozycje i ilości w Moim koncie. Gość otrzymuje czasowy link na adres zamówienia. Panel prowadzi rejestr zgłoszeń i statusów. Obsługa zgłoszenia i faktyczna refundacja w WooCommerce stanowią dwa osobne kroki. |
| Płatności, blog i cross-selling | Przyciski kierują do kasy WooCommerce i podłączonych bramek. Polecenia korzystają z produktów powiązanych lub ustawień ręcznych. Blog przygotowuje szkic związany z produktem i wyświetla opublikowane wpisy. Redaktor może poprawić treść i zdecydować o publikacji. |
| SEO i Google | Audyt HTML karty produktu odczytuje canonical, hreflang, robots, opisy i dane strukturalne. SEO może współdziałać z Rank Math. Raport Search Console można zaimportować z CSV lub podłączyć konto usługi z dostępem tylko do odczytu. |
| Google Merchant Center | Po włączeniu modułu wklej adres źródła RSS/XML z panelu do Merchant Center i ustaw pobieranie. Dobór produktów może być automatyczny lub ręczny. Google ocenia kwalifikację ofert. Atlas pomija m.in. bezpłatne pozycje i oferty bez wymaganego zdjęcia lub opisu. |
| Kopie i odtwarzanie | Każda zmiana obsługiwanych ustawień tworzy lokalną wersję. Administrator przywraca wybrane ustawienie jednym kliknięciem. Atlas pokazuje też wyniki OCA Backup Bridge, gdy wtyczka jest aktywna. Kopie całej witryny w czasie rzeczywistym i ich odtworzenie obsługuje podłączona usługa Jetpack VaultPress Backup lub odpowiedni plan hostingowy. |

## Elementy sklepu i dane

| Zastosowanie | Shortcode lub konfiguracja |
|---|---|
| Zakup produktu | `[oca_atlas_buy id="123"]` |
| Wpisy blogowe | `[oca_atlas_blog]` |
| Zgłoszenie zwrotu | `[oca_atlas_returns]` |
| Prognoza daty dostawy | `[oca_atlas_delivery]` |
| Dobrowolne statystyki odwiedzin | `[oca_atlas_consent]` – umieść przełącznik zgody lub zintegruj obsługiwany menedżer zgód. |
| Rozszerzenie lokalizacji | Filtr `oca_atlas_traffic_geography` dla danych regionu/miasta dostarczonych przez skonfigurowane źródło. |
| Search Console | Włącz Search Console API, przyznaj kontu usługi dostęp do właściwości, a w wp-config.php ustaw `OCA_ATLAS_GSC_KEY_FILE` na prywatny plik JSON poza katalogiem publicznym. Możesz również wybrać import CSV. |

Historia ruchu jest przechowywana lokalnie do 365 dni. Identyfikatory przeglądarki i sesji w bazie są pseudonimizowane. Dane zamówienia i wniosek zwrotu pozostają w sklepie. Włączenie VIES przesyła wybrany identyfikator VAT do Komisji Europejskiej. Dostawca kalendarza otrzymuje kraj i rok. Merchant Center pobiera publiczne dane produktowe po skonfigurowaniu źródła. Konto Google, przewoźnika, usługi kopii i bramki należą do operatora sklepu.

## Testy i prezentacja

Sprawdzono na lokalnej instalacji WordPress 7.2, WooCommerce 11.3.2 i PHP 8.4.28. Próby objęły aktywację, wszystkie zakładki, cofnięcie ustawienia, rejestr sprzedaży, zamówienie B2B, zwrot gościa, datę dostawy, XML dla Merchant Center i automatyczne zadania bloga oraz SEO. Film łączy ujęcia tego panelu z opisanymi na ekranie danymi demonstracyjnymi. Wtyczka nie zawiera danych, haseł ani kluczy produkcyjnych.

## English

OCA Market Atlas is a WooCommerce extension for country-level sales reporting, EU VAT validation, B2B terms, delivery estimates, returns, checkout links, merchandising, publishing and catalog SEO. Install the plugin ZIP from Releases and open **WooCommerce → Market Atlas**. The first release includes a Polish admin interface and video. External services require the merchant’s accounts and configuration.

## Źródła i licencja

- [OCA Universal Store Engine](https://github.com/Organic-Chemistry-Alpha/oca-universal-store-engine) oraz [OCA Backup Bridge](https://github.com/Organic-Chemistry-Alpha/oca-backup-bridge)
- [VIES – Komisja Europejska](https://ec.europa.eu/taxation_customs/vies/) oraz [Nager.Date – kalendarze świąt](https://github.com/nager/Nager.Date)
- [Źródła danych w Google Merchant Center](https://support.google.com/merchants/answer/14987622) oraz [Search Analytics API](https://developers.google.com/webmaster-tools/v1/searchanalytics/query)
- [Jetpack VaultPress Backup](https://jetpack.com/support/backup/) oraz [przywracanie witryny](https://jetpack.com/support/backup/restoring-with-jetpack-backup/)
- Mapa wykorzystuje zgeneralizowane granice państw z bazy [Natural Earth 1:110m](https://www.naturalearthdata.com/downloads/110m-cultural-vectors/), udostępnionej w domenie publicznej.
- Kod wtyczki jest dostępny na licencji [GPL-2.0-or-later](LICENSE).

Test kontrolny panelu i historii ustawień można powtórzyć w jednorazowym sklepie deweloperskim poleceniem `wp eval-file tests/smoke.php --user=<login-administratora>`. Sumy SHA-256 plików wydania znajdują się w [SHA256SUMS.txt](SHA256SUMS.txt).
