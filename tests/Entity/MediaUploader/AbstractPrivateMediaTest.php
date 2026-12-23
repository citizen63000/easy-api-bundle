<?php

declare(strict_types=1);

namespace EasyApiBundle\Tests\Entity\MediaUploader;

use EasyApiBundle\Entity\MediaUploader\AbstractPrivateMedia;
use EasyApiBundle\Tests\Fixtures\Media\TestPrivateMedia;
use PHPUnit\Framework\TestCase;

final class AbstractPrivateMediaTest extends TestCase
{
    public function testDownloadRouteNameAddsDownloadSuffix(): void
    {
        self::assertSame('api_media_download', TestPrivateMedia::getDownloadRouteName());
    }

    public function testDownloadRouteNameIsNullWhenRouteIsNotConfigured(): void
    {
        self::assertNull(PrivateMediaWithoutDownloadRoute::getDownloadRouteName());
    }
}

final class PrivateMediaWithoutDownloadRoute extends AbstractPrivateMedia
{
}
