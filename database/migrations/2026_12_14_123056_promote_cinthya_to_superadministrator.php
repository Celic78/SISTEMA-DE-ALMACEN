<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $email = 'celiccorteslopez2007@gmail.com';
            $password = config('auth.superadmin_temp_password');

            if (! is_string($password) || trim($password) === '') {
                throw new RuntimeException('Define SUPERADMIN_TEMP_PASSWORD en el .env antes de ejecutar esta migración.');
            }

            $coordinadorAnterior = DB::table('users')
                ->whereRaw('LOWER(email) = ?', ['9000001@coordinador.uptex.edu.mx'])
                ->lockForUpdate()
                ->first(['id']);

            if ($coordinadorAnterior !== null) {
                DB::table('sessions')->where('user_id', $coordinadorAnterior->id)->delete();
                DB::table('users')->where('id', $coordinadorAnterior->id)->update([
                    'estado_registro' => 'desactivado',
                    'remember_token' => null,
                    'updated_at' => now(),
                ]);
            }

            $user = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();

            if ($user === null) {
                $id = DB::table('users')->insertGetId([
                    'name' => 'CINTHYA CELIC CORTES',
                    'email' => $email,
                    'password' => Hash::make($password),
                    'email_tipo' => 'coordinador',
                    'estado_registro' => 'aprobado',
                    'debe_cambiar_password' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $id = $user->id;
                DB::table('users')->where('id', $id)->update([
                    'name' => 'CINTHYA CELIC CORTES',
                    'email' => $email,
                    'password' => Hash::make($password),
                    'email_tipo' => 'coordinador',
                    'estado_registro' => 'aprobado',
                    'debe_cambiar_password' => true,
                    'updated_at' => now(),
                ]);
            }

            $roleId = DB::table('roles')->where('nombre_rol', 'Coordinador')->value('id_rol');
            if ($roleId === null) {
                $roleId = DB::table('roles')->insertGetId([
                    'nombre_rol' => 'Coordinador',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('usuario_rol')->insertOrIgnore([
                'id_usuario' => $id,
                'id_rol' => $roleId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        // Retain this account's access when rolling back unrelated changes.
    }
};
