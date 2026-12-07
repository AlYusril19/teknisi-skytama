<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Mirror user dari API gudang (id sama dengan id user di gudang).
 * Diperbarui otomatis saat login dan saat data user diambil dari API (App\Services\UserMirror).
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    // id mengikuti id user di API gudang, bukan auto increment lokal
    public $incrementing = false;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id',
        'name',
        'email',
        'password',
        'role',
        'status',
        'photo',
        'nohp',
        'id_telegram',
        'last_login_at',
        'synced_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'last_login_at' => 'datetime',
        'synced_at' => 'datetime',
        'password' => 'hashed',
    ];

    /** Bentuk data sama seperti respons /api/get-user/{id} dari gudang. */
    /**
     * Hanya akun aktif: status "aktif", atau kosong (mirror lama yang belum tersinkron, perilaku lama).
     * Dipakai di semua pilihan / inputan user (jadwal, KPI, aduan, role) agar akun nonaktif tidak bisa dipilih.
     */
    public function scopeAktif($q)
    {
        return $q->where(fn ($w) => $w->whereNull('status')->orWhere('status', '')->orWhere('status', 'aktif'));
    }

    /** Aturan validasi: id user yang ada DAN aktif (akun nonaktif tidak bisa dipilih di form). */
    public static function ruleAktif(): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('users', 'id')
            ->where(fn ($w) => $w->whereNull('status')->orWhere('status', '')->orWhere('status', 'aktif'));
    }

    public function isAktif(): bool
    {
        return in_array((string) $this->status, ['', 'aktif'], true);
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'status' => $this->status,
            'photo' => $this->photo,
            'nohp' => $this->nohp,
            'id_telegram' => $this->id_telegram,
            'mirror' => true,
        ];
    }
}
