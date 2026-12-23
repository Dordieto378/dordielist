<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DoujinSeries extends Model
{
    protected $table = 'doujin_series';

    protected $fillable = ['title'];

    public $timestamps = false;

    public function entries(): HasMany
    {
        return $this->hasMany(Media::class)->where('type', 'doujin')
            ->orderBy('doujin_sequence')->orderBy('id');
    }
}
