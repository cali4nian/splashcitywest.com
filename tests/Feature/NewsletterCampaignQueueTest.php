<?php

use App\Jobs\SendNewsletterCampaignBatchJob;
use App\Models\NewsletterCampaignRun;
use App\Models\NewsletterContact;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;

test('newsletter campaign send is queued in batches', function () {
    Storage::fake('local');
    Bus::fake();

    $user = User::factory()->create();

    NewsletterContact::query()->create([
        'name' => 'First Contact',
        'email' => 'first@example.com',
    ]);

    config()->set('mail.newsletter_send_batch_size', 10);
    config()->set('mail.newsletter_send_daily_limit', 4000);

    $response = $this->actingAs($user)->post(route('admin.newsletters.send'), [
        'campaign_template' => 'informational',
        'campaign_title' => 'Weekly Update',
        'campaign_body' => 'Hello team',
    ]);

    $response
        ->assertRedirect(route('admin.newsletters', absolute: false))
        ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'queued in the background'));

    $campaignRun = NewsletterCampaignRun::query()->first();

    expect($campaignRun)->not()->toBeNull();
    expect($campaignRun?->status)->toBe(NewsletterCampaignRun::STATUS_QUEUED);
    expect($campaignRun?->queued_recipients)->toBe(1);
    expect($campaignRun?->batch_count)->toBe(1);

    Bus::assertChained([
        SendNewsletterCampaignBatchJob::class,
    ]);
});

test('newsletter campaigns status panel shows recent run', function () {
    $user = User::factory()->create();

    NewsletterCampaignRun::query()->create([
        'run_uuid' => '4e6f4f4a-9a65-45ac-9d8b-1c8ccf8ea1b6',
        'campaign_title' => 'Fundraiser Push',
        'campaign_template' => 'fundraising',
        'status' => NewsletterCampaignRun::STATUS_COMPLETED_WITH_FAILURES,
        'reserved_date' => now()->toDateString(),
        'queued_recipients' => 100,
        'processed_recipients' => 100,
        'sent_recipients' => 96,
        'failed_recipients' => 4,
        'batch_count' => 10,
        'processed_batches' => 10,
        'queued_at' => now()->subMinutes(30),
        'completed_at' => now()->subMinutes(10),
    ]);

    $response = $this->actingAs($user)->get(route('admin.newsletters'));

    $response->assertOk();
    $response->assertSeeText('Campaign Queue Status');
    $response->assertSeeText('Fundraiser Push');
    $response->assertSeeText('completed with failures');
});
