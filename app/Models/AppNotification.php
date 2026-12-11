<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['user_id', 'title', 'message', 'is_read', 'reminder_key', 'target'])]
class AppNotification extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'notifications';

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
        ];
    }

    public function plannerData(): array
    {
        return [
            'id' => (string) $this->id, 'title' => $this->title, 'message' => $this->message,
            'is_read' => $this->is_read, 'target' => $this->target, 'createdAt' => $this->created_at->toIso8601String(),
            'readUrl' => route('notifications.read', $this), 'deleteUrl' => route('notifications.destroy', $this),
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->where('is_read', false);
    }
}
