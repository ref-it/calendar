<?php

use App\Support\LinkedText;

test('web addresses are found', function (string $text, array $expected) {
    $links = array_filter(LinkedText::parts($text), fn (array $part) => $part['url'] !== null);

    expect(array_column($links, 'url', 'text'))->toBe($expected)
        ->and(implode('', array_column(LinkedText::parts($text), 'text')))->toBe($text);
})->with([
    'am Ende' => ['Tickets unter: https://example.org/tickets/', ['https://example.org/tickets/' => 'https://example.org/tickets/']],
    'Satzzeichen' => ["Siehe https://example.org/a?b=1&c=2.\nOder (http://example.org)!", ['https://example.org/a?b=1&c=2' => 'https://example.org/a?b=1&c=2', 'http://example.org' => 'http://example.org']],
    'Klammern in der Adresse' => ['https://de.wikipedia.org/wiki/Ska_(Musik)', ['https://de.wikipedia.org/wiki/Ska_(Musik)' => 'https://de.wikipedia.org/wiki/Ska_(Musik)']],
    'ohne Schema' => ['Mehr auf www.example.org, „www.example.com“', ['www.example.org' => 'https://www.example.org', 'www.example.com' => 'https://www.example.com']],
    'Umlaute' => ['Größe: https://müller.example/straße', ['https://müller.example/straße' => 'https://müller.example/straße']],
    'andere Schemata' => ['javascript:alert(1) ftp://example.org https:// name@www.example.org', []],
    'ohne Adresse' => ['Einlass 19 Uhr', []],
    'leer' => ['', []],
]);

test('text and addresses are escaped', function () {
    expect((string) LinkedText::html('<b>Ska</b> https://example.org/?a=1&b=2"onclick="x'))
        ->toBe('&lt;b&gt;Ska&lt;/b&gt; <a href="https://example.org/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer" class="text-link">https://example.org/?a=1&amp;b=2</a>&quot;onclick=&quot;x');
});

test('addresses are never cut', function () {
    $text = 'Tickets: https://example.org/tickets und mehr';

    expect(implode('', array_column(LinkedText::parts($text, 15), 'text')))->toBe('Tickets: ...')
        ->and(implode('', array_column(LinkedText::parts($text, 40), 'text')))->toBe('Tickets: https://example.org/tickets und...')
        ->and(LinkedText::parts($text, 100))->toBe(LinkedText::parts($text));
});

test('texts are cut after a whole word', function (string $text, int $limit, string $expected) {
    expect(implode('', array_column(LinkedText::parts($text, $limit), 'text')))->toBe($expected);
})->with([
    'im Wort' => ['Musik und Comedy', 12, 'Musik und...'],
    'nach dem Wort' => ['Musik und Comedy', 9, 'Musik und...'],
    'ein einziges Wort' => ['Veranstaltungskalender', 13, 'Veranstaltung...'],
    'nach einer Adresse' => ['https://example.org/a und mehr', 23, 'https://example.org/a ...'],
]);
