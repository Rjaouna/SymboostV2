<?php

namespace App\Service;

use App\Entity\SimType;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class SimTypeVisuals
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/public/uploads/sim-types')]
        private readonly string $directory,
        private readonly SimOrderAvailability $availability,
        private readonly LoggerInterface $logger,
    ) {}

    public function path(SimType $type): string
    {
        $filename = $type->getImageFilename();
        return $filename !== null && preg_match('/^sim-[a-f0-9]{32}\.(png|jpg|webp)$/D', $filename)
            ? 'uploads/sim-types/'.$filename : $this->defaultPath($type);
    }

    public function defaultPath(SimType $type): string
    {
        $code = mb_strtolower((string) $type->getCode().' '.(string) $type->getNom());
        $variant = $type->isGiftOnly() || str_contains($code, 'offert') ? 'offert' : ($this->availability->getDenomination($type) ?? 'standard');
        return 'img/sim-types/sim-'.$variant.'.svg';
    }

    public function upload(UploadedFile $file): string
    {
        $image = @getimagesize($file->getPathname());
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!$file->isValid() || !$image || !isset($extensions[$image['mime']]) || !isset($extensions[$file->getMimeType()])
            || $file->getSize() > 5_000_000 || $image[0] > 6000 || $image[1] > 6000) {
            throw new FileException('Choisissez une image PNG, JPG ou WebP de 5 Mo maximum et de 6 000 pixels par côté maximum.');
        }
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new FileException('Le dossier des visuels n’est pas disponible.');
        }
        $filename = 'sim-'.bin2hex(random_bytes(16)).'.'.$extensions[$image['mime']];
        $file->move($this->directory, $filename);
        return $filename;
    }

    public function remove(?string $filename): bool
    {
        if ($filename === null || !preg_match('/^sim-[a-f0-9]{32}\.(png|jpg|webp)$/D', $filename)) { return true; }
        $path = $this->directory.DIRECTORY_SEPARATOR.$filename;
        if (is_file($path) && !@unlink($path)) {
            $this->logger->warning('Impossible de supprimer un ancien visuel SIM.', ['filename' => $filename]);
            return false;
        }
        return true;
    }
}
