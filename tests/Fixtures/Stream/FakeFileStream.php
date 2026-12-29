<?php

namespace EasyApiBundle\Tests\Fixtures\Stream;

final class FakeFileStream
{
    public static bool $failOpen = false;
    public static mixed $stat = ['size' => 1];
    public static bool $closed = false;
    public mixed $context = null;

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return !self::$failOpen;
    }

    public function url_stat(string $path, int $flags): array
    {
        $stat = array_merge(
            [2 => 0100444, 'mode' => 0100444],
            is_array(self::$stat) ? self::$stat : ['size' => 1]
        );
        if (isset($stat['size'])) {
            $stat[7] = $stat['size'];
        }

        return $stat;
    }

    public function stream_stat(): array|false
    {
        if (false === self::$stat) {
            return false;
        }

        return array_merge([2 => 0100444, 'mode' => 0100444], self::$stat);
    }

    public function stream_read(int $count): string
    {
        return '';
    }

    public function stream_eof(): bool
    {
        return true;
    }

    public function stream_close(): void
    {
        self::$closed = true;
    }

    public function stream_set_option(int $option, int $arg1, int $arg2): bool
    {
        return true;
    }
}
