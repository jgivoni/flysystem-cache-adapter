<?php

namespace tests\jgivoni\Flysystem\Cache;

use jgivoni\Flysystem\Cache\CacheAdapter;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\ChecksumAlgoIsNotSupported;
use League\Flysystem\Config;
use League\Flysystem\FileAttributes;
use League\Flysystem\UnableToProvideChecksum;
use League\Flysystem\UnableToRetrieveMetadata;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class GetChecksum_Test extends CacheTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->setupCache([
            'fully-cached-file-with-checksum' => new FileAttributes('fully-cached-file-with-checksum', extraMetadata: ['checksum' => 'my-cached-checksum']),
            'partially-cached-file-with-aws-etag' => new FileAttributes('partially-cached-file-with-aws-etag', extraMetadata: ['ETag' => '"my-cached-aws-etag"']),
        ]);
    }

    #[Test]
    #[DataProvider('dataProvider')]
    public function get_checksum(string $path, string $expectedChecksum): void
    {
        $actualResult = $this->cacheAdapter->checksum($path, new Config);

        self::assertEquals($expectedChecksum, $actualResult);
    }

    /**
     *
     * @return iterable<array<mixed>>
     */
    public static function dataProvider(): iterable
    {
        yield 'checksum is cached' => ['fully-cached-file-with-checksum', 'my-cached-checksum'];
        yield 'checksum is not cached' => ['partially-cached-file', md5('0123456789')];
        yield 'file is not cached' => ['non-cached-file', md5('0123456789')];
    }

    #[Test]
    #[DataProvider('aws_dataProvider')]
    public function with_mock_aws_adapter(string $path, string $expectedChecksum): void
    {
        $awsAdapter = $this->createMock(AwsS3V3Adapter::class);
        $awsAdapter->method('checksum')->with('non-cached-file')->willReturn('my-aws-etag');

        $this->cacheAdapter = new CacheAdapter($awsAdapter, $this->cachePool);

        $actualResult = $this->cacheAdapter->checksum($path, new Config);

        self::assertEquals($expectedChecksum, $actualResult);
    }

    /**
     *
     * @return iterable<array<mixed>>
     */
    public static function aws_dataProvider(): iterable
    {
        yield 'checksum is cached' => ['fully-cached-file-with-checksum', 'my-cached-checksum'];
        yield 'checksum is not cached but aws ETag is' => ['partially-cached-file-with-aws-etag', 'my-cached-aws-etag'];
        yield 'file is not cached' => ['non-cached-file', 'my-aws-etag'];
    }

    #[Test]
    public function cached_aws_etag_is_not_used_for_another_checksum_algo(): void
    {
        $path = 'partially-cached-file-with-aws-etag';

        $stream = fopen('php://memory', 'r+');
        self::assertIsResource($stream);
        fwrite($stream, '0123456789');
        rewind($stream);

        // The AWS adapter supports only the "etag" algorithm
        $awsAdapter = $this->createMock(AwsS3V3Adapter::class);
        $awsAdapter->method('checksum')->willThrowException(new ChecksumAlgoIsNotSupported);
        $awsAdapter->method('readStream')->with($path)->willReturn($stream);

        $this->cacheAdapter = new CacheAdapter($awsAdapter, $this->cachePool);

        $actualResult = $this->cacheAdapter->checksum($path, new Config(['checksum_algo' => 'sha256']));

        self::assertEquals('84d89877f0d4041efb6bf91a16f0248f2fd573e6af05c19f96bedb9f882f7882', $actualResult);
    }

    #[Test]
    public function cached_aws_etag_is_used_for_the_etag_checksum_algo(): void
    {
        $awsAdapter = $this->createMock(AwsS3V3Adapter::class);
        $awsAdapter->expects(self::never())->method('checksum');

        $this->cacheAdapter = new CacheAdapter($awsAdapter, $this->cachePool);

        $actualResult = $this->cacheAdapter->checksum('partially-cached-file-with-aws-etag', new Config(['checksum_algo' => 'etag']));

        self::assertEquals('my-cached-aws-etag', $actualResult);
    }

    #[Test]
    #[DataProvider('errorDataProvider')]
    public function error(string $path): void
    {
        $this->expectException(UnableToProvideChecksum::class);

        $this->cacheAdapter->checksum($path, new Config);
    }

    /**
     *
     * @return iterable<array<mixed>>
     */
    public static function errorDataProvider(): iterable
    {
        yield 'File not found' => ['nonexistingfile'];
        yield 'Path is directory (cached)' => ['cached-directory'];
        yield 'Path is directory (non-cached)' => ['non-cached-directory'];
    }

    #[Test]
    public function cache_is_purged_after_unsuccessful_get(): void
    {
        $path = 'partially-cached-deleted-file';

        try {
            $this->cacheAdapter->checksum($path, new Config);
        } catch (UnableToProvideChecksum $e) {
        }

        $this->assertCachedItems([
            $path => \null,
        ]);
    }
}
