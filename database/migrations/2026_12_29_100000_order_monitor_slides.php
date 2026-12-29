<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Die gespeicherte Reihenfolge der Folien war bisher ohne Wirkung. Damit sich
 * an bestehenden Monitoren nichts ändert, wird die feste Reihenfolge übernommen.
 */
return new class extends Migration
{
    private const ORDER = ['last_round', 'closing', 'closed', 'happy_hours', 'events', 'weather', 'forecast', 'canteen', 'menus', 'media'];

    public function up(): void
    {
        foreach (DB::table('monitors')->pluck('slides', 'id') as $id => $slides) {
            $ordered = array_values(array_intersect(self::ORDER, (array) json_decode((string) $slides, true)));
            DB::table('monitors')->where('id', $id)->update(['slides' => json_encode($ordered)]);
        }
    }
};
