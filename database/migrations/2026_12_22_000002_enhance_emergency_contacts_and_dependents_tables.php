<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('emergency_contacts')) {
            Schema::table('emergency_contacts', function (Blueprint $table): void {
                if (! Schema::hasColumn('emergency_contacts', 'record_code')) {
                    $table->string('record_code', 60)->nullable()->unique()->after('id');
                }
                if (! Schema::hasColumn('emergency_contacts', 'identifier_type')) {
                    $table->string('identifier_type', 60)->nullable()->after('address');
                }
                if (! Schema::hasColumn('emergency_contacts', 'identifier_number')) {
                    $table->string('identifier_number', 120)->nullable()->after('identifier_type');
                }
                if (! Schema::hasColumn('emergency_contacts', 'photo_path')) {
                    $table->string('photo_path', 255)->nullable()->after('identifier_number');
                }
            });
        }

        if (Schema::hasTable('dependents')) {
            Schema::table('dependents', function (Blueprint $table): void {
                if (! Schema::hasColumn('dependents', 'record_code')) {
                    $table->string('record_code', 60)->nullable()->unique()->after('id');
                }
                if (! Schema::hasColumn('dependents', 'phone')) {
                    $table->string('phone', 50)->nullable()->after('gender_code');
                }
                if (! Schema::hasColumn('dependents', 'address')) {
                    $table->text('address')->nullable()->after('phone');
                }
                if (! Schema::hasColumn('dependents', 'identifier_type')) {
                    $table->string('identifier_type', 60)->nullable()->after('address');
                }
                if (! Schema::hasColumn('dependents', 'identifier_number')) {
                    $table->string('identifier_number', 120)->nullable()->after('identifier_type');
                }
                if (! Schema::hasColumn('dependents', 'photo_path')) {
                    $table->string('photo_path', 255)->nullable()->after('identifier_number');
                }
            });
        }

        $prefix = 'NSG';
        if (Schema::hasTable('system_settings')) {
            $rawPrefix = (string) (DB::table('system_settings')->where('key', 'org_prefix')->value('value') ?? 'NSG');
            $clean = preg_replace('/[^A-Z0-9]/', '', strtoupper(trim($rawPrefix)));
            if ($clean !== null && $clean !== '') {
                $prefix = $clean;
            }
        }

        if (Schema::hasTable('emergency_contacts') && Schema::hasColumn('emergency_contacts', 'record_code')) {
            $seq = 1;
            $rows = DB::table('emergency_contacts')->whereNull('record_code')->orderBy('id')->get(['id']);
            foreach ($rows as $row) {
                do {
                    $code = sprintf('%s-EC-%04d', $prefix, $seq++);
                } while (DB::table('emergency_contacts')->where('record_code', $code)->exists());

                DB::table('emergency_contacts')->where('id', $row->id)->update(['record_code' => $code]);
            }
        }

        if (Schema::hasTable('dependents') && Schema::hasColumn('dependents', 'record_code')) {
            $seq = 1;
            $rows = DB::table('dependents')->whereNull('record_code')->orderBy('id')->get(['id']);
            foreach ($rows as $row) {
                do {
                    $code = sprintf('%s-DEP-%04d', $prefix, $seq++);
                } while (DB::table('dependents')->where('record_code', $code)->exists());

                DB::table('dependents')->where('id', $row->id)->update(['record_code' => $code]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('emergency_contacts')) {
            Schema::table('emergency_contacts', function (Blueprint $table): void {
                foreach (['photo_path', 'identifier_number', 'identifier_type', 'record_code'] as $col) {
                    if (Schema::hasColumn('emergency_contacts', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('dependents')) {
            Schema::table('dependents', function (Blueprint $table): void {
                foreach (['photo_path', 'identifier_number', 'identifier_type', 'address', 'phone', 'record_code'] as $col) {
                    if (Schema::hasColumn('dependents', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
