<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $cuentas = DB::table('users')
            ->where('email', '<>', 'clara.ruiz@coordinador.mx')
            ->where(function (Builder $usuarios): void {
                $usuarios->where('email_tipo', 'coordinador')
                    ->orWhereIn('id', DB::table('usuario_rol')
                        ->join('roles', 'roles.id_rol', '=', 'usuario_rol.id_rol')
                        ->whereIn(DB::raw('LOWER(TRIM(roles.nombre_rol))'), [
                            'coordinador', 'coordinacion', 'coordinación', 'administrador', 'admin',
                        ])->select('usuario_rol.id_usuario'));
            });

        DB::table('sessions')->whereIn('user_id', (clone $cuentas)->select('id'))->delete();
        $cuentas->update(['estado_registro' => 'desactivado', 'remember_token' => null]);
    }

    public function down(): void
    {
        // Al revertir, las cuentas conservan la desactivación aplicada.
    }
};
