<?php

namespace App\Services;

use App\Models\AnnonceImage;
use App\Models\Listing;
use App\Models\Admin\Setting;
use App\Models\Visit;
use App\Models\OwnerVerification\OwnerVerificationCase;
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
        $allowedCurrencies = Setting::get('real_estate.allowed_currencies', ['USD', 'CDF']);
        if (! is_array($allowedCurrencies) || $allowedCurrencies === []) {
            $allowedCurrencies = ['USD', 'CDF'];
        }
        $defaultCurrency = Setting::get('default_currency', 'USD');
        if (! is_string($defaultCurrency) || ! in_array($defaultCurrency, $allowedCurrencies, true)) {
            $defaultCurrency = $allowedCurrencies[0];
        }
        $currency = $data['currency'] ?? $defaultCurrency;
        if (! in_array($currency, $allowedCurrencies, true)) {
            throw ValidationException::withMessages([
                'currency' => ['La devise choisie n’est plus autorisée par la plateforme.'],
            ]);
        }

        return Listing::create([
            ...$data,
            'owner_id' => $ownerId,
            'property_type' => $data['property_type'] ?? null,
            'currency' => $currency,
            'bedrooms' => $data['bedrooms'] ?? null,
            'status' => 'draft',
        ]);
    }

    public function update(Listing $listing, array $data): Listing
    {
        if (array_key_exists('currency', $data)) {
            $allowedCurrencies = Setting::get('real_estate.allowed_currencies', ['USD', 'CDF']);
            if (! is_array($allowedCurrencies) || (! in_array($data['currency'], $allowedCurrencies, true) && $data['currency'] !== $listing->currency)) {
                throw ValidationException::withMessages([
                    'currency' => ['La devise choisie n’est plus autorisée par la plateforme.'],
                ]);
            }
        }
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

        $latestVerification = OwnerVerificationCase::query()
            ->where('owner_id', $listing->owner_id)
            ->latest('id')
            ->first();

        $verified = $latestVerification
            && $latestVerification->status === 'approved'
            && $latestVerification->identity_status === 'verified'
            && $latestVerification->authority_status === 'verified';

        if (!$verified) {
            throw ValidationException::withMessages([
                'owner_verification' => [
                    'La vérification de votre identité et de votre droit de proposer un logement doit être approuvée avant toute publication.',
                ],
            ]);
        }

        $missing = [];
        if (blank($listing->title) || mb_strlen(trim((string) $listing->title)) < (int) Setting::get('real_estate.minimum_title_length', 5)) {
            $missing['title'] = ['Le titre de l’annonce est obligatoire.'];
        }
        if (blank($listing->property_type) || ! in_array($listing->property_type, Listing::PROPERTY_TYPES, true)) {
            $missing['property_type'] = ['Le type de logement est obligatoire.'];
        }
        if (blank($listing->neighborhood)) {
            $missing['neighborhood'] = ['Le quartier est obligatoire.'];
        }
        if (! is_numeric($listing->monthly_rent) || (float) $listing->monthly_rent <= 0) {
            $missing['monthly_rent'] = ['Le loyer doit être supérieur à zéro.'];
        }
        $allowedCurrencies = Setting::get('real_estate.allowed_currencies', ['USD', 'CDF']);
        if (! is_array($allowedCurrencies) || (! in_array($listing->currency, $allowedCurrencies, true) && ! in_array($listing->currency, ['USD', 'CDF'], true))) {
            $missing['currency'] = ['La devise choisie n’est plus autorisée par la plateforme.'];
        }
        if ($listing->bedrooms === null || (int) $listing->bedrooms < 0) {
            $missing['bedrooms'] = ['Le nombre de chambres est invalide.'];
        }
        if (blank($listing->description) || mb_strlen(trim((string) $listing->description)) < (int) Setting::get('real_estate.minimum_description_length', 10)) {
            $missing['description'] = ['La description est obligatoire.'];
        }
        if ($listing->availability_status !== 'available') {
            $missing['availability_status'] = ['Un logement loué ne peut pas être publié dans le catalogue.'];
        }
        if ($missing !== []) {
            throw ValidationException::withMessages($missing);
        }

        if ((bool) Setting::get('real_estate.require_photo_for_publication', true) && ! $listing->images()->exists()) {
            throw ValidationException::withMessages([
                'photos' => ['Ajoutez au moins une photo avant la publication.'],
            ]);
        }

        if ($listing->status !== 'published') {
            $listing->update(['status' => 'published']);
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
        return DB::transaction(function () use ($listing, $photo): AnnonceImage {
            $lockedListing = Listing::query()
                ->whereKey($listing->id)
                ->lockForUpdate()
                ->firstOrFail();
            $images = $lockedListing->images();
            $imageCount = $images->count();

            $maxPhotos = max(1, (int) Setting::get('real_estate.max_listing_images', Listing::MAX_PHOTOS));
            if ($imageCount >= $maxPhotos) {
                throw ValidationException::withMessages([
                    'photo' => ["Une annonce ne peut pas dépasser {$maxPhotos} photos."],
                ]);
            }

            $maxPosition = $images->max('position');

            return $this->storePhoto(
                $lockedListing,
                $photo,
                $maxPosition === null ? 0 : (int) $maxPosition + 1,
            );
        });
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
