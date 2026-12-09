<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classroom_active_learning_modules', function (Blueprint $table): void {
            $table->foreignId('classroom_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_module_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->primary(['classroom_id', 'learning_module_id']);
        });

        DB::table('classrooms')->orderBy('id')->chunkById(100, function ($classrooms): void {
            foreach ($classrooms as $classroom) {
                $modules = DB::table('learning_modules')
                    ->where('status', 'published')
                    ->where(fn ($query) => $query->whereNull('classroom_id')->orWhere('classroom_id', $classroom->id))
                    ->orderBy('topic')
                    ->pluck('id');

                foreach ($modules as $moduleId) {
                    DB::table('classroom_active_learning_modules')->insertOrIgnore([
                        'classroom_id' => $classroom->id,
                        'learning_module_id' => $moduleId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                if (! $classroom->active_lkpd_id && $modules->isNotEmpty()) {
                    DB::table('classrooms')->where('id', $classroom->id)->update(['active_lkpd_id' => $modules->first()]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classroom_active_learning_modules');
    }
};
