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
        $addLastActor = ! Schema::hasColumn('cards', 'last_actor');
        $addLastAct = ! Schema::hasColumn('cards', 'last_act');

        if ($addLastActor || $addLastAct) {
            Schema::table('cards', function (Blueprint $table) use ($addLastActor, $addLastAct): void {
                if ($addLastActor) {
                    $table->string('last_actor', 100)->default('');
                }

                if ($addLastAct) {
                    $table->string('last_act', 200)->default('');
                }
            });
        }

        if (! Schema::hasTable('card_activity')) {
            Schema::create('card_activity', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('card_id');
                $table->string('actor', 100)->default('');
                $table->string('act', 200)->default('');
                $table->dateTime('created_at')->useCurrent();
                $table->index(['card_id', 'id']);
                $table->foreign('card_id')->references('id')->on('cards')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('booking_events')) {
            Schema::create('booking_events', function (Blueprint $table): void {
                $table->increments('id');
                $table->longText('payload');
                $table->dateTime('created_at')->useCurrent();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Keep added activity and event history when rolling back.
    }
};
