# Калькулятор стоимости полиса ВЗР

JSON API, которое считает стоимость полиса страхования выезжающих за рубеж:
в валюте полиса и в рублях по курсу ЦБ РФ на сегодня.

Тестовое задание РСО «Евроинс». Стоимость = коэффициент дня (по страховой сумме: 30 000 → 0.6,
50 000 → 0.8) × дни поездки; в рублях — по курсу ЦБ на сегодня. Валюты EUR и USD. Суммы, валюты и формула
должны меняться без переписывания кода.

Symfony 8.2, PHP 8.4+ (Docker-образ: 8.5). Локально PHP не нужен.

## Запуск

Нужны Docker с Compose v2 и make. Порт 8000 меняется через `APP_PORT=8080 make up`.

```bash
make install   # composer install в контейнере
make up        # API на http://localhost:8000 + Redis (php -S, APP_ENV=dev)
make down      # остановить
make test      # PHPUnit: unit, integration, functional
make cs        # php-cs-fixer (@Symfony + @PER-CS), только проверка; make cs-fix — исправить
make stan      # PHPStan, уровень 8
make arch      # deptrac: зависимости между слоями
make check     # cs + stan + arch + test
```

Без make: `docker compose run --rm app composer install`, затем `docker compose up -d --build`.

## API

`POST /api/travel-insurance/calculate`, `Content-Type: application/json`

```bash
curl -s http://localhost:8000/api/travel-insurance/calculate \
  -H 'Content-Type: application/json' \
  -d '{"insuranceAmount":30000,"startDate":"2025-10-01","endDate":"2025-10-03","currency":"EUR"}'
```

Ответ `200` при курсе EUR = 80, как в примере задания. Живой запрос вернёт сегодняшний курс ЦБ и его дату:

```json
{
  "insuranceAmount": 30000,
  "currency": "EUR",
  "tripDays": 3,
  "dailyCoefficient": 0.6,
  "totalCost": 1.8,
  "totalCostRub": 144.0,
  "exchangeRate": 80.0,
  "exchangeRateDate": "2025-10-04"
}
```

| Поле | Смысл |
|---|---|
| `tripDays` | дни поездки, оба крайних дня включительно (поездка в один день = 1) |
| `totalCost` | `dailyCoefficient × tripDays`, `round(x, 2)` |
| `exchangeRate` | рублей за 1 единицу валюты (`Value / Nominal` из ЦБ), `round(x, 4)` |
| `totalCostRub` | `round(totalCost × exchangeRate, 2)`: считается от уже округлённых чисел, которые видит клиент (1.8 × 80 = 144) |
| `exchangeRateDate` | дата, на которую ЦБ установил курс. В выходные и праздники она раньше сегодняшней |

«Сегодня» берётся по Москве, потому что ЦБ устанавливает курсы на московские сутки.

### Ошибки

Тело ошибки всегда одной формы:

```json
{"error": "Request validation failed.", "violations": [{"field": "currency", "message": "Currency \"GBP\" is not supported. Supported currencies: EUR, USD."}]}
```

| Код | Когда |
|---|---|
| 400 | битый JSON, пустое тело, JSON не объект (`[]`, `"x"`), невалидный UTF-8 во входе (в том числе в заголовке `Host`) |
| 415 | `Content-Type` не JSON |
| 422 | нет поля, `null`, неверный тип (`"abc"`, `30000.5`), сумма или валюта не поддерживается, дата не в формате `Y-m-d` или не существует (`2025-02-30`), дата окончания раньше даты начала, поездка длиннее `travel_insurance.max_trip_days` (365 дней), неизвестное поле (`"promoCode"`) |
| 503 | курс недоступен: ЦБ не отвечает, ответил ошибкой или мусором, в таблице нет валюты |

Неизвестные поля отклоняются с 422, а не игнорируются. При повторе ключа действует последнее значение, как принято в JSON.

Ошибка во входных данных никогда не даёт 5xx. Валюта сравнивается строго: `eur` и `" EUR"` отклоняются, а не исправляются.

## Архитектура

Один модуль `src/TravelInsurance`, слои в стиле DDD. Зависимости направлены внутрь:
Domain не зависит ни от Symfony, ни от PSR, Application — только от Domain и PSR, Infrastructure реализует порты
Application. Это проверяет deptrac (`deptrac.yaml`, `make arch`): нарушение слоя ломает проверку.

