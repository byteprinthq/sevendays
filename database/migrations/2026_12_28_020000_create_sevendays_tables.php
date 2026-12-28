<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sevendays_jobs', function (Blueprint $table): void {
            $table->increments('id');
            $table->unsignedInteger('server_id')->index();
            $table->unsignedInteger('user_id')->nullable();
            $table->string('kind', 16);
            $table->string('status', 12)->index();
            $table->string('step', 12);
            $table->string('note', 32)->nullable();
            $table->unsignedInteger('tick')->default(0);
            $table->longText('data');
            $table->timestamps();
        });
        Schema::create('sevendays_plans', function (Blueprint $table): void {
            $table->unsignedInteger('server_id')->primary();
            $table->unsignedInteger('user_id')->nullable();
            $table->text('restart')->nullable();
            $table->unsignedBigInteger('next_at')->nullable()->index();
            $table->boolean('moved')->default(false);
            $table->boolean('tell')->default(false)->index();
            $table->unsignedInteger('teller_id')->nullable();
            $table->unsignedInteger('told')->nullable();
            $table->string('note', 32)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sevendays_plans', 'sevendays_jobs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
