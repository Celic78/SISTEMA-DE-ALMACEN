<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $email = 'celiccorteslopez2007@gmail.com';
            $user = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->lockForUpdate()->first();

            if ($user === null) {
                $id = DB::table('users')->insertGetId([
                    'name' => 'CINTHYA CELIC CORTES',
                    'email' => $email,
                    'password' => Hash::make(Str::random(64)),
                    'email_tipo' => 'coordinador',
                    'estado_registro' => 'aprobado',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } else {
                $id = $user->id;
                DB::table('users')->where('id', $id)->update([
                    'name' => 'CINTHYA CELIC CORTES',
                    'email' => $email,
                    'email_tipo' => 'coordinador',
                    'estado_registro' => 'aprobado',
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
