<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('boards', function (Blueprint $table) {
            $table->increments('id');
            $table->string('title', 190);
            $table->boolean('no_follow')->default(false);
            $table->dateTime('created_at')->useCurrent();
        });

        Schema::create('lists', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('board_id');
            $table->string('title', 190);
            $table->integer('position')->default(0);
            $table->boolean('is_done')->default(false);
            $table->dateTime('deleted_at')->nullable();
            $table->foreign('board_id')->references('id')->on('boards')->cascadeOnDelete();
            $table->index('deleted_at');
        });

        Schema::create('cards', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('list_id');
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->longText('data')->nullable();
            $table->integer('position')->default(0);
            $table->dateTime('deleted_at')->nullable();
            $table->string('last_actor', 100)->default('');
            $table->string('last_act', 200)->default('');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();
            $table->foreign('list_id')->references('id')->on('lists')->cascadeOnDelete();
            $table->index('deleted_at');
        });

        Schema::create('card_labels', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('card_id');
            $table->string('title', 100)->default('');
            $table->text('isi')->nullable();
            $table->string('color', 20)->default('biru');
            $table->integer('position')->default(0);
            $table->foreign('card_id')->references('id')->on('cards')->cascadeOnDelete();
        });

        Schema::create('audit_log', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id')->nullable();
            $table->string('email', 190)->nullable();
            $table->string('action', 80);
            $table->string('detail', 500)->default('');
            $table->string('ip', 64)->default('');
            $table->dateTime('created_at')->useCurrent();
            $table->index('created_at');
        });

        Schema::create('card_activity', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('card_id');
            $table->string('actor', 100)->default('');
            $table->string('act', 200)->default('');
            $table->dateTime('created_at')->useCurrent();
            $table->foreign('card_id')->references('id')->on('cards')->cascadeOnDelete();
            $table->index(['card_id', 'id']);
        });

        Schema::create('booking_events', function (Blueprint $table) {
            $table->increments('id');
            $table->longText('payload');
            $table->dateTime('created_at')->useCurrent();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->unsignedInteger('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('booking_events');
        Schema::dropIfExists('card_activity');
        Schema::dropIfExists('audit_log');
        Schema::dropIfExists('card_labels');
        Schema::dropIfExists('cards');
        Schema::dropIfExists('lists');
        Schema::dropIfExists('boards');
    }
};
