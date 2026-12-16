<?php

declare(strict_types=1);

namespace Lens\Bundle\LpmBundle\Tests;

use Lens\Bundle\LpmBundle\Exception\LpmException;
use Lens\Bundle\LpmBundle\Exception\UnsafeArchive;
use Lens\Bundle\LpmBundle\Lpm;
use Lens\Bundle\LpmBundle\Package\Document;
use Lens\Bundle\LpmBundle\Package\Itec\Exam;
use Lens\Bundle\LpmBundle\PackageType;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Throwable;
use ZipArchive;

final class LpmTest extends TestCase
{
    private const string EXAM_ID = 'a7de60c2-e9c3-4b77-9947-985b151852cc';
    private const string DOCUMENT_ID = '00025904-b370-4a97-af33-b30847c1e930';
    private const string ROOT = 'https://lpm.test/api/v1/';
    private const string TOKEN = 'lpm_0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            if (is_dir($file)) {
                array_map(unlink(...), glob($file.'/*') ?: []);
                rmdir($file);

                continue;
            }

            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testTokenIsCheckedAndKeptOutOfDumps(): void
    {
        $client = new MockHttpClient();

        foreach ([self::TOKEN.' ', "\r".self::TOKEN] as $padded) {
            new Lpm($client, self::ROOT, $padded);
        }

        foreach (['lpm_short', self::TOKEN.'"', 'lpm_'.str_repeat('é', 64)] as $invalid) {
            try {
                new Lpm($client, self::ROOT, $invalid);
                self::fail('No exception thrown.');
            } catch (LpmException $exception) {
                self::assertStringNotContainsString($invalid, $exception->getMessage());
            }
        }

        $lpm = new Lpm($client, self::ROOT, self::TOKEN);
        self::assertStringNotContainsString(self::TOKEN, print_r($lpm, true));
        self::assertStringNotContainsString(self::TOKEN, var_export($lpm, true));
    }

    public function testRootWorksWithAndWithoutATrailingSlash(): void
    {
        foreach (['https://lpm.test/api/v1', 'https://lpm.test/api/v1/', ' https://lpm.test/api/v1// '] as $root) {
            $client = new MockHttpClient(function (string $method, string $url): JsonMockResponse {
                self::assertSame('https://lpm.test/api/v1/types', $url);

                return new JsonMockResponse(['types' => ['exam']]);
            });

            self::assertSame([PackageType::Exam], new Lpm($client, $root, self::TOKEN)->types());
        }
    }

    public function testPackagesFiltersInTheQuery(): void
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options): JsonMockResponse {
            self::assertSame('GET', $method);
            self::assertContains('Authorization: Bearer '.self::TOKEN, $options['headers']);
            self::assertSame('https://lpm.test/api/v1/packages?filter[course]=B&filter[locale][0]=nl_NL&filter[locale][1]=en_GB&filter[type]=exam', $url);

            return new JsonMockResponse(['items' => [self::exam()]]);
        });

        $packages = new Lpm($client, self::ROOT, self::TOKEN)->packages(PackageType::Exam, ['course' => 'B', 'locale' => ['nl_NL', 'en_GB']]);

        self::assertSame([self::EXAM_ID], array_keys($packages));
        $exam = $packages[self::EXAM_ID];
        self::assertInstanceOf(Exam::class, $exam);
        self::assertSame(PackageType::Exam, $exam->type());
        self::assertSame(2, $exam->originalId);
        self::assertTrue($exam->features->hasAudio);
        self::assertSame(['B1' => 'Wetgeving'], $exam->topics);
        self::assertSame(['Verkeerskennis'], $exam->parts);
        self::assertSame('2026-09-10T16:30:10+02:00', $exam->modifiedAt->format(DATE_ATOM));
    }

    public function testFindManySearchesWithTheIdsInTheBody(): void
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options): JsonMockResponse {
            self::assertSame('POST', $method);
            self::assertSame('https://lpm.test/api/v1/packages/search', $url);
            self::assertSame(['filter' => ['id' => [self::EXAM_ID, self::DOCUMENT_ID]]], json_decode($options['body'], true));

            return new JsonMockResponse(['items' => [self::exam(), self::document()]]);
        });

        $packages = new Lpm($client, self::ROOT, self::TOKEN)->findMany([Uuid::fromString(self::EXAM_ID), self::DOCUMENT_ID]);

        self::assertInstanceOf(Exam::class, $packages[self::EXAM_ID]);
        self::assertInstanceOf(Document::class, $packages[self::DOCUMENT_ID]);
        self::assertSame('magenta', $packages[self::DOCUMENT_ID]->theme);
    }

    public function testFindReturnsNullForAnUnknownPackage(): void
    {
        $lpm = new Lpm(new MockHttpClient([
            new JsonMockResponse(self::document()),
            new JsonMockResponse(['status' => 404, 'code' => 0, 'message' => 'Not found.'], ['http_code' => 404]),
        ]), self::ROOT, self::TOKEN);

        self::assertInstanceOf(Document::class, $lpm->find(self::DOCUMENT_ID));
        self::assertNull($lpm->find(self::EXAM_ID));
    }

    public function testUnknownTypesAreLeftOutOfListsAndRefusedOnTheirOwn(): void
    {
        $unknown = ['id' => self::EXAM_ID, 'type' => 'hologram'];
        $lpm = new Lpm(new MockHttpClient([
            new JsonMockResponse(['types' => ['hologram', 'exam']]),
            new JsonMockResponse(['items' => [$unknown, self::document()]]),
            new JsonMockResponse($unknown),
        ]), self::ROOT, self::TOKEN);

        self::assertSame([PackageType::Exam], $lpm->types());
        self::assertSame([self::DOCUMENT_ID], array_keys($lpm->packages()));

        $this->expectException(LpmException::class);
        $this->expectExceptionMessage('Unknown package type "hologram".');

        $lpm->find(self::EXAM_ID);
    }

    public function testErrorsCarryTheLpmMessage(): void
    {
        $lpm = new Lpm(new MockHttpClient(
            new JsonMockResponse(['status' => 400, 'code' => 0, 'message' => 'Unknown filter "colour" for type "exam".'], ['http_code' => 400]),
        ), self::ROOT, self::TOKEN);

        try {
            $lpm->packages(PackageType::Exam, ['colour' => 'red']);
            self::fail('No exception thrown.');
        } catch (LpmException $exception) {
            self::assertSame(400, $exception->status);
            self::assertSame('Unknown filter "colour" for type "exam".', $exception->getMessage());
        }
    }

    public function testDownloadsAndExtracts(): void
    {
        $zip = $this->zip(['index.json' => '{}', 'audio/1.mp3' => 'audio']);
        $client = new MockHttpClient(function (string $method, string $url) use ($zip): MockResponse {
            self::assertSame('https://lpm.test/api/v1/packages/'.self::EXAM_ID.'/download', $url);

            return new MockResponse((string) file_get_contents($zip));
        });

        $lpm = new Lpm($client, self::ROOT, self::TOKEN);
        $this->files[] = $path = $lpm->download(Uuid::fromString(self::EXAM_ID));
        $this->files[] = $directory = sys_get_temp_dir().'/lpm-test-'.bin2hex(random_bytes(4));
        $this->files[] = $directory.'/audio';
        $lpm->extract($path, $directory);

        self::assertSame('audio', file_get_contents($directory.'/audio/1.mp3'));
        unlink($directory.'/audio/1.mp3');
        rmdir($directory.'/audio');
    }

    public function testDownloadToAnUnwritablePathThrows(): void
    {
        $lpm = new Lpm(new MockHttpClient(new MockResponse('zip')), self::ROOT, self::TOKEN);

        $this->expectException(LpmException::class);
        $this->expectExceptionMessage('Could not write');

        $lpm->download(self::EXAM_ID, sys_get_temp_dir().'/lpm-test-missing-'.bin2hex(random_bytes(4)).'/package.zip');
    }

    public function testExtractRefusesUnsafeArchives(): void
    {
        $lpm = new Lpm(new MockHttpClient([]), self::ROOT, self::TOKEN);
        $directory = sys_get_temp_dir().'/lpm-test-'.bin2hex(random_bytes(4));

        foreach ([[['../escape.html' => 'x'], 1000], [['big.bin' => str_repeat('x', 2000)], 1000]] as [$files, $limit]) {
            try {
                $lpm->extract($this->zip($files), $directory, $limit);
                self::fail('No exception thrown.');
            } catch (UnsafeArchive) {
                self::assertDirectoryDoesNotExist($directory);
            }
        }
    }

    public function testInstallExtractsAndDeletesTheZip(): void
    {
        $content = (string) file_get_contents($this->zip(['index.json' => '{}']));
        $lpm = new Lpm(new MockHttpClient(new MockResponse($content)), self::ROOT, self::TOKEN);
        $this->files[] = $directory = sys_get_temp_dir().'/lpm-test-'.bin2hex(random_bytes(4));
        $before = self::temporaryFiles();

        $lpm->install(self::EXAM_ID, $directory);

        self::assertSame('{}', file_get_contents($directory.'/index.json'));
        self::assertSame([], array_diff(self::temporaryFiles(), $before));
    }

    public function testInstallDeletesTheZipOnFailure(): void
    {
        $content = (string) file_get_contents($this->zip(['big.bin' => str_repeat('x', 2000)]));
        $directory = sys_get_temp_dir().'/lpm-test-'.bin2hex(random_bytes(4));
        $before = self::temporaryFiles();

        $failures = [
            [new JsonMockResponse(['status' => 404, 'code' => 0, 'message' => 'Not found.'], ['http_code' => 404]), LpmException::class],
            [new MockResponse(['zip', new RuntimeException('Connection lost.')]), TransportExceptionInterface::class],
            [new MockResponse('not a zip'), UnsafeArchive::class],
            [new MockResponse($content), UnsafeArchive::class],
        ];

        foreach ($failures as [$response, $expected]) {
            $thrown = null;

            try {
                new Lpm(new MockHttpClient($response), self::ROOT, self::TOKEN)->install(self::EXAM_ID, $directory, 1000);
            } catch (Throwable $exception) {
                $thrown = $exception;
            }

            self::assertInstanceOf($expected, $thrown);
            self::assertDirectoryDoesNotExist($directory);
            self::assertSame([], array_diff(self::temporaryFiles(), $before));
        }
    }

    public function testInstallRefusesADamagedPackage(): void
    {
        $content = (string) file_get_contents($this->zip(['audio/' => '', 'audio/1.mp3' => 'sound', 'empty.txt' => '']));
        $damaged = str_replace('sound', 'xxxxx', $content);
        $directory = sys_get_temp_dir().'/lpm-test-'.bin2hex(random_bytes(4));

        $lpm = new Lpm(new MockHttpClient([new MockResponse($content), new MockResponse($damaged)]), self::ROOT, self::TOKEN);
        $lpm->install(self::EXAM_ID, $directory);
        self::assertSame('sound', file_get_contents($directory.'/audio/1.mp3'));
        new Filesystem()->remove($directory);

        try {
            $lpm->install(self::EXAM_ID, $directory);
            self::fail('No exception thrown.');
        } catch (UnsafeArchive $exception) {
            self::assertStringContainsString('"audio/1.mp3" does not match its checksum', $exception->getMessage());
        }

        self::assertDirectoryDoesNotExist($directory);
    }

    public function testInstallRemovesOnlyADirectoryItCreated(): void
    {
        $conflicting = (string) file_get_contents($this->zip(['index.json' => '{}', 'index.json/1.mp3' => 'audio']));

        $created = sys_get_temp_dir().'/lpm-test-'.bin2hex(random_bytes(4));
        $this->files[] = $existing = sys_get_temp_dir().'/lpm-test-'.bin2hex(random_bytes(4));
        mkdir($existing);
        file_put_contents($existing.'/keep.txt', 'keep');

        foreach ([$created, $existing] as $directory) {
            $lpm = new Lpm(new MockHttpClient(new MockResponse($conflicting)), self::ROOT, self::TOKEN);

            try {
                @$lpm->install(self::EXAM_ID, $directory);
                self::fail('No exception thrown.');
            } catch (UnsafeArchive $exception) {
                self::assertStringContainsString('Could not unpack', $exception->getMessage());
            }
        }

        self::assertDirectoryDoesNotExist($created);
        self::assertFileExists($existing.'/index.json');
        self::assertSame('keep', file_get_contents($existing.'/keep.txt'));
    }

    public function testUploadsAndDeletes(): void
    {
        $zip = $this->zip(['index.json' => '{}']);
        $client = new MockHttpClient([
            function (string $method, string $url, array $options) use ($zip): JsonMockResponse {
                self::assertSame('POST', $method);
                self::assertSame('https://lpm.test/api/v1/packages', $url);
                self::assertContains('Content-Type: application/zip', $options['headers']);

                self::assertSame(file_get_contents($zip), stream_get_contents($options['body'], -1, 0));

                return new JsonMockResponse(self::exam());
            },
            function (string $method, string $url): MockResponse {
                self::assertSame('DELETE', $method);
                self::assertSame('https://lpm.test/api/v1/packages/'.self::EXAM_ID, $url);

                return new MockResponse('', ['http_code' => 204]);
            },
        ]);

        $lpm = new Lpm($client, self::ROOT, self::TOKEN);
        $exam = $lpm->upload($zip);
        $lpm->delete($exam);

        self::assertSame(2, $client->getRequestsCount());
    }

    /** @return list<string> */
    private static function temporaryFiles(): array
    {
        return array_values(array_filter(glob(sys_get_temp_dir().'/lpm*') ?: [], is_file(...)));
    }

    /**
     * @param array<string, string> $files
     */
    private function zip(array $files): string
    {
        $this->files[] = $path = (string) tempnam(sys_get_temp_dir(), 'lpm-test');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }

        $zip->close();

        return $path;
    }

    /** @return array<string, mixed> */
    private static function exam(): array
    {
        return [
            'id' => self::EXAM_ID,
            'type' => 'exam',
            'original_id' => 2,
            'title' => 'Examen 1',
            'locale' => 'nl_NL',
            'course' => 'B',
            'features' => ['is_screen_only' => false, 'has_audio' => true],
            'topics' => ['B1' => 'Wetgeving'],
            'levels' => ['K' => 'Kennis'],
            'parts' => ['Verkeerskennis'],
            'filesize' => 44665602,
            'modified_at' => '2026-09-10T16:30:10+02:00',
        ];
    }

    /** @return array<string, mixed> */
    private static function document(): array
    {
        return [
            'id' => self::DOCUMENT_ID,
            'type' => 'document',
            'name' => 'am-8-6-beperkingen-van-het-gezichtsveld',
            'title' => 'Beperkingen van het gezichtsveld',
            'theme' => 'magenta',
            'filesize' => 2838892,
            'modified_at' => '2023-08-07T11:36:44+02:00',
        ];
    }
}
