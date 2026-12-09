<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Classroom extends Model
{
    use HasFactory;

    protected $fillable = ['school_id', 'name', 'academic_year', 'version', 'archived_at'];

    protected function casts(): array
    {
        return ['archived_at' => 'datetime', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (Classroom $classroom): void {
            $classroom->join_code ??= Str::upper(Str::random(12));
        });

        static::created(function (Classroom $classroom): void {
            $classroom->activatePublishedLearningModules();
        });
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->wherePivot('is_active', true)->withPivot('is_active')->withTimestamps();
    }

    public function activeLearningModules(): BelongsToMany
    {
        return $this->belongsToMany(LearningModule::class, 'classroom_active_learning_modules')->withTimestamps();
    }

    public function activatePublishedLearningModules(): void
    {
        $moduleIds = LearningModule::query()
            ->where('status', 'published')
            ->where(fn ($query) => $query->whereNull('classroom_id')->orWhere('classroom_id', $this->id))
            ->orderBy('topic')
            ->pluck('id');

        if ($moduleIds->isEmpty()) {
            return;
        }

        $this->activeLearningModules()->syncWithoutDetaching($moduleIds->all());

        if (! $this->active_lkpd_id) {
            $this->forceFill(['active_lkpd_id' => $moduleIds->first()])->saveQuietly();
        }
    }

    public function learningGroups(): HasMany
    {
        return $this->hasMany(LearningGroup::class);
    }
}
