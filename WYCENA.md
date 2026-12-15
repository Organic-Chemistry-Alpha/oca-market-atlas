# OCA Market Atlas 1.0.0 — wycena odtworzenia

**85 000 zł netto za odtworzenie wtyczki. 90 000 zł netto za wtyczkę, dwujęzyczną prezentację i publikację materiałów na dwóch istniejących witrynach.**

Kosztorys na 15 grudnia 2026 r. dla polskiej firmy wdrożeniowej. Punktem odniesienia jest działanie wydanej wtyczki na istniejącym WordPressie z WooCommerce. Wyceniamy wykonanie odpowiednika od podstaw przez zespół znający tę platformę. Publiczny instalator jest dostępny bezpłatnie na licencji GPL-2.0-or-later. Kwota 85 000 zł służy do planowania zamówienia podobnego rozwiązania. Cenę sprzedaży praw lub wartość biznesu należałoby ustalić osobno. [Kod i pliki wersji 1.0.0](https://github.com/Organic-Chemistry-Alpha/oca-market-atlas/tree/v1.0.0)

## Budżet dla zamawiającego

| Pozycja | Sprawne wdrożenie | Wariant bazowy | Więcej iteracji i testów |
|---|---:|---:|---:|
| Nakład na wtyczkę i wydanie techniczne | 255 h | **340 h** | 425 h |
| Przyjęta stawka zespołu netto | 200 zł/h | **250 zł/h** | 300 zł/h |
| **Odtworzenie modułu** | **51 000 zł** | **85 000 zł** | **127 500 zł** |
| Prezentacja PL/EN i publikacja materiałów | 12 h · 2 400 zł | 20 h · 5 000 zł | 30 h · 9 000 zł |
| **Łącznie z prezentacją i publikacją** | **53 400 zł** | **90 000 zł** | **136 500 zł** |

Są to trzy scenariusze kosztu, w złotych netto. Wariant bazowy zakłada jedno środowisko testowe, uzgodniony zakres i jedną rundę odbioru z poprawkami. Dolny zakłada szybką akceptację i ponowne wykorzystanie znanych wykonawcy komponentów. Górny przewiduje więcej prób zgodności i poprawek w obrębie tych samych funkcji. Nakład oznacza sumę godzin osób zaangażowanych w projekt. **340 h to 42,5 osobodnia po 8 h**. Czas kalendarzowy zależy od składu zespołu i dostępności kont testowych.

## Skąd bierze się 85 000 zł

| Pakiet prac i rezultat odbioru | Dolny nakład | Bazowy | Górny nakład | Bazowy koszt netto |
|---|---:|---:|---:|---:|
| Analiza wymagań, uzgodnienia z klientem, architektura i panel. Administrator wybiera tryb automatyczny lub ręczny. Atlas rozpoznaje aktywny profil OCA. | 22 h | 30 h | 38 h | 7 500 zł |
| Rynki, mapa i statystyki. Pomiar ruchu po zgodzie, filtry kraju i urządzenia, porównanie okresów, sprzedaż po zwrotach według waluty i odrębne liczniki pobrań. | 55 h | 70 h | 85 h | 17 500 zł |
| VAT, VIES i B2B. Rejestr podatku z zamówień i zwrotów, obsługa niedostępności VIES, zatwierdzeni odbiorcy, limit, termin i osobny status płatności w kasie klasycznej i blokowej. | 36 h | 50 h | 64 h | 12 500 zł |
| „Paczka u Ciebie” i zwroty. Dzień dostawy z uwzględnieniem kalendarzy, ręczna korekta, zgłoszenia dla klientów i gości, kontrola ilości, status i powiadomienia. | 48 h | 62 h | 76 h | 15 500 zł |
| SEO i integracje Google. Audyt karty produktu, raport Search Console przez API lub CSV, źródło XML dla Merchant Center z obsługą kwalifikujących się produktów i wariantów. | 38 h | 50 h | 64 h | 12 500 zł |
| Narzędzia sprzedaży i blog. Przyciski kierujące do kasy WooCommerce, rekomendacje produktów oraz automatyczne i ręczne przygotowanie szkiców. | 18 h | 24 h | 30 h | 6 000 zł |
| Historia ustawień i obsługa kopii. Wersjonowanie, selektywne przywracanie oraz współpraca z OCA Backup Bridge i usługą kopii całej witryny. | 8 h | 12 h | 16 h | 3 000 zł |
| Odbiór całości. Testy między modułami, próby brzegowe, poprawki regresji, instalator ZIP, instrukcja i wydanie techniczne. | 30 h | 42 h | 52 h | 10 500 zł |
| **Suma** | **255 h** | **340 h** | **425 h** | **85 000 zł** |

Opcjonalne **5 000 zł netto** w bazie obejmuje przygotowanie scenariusza i nagrania na instalacji testowej, redakcję po polsku i angielsku, montaż, eksport MP4 i animacji do README, osadzenie treści w dwóch istniejących kafelkach oraz sprawdzenie plików po publikacji. Zakładamy jeden wspólny montaż i dwie wersje językowe.

## Granice zamówienia

- **Rynki.** Zespół wdraża jeden mechanizm używający krajów, stref dostawy, walut zamówień i bramek WooCommerce. Dla wdrożenia komercyjnego klient określa obsługiwane kierunki i reguły. Lokalizacja językowa lub podatkowa osobno dla każdego kraju wymaga dodatkowego zakresu.
- **Podatki i płatności.** Zakres obejmuje odczyt podatku wyliczonego przez WooCommerce, weryfikację numeru VAT UE i warunki odroczonej płatności B2B. Deklaracje OSS, opinia doradcy podatkowego, fakturowanie w ERP i usługa finansowania klienta wymagają osobnych zamówień.
- **Platforma i zewnętrzne usługi.** Zakładamy gotowy silnik WooCommerce, działający harmonogram i dostęp do odpowiednich usług. Obsługę pełnych kopii poza serwerem zapewnia dostawca hostingu lub usługi kopii. Po stronie klienta pozostają abonamenty, prowizje operatorów, umowy, konta Google, regulaminy i późniejsze utrzymanie.
- **Odbiór.** Budżet uwzględnia sprawdzenie na wybranej konfiguracji WP/Woo, w tym uprawnień, ponowień, obsługi awarii usługi i odtwarzania ustawień. Uzgodnienie wielu wersji WooCommerce, bramek, motywów lub osobnego audytu bezpieczeństwa może istotnie zmienić ofertę.

## Podstawa stawek i niepewność

Godziny w tabeli są oszacowaniem autorskim na podstawie kodu i zachowania wersji 1.0.0. Stawka 250 zł/h jest przyjętą stawką rozliczeniową całego zespołu, obejmującą standardowe koszty prowadzenia projektu przez wykonawcę. Publiczne cenniki poniżej dokumentują skalę stawek za prace WordPress/WooCommerce. Żaden z przywołanych wykonawców nie składał oferty na ten moduł.

| Publiczny cennik | Co podaje wykonawca |
|---|---|
| [Devoweb – programista WordPress i WooCommerce](https://devoweb.pl/programista-wordpress/) | Prace godzinowe od 150 zł netto/h. Większe funkcje wyceniane projektowo. |
| [Fluri – prace nad WordPressem i WooCommerce](https://fluri.pl/programista-wordpress/) | 250 zł netto/h przy pojedynczych zleceniach i 200 zł netto/h za dodatkowy czas w abonamencie. |
| [SzamaniWP – programowanie i integracje](https://szamaniwp.pl/oferta/rozwoj-modyfikacje-integracje-wordpress/) | Standardowo 300 zł netto/h. Warunki dla klientów pakietowych obejmują stawki 150–250 zł netto/h. |

**Największa niewiadoma to zakres odbioru integracji.** Przykładowo 40 dodatkowych godzin na próby z kolejnymi bramkami, konfiguracjami kasy i obsługą wyjątków zwiększa budżet bazowy o 10 000 zł netto. Przy tej samej pracochłonności 340 h zmiana stawki o 50 zł/h przesuwa wynik o 17 000 zł. Przed zamówieniem ryczałtu warto przekazać wykonawcy listę konfiguracji i mierzalne kryteria odbioru.

## English summary

The estimated replacement cost of OCA Market Atlas 1.0.0 for a Polish WooCommerce agency is **PLN 85,000 excluding VAT**, based on **340 team hours at PLN 250/hour**. The modeled range is PLN 51,000–127,500. A bilingual presentation and publication on two existing sites add PLN 5,000 in the base case, bringing the total to **PLN 90,000 excluding VAT**. The plugin itself is distributed free of charge under GPL-2.0-or-later.
