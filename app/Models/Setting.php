<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A key/value setting. Read and written through App\Services\Settings\Settings.
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    public const CREATED_AT = null;

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }
}
