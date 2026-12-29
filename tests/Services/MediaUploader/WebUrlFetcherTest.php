<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Services\MediaUploader;

use EasyApiBundle\Services\MediaUploader\WebUrlFetcher;
use PHPUnit\Framework\TestCase;

class WebUrlFetcherTest extends TestCase
{
    public function testFetchPinsDnsAndTlsToValidatedHost(): void
    {
        $fetcher = $this->createFetcher();

        $content = $fetcher->fetch('https://example.com:8443/files/hello.txt?download=1', 1024);

        self::assertSame('hello', $content);
        self::assertCount(1, $fetcher->requests);
        $request = $fetcher->requests[0];
        self::assertSame('https://93.184.216.34:8443/files/hello.txt?download=1', $request['url']);
        self::assertSame(1024, $request['maxBytes']);
        self::assertSame(0, $request['context']['http']['follow_location']);
        self::assertSame(0, $request['context']['http']['max_redirects']);
        self::assertTrue($request['context']['http']['ignore_errors']);
        self::assertContains('Host: example.com:8443', $request['context']['http']['header']);
        self::assertTrue($request['context']['ssl']['verify_peer']);
        self::assertTrue($request['context']['ssl']['verify_peer_name']);
        self::assertFalse($request['context']['ssl']['allow_self_signed']);
        self::assertSame('example.com', $request['context']['ssl']['peer_name']);
        self::assertSame('example.com', $request['context']['ssl']['SNI_server_name']);
    }

    public function testFetchPinsIpv6AndBracketsTheDownloadHost(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->dnsRecords['example.com'] = [['ipv6' => '2606:2800:220:1:248:1893:25c8:1946']];

        $fetcher->fetch('https://example.com/hello.txt', 1024);

        $request = $fetcher->requests[0];
        self::assertSame('https://[2606:2800:220:1:248:1893:25c8:1946]/hello.txt', $request['url']);
        self::assertContains('Host: example.com', $request['context']['http']['header']);
    }

    public function testFetchAcceptsDirectPublicIpWithoutSniHostname(): void
    {
        $fetcher = $this->createFetcher();

        $fetcher->fetch('https://93.184.216.34/hello.txt', 1024);

        $request = $fetcher->requests[0];
        self::assertSame('https://93.184.216.34/hello.txt', $request['url']);
        self::assertContains('Host: 93.184.216.34', $request['context']['http']['header']);
        self::assertSame('93.184.216.34', $request['context']['ssl']['peer_name']);
        self::assertArrayNotHasKey('SNI_server_name', $request['context']['ssl']);
    }

    /**
     * @dataProvider invalidUrlProvider
     */
    public function testFetchRejectsInvalidOrNonHttpsUrls(string $url): void
    {
        $fetcher = $this->createFetcher();

        $this->expectException(\InvalidArgumentException::class);
        $fetcher->fetch($url, 1024);
    }

    public static function invalidUrlProvider(): array
    {
        return [
            'plain HTTP' => ['http://example.com/hello.txt'],
            'local file' => ['file:///etc/passwd'],
            'FTP' => ['ftp://example.com/hello.txt'],
            'missing scheme' => ['example.com/hello.txt'],
            'credentials' => ['https://user:pass@example.com/hello.txt'],
            'missing host' => ['https:///hello.txt'],
            'invalid host' => ['https://exa mple.com/hello.txt'],
            'invalid hostname' => ['https://exa_mple.com/hello.txt'],
            'raw control characters' => ["https://example.com/hello.txt?next=\r\nX-Evil: yes"],
            'zero port' => ['https://example.com:0/hello.txt'],
            'invalid port' => ['https://example.com:65536/hello.txt'],
        ];
    }

    /**
     * @dataProvider invalidMaxBytesProvider
     */
    public function testFetchRejectsInvalidMaximumSize(int $maxBytes): void
    {
        $fetcher = $this->createFetcher();

        $this->expectException(\InvalidArgumentException::class);
        $fetcher->fetch('https://example.com/hello.txt', $maxBytes);
    }

    public static function invalidMaxBytesProvider(): array
    {
        return [[0], [-1], [PHP_INT_MAX]];
    }

    /**
     * @dataProvider nonPublicUrlProvider
     */
    public function testFetchRejectsNonPublicIpLiterals(string $url): void
    {
        $fetcher = $this->createFetcher();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('public IP addresses');
        $fetcher->fetch($url, 1024);
    }

    public static function nonPublicUrlProvider(): array
    {
        return [
            'loopback' => ['https://127.0.0.1/hello.txt'],
            'private network' => ['https://10.0.0.1/hello.txt'],
            'cloud metadata' => ['https://169.254.169.254/latest/meta-data'],
            'carrier-grade NAT' => ['https://100.64.0.1/hello.txt'],
            'documentation' => ['https://192.0.2.1/hello.txt'],
            'multicast' => ['https://224.0.0.1/hello.txt'],
            'IPv6 loopback' => ['https://[::1]/hello.txt'],
            'IPv6 unique local' => ['https://[fc00::1]/hello.txt'],
            'IPv6 link local' => ['https://[fe80::1]/hello.txt'],
            'IPv4-mapped IPv6' => ['https://[::ffff:127.0.0.1]/hello.txt'],
            'NAT64' => ['https://[64:ff9b::127.0.0.1]/hello.txt'],
            '6to4' => ['https://[2002::1]/hello.txt'],
            'IPv6 documentation' => ['https://[3fff::1]/hello.txt'],
            'SRv6 SID' => ['https://[5f00::1]/hello.txt'],
        ];
    }

