<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DoujinPublisher extends Model
{
    protected $fillable = ['name'];

    public $timestamps = false;

    public function doujins(): HasMany
    {
        return $this->hasMany(Media::class, 'doujin_publisher_id')->where('type', 'doujin');
    }

    public function tags(): HasMany
    {
        return $this->hasMany(DoujinTag::class, 'publisher_id');
    }
}
