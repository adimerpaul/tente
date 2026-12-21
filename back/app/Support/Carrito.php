<?php

namespace App\Support;

use App\Models\Carrito as CarritoModel;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Acceso por carrito (negocio: Tenté, Ricoza…). Un usuario con carritos asignados sólo vende, ve y
 * atiende en cocina los suyos; sin ninguno asignado tiene todos. Con más de uno puede filtrar con ?carrito=ID.
 */
class Carrito
{
    /** Ids de los carritos a los que está restringido el usuario de la petición (null = todos). */
    public static function asignados(Request $request): ?array
    {
        return $request->user()?->carritosAsignados() ?: null;
    }

    /** Ids por los que hay que filtrar (null = sin filtro): el elegido en ?carrito si es suyo, o todos los suyos. */
    public static function filtro(Request $request): ?array
    {
        $elegido = $request->integer('carrito');

        return $elegido > 0 && self::permitido($request, $elegido) ? [$elegido] : self::asignados($request);
    }

    /** Aplica el filtro a una consulta Eloquent o DB::table. */
    public static function aplicar($query, Request $request, string $columna = 'carrito')
    {
        return $query->when(self::filtro($request), fn ($q, $ids) => $q->whereIn($columna, $ids));
    }

    public static function permitido(Request $request, ?int $carrito): bool
    {
        $asignados = self::asignados($request);

        return $asignados === null || in_array($carrito, $asignados, true);
    }

    /** Un usuario con carritos asignados no toca registros de otro carrito. */
    public static function autorizar(Request $request, $registro): void
    {
        abort_unless(self::permitido($request, $registro->carrito), 403, 'Este registro es de otro carrito');
    }

    /** Usuarios para los filtros: los que comparten algún carrito con quien consulta. */
    public static function usuarios(Request $request)
    {
        return User::when(self::asignados($request), fn ($q, $ids) => $q->where(fn ($q) => $q
            ->whereHas('carritos', fn ($q) => $q->whereIn('carritos.id', $ids))->orWhereDoesntHave('carritos')))
            ->orderBy('name')->get(['id', 'name']);
    }

    /** El único carrito del filtro, o null si se están mirando varios. */
    public static function unico(Request $request): ?CarritoModel
    {
        $ids = self::filtro($request);

        return $ids && count($ids) === 1 ? CarritoModel::withTrashed()->find($ids[0]) : null;
    }
}
