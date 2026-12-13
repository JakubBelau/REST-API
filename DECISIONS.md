# DECISIONS.md

Usługa REST do rezerwacji sal konferencyjnych (biura w Gdańsku i Londynie).

## Wybór frameworka

**Laravel 13 (PHP 8.3).** Framework daje gotowe: migracje + seedery (dane słownikowe
biur i sal), walidację żądań (FormRequest), routing REST, kontener DI, transakcje
i blokady bazodanowe oraz wygodny harness testowy (PHPUnit + baza SQLite in‑memory).
Dzięki temu cała uwaga mogła pójść w logikę domenową (strefy czasowe, brak nakładania
się rezerwacji, reguła odwołań), a nie w infrastrukturę.

## Model czasu (kluczowa decyzja)

- **Wejście:** czas podawany jest w formacie **ISO‑8601 z dokładnością do pełnej sekundy**
  (`YYYY-MM-DDTHH:MM:SS`). Można dopisać `Z` lub offset `±HH:MM`. Ułamki sekund
  i inne formaty są odrzucane kodem `422`. Przykład z offsetem
  (np. `2026-12-15T09:00:00+01:00`). Gdy jest podany, moment jest jednoznaczny i nie
  ma problemu z czasem letnim ani z pytaniem „czyja to godzina" — osoba z Gdańska
  może zarezerwować salę w Londynie we własnym czasie.
- **Brak offsetu oznacza UTC.** Nie zgadujemy strefy użytkownika. Czas bez offsetu
  (np. `2026-12-15T09:00:00`) jest interpretowany jako UTC.
- **Przechowywanie i logika:** wszystko w **UTC** (`config/app.php` → `timezone = UTC`).
  Na UTC liczone jest nakładanie rezerwacji i reguła 24 h. Po przeliczeniu na UTC
  daty muszą mieścić się w latach 1000–9999, obsługiwanych przez MySQL. Docker
  uruchamia aplikację z wyłączonym trybem debugowania, a błędy są widoczne
  w logach kontenera.
- **Prezentacja:** odpowiedzi zawierają każdy moment jako `utc` **oraz** `local`
  (czas biura, w którym fizycznie stoi sala). Endpoint dostępności przyjmuje dodatkowo
  opcjonalny parametr `tz`, który dokłada reprezentację `requested` w dowolnej strefie -
  każdy klient może pokazać „swoją" godzinę. Konwersja na czas użytkownika odbywa się
  po stronie klienta.
- **Godziny pracy 08:00:00–18:00:00** są cechą biura sali i są walidowane w strefie tego biura
  (`Europe/Warsaw` dla Gdańska, `Europe/London` dla Londynu), nie w strefie użytkownika.
  Obie granice są włączone z dokładnością do sekundy: `18:00:00` jest dozwolone, `18:00:01` już nie.
- **Źródłem prawdy o strefie jest kolumna `offices.timezone`** (dane słownikowe). Cała
  logika godzin pracy i prezentacja `local` sięga po strefę biura przez relację
  `room → office`, nie po żadną wartość z żądania.

## Przyjęte założenia

- Rezerwacja może obejmować kilka dni i ma **jeden identyfikator**. Początek
  i koniec muszą mieścić się w godzinach 08:00:00–18:00:00 w strefie biura.
  Zapisujemy jeden przedział od początku do końca. Przy obliczaniu dostępności
  sala jest zajęta pierwszego dnia od początku rezerwacji do zamknięcia,
  w dniach pośrednich przez całe godziny pracy, a ostatniego dnia od otwarcia
  do końca rezerwacji. Przedział od zamknięcia do otwarcia następnego dnia jest
  odrzucany, ponieważ nie obejmuje czasu pracy biura.
- Kolizja w dowolnym dniu powoduje odrzucenie całego zgłoszenia. Odwołanie
  obejmuje całą rezerwację, a termin 24 godzin liczymy od jej rozpoczęcia.
- **Przedziały są półotwarte `[start, end)`** - rezerwacje „na styk" (koniec jednej =
  początek drugiej, np. 10:00–11:00 i 11:00–12:00) są dozwolone.
- Rezerwacja musi **zaczynać się w przyszłości**.
- Endpoint dostępności liczy dzień `date` w **strefie biura** sali; `tz` wpływa tylko na
  prezentację, nie na to, który dzień jest pytany.
