<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    protected $fillable = ['code', 'name', 'description', 'manager_id'];

    protected $casts = [
        'is_active' => 'boolean',
        'deactivated_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (Department $department) {
            // Department code is strictly immutable after creation
            if ($department->isDirty('code')) {
                $department->code = (string) $department->getOriginal('code');
            }
        });
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public static function selectableFor(?int $currentDepartmentId = null)
    {
        return static::query()
            ->where(function (Builder $q) use ($currentDepartmentId) {
                $q->where('is_active', true);
                if ($currentDepartmentId !== null) {
                    $q->orWhere('id', $currentDepartmentId);
                }
            })
            ->orderBy('code')
            ->get();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'department_id');
    }

    public function qualityObjectives(): HasMany
    {
        return $this->hasMany(QualityObjective::class, 'department_id');
    }

    public function measurementAssets(): HasMany
    {
        return $this->hasMany(MeasurementAsset::class, 'department_id');
    }

    public function isReferenced(): bool
    {
        return $this->documents()->exists()
            || $this->users()->exists()
            || $this->qualityObjectives()->exists()
            || $this->measurementAssets()->exists();
    }

    /**
     * All documents belonging to this department.
     *
     * Phase D2B: Department → Document ownership relationship.
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * The manager (User) responsible for this department.
     */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }
}
