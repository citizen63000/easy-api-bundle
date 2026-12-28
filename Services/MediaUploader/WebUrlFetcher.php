<?php

namespace EasyApiBundle\Services\MediaUploader;

use Symfony\Component\HttpFoundation\IpUtils;

class WebUrlFetcher
{
    private const DEFAULT_PORT = 443;
    private const TIMEOUT = 10.0;
    private const NON_PUBLIC_SUBNETS = [
        '0.0.0.0/8',
        '10.0.0.0/8',
        '100.64.0.0/10',
        '127.0.0.0/8',
        '169.254.0.0/16',
        '172.16.0.0/12',
        '192.0.0.0/24',
        '192.0.2.0/24',
        '192.88.99.0/24',
        '192.168.0.0/16',
        '198.18.0.0/15',
        '198.51.100.0/24',
        '203.0.113.0/24',
        '224.0.0.0/4',
        '240.0.0.0/4',
        '::/128',
        '::1/128',
        '::/96',
        '::ffff:0:0/96',
        '64:ff9b::/96',
        '64:ff9b:1::/48',
        '100::/64',
        '2001::/32',
        '2001:2::/48',
        '2001:10::/28',
        '2001:20::/28',
        '2001:db8::/32',
        '2002::/16',
        '3fff::/20',
        '5f00::/16',
        'fc00::/7',
        'fe80::/10',
        'fec0::/10',
        'ff00::/8',
    ];

    /**
     * Download a HTTPS resource without following redirects or connecting to a non-public address.
     *
     * @throws \InvalidArgumentException When the URL or one of its resolved addresses is not allowed
     * @throws \RuntimeException         When DNS resolution, HTTP transport or the size limit fails
     */
    public function fetch(string $url, int $maxBytes): string
    {
        if ($maxBytes < 1 || PHP_INT_MAX === $maxBytes) {
            throw new \InvalidArgumentException('The maximum download size must be between 1 and PHP_INT_MAX - 1 bytes.');
        }

        $parts = $this->parseUrl($url);
        $ip = $this->resolvePublicIp($parts['host']);

        return $this->download($parts, $ip, $maxBytes);
    }

    /**
     * @return array{host: string, port: int, path: string, query: string}
     */
    private function parseUrl(string $url): array
    {
        if (1 === preg_match('/[\x00-\x20\x7F]/', $url)) {
            throw new \InvalidArgumentException('The download URL contains invalid control characters or spaces.');
        }

        $parts = parse_url($url);

        if (!is_array($parts) || 'https' !== strtolower($parts['scheme'] ?? '')) {
            throw new \InvalidArgumentException('Only HTTPS download URLs are allowed.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('Credentials are not allowed in download URLs.');
        }

        $host = trim((string) ($parts['host'] ?? ''), '[]');
        $isIp = false !== filter_var($host, FILTER_VALIDATE_IP);
        if ('' === $host || (!$isIp && false === filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))) {
            throw new \InvalidArgumentException('The download URL must contain a valid host.');
        }

        $port = $parts['port'] ?? self::DEFAULT_PORT;
        if ($port < 1 || $port > 65535) {
            throw new \InvalidArgumentException('The download URL port is invalid.');
        }

        return [
            'host' => $host,
            'port' => $port,
            'path' => '' !== ($parts['path'] ?? '') ? $parts['path'] : '/',
            'query' => isset($parts['query']) ? '?'.$parts['query'] : '',
        ];
    }

    private function resolvePublicIp(string $host): string
    {
        if (false !== filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $ips = [];
            foreach ($this->resolveDnsRecords($host) as $record) {
                if (!is_array($record)) {
                    continue;
                }

                $ip = $record['ip'] ?? $record['ipv6'] ?? null;
                if (is_string($ip) && '' !== $ip) {
                    $ips[] = $ip;
                }
            }
            $ips = array_values(array_unique($ips));
        }

        if ([] === $ips) {
            throw new \RuntimeException(sprintf('The host "%s" could not be resolved.', $host));
        }

        foreach ($ips as $ip) {
            if (!$this->isPublicIpAddress($ip)) {
                throw new \InvalidArgumentException('The download host must resolve only to public IP addresses.');
            }
        }

        return $ips[0];
    }

    /**
     * @return array<int, mixed>
     */
    protected function resolveDnsRecords(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);

