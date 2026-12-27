# rasuvaeff/yii3-filestorage-web

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/yii3-filestorage-web/v)](https://packagist.org/packages/rasuvaeff/yii3-filestorage-web)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/yii3-filestorage-web/downloads)](https://packagist.org/packages/rasuvaeff/yii3-filestorage-web)
[![Build](https://github.com/rasuvaeff/yii3-filestorage-web/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/yii3-filestorage-web/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/yii3-filestorage-web/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/yii3-filestorage-web/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/yii3-filestorage-web/actions/workflows/static-analysis.yml)
[![PHP](https://img.shields.io/packagist/dependency-v/rasuvaeff/yii3-filestorage-web/php)](https://packagist.org/packages/rasuvaeff/yii3-filestorage-web)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)
[Русская версия](README.ru.md)

The HTTP half of [`rasuvaeff/yii3-filestorage`](https://github.com/rasuvaeff/yii3-filestorage):
signed download URLs for files an object store cannot hand out itself, and an
action that serves them without any of the ways this usually goes wrong.

> Using an AI coding assistant? [llms.txt](llms.txt) contains a compact API reference you can share with the model.
> Projects using the [llm/skills](https://github.com/roxblnfk/skills) Composer plugin also get this package's agent skill synced into `.agents/skills/` automatically on install.

**Stable: SemVer from 1.0.** What is marked `@api` changes incompatibly only in a
major version.

## Requirements

- PHP 8.3+
- `rasuvaeff/yii3-filestorage` ^1.0, plus a store backend
- `rasuvaeff/yii3-filestorage-db` — for `ScopedFileResolverInterface`, which
  this package needs and does not provide
- `yiisoft/http` ^1.2, a PSR-17 implementation and a PSR-20 clock

## Installation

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
    // Active content (forced to attachment) is core's one list: the proxy,
    // presigned S3 URLs (yii3-filestorage-flysystem 0.5+) and
    // filestorage:check all read this same configured instance.
    'rasuvaeff/yii3-filestorage' => [
        'activeMediaTypes' => [
            'extra' => [],        // types to add, e.g. 'model/vnd.usdz+zip'
            'allowInline' => [],  // plugin types an inline group may show, e.g. 'application/pdf'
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

Keep the route and the `route` param in step — one is what the router matches,
the other is what goes into every URL. Generate a key with
`php -r "echo bin2hex(random_bytes(32));"`; anything under 32 bytes is refused.

The action reads the token from a request attribute named by `tokenAttribute`
and falls back to the route argument of the same name in `yiisoft/router`'s
`CurrentRoute` — that router never copies its arguments into the request, and
without the fallback this exact recipe answered 404 to every download. When
both sources are present the request attribute wins, so a stack that sets
attributes itself — another router, a copy-middleware — keeps working. (The
`->action(FileDownloadAction::class)` form needs `yiisoft/middleware-dispatcher`
5.2+, which every current `yiisoft/router` application resolves.)

That is all the wiring. `Storage::urlFor()` starts returning signed URLs for
private stores the moment this package is installed, because core declares
`ProxyUrlGeneratorInterface` optional and leaves it unbound for exactly this.

## What the action guarantees

| Rule | Why |
|---|---|
| **Everything that fails is a 404** — bad signature, expired token, wrong scope, missing bytes | A 403 confirms the id exists. An opaque token exists so that it cannot |
| **The scope comes from the token, never the request** | A signed URL is served without a session on purpose. The tenant travels inside the HMAC and is matched as a second predicate, so a leaked id resolves to nothing in another tenant |
| **Conditional requests are answered before the store is opened** | A `304` costs one metadata read — for a rendition too: it is never generated to answer one. It also means a client with a current copy still gets `304` when the object itself has gone |
| **`If-Modified-Since` confirms only an inline response** | The validator carries the disposition so a policy change cannot leave a cached `inline` behind; a date carries nothing of the kind. A client revalidating an attachment by date alone gets a `200`, never a `304` that would keep an old `inline` copy. `If-None-Match` works for both |
| **Active content is an attachment whatever the policy says** | HTML, SVG, XML, JavaScript, feeds and friends served inline from your origin are stored XSS. The list is core's configured `Mime\ActiveMediaTypes` — one instance for the whole family, the same one presigned URLs and `filestorage:check` use — with your `activeMediaTypes.extra` added and `allowInline` (PDF) taken out; any `*/*+xml` type is on it. The action reads it from the `DeliveryPolicyRegistry`, never from a list of its own. `nosniff` stops a browser from finding one where the media type says there is none |
| **The type and the disposition come from core together** | `DeliveryOptions` carries a type fit for a header and says whether the file is a download. A stored value that is not a media type (`text/ht\r\nml`) is not cleaned into one: it is an opaque download. This package has no second say, so the two cannot disagree |
| **A token minted for a variant is not served the original** | The variant is inside the signature so a thumbnail URL cannot be replayed for the full-resolution file |

## Uploading

`Action\FileUploadAction` is the other half — it accepts one uploaded file per
request and stores it through the facade:

```php
->routes(
    Route::post('/avatars')
        ->action(fn (FileUploadAction $action) => $action)  // group comes from wiring
)
```

```php
// config/common/di/avatars.php
FileUploadAction::class => static fn (StorageInterface $storage, ...) =>
    new FileUploadAction($storage, ..., groupName: 'avatars'),
```

One file per request on purpose: core has no `addMany()` because it cannot be
atomic, and an action that half-succeeds a multi-upload hands the client a lie
about what happened. Multi-file intake is several requests.

The statuses are the honest ones:

| Outcome | Status |
|---|---|
| Stored | `201` + JSON (`id`, `originalName`, `size`, `mimeType`) |
| Over the group's size limit, the spool cap, or PHP's own size limits — anything carrying core's `SizeLimitExceededException` | `413` |
| A media type the group does not accept | `415` |
| Anything else the client sent wrong (missing key, multi-upload array, partial upload, a body that stops before its end, other policy violations) | `400` |
| PHP upload errors no client can fix (missing/unwritable tmp dir) | `500` |

`Validation\FileRule` (+ its handler) does the same checks at form level, for
consumers using `yiisoft/validator`: the PHP upload verdict, the size limit
and the client-declared media type. It answers "would the storage group accept
this" before any byte is read, so the error lands next to the field — the
authoritative checks still run in `Storage::add()`, because a client's
`Content-Type` is a hint, not a fact.

## Serving renditions (variant tokens)

`Derivatives::urlFor()` in `rasuvaeff/yii3-filestorage-images` mints variant
tokens for the same private-store reason the core mints original ones. This
package serves them: install `-images` (0.11+) and the core's
`DerivativeResolverInterface` contract gets an implementation (`Derivatives`
itself), which the action picks up as an optional dependency — the wiring needs
nothing beyond installing both packages.

A variant token is resolved like any other: the file is looked up in the
token's scope, the resolver generates the rendition on first request (lazy —
the first client pays the generation, every later one is a read) and the
response is built from the rendition's own authoritative media type and
extension — a WebP thumbnail of `photo.jpg` downloads as `photo.webp`.
Conditional requests work against a validator of the rendition's own: the
original's `(id, updatedAt)`, the physical rendition name (so bumping a preset
version invalidates caches), the delivery decision and the type. It is built
from the preset alone, so a `304` is answered before the rendition is read or
generated. Ranges: a
rendition stream has no store range primitive, so ranges are served from the
body when it is seekable — a locally generated rendition is — and not
advertised otherwise.

What cannot resolve stays a 404, the same as everything else: no resolver
bound (the `-images` package is absent), an unknown preset, missing bytes, a
generation failure. And the original is never substituted for a variant — the
variant is inside the signature precisely so it cannot be.

## Ranges

Advertised and served when the range can actually be cheap, which is a question
about the *store*:

| Store | Result |
|---|---|
| Implements `RangeReadableStoreInterface` | The store is asked for the window — one ranged read |
| Does not, but the body is seekable and reports its size (a local file) | Windowed with a seek |
| Neither: no range primitive, and a body that is forward-only or of unknown size | No `Accept-Ranges`, and a `Range` request gets a correct full `200` |

The last row is what an object store's `readStream()` gives today, so that is
where an S3 or Flysystem-backed group lands — but it is the two capabilities
that are checked, never the kind of store.

Single ranges only: `206`, `Content-Range`, `Content-Length`, and `416` with
`bytes */size` for a request past the end. A multi-range request gets the whole
representation, which RFC 9110 permits. `If-Range` is honoured, so a resumed
download of a file that changed restarts instead of splicing two files together.

For S3 the better answer is a presigned URL: S3 serves ranges on it natively.
The delivery policy decides — `urlFor()` returns the presigned URL when the
policy allows one *and* the store can encode that policy into it (the
disposition and content type it demands); otherwise the signed proxy URL this
package mints stands in.

> **Why not `yiisoft/response-download`?** It was evaluated. Its master branch
> covers most of the response half, including ranges — but none of that is in
> the released `1.1.0`, whose `sendStreamAsFile()` produces two headers and a
> body. Writing it here also lets the range come from the *store*, which a
> factory handed only a stream cannot do. Worth revisiting when it tags a
> release with `processRange()`.

## Links minted outside a request

The scope a token carries is the one `FileScopeProviderInterface` reports when
the link is minted. A queued email or a report job usually has no current
tenant: the provider answers `null`, the token says "unscoped", and the
download looks the tenant's file up under `scope IS NULL` — a 404 in the
recipient's inbox. Nothing leaks, but the link is dead. `File` does not carry
its scope, so the generator cannot take it from the file. Name the tenant:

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

`forScope()` returns a copy that stamps the given scope into every token and
ignores the provider; `forScope(null)` is an explicit "unscoped" link for a file
stored without a scope. The generator is bound by class as well as by
`ProxyUrlGeneratorInterface`, so the job gets the configured route.

`forScope()` reaches only code that calls the generator itself. The facades
take `ProxyUrlGeneratorInterface` from the container, unpinned:

| Facade | Scope-pinned link outside a request |
|---|---|
| `Derivatives::urlFor()`, `Srcset::for()` (`yii3-filestorage-images` 0.9+) | `$derivatives->withProxyUrls($this->urls->forScope($tenantId))` — the same facade minting through the pinned generator; pass that facade to `Srcset::for()` |
| core `Storage::urlFor()` | `$storage->withProxyUrls($this->urls->forScope($tenantId))->urlFor($file)` — on any facade that implements core's `Url\ProxyUrlAwareStorageInterface`: `Storage`, `-db`'s `DeduplicatingStorage`, `-images`' `ImageMetadataStorage`, stacked or not; or call the pinned generator directly, as above |

The alternative is entering the tenant's context in the job so the provider
answers it — then every facade works unchanged.

## Upgrading from 0.6

0.7.0 breaks two things, both about the active-type list (pre-1.0 minor):

| 0.6 | 0.7 |
|---|---|
| `'rasuvaeff/yii3-filestorage-web' => ['extraActiveMediaTypes' => [...]]` | `'rasuvaeff/yii3-filestorage' => ['activeMediaTypes' => ['extra' => [...]]]`. The old key is **refused** at boot (`InvalidConfigException` naming the new one) rather than ignored: ignoring it would serve the types it named inline |
| `new FileDownloadAction(..., activeMediaTypes: $list)` | No such parameter: pass the list to the registry, `new DeliveryPolicyRegistry($policies, $list)` (core's DI does this from params) |
| PDF always an attachment | Still the default; `activeMediaTypes.allowInline: ['application/pdf']` lets an inline group show it — on the proxy and on presigned URLs alike |

## Key rotation

The key id is part of the signed envelope, so rotation does not break URLs
already in inboxes:

```php
'signingKeys' => [
    'active' => '2026-09',                    // signs from now on
    'keys' => [
        '2026-09' => $_ENV['FILESTORAGE_SIGNING_KEY'],
        '2026-08' => $_ENV['FILESTORAGE_SIGNING_KEY_PREVIOUS'],  // still verifies
    ],
],
```

Keep the old key for at least the longest TTL you mint, then drop it.

## Examples

Runnable and self-contained — see [`examples/`](examples/). No server needed.

## Development

No PHP or Composer on the host; everything runs in Docker.

```bash
make build
make cs-fix
make mutation
make release-check
```

## License

BSD-3-Clause. See [LICENSE.md](LICENSE.md).
