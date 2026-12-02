<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UpdaterRun extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'target_version',
        'installed_version',
        'channel',
        'status',
        'stage',
        'failed_stage',
        'progress',
        'completed_stages',
        'message',
        'error',
        'active_key',
        'worker_token',
        'worker_expires_at',
        'started_at',
        'finished_at',
    ];

    protected $casts = [
        'worker_expires_at' => 'datetime',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'completed_stages' => 'array',
    ];
}
