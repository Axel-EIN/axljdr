<?php
namespace App\Service;

use App\Service\Uploader;
use App\Service\ImageNormalizer;
use App\Service\NameTagger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

class FileHandler extends AbstractController
{
    private $uploader;
    private $imageNormalizer;
    private $nameTagger;

    public function __construct(Uploader $uploader, ImageNormalizer $imageNormalizer, NameTagger $nameTagger)
    {
        $this->uploader = $uploader;
        $this->imageNormalizer = $imageNormalizer;
        $this->nameTagger = $nameTagger;
    }

    public function handle($file, $previousFile, $prefix, $folder, ?string $preset = null)
    {
        $this->checkFolder($folder);
        $root = $this->getParameter('image_directory');

        if (empty($file)) {
            $this->delete($previousFile, $folder, $root);

            return null;
        }

        $newFilename = $this->uploader->upload($file, $prefix, $folder, $previousFile);

        if ($newFilename === null) {
            return $previousFile;
        }

        $overwritten = basename((string) $previousFile) === $newFilename;

        if ($preset !== null && $this->imageNormalizer->hasPreset($preset)) {
            $absolutePath = $root . '/' . $folder . '/' . $newFilename;
            $normalizedPath = $this->imageNormalizer->normalize($absolutePath, $preset);

            if ($normalizedPath === null) {
                $this->delete($newFilename, $folder, $root);
                $this->addFlash('danger', 'L\'image n\'a pas pu être traitée. Essayez avec une autre image.');

                return $overwritten ? null : $previousFile;
            }

            $newFilename = basename($normalizedPath);
        }

        if (basename((string) $previousFile) !== $newFilename) {
            $this->delete($previousFile, $folder, $root, $newFilename);
        }

        $newPath = 'assets/img/' . $folder . '/' . $newFilename;

        if (!empty($previousFile) && $previousFile !== $newPath) {
            $this->nameTagger->replacePath($previousFile, $newPath);
        }

        return $newPath;
    }

    public function update($file, ?string $current, bool $remove, string $prefix, string $folder, ?string $preset = null): ?string
    {
        if (empty($file) && !$remove) {
            return $current;
        }

        return $this->handle($file, $current, $prefix, $folder, $preset);
    }

    public function handlePdf($file, $previousFile, $prefix, $folder): ?string
    {
        $this->checkFolder($folder);
        $root = $this->getParameter('pdf_directory');

        if (empty($file)) {
            $this->delete($previousFile, $folder, $root);

            return null;
        }

        $newFilename = $this->uploader->upload($file, $prefix, $folder, $previousFile, $root);

        if ($newFilename === null) {
            return $previousFile;
        }

        if (basename((string) $previousFile) !== $newFilename) {
            $this->delete($previousFile, $folder, $root);
        }

        return $folder . '/' . $newFilename;
    }

    public function updatePdf($file, ?string $current, bool $remove, string $prefix, string $folder): ?string
    {
        if (empty($file) && !$remove) {
            return $current;
        }

        return $this->handlePdf($file, $current, $prefix, $folder);
    }

    private function checkFolder(string $folder): void
    {
        if (!preg_match('/^[a-zA-Z0-9\-]+$/', $folder)) {
            throw new \InvalidArgumentException('Nom de dossier invalide');
        }
    }

    private function delete(?string $previousFile, string $folder, string $root, ?string $keptFile = null): void
    {
        if (empty($previousFile)) {
            return;
        }

        $path = $root . '/' . $folder . '/' . basename($previousFile);

        if (is_dir($path)) {
            return;
        }

        $paths = array_merge([$path], $this->imageNormalizer->reducedPaths($path));

        if ($keptFile !== null) {
            $keptExtension = '.' . pathinfo($keptFile, PATHINFO_EXTENSION);
            $keptReduced = array_filter(
                $this->imageNormalizer->reducedPaths($root . '/' . $folder . '/' . $keptFile),
                fn (string $reduced) => str_ends_with($reduced, $keptExtension)
            );
            $paths = array_diff($paths, $keptReduced);
        }

        (new Filesystem())->remove($paths);
    }
}
