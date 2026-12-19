<?php

namespace App\Http\Controllers;

use App\Models\LegalText;
use Illuminate\Contracts\View\View;

/**
 * Öffentliche Seiten für Impressum, Datenschutzerklärung und Barrierefreiheit.
 */
class LegalPageController extends Controller
{
    public function __invoke(string $legal): View
    {
        $type = LegalText::typeForPath($legal);
        abort_if($type === null, 404);

        $text = LegalText::where('type', $type)->first();
        abort_if($text === null || blank($text->content), 404);

        return view('legal', [
            'title' => LegalText::title($type),
            'text' => $text,
        ]);
    }
}
