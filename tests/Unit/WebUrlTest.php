<?php

use App\Support\WebUrl;

test('only http and https addresses are accepted', function (?string $input, ?string $expected) {
    expect(WebUrl::sanitize($input))->toBe($expected);
})->with([
    'https' => ['https://example.org/termin', 'https://example.org/termin'],
    'http' => ['http://example.org', 'http://example.org'],
    'Großbuchstaben im Schema' => ['HTTPS://example.org', 'HTTPS://example.org'],
    'Leerzeichen am Rand' => ['  https://example.org  ', 'https://example.org'],
    'javascript' => ['javascript://example.org/%0Aalert(1)', null],
    'data' => ['data://text/html,<script>alert(1)</script>', null],
    'ftp' => ['ftp://example.org/datei', null],
    'kein Link' => ['Mehr Infos im Gemeindebrief', null],
    'leer' => ['', null],
    'null' => [null, null],
    'zu lang' => ['https://example.org/'.str_repeat('a', 2100), null],
]);
