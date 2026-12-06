<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('email_verified_at')->nullable()->after('email');
            });
        }

        if (! Schema::hasTable('email_otps')) {
            // Akun yang sudah ada sebelum Tahap 10 dianggap sudah terverifikasi agar tidak terkunci.
            DB::table('users')
                ->whereNull('email_verified_at')
                ->update(['email_verified_at' => now()]);

            Schema::create('email_otps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('purpose', 32);
                $table->string('code_hash');
                $table->unsignedTinyInteger('attempts')->default(0);
                $table->dateTime('expires_at');
                $table->dateTime('last_sent_at');
                $table->timestamp('created_at')->nullable();

                $table->unique(['user_id', 'purpose']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_otps');

        if (Schema::hasColumn('users', 'email_verified_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('email_verified_at');
            });
        }
    }
};
