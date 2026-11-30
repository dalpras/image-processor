<?php declare(strict_types=1);

namespace DalPraS\Tests\Image;

use DalPraS\Image\Handlers\ImageFit;
use DalPraS\Image\ImageProcessor;
use Imagick;
use ImagickPixel;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CacheInspectionTest extends TestCase
{
    public function testReadOnlyInspectionAndStrictGeneration(): void
    {
        $root = sys_get_temp_dir() . '/image-cache-' . bin2hex(random_bytes(6));
        mkdir($root);
        $original = $root . '/source.png';
        $fallback = $root . '/fallback.png';
        $im = new Imagick();
        $im->newImage(20, 10, new ImagickPixel('white'));
        $im->setImageFormat('png');
        $im->writeImage($original);
        $im->writeImage($fallback);
        $im->clear();
        $processor = new ImageProcessor($root);
        $options = ['outputDir' => $root . '/cache', 'outputExt' => 'webp', 'fallback' => $fallback,
            'operations' => [ImageFit::fitToTarget(60, 60, ImageFit::SCALE_MODE_FIT)]];
        try {
            self::assertNull($processor->findCached($original, $options));
            self::assertDirectoryDoesNotExist($options['outputDir']);
            $info = $processor->process($original, $options + ['allowFallback' => false]);
            self::assertSame($info->getPathname(), $processor->findCached($original, $options)?->getPathname());
            self::assertSame(60, $info->getWidth());
            self::assertSame(60, $info->getHeight());
            self::assertSame('image/webp', getimagesize($info->getPathname())['mime']);
            self::assertSame([], glob($options['outputDir'] . '/.image-*'));
            $missing = $root . '/missing.png';
            $processor->process($missing, $options); // normal public fallback
            self::assertNull($processor->findCached($missing, $options));
            self::assertFalse($processor->hasSource($missing));
            $this->expectException(RuntimeException::class);
            $processor->process($missing, $options + ['allowFallback' => false]);
        } finally {
            foreach (glob($options['outputDir'] . '/*') ?: [] as $file) {
                unlink($file);
            }
            if (is_dir($options['outputDir'])) rmdir($options['outputDir']);
            unlink($original);
            unlink($fallback);
            rmdir($root);
        }
    }
}
