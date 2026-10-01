<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class BrandLogoUploader
{
    private const ALLOWED_EXTENSIONS = ['jpg', 'png', 'webp'];

    public function __construct(
        #[Autowire('%branding_directory%')]
        private readonly string $brandingDirectory
    ) {
    }

    public function upload(UploadedFile $file): string
    {
        $extension = strtolower((string) $file->guessExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;

        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            throw new FileException('Format de logo non pris en charge.');
        }

        if (!is_dir($this->brandingDirectory)
            && !mkdir($this->brandingDirectory, 0775, true)
            && !is_dir($this->brandingDirectory)) {
            throw new FileException('Impossible de créer le dossier des logos.');
        }

        $filename = sprintf('logo-%s.%s', bin2hex(random_bytes(12)), $extension);
        $file->move($this->brandingDirectory, $filename);

        return $filename;
    }
}
