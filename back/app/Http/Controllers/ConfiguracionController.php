<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use App\Support\Logo;
use Illuminate\Http\Request;

class ConfiguracionController extends Controller
{
    public function show()
    {
        return response()->json(Configuracion::firstOrCreate([], ['nombre_empresa' => 'Tenté']));
    }

    public function update(Request $request)
    {
        abort_unless($request->user()?->hasPermissionTo('Gestionar Configuración'), 403);
        $data = $request->validate([
            'nombre_empresa' => ['required', 'string', 'max:150'],
            'eslogan' => ['nullable', 'string', 'max:150'],
            'nit' => ['nullable', 'string', 'max:50'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:80'],
        ]);
        $config = Configuracion::firstOrCreate([], ['nombre_empresa' => 'Tenté']);
        $config->update($data);

        return response()->json($config);
    }

    public function uploadLogo(Request $request)
    {
        abort_unless($request->user()?->hasPermissionTo('Gestionar Configuración'), 403);
        $request->validate(['logo' => ['required', 'image', 'max:8192']]);
        $config = Configuracion::firstOrCreate([], ['nombre_empresa' => 'Tenté']);
        $anterior = $config->logo;
        $config->update(['logo' => Logo::guardar($request->file('logo'), 'logo')]);
        Logo::borrar($anterior);

        return response()->json($config->fresh());
    }
}
