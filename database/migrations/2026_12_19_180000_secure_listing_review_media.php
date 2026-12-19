<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Facades\\Storage;

return new class extends Migration
{
    /**
     * Move legacy public review attachments into the private local disk.
     * The public copy is deleted only after the private copy is verified.
     */
    public function up(): void
    {
        $public = Storage::disk('public');
        $private = Storage::disk('local');

        DB::table('listing_review_images')
            ->select(['id', 'image_path'])
            ->orderBy('id')
            ->chunkById(100, function ($images) use ($public, $private): void {
                foreach ($images as $image) {
                    $path = ltrim((string) $image->image_path, '/');

                    if ($path === '' || ! $public->exists($path)) {
                        continue;
                    }

                    if (! $private->exists($path)) {
                        $stream = $public->readStream($path);

                        if ($stream === false) {
                            throw new RuntimeException("Unable to read legacy listing review image: {$path}");
                        }

                        try {
                            if (! $private->put($path, $stream) || ! $private->exists($path)) {
                                throw new RuntimeException("Unable to secure listing review image: {$path}");
                            }
                        } finally {
                            if (is_resource($stream)) {
                                fclose($stream);
                            }
                        }
                    }

                    $public->delete($path);
                }
            });
    }

    /**
     * Intentionally irreversible: copying media back to a public disk would
     * re-expose attachments belonging to reviews that may have been hidden.
     */
    public function down(): void
    {
        // No-op by design. Private review media must never be made public again.
    }
};