```
Domain/                      чистый PHP: бизнес-правила
  TripPeriod                 период поездки, считает дни; конец раньше начала = исключение
  TravelPolicyTerms          что страхуем: сумма, период, валюта
  DailyCoefficientTable      сумма → дневной коэффициент; единственный источник допустимых сумм
  SupportedCurrencies        единственный источник допустимых валют
  TripDurationLimit          единственный источник максимальной длины поездки
  ExchangeRate               курс: рублей за единицу валюты и дата, на которую он установлен
  TravelInsuranceQuote       итог расчёта: округление и пересчёт в рубли (TravelInsuranceQuote::price)
  Premium/
    PremiumFormulaInterface  правило расчёта премии (точка расширения)
    DailyCoefficientFormula  коэффициент × дни
    Premium                  результат: сумма, коэффициент, дни
  Exception/                 InvalidTripPeriod, UnsupportedInsuranceAmount, UnsupportedCurrency
Application/                 сценарий и порты
  TravelInsuranceCalculator  только оркестрация: валюта → формула → курс на сегодня → TravelInsuranceQuote::price
  ExchangeRate/
    ExchangeRateProviderInterface   порт источника курсов
    ExchangeRateUnavailableException
Infrastructure/ExchangeRate/Cbr/   адаптер ЦБ РФ, реализует порт
  CbrDailyRatesClient        HTTP + разбор XML_daily.asp
  CbrDailyRates              разобранная таблица за день
  CbrExchangeRateProvider    кеширует таблицу до конца московских суток
Presentation/Http/
  CalculateTravelInsuranceController   тонкий: DTO → сценарий → ответ
  Request/, Response/, Validator/      DTO и ограничения валидации
  JsonExceptionSubscriber    исключения → JSON с нужным статусом
  JsonObjectBodyListener     400 на JSON, который не объект
```

Почему так:

- **Интерфейсы только на настоящих швах.** `PremiumFormulaInterface`: в задании сказано, что формула
  изменится. `ExchangeRateProviderInterface`: граница с внешней системой, источник курсов меняется.
  `DailyCoefficientTable`, `SupportedCurrencies`, `TripDurationLimit`, `TripPeriod` остаются конкретными классами (KISS):
  у них одна реализация и нет причины её подменять.
- **Валидация и инварианты разделены.** Валидаторы отвечают за 4xx и спрашивают у тех же доменных сервисов
  (`DailyCoefficientTable::supports()`, `SupportedCurrencies::supports()`, `TripDurationLimit::allows()`), поэтому правило задано в одном месте.
  Доменные исключения (`InvalidTripPeriodException`, `UnsupportedInsuranceAmountException`,
  `UnsupportedCurrencyException`, `TripTooLongException`) защищают модель при любом входе, не только HTTP:
  калькулятор проверяет валюту и длину поездки (`SupportedCurrencies::assertSupported()`,
  `TripDurationLimit::assertAllowed()`) до запроса курса.
  Если такое исключение дошло до HTTP, значит, валидация что-то пропустила. Это баг, и ответ 500 здесь честный,
  поэтому «страховочного» преобразования доменных исключений в 422 нет.
- **Курс кешируется таблицей целиком** на московские сутки: один запрос к ЦБ обслуживает и EUR, и USD.
  Сбой загрузки бросается внутри колбэка кеша и не кешируется; таблица без нужной валюты удаляется из кеша.
  В обоих случаях следующий запрос снова идёт в ЦБ. Если Redis недоступен, кеш пропускается и курс берётся
  напрямую из ЦБ.
- **Правила денег в домене.** Округление и формула `totalCostRub` живут в `TravelInsuranceQuote::price()`
  и тестируются без часов и провайдера; сценарий только собирает данные.
- **Деньги во float.** Задание явно допускает float и задаёт `round(x, 2)`, поэтому библиотека денег не нужна.
- **Новый коэффициент не попадает в ответ автоматически.** Пока коэффициент один, `Premium`,
  `TravelInsuranceQuote` и DTO ответа хранят его явным полем (KISS). Чтобы показать новый, поле добавляется в эти три класса.

## Точки расширения

