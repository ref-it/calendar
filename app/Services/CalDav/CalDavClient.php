<?php

namespace App\Services\CalDav;

use App\Models\Group;
use DateTimeInterface;
use DOMDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Minimaler CalDAV-Client für Nextcloud (und andere CalDAV-Server).
 *
 * Unterstützt werden:
 *  - private Kalender: https://cloud.example.org/remote.php/dav/calendars/<user>/<kalender>/
 *    (mit Benutzername und App-Passwort)
 *  - öffentlich geteilte Nextcloud-Kalender: https://cloud.example.org/apps/calendar/p/<token>
 *    (wird automatisch in die CalDAV-Adresse umgeschrieben)
 *  - einfache iCalendar-Abonnements (.ics / ?export) als Rückfall
 */
class CalDavClient
{
    private const NS_CALDAV = 'urn:ietf:params:xml:ns:caldav';

    /**
     * Wandelt bekannte Nextcloud-Weblinks in die passende DAV-Adresse um.
     */
    public static function normalizeUrl(string $url): string
    {
        $url = (string) preg_replace('#^webcals?://#i', 'https://', trim($url));

        // Öffentlicher Link: https://host/apps/calendar/p/TOKEN[/...]
        if (preg_match('#^(https?://.+?)(?:/index\.php)?/apps/calendar/p/([A-Za-z0-9]+)#i', $url, $m)) {
            return $m[1].'/remote.php/dav/public-calendars/'.$m[2].'/';
        }

        return $url;
    }

    /**
     * Ruft alle Kalenderobjekte (VCALENDAR-Texte) ab, die sich mit dem Zeitraum überschneiden.
     *
     * @return list<string>
     *
     * @throws CalDavException
     */
    public function fetch(Group $group, DateTimeInterface $from, DateTimeInterface $to): array
    {
        if (! $group->hasCalendar()) {
            throw new CalDavException('Für diese Gruppe ist kein Kalender hinterlegt.');
        }

        $url = static::normalizeUrl((string) $group->caldav_url);

        try {
            $response = $this->request($group)
                ->withHeaders(['Depth' => '1'])
                ->withBody($this->calendarQuery($from, $to), 'application/xml; charset=utf-8')
                ->send('REPORT', $url);

            if ($response->status() === 207) {
                return $this->parseMultistatus($response->body());
            }

            if (in_array($response->status(), [401, 403], true)) {
                throw new CalDavException('Zugriff verweigert ('.$response->status().'). Bitte Benutzername und App-Passwort prüfen.');
            }

            // Rückfall: einfacher iCalendar-Export (z. B. ?export oder .ics-Datei)
            $response = $this->request($group)->get($url);
        } catch (ConnectionException $e) {
            throw new CalDavException('Server nicht erreichbar: '.$e->getMessage(), previous: $e);
        }

        return $this->parseIcsResponse($response);
    }

    /**
     * Prüft die Verbindung und liefert eine kurze Beschreibung des Ergebnisses.
     *
     * @throws CalDavException
     */
    public function test(Group $group): string
    {
        $objects = $this->fetch($group, now()->subDays(config('calendar.sync_past_days')), now()->addDays(config('calendar.sync_future_days')));

        return trans_choice('{0} Verbindung erfolgreich – keine Termine im Zeitraum gefunden.|{1} Verbindung erfolgreich – 1 Kalendereintrag gefunden.|[2,*] Verbindung erfolgreich – :count Kalendereinträge gefunden.', count($objects));
    }

    private function request(Group $group): PendingRequest
    {
        $request = Http::timeout(config('calendar.http_timeout'))
            ->withUserAgent(config('app.name').' Calendar Sync')
            ->accept('*/*');

        if (filled($group->caldav_username)) {
            $request = $request->withBasicAuth($group->caldav_username, (string) $group->caldav_password);
        }

        return $request;
    }

    private function calendarQuery(DateTimeInterface $from, DateTimeInterface $to): string
    {
        $utc = new \DateTimeZone('UTC');
        $start = \DateTimeImmutable::createFromInterface($from)->setTimezone($utc)->format('Ymd\THis\Z');
        $end = \DateTimeImmutable::createFromInterface($to)->setTimezone($utc)->format('Ymd\THis\Z');

        return <<<XML
            <?xml version="1.0" encoding="utf-8" ?>
            <c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav">
              <d:prop>
                <d:getetag/>
                <c:calendar-data/>
              </d:prop>
              <c:filter>
                <c:comp-filter name="VCALENDAR">
                  <c:comp-filter name="VEVENT">
                    <c:time-range start="{$start}" end="{$end}"/>
                  </c:comp-filter>
                </c:comp-filter>
              </c:filter>
            </c:calendar-query>
            XML;
    }

    /**
     * @return list<string>
     */
    private function parseMultistatus(string $xml): array
    {
        $dom = new DOMDocument;

        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new CalDavException('Die Antwort des CalDAV-Servers konnte nicht gelesen werden.');
        }

        $objects = [];

        foreach ($dom->getElementsByTagNameNS(self::NS_CALDAV, 'calendar-data') as $node) {
            $data = trim($node->textContent);

            if ($data !== '') {
                $objects[] = $data;
            }
        }

        return $objects;
    }

    /**
     * @return list<string>
     */
    private function parseIcsResponse(Response $response): array
    {
        if (in_array($response->status(), [401, 403], true)) {
            throw new CalDavException('Zugriff verweigert ('.$response->status().'). Bitte Benutzername und App-Passwort prüfen.');
        }

        if ($response->status() === 404) {
            throw new CalDavException('Kalender nicht gefunden (404). Bitte die Adresse prüfen.');
        }

        if (! $response->successful()) {
            throw new CalDavException('Unerwartete Antwort des Servers (HTTP '.$response->status().').');
        }

        $body = ltrim($response->body(), "\xEF\xBB\xBF \t\r\n");

        if (! str_starts_with($body, 'BEGIN:VCALENDAR')) {
            throw new CalDavException('Unter der Adresse wurde kein Kalender gefunden. Bitte die CalDAV-Adresse des Kalenders angeben.');
        }

        return [$body];
    }
}
