<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements AuditableContract
{
    use Auditable, HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    protected $fillable = [
        'name',
        'username',
        'email',
        'celular',
        'ci',
        'password',
        'avatar',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'deleted_at',
        'created_at',
        'updated_at',
        'puesto',
    ];

    /** Carritos en los que puede vender y atender; sin ninguno = todos. */
    public function carritos()
    {
        return $this->belongsToMany(Carrito::class);
    }

    /** Ids de sus carritos; vacío = todos. */
    public function carritosAsignados(): array
    {
        return $this->carritos->pluck('id')->sort()->values()->all();
    }
}
