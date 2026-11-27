<?php

namespace App\Models;

use App\Enums\Gender;
use Database\Factories\AvatarFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

#[Fillable(['disk', 'path', 'gender', 'is_active'])]
class Avatar extends Model
{
    /** @use HasFactory<AvatarFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * Publicly resolvable URL for the stored avatar image.
     */
    public function url(): string
    {
        return Storage::disk($this->disk)->url($this->path);
    }
}
