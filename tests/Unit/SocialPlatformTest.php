<?php

use App\Support\SocialPlatform;

test('input is turned into a profile address', function (SocialPlatform $platform, string $input, ?string $expected) {
    expect($platform->normalize($input))->toBe($expected);
})->with([
    'Adresse' => [SocialPlatform::Instagram, 'https://www.instagram.com/chor', 'https://www.instagram.com/chor'],
    'Name' => [SocialPlatform::Instagram, '@chor_berlin', 'https://www.instagram.com/chor_berlin'],
    'Subdomain' => [SocialPlatform::Facebook, 'https://de-de.facebook.com/chor', 'https://de-de.facebook.com/chor'],
    'falsche Plattform' => [SocialPlatform::Instagram, 'https://www.facebook.com/chor', null],
    'ähnlicher Host' => [SocialPlatform::X, 'https://notx.com/chor', null],
    'YouTube-Handle' => [SocialPlatform::YouTube, 'chor', 'https://www.youtube.com/@chor'],
    'Bluesky kurz' => [SocialPlatform::Bluesky, 'chor', 'https://bsky.app/profile/chor.bsky.social'],
    'Bluesky Domain' => [SocialPlatform::Bluesky, '@chor.example.org', 'https://bsky.app/profile/chor.example.org'],
    'Mastodon-Handle' => [SocialPlatform::Mastodon, '@chor@chaos.social', 'https://chaos.social/@chor'],
    'Mastodon beliebige Instanz' => [SocialPlatform::Mastodon, 'https://kirche.social/@chor', 'https://kirche.social/@chor'],
    'Mastodon nur Name' => [SocialPlatform::Mastodon, 'chor', null],
    'Pixelfed-Handle' => [SocialPlatform::Pixelfed, 'chor@pixelfed.de', 'https://pixelfed.de/chor'],
    'LinkedIn nur Adresse' => [SocialPlatform::LinkedIn, 'chor', null],
    'kein http' => [SocialPlatform::Mastodon, 'javascript:alert(1)', null],
    'leer' => [SocialPlatform::Telegram, '  ', null],
]);

test('old link lists are assigned to platforms', function (string $url, ?SocialPlatform $platform) {
    expect(SocialPlatform::detect($url))->toBe($platform);
})->with([
    ['https://www.instagram.com/chor', SocialPlatform::Instagram],
    ['https://m.facebook.com/chor', SocialPlatform::Facebook],
    ['https://twitter.com/chor', SocialPlatform::X],
    ['https://chaos.social/@chor/', SocialPlatform::Mastodon],
    ['https://www.example.org/verein', null],
]);
