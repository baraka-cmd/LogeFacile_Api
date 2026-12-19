<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('setting_history') && ! Schema::hasColumn('setting_history', 'reason')) {
            Schema::table('setting_history', function (Blueprint $table) {
                $table->string('reason', 500)->nullable()->after('new_value');
            });
        }

        $now = now();
        $defaults = [
            ['key' => 'contact_address', 'value' => null, 'group' => 'communication', 'type' => 'string', 'description' => 'Adresse officielle de contact de LogeFacile.', 'is_public' => true],
            ['key' => 'real_estate.allowed_currencies', 'value' => json_encode(['USD', 'CDF']), 'group' => 'real_estate', 'type' => 'json', 'description' => 'Devises autorisées pour les nouvelles annonces.', 'is_public' => true],
            ['key' => 'real_estate.max_listing_images', 'value' => '8', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Nombre maximal de photos par logement.', 'is_public' => true],
            ['key' => 'real_estate.max_image_size_kb', 'value' => '5120', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Taille maximale autorisée par photo en kilo-octets.', 'is_public' => true],
            ['key' => 'real_estate.minimum_title_length', 'value' => '5', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Longueur minimale du titre pour publier une annonce.', 'is_public' => true],
            ['key' => 'real_estate.minimum_description_length', 'value' => '10', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Longueur minimale de la description pour publier une annonce.', 'is_public' => true],
            ['key' => 'real_estate.require_photo_for_publication', 'value' => '1', 'group' => 'real_estate', 'type' => 'boolean', 'description' => 'Exiger au moins une photo pour publier un logement.', 'is_public' => true],
            ['key' => 'real_estate.visit_request_validity_hours', 'value' => '48', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Validité initiale des nouvelles demandes de visite, en heures.', 'is_public' => false],
            ['key' => 'real_estate.visit_response_target_hours', 'value' => '24', 'group' => 'real_estate', 'type' => 'integer', 'description' => 'Délai indicatif de réponse aux demandes de visite, en heures. Ce délai sert aux indicateurs et ne déclenche pas une expiration.', 'is_public' => false],
        ];

        foreach ($defaults as $setting) {
            $existing = DB::table('settings')->where('key', $setting['key'])->exists();

            if ($existing) {
                // Preserve the administrator's current value, active state and original creation date.
                DB::table('settings')->where('key', $setting['key'])->update([
                    'group' => $setting['group'],
                    'type' => $setting['type'],
                    'description' => $setting['description'],
                    'is_public' => $setting['is_public'],
                    'updated_at' => $now,
                ]);

                continue;
            }

            DB::table('settings')->insert([
                ...$setting,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Keep legacy ShopPro commerce settings inert without deleting their stored values.
        DB::table('settings')
            ->whereIn('key', [
                'free_shipping_threshold',
                'default_shipping_fee',
                'delivery_days',
                'tax_rate',
                'cash_on_delivery',
            ])
            ->update([
                'is_public' => false,
                'is_active' => false,
                'updated_at' => $now,
            ]);

        if (Schema::hasTable('visits') && ! Schema::hasColumn('visits', 'expires_at')) {
            Schema::table('visits', function (Blueprint $table) {
                $table->dateTime('expires_at')->nullable()->after('requested_for');
                $table->index(['status', 'expires_at'], 'visits_status_expires_at_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('visits') && Schema::hasColumn('visits', 'expires_at')) {
            Schema::table('visits', function (Blueprint $table) {
                $table->dropIndex('visits_status_expires_at_idx');
                $table->dropColumn('expires_at');
            });
        }

        if (Schema::hasTable('setting_history') && Schema::hasColumn('setting_history', 'reason')) {
            Schema::table('setting_history', function (Blueprint $table) {
                $table->dropColumn('reason');
            });
        }
    }
};
