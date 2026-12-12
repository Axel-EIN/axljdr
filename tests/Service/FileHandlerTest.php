<?php

namespace App\Tests\Service;

use App\Service\FileHandler;
use App\Service\ImageNormalizer;
use App\Service\NameTagger;
use App\Service\Uploader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class FileHandlerTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/file-handler-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/lieux', 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->root);
    }

    public function testReplacementConvertedToPreviousFormatKeepsNewImage(): void
    {
        $this->image('lieu-alentours.jpg', IMAGETYPE_JPEG);
        $this->image('lieu-alentours.png', IMAGETYPE_PNG);

        $path = $this->handler('lieu-alentours.png')->handle($this->upload(), 'assets/img/lieux/lieu-alentours.jpg', 'lieu-alentours', 'lieux', 'map1920');

        $this->assertSame('assets/img/lieux/lieu-alentours.jpg', $path);
        $this->assertFileExists($this->root . '/lieux/lieu-alentours.jpg');
        $this->assertFileExists($this->root . '/lieux/lieu-alentours-reduced.jpg');
        $this->assertFileDoesNotExist($this->root . '/lieux/lieu-alentours.png');
    }

    public function testReplacementUnderNewNameDeletesPreviousImage(): void
    {
        $this->image('ancien-nom.jpg', IMAGETYPE_JPEG);
        $this->image('lieu-alentours.png', IMAGETYPE_PNG);

        $path = $this->handler('lieu-alentours.png')->handle($this->upload(), 'assets/img/lieux/ancien-nom.jpg', 'lieu-alentours', 'lieux', 'map1920');

        $this->assertSame('assets/img/lieux/lieu-alentours.jpg', $path);
        $this->assertFileExists($this->root . '/lieux/lieu-alentours.jpg');
        $this->assertFileDoesNotExist($this->root . '/lieux/ancien-nom.jpg');
    }

    public function testReplacementConvertedToNewFormatKeepsNewReducedImage(): void
    {
        $this->image('lieu-alentours.png', IMAGETYPE_PNG);

        $path = $this->handler('lieu-alentours.png')->handle($this->upload(), 'assets/img/lieux/lieu-alentours.png', 'lieu-alentours', 'lieux', 'map1920');

        $this->assertSame('assets/img/lieux/lieu-alentours.jpg', $path);
        $this->assertFileExists($this->root . '/lieux/lieu-alentours.jpg');
        $this->assertFileExists($this->root . '/lieux/lieu-alentours-reduced.jpg');
        $this->assertFileDoesNotExist($this->root . '/lieux/lieu-alentours.png');
    }

    public function testReplacementInOtherFormatDeletesPreviousReducedImage(): void
    {
        $this->image('mon.png', IMAGETYPE_PNG);
        $this->image('mon-reduced.png', IMAGETYPE_PNG);
        $this->image('mon.webp', IMAGETYPE_WEBP);

        $path = $this->handler('mon.webp')->handle($this->upload(), 'assets/img/lieux/mon.png', 'mon', 'lieux', 'square320');

        $this->assertSame('assets/img/lieux/mon.webp', $path);
        $this->assertFileDoesNotExist($this->root . '/lieux/mon.png');
        $this->assertFileDoesNotExist($this->root . '/lieux/mon-reduced.png');
        $this->assertFileExists($this->root . '/lieux/mon.webp');
        $this->assertFileExists($this->root . '/lieux/mon-reduced.webp');
    }

    public function testImageWithoutFileOrRemovalKeepsCurrent(): void
    {
        $this->image('mon.png', IMAGETYPE_PNG);

        $path = $this->handler('mon.png')->update(null, 'assets/img/lieux/mon.png', false, 'mon', 'lieux', 'square320');

        $this->assertSame('assets/img/lieux/mon.png', $path);
        $this->assertFileExists($this->root . '/lieux/mon.png');
    }

    public function testImageRemovalDeletesCurrent(): void
    {
        $this->image('mon.png', IMAGETYPE_PNG);

        $path = $this->handler('mon.png')->update(null, 'assets/img/lieux/mon.png', true, 'mon', 'lieux', 'square320');

        $this->assertNull($path);
        $this->assertFileDoesNotExist($this->root . '/lieux/mon.png');
    }

    public function testImageNewFileWinsOverRemoval(): void
    {
        $this->image('ancien.png', IMAGETYPE_PNG);
        $this->image('mon.webp', IMAGETYPE_WEBP);

        $path = $this->handler('mon.webp')->update($this->upload(), 'assets/img/lieux/ancien.png', true, 'mon', 'lieux', 'square320');

        $this->assertSame('assets/img/lieux/mon.webp', $path);
        $this->assertFileExists($this->root . '/lieux/mon.webp');
        $this->assertFileDoesNotExist($this->root . '/lieux/ancien.png');
    }

    public function testPdfWithoutFileOrRemovalKeepsCurrent(): void
    {
        $this->pdf('regle.pdf');

        $path = $this->handler('regle.pdf')->updatePdf(null, 'rules/regle.pdf', false, 'regle', 'rules');

        $this->assertSame('rules/regle.pdf', $path);
        $this->assertFileExists($this->root . '/rules/regle.pdf');
    }

    public function testPdfRemovalDeletesCurrent(): void
    {
        $this->pdf('regle.pdf');

        $path = $this->handler('regle.pdf')->updatePdf(null, 'rules/regle.pdf', true, 'regle', 'rules');

        $this->assertNull($path);
        $this->assertFileDoesNotExist($this->root . '/rules/regle.pdf');
    }

    public function testPdfNewFileWinsOverRemoval(): void
    {
        $this->pdf('ancien.pdf');
        $this->pdf('regle.pdf');

        $path = $this->handler('regle.pdf')->updatePdf($this->upload(), 'rules/ancien.pdf', true, 'regle', 'rules');

        $this->assertSame('rules/regle.pdf', $path);
        $this->assertFileExists($this->root . '/rules/regle.pdf');
        $this->assertFileDoesNotExist($this->root . '/rules/ancien.pdf');
    }

    private function handler(string $uploadedName): FileHandler
    {
        $uploader = $this->createMock(Uploader::class);
        $uploader->method('upload')->willReturn($uploadedName);

        $container = new Container(new ParameterBag(['image_directory' => $this->root, 'pdf_directory' => $this->root]));
        $container->set('parameter_bag', $container->getParameterBag());

        $handler = new FileHandler($uploader, new ImageNormalizer($this->root), $this->createMock(NameTagger::class));
        $handler->setContainer($container);

        return $handler;
    }

    private function upload(): UploadedFile
    {
        return new UploadedFile(__FILE__, 'plan.png', null, null, true);
    }

    private function pdf(string $name): void
    {
        (new Filesystem())->dumpFile($this->root . '/rules/' . $name, '%PDF-1.4');
    }

    private function image(string $name, int $format): void
    {
        $image = imagecreatetruecolor(40, 20);
        $path = $this->root . '/lieux/' . $name;

        match ($format) {
            IMAGETYPE_PNG => imagepng($image, $path),
            IMAGETYPE_WEBP => imagewebp($image, $path),
            default => imagejpeg($image, $path),
        };
        imagedestroy($image);
    }
}
