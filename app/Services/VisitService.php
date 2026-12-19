<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\Support\Notification;
use App\Models\User;
use App\Models\User\UserNotificationPreference;
use App\Models\Visit;
use App\Models\VisitStatusHistory;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class VisitService
{
    use ListingModerationVisitActions;

    private const SLOT_MINUTES = 60;

    public function request(User $tenant, array $data): Visit
    {
        return DB::transaction(function () use ($tenant, $data) {
            $listing = Listing::query()
                ->visibleInCatalog()
                ->lockForUpdate()
                ->findOrFail($data['listing_id']);

            if ($listing->owner_id === $tenant->id) {
                throw ValidationException::withMessages([
                    'listing_id' => 'Vous ne pouvez pas demander une visite de votre propre logement.',