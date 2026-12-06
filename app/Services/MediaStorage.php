<?php

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MediaStorage
{
    public function defaultDiskName(): string
    {
        $disk = config('filesystems.default', 'local');

        if (! is_string($disk) || $disk === '') {
            throw new RuntimeException('The default filesystem disk is not configured.');
        }

        return $disk;
    }

    public function diskName(mixed $disk): string
    {
        if ($disk === null || $disk === '') {
            return 'local';
        }

        if (! is_string($disk)) {
            throw new RuntimeException('The stored filesystem disk name is invalid.');
        }

        return $disk;
    }

    public function exists(mixed $disk, mixed $path): bool
    {
        return is_string($path)
            && $path !== ''
            && Storage::disk($this->diskName($disk))->exists($path);
    }

    public function copy(string $sourceDisk, string $sourcePath, string $destinationDisk, string $destinationPath): void
    {
        $stream = Storage::disk($sourceDisk)->readStream($sourcePath);

        if (! is_resource($stream)) {
            throw new RuntimeException('The source object could not be opened for copying.');
        }

        try {
            if (! Storage::disk($destinationDisk)->writeStream($destinationPath, $stream)) {
                throw new RuntimeException('The object could not be copied to the destination disk.');
            }
        } finally {
            fclose($stream);
        }
    }

    public function withLocalPath(string $disk, string $path, Closure $callback): mixed
    {
        if ($disk === 'local') {
            return $callback(Storage::disk($disk)->path($path));
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'sora-media-');

        if ($temporaryPath === false) {
            throw new RuntimeException('A temporary file could not be created for the object.');
        }

        try {
            $source = Storage::disk($disk)->readStream($path);

            if (! is_resource($source)) {
                throw new RuntimeException('The object could not be opened for local processing.');
            }

            try {
                $destination = fopen($temporaryPath, 'wb');

                if (! is_resource($destination)) {
                    throw new RuntimeException('The temporary file could not be opened for writing.');
                }

                try {
                    if (stream_copy_to_stream($source, $destination) === false) {
                        throw new RuntimeException('The object could not be copied to a temporary file.');
                    }
                } finally {
                    fclose($destination);
                }
            } finally {
                fclose($source);
            }

            return $callback($temporaryPath);
        } finally {
            if (is_file($temporaryPath) && ! @unlink($temporaryPath)) {
                Log::warning('A temporary media file could not be removed.', [
                    'path' => $temporaryPath,
                ]);
            }
        }
    }
}
