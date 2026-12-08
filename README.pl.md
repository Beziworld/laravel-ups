# Laravel UPS

[![tests](https://github.com/beziworld/laravel-ups/actions/workflows/tests.yml/badge.svg)](https://github.com/beziworld/laravel-ups/actions/workflows/tests.yml)
[![Latest Version](https://img.shields.io/packagist/v/beziworld/laravel-ups.svg)](https://packagist.org/packages/beziworld/laravel-ups)
[![License](https://img.shields.io/packagist/l/beziworld/laravel-ups.svg)](LICENSE.md)

Klient REST API [UPS](https://developer.ups.com) dla Laravela:

- OAuth 2.0 (client credentials) z tokenami w cache, środowisko testowe CIE i produkcja
- typowany builder przesyłki: nadawca, odbiorca, paczki z wagą i wymiarami, referencje, wartość deklarowana,
  doręczenie w sobotę, pobranie (COD), doręczenie do UPS Access Point, stawki negocjowane, cło płacone przez nadawcę,
  płatnik trzeci
- przesyłki międzynarodowe z fakturą handlową generowaną przez UPS oraz dokumentami paperless (Forms History)
- etykiety GIF, ZPL, EPL lub SPL zdekodowane z base64; ponowne pobranie etykiety (także jako PDF); anulowanie
  przesyłki lub pojedynczych paczek
- wycena (jedna usługa albo „shop" wszystkich usług) z ceną cennikową i negocjowaną
- śledzenie z typowanymi zdarzeniami i znormalizowanym statusem, śledzenie po numerze referencyjnym
- walidacja i klasyfikacja adresów, wyszukiwarka punktów UPS Access Point, zamawianie kuriera
- wiele kont UPS (nazwane połączenia i `Ups::using()` dla danych w runtime), zdarzenia Laravela, komenda `ups:check`

[English documentation](README.md)

## Dlaczego ten pakiet

| Pakiet | API | Laravel 12/13 | Uwagi |
|---|---|---|---|
| `gabrielbull/ups-api` | stare XML z access key | nie | ostatnie wydanie 2022 |
| `ptondereau/laravel-ups-api` | nakładka na `gabrielbull/ups-api` | tak | pod spodem stare API |
| `rawilk/laravel-ups` | stare API | nie (Laravel 7/8, PHP 7.4) | |
| `shipstream/ups-rest-php-sdk` | REST (generowany) | to nie jest pakiet Laravela | SDK dla PHP 7.4, bez cache tokenów |
| `laravelshipping/ups` | REST | Laravel 10 do 12 | nowy, część większego zestawu |

Pakiet korzysta z aktualnych API REST z OAuth 2.0 (Shipping v2409, Rating v2409, Tracking v1, Address Validation v2,
Locator v3, Pickup v2409, Paperless v2). Dokłada typowany builder, zdekodowane etykiety i dokumenty, wiele kont,
klienta HTTP Laravela (`Http::fake()` działa w Twoich testach), zasadę „bez automatycznego ponawiania zapisów" oraz
zdarzenia Laravela.

## Instalacja

```bash
composer require beziworld/laravel-ups
php artisan vendor:publish --tag=ups-config   # opcjonalnie
```

```dotenv
UPS_CLIENT_ID=...              # aplikacja na developer.ups.com
UPS_CLIENT_SECRET=...
UPS_ACCOUNT_NUMBER=A1B2C3      # sześcioznakowy numer klienta (shipper number)
UPS_SANDBOX=true               # wwwcie.ups.com (Customer Integration Environment)

UPS_SHIPPER_NAME="ACME Sp. z o.o."
UPS_SHIPPER_CONTACT="Jan Nowak"
UPS_SHIPPER_PHONE=500600700
UPS_SHIPPER_EMAIL=sklep@example.com
UPS_SHIPPER_ADDRESS="ul. Prosta 1"
UPS_SHIPPER_CITY=Warszawa
UPS_SHIPPER_POSTAL_CODE=00-001
UPS_SHIPPER_COUNTRY=PL

UPS_UNITS=metric               # metric (KGS, CM) albo imperial (LBS, IN)
UPS_LABEL_FORMAT=GIF           # GIF, ZPL, EPL lub SPL
```

Sprawdzenie danych dostępowych (pobiera tylko token): `php artisan ups:check`.

## Nadanie przesyłki

```php
use Beziworld\Ups\Data\Money;
use Beziworld\Ups\Data\Parcel;
use Beziworld\Ups\Data\Party;
use Beziworld\Ups\Enums\LabelFormat;
use Beziworld\Ups\Enums\Service;
use Beziworld\Ups\Facades\Ups;

$shipment = Ups::shipment()
    ->to(new Party('Max Mustermann', 'Potsdamer Str. 1', 'Berlin', '10785', 'DE', phone: '030123456', email: 'max@example.com'))
    ->service(Service::Standard)
    ->parcel(new Parcel(weight: 2.5, length: 30, width: 20, height: 10, reference: 'ORDER-1'))
    ->parcel(new Parcel(weight: 1.2, declaredValue: Money::of(200, 'EUR')))
    ->reference('ORDER-1')
    ->labelFormat(LabelFormat::Zpl)
    ->create();

$shipment->shipmentId;          // 1Z12345E6605272234
$shipment->trackingNumbers;     // po jednym na paczkę
$shipment->label()->content;    // zdekodowana etykieta (obraz GIF albo komendy ZPL)
$shipment->totalCharges;        // Money: cena cennikowa; negotiatedCharges po ->negotiatedRates()

Ups::voidShipment($shipment->shipmentId);                 // cała przesyłka
Ups::voidShipment($shipment->shipmentId, ['1Z...']);       // wybrane paczki
Ups::recoverLabel('1Z12345E6605272234', LabelFormat::Pdf); // list<Label>, PDF na żądanie
```

Pozostałe opcje buildera: `shipper()`, `shipFrom()`, `description()`, `saturdayDelivery()`,
`cashOnDelivery(Money, $fundsCode)`, `toAccessPoint($id, Party $location, holdForPickup: true)`, `billReceiver()`,
`billThirdParty()`, `dutiesPaidByShipper()`, `negotiatedRates()`, `shipDate()`, `validateCity()`, `documentsOnly()`,
`invoiceLineTotal()` oraz `with([...])` dla dowolnego innego elementu kontenera `Shipment`. `toArray()` zwraca treść
żądania bez wysyłania.

### Przesyłki międzynarodowe

```php
use Beziworld\Ups\Data\Customs;
use Beziworld\Ups\Data\CustomsItem;
use Beziworld\Ups\Data\PaperlessDocument;

$shipment = Ups::shipment()
    ->to(new Party('John Smith', '5th Avenue 1', 'New York', '10001', 'US', stateCode: 'NY'))
    ->service(Service::WorldwideSaver)
    ->parcel(new Parcel(1.0))
    ->description('Cotton T-shirts')
    ->customs(new Customs(
        items: [new CustomsItem('Cotton T-shirt', 3, '12.00', hsCode: '610910', originCountry: 'PL')],
        currency: 'USD',
        invoiceNumber: 'FV/1/2026',
        termsOfShipment: 'DAP',
    ))
    ->create();

$shipment->documents[0]->content;   // faktura handlowa wygenerowana przez UPS (PDF)

// Paperless: własna faktura wgrana do UPS i dołączona do przesyłki.
$ids = Ups::uploadDocuments([PaperlessDocument::fromPath(storage_path('faktura.pdf'))]);
Ups::shipment()->/* ... */->paperlessDocuments($ids)->create();
Ups::attachDocuments($ids, $shipmentId, now());  // dla przesyłki utworzonej bez dokumentów
```

## Wycena

```php
$builder = Ups::shipment()->to($recipient)->parcel(new Parcel(3))->negotiatedRates();

$rate = $builder->service(Service::Standard)->rate();  // Rate
$rates = $builder->shop();                             // list<Rate>, od najtańszej

$rate->price();                  // cena negocjowana, jeśli UPS ją zwrócił, w przeciwnym razie cennikowa
$rate->businessDaysInTransit;    // z GuaranteedDelivery, jeśli jest w odpowiedzi
```

## Śledzenie

```php
$package = Ups::track('1Z12345E6605272234');

$package->status;               // TrackingStatus::Delivered, InTransit, Exception, PickedUp, LabelCreated, Unknown
$package->deliveredAt;          // CarbonImmutable
foreach ($package->events as $event) {   // od najnowszego
    $event->occurredAt;         // lokalny czas skanu z przesunięciem podanym przez UPS
    $event->description;
    $event->city;
}

Ups::trackShipment('1Z...');                 // wszystkie paczki przesyłki
Ups::trackByReference('ORDER-1', now()->subWeek(), now());
```

## Adresy, punkty Access Point i kurier

```php
use Beziworld\Ups\Data\PickupPiece;
use Beziworld\Ups\Data\PickupRequest;

$result = Ups::validateAddress(new Party('ACME', '26601 Aliso Creek Rd', 'Aliso Viejo', '92656', 'US', stateCode: 'CA'));
$result->valid; $result->isResidential(); $result->candidates;

$points = Ups::accessPoints(new Party('x', 'Marszałkowska 1', 'Warszawa', '00-001', 'PL'), limit: 10, radius: 5);
$points = Ups::accessPointsNear(52.23, 21.01, 'PL');
Ups::shipment()->toAccessPoint($points[0]->id, $points[0]->toParty());

$pickup = Ups::schedulePickup(new PickupRequest(
    date: now()->addDay(),
    readyTime: '09:00',
    closeTime: '17:00',
    pieces: [new PickupPiece(Service::Standard, quantity: 2, destinationCountryCode: 'DE')],
    totalWeight: 5.0,
));
Ups::cancelPickup($pickup->prn);
```

Walidacja adresu do poziomu ulicy obejmuje Stany Zjednoczone i Portoryko; w środowisku CIE UPS odpowiada tylko dla
adresów w stanie Nowy Jork.

## Wiele kont

```php
// config/ups.php: 'connections' => ['default' => [...], 'eu' => [...]]
Ups::connection('eu')->shipment()->...;

// Dane dostępowe zapisane per tenant:
Ups::using(['client_id' => $tenant->ups_id, 'client_secret' => $tenant->ups_secret, 'account_number' => $tenant->ups_account])->track('1Z...');
```

Tokeny są przechowywane w cache (osobno dla każdego client id i konta) w magazynie wskazanym przez `UPS_CACHE_STORE`.

## Zdarzenia

`ShipmentCreated`, `ShipmentVoided` i `PickupScheduled` (przestrzeń nazw `Beziworld\Ups\Events`) zawierają nazwę
połączenia i obiekt wyniku.

## Błędy

| Wyjątek | Kiedy |
|---|---|
| `ApiException` | UPS odrzucił żądanie albo był nieosiągalny: `errorCode()` (np. `120100`), `errors()`, `httpStatus()`, `isNotFound()`, `isRateLimited()` z `retryAfter()` |
| `AuthenticationException` | endpoint OAuth odrzucił client id lub secret (np. `10401 ClientId is Invalid`) |
| `InvalidConfiguration` | brak danych dostępowych, numeru konta, nadawcy, odbiorcy lub paczek |

Wszystkie dziedziczą po `UpsException`. Wywołania tylko do odczytu są ponawiane po błędach połączenia, HTTP 5xx
i HTTP 429 bez Retry-After (`UPS_RETRY_ATTEMPTS`); przesyłki, anulowania, zamówienia kuriera i dokumenty paperless nigdy nie są ponawiane
automatycznie. Żądanie odrzucone kodem HTTP 401 jest powtarzane raz z nowym tokenem.

## Śledzenie statusów

UPS nie wysyła webhooków statusów do klientów API, dlatego `php artisan ups:track` odpytuje Track API i wysyła
zdarzenie `Beziworld\Ups\Events\ShipmentStatusChanged`, gdy status paczki różni się od ostatnio widzianego (pierwsze
odczytanie też jest zmianą). Zdarzenie zawiera `trackingNumber`, ostatnie zdarzenie `event` (`TrackingEvent`),
`status` i `previousStatus` (kody statusów UPS, np. `005` lub `011`; `null` przy pierwszym odczycie), całą paczkę
`package` i nazwę połączenia `connection`.

```bash
php artisan ups:track 1Z12345E6605272234 1Z12345E6605272243
php artisan ups:track --connection=eu
```

Bez argumentów komenda śledzi numery zwrócone przez resolver: klasę wywoływalną (`__invoke`) pobieraną
z kontenera, która zwraca iterowalną listę numerów.

```php
// config/ups.php: 'tracking' => ['resolver' => App\Shipping\UndeliveredUpsPackages::class, ...]
final class UndeliveredUpsPackages
{
    public function __invoke(): iterable
    {
        return Order::query()
            ->whereNotNull('ups_tracking_number')
            ->whereNull('delivered_at')
            ->where('shipped_at', '>=', now()->subDays(30))
            ->lazy()
            ->pluck('ups_tracking_number');
    }
}

// routes/console.php
Schedule::command('ups:track')->everyThirtyMinutes();
```

Ostatni status każdego numeru jest trzymany w `UPS_TRACKING_CACHE_STORE` (domyślny store, gdy puste) przez
`UPS_TRACKING_TTL` sekund (30 dni). Błąd jednego numeru jest raportowany i nie zatrzymuje pozostałych; komenda kończy
się wtedy kodem błędu. Status jest zapamiętywany dopiero po wysłaniu zdarzenia, więc listener, który rzucił wyjątek,
dostanie zdarzenie ponownie przy następnym uruchomieniu.

## Testy w aplikacji

`Ups::fake()` podmienia odpowiedzi UPS (także token OAuth) na przygotowane, dla hosta CIE i produkcyjnego, więc
w testach działa prawdziwy klient, buildery i obiekty danych, bez połączenia z siecią. Asercje widzą tylko zapytania
wysłane do UPS.

```php
use Beziworld\Ups\Facades\Ups;

Ups::fake();                                               // przesyłka, etykieta, anulowanie, wyceny, śledzenie
Ups::fake(['/api/track/*' => ['trackResponse' => [...]]]); // nadpisanie dowolnego endpointu

Ups::assertShipmentCreated(fn (array $body) => $body['ShipmentRequest']['Shipment']['ShipTo']['Address']['CountryCode'] === 'DE');
Ups::assertLabelRequested('1Z12345E6605272234');
Ups::assertShipmentVoided('1Z12345E6605272234');
Ups::assertSentCount(3);
Ups::assertNothingSent();
```

## Niezawodność i diagnostyka

- **Ponawianie:** odczyty (śledzenie, wycena, walidacja adresów, lokalizator, ponowne pobranie etykiety) i żądania
  tokenu są ponawiane po błędach połączenia, HTTP 5xx i HTTP 429 bez Retry-After, z rosnącym opóźnieniem (`UPS_RETRY_ATTEMPTS=3`,
  `UPS_RETRY_SLEEP=200` ms, `1` wyłącza). Przesyłki, anulowania, zamówienia kuriera i dokumenty paperless są wysyłane
  dokładnie raz.
- **Logi:** `UPS_LOG_CHANNEL` wskazuje kanał logów, do którego trafia metoda, URL, status i czas każdego zapytania.
  Treść, nagłówki i dane dostępowe nigdy nie są logowane.
- **Sprawdzenie połączenia:** `php artisan ups:ping` (alias `ups:check`) pobiera token dla każdego połączenia.
- **About:** `php artisan about` pokazuje środowisko, obecność danych dostępowych, liczbę połączeń, resolver śledzenia
  i kanał logów.

## Rozwój

```bash
composer install
composer ci   # pint --test, phpstan (poziom 8), pest
```

## Autor

Pakiet tworzy i utrzymuje **Kamil Ćwiertnia**, [beziworld.eu](https://beziworld.eu).

- E-mail: [biuro@beziworld.eu](mailto:biuro@beziworld.eu)
- Zgłoszenia: [GitHub issues](https://github.com/beziworld/laravel-ups/issues)

Potrzebujesz integracji? Skontaktuj się przez [beziworld.eu](https://beziworld.eu).

### Inne pakiety autora

[laravel-fedex](https://github.com/beziworld/laravel-fedex) ·
[laravel-dhl-express](https://github.com/beziworld/laravel-dhl-express) ·
[laravel-dpd](https://github.com/beziworld/laravel-dpd) ·
[laravel-inpost](https://github.com/beziworld/laravel-inpost) ·
[laravel-furgonetka](https://github.com/beziworld/laravel-furgonetka)

## Licencja

MIT. Zobacz [LICENSE.md](LICENSE.md). Pakiet nie jest powiązany z United Parcel Service ani przez nią wspierany.
UPS i logo UPS są znakami towarowymi United Parcel Service of America, Inc.
