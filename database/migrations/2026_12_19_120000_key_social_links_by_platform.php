<?php

use App\Support\SocialPlatform;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Social-Media-Links: statt einer Liste von Adressen je Plattform ein Feld
 * (Plattform => Adresse). Adressen ohne erkennbare Plattform entfallen.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['groups', 'locations'] as $table) {
            DB::table($table)->whereNotNull('social_links')->orderBy('id')->each(function (object $row) use ($table) {
                $links = json_decode((string) $row->social_links, true);
                if (! is_array($links) || ! array_is_list($links)) {
                    return;
                }

                $keyed = [];
                foreach ($links as $url) {
                    $platform = is_string($url) ? SocialPlatform::detect($url) : null;
                    if ($platform && ! isset($keyed[$platform->value])) {
                        $keyed[$platform->value] = $url;
                    }
                }

                DB::table($table)->where('id', $row->id)->update([
                    'social_links' => $keyed ? json_encode($keyed, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
                ]);
            });
        }
    }

    public function down(): void
    {
        foreach (['groups', 'locations'] as $table) {
            DB::table($table)->whereNotNull('social_links')->orderBy('id')->each(function (object $row) use ($table) {
                $links = json_decode((string) $row->social_links, true);
                if (is_array($links) && ! array_is_list($links)) {
                    DB::table($table)->where('id', $row->id)->update([
                        'social_links' => json_encode(array_values($links), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ]);
                }
            });
        }
    }
};
