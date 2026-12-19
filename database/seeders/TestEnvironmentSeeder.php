<?php

namespace Database\Seeders;

use App\Models\Group;
use Illuminate\Database\Seeder;

/**
 * Gruppen und Orte für die Testumgebung (testenv/). Die Gruppen sind mit den
 * Kalendern der Nextcloud aus testenv/compose.yaml verknüpft; die Termine
 * kommen per `php artisan calendar:sync`.
 *
 * Erwartet die Umgebungsvariablen TESTENV_NEXTCLOUD_URL, TESTENV_NEXTCLOUD_USER,
 * TESTENV_NEXTCLOUD_PASSWORD und TESTENV_PUBLIC_CALENDAR_URL (setzt testenv/setup.sh).
 */
class TestEnvironmentSeeder extends Seeder
{
    public function run(): void
    {
        $base = rtrim((string) getenv('TESTENV_NEXTCLOUD_URL'), '/');
        $user = (string) getenv('TESTENV_NEXTCLOUD_USER');
        $password = (string) getenv('TESTENV_NEXTCLOUD_PASSWORD');
        $dav = "{$base}/remote.php/dav/calendars/{$user}";

        $groups = [
            // Privater Kalender, Zugriff mit Benutzername und Passwort
            ['name' => 'Chor', 'color' => '#2563eb', 'caldav_url' => "{$dav}/chor/", 'caldav_username' => $user, 'caldav_password' => $password],
            ['name' => 'Jugendgruppe', 'color' => '#16a34a', 'caldav_url' => "{$dav}/jugend/", 'caldav_username' => $user, 'caldav_password' => $password],
            // Öffentlich geteilter Kalender, Zugriff über den Freigabe-Link
            ['name' => 'Sportverein', 'color' => '#ea580c', 'caldav_url' => (string) getenv('TESTENV_PUBLIC_CALENDAR_URL') ?: null],
            // Nicht öffentliche Gruppe: erscheint nur im Backend
            ['name' => 'Vorstand', 'color' => '#7c3aed', 'is_public' => false, 'caldav_url' => "{$dav}/vorstand/", 'caldav_username' => $user, 'caldav_password' => $password],
        ];

        foreach ($groups as $i => $data) {
            Group::updateOrCreate(['name' => $data['name']], [...$data, ...DemoSeeder::groupProfile($data['name']), 'sort_order' => $i]);
        }

        DemoSeeder::seedLocations();
    }
}
