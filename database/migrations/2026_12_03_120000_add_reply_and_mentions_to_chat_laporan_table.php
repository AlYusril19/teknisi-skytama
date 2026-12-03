<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * reply_to_id : komentar yang dibalas (null jika komentar biasa)
     * mentions    : daftar user_id yang di-@mention, contoh [12, 15]
     */
    public function up(): void
    {
        Schema::table('chat_laporan', function (Blueprint $table) {
            $table->foreignId('reply_to_id')->nullable()->after('user_id')
                ->constrained('chat_laporan')->nullOnDelete();
            $table->json('mentions')->nullable()->after('isi');
        });
    }

    public function down(): void
    {
        Schema::table('chat_laporan', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reply_to_id');
            $table->dropColumn('mentions');
        });
    }
};
