<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('complaint_cities', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150)->unique();
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });

        $names = config('complaint_cities', []);
        foreach (['agent_city', 'destination'] as $field) {
            $names = array_merge($names, DB::table('complaints')->whereNotNull($field)->pluck($field)->all());
        }

        $uniqueNames = [];
        foreach ($names as $name) {
            $name = trim((string) $name);
            if ($name !== '') {
                $uniqueNames[mb_strtolower($name)] ??= $name;
            }
        }

        $now = now();
        DB::table('complaint_cities')->insert(array_map(
            static fn (string $name): array => ['name' => $name, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            array_values($uniqueNames),
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('complaint_cities');
    }
};
