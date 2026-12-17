<?php

namespace Tests\Feature;

use App\Models\Listing;
use App\Models\Support\Notification;
use App\Models\User;
use App\Models\User\Role;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class VisitReminderCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmed_visits_get_deduplicated_reminders_for_both_participants(): void
    {
        $ownerRole = Role::firstOrCreate(['name' => 'owner'], ['display_name' => 'Propriétaire']);
        $tenantRole = Role::firstOrCreate(['name' => 'tenant'], ['display_name' => 'Locataire']);
        $owner = User::factory()->create(['is_active' => true]);
        $owner->roles()->attach($ownerRole);
        $tenant = User::factory()->create(['is_active' => true]);
        $tenant->roles()->attach($tenantRole);
        $listing = Listing::create([
            'owner_id' => $owner->id,
            'title' => 'Maison pour rappel',
            'property_type' => 'house',
            'neighborhood' => 'Himbi',
            'monthly_rent' => 250,
            'currency' => 'USD',
            'bedrooms' => 3,
            'description' => 'Disponible.',
            'status' => 'published',
            'availability_status' => 'available',
        ]);
        $visit = Visit::create([
            'reference' => 'VST-REMINDER-24',
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addHours(24),
            'scheduled_at' => now()->startOfMinute()->addHours(24),
            'status' => 'confirmed',
        ]);
        Visit::create([
            'reference' => 'VST-CANCELLED',
            'listing_id' => $listing->id,
            'tenant_id' => $tenant->id,
            'owner_id' => $owner->id,
            'requested_for' => now()->addHour(),
            'scheduled_at' => now()->startOfMinute()->addHour(),
            'status' => 'cancelled',
        ]);

        Artisan::call('visits:send-reminders');
        $this->assertSame(2, Notification::query()->count());
        $this->assertSame(
            2,
            Notification::query()
                ->where('target_type', 'visit')
                ->where('target_id', (string) $visit->id)
                ->count(),
        );

        Artisan::call('visits:send-reminders');
        $this->assertSame(2, Notification::query()->count());
    }
}
