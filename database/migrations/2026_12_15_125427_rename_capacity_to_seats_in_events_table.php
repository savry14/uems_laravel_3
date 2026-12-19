<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasColumn('events', 'capacity') && ! Schema::hasColumn('events', 'seats')) {
            Schema::table('events', function (Blueprint $table) {
                $table->renameColumn('capacity', 'seats');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('events', 'seats') && ! Schema::hasColumn('events', 'capacity')) {
            Schema::table('events', function (Blueprint $table) {
                $table->renameColumn('seats', 'capacity');
            });
        }
    }
};
