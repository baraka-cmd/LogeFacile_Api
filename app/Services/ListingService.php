<?php

namespace App\Services;

use App\Models\AnnonceImage;
use App\Models\Listing;
use App\Models\Visit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Services\NotificationService;

class ListingService
{
    public function __construct(
        private readonly NotificationService $notifications,
        private readonly VisitService $visits,
    ) {}

    public function create(array $data, int $ownerId): Listing
    {
        return Listing::create([
            ...$data,
            'owner_id' => $ownerId,
            'currency' => $data['currency'] ?? 'USD',
            'status' => 'draft',
        ]);
    }

    public function update(Listing $listing, array $data): Listing
    {
        $listing->update($data);

        return $listing->refresh();
    }

    public function updateAvailability(Listing $listing, string $availabilityStatus): Listing
    {
        return DB::transaction(function () use ($listing, $availabilityStatus): Listing {
            $listing = Listing::query()->whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $previousStatus = $listing->availability_status;
            if ($previousStatus === $availabilityStatus) {
                return $listing;
            }

            if ($availabilityStatus === 'rented') {
                $owner = $listing->owner()->firstOrFail();
                $activeVisits = Visit::query()
                    ->where('listing_id', $listing->id)
                    ->where(function ($query) {
                        $query->whereIn('status', [
                            'pending',
                            'awaiting_tenant_confirmation',
                            'reschedule_pending',
                        ])->orWhere(function ($confirmed) {
                            $confirmed->where('status', 'confirmed')
                                ->where('scheduled_at', '>', now());
                        });
                    })
                    ->orderBy('id')
                    ->get();

                foreach ($activeVisits as $visit) {
                    $this->visits->cancel(
                        $visit,
                        $owner,
                        'Le logement a été marqué comme loué et n’est plus disponible.',
                    );
                }
            }

            $listing->update(['availability_status' => $availabilityStatus]);
            $listing->refresh();
            $this->notifications->notifyAvailabilityChanged(
                $listing,
                $availabilityStatus,
            );

            return $listing;
        });
    }

    public function publish(Listing $listing): Listing
    {
        if ($listing->moderation_status !== 'normal') {
            throw ValidationException::withMessages([
                'moderation_status' => [
                    'Cette annonce doit être validée par la modération avant publication.',
                ],
            ]);
        }

        $missing = [];
        if (blank($listing->title)) {
            $missing['title'] = ['Le titre de l’annonce est obligatoire.'];
        }
        if (blank($listing->neighborhood)) {
            $missing['neighborhood'] = ['Le quartier est obligatoire.'];
        }
        if (! $listing->monthly_rent || $listing->monthly_rent <= 0) {
            $missing['monthly_rent'] = ['Le loyer doit être supérieur à zéro.'];
        }
        if (blank($listing->description)) {
            $missing['description'] = ['La description est obligatoire.'];
        }
        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }

        if (! $listing->images()->exists()) {
            throw ValidationException::withMessages([
                'photos' => ['Ajoutez au moins une photo avant la publication.'],
            ]);
        }

        if ($listing->status !== 'published') {
            $listing->update([
                'status' => 'published',
                'published_at' => now(),
            ]);
        }
        $listing = $listing->refresh();
        $this->notifications->notifyListingPublished($listing);

