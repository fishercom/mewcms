<?php

use App\Models\CmsMedia;
use App\Support\MediaLibrary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

/**
 * SVG files were stored without a width and height (getimagesize can't read them), so the
 * media picker showed only their weight. Fill them from each file's own tag.
 */
return new class extends Migration
{
    public function up(): void
    {
        CmsMedia::withTrashed()
            ->where('mime', 'image/svg+xml')
            ->where(fn ($query) => $query->whereNull('width')->orWhereNull('height'))
            ->each(function (CmsMedia $media): void {
                $disk = Storage::disk($media->disk ?: MediaLibrary::DISK);
                if (! $disk->exists($media->path)) {
                    return;
                }
                $size = MediaLibrary::svgDimensions((string) $disk->get($media->path));
                if ($size) {
                    $media->forceFill(['width' => $size[0], 'height' => $size[1]])->saveQuietly();
                }
            });
    }

    public function down(): void
    {
        // The sizes are true; nothing to undo
    }
};