| Задача | Что сделать |
|---|---|
| Новая сумма или коэффициент для суммы | строка в `travel_insurance.daily_coefficients` (`config/packages/travel_insurance.yaml`). PHP не меняется |
| Новая валюта | код в `travel_insurance.supported_currencies`. Курс подтянется из той же таблицы ЦБ |
| Другая максимальная длина поездки | `travel_insurance.max_trip_days`. PHP не меняется |
| Новый коэффициент (возраст, спорт, регион) | новая реализация `PremiumFormulaInterface` или декоратор над `DailyCoefficientFormula`, который домножает `Premium::amount`. Переключить алиас в `config/services.yaml`. Калькулятор не меняется |
| Другой источник курсов | новая реализация `ExchangeRateProviderInterface` и алиас в `config/services.yaml` |
| Коэффициенты в БД (MySQL + Doctrine) | тогда у `DailyCoefficientTable` появится вторая реализация, и стоит выделить интерфейс репозитория в Domain, а реализацию на Doctrine положить в Infrastructure. Сейчас хранить нечего, поэтому БД нет |

## Зависимости

| Пакет | Зачем |
|---|---|
| `symfony/framework-bundle`, `runtime`, `console`, `dotenv`, `yaml` | скелет Symfony 8.2 |
| `symfony/serializer`, `symfony/property-access` | `#[MapRequestPayload]`: JSON → DTO со строгими типами и списком ошибок по полям |
| `symfony/validator` | ограничения DTO и свои валидаторы |
| `symfony/http-client` | запрос к ЦБ с таймаутом; в тестах `MockHttpClient` без сети |
| `psr/clock`, `symfony/clock` | «сегодня» через PSR-20 `ClockInterface` (Application зависит только от интерфейса); `symfony/clock` даёт реализацию с часовым поясом и фиксированный `MockClock` для тестов |
| ext-simplexml, ext-libxml | разбор XML ЦБ (windows-1251) без сторонних библиотек |
| ext-redis + сервис `redis` | пул `cache.app` в Redis: курс общий для всех PHP-воркеров и инстансов, ЦБ вызывается раз в сутки, а не раз на воркер. В тестах кеш в памяти |
| dev: `phpunit/phpunit`, `symfony/phpunit-bridge` | тесты; bridge сообщает о депрекейшенах |
| dev: `symfony/browser-kit` | `WebTestCase`: функциональные тесты через ядро без веб-сервера |
| dev: `phpstan/phpstan`, `friendsofphp/php-cs-fixer` | статический анализ (уровень 8) и PSR-стиль |
| dev: `deptrac/deptrac` | архитектура проверяется автоматически, а не только описана: Domain не видит Symfony и PSR, Application видит только Domain и PSR, Symfony допустим лишь в Infrastructure и Presentation |

## Тесты

Три набора в `phpunit.dist.xml`:

- `tests/Unit`: домен, сценарий и разбор ответа ЦБ.
- `tests/Integration`: провайдер курсов из контейнера с настоящим кешем. Проверяется, что одна таблица
  обслуживает все валюты, кеш делится по московским суткам, сбой не кешируется, а таблица без валюты
  не остаётся в кеше.
- `tests/Functional`: HTTP-запросы ко всему приложению: пример из задания, граничные случаи,
  все коды ошибок.

**Без `createMock()` и аналогов.** Подменяются только внешние границы — сеть и время:

- настоящие объекты домена;
- `InMemoryExchangeRateProvider`: простая реализация нашего же порта;
- `MockClock`: фиксированное время (воскресенье 05.10.2025, Москва);
- `MockHttpClient` с XML ЦБ в windows-1251: настоящий ответ (`tests/Fixtures/Cbr/XML_daily_2025-10-04.xml`,
  запрошен за воскресенье 05.10.2025, ЦБ вернул таблицу за субботу 04.10) и его копия с круглыми курсами
  EUR = 80, USD = 90.1234 (`XML_daily_test_rates.xml`) для примера из задания.

В функциональных и интеграционных тестах работает настоящий `CbrExchangeRateProvider` из контейнера.
Подменяется только HTTP-транспорт: `http_client.mock_response_factory` указывает на
`FakeCbrResponseFactory`, который играет роль сервера ЦБ. Поэтому тесты проверяют поведение
(расчёт, коды ответов, запрос к ЦБ, кеш), а не вызовы методов.