    public function testFetchRejectsHostWithAnyNonPublicDnsAnswer(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->dnsRecords['example.com'] = [
            ['ip' => '93.184.216.34'],
            ['ip' => '127.0.0.1'],
        ];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('public IP addresses');
        $fetcher->fetch('https://example.com/hello.txt', 1024);
    }

    public function testFetchRejectsSpecialPurposeIpv6DnsAnswer(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->dnsRecords['example.com'] = [['ipv6' => '3fff::1']];

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('public IP addresses');
        $fetcher->fetch('https://example.com/hello.txt', 1024);
    }

    public function testFetchRejectsInvalidDnsAnswer(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->dnsRecords['example.com'] = [['ip' => 'not-an-ip']];

        $this->expectException(\InvalidArgumentException::class);
        $fetcher->fetch('https://example.com/hello.txt', 1024);
    }

    public function testFetchIgnoresMalformedDnsRecords(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->dnsRecords['example.com'] = [null, 'invalid', ['ip' => '93.184.216.34']];

        self::assertSame('hello', $fetcher->fetch('https://example.com/hello.txt', 1024));
    }

    public function testFetchRejectsHostWithoutDnsAnswer(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->dnsRecords['example.com'] = [];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('could not be resolved');
        $fetcher->fetch('https://example.com/hello.txt', 1024);
    }

    public function testDefaultResolveDnsRecordsReturnsEmptyArrayForInvalidHost(): void
    {
        $fetcher = new ExposedWebUrlFetcher();

        self::assertSame([], $fetcher->resolveUsingDefault('a..b'));
    }

    public function testFetchConvertsTransportFailureToException(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->responses = [[false, []]];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('could not be downloaded');
        $fetcher->fetch('https://example.com/hello.txt', 1024);
    }

    public function testFetchRejectsMissingHttpStatus(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->responses = [['hello', []]];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('invalid HTTP response');
        $fetcher->fetch('https://example.com/hello.txt', 1024);
    }

    public function testFetchRejectsRedirects(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->responses = [['redirect', ['HTTP/1.1 302 Found', 'Location: https://127.0.0.1/']]];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('redirections are not allowed');
        $fetcher->fetch('https://example.com/hello.txt', 1024);
    }

    public function testFetchRejectsHttpErrors(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->responses = [['missing', ['HTTP/1.1 404 Not Found']]];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('HTTP status 404');
        $fetcher->fetch('https://example.com/hello.txt', 1024);
    }

    public function testFetchRejectsContentAboveMaximumSize(): void
    {
        $fetcher = $this->createFetcher();
        $fetcher->responses = [['12345', ['HTTP/1.1 200 OK']]];

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('maximum size of 4 bytes');
        $fetcher->fetch('https://example.com/hello.txt', 4);
    }

    public function testDefaultReadUrlHonorsByteCapAndReturnsFailure(): void
    {
        self::assertTrue(stream_wrapper_register('easyapiweb', FakeWebUrlStream::class));
        FakeWebUrlStream::$content = '0123456789';
        FakeWebUrlStream::$failOpen = false;
        FakeWebUrlStream::$readDelayMicroseconds = 0;
        FakeWebUrlStream::$chunkSize = null;

        try {
            $fetcher = new ExposedWebUrlFetcher();
            [$content, $headers] = $fetcher->readUsingDefault('easyapiweb://file', stream_context_create(), 4);
            self::assertSame('01234', $content);
            self::assertSame([], $headers);

            FakeWebUrlStream::$failOpen = true;
            [$content, $headers] = $fetcher->readUsingDefault('easyapiweb://file', stream_context_create(), 4);
            self::assertFalse($content);
            self::assertSame([], $headers);
        } finally {
            self::assertTrue(stream_wrapper_unregister('easyapiweb'));
        }
    }

    public function testDefaultReadUrlReturnsFailureWhenReadFails(): void
    {
        self::assertTrue(stream_wrapper_register('easyapiweb', FakeWebUrlStream::class));
        FakeWebUrlStream::$content = '0123456789';
        FakeWebUrlStream::$failOpen = false;
        FakeWebUrlStream::$failRead = true;
        FakeWebUrlStream::$openDelayMicroseconds = 0;
        FakeWebUrlStream::$readDelayMicroseconds = 0;
        FakeWebUrlStream::$chunkSize = null;

        try {
            $fetcher = new ExposedWebUrlFetcher();
            [$content, $headers] = $fetcher->readUsingDefault('easyapiweb://file', stream_context_create(), 4);

            self::assertFalse($content);
            self::assertSame([], $headers);
        } finally {
            FakeWebUrlStream::$failRead = false;
            self::assertTrue(stream_wrapper_unregister('easyapiweb'));
        }
    }

