# lensmedia/symfony-lpm

Client for the Lens Package Manager API (`/api/v1`). The API itself is documented in the LPM
repository under `docs/api/`. Changes per release are in the [changelog](docs/CHANGELOG.md).

## Setup

```php
// config/bundles.php
Lens\Bundle\LpmBundle\LensLpmBundle::class => ['all' => true],
```

```php
// config/packages/lens_lpm.php
return App::config([
    'lens_lpm' => [
        'token' => '%env(LPM_TOKEN)%',
    ],
]);
```

| Option | Default | |
|---|---|---|
| `token` | required | An LPM access token (`lpm_` and 64 hexadecimal characters), one per site, created on the LPM account page. Surrounding whitespace is ignored; anything else throws an `LpmException` without the value in it |
| `root` | `https://lpm.lensmedia.nl/api/v1/` | The API root, with or without a trailing slash |
| `timeout` | `10` | Seconds to wait for a response to start |
| `max_duration` | `300` | Seconds a request, a download included, may take |

## Usage

Inject `Lens\Bundle\LpmBundle\Lpm`.

| Method | Returns | |
|---|---|---|
| `types()` | `list<PackageType>` | The package types |
| `packages(?PackageType $type, array $filter)` | `array<string, Package>` | List packages, filters in the query |
| `search(?PackageType $type, array $filter)` | `array<string, Package>` | The same, filters in the body: for long filters such as many IDs |
| `findMany(array $ids)` | `array<string, Package>` | The packages with these IDs, through `search()` |
| `find(Package\|Uuid\|string $id)` | `?Package` | One package, `null` when LPM does not know it |
| `download(Package\|Uuid\|string $id, ?string $path)` | `string` | Writes the zip to `$path`, or a temporary file, and returns that path |
| `extract(string $zip, string $directory, int $maxBytes)` | | Unpacks a zip. Refuses paths outside the directory and more than `$maxBytes` unpacked (512 MB by default) |
| `install(Package\|Uuid\|string $id, string $directory, int $maxBytes)` | | Downloads a package, unpacks it like `extract()` and deletes the zip, also on failure |
| `upload(string $zip)` | `Package` | Uploads a package zip. Providers only |
| `delete(Package\|Uuid\|string $id)` | | Deletes a package. Providers only, and only their own uploads |

Lists are keyed by package ID. A filter matches a package field by its camelCase name; a list
matches any of its values:

```php
$exams = $lpm->packages(PackageType::Exam, ['course' => 'B', 'locale' => ['nl_NL', 'en_GB']]);
$known = $lpm->findMany($ids);

$lpm->install($exam, $directory);
```

`types()` and the lists leave out package types this version of the bundle does not know; `find()` and
`upload()` throw an `LpmException` for them.

Install into a new directory: on failure `install()` removes a directory it created, and leaves an
existing one as it is, possibly with part of the package in it.

After `download()` and `extract()`, delete the zip yourself.

Download a package each time it is used rather than keeping a copy indefinitely: downloads are how
LPM sees which packages are still in use.

## Packages

Read-only objects built from the API response. `$package->type()` returns its `PackageType`.

| Class | Fields |
|---|---|
| `Package\Package` | `id` (`Uuid`), `filesize`, `modifiedAt` |
| `Package\Document` | `name`, `title`, `theme` |
| `Package\Itec\Exam`, `Exercise`, `Assessment` | `originalId`, `title`, `locale` (`nl_NL`), `course`, `features` (`Package\Itec\Features`), `topics` and `levels` (label => description), `parts` |

## Errors

A failed request throws `Exception\LpmException`, with LPM's message and the HTTP status in
`$status`. A lost connection or a timeout throws Symfony's
`Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface`, a successful response that is not
JSON its `DecodingExceptionInterface`.

`extract()` and `install()` throw `Exception\UnsafeArchive` for a zip they refuse or cannot unpack.
`install()` also throws it for a damaged package: it checks every unpacked file against its checksum
in the zip, `extract()` does not.

## Tests

```
composer install
vendor/bin/phpunit
```
