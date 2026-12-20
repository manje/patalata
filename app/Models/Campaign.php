<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use phpseclib3\Crypt\RSA;
use App\Traits\ModelFedi;
use App\Traits\HasTerritories;
use App\Models\Member;
use Storage;

class Campaign extends Model
{
    /** @use HasFactory<\Database\Factories\TeamFactory> */
    use HasFactory;
    use ModelFedi;
    use HasTerritories;

    public $APtype='Group';
    public $type='Campaign';
    

    protected $appends = [
        'profile_photo_url','image_url'
    ];


    public function getProfilePhotoUrlAttribute()
    {
        if ($this->profile_image)
            return Storage::disk('public')->url($this->profile_image);
        return null;
    }

    public function getImageUrlAttribute()
    {
        if ($this->image)
            return Storage::disk('public')->url($this->image);
        return null;
    }


    protected $fillable = [
        'name',
        'profile_image',
        'image',
        'slug',
        'summary',
        'content',
        'team_id'];
    protected $hidden = [
        'private_key'
    ];


    public function Rol($user)
    {
        if (!$user) return false;

        $campaignId = $this->GetActivity()['id'];
        $rol = false;

        // Membresía directa del usuario (Person) en la campaña.
        $directa = Member::where('actor', $campaignId)
            ->where('object', $user->GetActivity()['id'])
            ->first();
        if ($directa) {
            $rol = $directa->status;
        }

        // Membresía a través de los equipos (Group) del usuario.
        foreach ($user->allTeams() as $t) {
            $getrol = Member::where('actor', $campaignId)
                ->where('object', $t->GetActivity()['id'])
                ->first();
            if ($getrol) {
                if ($rol !== 'admin' && in_array($getrol->status, ['admin', 'editor'], true)) {
                    $rol = $getrol->status;
                }
                if ($getrol->status === 'admin') {
                    $rol = 'admin';
                }
            }
        }

        return $rol;
    }

    public function GetAdmins()
    {
        // Devuelve array con los IDs de ActivityPub de todos los admins de la campaña
        $admins = Member::where('actor', $this->GetActivity()['id'])
            ->where('status', 'admin')
            ->pluck('object')
            ->toArray();
        return $admins;
    }

    // Relación con la table pivote con la tabla categories
    public function categories()
    {
        return $this->belongsToMany(Category::class, 'campaign_category', 'campaign_id', 'category_id');
    }


    protected static function boot()
    {
        parent::boot();
        static::creating(function ($team) {
            $keyPair = RSA::createKey(2048); // Tamaño de clave recomendado: 2048 bits
            $publicKey = $keyPair->getPublicKey()->toString('PKCS8');
            $privateKey = $keyPair->toString('PKCS8');
            $team->public_key = $publicKey;
            $team->private_key = $privateKey;
        });
    }

 

}
