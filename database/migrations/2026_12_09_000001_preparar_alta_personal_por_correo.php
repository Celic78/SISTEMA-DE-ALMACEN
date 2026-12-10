<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // email_tipo used to be an ENUM that was coupled to institutional email domains.
        // Make it extensible so pre-registered non-institutional addresses can be used.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE users MODIFY email_tipo VARCHAR(32) NULL');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('area', 100)->nullable()->after('email_tipo');
        });

        Schema::create('cupos_correo_alta', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->date('fecha');
            $table->unsignedTinyInteger('envios');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cupos_correo_alta');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('area');
        });
        // Keep email_tipo as VARCHAR: reverting to the old ENUM could truncate newer role values.
    }
};
