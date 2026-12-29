<?php

namespace App\Livewire\Attributes;

use Attribute;
use Livewire\Attributes\Title;

/**
 * Seitentitel als Schlüssel der Sprachdateien.
 */
#[Attribute]
class TranslatedTitle extends Title
{
    public function __construct(string $key)
    {
        parent::__construct(__($key));
    }
}
