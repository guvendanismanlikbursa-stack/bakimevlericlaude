<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class City extends Model
{
    protected $fillable = ['name', 'slug'];

    /**
     * 31 Aralık 2026 (kullanıcının talebi): il listeleri her yerde Türkçe alfabe sırasıyla (Adana ... Kırşehir, Kilis ... Siirt ... Şanlıurfa ... Zonguldak).
     * Kullanım: City::alfabetik()->get(). Sıra "sira" alanında tutulur; il eklenince / adı değişince kendiliğinden yenilenir.
     */
    public function scopeAlfabetik($query)
    {
        return $query->orderBy($query->qualifyColumn('sira'))->orderBy($query->qualifyColumn('name'));
    }

    public static function siraGuncelle(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('cities', 'sira')) {
            return;
        }
        $iller = \Illuminate\Support\Facades\DB::table('cities')->get(['id', 'name'])->trSirala('name')->values();
        foreach ($iller as $i => $il) {
            \Illuminate\Support\Facades\DB::table('cities')->where('id', $il->id)->update(['sira' => $i + 1]);
        }
        static::forgetCache();
    }

    protected static function booted(): void
    {
        static::saved(function (self $il) {
            if ($il->wasRecentlyCreated || $il->wasChanged('name')) {
                static::siraGuncelle();
            }
        });
    }

    public function facilities()
    {
        return $this->hasMany(Facility::class);
    }

    public function districts()
    {
        return $this->hasMany(District::class);
    }

    /**
     * 10 Eylul 2026: kullanicinin talebi - paylasilan barindirmanin 300
     * baglanti siniri, trafik yogunlugunda "Too many connections" hatasina
     * yol aciyor (hosting firmasi sinirı artiramiyor). Cities tablosu ~81
     * satir ve neredeyse HIC degismiyor; her sayfa yuklemesinde slug'a gore
     * ayri ayri sorgulanmasi gereksiz DB yuku. Butun tabloyu 6 saatlik
     * dosya-onbellegine alip slug aramalarini bellekten yapiyoruz - admin
     * sehir ekler/duzenlerse Admin\CityController onbellegi temizler,
     * ayrica /_ops/cache-refresh de temizler.
     */
    public static function cachedAll()
    {
        return Cache::remember('cities:all:v2', now()->addHours(6), fn () => static::alfabetik()->get());
    }

    public static function findBySlugCached(?string $slug): ?self
    {
        if (! filled($slug)) {
            return null;
        }

        return static::cachedAll()->firstWhere('slug', $slug);
    }

    public static function forgetCache(): void
    {
        Cache::forget('cities:all:v1');
        Cache::forget('cities:all:v2');
    }
}
