<?php

namespace Tests\Unit;

use App\Services\AutomaticPhotoFrameDetector;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AutomaticPhotoFrameDetectorTest extends TestCase
{
    #[DataProvider('frameLayouts')]
    public function test_detects_portrait_and_landscape_templates_with_two_to_six_frames(
        int $count,
        bool $portrait,
    ): void {
        $width = $portrait ? 600 : 1800;
        $height = $portrait ? 1800 : 600;
        $result = app(AutomaticPhotoFrameDetector::class)->detect(
            $this->createPng($width, $height, $this->regularFrames($count, $portrait)),
        );

        $this->assertTrue($result['detected']);
        $this->assertCount($count, $result['slots']);
        $this->assertSame($width, $result['width']);
        $this->assertSame($height, $result['height']);

        foreach ($result['slots'] as $slot) {
            $this->assertGreaterThan(0, $slot['width']);
            $this->assertGreaterThan(0, $slot['height']);
            $this->assertLessThanOrEqual(1, $slot['x'] + $slot['width']);
            $this->assertLessThanOrEqual(1, $slot['y'] + $slot['height']);
        }

        $sortedSlots = $result['slots'];
        usort($sortedSlots, static fn (array $first, array $second): int => [$first['y'], $first['x']] <=> [$second['y'], $second['x']]
        );
        $this->assertSame($sortedSlots, $result['slots']);
    }

    public static function frameLayouts(): array
    {
        $layouts = [];
        foreach ([2, 3, 4, 6] as $count) {
            $layouts['portrait_'.$count] = [$count, true];
            $layouts['landscape_'.$count] = [$count, false];
        }

        return $layouts;
    }

    public function test_different_frame_sizes_are_detected_and_small_decorative_transparency_is_ignored(): void
    {
        $frames = [
            ['x' => 80, 'y' => 70, 'width' => 440, 'height' => 260],
            ['x' => 105, 'y' => 390, 'width' => 390, 'height' => 280],
            ['x' => 90, 'y' => 730, 'width' => 420, 'height' => 300],
        ];
        $frames[] = ['x' => 525, 'y' => 1500, 'width' => 30, 'height' => 30];

        $result = app(AutomaticPhotoFrameDetector::class)->detect(
            $this->createPng(600, 1800, $frames),
        );

        $this->assertTrue($result['detected']);
        $this->assertCount(3, $result['slots']);
        $this->assertNotSame($result['slots'][0]['height'], $result['slots'][1]['height']);
    }

    public function test_opaque_png_and_unclear_transparency_do_not_produce_guessed_frames(): void
    {
        $detector = app(AutomaticPhotoFrameDetector::class);
        $opaque = $detector->detect($this->createPng(600, 1800, [], false));
        $oneFrame = $detector->detect($this->createPng(600, 1800, [
            ['x' => 80, 'y' => 100, 'width' => 440, 'height' => 500],
        ]));
        $edgeTransparency = $detector->detect($this->createPng(600, 1800, [], true));

        $this->assertFalse($opaque['detected']);
        $this->assertSame([], $opaque['slots']);
        $this->assertStringContainsString('manual', $opaque['message']);
        $this->assertFalse($oneFrame['detected']);
        $this->assertCount(1, $oneFrame['slots']);
        $this->assertFalse($edgeTransparency['detected']);
        $this->assertSame([], $edgeTransparency['slots']);
    }

    private function regularFrames(int $count, bool $portrait): array
    {
        $frames = [];
        $gap = 24;

        if ($portrait) {
            $width = 420;
            $height = (int) floor((1680 - $gap * ($count - 1)) / $count);
            foreach (range(0, $count - 1) as $index) {
                $frames[] = [
                    'x' => 90,
                    'y' => 60 + $index * ($height + $gap),
                    'width' => $width,
                    'height' => $height,
                ];
            }

            return $frames;
        }

        $width = (int) floor((1680 - $gap * ($count - 1)) / $count);
        foreach (range(0, $count - 1) as $index) {
            $frames[] = [
                'x' => 60 + $index * ($width + $gap),
                'y' => 90,
                'width' => $width,
                'height' => 420,
            ];
        }

        return $frames;
    }

    private function createPng(int $width, int $height, array $frames, bool $transparent = true): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        $background = imagecolorallocatealpha($image, 245, 245, 245, $transparent ? 127 : 0);
        $opaque = imagecolorallocatealpha($image, 255, 255, 255, 0);
        $clear = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $background);

        if ($transparent) {
            foreach ($frames as $frame) {
                $left = $frame['x'];
                $top = $frame['y'];
                $right = $left + $frame['width'] - 1;
                $bottom = $top + $frame['height'] - 1;
                imagefilledrectangle($image, $left, $top, $right, $bottom, $opaque);
                if ($frame['width'] > 40 && $frame['height'] > 40) {
                    imagefilledrectangle($image, $left + 14, $top + 14, $right - 14, $bottom - 14, $clear);
                }
            }
        }

        ob_start();
        imagepng($image);
        $contents = ob_get_clean();
        imagedestroy($image);

        return UploadedFile::fake()->createWithContent('template.png', $contents);
    }
}
