# rasuvaeff/yii3-filestorage-web

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/yii3-filestorage-web/v)](https://packagist.org/packages/rasuvaeff/yii3-filestorage-web)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/yii3-filestorage-web/downloads)](https://packagist.org/packages/rasuvaeff/yii3-filestorage-web)
[![Build](https://github.com/rasuvaeff/yii3-filestorage-web/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/yii3-filestorage-web/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/yii3-filestorage-web/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/yii3-filestorage-web/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/yii3-filestorage-web/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/yii3-filestorage-web/php)](https://packagist.org/packages/rasuvaeff/yii3-filestorage-web)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)
[English version](README.md)

HTTP-половина [`rasuvaeff/yii3-filestorage`](https://github.com/rasuvaeff/yii3-filestorage):
подписанные URL для файлов, которые объектное хранилище не может отдать само, и
экшен, отдающий их без всех тех способов, которыми это обычно ломается.

> Используете AI-ассистента? [llms.txt](llms.txt) — компактный справочник по API, который можно отдать модели.
> Проекты с Composer-плагином [llm/skills](https://github.com/roxblnfk/skills) получают skill пакета в `.agents/skills/` автоматически при установке.

**Стабильно: SemVer с 1.0.** Помеченное `@api` меняется несовместимо только в
мажорной версии.

## Требования

- PHP 8.3+
- `rasuvaeff/yii3-filestorage` ^1.0 плюс backend хранилища
- `rasuvaeff/yii3-filestorage-db` — ради `ScopedFileResolverInterface`, который
  нужен этому пакету и которого он не предоставляет
- `yiisoft/http` ^1.2, реализация PSR-17 и PSR-20-часы

## Установка

```bash
composer require rasuvaeff/yii3-filestorage-web
```

```php
// config/common/params.php
return [
    'rasuvaeff/yii3-filestorage-web' => [
        'route' => '/files/{token}',
        'tokenAttribute' => 'token',
        'cacheControl' => 'private, max-age=3600',
        'signingKeys' => [
            'active' => '2026-08',
            'keys' => ['2026-08' => $_ENV['FILESTORAGE_SIGNING_KEY']],
        ],
    ],
    // Активный контент (всегда вложение) — один список ядра: его читают и
    // прокси, и presigned-URL S3 (yii3-filestorage-flysystem 0.5+), и
    // filestorage:check — один и тот же настроенный экземпляр.
    'rasuvaeff/yii3-filestorage' => [
        'activeMediaTypes' => [
            'extra' => [],        // добавляемые типы, например 'model/vnd.usdz+zip'
            'allowInline' => [],  // plugin-типы, которые inline-группа может показать, например 'application/pdf'
        ],
    ],
];
```

```php
// config/common/routes.php
use Rasuvaeff\Yii3FilestorageWeb\Action\FileDownloadAction;
use Yiisoft\Router\Route;

return [
    Route::get('/files/{token}')->action(FileDownloadAction::class)->name('file/download'),
];
```

Держите маршрут и параметр `route` в согласии: первый — то, что матчит роутер,
второй — то, что попадает в каждый URL. Ключ: `php -r "echo
bin2hex(random_bytes(32));"`; короче 32 байт отклоняется.

Экшен читает токен из атрибута запроса с именем из `tokenAttribute`, а при его
отсутствии — из аргумента роута с тем же именем в `CurrentRoute` пакета
`yiisoft/router`: тот никогда не копирует аргументы роута в запрос, и без
этого fallback сам рецепт выше отвечал 404 на каждое скачивание. Когда
источника два, выигрывает атрибут запроса — стек, который выставляет атрибуты
сам (другой роутер, копирующий middleware), продолжает работать. (Форма
`->action(FileDownloadAction::class)` требует `yiisoft/middleware-dispatcher`
5.2+, который резолвится в любом актуальном приложении на `yiisoft/router`.)

Это вся проводка. `Storage::urlFor()` начинает возвращать подписанные URL для
приватных хранилищ сразу после установки пакета — ядро объявляет
`ProxyUrlGeneratorInterface` опциональным и оставляет его несвязанным именно
для этого.

## Что гарантирует экшен

| Правило | Почему |
|---|---|
| **Всё, что не сработало, — 404**: плохая подпись, истёкший токен, чужой scope, пропавшие байты | 403 подтверждает, что id существует. Непрозрачный токен нужен ровно затем, чтобы этого не произошло |
| **Scope берётся из токена, а не из запроса** | Подписанный URL сознательно отдаётся без сессии. Тенант едет внутри HMAC и сверяется вторым предикатом, поэтому утёкший id в чужом тенанте не резолвится |
| **Условные запросы отвечаются до открытия хранилища** | `304` стоит одного чтения метаданных — и для производной тоже: ради ответа её никогда не генерируют. Заодно клиент с актуальной копией получит `304` даже если сам объект уже исчез |
| **`If-Modified-Since` подтверждает только inline-ответ** | Валидатор включает disposition, чтобы смена политики не оставила закэшированный `inline`; дата ничего такого не несёт. Клиент, перепроверяющий вложение только по дате, получает `200`, а не `304`, который сохранил бы старую `inline`-копию. `If-None-Match` работает в обоих случаях |
| **Активный контент — вложение, что бы ни говорила политика** | HTML, SVG, XML, JavaScript, ленты и подобное, отданное inline с вашего origin, — это stored XSS. Список — настроенный `Mime\ActiveMediaTypes` ядра, один экземпляр на всё семейство (тот же, что у подписанных ссылок и `filestorage:check`): ваш `activeMediaTypes.extra` добавлен, `allowInline` (PDF) убран; любой `*/*+xml` в нём есть. Экшен берёт его из `DeliveryPolicyRegistry`, а не из собственного списка. `nosniff` не даёт браузеру найти его там, где media type утверждает обратное |
| **Тип и disposition приходят из ядра вместе** | `DeliveryOptions` несёт тип, пригодный для заголовка, и говорит, скачивание ли это. Сохранённое значение, которое не является медиатипом (`text/ht\r\nml`), в него не вычищается: это непрозрачное скачивание. Второго решения в этом пакете нет, поэтому они не разойдутся |
| **Токен, выписанный на variant, не получает оригинал** | Variant внутри подписи, поэтому URL превью нельзя переиграть на полноразмерный файл |

## Загрузка

`Action\FileUploadAction` — вторая половина: принимает один загруженный файл
на запрос и проводит его через фасад.

```php
->routes(
    Route::post('/avatars')
        ->action(fn (FileUploadAction $action) => $action)  // группа приходит из проводки
)
```

```php
// config/common/di/avatars.php
FileUploadAction::class => static fn (StorageInterface $storage, ...) =>
    new FileUploadAction($storage, ..., groupName: 'avatars'),
```

Один файл на запрос — осознанно: у ядра нет `addMany()`, потому что он не
может быть атомарным, а экшен, наполовину принявший мультизагрузку, врёт
клиенту о том, что произошло. Мультизагрузка — это несколько запросов.

Статусы честные:

| Исход | Статус |
|---|---|
| Сохранено | `201` + JSON (`id`, `originalName`, `size`, `mimeType`) |
| Превышен лимит размера группы, spool-кап или собственные лимиты PHP — всё, что несёт `SizeLimitExceededException` ядра | `413` |
| Media type, который группа не принимает | `415` |
| Остальное, что клиент прислал не так (нет ключа, массив вместо файла, обрыв загрузки, тело, оборванное до конца, прочие нарушения политики) | `400` |
| Ошибки загрузки PHP, которые клиент чинить не может (нет/недоступен tmp-каталог) | `500` |

`Validation\FileRule` (+ его хендлер) делает те же проверки на уровне формы —
для потребителей `yiisoft/validator`: вердикт PHP о загрузке, лимит размера и
клиентский media type. Он отвечает «примет ли группа хранения такой файл» до
чтения байтов, чтобы ошибка легла рядом с полем — авторитетные проверки всё
равно идут в `Storage::add()`: клиентский `Content-Type` — подсказка, а не
факт.

## Отдача производных (variant-токены)

`Derivatives::urlFor()` из `rasuvaeff/yii3-filestorage-images` выпускает
variant-токены по той же причине, что и ядро для оригиналов. Этот пакет их
отдаёт: установите `-images` (0.11+), и контракт
`DerivativeResolverInterface` из ядра получит реализацию (сам фасад
`Derivatives`), которую экшен подхватывает как опциональную зависимость —
проводки помимо установки двух пакетов не нужно.

Variant-токен разрешается как любой другой: файл ищется в scope токена,
резолвер генерирует рендер при первом запросе (лениво — первую отдачу
оплачивает генерация, дальше только чтение), а ответ собирается из
авторитетного media type и расширения самого рендера — WebP-превью
`photo.jpg` скачивается как `photo.webp`. Условные запросы работают против
валидатора самого рендера: `(id, updatedAt)` оригинала, физическое имя рендера
(подъём версии пресета инвалидирует кэши), решение о доставке и тип. Он
строится из одного пресета, поэтому `304` отвечается до чтения или генерации
рендера. Ranges:
у рендера нет store-примитива для диапазонов, поэтому они отдаются из тела,
когда оно seekable — локально сгенерированный рендер таким и является, — и не
рекламируются иначе.

Что не разрешается — остаётся 404, как и всё прочее: резолвер не привязан
(пакет `-images` не установлен), пресет не сконфигурирован, байты пропали,
генерация упала. И оригинал вместо варианта не подставляется никогда —
variant внутри подписи именно для того, чтобы этого нельзя было сделать.

## Диапазоны (Range)

Объявляются и отдаются тогда, когда диапазон реально дёшев, а это вопрос про
*хранилище*:

| Хранилище | Результат |
|---|---|
| Реализует `RangeReadableStoreInterface` | У хранилища запрашивается окно — одно ranged-чтение |
| Не реализует, но тело seekable и сообщает свой размер (локальный файл) | Окно через seek |
| Ни то ни другое: нет range-примитива, а тело forward-only или неизвестной длины | Никакого `Accept-Ranges`, а `Range`-запрос получает корректный полный `200` |

Последняя строка — это то, что сегодня отдаёт `readStream()` объектного
хранилища, поэтому туда попадает группа на S3 или Flysystem. Но проверяются
именно две возможности, а не разновидность хранилища.

Только одиночные диапазоны: `206`, `Content-Range`, `Content-Length` и `416` с
`bytes */size` для запроса за пределами файла. Multi-range получает
представление целиком — RFC 9110 это разрешает. `If-Range` учитывается, поэтому
возобновление загрузки изменившегося файла начинается заново, а не склеивает два
файла.

Для S3 лучший ответ — presigned URL: Range по нему обрабатывает сам S3. Решение
принимает политика доставки — `urlFor()` возвращает presigned URL, если политика
разрешает его выдавать и хранилище способно выдать URL, который эту политику
соблюдает (нужную диспозицию и `Content-Type`); иначе остаётся подписанный
proxy-URL этого пакета.

> **Почему не `yiisoft/response-download`?** Он был рассмотрен. В master-ветке
> он покрывает большую часть половины с ответом, включая Range, — но ничего из
> этого нет в выпущенном `1.1.0`, чей `sendStreamAsFile()` делает два заголовка
> и тело. Собственная реализация к тому же позволяет брать диапазон у
> *хранилища*, чего фабрика, получившая только поток, не может. Стоит вернуться
> к вопросу, когда выйдет релиз с `processRange()`.

## Ссылки, выпущенные вне запроса

Scope в токене — тот, что вернул `FileScopeProviderInterface` в момент выпуска
ссылки. В письме из очереди или в задаче отчёта текущего тенанта обычно нет:
провайдер отвечает `null`, токен получается «без scope», и скачивание ищет файл
тенанта под `scope IS NULL` — 404 во входящих у получателя. Утечки нет, но
ссылка мертва. `File` свой scope не несёт, поэтому генератор не может взять его
из файла. Назовите тенанта явно:

```php
use Rasuvaeff\Yii3FilestorageWeb\Url\HmacProxyUrlGenerator;

final readonly class SendInvoiceEmail
{
    public function __construct(private HmacProxyUrlGenerator $urls) {}

    public function run(File $invoice, string $tenantId): void
    {
        $url = $this->urls->forScope($tenantId)->url($invoice, new DateTimeImmutable('+7 days'));
        // ...
    }
}
```

`forScope()` возвращает копию, которая вписывает заданный scope в каждый токен
и не спрашивает провайдер; `forScope(null)` — явная ссылка «без scope» для
файла, сохранённого без scope. Генератор привязан и по классу, и по
`ProxyUrlGeneratorInterface`, так что задача получает настроенный маршрут.

`forScope()` доходит только до кода, который сам вызывает генератор. Фасады
берут `ProxyUrlGeneratorInterface` из контейнера, без закреплённого scope:

| Фасад | Ссылка с закреплённым scope вне запроса |
|---|---|
| `Derivatives::urlFor()`, `Srcset::for()` (`yii3-filestorage-images` 0.9+) | `$derivatives->withProxyUrls($this->urls->forScope($tenantId))` — тот же фасад, выпускающий ссылки через закреплённый генератор; этот фасад и передавайте в `Srcset::for()` |
| `Storage::urlFor()` ядра | `$storage->withProxyUrls($this->urls->forScope($tenantId))->urlFor($file)` — у любого фасада, реализующего `Url\ProxyUrlAwareStorageInterface` ядра: `Storage`, `DeduplicatingStorage` из `-db`, `ImageMetadataStorage` из `-images`, в том числе вложенных друг в друга; или вызывайте закреплённый генератор напрямую, как выше |

Альтернатива — войти в контекст тенанта внутри задачи, чтобы провайдер его
вернул; тогда все фасады работают без изменений.

## Переход с 0.6

0.7.0 ломает две вещи, обе про список активных типов (минор до 1.0):

| 0.6 | 0.7 |
|---|---|
| `'rasuvaeff/yii3-filestorage-web' => ['extraActiveMediaTypes' => [...]]` | `'rasuvaeff/yii3-filestorage' => ['activeMediaTypes' => ['extra' => [...]]]`. Старый ключ при загрузке **отвергается** (`InvalidConfigException` с именем нового), а не игнорируется: игнорирование отдало бы перечисленные в нём типы inline |
| `new FileDownloadAction(..., activeMediaTypes: $list)` | Такого параметра нет: список передаётся реестру, `new DeliveryPolicyRegistry($policies, $list)` (DI ядра делает это из params) |
| PDF всегда вложение | По-прежнему по умолчанию; `activeMediaTypes.allowInline: ['application/pdf']` позволяет inline-группе его показывать — и в прокси, и в presigned-URL |

## Ротация ключей

Идентификатор ключа входит в подписанный конверт, поэтому ротация не ломает
URL, уже лежащие в почтовых ящиках:

```php
'signingKeys' => [
    'active' => '2026-09',                    // подписывает начиная с этого момента
    'keys' => [
        '2026-09' => $_ENV['FILESTORAGE_SIGNING_KEY'],
        '2026-08' => $_ENV['FILESTORAGE_SIGNING_KEY_PREVIOUS'],  // всё ещё проверяет
    ],
],
```

Держите старый ключ хотя бы столько, сколько живёт самый долгий выписываемый
TTL, потом убирайте.

## Примеры

Исполняемые и самодостаточные — см. [`examples/`](examples/). Сервер не нужен.

## Разработка

PHP и Composer на хосте нет — всё через Docker.

```bash
make build
make cs-fix
make mutation
make release-check
```

## Лицензия

BSD-3-Clause. См. [LICENSE.md](LICENSE.md).
