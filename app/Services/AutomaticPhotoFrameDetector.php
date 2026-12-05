<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use SplQueue;
use Throwable;

class AutomaticPhotoFrameDetector
{
    private const MAX_ANALYSIS_SIDE = 800;

    private const MAX_CANDIDATES = 12;

    public function detect(UploadedFile $png): array
    {
        if (! function_exists('imagecreatefrompng')) {
            throw new RuntimeException('Ekstensi GD diperlukan untuk mendeteksi frame PNG.');
        }

        $source = $this->loadPng($png);
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, self::MAX_ANALYSIS_SIDE / max($width, $height));
        $analysisWidth = max(1, (int) round($width * $scale));
        $analysisHeight = max(1, (int) round($height * $scale));
        $analysis = imagecreatetruecolor($analysisWidth, $analysisHeight);

        if (! $analysis) {
            imagedestroy($source);
            throw new RuntimeException('Gambar analisis PNG tidak dapat dibuat.');
        }

        imagealphablending($analysis, false);
        imagesavealpha($analysis, true);
        $resampled = imagecopyresampled(
            $analysis,
            $source,
            0,
            0,
            0,
            0,
            $analysisWidth,
            $analysisHeight,
            $width,
            $height,
        );
        imagedestroy($source);
        if (! $resampled) {
            imagedestroy($analysis);
            throw new RuntimeException('Gambar PNG tidak dapat disiapkan untuk analisis.');
        }

