<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('gender_options')) {
            Schema::create('gender_options', static function (Blueprint $table): void {
                $table->id();
                $table->string('option_number', 40)->unique();
                $table->string('code', 30)->unique();
                $table->string('name', 100);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        $prefix = 'NSG';
        if (Schema::hasTable('system_settings')) {
            $configured = trim((string) (DB::table('system_settings')->where('key', 'org_prefix')->value('value') ?? ''));
            if ($configured !== '') {
                $prefix = strtoupper($configured);
            }
        }

        $year = now('UTC')->format('Y');
        $now = now('UTC');

        $defaults = [
            ['code' => 'male', 'name' => 'Male', 'sort_order' => 1],
            ['code' => 'female', 'name' => 'Female', 'sort_order' => 2],
            ['code' => 'non_binary', 'name' => 'Non-Binary', 'sort_order' => 3],
            ['code' => 'prefer_not_to_say', 'name' => 'Prefer Not to Say', 'sort_order' => 4],
        ];

        $seq = (int) DB::table('gender_options')->count();

        foreach ($defaults as $item) {
            if (! DB::table('gender_options')->where('code', $item['code'])->exists()) {
                $seq++;
                DB::table('gender_options')->insert([
                    'option_number' => sprintf('%s-GEN-%s-%04d', $prefix, $year, $seq),
                    'code' => $item['code'],
                    'name' => $item['name'],
                    'sort_order' => $item['sort_order'],
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Backfill any custom gender_code values already stored on persons
        if (Schema::hasTable('persons')) {
            $existingCodes = DB::table('persons')
                ->whereNotNull('gender_code')
                ->where('gender_code', '!=', '')
                ->distinct()
                ->pluck('gender_code');

            foreach ($existingCodes as $rawCode) {
                $code = substr(trim((string) $rawCode), 0, 30);
                if ($code === '' || DB::table('gender_options')->where('code', $code)->exists()) {
                    continue;
                }
                $seq++;
                DB::table('gender_options')->insert([
                    'option_number' => sprintf('%s-GEN-%s-%04d', $prefix, $year, $seq),
                    'code' => $code,
                    'name' => Str::headline(str_replace('_', ' ', $code)),
                    'sort_order' => $seq,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gender_options');
    }
};
