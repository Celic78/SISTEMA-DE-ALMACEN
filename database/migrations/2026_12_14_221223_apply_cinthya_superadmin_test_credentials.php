<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

return new class extends Migration
{
    public function up(): void
    {
        $email = 'celiccorteslopez2007@gmail.com';
        $password = config('auth.superadmin_temp_password');

        if (! is_string($password) || trim($password) === '') {
            throw new RuntimeException('Define SUPERADMIN_TEMP_PASSWORD en el .env antes de ejecutar esta migración.');
        }

        DB::transaction(function () use ($email, $password): void {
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

            $superadministradora = DB::table('users')
                ->whereRaw('LOWER(email) = ?', [$email])
                ->lockForUpdate()
                ->first(['id']);

            if ($superadministradora === null) {
                throw new RuntimeException('La cuenta superadministradora no existe; ejecuta primero la migración de promoción.');
            }

            DB::table('sessions')->where('user_id', $superadministradora->id)->delete();
            DB::table('users')->where('id', $superadministradora->id)->update([
                'name' => 'CINTHYA CELIC CORTES',
                'email_tipo' => 'coordinador',
                'estado_registro' => 'aprobado',
                'password' => Hash::make($password),
                'debe_cambiar_password' => true,
                'updated_at' => now(),
            ]);
        });
    }

    public function down(): void
    {
        // Keep the privileged account and its password change requirement intact.
    }
};
