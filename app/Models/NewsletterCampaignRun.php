<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NewsletterCampaignRun extends Model
{
    public const STATUS_QUEUED = 'queued';
    public const STATUS_RUNNING = 'running';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_COMPLETED_WITH_FAILURES = 'completed_with_failures';
    public const STATUS_HALTED = 'halted';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'run_uuid',
        'campaign_title',
        'campaign_template',
        'status',
        'reserved_date',
        'queued_recipients',
        'processed_recipients',
        'sent_recipients',
        'failed_recipients',
        'batch_count',
        'processed_batches',
        'halted_reason',
        'error_message',
        'queued_at',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'queued_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];
}
