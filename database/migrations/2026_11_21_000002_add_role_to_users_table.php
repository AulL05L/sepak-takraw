<?php

use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 20)->default(Role::Atlet->value)->after('email');

            // Hanya terisi untuk peran atlet. Satu akun memegang tepat satu atlet.
            $table->foreignId('athlete_id')->nullable()->after('role')
                ->constrained()->nullOnDelete();

            // CB-5: sandi awal dari pelatih wajib diganti saat login pertama.
            $table->boolean('must_change_password')->default(true)->after('password');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('athlete_id');
            $table->index('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['athlete_id']);
            $table->dropIndex(['role']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('athlete_id');
            $table->dropColumn(['role', 'must_change_password']);
        });
    }
};
