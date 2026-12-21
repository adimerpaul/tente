<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Los carritos dejan de ser un número (1..10) y pasan a ser negocios con nombre, color y logo:
     * Tenté (id 1, el de siempre) y Ricoza. Cada producto es de un carrito y el usuario puede
     * tener uno o varios (carrito_user); sin filas = todos.
     * Todo lo registrado hasta ahora es de Tenté; el número de puesto anterior queda en `puesto`.
     */
    public function up(): void
    {
        Schema::create('carritos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->string('eslogan', 150)->nullable();
            $table->string('color', 7)->default('#E9682F');
            $table->string('color_secundario', 7)->default('#9F2321');
            $table->string('logo')->nullable();
            $table->boolean('activo')->default(true);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        $empresa = DB::table('configuraciones')->first();
        $nombre = mb_substr($empresa->nombre_empresa ?? 'Tenté', 0, 80);
        DB::table('carritos')->insert([
            ['id' => 1, 'nombre' => $nombre, 'eslogan' => $empresa->eslogan ?? 'Sabor y Sazón', 'color' => '#E9682F', 'color_secundario' => '#9F2321', 'logo' => $empresa->logo ?? 'empresa/logo_tente.webp', 'orden' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'nombre' => 'Ricoza', 'eslogan' => null, 'color' => '#FD9706', 'color_secundario' => '#10393B', 'logo' => 'empresa/logo_ricoza.webp', 'orden' => 2, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::create('carrito_user', function (Blueprint $table) {
            $table->foreignId('carrito_id')->constrained('carritos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['carrito_id', 'user_id']);
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->unsignedBigInteger('carrito')->default(1)->after('id')->index();
        });

        foreach (['ventas', 'movimientos', 'users'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $table) => $table->renameColumn('carrito', 'puesto'));
        }
        foreach (['ventas' => 'ticket', 'movimientos' => 'numero'] as $tabla => $despues) {
            Schema::table($tabla, function (Blueprint $table) use ($tabla, $despues) {
                $table->unsignedBigInteger('carrito')->nullable()->after($despues);
                $table->string('carrito_nombre', 80)->nullable()->after('carrito');
                $table->index(['carrito', 'fecha'], "{$tabla}_carrito_negocio_index");
            });
            DB::table($tabla)->update(['carrito' => 1, 'carrito_nombre' => $nombre]);
        }

        // Permiso nuevo para administrar los carritos.
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::updateOrCreate(['name' => 'Gestionar Carritos', 'guard_name' => 'web'], ['grupo' => 'Configuración', 'orden' => 7]);
        $admin = Role::findByName('Administrador');
        $admin->givePermissionTo('Gestionar Carritos');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Quien tenía un puesto sigue limitado a Tenté; los administradores ven todos los carritos.
        $admins = DB::table(config('permission.table_names.model_has_roles'))->where('role_id', $admin->id)->pluck('model_id');
        foreach (DB::table('users')->whereNotNull('puesto')->whereNotIn('id', $admins)->pluck('id') as $id) {
            DB::table('carrito_user')->insert(['carrito_id' => 1, 'user_id' => $id]);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'Gestionar Carritos')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['ventas', 'movimientos'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) use ($tabla) {
                $table->dropIndex("{$tabla}_carrito_negocio_index");
                $table->dropColumn(['carrito', 'carrito_nombre']);
            });
        }
        foreach (['ventas', 'movimientos', 'users'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $table) => $table->renameColumn('puesto', 'carrito'));
        }
        Schema::table('productos', function (Blueprint $table) {
            $table->dropIndex(['carrito']);
            $table->dropColumn('carrito');
        });
        Schema::dropIfExists('carrito_user');
        Schema::dropIfExists('carritos');
    }
};
