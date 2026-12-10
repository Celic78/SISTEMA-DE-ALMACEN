<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::withoutForeignKeyConstraints(function (): void {
                DB::transaction(function (): void {
                    Schema::table('users', function (Blueprint $table): void {
                        $table->string('email_tipo', 32)->nullable()->change();
                    });
                    $this->agregarAccesos();
                });
            });

            return;
        }

        $this->agregarAccesos();
    }

    private function agregarAccesos(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->json('accesos_inicio')->nullable();
        });
    }

    public function down(): void
    {
        // Conservar los tipos de cuenta que se hayan incorporado después de la migración.
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('accesos_inicio');
        });
    }
};
