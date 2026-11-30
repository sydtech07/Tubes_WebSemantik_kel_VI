<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('movie_title', 255)->nullable()->after('movie_slug');
            $table->string('cinema_name', 255)->nullable()->after('cinema_id');
            $table->string('cinema_city', 160)->nullable()->after('cinema_name');
            $table->text('cinema_address')->nullable()->after('cinema_city');
            $table->string('cinema_region', 120)->nullable()->after('cinema_address');
            $table->string('auditorium_name', 160)->nullable()->after('cinema_region');
            $table->dateTime('show_end')->nullable()->after('show_start');
            $table->string('video_format', 30)->nullable()->after('show_end');
            $table->string('subtitle_language', 30)->nullable()->after('video_format');
            $table->unsignedBigInteger('ticket_price')->nullable()->after('seat_count');
            $table->string('status_reason', 50)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'movie_title',
                'cinema_name',
                'cinema_city',
                'cinema_address',
                'cinema_region',
                'auditorium_name',
                'show_end',
                'video_format',
                'subtitle_language',
                'ticket_price',
                'status_reason',
            ]);
        });
    }
};