        return is_array($records) ? $records : [];
    }

    private function isPublicIpAddress(string $ip): bool
    {
        if (false === filter_var($ip, FILTER_VALIDATE_IP) || IpUtils::checkIp($ip, self::NON_PUBLIC_SUBNETS)) {
            return false;
        }

        return false !== filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    /**
     * @param array{host: string, port: int, path: string, query: string} $parts
     */
    protected function download(array $parts, string $ip, int $maxBytes): string
    {
        $url = $this->buildDownloadUrl($parts, $ip);
        $context = $this->createDownloadContext($parts['host'], $parts['port']);
        [$content, $headers] = $this->readUrl($url, $context, $maxBytes);

        if (false === $content) {
            throw new \RuntimeException('The remote file could not be downloaded.');
        }

        $status = $this->getHttpStatus($headers);
        if (null === $status) {
            throw new \RuntimeException('The remote server returned an invalid HTTP response.');
        }
        if ($status >= 300 && $status < 400) {
            throw new \RuntimeException('HTTP redirections are not allowed when downloading a file.');
        }
        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException(sprintf('The remote file download failed with HTTP status %d.', $status));
        }
        if (strlen($content) > $maxBytes) {
            throw new \RuntimeException(sprintf('The downloaded file exceeds the maximum size of %d bytes.', $maxBytes));
        }

        return $content;
    }

    /**
     * @param array{host: string, port: int, path: string, query: string} $parts
     */
    protected function buildDownloadUrl(array $parts, string $ip): string
    {
        $host = str_contains($ip, ':') ? '['.$ip.']' : $ip;
        $port = self::DEFAULT_PORT === $parts['port'] ? '' : ':'.$parts['port'];

        return 'https://'.$host.$port.$parts['path'].$parts['query'];
    }

    protected function getTimeout(): float
    {
        return self::TIMEOUT;
    }

    /**
     * @return resource
     */
    protected function createDownloadContext(string $host, int $port)
    {
        $hostHeader = str_contains($host, ':') ? '['.$host.']' : $host;
        if (self::DEFAULT_PORT !== $port) {
            $hostHeader .= ':'.$port;
        }

        $ssl = [
            'verify_peer' => true,
            'verify_peer_name' => true,
            'allow_self_signed' => false,
            'peer_name' => $host,
            'SNI_enabled' => true,
        ];
        if (false === filter_var($host, FILTER_VALIDATE_IP)) {
            $ssl['SNI_server_name'] = $host;
        }

        return stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => [
                    'Host: '.$hostHeader,
                    'Connection: close',
                ],
                'timeout' => $this->getTimeout(),
                'follow_location' => 0,
                'max_redirects' => 0,
                'ignore_errors' => true,
                'protocol_version' => 1.1,
            ],
            'ssl' => $ssl,
        ]);
    }

    /**
     * @param resource $context
     *
     * @return array{0: string|false, 1: array<int, string>}
     *
     * @throws \RuntimeException When the total HTTP download deadline is exceeded
     */
    protected function readUrl(string $url, $context, int $maxBytes): array
    {
        $deadline = microtime(true) + $this->getTimeout();
        $stream = @fopen($url, 'rb', false, $context);
        $headers = isset($http_response_header) && is_array($http_response_header) ? $http_response_header : [];
        if (false === $stream) {
            return [false, $headers];
        }

        try {
            $content = '';
            $remainingBytes = $maxBytes + 1;
            while ($remainingBytes > 0 && !feof($stream)) {
                $remainingTime = $deadline - microtime(true);
                if ($remainingTime <= 0) {
                    throw new \RuntimeException('The remote file download timed out.');
                }

                $seconds = (int) $remainingTime;
                $microseconds = max(1, (int) (($remainingTime - $seconds) * 1000000));
                stream_set_timeout($stream, $seconds, $microseconds);
                $chunk = fread($stream, min(8192, $remainingBytes));
                $metadata = stream_get_meta_data($stream);
                if (!empty($metadata['timed_out'])) {
                    throw new \RuntimeException('The remote file download timed out.');
                }
                if (false === $chunk) {
                    return [false, $headers];
                }
                if ('' === $chunk) {
                    usleep(1000);
                    continue;
                }

                $content .= $chunk;
                $remainingBytes -= strlen($chunk);
            }

            if (microtime(true) >= $deadline) {
                throw new \RuntimeException('The remote file download timed out.');
            }

            return [$content, $headers];
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param array<int, string> $headers
     */
    private function getHttpStatus(array $headers): ?int
    {
        $status = null;
        foreach ($headers as $header) {
            if (1 === preg_match('/^HTTP\/\S+\s+(\d{3})(?:\s|$)/i', $header, $matches)) {
                $status = (int) $matches[1];
            }
        }

        return $status;
    }
}
