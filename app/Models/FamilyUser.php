<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FamilyUser extends Model
{
    protected $fillable = [
        'registered_brand', 'name', 'email', 'phone', 'age', 'password', 'email_verified_at', 'status',
        'consent_accepted_at', 'consent_ip', 'marketing_consent_at', 'signup_lat', 'signup_lng', 'signup_city_name',
        'google_id', 'avatar_url', 'notification_preferences',
    ];

    protected $hidden = ['password', 'consent_ip', 'signup_lat', 'signup_lng'];

    protected function casts(): array
    {
        return [
            'consent_accepted_at' => 'datetime',
            'marketing_consent_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'signup_lat' => 'float',
            'signup_lng' => 'float',
            'age' => 'integer',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * 19 Aralık 2026 (kullanıcının talebi): günlük otomatik kontrolün açtığı test hesapları (qatest.…@example.com)
     * admin aile listesinde ve özet sayılarında görünmez.
     */
    public function scopeTestHaric($query)
    {
        return $query->where('email', 'not like', 'qatest.%@example.com');
    }

    public function hasVerifiedEmail(): bool
    {
        return ! is_null($this->email_verified_at);
    }

    public function offerRequests()
    {
        return $this->hasMany(OfferRequest::class);
    }

    public function savedFacilities()
    {
        return $this->hasMany(FamilySavedFacility::class);
    }

    /** 22 Aralık 2026: ailenin ön kayıtlı kurumlara gönderdiği bilgi/fiyat talepleri. */
    public function interestLeads()
    {
        return $this->hasMany(FacilityInterestLead::class);
    }

    public function savedSearches()
    {
        return $this->hasMany(FamilySavedSearch::class);
    }

    public function notifications()
    {
        return $this->morphMany(PlatformNotification::class, 'notifiable')->latest();
    }

    public function pushSubscriptions()
    {
        return $this->morphMany(PushSubscription::class, 'subscribable');
    }

    public function visitServiceRequests()
    {
        return $this->hasMany(VisitServiceRequest::class)->latest();
    }
}
