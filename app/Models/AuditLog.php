<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** Journal des connexions et des actions sensibles. Conservé un an. */
class AuditLog extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'actor', 'action', 'details', 'ip'];

    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subYear());
    }
}