    public function testDefaultReadUrlEnforcesTotalDeadline(): void
    {
        self::assertTrue(stream_wrapper_register('easyapiweb', FakeWebUrlStream::class));
        FakeWebUrlStream::$content = '0123456789';
        FakeWebUrlStream::$failOpen = false;
        FakeWebUrlStream::$openDelayMicroseconds = 0;
        FakeWebUrlStream::$readDelayMicroseconds = 30000;
        FakeWebUrlStream::$chunkSize = 1;

        try {
            $fetcher = new ExposedWebUrlFetcher(0.05);
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('timed out');
            $fetcher->readUsingDefault('easyapiweb://file', stream_context_create(), 10);
        } finally {
            FakeWebUrlStream::$readDelayMicroseconds = 0;
            FakeWebUrlStream::$chunkSize = null;
            self::assertTrue(stream_wrapper_unregister('easyapiweb'));
        }
    }

    public function testDefaultReadUrlTimesOutWhenStreamDoesNotAdvance(): void
    {
        self::assertTrue(stream_wrapper_register('easyapiweb', FakeWebUrlStream::class));
        FakeWebUrlStream::$content = 'x';
        FakeWebUrlStream::$failOpen = false;
        FakeWebUrlStream::$openDelayMicroseconds = 0;
        FakeWebUrlStream::$readDelayMicroseconds = 0;
        FakeWebUrlStream::$chunkSize = 0;

        try {
            $fetcher = new ExposedWebUrlFetcher(0.01);
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('timed out');
            $fetcher->readUsingDefault('easyapiweb://file', stream_context_create(), 10);
        } finally {
            FakeWebUrlStream::$chunkSize = null;
            self::assertTrue(stream_wrapper_unregister('easyapiweb'));
        }
    }

    public function testDefaultReadUrlChecksDeadlineAfterOpen(): void
    {
        self::assertTrue(stream_wrapper_register('easyapiweb', FakeWebUrlStream::class));
        FakeWebUrlStream::$content = '';
        FakeWebUrlStream::$failOpen = false;
        FakeWebUrlStream::$openDelayMicroseconds = 20000;
        FakeWebUrlStream::$readDelayMicroseconds = 0;
        FakeWebUrlStream::$chunkSize = null;

        try {
            $fetcher = new ExposedWebUrlFetcher(0.01);
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('timed out');
            $fetcher->readUsingDefault('easyapiweb://file', stream_context_create(), 10);
        } finally {
            FakeWebUrlStream::$openDelayMicroseconds = 0;
            self::assertTrue(stream_wrapper_unregister('easyapiweb'));
        }
    }

    private function createFetcher(): FakeWebUrlFetcher
    {
        $fetcher = new FakeWebUrlFetcher();
        $fetcher->dnsRecords['example.com'] = [['ip' => '93.184.216.34']];
        $fetcher->responses = [['hello', ['HTTP/1.1 200 OK']]];

        return $fetcher;
    }
}

class FakeWebUrlFetcher extends WebUrlFetcher
{
    public array $dnsRecords = [];

    public array $responses = [];

    public array $requests = [];

    protected function resolveDnsRecords(string $host): array
    {
        return $this->dnsRecords[$host] ?? [];
    }

    protected function readUrl(string $url, $context, int $maxBytes): array
    {
        $this->requests[] = [
            'url' => $url,
            'context' => stream_context_get_options($context),
            'maxBytes' => $maxBytes,
        ];

        return [] === $this->responses ? [false, []] : array_shift($this->responses);
    }
}

final class ExposedWebUrlFetcher extends WebUrlFetcher
{
    public function __construct(private float $timeout = 10.0)
    {
    }

    protected function getTimeout(): float
    {
        return $this->timeout;
    }

    public function readUsingDefault(string $url, $context, int $maxBytes): array
    {
        return parent::readUrl($url, $context, $maxBytes);
    }

    public function resolveUsingDefault(string $host): array
    {
        return parent::resolveDnsRecords($host);
    }
}

final class FakeWebUrlStream
{
    public static string $content = '';

    public static bool $failOpen = false;

    public static bool $failRead = false;

    public static int $openDelayMicroseconds = 0;

    public static int $readDelayMicroseconds = 0;

    public static ?int $chunkSize = null;

    public mixed $context = null;

    private int $position = 0;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        $this->position = 0;
        if (self::$openDelayMicroseconds > 0) {
            usleep(self::$openDelayMicroseconds);
        }

        return !self::$failOpen;
    }

    public function stream_read(int $count): string|false
    {
        if (self::$failRead) {
            return false;
        }

        if (self::$readDelayMicroseconds > 0) {
            usleep(self::$readDelayMicroseconds);
        }

        $data = substr(self::$content, $this->position, min($count, self::$chunkSize ?? $count));
        $this->position += strlen($data);

        return $data;
    }

    public function stream_eof(): bool
    {
        return $this->position >= strlen(self::$content);
    }

    public function stream_stat(): array
    {
        return [];
    }

    public function stream_set_option(int $option, int $arg1, int $arg2): bool
    {
        return true;
    }
}
