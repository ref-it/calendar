<?php

namespace App\Services\Monitors;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Aktuelle Warnungen der Warn-App NINA (Bundesamt für Bevölkerungsschutz)
 * für einen Landkreis, angegeben als zwölfstelliger Regionalschlüssel.
 */
class NinaWarnings
{
    public const URL = 'https://warnung.bund.de/api31';

    /**
     * @return list<array{identifier: string, severity: string|null, title: string, description: string|null, onset: Carbon|null, expires: Carbon|null}>
     */
    public function fetch(string $ars): array
    {
        $dashboard = $this->get("dashboard/{$ars}.json");
        $warnings = [];

        foreach (is_array($dashboard) ? $dashboard : [] as $entry) {
            $id = $entry['id'] ?? null;

            if (! is_string($id) || ($entry['payload']['data']['msgType'] ?? null) === 'Cancel') {
                continue;
            }

            $details = $this->get('warnings/'.rawurlencode($id).'.json');
            $infos = array_values(array_filter((array) ($details['info'] ?? []), 'is_array'));
            $info = current(array_filter($infos, fn (array $info) => ($info['language'] ?? null) === 'de')) ?: ($infos[0] ?? []);

            $warnings[] = [
                'identifier' => $id,
                'severity' => $info['severity'] ?? $entry['payload']['data']['severity'] ?? null,
                'title' => $this->text($info['headline'] ?? $entry['i18nTitle']['de'] ?? $id),
                'description' => $this->text(trim(($info['description'] ?? '')."\n\n".($info['instruction'] ?? ''))) ?: null,
                'onset' => isset($info['onset']) ? Carbon::parse($info['onset']) : (isset($entry['sent']) ? Carbon::parse($entry['sent']) : null),
                'expires' => isset($info['expires']) ? Carbon::parse($info['expires']) : null,
            ];
        }

        return $warnings;
    }

    /**
     * @return array<mixed>|null
     */
    private function get(string $path): ?array
    {
        return Http::timeout(30)->retry(2, 5000)->acceptJson()->get(self::URL.'/'.$path)->throw()->json();
    }

    private function text(string $html): string
    {
        $text = html_entity_decode(strip_tags((string) preg_replace('#<br\s*/?>#i', "\n", $html)), ENT_QUOTES | ENT_HTML5);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $text));
    }
}