        try {
            return $this->detectComponents($analysis, $width, $height);
        } finally {
            imagedestroy($analysis);
        }
    }

    private function loadPng(UploadedFile $png): \GdImage
    {
        set_error_handler(static function (int $severity, string $message): never {
            throw new RuntimeException('PNG tidak dapat dibaca: '.$message);
        });

        try {
            $image = imagecreatefrompng($png->getRealPath());
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'png' => 'File PNG tidak dapat diproses. Pilih file PNG yang valid.',
            ]);
        } finally {
            restore_error_handler();
        }

        if (! $image instanceof \GdImage) {
            throw ValidationException::withMessages([
                'png' => 'File PNG tidak dapat diproses. Pilih file PNG yang valid.',
            ]);
        }

        return $image;
    }

    private function detectComponents(\GdImage $image, int $sourceWidth, int $sourceHeight): array
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $pixelCount = $width * $height;
        $mask = str_repeat("\0", $pixelCount);
        $transparentCount = 0;

        for ($y = 0; $y < $height; $y++) {
            $rowOffset = $y * $width;

            for ($x = 0; $x < $width; $x++) {
                $alpha = (imagecolorat($image, $x, $y) >> 24) & 0x7F;
                if ($alpha >= 112) {
                    $transparentCount++;
                } else {
                    $mask[$rowOffset + $x] = "\1";
                }
            }
        }

        if ($transparentCount === 0) {
            return $this->emptyResult(
                $sourceWidth,
                $sourceHeight,
                'PNG tidak memiliki area transparan yang jelas. Tambahkan frame secara manual.',
            );
        }

        $minimumArea = max(64, (int) ceil($pixelCount * 0.004));
        $minimumWidth = max(8, (int) ceil($width * 0.035));
        $minimumHeight = max(8, (int) ceil($height * 0.035));
        $components = [];

        for ($index = 0; $index < $pixelCount; $index++) {
            if ($mask[$index] !== "\0") {
                continue;
            }

            $queue = new SplQueue;
            $queue->enqueue($index);
            $mask[$index] = "\2";
            $area = 0;
            $minX = $width;
            $minY = $height;
            $maxX = 0;
            $maxY = 0;
            $touchesEdge = false;

            while (! $queue->isEmpty()) {
                $current = $queue->dequeue();
                $x = $current % $width;
                $y = intdiv($current, $width);
                $area++;
                $minX = min($minX, $x);
                $minY = min($minY, $y);
                $maxX = max($maxX, $x);
                $maxY = max($maxY, $y);
                $touchesEdge = $touchesEdge
                    || $x === 0
                    || $y === 0
                    || $x === $width - 1
                    || $y === $height - 1;

                for ($neighborY = max(0, $y - 1); $neighborY <= min($height - 1, $y + 1); $neighborY++) {
                    $rowOffset = $neighborY * $width;

                    for ($neighborX = max(0, $x - 1); $neighborX <= min($width - 1, $x + 1); $neighborX++) {
                        $neighbor = $rowOffset + $neighborX;
                        if ($mask[$neighbor] === "\0") {
                            $mask[$neighbor] = "\2";
                            $queue->enqueue($neighbor);
                        }
                    }
                }
            }

            $componentWidth = $maxX - $minX + 1;
            $componentHeight = $maxY - $minY + 1;
            $boundsArea = $componentWidth * $componentHeight;
            $aspectRatio = $componentWidth / $componentHeight;
            $fillRatio = $area / $boundsArea;

            if (
                $touchesEdge
                || $area < $minimumArea
                || $componentWidth < $minimumWidth
                || $componentHeight < $minimumHeight
                || $fillRatio < 0.68
                || $aspectRatio < 0.16
                || $aspectRatio > 6.25
            ) {
                continue;
            }

            $components[] = [
                'x' => $minX / $width,
                'y' => $minY / $height,
                'width' => $componentWidth / $width,
                'height' => $componentHeight / $height,
                'area' => $area,
                'aspect_ratio' => $aspectRatio,
                'fill_ratio' => $fillRatio,
            ];
        }

        usort($components, static fn (array $first, array $second): int => [$first['y'], $first['x']] <=> [$second['y'], $second['x']]
        );

        $candidateCount = count($components);
        $tooManyCandidates = $candidateCount > self::MAX_CANDIDATES;
        $components = array_slice($components, 0, self::MAX_CANDIDATES);

        $alignedCount = 0;
        foreach ($components as $index => $component) {
            $centerX = $component['x'] + $component['width'] / 2;
            $centerY = $component['y'] + $component['height'] / 2;

            foreach ($components as $otherIndex => $other) {
                if ($index === $otherIndex) {
                    continue;
                }

                $otherCenterX = $other['x'] + $other['width'] / 2;
                $otherCenterY = $other['y'] + $other['height'] / 2;

                if (abs($centerX - $otherCenterX) <= 0.12 || abs($centerY - $otherCenterY) <= 0.12) {
                    $alignedCount++;
                    break;
                }
            }
        }

        $shownCandidateCount = count($components);
        $averageFill = $shownCandidateCount > 0
            ? array_sum(array_column($components, 'fill_ratio')) / $shownCandidateCount
            : 0;
        $alignmentRatio = $shownCandidateCount > 0 ? $alignedCount / $shownCandidateCount : 0;
        $confidence = min(1, max(0, 0.55 * $averageFill + 0.45 * $alignmentRatio));
        $detected = ! $tooManyCandidates
            && $shownCandidateCount >= 2
            && $alignmentRatio >= 0.5
            && $confidence >= 0.76;

        $slots = array_map(static fn (array $component): array => [
            'x' => round($component['x'], 6),
            'y' => round($component['y'], 6),
            'width' => round($component['width'], 6),
            'height' => round($component['height'], 6),
        ], $components);

        return [
            'detected' => $detected,
            'confidence' => round($confidence, 3),
            'width' => $sourceWidth,
            'height' => $sourceHeight,
            'analysis_width' => $width,
            'analysis_height' => $height,
            'slots' => $slots,
            'message' => $tooManyCandidates
                ? 'Terdapat '.$candidateCount.' kandidat; hanya 12 pertama ditampilkan. Hapus elemen yang bukan frame atau gunakan koreksi manual.'
                : ($detected
                    ? 'Terdeteksi '.$shownCandidateCount.' kandidat frame. Tinjau dan konfirmasi posisi sebelum menyimpan.'
                    : 'Deteksi otomatis tidak menemukan frame dengan keyakinan memadai. Periksa kandidat atau gunakan koreksi manual.'),
        ];
    }

    private function emptyResult(int $width, int $height, string $message): array
    {
        return [
            'detected' => false,
            'confidence' => 0,
            'width' => $width,
            'height' => $height,
            'analysis_width' => null,
            'analysis_height' => null,
            'slots' => [],
            'message' => $message,
        ];
    }
}
