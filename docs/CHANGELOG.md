# Changelog

## 2026-12-16

Requires PHP 8.4 and Symfony 8. `Lpm` replaces `LpmHttpClient` and talks to the `/api/v1/packages`
endpoints.

### Config

```php
'lens_lpm' => [
    'token' => '%env(LPM_TOKEN)%',
],
```

`token` replaces `username` and `password`. Create one per site on the LPM account page.

### Calls

| `LpmHttpClient` | `Lpm` |
|---|---|
| `list()` | `packages()` |
| `documents()`, `exams()`, `exercises()`, `assessments()` | `packages(PackageType::Document)`, `PackageType::Exam`, … |
| `download($package, $path)`, returns a `File` | `download($package, $path)`, returns the path; `$path` is optional |
| `unpack($file, $directory)` | `extract($zip, $directory)`, throws `Exception\UnsafeArchive` |
| `delete($package)`, returns a `bool` | `delete($package)`, throws on failure |
| `get()`, `request()`, `stream()`, `withOptions()` | none: `Lpm` is not an HTTP client |

New: `types()`, `search()`, `findMany()`, `find()`, `upload()` and `install($package, $directory)`, which
downloads a package, unpacks it and deletes the zip.

### Packages

- Packages are readonly and built through their constructor.
- `Package::$file` is gone.
- `Package::TYPE` is a `PackageType`, not a string; `$package->type()` returns it.
- ITEC locales are language and region: `nl_NL`, not `nl`.

### Errors

A failed request throws `Exception\LpmException` with LPM's message and the HTTP status in `$status`.
A lost connection or a timeout throws Symfony's `TransportExceptionInterface`.
