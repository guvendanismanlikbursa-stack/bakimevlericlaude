<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FacilityEngagementEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['facility_id', 'type', 'ip_hash', 'created_at', 'family_user_id'];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function facility()
    {
        return $this->belongsTo(Facility::class);
    }
}
