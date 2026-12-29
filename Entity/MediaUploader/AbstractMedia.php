<?php

namespace EasyApiBundle\Entity\MediaUploader;

use Doctrine\ORM\Mapping as ORM;
use EasyApiBundle\Entity\AbstractBaseUniqueEntity;
use EasyApiBundle\Services\MediaUploader\FileManager;
use Nelmio\ApiDocBundle\Attribute\Ignore;
use Ramsey\Uuid\UuidInterface;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Serializer\Annotation\Groups;
use Vich\UploaderBundle\Naming\OrignameNamer;

#[ORM\MappedSuperclass]
abstract class AbstractMedia extends AbstractBaseUniqueEntity implements FileManagerAwareInterface
{
    /** Directory namer service to use */
    protected const ?string directoryNamer = null;

    public static array $mimeTypes = [];

    public static ?string $maxsize = null;

    public static bool $isImage = false;

    public static ?int $minWidth = null;

    public static ?int $minHeight = null;

    public static ?int $maxWidth = null;

    public static ?int $maxHeight = null;

    public static ?int $minRatio = null;

    public static ?int $maxRatio = null;

    /**
     * File namer to use: custom service or Vich namer
     * @see Vich namers : https://github.com/dustin10/VichUploaderBundle/blob/master/docs/namers.md
     */
    protected const string fileNamer = OrignameNamer::class;

    #[ORM\Column(name: 'uuid', type: 'uuid', length: 255, nullable: false)]
    #[Groups(['abstract_media_full', 'abstract_media_short', 'abstract_media_uuid'])]
    protected ?UuidInterface $uuid;

    #[ORM\Column(name: 'filename', type: 'string', length: 255, nullable: true)]
    #[Groups(['abstract_media_full', 'abstract_media_short', 'abstract_media_filename'])]
    protected ?string $filename = null;

    #[ORM\Column(name: 'original_filename', type: 'string', length: 255, nullable: true)]
    #[Groups(['abstract_media_full', 'abstract_media_original_filename'])]
    protected ?string $originalFilename = null;

    protected ?File $file = null;

    protected ?string $directoryName = null;

    protected ?string $directoryValue = null;

    #[Groups(['abstract_media_full', 'abstract_media_container_entity'])]
    protected ?AbstractBaseUniqueEntity $containerEntity = null;

    protected ?FileManager $fileManager = null;

    public function setFileManager(FileManager $fileManager): void
    {
        $this->fileManager = $fileManager;
    }

    /**
     * Clone entity by cloning file too.
     */
    public function __clone()
    {
        parent::__clone();

        if (null === $this->originalFilename) {
            $this->originalFilename = $this->getClonedFilename();
        }

        if (null !== $this->fileManager) {
            $tmpFilePath = '/tmp/' . md5(uniqid());
            $filePath = $this->fileManager->getFileSystemPath($this);
            if (file_exists($filePath)) {
                $fileData = file_get_contents($filePath);
                (new Filesystem())->dumpFile($tmpFilePath, $fileData);
                $mimeType = finfo_buffer(finfo_open(), $fileData, FILEINFO_MIME_TYPE);

                $this->setFile(new UploadedFile($tmpFilePath, $this->getClonedFilename(), $mimeType, null, true));
            }
        }
    }

    protected function getClonedFilename(): ?string
    {
        if (null !== $this->originalFilename) {
            return $this->getOriginalFilename();
        } elseif (OrignameNamer::class === static::fileNamer) {
            return preg_replace('/^[a-zA-Z0-9]+_/', '', $this->getFilename());
        }

        return $this->getFilename();
    }

    public function getFilename(): ?string
    {
        return $this->filename;
    }

    public function setFilename(?string $filename): void
    {
        $this->filename = $filename;
    }

    public function getOriginalFilename(): ?string
    {
        return $this->originalFilename;
    }

    public function setOriginalFilename(?string $originalFilename): void
    {
        $this->originalFilename = $originalFilename;
    }

    #[Ignore]
    public function getFile(): ?File
    {
        return $this->file;
    }

    public function setFile(?File $file): void
    {
        $this->file = $file;
    }

    public function getDirectoryName(): ?string
    {
        return $this->directoryName;
    }

    public function setDirectoryName(string $directoryName): void
    {
        $this->directoryName = $directoryName;
    }

    public function getDirectoryValue(): ?string
    {
        return $this->directoryValue;
    }

    /**
     * @param string $directoryValue
     */
    public function setDirectoryValue(string $directoryValue): void
    {
        $this->directoryValue = $directoryValue;
    }

    /**
     * @return MediaContainerInterface
     */
    public function getContainerEntity(): MediaContainerInterface
    {
        return $this->containerEntity;
    }

    public function setContainerEntity(MediaContainerInterface $containerEntity): void
    {
        $this->containerEntity = $containerEntity;
    }

    public function getDirectoryNamer(): ?string
    {
        return static::directoryNamer;
    }

    public function getFileNamer(): ?string
    {
        return static::fileNamer;
    }

    /**
     * Implement this if you want to use vich file namer "PropertyNamer"
     */
    public function generateFileName(): string
    {
        return 'you_must_implement_generateFileName_method';
    }

    public static function getMimeTypes(): array
    {
        return static::$mimeTypes;
    }

    public static function getMaxSize(): ?string
    {
        return static::$maxsize;
    }

    public static function isImage(): ?bool
    {
        return static::$isImage;
    }

    public static function getMinWidth(): ?int
    {
        return static::$minWidth;
    }

    public static function getMinHeight(): ?int
    {
        return static::$minHeight;
    }

    public static function getMaxWidth(): ?int
    {
        return static::$maxWidth;
    }

    public static function getMaxHeight(): ?int
    {
        return static::$maxHeight;
    }

    public static function getMinRatio(): ?int
    {
        return static::$minRatio;
    }

    public static function getMaxRatio(): ?int
    {
        return static::$maxRatio;
    }
}