        return $listing;
    }

    public function unpublish(Listing $listing): Listing
    {
        if ($listing->status !== 'draft') {
            $listing->update(['status' => 'draft']);
        }

        return $listing->refresh();
    }

    public function replacePhoto(Listing $listing, UploadedFile $photo): AnnonceImage
    {
        $directory = 'listings/'.$listing->id;
        $extension = strtolower($photo->extension());
        $filename = Str::uuid()->toString().'.'.$extension;
        $newPath = $photo->storeAs($directory, $filename, 'public');

        if (! $newPath) {
            throw new \RuntimeException('Impossible d’enregistrer la photo.');
        }

        [$width, $height] = $this->getImageDimensions($photo);
        $oldImage = $listing->image()->first();

        DB::beginTransaction();
        try {
            $image = $listing->image()->updateOrCreate(
                ['annonce_id' => $listing->id],
                [
                    'image_path' => $newPath,
                    'mime_type' => $photo->getMimeType() ?: 'application/octet-stream',
                    'file_size' => $photo->getSize() ?: 0,
                    'width' => $width,
                    'height' => $height,
                ],
            );
            DB::commit();
        } catch (\Throwable $exception) {
            DB::rollBack();
            Storage::disk('public')->delete($newPath);
            throw $exception;
        }

        if ($oldImage && $oldImage->image_path !== $newPath) {
            Storage::disk('public')->delete($oldImage->image_path);
        }

        return $image;
    }

    public function addPhoto(Listing $listing, UploadedFile $photo): AnnonceImage
    {
        $images = $listing->images();
        if ($images->count() >= 8) {
            throw ValidationException::withMessages([
                'photo' => ['Une annonce peut contenir au maximum 8 photos.'],
            ]);
        }

        $maxPosition = $images->max('position');

        return $this->storePhoto(
            $listing,
            $photo,
            $maxPosition === null ? 0 : (int) $maxPosition + 1,
        );
    }

    public function deleteListingPhoto(Listing $listing, AnnonceImage $image): bool
    {
        if ($listing->images()->count() <= 1 && $listing->status === 'published') {
            throw ValidationException::withMessages([
                'photos' => ['Une annonce publiée doit conserver au moins une photo.'],
            ]);
        }

        $deleted = $image->delete();
        if ($deleted) {
            Storage::disk('public')->delete($image->image_path);
            foreach ($listing->images()->orderBy('position')->orderBy('id')->get() as $position => $remaining) {
                if ($remaining->position !== $position) {
                    $remaining->update(['position' => $position]);
                }
            }
        }

        return $deleted;
    }

    public function reorderPhotos(Listing $listing, array $photoIds): void
    {
        $images = $listing->images()->orderBy('position')->orderBy('id')->get();
        $currentIds = $images->pluck('id')->map(fn ($id) => (int) $id)->all();
        $requestedIds = array_map('intval', $photoIds);
        sort($currentIds);
        $sortedRequestedIds = $requestedIds;
        sort($sortedRequestedIds);

        if ($currentIds !== $sortedRequestedIds) {
            throw ValidationException::withMessages([
                'photo_ids' => ['La liste doit contenir exactement les photos de cette annonce.'],
            ]);
        }

        DB::transaction(function () use ($images, $requestedIds): void {
            $offset = $images->count();
            foreach ($images as $image) {
                $image->update(['position' => $image->position + $offset]);
            }
            foreach ($requestedIds as $position => $id) {
                $images->firstWhere('id', $id)->update(['position' => $position]);
            }
        });
    }

    public function deletePhoto(Listing $listing): bool
    {
        if ($listing->status === 'published' && $listing->images()->exists()) {
            throw ValidationException::withMessages([
                'photos' => ['Une annonce publiée doit conserver au moins une photo.'],
            ]);
        }

        foreach ($listing->images()->get() as $image) {
            $image->delete();
            Storage::disk('public')->delete($image->image_path);
        }

        return true;
    }

    private function storePhoto(Listing $listing, UploadedFile $photo, int $position): AnnonceImage
    {
        $directory = 'listings/'.$listing->id;
        $filename = Str::uuid()->toString().'.'.strtolower($photo->extension());
        $path = $photo->storeAs($directory, $filename, 'public');
        if (! $path) {
            throw new \RuntimeException('Impossible d’enregistrer la photo.');
        }

        [$width, $height] = $this->getImageDimensions($photo);
        try {
            return $listing->images()->create([
                'position' => $position,
                'image_path' => $path,
                'mime_type' => $photo->getMimeType() ?: 'application/octet-stream',
                'file_size' => $photo->getSize() ?: 0,
                'width' => $width,
                'height' => $height,
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }
    }

    private function getImageDimensions(UploadedFile $photo): array
    {
        $info = @getimagesize($photo->getRealPath());

        return $info ? [(int) $info[0], (int) $info[1]] : [null, null];
    }
}
