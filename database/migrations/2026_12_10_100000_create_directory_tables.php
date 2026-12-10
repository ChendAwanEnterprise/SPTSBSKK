<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M2 Directory: JPN (states), PPD (districts), schools, sports and PLD.
 */
return new class extends Migration
{
    public function up(): void
    {
        // JPN: the 16 state education departments.
        Schema::create('states', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique()->comment('ISO 3166-2:MY, e.g. MY-01');
            $table->string('name')->unique();
            $table->timestamps();
        });

        // PPD: district education offices. Names are stored upper-case.
        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('state_id')->constrained()->restrictOnDelete();
            $table->string('code', 20)->nullable()->unique();
            $table->string('name');
            $table->timestamps();

            $table->unique(['state_id', 'name']);
        });

        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique()->comment('KPM school code');
            $table->string('name');
            // state_id is kept alongside district_id for fast JPN-scoped queries.
            $table->foreignId('state_id')->constrained()->restrictOnDelete();
            $table->foreignId('district_id')->constrained()->restrictOnDelete();
            $table->string('level', 50)->nullable()->comment('e.g. rendah, menengah');
            $table->string('type', 100)->nullable()->comment('e.g. SK, SMK, SJKC');
            $table->text('address')->nullable();
            $table->string('postcode', 10)->nullable();
            $table->string('city', 100)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('state_id');
            $table->index('district_id');
        });

        Schema::create('sports', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->nullable()->unique();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // PLD: a sport's training centre based at a school (~619).
        Schema::create('plds', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->nullable()->unique();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->foreignId('sport_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['school_id', 'sport_id']);
            $table->index('sport_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plds');
        Schema::dropIfExists('sports');
        Schema::dropIfExists('schools');
        Schema::dropIfExists('districts');
        Schema::dropIfExists('states');
    }
};
