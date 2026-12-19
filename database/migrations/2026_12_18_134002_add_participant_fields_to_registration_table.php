<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('registration', function (Blueprint $table) {
            if (! Schema::hasColumn('registration', 'full_name')) {
                $table->string('full_name')->nullable()->after('event_id');
            }
            if (! Schema::hasColumn('registration', 'email')) {
                $table->string('email')->nullable()->after('full_name');
            }
            if (! Schema::hasColumn('registration', 'phone_number')) {
                $table->string('phone_number', 30)->nullable()->after('email');
            }
            if (! Schema::hasColumn('registration', 'major')) {
                $table->string('major')->nullable()->after('phone_number');
            }
        });

        // Backfill existing registrations from their associated user without touching timestamps or deleting data.
        DB::table('registration')
            ->whereNull('full_name')
            ->orWhereNull('email')
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                $userIds = $rows->pluck('user_id')->unique()->all();
                $users = DB::table('users')->whereIn('id', $userIds)->get()->keyBy('id');

                foreach ($rows as $row) {
                    $user = $users->get($row->user_id);
                    if (! $user) {
                        continue;
                    }

                    DB::table('registration')
                        ->where('id', $row->id)
                        ->update([
                            'full_name' => $row->full_name ?? $user->name,
                            'email' => $row->email ?? $user->email,
                        ]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('registration', function (Blueprint $table) {
            $columns = array_filter([
                Schema::hasColumn('registration', 'full_name') ? 'full_name' : null,
                Schema::hasColumn('registration', 'email') ? 'email' : null,
                Schema::hasColumn('registration', 'phone_number') ? 'phone_number' : null,
                Schema::hasColumn('registration', 'major') ? 'major' : null,
            ]);

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
