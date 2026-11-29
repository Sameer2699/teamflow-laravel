<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Models\TaskActivity;
class Project extends Model
{
    //
     use HasFactory;
    protected $fillable = [
        'owner_id',
        'name',
        'slug',
        'description',
        'status',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('role', 'joined_at')
            ->withTimestamps();
    }
    public function tasks(): HasMany
{
    return $this->hasMany(Task::class);
}
public function activities(): HasMany
{
    return $this->hasMany(TaskActivity::class);
}
}
