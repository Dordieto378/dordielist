<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class DoujinTag extends Model
{
    protected $fillable = ['publisher_id', 'name'];

    public $timestamps = false;

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(DoujinPublisher::class);
    }

    public function media(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'doujin_item_tag', 'tag_id', 'media_id');
    }
}
