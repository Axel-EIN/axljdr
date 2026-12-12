<?php

namespace App\Service;

use Symfony\Component\Asset\VersionStrategy\VersionStrategyInterface;

class AssetVersion implements VersionStrategyInterface
{
    private $publicDirectory;

    public function __construct(string $publicDirectory)
    {
        $this->publicDirectory = $publicDirectory;
    }

    public function getVersion(string $path): string
    {
        $file = $this->publicDirectory . '/' . ltrim((string) parse_url($path, PHP_URL_PATH), '/');

        return is_file($file) ? (string) filemtime($file) : '';
    }

    public function applyVersion(string $path): string
    {
        $version = $this->getVersion($path);

        if ($version === '') {
            return $path;
        }

        return $path . (strpos($path, '?') === false ? '?' : '&') . 'v=' . $version;
    }
}
