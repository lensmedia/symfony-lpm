<?php

declare(strict_types=1);

namespace Lens\Bundle\LpmBundle;

use Lens\Bundle\LpmBundle\Exception\LpmException;
use Lens\Bundle\LpmBundle\Exception\UnsafeArchive;
use Lens\Bundle\LpmBundle\Package\Package;
use SensitiveParameter;
use SensitiveParameterValue;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Throwable;
use ZipArchive;

readonly class Lpm
{
    public const int MAX_EXTRACTED_BYTES = 512 * 1024 * 1024;

    private string $root;

    private SensitiveParameterValue $token;

    /**
     * @throws LpmException
     */
    public function __construct(
        private HttpClientInterface $lpmClient,
        string $root,
        #[SensitiveParameter] string $token,
    ) {
        $this->root = rtrim(trim($root), '/').'/';

        $token = trim($token);
        if (1 !== preg_match('/^lpm_[0-9a-f]{64}$/', $token)) {
            throw new LpmException('The LPM token is not an access token: it is "lpm_" followed by 64 hexadecimal characters.');
        }

        $this->token = new SensitiveParameterValue($token);
    }

    /**
     * @return list<PackageType>
     *
     * @throws LpmException
     * @throws TransportExceptionInterface
     * @throws DecodingExceptionInterface
     */
    public function types(): array
    {
        return array_values(array_filter(array_map(PackageType::tryFrom(...), $this->json('GET', 'types')['types'])));
    }

    /**
     * @param array<string, scalar|Uuid|list<scalar|Uuid>> $filter
     *
     * @return array<string, Package>
     *
     * @throws LpmException
     * @throws TransportExceptionInterface
     * @throws DecodingExceptionInterface
     */
    public function packages(?PackageType $type = null, array $filter = []): array
    {
        return $this->items($this->json('GET', 'packages', ['query' => ['filter' => self::filter($type, $filter)]]));
    }

    /**
     * @param array<string, scalar|Uuid|list<scalar|Uuid>> $filter
     *
     * @return array<string, Package>
     *
     * @throws LpmException
     * @throws TransportExceptionInterface
     * @throws DecodingExceptionInterface
     */
    public function search(?PackageType $type = null, array $filter = []): array
    {
        return $this->items($this->json('POST', 'packages/search', ['json' => ['filter' => self::filter($type, $filter)]]));
    }

    /**
     * @param list<Uuid|string> $ids
     *
     * @return array<string, Package>
     *
     * @throws LpmException
     * @throws TransportExceptionInterface
     * @throws DecodingExceptionInterface
     */
    public function findMany(array $ids): array
    {
        return [] === $ids ? [] : $this->search(filter: ['id' => $ids]);
    }

    /**
     * @throws LpmException
     * @throws TransportExceptionInterface
     * @throws DecodingExceptionInterface
     */
    public function find(Package|Uuid|string $package): ?Package
    {
        $response = $this->request('GET', 'packages/'.self::id($package));
        if (404 === $response->getStatusCode()) {
            return null;
        }

        return Package::fromArray($this->decode($response));
    }

    /**
     * @throws LpmException
     * @throws TransportExceptionInterface
     */
    public function download(Package|Uuid|string $package, ?string $path = null): string
    {
        $response = $this->request('GET', 'packages/'.self::id($package).'/download');
        if (200 !== $response->getStatusCode()) {
            throw LpmException::fromResponse($response);
        }

        $path ??= tempnam(sys_get_temp_dir(), 'lpm');
        $handle = @fopen($path, 'wb');
        if (false === $handle) {
            $response->cancel();

            throw new LpmException(sprintf('Could not write "%s".', $path));
        }

        try {
            foreach ($this->lpmClient->stream($response) as $chunk) {
                fwrite($handle, $chunk->getContent());
            }
        } finally {
            fclose($handle);
        }

        return $path;
    }

    /**
     * @throws UnsafeArchive
     */
    public function extract(string $zip, string $directory, int $maxBytes = self::MAX_EXTRACTED_BYTES): void
    {
        $archive = new ZipArchive();
        if (true !== $archive->open($zip)) {
            throw new UnsafeArchive(sprintf('"%s" is not a zip archive.', $zip));
        }

        try {
            $size = 0;
            for ($i = 0; $i < $archive->numFiles; ++$i) {
                $stat = $archive->statIndex($i);
                $size += $stat['size'];

                if (1 === preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)|^[/\\\\]|^[a-z]:#i', $stat['name'])) {
                    throw new UnsafeArchive(sprintf('"%s" holds a path outside the package: "%s".', $zip, $stat['name']));
                }
            }

            if ($size > $maxBytes) {
                throw new UnsafeArchive(sprintf('"%s" unpacks to %d bytes, more than the %d allowed.', $zip, $size, $maxBytes));
            }

            if (!$archive->extractTo($directory)) {
                throw new UnsafeArchive(sprintf('Could not unpack "%s" to "%s".', $zip, $directory));
            }
        } finally {
            $archive->close();
        }
    }

    /**
     * @throws LpmException
     * @throws UnsafeArchive
     * @throws TransportExceptionInterface
     */
    public function install(Package|Uuid|string $package, string $directory, int $maxBytes = self::MAX_EXTRACTED_BYTES): void
    {
        $zip = tempnam(sys_get_temp_dir(), 'lpm');
        if (false === $zip) {
            throw new LpmException('Could not create a temporary file.');
        }

        $existed = is_dir($directory);

        try {
            $this->download($package, $zip);
            $this->extract($zip, $directory, $maxBytes);
            self::verify($zip, $directory);
        } catch (Throwable $exception) {
            if (!$existed) {
                new Filesystem()->remove($directory);
            }

            throw $exception;
        } finally {
            unlink($zip);
        }
    }

    /**
     * @throws LpmException
     * @throws TransportExceptionInterface
     * @throws DecodingExceptionInterface
     */
    public function upload(string $zip): Package
    {
        $handle = fopen($zip, 'rb');
        if (false === $handle) {
            throw new LpmException(sprintf('Could not read "%s".', $zip));
        }

        try {
            return Package::fromArray($this->json('POST', 'packages', [
                'headers' => ['Content-Type' => 'application/zip'],
                'body' => $handle,
            ]));
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    /**
     * @throws LpmException
     * @throws TransportExceptionInterface
     */
    public function delete(Package|Uuid|string $package): void
    {
        $response = $this->request('DELETE', 'packages/'.self::id($package));
        if (204 !== $response->getStatusCode()) {
            throw LpmException::fromResponse($response);
        }
    }

    private static function verify(string $zip, string $directory): void
    {
        $archive = new ZipArchive();
        if (true !== $archive->open($zip)) {
            throw new UnsafeArchive(sprintf('"%s" is not a zip archive.', $zip));
        }

        try {
            for ($i = 0; $i < $archive->numFiles; ++$i) {
                $stat = $archive->statIndex($i);
                if (str_ends_with($stat['name'], '/')) {
                    continue;
                }

                if (@hash_file('crc32b', $directory.'/'.$stat['name']) !== sprintf('%08x', $stat['crc'])) {
                    throw new UnsafeArchive(sprintf('"%s" is damaged: "%s" does not match its checksum.', $zip, $stat['name']));
                }
            }
        } finally {
            $archive->close();
        }
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function json(string $method, string $path, array $options = []): array
    {
        return $this->decode($this->request($method, $path, $options));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function request(string $method, string $path, array $options = []): ResponseInterface
    {
        $options['headers']['Authorization'] = 'Bearer '.$this->token->getValue();

        return $this->lpmClient->request($method, $this->root.$path, $options);
    }

    /** @return array<string, mixed> */
    private function decode(ResponseInterface $response): array
    {
        if ($response->getStatusCode() >= 300) {
            throw LpmException::fromResponse($response);
        }

        return $response->toArray();
    }

    /**
     * @param array{items: list<array<string, mixed>>} $body
     *
     * @return array<string, Package>
     */
    private function items(array $body): array
    {
        $packages = [];
        foreach ($body['items'] as $item) {
            if (null !== PackageType::tryFrom($item['type'])) {
                $packages[$item['id']] = Package::fromArray($item);
            }
        }

        return $packages;
    }

    /**
     * @param array<string, scalar|Uuid|list<scalar|Uuid>> $filter
     *
     * @return array<string, scalar|list<scalar>>
     */
    private static function filter(?PackageType $type, array $filter): array
    {
        if (null !== $type) {
            $filter['type'] = $type->value;
        }

        return array_map(
            static fn (mixed $value): mixed => is_array($value) ? array_map(self::scalar(...), array_values($value)) : self::scalar($value),
            $filter,
        );
    }

    private static function scalar(mixed $value): mixed
    {
        return $value instanceof Uuid ? $value->toRfc4122() : $value;
    }

    private static function id(Package|Uuid|string $package): string
    {
        return match (true) {
            $package instanceof Package => $package->id->toRfc4122(),
            $package instanceof Uuid => $package->toRfc4122(),
            default => $package,
        };
    }
}
