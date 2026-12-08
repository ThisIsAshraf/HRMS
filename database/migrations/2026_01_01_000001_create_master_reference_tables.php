<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table): void {
            $table->id();
            $table->char('code', 3)->unique(); // USD, BDT, PHP, INR, PEN, COP
            $table->string('name', 100);
            $table->string('symbol', 15);
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('time_zones', function (Blueprint $table): void {
            $table->id();
            $table->string('iana_name', 100)->unique(); // America/New_York, Asia/Dhaka
            $table->string('display_name', 150);
            $table->string('utc_offset', 10);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('countries', function (Blueprint $table): void {
            $table->id();
            $table->char('iso2', 2)->unique();
            $table->char('iso3', 3)->unique();
            $table->string('name', 150);
            $table->string('phone_code', 10)->nullable();
            $table->foreignId('default_currency_id')->nullable()->constrained('currencies')->nullOnDelete();
            $table->string('default_timezone', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('states_provinces', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->string('code', 30);
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['country_id', 'code'], 'uq_state_country_code');
        });

        Schema::create('cities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->foreignId('state_province_id')->nullable()->constrained('states_provinces')->nullOnDelete();
            $table->string('name', 150);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['country_id', 'name'], 'idx_cities_country_name');
        });

        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('from_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->foreignId('to_currency_id')->constrained('currencies')->restrictOnDelete();
            $table->decimal('rate', 19, 8);
            $table->date('effective_date');
            $table->string('source', 100)->nullable();
            $table->timestamps();

            $table->unique(['from_currency_id', 'to_currency_id', 'effective_date'], 'uq_exchange_rate_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('cities');
        Schema::dropIfExists('states_provinces');
        Schema::dropIfExists('countries');
        Schema::dropIfExists('time_zones');
        Schema::dropIfExists('currencies');
    }
};
