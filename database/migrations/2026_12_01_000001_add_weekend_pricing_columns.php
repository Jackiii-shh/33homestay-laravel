<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_types', function (Blueprint $table) {
            $table->unsignedInteger('weekend_price_per_night')->nullable()->after('price_per_night');
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->unsignedSmallInteger('weekday_nights')->nullable()->after('nights');
            $table->unsignedSmallInteger('weekend_nights')->nullable()->after('weekday_nights');
            $table->unsignedInteger('weekday_rate')->nullable()->after('price_per_night');
            $table->unsignedInteger('weekend_rate')->nullable()->after('weekday_rate');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['weekday_nights', 'weekend_nights', 'weekday_rate', 'weekend_rate']);
        });

        Schema::table('room_types', function (Blueprint $table) {
            $table->dropColumn('weekend_price_per_night');
        });
    }
};
