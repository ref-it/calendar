<?php

namespace App\Support;

use AltchaOrg\Altcha\Algorithm\Pbkdf2;
use AltchaOrg\Altcha\Altcha;
use AltchaOrg\Altcha\Challenge;
use AltchaOrg\Altcha\CreateChallengeOptions;
use AltchaOrg\Altcha\VerifySolutionOptions;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Selbst gehostetes ALTCHA: Der Browser löst eine signierte Rechenaufgabe
 * (resources/js/captcha.js).
 */
class Captcha
{
    /**
     * @param  int  $cost  Aufwand je Versuch
     * @param  int  $attempts  Höchstzahl der Versuche bis zur Lösung, mindestens halb so viele
     */
    public function __construct(
        private readonly int $cost = 5000,
        private readonly int $attempts = 600,
        private readonly int $validSeconds = 1200,
    ) {}

    public function challenge(): Challenge
    {
        return $this->altcha()->createChallenge(new CreateChallengeOptions(
            algorithm: new Pbkdf2,
            cost: $this->cost,
            counter: random_int(intdiv($this->attempts, 2), $this->attempts),
            expiresAt: time() + $this->validSeconds,
        ));
    }

    /** Jede Lösung gilt nur einmal. */
    public function verify(string $payload): bool
    {
        try {
            $options = new VerifySolutionOptions($payload, new Pbkdf2);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $this->altcha()->verifySolution($options)->verified
            && Cache::add('captcha:'.$options->payload->challenge->signature, true, $this->validSeconds);
    }

    private function altcha(): Altcha
    {
        return new Altcha($this->secret('challenge'), $this->secret('key'));
    }

    private function secret(string $purpose): string
    {
        return hash_hmac('sha256', 'captcha-'.$purpose, (string) config('app.key'));
    }
}
