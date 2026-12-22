<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $slide_id
 * @property string $path
 * @property string $mime_type
 * @property int|null $width
 * @property int|null $height
 */
class SlideSource extends Model
{
    protected $fillable = ['path', 'mime_type', 'width', 'height'];

    protected static function booted(): void
    {
        static::deleted(fn (SlideSource $source) => Storage::disk(Slide::DISK)->delete($source->path));
    }

    /**
     * @return BelongsTo<Slide, $this>
     */
    public function slide(): BelongsTo
    {
        return $this->belongsTo(Slide::class);
    }

    public function ratio(): ?string
    {
        if (! $this->width || ! $this->height) {
            return null;
        }

        $a = $this->width;
        $b = $this->height;
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return ($this->width / $a).':'.($this->height / $a);
    }
}
