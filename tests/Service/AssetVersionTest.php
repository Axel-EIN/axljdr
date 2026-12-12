<?php

namespace App\Tests\Service;

use App\Service\AssetVersion;
use PHPUnit\Framework\TestCase;

class AssetVersionTest extends TestCase
{
    private $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/asset-version-' . uniqid();
        mkdir($this->directory . '/css', 0777, true);
        file_put_contents($this->directory . '/css/site.css', 'body {}');
        touch($this->directory . '/css/site.css', 1700000000);
    }

    protected function tearDown(): void
    {
        unlink($this->directory . '/css/site.css');
        rmdir($this->directory . '/css');
        rmdir($this->directory);
    }

    public function testVersionIsTheFileModificationTime(): void
    {
        $this->assertSame('/css/site.css?v=1700000000', (new AssetVersion($this->directory))->applyVersion('/css/site.css'));
    }

    public function testVersionIsAddedToAnExistingQuery(): void
    {
        $this->assertSame('css/site.css?theme=dark&v=1700000000', (new AssetVersion($this->directory))->applyVersion('css/site.css?theme=dark'));
    }

    public function testMissingFileHasNoVersion(): void
    {
        $assetVersion = new AssetVersion($this->directory);

        $this->assertSame('', $assetVersion->getVersion('css/missing.css'));
        $this->assertSame('css/missing.css', $assetVersion->applyVersion('css/missing.css'));
    }
}
