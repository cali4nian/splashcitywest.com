<?php

use App\Jobs\SendNewsletterCampaignBatchJob;
use App\Models\NewsletterCampaignRun;
use App\Models\NewsletterContact;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

test('newsletter campaign send is queued in batches', function () {
    Storage::fake('local');
    Bus::fake();
    $csrfToken = 'test-token';

    $user = User::factory()->create();

    NewsletterContact::query()->create([
        'name' => 'First Contact',
        'email' => 'first@example.com',
    ]);

    config()->set('mail.newsletter_send_batch_size', 10);
    config()->set('mail.newsletter_send_daily_limit', 4000);

    $response = $this->actingAs($user)
        ->withSession(['_token' => $csrfToken])
        ->post(route('admin.newsletters.send'), [
            '_token' => $csrfToken,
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

test('newsletter campaign can target a random number of contacts', function () {
    Storage::fake('local');
    Bus::fake();
    $csrfToken = 'test-token';

    $user = User::factory()->create();

    NewsletterContact::query()->create([
        'name' => 'First Contact',
        'email' => 'first-random@example.com',
    ]);

    NewsletterContact::query()->create([
        'name' => 'Second Contact',
        'email' => 'second-random@example.com',
    ]);

    NewsletterContact::query()->create([
        'name' => 'Third Contact',
        'email' => 'third-random@example.com',
    ]);

    config()->set('mail.newsletter_send_batch_size', 10);
    config()->set('mail.newsletter_send_daily_limit', 4000);

    $response = $this->actingAs($user)
        ->withSession(['_token' => $csrfToken])
        ->post(route('admin.newsletters.send'), [
            '_token' => $csrfToken,
            'campaign_template' => 'informational',
            'campaign_title' => 'Weekly Update',
            'campaign_body' => 'Hello team',
            'campaign_random_recipient_count' => 2,
        ]);

    $response
        ->assertRedirect(route('admin.newsletters', absolute: false))
        ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'Random recipient mode selected 2 contacts.'));

    $campaignRun = NewsletterCampaignRun::query()->first();

    expect($campaignRun)->not()->toBeNull();
    expect($campaignRun?->queued_recipients)->toBe(2);
    expect($campaignRun?->batch_count)->toBe(1);

    Bus::assertChained([
        SendNewsletterCampaignBatchJob::class,
    ]);
});

test('newsletter campaign can target contacts by sent-email threshold', function () {
    Storage::fake('local');
    Bus::fake();
    $csrfToken = 'test-token';

    $user = User::factory()->create();

    $neverSentContact = NewsletterContact::query()->create([
        'name' => 'Never Sent Contact',
        'email' => 'never-sent@example.com',
    ]);

    $singleSentContact = NewsletterContact::query()->create([
        'name' => 'Single Sent Contact',
        'email' => 'single-sent@example.com',
    ]);

    $frequentContact = NewsletterContact::query()->create([
        'name' => 'Frequent Contact',
        'email' => 'frequent@example.com',
    ]);

    NewsletterContact::query()->whereKey($singleSentContact->id)->update(['sent_emails_count' => 1]);
    NewsletterContact::query()->whereKey($frequentContact->id)->update(['sent_emails_count' => 3]);

    config()->set('mail.newsletter_send_batch_size', 10);
    config()->set('mail.newsletter_send_daily_limit', 4000);

    $response = $this->actingAs($user)
        ->withSession(['_token' => $csrfToken])
        ->post(route('admin.newsletters.send'), [
            '_token' => $csrfToken,
            'campaign_template' => 'informational',
            'campaign_title' => 'Threshold Update',
            'campaign_body' => 'Hello filtered contacts',
            'campaign_max_sent_emails_count' => 1,
        ]);

    $response
        ->assertRedirect(route('admin.newsletters', absolute: false))
        ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'Sent-email filter included contacts with 1 or fewer prior sends (2 eligible of 3 total).'));

    $campaignRun = NewsletterCampaignRun::query()->first();

    expect($campaignRun)->not()->toBeNull();
    expect($campaignRun?->queued_recipients)->toBe(2);
    expect($campaignRun?->batch_count)->toBe(1);
    expect((int) $neverSentContact->fresh()->sent_emails_count)->toBe(0);
    expect((int) $singleSentContact->fresh()->sent_emails_count)->toBe(1);
    expect((int) $frequentContact->fresh()->sent_emails_count)->toBe(3);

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

test('newsletter test email sends to manually entered email', function () {
    $user = User::factory()->create();
    $csrfToken = 'test-token';
    $capturedMessage = [
        'to_email' => null,
        'to_name' => null,
        'subject' => null,
    ];

    Bus::fake();

    Mail::shouldReceive('send')
        ->once()
        ->withArgs(function ($view, $data, $callback) use (&$capturedMessage): bool {
            if ($view !== 'emails.newsletter-campaign') {
                return false;
            }

            if (($data['recipientName'] ?? null) !== 'Test Recipient') {
                return false;
            }

            if (($data['title'] ?? null) !== 'Preview Subject') {
                return false;
            }

            $message = new class($capturedMessage)
            {
                private array $capturedMessage;

                public function __construct(array &$capturedMessage)
                {
                    $this->capturedMessage = &$capturedMessage;
                }

                public function to(string $email, ?string $name = null): self
                {
                    $this->capturedMessage['to_email'] = $email;
                    $this->capturedMessage['to_name'] = $name;

                    return $this;
                }

                public function subject(string $subject): self
                {
                    $this->capturedMessage['subject'] = $subject;

                    return $this;
                }

                public function attachData(string $data, string $name, array $options = []): self
                {
                    return $this;
                }
            };

            $callback($message);

            return $capturedMessage['to_email'] === 'preview@example.com'
                && $capturedMessage['to_name'] === 'Test Recipient'
                && $capturedMessage['subject'] === 'Preview Subject';
        });

    $response = $this->actingAs($user)
        ->withSession(['_token' => $csrfToken])
        ->post(route('admin.newsletters.send-test'), [
            '_token' => $csrfToken,
            'campaign_template' => 'informational',
            'campaign_title' => 'Preview Subject',
            'campaign_body' => 'Preview body',
            'test_email' => 'preview@example.com',
        ]);

    $response
        ->assertRedirect(route('admin.newsletters', absolute: false))
        ->assertSessionHas('status', 'Test email sent to preview@example.com.');

    expect(NewsletterCampaignRun::query()->count())->toBe(0);
    Bus::assertNothingDispatched();
});

test('newsletter campaign batch increments sent email count per recipient', function () {
    Storage::fake('local');
    Mail::fake();

    config()->set('mail.newsletter_send_delay_us', 0);
    config()->set('mail.newsletter_send_batch_delay_us', 0);

    $selectedRecipient = NewsletterContact::query()->create([
        'name' => 'Selected Contact',
        'email' => 'selected@example.com',
    ]);

    $otherRecipient = NewsletterContact::query()->create([
        'name' => 'Other Contact',
        'email' => 'other@example.com',
    ]);

    $campaignRun = NewsletterCampaignRun::query()->create([
        'run_uuid' => 'a4d95ae6-a552-4c95-84e4-f31b7b0558ea',
        'campaign_title' => 'Increment Count Campaign',
        'campaign_template' => 'informational',
        'status' => NewsletterCampaignRun::STATUS_QUEUED,
        'reserved_date' => now()->toDateString(),
        'queued_recipients' => 1,
        'processed_recipients' => 0,
        'sent_recipients' => 0,
        'failed_recipients' => 0,
        'batch_count' => 1,
        'processed_batches' => 0,
        'queued_at' => now(),
    ]);

    Storage::put('newsletter-campaigns/' . $campaignRun->run_uuid . '/manifest.json', json_encode([
        'template' => 'informational',
        'title' => 'Increment Count Campaign',
        'body' => 'Testing recipient counters.',
        'attachments' => [],
        'embedded_image' => null,
    ], JSON_THROW_ON_ERROR));

    $job = new SendNewsletterCampaignBatchJob(
        $campaignRun->run_uuid,
        [$selectedRecipient->id],
        true
    );

    $job->handle();

    expect((int) $selectedRecipient->fresh()->sent_emails_count)->toBe(1);
    expect((int) $otherRecipient->fresh()->sent_emails_count)->toBe(0);
});
