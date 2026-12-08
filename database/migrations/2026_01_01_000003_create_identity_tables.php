<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('persons', function (Blueprint $table): void {
            $table->id();
            $table->char('uuid', 36)->unique();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('preferred_name', 100)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender_code', 30)->nullable();
            $table->string('marital_status', 30)->nullable();
            $table->foreignId('nationality_country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('blood_group', 10)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['last_name', 'first_name'], 'idx_persons_name');
        });

        Schema::create('identifier_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->string('code', 50)->unique(); // passport, nid_bd, ssn_us, tin, pan_in, aadhaar_in, dni_pe, cc_co
            $table->string('name', 150);
            $table->boolean('is_sensitive')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('person_identifiers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('persons')->cascadeOnDelete();
            $table->foreignId('identifier_type_id')->constrained('identifier_types')->restrictOnDelete();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->text('encrypted_value');
            $table->char('value_hash', 64); // HMAC-SHA256 blind index for duplicate detection
            $table->string('masked_value', 50)->nullable();
            $table->date('issue_date')->nullable();
            $table->date('expiry_date')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->timestamps();

            $table->unique(['identifier_type_id', 'value_hash'], 'uq_person_identifier_hash');
        });

        Schema::create('contact_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // personal_email, work_email, mobile, home_phone, whatsapp
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('person_contact_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('persons')->cascadeOnDelete();
            $table->foreignId('contact_type_id')->constrained('contact_types')->restrictOnDelete();
            $table->string('value', 255);
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_verified')->default(false);
            $table->timestamps();

            $table->index(['person_id', 'contact_type_id'], 'idx_person_contacts');
        });

        Schema::create('address_types', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // permanent, present, mailing, tax_residence
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('person_addresses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('persons')->cascadeOnDelete();
            $table->foreignId('address_type_id')->constrained('address_types')->restrictOnDelete();
            $table->foreignId('country_id')->constrained('countries')->restrictOnDelete();
            $table->foreignId('state_province_id')->nullable()->constrained('states_provinces')->nullOnDelete();
            $table->foreignId('city_id')->nullable()->constrained('cities')->nullOnDelete();
            $table->string('address_line_1', 255);
            $table->string('address_line_2', 255)->nullable();
            $table->string('postal_code', 30)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('relationships', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique(); // spouse, child, parent, sibling, guardian, other
            $table->string('name', 100);
            $table->timestamps();
        });

        Schema::create('emergency_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('persons')->cascadeOnDelete();
            $table->string('name', 150);
            $table->foreignId('relationship_id')->constrained('relationships')->restrictOnDelete();
            $table->string('phone', 50);
            $table->string('alternate_phone', 50)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('dependents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('persons')->cascadeOnDelete();
            $table->string('full_name', 150);
            $table->foreignId('relationship_id')->constrained('relationships')->restrictOnDelete();
            $table->date('date_of_birth')->nullable();
            $table->string('gender_code', 30)->nullable();
            $table->boolean('is_tax_dependent')->default(false);
            $table->boolean('is_insurance_beneficiary')->default(false);
            $table->timestamps();
        });

        Schema::create('person_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('person_id')->constrained('persons')->cascadeOnDelete();
            $table->string('disk', 50)->default('local');
            $table->string('storage_key', 500);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('file_size_bytes');
            $table->boolean('is_current')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('person_photos');
        Schema::dropIfExists('dependents');
        Schema::dropIfExists('emergency_contacts');
        Schema::dropIfExists('relationships');
        Schema::dropIfExists('person_addresses');
        Schema::dropIfExists('address_types');
        Schema::dropIfExists('person_contact_details');
        Schema::dropIfExists('contact_types');
        Schema::dropIfExists('person_identifiers');
        Schema::dropIfExists('identifier_types');
        Schema::dropIfExists('persons');
    }
};
