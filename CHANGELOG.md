# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.0 — 2026-12-27

No API change since 0.8.0: this release starts the SemVer promise.

- **Changed:** requires `rasuvaeff/yii3-filestorage` `^1.0`.

## 0.8.0 — 2026-12-26

The last release with breaking changes before 1.0, together with core 0.11.

- **Changed:** `FileResponseFactory::create()` has no `$inline`: the disposition is `DeliveryOptions::$forceDownload`, which core decides together with the type.
- **Changed:** a stored media type that is not one is served as `application/octet-stream` and as a download, on the proxy as on a presigned URL. The proxy used to strip line breaks out of it, and answered 404 for what the PSR-7 implementation still refused.
- **Changed:** an upload whose body stops before its end answers 400 instead of surfacing as a server error.
- **Changed:** the params key `rasuvaeff/yii3-filestorage-web/action` is gone; nothing read it. Name `FileDownloadAction::class` in the route.
- **Changed:** `composer.json` conflicts with `yiisoft/router` below 4 and from 5 on: `CurrentRoute` is part of the constructor of `FileDownloadAction`, and nothing stopped an install with an incompatible router.
- Adapted to `DerivativeResolverInterface::descriptor(File, string)`.

## 0.7.0 — 2026-11-28

Pre-1.0 review fixes (#24).

- **Changed (BC break, pre-1.0):** requires `rasuvaeff/yii3-filestorage` `^0.10`. This release no longer installs with core 0.9; stay on 0.6.0 for it. Variant tokens on core 0.10 take `rasuvaeff/yii3-filestorage-images` 0.9+.
- **Removed (BC break, pre-1.0):** `Rasuvaeff\Yii3FilestorageWeb\ActiveMediaTypes`. Use core's `Rasuvaeff\Yii3Filestorage\Mime\ActiveMediaTypes` — same constructor, `withExtra()` and `contains()`, one list for the whole family (presigned URLs and `filestorage:check` use it too). Its `DEFAULT` adds JavaScript/ECMAScript and RSS/Atom feeds, which are now forced to attachment as well. `config/di.php` does not bind an `ActiveMediaTypes` key (core does).
- **Fixed:** a variant's conditional request is answered before `DerivativeResolverInterface::stream()`, which may generate the rendition. A `304` for a thumbnail used to cost a store read or a full decode, and a client holding a rendition whose original was gone got a 404 instead of a 304 (review 1.0 #5).
- **Fixed:** `If-Modified-Since` confirms only an inline response. The ETag carries the disposition precisely so a policy change cannot leave a cached `inline` behind, but a date-only revalidation bypassed it: after a group switched to `forceDownload` (or a type was added to `extraActiveMediaTypes`) such a client got a `304` and kept the `inline` copy. An attachment is now always a `200` unless `If-None-Match` matches (review 1.0 #9).
- **Added:** `HmacProxyUrlGenerator::forScope(?string $scopeId)` — a copy that stamps an explicit scope into every token. A link minted outside a request (queued email, job) used to get the provider's null scope and answer 404 for a tenant's file. `config/di.php` binds `HmacProxyUrlGenerator` by class too (the same instance as `ProxyUrlGeneratorInterface`), so a job gets the configured route (review 1.0 #11).
- **Changed:** `FileUploadAction` maps core's `SizeLimitExceededException` marker to `413` instead of a list of classes. `ContentTooLargeException` (an inline-read cap, never thrown by `add()`) is no longer caught.
- Added `.github/CODEOWNERS`.
- **Docs (review 1.0 pass 2, N10):** `forScope()` reaches only code that calls the generator itself; the facades take the unpinned DI generator. README EN/RU, llms.txt and the skill now name the per-facade answer: `Derivatives::withProxyUrls($urls->forScope($tenantId))` (`-images` 0.9+, also for `Srcset::for()`), and for core's `Storage::urlFor()` `$storage->withProxyUrls($urls->forScope($tenantId))` (concrete `Storage`, core 0.10+; `-db`'s `DeduplicatingStorage` 0.4+) or a direct call to the pinned generator.
- **Removed (BC break, pre-1.0):** the `extraActiveMediaTypes` param and `FileDownloadAction`'s `$activeMediaTypes` constructor parameter. The action now reads core's one configured list through `DeliveryPolicyRegistry` (`optionsFor()`, `optionsForVariant()`, `activeMediaTypes()`), so core's `activeMediaTypes.extra` and the PDF opt-out `activeMediaTypes.allowInline` reach the proxy exactly as they reach presigned URLs and `filestorage:check` (review 1.0 pass 2, N13 — closed in code). **Upgrade:** move `'rasuvaeff/yii3-filestorage-web' => ['extraActiveMediaTypes' => [...]]` to `'rasuvaeff/yii3-filestorage' => ['activeMediaTypes' => ['extra' => [...]]]`; a leftover old key is refused at boot with an `InvalidConfigException` naming the new one (ignoring it would serve those types inline). Code constructing the action passes the list to the registry instead: `new DeliveryPolicyRegistry($policies, $list)`. README "Upgrading from 0.6".
- **Security:** any `*/*+xml` type (e.g. `model/vnd.collada+xml`) is an attachment, through core 0.10's `ActiveMediaTypes::contains()` (review 1.0 pass 2, core N8); test case added.

## 0.6.0 — 2026-11-27

- **Changed:** requires `rasuvaeff/yii3-filestorage` `^0.9` (store layouts, two-phase `gc`). This release no longer installs with core 0.8; stay on 0.5.2 for it. Serving variant tokens with core 0.9 takes `rasuvaeff/yii3-filestorage-images` 0.8+. Nothing in this package builds a stored path, so `FlatSiblingLayout` stores need no change here.

## 0.5.2 — 2026-11-27

- Fixed: `config/di.php` now passes the container's `DerivativeResolverInterface` (bound by `rasuvaeff/yii3-filestorage-images`) to `FileDownloadAction`, so variant tokens are served in a stock install instead of answering 404. Without a binding it stays `null` and variant tokens remain 404. `llms.txt` no longer says variant tokens are refused (#21).

## 0.5.1 — 2026-11-27

- Docs: the agent skill says variant tokens are served through `DerivativeResolverInterface` (404 without one), instead of "refused until the images package exists".

## 0.5.0 — 2026-11-27

- **Changed:** requires `rasuvaeff/yii3-filestorage` `^0.8.2`, so the whole family installs on one line of the core. This release no longer installs with core 0.3; stay on 0.4.1 for those.

## 0.4.1 — 2026-11-23

- Require `yiisoft/validator` ^2.6.2 for the fix to [GHSA-c4w6-v59v-38v5](https://github.com/yiisoft/validator/security/advisories/GHSA-c4w6-v59v-38v5).

- Mutation testing now counts uncovered code (`--with-uncovered`, template mutator settings): overall MSI 91% before, 94.2% after, against `minMsi` 93. Added tests for `FileRule::getOptions()`, `FileRuleHandler` (whitelisted type accepted, foreign rule refused), `FileUploadAction` empty group/key refusals, a rendition without bytes answering 404, and a `Range` request without `If-Range`. The only src change is the missing `@api` tag on `FileRule` and `FileRuleHandler` (docblock only).

## 0.4.0 — 2026-10-28

- `Action\FileUploadAction`: the upload half M4 promised — one uploaded file
  per request through `Storage::add()`, with honest statuses (413/415/400/500)
  from the typed policy exceptions introduced in core 0.3.0. #12
- `Validation\FileRule` + `FileRuleHandler`: the same checks as a
  `yiisoft/validator` rule (new dependency), for form-level validation.
- Requires `rasuvaeff/yii3-filestorage: ^0.3` and `yiisoft/validator: ^2.1`.

## 0.3.0 — 2026-10-28

- Variant tokens are served: `FileDownloadAction` takes the core's
  `DerivativeResolverInterface` as an optional last constructor parameter
  (bound by installing `rasuvaeff/yii3-filestorage-images`) and resolves a
  rendition with its authoritative media type and extension. #9
- `Url\HmacProxyUrlGenerator::variantUrl()`: the signed proxy URL for a
  rendition — the variant is inside the payload's HMAC. #9
- `Http\FileResponseFactory::create()` accepts a nullable store: a rendition
  stream has no store range primitive, so ranges come from the body when it is
  seekable. #9

## 0.2.0 — 2026-10-17

- `FileDownloadAction` reads the download token from `yiisoft/router`'s
  `CurrentRoute` when the request attribute is absent. That router never
  copies its arguments into request attributes, so the route recipe in the
  README answered 404 to *every* download — valid token or not — in an
  application without a middleware that copies them. The attribute stays the
  first source and wins when both are present; `yiisoft/router` is a `suggest`
  (optional) dependency, and a container without it resolves the new nullable
  `currentRoute` parameter to null. Fixes #5.
- Wire `AddNameToLiteralArgumentRector` into `rector.php`. The rule shipped in
  `require-dev` from the first release but was never listed in the config, so it
  had never run. Enabling it names the `strict` flag of the `in_array()` call in
  `ActiveMediaTypes`. Internal only — no behaviour or public API change.

## 0.1.0 — 2026-08-10

First release. Tracks `rasuvaeff/yii3-filestorage` `0.x`: the API settles
together with core's while the family is built out. `ScopedFileResolverInterface`
comes from `rasuvaeff/yii3-filestorage-db`, which this package needs and does
not provide.

- `Url\HmacProxyUrlGenerator`, binding the `ProxyUrlGeneratorInterface` core
  declares and leaves unbound: a signed, expiring URL for a store that cannot
  hand out one of its own, with the tenant scope stamped in at minting time.
- `Action\FileDownloadAction`: token verification, scope-matched resolution,
  conditional GET answered before the store is opened, delivery policy applied,
  and active content forced to an attachment with `nosniff`. The media type is
  normalized once — `Http\MediaType` — before the active-content lookup, the
  validator and the header, so a stored `text/ht\r\nml` cannot miss the list and
  still reach the client as `text/html`, inline.
- `Http\FileResponseFactory` and `Http\ByteRange`: single byte ranges, `206`,
  `416`, `Accept-Ranges`, taking the window from the *store* when it has a
  range primitive and from the stream when it is seekable.
- `ActiveMediaTypes`: the list a delivery policy is not allowed to override.
- Dropped the empty `params['yiisoft/yii-console']['commands']` this package
  declared. It shipped no commands, so the key bought nothing and cost a third
  vendor package claiming a top-level `params` key that `yiisoft/config` accepts
  only because a Yii3 runner merges `params` recursively. Found by the
  four-package merge harness (`bin/config-merge-harness` in the monorepo), which
  reports the duplicate the moment that recursion is not there.
