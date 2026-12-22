<?php

namespace App\Support\Csp;

use Spatie\Csp\Directive;
use Spatie\Csp\Policy;

class EmbedPolicy extends CalendarPolicy
{
    public function configure(Policy $policy): void
    {
        parent::configure($policy);

        $policy->add(Directive::FRAME_ANCESTORS, '*');
    }
}
