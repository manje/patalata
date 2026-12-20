<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Laravel\Jetstream\Events\TeamCreated;
use Laravel\Jetstream\Events\TeamDeleted;
use Laravel\Jetstream\Events\TeamUpdated;
use Laravel\Jetstream\Team as JetstreamTeam;
use Illuminate\Support\Str; // Importar la clase Str
use phpseclib3\Crypt\RSA;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Storage;
use App\Traits\ModelFedi;
use App\Traits\HasTerritories;


class Team extends JetstreamTeam
{
    /** @use HasFactory<\Database\Factories\TeamFactory> */
    use HasFactory;
    use ModelFedi;
    use HasTerritories;

    public $APtype='Group';
    public $type='Team';

    protected $appends = [
        'profile_photo_url',
    ];


    public function getProfilePhotoUrlAttribute()
    {
        if ($this->profile_image)
            return Storage::disk('public')->url($this->profile_image);
        return null;
    }


    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'personal_team',
        'profile_image',
        'slug'
    ];
    protected $hidden = [
        'private_key'
    ];

    /**
     * The event map for the model.
     *
     * @var array<string, class-string>
     */
    protected $dispatchesEvents = [
        'created' => TeamCreated::class,
        'updated' => TeamUpdated::class,
        'deleted' => TeamDeleted::class,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'personal_team' => 'boolean',
        ];
    }

    public function syncFederatedMember($user, ?string $role = null): void
    {
        if (!$this->slug || !$user) return;
        $role = in_array($role, ['admin', 'editor'], true) ? $role : 'editor';
        $actorId = $this->GetActivity()['id'];
        $objectId = $user->GetActivity()['id'];
        $member = Member::where('actor', $actorId)->where('object', $objectId)->first();
        if ($member) {
            if ($member->status !== $role) {
                $member->status = $role;
                $member->save();
            }
            return;
        }
        Member::create([
            'actor' => $actorId,
            'object' => $objectId,
            'status' => $role,
        ]);
    }

    public function removeFederatedMember($user): void
    {
        if (!$this->slug || !$user) return;
        $actorId = $this->GetActivity()['id'];
        $objectId = $user->GetActivity()['id'];
        $members = Member::where('actor', $actorId)->where('object', $objectId)->get();
        foreach ($members as $member) {
            $member->delete();
        }
    }

    public function syncAllFederatedMembers(): void
    {
        if (!$this->slug) return;
        foreach ($this->users as $user) {
            $role = optional($user->membership)->role ?: 'editor';
            $this->syncFederatedMember($user, $role);
        }
        if ($this->owner) {
            $this->syncFederatedMember($this->owner, 'admin');
        }
    }

    public function Rol($user)
    {
        if (!$user || !$this->slug) return false;
        if ($user->id === $this->user_id) return 'admin';
        if ($user->belongsToTeam($this)) {
            $role = optional($user->teamRole($this))->key;
            if (in_array($role, ['admin', 'editor'], true)) return $role;
            return 'editor';
        }
        return false;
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

        static::created(function ($team) {
            try {
                if ($team->slug && $team->owner) {
                    $team->syncFederatedMember($team->owner, 'admin');
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Team federation created: ' . $e->getMessage());
            }
        });

        static::deleting(function ($team) {
            try {
                if (!$team->slug) return;
                $actorId = $team->GetActivity()['id'];
                foreach (Member::where('actor', $actorId)->get() as $member) {
                    $member->delete();
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Team federation deleting: ' . $e->getMessage());
            }
        });
    }

 

}
