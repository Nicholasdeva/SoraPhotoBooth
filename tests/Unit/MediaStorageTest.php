<?php

namespace Tests\Unit;

use App\Services\MediaStorage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class MediaStorageTest extends TestCase
{
    public function test_default_disk_follows_filesystem_configuration(): void
    {
        config(['filesystems.default' => 'r2']);

        $this->assertSame('r2', app(MediaStorage::class)->defaultDiskName());
    }

    public function test_objects_can_be_copied_and_temporarily_materialized_from_non_local_disks(): void
    {
        Storage::fake('local');
        Storage::fake('r2');
        Storage::disk('local')->put('legacy/photo.jpg', 'photo-bytes');
        $mediaStorage = app(MediaStorage::class);
        $localPath = $mediaStorage->withLocalPath(
            'local',
            'legacy/photo.jpg',
            fn (string $path): string => $path,
        );

        $this->assertSame('photo-bytes', file_get_contents($localPath));
        $this->assertFileExists($localPath);

        $mediaStorage->copy('local', 'legacy/photo.jpg', 'r2', 'photos/copied.jpg');

        $this->assertSame('photo-bytes', Storage::disk('r2')->get('photos/copied.jpg'));

        $temporaryPath = null;
        $contents = $mediaStorage->withLocalPath(
            'r2',
            'photos/copied.jpg',
            function (string $path) use (&$temporaryPath): string {
                $temporaryPath = $path;

                return file_get_contents($path);
            },
        );

        $this->assertSame('photo-bytes', $contents);
        $this->assertIsString($temporaryPath);
        $this->assertFileDoesNotExist($temporaryPath);
    }

    public function test_temporary_file_is_removed_when_processing_fails(): void
    {
        Storage::fake('r2');
        Storage::disk('r2')->put('photos/failing.jpg', 'photo-bytes');
        $temporaryPath = null;

        try {
            app(MediaStorage::class)->withLocalPath(
                'r2',
                'photos/failing.jpg',
                function (string $path) use (&$temporaryPath): void {
                    $temporaryPath = $path;

                    throw new RuntimeException('processing failed');
                },
            );
            $this->fail('The processing exception was not propagated.');
        } catch (RuntimeException $exception) {
            $this->assertSame('processing failed', $exception->getMessage());
        }

        $this->assertIsString($temporaryPath);
        $this->assertFileDoesNotExist($temporaryPath);
    }
}
