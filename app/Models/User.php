<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Concerns\HasTeams;
use App\Support\AdminFeatures;
use Carbon\Carbon;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use NotificationChannels\WebPush\HasPushSubscriptions;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements PasskeyUser
{
    protected $fillable = [
        'name', 'nik', 'email', 'password', 'current_team_id',
        'jabatan', 'departemen', 'site', 'is_admin', 'participation_level', 'avatar',
    ];

    protected $hidden = [
        'password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token',
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPushSubscriptions, HasRoles, HasTeams, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable {
        // Fitur teams spatie dimatikan (config/permission.php); teams() milik aplikasi.
        HasTeams::teams insteadof HasRoles;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'is_admin' => 'boolean',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->is_admin && $this->hasRole(AdminFeatures::superAdminRole());
    }

    /**
     * Semua izin admin yang dipegang, mis. ["safety.laporan-bahaya.view", ...].
     *
     * @return array<int, string>
     */
    public function adminPermissions(): array
    {
        if (! $this->is_admin) {
            return [];
        }

        if ($this->isSuperAdmin()) {
            return AdminFeatures::permissionNames();
        }

        return $this->getAllPermissions()->pluck('name')->values()->all();
    }

    /** Halaman admin pertama (urutan katalog) yang boleh dibuka; null bila tidak ada. */
    public function firstAdminHref(): ?string
    {
        $permissions = $this->adminPermissions();

        foreach (AdminFeatures::all() as $key => $feature) {
            if (in_array("{$key}.view", $permissions, true)) {
                return $feature['href'];
            }
        }

        return null;
    }

    public function bugarSelamats()
    {
        return $this->hasMany(BugarSelamat::class);
    }

    public function laporanBahayas()
    {
        return $this->hasMany(LaporanBahaya::class);
    }

    public function observasiKeselamatans()
    {
        return $this->hasMany(ObservasiKeselamatan::class);
    }

    public function komunikasiJsas()
    {
        return $this->hasMany(KomunikasiJsa::class);
    }

    public function inspeksiTambangs()
    {
        return $this->hasMany(InspeksiTambang::class);
    }

    public function inspeksiKantors()
    {
        return $this->hasMany(InspeksiKantor::class);
    }

    public function inspeksiMesses()
    {
        return $this->hasMany(InspeksiMess::class);
    }

    public function inspeksiWorkshops()
    {
        return $this->hasMany(InspeksiWorkshop::class);
    }

    public function areaPics()
    {
        return $this->hasMany(AreaPic::class);
    }

    public function badges()
    {
        return $this->hasMany(UserBadge::class);
    }

    public function sites(): BelongsToMany
    {
        return $this->belongsToMany(Site::class);
    }

    /** Sembunyikan akun Super Admin (untuk admin yang bukan Super Admin). */
    public function scopeWithoutSuperAdmins(Builder $query): Builder
    {
        return $query->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('name', config('admin-features.super_admin_role')));
    }

    /** Akun ini memegang peran Super Admin (tanpa melihat status is_admin). */
    public function holdsSuperAdminRole(): bool
    {
        return $this->hasRole(config('admin-features.super_admin_role'));
    }

    public function scopeAssignedToSite(Builder $query, string $site): Builder
    {
        return $query->where(function (Builder $query) use ($site) {
            $query->where('site', $site)
                ->orWhereHas('sites', fn (Builder $sites) => $sites->where('value', $site));
        });
    }

    public function assignedSiteValues(): array
    {
        $assigned = $this->relationLoaded('sites')
            ? $this->sites->pluck('value')
            : $this->sites()->pluck('value');

        return $assigned
            ->when($this->site, fn ($sites) => $sites->push($this->site))
            ->unique()
            ->values()
            ->all();
    }

    public function currentStreak(): int
    {
        $dates = $this->bugarSelamats()
            ->selectRaw('DATE(tanggal) as tgl')
            ->where('tanggal', '>=', now()->subDays(90)->toDateString())
            ->distinct()
            ->orderByDesc('tgl')
            ->pluck('tgl')
            ->map(fn ($d) => Carbon::parse($d)->startOfDay());

        if ($dates->isEmpty()) {
            return 0;
        }

        // Streak hanya valid jika entry terakhir adalah hari ini atau kemarin
        $today = now()->startOfDay();
        if ($dates->first()->lt($today->copy()->subDay())) {
            return 0;
        }

        $streak = 0;
        $cursor = $dates->first()->copy();

        foreach ($dates as $date) {
            if ($date->isSameDay($cursor)) {
                $streak++;
                $cursor->subDay();
            } else {
                break;
            }
        }

        return $streak;
    }
}