- Sale i biura to dane słownikowe z danymi startowymi (seeder), nie da się ich tworzyć
  przez API.

## Współbieżność i poprawność danych

- Tworzenie rezerwacji odbywa się w **transakcji** z **pesymistyczną blokadą** wiersza
  sali (`lockForUpdate`). Po uzyskaniu blokady pierwszy zwykły odczyt sprawdza kolizje. Dzięki temu
  dwa równoległe żądania o tę samą salę są serializowane i nie powstaną nakładające się
  rezerwacje (InnoDB/MySQL). Warunek kolizji: `existing.start < new.end AND existing.end > new.start`.
- Błędne dane wejściowe → `422` z listą błędów; konflikt rezerwacji → `409`;
  nieistniejąca sala w URL lub nieistniejąca rezerwacja → `404`; próba odwołania
  później niż 24 h przed startem → `422`. Ścieżki z niepoprawnym identyfikatorem
  również zwracają `404`, a niepoprawne `room_id` w danych POST daje `422`.
  Wszystkie odpowiedzi błędów są w JSON.

## Prezentacja odpowiedzi (API Resources)

Kształt odpowiedzi jest budowany przez **API Resources** (`ReservationResource`,
`AvailabilityResource`), a dostępność serwis zwraca jako DTO (`RoomAvailability`
+ value objecty `TimeSlot`). Dzięki temu modele Eloquent nie wyciekają wprost do JSON,
a każdy moment przechodzi przez jeden `MomentFormatter` (spójne `utc`/`local`/`requested`).
Wrapowanie w klucz `data` jest wyłączone (`withoutWrapping`), a odpowiedzi zawsze
renderują się jako JSON.

## Kody odpowiedzi

### Sukces

| Kod | Endpoint | Znaczenie |
|---|---|---|
| `201 Created` | `POST /reservations` | Utworzono rezerwację (ciało = `ReservationResource`) |
| `200 OK` | `GET /rooms/{id}/availability` | Lista wolnych przedziałów (`AvailabilityResource`) |
| `204 No Content` | `DELETE /reservations/{id}` | Odwołano rezerwację (brak ciała) |

### Błędy

| Kod | Kiedy |
|---|---|
| `422 Unprocessable Entity` | Błędne dane wejściowe **lub** odwołanie później niż 24 h przed startem |
| `409 Conflict` | Żądany przedział nakłada się na istniejącą rezerwację |
| `404 Not Found` | Sala lub rezerwacja nie istnieje |

## Endpointy

| Metoda | Ścieżka | Opis |
|---|---|---|
| `POST` | `/reservations` | Rezerwacja sali (`room_id`, `starts_at`, `ends_at`, `email`, `title`) |
| `GET` | `/rooms/{id}/availability?date=RRRR-MM-DD[&tz=Area/City]` | Wolne przedziały sali w dniu |
| `DELETE` | `/reservations/{id}` | Odwołanie (najpóźniej 24 h przed startem) |

## Co zostało pominięte i dlaczego

- **Uwierzytelnianie/autoryzacja** - zgodnie z treścią zadania nie jest wymagane.
- **Paginacja / listowanie rezerwacji** - poza zakresem trzech wymaganych funkcji.
- **Powiadomienia e‑mail** - pole e‑mail jest tylko przechowywane; wysyłka maili nie
  jest częścią zadania.
- **Warstwa frontendowa** - zadanie wymaga czystego REST API.

## Co zrobiłbym inaczej w wersji produkcyjnej

- Dodatkowe zabezpieczenie na poziomie bazy (np. ograniczenie wykluczające / dedykowana
  tabela slotów) jako „pas bezpieczeństwa" obok blokady aplikacyjnej.
- Rate limiting, uwierzytelnianie (np. token/OAuth) i autoryzacja per biuro.
- Obsługa świąt i konfigurowalne godziny pracy per biuro (zamiast stałej 8–18).
- Wersjonowanie API, dokumentacja OpenAPI, structured logging i metryki.
- Idempotency‑Key dla `POST /reservations`, by bezpiecznie ponawiać żądania.

## Wykorzystane biblioteki

- **laravel/framework** (REST, walidacja, ORM, transakcje, testy).
- **laravel/tinker** - interaktywny REPL (pomocny przy diagnostyce).
- **nesbot/carbon** (operacje na czasie i strefach) - dostarczana z Laravelem.
- **phpunit/phpunit** (testy) - dev.
- **laravel/pint** (formatowanie kodu / styl PSR) oraz **nunomaduro/collision**
  (czytelne raporty błędów w testach i CLI) - dev.
