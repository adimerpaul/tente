<?php

namespace App\Models;

use App\Models\Concerns\ConLogo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use OwenIt\Auditing\Auditable;
use OwenIt\Auditing\Contracts\Auditable as AuditableContract;

/** Negocio que vende en el local (Tenté, Ricoza…), con su color, su logo y su propio menú. */
class Carrito extends Model implements AuditableContract
{
    use Auditable, ConLogo, SoftDeletes;

    /** Tenté: el carrito por defecto de los productos; no se elimina. */
    public const PRINCIPAL = 1;

    protected $fillable = ['nombre', 'eslogan', 'color', 'color_secundario', 'logo', 'activo', 'orden'];

    protected $casts = ['activo' => 'boolean', 'orden' => 'integer'];

    public function usuarios()
    {
        return $this->belongsToMany(User::class);
    }

    /** Copia el menú del carrito principal (Tenté) como platos propios, con código del nuevo carrito: POS-001… */
    public function copiarMenu(): void
    {
        $prefijo = mb_strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($this->nombre)), 0, 3)) ?: 'CAR';
        $codigos = Producto::withTrashed()->pluck('codigo')->flip()->all();
        $numero = 0;
        foreach (Producto::where('carrito', self::PRINCIPAL)->orderBy('orden')->orderBy('id')->get() as $plato) {
            do {
                $codigo = $prefijo.'-'.str_pad((string) ++$numero, 3, '0', STR_PAD_LEFT);
            } while (isset($codigos[$codigo]));
            $plato->replicate()->fill(['carrito' => $this->id, 'codigo' => $codigo])->save();
        }
    }
}
