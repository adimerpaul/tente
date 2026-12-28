<?php

namespace App\Http\Controllers;

use App\Models\Caja;
use App\Models\Carrito;
use App\Models\Movimiento;
use App\Models\Producto;
use App\Models\Venta;
use App\Support\Carrito as Acceso;
use App\Support\Logo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Carritos: los negocios que venden en el local, cada uno con su menú, color y logo. */
class CarritoController extends Controller
{
    /**
     * Carritos del usuario (también los desactivados, para filtrar su historial). Los usan todas las pantallas.
     * Con ?todos=1, quien administra carritos o usuarios los recibe todos, con cuántos platos tiene cada uno.
     */
    public function index(Request $request)
    {
        $todos = $request->boolean('todos') && $request->user()->hasAnyPermission(['Gestionar Carritos', 'Crear Usuarios', 'Editar Usuarios']);
        $asignados = $todos ? null : Acceso::asignados($request);
        $carritos = Carrito::when($asignados, fn ($q, $ids) => $q->whereIn('id', $ids))->orderBy('orden')->orderBy('id')->get();
        if ($todos) {
            $platos = Producto::selectRaw('carrito, COUNT(*) as total')->groupBy('carrito')->pluck('total', 'carrito');
            $carritos->each(fn ($c) => $c->setAttribute('productos_count', (int) ($platos[$c->id] ?? 0)));
        }

        return response()->json($carritos);
    }

    /** El carrito nuevo nace con una copia del menú de Tenté, para editarla en lugar de empezar de cero. */
    public function store(Request $request)
    {
        $this->requirePermission($request);
        $data = $this->validatedData($request);
        $data['orden'] ??= (int) Carrito::max('orden') + 1;

        $carrito = DB::transaction(function () use ($data) {
            $carrito = Carrito::create($data);
            $carrito->copiarMenu();

            return $carrito;
        });

        return response()->json($carrito->fresh(), 201);
    }

    public function update(Request $request, Carrito $carrito)
    {
        $this->requirePermission($request);
        $data = $this->validatedData($request, $carrito);
        $data['orden'] ??= $carrito->orden;
        $carrito->update($data);

        return response()->json($carrito->fresh());
    }

    /** Sólo se elimina un carrito sin uso; si ya vendió se desactiva, para no perder su historial. Su menú se va con él. */
    public function destroy(Request $request, Carrito $carrito)
    {
        $this->requirePermission($request);
        abort_if($carrito->id === Carrito::PRINCIPAL, 422, 'El carrito principal no se puede eliminar');
        abort_if(Venta::where('carrito', $carrito->id)->exists() || Movimiento::where('carrito', $carrito->id)->exists() || Caja::where('carrito', $carrito->id)->exists(), 422,
            'El carrito tiene ventas, movimientos o cajas: desactívalo en lugar de eliminarlo');
        // Un usuario que se quedara sin carritos pasaría a tenerlos todos.
        abort_if($carrito->usuarios()->exists(), 422, 'El carrito tiene usuarios asignados: quítaselo primero');
        DB::transaction(function () use ($carrito) {
            Producto::where('carrito', $carrito->id)->get()->each->delete();
            $carrito->delete();
        });

        return response()->json(['message' => 'Carrito eliminado']);
    }

    public function uploadLogo(Request $request, Carrito $carrito)
    {
        $this->requirePermission($request);
        $request->validate(['logo' => ['required', 'image', 'max:8192']]);
        $anterior = $carrito->logo;
        $carrito->update(['logo' => Logo::guardar($request->file('logo'), 'carrito_'.$carrito->id)]);
        Logo::borrar($anterior);

        return response()->json($carrito->fresh());
    }

    private function validatedData(Request $request, ?Carrito $carrito = null): array
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:80', Rule::unique('carritos')->whereNull('deleted_at')->ignore($carrito)],
            'eslogan' => ['nullable', 'string', 'max:150'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'color_secundario' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'activo' => ['sometimes', 'boolean'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:65000'],
        ]);
        $data['nombre'] = trim($data['nombre']);

        return $data;
    }

    private function requirePermission(Request $request): void
    {
        abort_unless($request->user()?->hasPermissionTo('Gestionar Carritos'), 403, 'No tiene permiso para realizar esta acción');
    }
}