- Środowisko: **Docker** (PHP 8.3 + Apache), **MySQL 8.4**, opcjonalnie phpMyAdmin.

## Uruchomienie

Aplikacja (kontener sam kopiuje `.env`, generuje klucz, wykonuje migracje i seedy):

```bash
docker compose up --build
# API: http://localhost:8080
```

Opcjonalnie phpMyAdmin (profil `tools`): `docker compose --profile tools up`.

### Testy

```bash
docker compose exec app php artisan test
```

Testy funkcjonalne używają **SQLite w pamięci**. Ustawienia w `phpunit.xml`
nadpisują zmienne połączenia z MySQL przekazane przez Docker Compose.

#### Test współbieżności (opcjonalny, na MySQL)

`tests/Feature/ConcurrentBookingTest.php` korzysta z puli żądań klienta HTTP Laravela i wysyła 12 równoległych `POST /reservations` o dokładnie ten sam slot i
sprawdza, że **dokładnie jedno** żądanie kończy się `201`, a każde pozostałe dostaje
`409`. Drugi scenariusz rezerwuje sześć różnych sal na ten sam termin i oczekuje sześciu odpowiedzi `201`. Test jest w grupie `concurrency` i jest **pomijany**, dopóki nie wskaże się
działającej, opartej o MySQL instancji przez `CONCURRENCY_BASE_URL`.

Dlaczego nie da się go odpalić na domyślnym SQLite in‑memory:

- Baza SQLite `:memory:` jest **prywatna dla pojedynczego połączenia** - równoległe
  żądania nie „widziałyby" tych samych danych, więc test nie miałby sensu.
- SQLite używa **blokady na poziomie całej bazy**, a nie wierszowego `FOR UPDATE`
  (`lockForUpdate`), na którym opiera się serializacja rezerwacji w InnoDB/MySQL.

Uruchomienie (przy działającym `docker compose up`):

```bash
docker compose exec -e CONCURRENCY_BASE_URL=http://127.0.0.1 -T app \
  php artisan test --group=concurrency
```

### Przykładowe żądania i odpowiedzi

**Rezerwacja** (`POST /reservations` → `201 Created`). Przed uruchomieniem
przykładu podstaw przyszły, wolny termin w strefie biura:

```bash
curl -X POST http://localhost:8080/reservations \
  -H 'Content-Type: application/json' \
  -d '{"room_id":1,"starts_at":"2026-12-15T09:00:00+01:00","ends_at":"2026-12-15T10:00:00+01:00","email":"a@example.com","title":"Spotkanie"}'
```

```json
{
  "id": 1,
  "room": { "id": 1, "name": "Futuro", "office": "Gdańsk" },
  "title": "Spotkanie",
  "email": "a@example.com",
  "starts_at": { "utc": "2026-12-15T08:00:00Z", "local": "2026-12-15T09:00:00+01:00" },
  "ends_at": { "utc": "2026-12-15T09:00:00Z", "local": "2026-12-15T10:00:00+01:00" }
}
```

**Dostępność** (`GET /rooms/{id}/availability` → `200 OK`, z opcjonalną strefą klienta):

```bash
curl "http://localhost:8080/rooms/1/availability?date=2026-12-15&tz=America/New_York"
```

```json
{
  "room": { "id": 1, "name": "Futuro", "office": "Gdańsk" },
  "date": "2026-12-15",
  "office_timezone": "Europe/Warsaw",
  "working_hours": { "start": "08:00", "end": "18:00" },
  "slots": [
    {
      "start": {
        "utc": "2026-12-15T07:00:00Z",
        "local": "2026-12-15T08:00:00+01:00",
        "requested": "2026-12-15T02:00:00-05:00"
      },
      "end": {
        "utc": "2026-12-15T17:00:00Z",
        "local": "2026-12-15T18:00:00+01:00",
        "requested": "2026-12-15T12:00:00-05:00"
      }
    }
  ]
}
```

**Odwołanie** (`DELETE /reservations/{id}` → `204 No Content`):

```bash
# Podstaw id zwrócone przez POST. Rezerwacja musi zaczynać się za co najmniej 24 godziny.
RESERVATION_ID=123
curl -X DELETE "http://localhost:8080/reservations/$RESERVATION_ID"
```
