<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Turnos de caja. El local tiene una sola caja: se abre con un monto, se vende y se cierra
     * con el efectivo entregado. El turno cruza la medianoche (22:00 → 02:00), por eso ventas y
     * movimientos se atan a la caja con caja_id y no a la fecha.
     *
     * estado: ABIERTA | CERRADA. `abierta` vale 1 en la caja abierta y NULL en las cerradas:
     * al ser única, la base de datos impide dos cajas abiertas a la vez.
     * Los totales se congelan al cerrar (snapshot), igual que los nombres de usuario.
     */
    private array $permisos = ['Abrir Caja', 'Cerrar Caja', 'Ver Cierres de Caja'];

    public function up(): void
    {
        Schema::create('cajas', function (Blueprint $table) {
            $table->id();
            $table->string('numero')->nullable()->index();
            $table->string('estado', 20)->default('ABIERTA')->index();
            $table->unsignedTinyInteger('abierta')->nullable()->unique();
            $table->foreignId('user_apertura_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('usuario_apertura');
            $table->dateTime('fecha_apertura')->index();
            $table->decimal('monto_apertura', 12, 2);
            $table->string('observacion_apertura', 500)->nullable();
            $table->foreignId('user_cierre_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('usuario_cierre')->nullable();
            $table->dateTime('fecha_cierre')->nullable();
            $table->unsignedInteger('ventas_cantidad')->default(0);
            foreach (['ventas_total', 'ventas_efectivo', 'ventas_qr', 'ingresos', 'ingresos_efectivo', 'egresos', 'egresos_efectivo'] as $columna) {
                $table->decimal($columna, 12, 2)->default(0);
            }
            $table->decimal('monto_esperado', 12, 2)->nullable(); // efectivo que debería haber
            $table->decimal('monto_cierre', 12, 2)->nullable();   // efectivo contado y entregado
            $table->decimal('diferencia', 12, 2)->nullable();     // monto_cierre - monto_esperado
            $table->string('observacion_cierre', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        foreach (['ventas', 'movimientos'] as $tabla) {
            Schema::table($tabla, function (Blueprint $table) {
                $table->foreignId('caja_id')->nullable()->after('id')->constrained('cajas')->nullOnDelete();
            });
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach ($this->permisos as $name) {
            Permission::updateOrCreate(['name' => $name, 'guard_name' => 'web'], ['grupo' => 'Caja', 'orden' => 2]);
        }
        Role::findByName('Administrador')->givePermissionTo($this->permisos);
        // Sin caja abierta no se vende: quien ya podía vender (por rol o permiso extra) puede abrirla y cerrarla.
        $vender = Permission::where('name', 'Crear Ventas')->firstOrFail();
        foreach ([...$vender->roles, ...$vender->users] as $quien) {
            $quien->givePermissionTo(['Abrir Caja', 'Cerrar Caja']);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', $this->permisos)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['ventas', 'movimientos'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $table) => $table->dropConstrainedForeignId('caja_id'));
        }
        Schema::dropIfExists('cajas');
    }
};
