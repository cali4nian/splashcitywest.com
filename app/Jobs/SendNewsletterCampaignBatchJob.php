<?php

namespace App\Jobs;

use App\Models\NewsletterCampaignRun;
use App\Models\NewsletterContact;
use App\Support\NewsletterDailyQuota;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

class SendNewsletterCampaignBatchJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    /**
     * @param array<int> $recipientIds
     */
    public function __construct(
        public string $campaignRunId,
        public array $recipientIds,
        public bool $isFinalBatch = false
    ) {
    }

    public function handle(): void
    {
        $campaignRun = NewsletterCampaignRun::query()
            ->where('run_uuid', $this->campaignRunId)
            ->first();

        if (! $campaignRun instanceof NewsletterCampaignRun) {
            return;
        }

        try {
            if ($this->recipientIds === []) {
                return;
            }

            $this->markCampaignAsRunning($campaignRun);

            if ($this->isCampaignHalted()) {
                return;
            }

            $manifestPath = $this->campaignStoragePath() . '/manifest.json';

            if (! Storage::exists($manifestPath)) {
                $this->markCampaignAsHalted($campaignRun, 'Campaign payload is missing.');

                return;
            }

            $manifestJson = Storage::get($manifestPath);

            if (! is_string($manifestJson) || trim($manifestJson) === '') {
                $this->markCampaignAsHalted($campaignRun, 'Campaign payload is empty.');

                return;
            }

            $manifest = json_decode($manifestJson, true, 512, JSON_THROW_ON_ERROR);

            if (! is_array($manifest)) {
                $this->markCampaignAsHalted($campaignRun, 'Campaign payload could not be decoded.');

                return;
            }

            $template = (string) ($manifest['template'] ?? 'informational');

            if (! in_array($template, ['informational', 'fundraising'], true)) {
                $template = 'informational';
            }

            $title = (string) ($manifest['title'] ?? '');
            $body = (string) ($manifest['body'] ?? '');
            $attachments = $this->loadAttachments($manifest);
            $embeddedImage = $this->loadEmbeddedImage($manifest);
            $delayBetweenSendsMicroseconds = max(0, min(6_000_000, (int) config('mail.newsletter_send_delay_us', 750000)));
            $delayBetweenBatchesMicroseconds = max(0, min(10_000_000, (int) config('mail.newsletter_send_batch_delay_us', 2_000_000)));
            $recipients = NewsletterContact::query()
                ->whereIn('id', $this->recipientIds)
                ->orderBy('id')
                ->get(['id', 'name', 'email']);
            $recipientCount = $recipients->count();
            $missingRecipientCount = max(0, count($this->recipientIds) - $recipientCount);
            $successfulSends = 0;
            $successfulRecipientIds = [];
            $failedSends = $missingRecipientCount;
            $haltCampaign = false;
            $haltReason = null;

            foreach ($recipients->values() as $index => $recipient) {
                try {
                    Mail::send('emails.newsletter-campaign', [
                        'template' => $template,
                        'title' => $title,
                        'body' => $body,
                        'embeddedImage' => $embeddedImage,
                        'recipientName' => $recipient->name,
                    ], function ($message) use ($recipient, $title, $attachments): void {
                        $message->to($recipient->email, $recipient->name)
                            ->subject($title);

                        foreach ($attachments as $attachment) {
                            $message->attachData($attachment['data'], $attachment['name'], [
                                'mime' => $attachment['mime'],
                            ]);
                        }
                    });

                    $successfulSends++;
                    $successfulRecipientIds[] = (int) $recipient->id;
                } catch (Throwable $exception) {
                    report($exception);
                    $failedSends++;

                    $isSenderConfigurationFailure = $this->isMailSenderConfigurationFailure($exception);
                    $isMessageSizeFailure = $this->isMailMessageSizeFailure($exception);

                    if ($isSenderConfigurationFailure || $isMessageSizeFailure) {
                        $haltCampaign = true;
                        $haltReason = $isSenderConfigurationFailure
                            ? 'Sender/domain authorization failed while sending this campaign.'
                            : 'SMTP provider rejected this campaign due to message size.';
                        $this->markCampaignAsHalted($campaignRun, $haltReason);
                        break;
                    }
                }

                if ($index < $recipientCount - 1 && $delayBetweenSendsMicroseconds > 0) {
                    usleep($delayBetweenSendsMicroseconds);
                }
            }

            $attemptedRecipients = $successfulSends + $failedSends;

            if ($attemptedRecipients > 0) {
                $this->incrementCampaignProgress($campaignRun, $attemptedRecipients, $successfulSends, $failedSends);
            } else {
                $this->incrementProcessedBatchCount($campaignRun);
            }

            if ($successfulSends > 0) {
                NewsletterContact::query()
                    ->whereIn('id', $successfulRecipientIds)
                    ->increment('sent_emails_count');
                NewsletterDailyQuota::incrementSentToday(now()->toDateString(), $successfulSends);
            }

            if (! $this->isFinalBatch && ! $haltCampaign && $delayBetweenBatchesMicroseconds > 0) {
                usleep($delayBetweenBatchesMicroseconds);
            }
        } catch (Throwable $exception) {
            report($exception);
            $this->markCampaignAsHalted(
                $campaignRun,
                'Campaign batch failed: ' . substr(trim((string) $exception->getMessage()), 0, 180)
            );
        } finally {
            if ($this->isFinalBatch) {
                $this->finalizeCampaignRun($campaignRun);
                Storage::deleteDirectory($this->campaignStoragePath());
            }
        }
    }

    /**
     * @param array<string, mixed> $manifest
     * @return array<int, array{name:string,mime:string,data:string}>
     */
    private function loadAttachments(array $manifest): array
    {
        $rawAttachments = $manifest['attachments'] ?? [];

        if (! is_array($rawAttachments)) {
            return [];
        }

        $attachments = [];

        foreach ($rawAttachments as $attachment) {
            if (! is_array($attachment)) {
                continue;
            }

            $path = (string) ($attachment['path'] ?? '');

            if ($path === '' || ! Storage::exists($path)) {
                continue;
            }

            $data = Storage::get($path);

            if (! is_string($data) || $data === '') {
                continue;
            }

            $attachments[] = [
                'name' => (string) ($attachment['name'] ?? 'attachment'),
                'mime' => (string) ($attachment['mime'] ?? 'application/octet-stream'),
                'data' => $data,
            ];
        }

        return $attachments;
    }

    /**
     * @param array<string, mixed> $manifest
     * @return array{name:string,mime:string,data:string}|null
     */
    private function loadEmbeddedImage(array $manifest): ?array
    {
        $rawEmbeddedImage = $manifest['embedded_image'] ?? null;

        if (! is_array($rawEmbeddedImage)) {
            return null;
        }

        $path = (string) ($rawEmbeddedImage['path'] ?? '');

        if ($path === '' || ! Storage::exists($path)) {
            return null;
        }

        $data = Storage::get($path);

        if (! is_string($data) || $data === '') {
            return null;
        }

        return [
            'name' => (string) ($rawEmbeddedImage['name'] ?? 'newsletter-image'),
            'mime' => (string) ($rawEmbeddedImage['mime'] ?? 'application/octet-stream'),
            'data' => $data,
        ];
    }

    private function campaignStoragePath(): string
    {
        return 'newsletter-campaigns/' . $this->campaignRunId;
    }

    private function isCampaignHalted(): bool
    {
        return Storage::exists($this->campaignStoragePath() . '/halted.flag');
    }

    private function markCampaignAsHalted(NewsletterCampaignRun $campaignRun, string $reason): void
    {
        Storage::put($this->campaignStoragePath() . '/halted.flag', '1');

        $campaignRun->update([
            'status' => NewsletterCampaignRun::STATUS_HALTED,
            'halted_reason' => $reason,
            'completed_at' => now(),
        ]);
    }

    private function markCampaignAsRunning(NewsletterCampaignRun $campaignRun): void
    {
        if ($campaignRun->status === NewsletterCampaignRun::STATUS_QUEUED) {
            $campaignRun->update([
                'status' => NewsletterCampaignRun::STATUS_RUNNING,
                'started_at' => now(),
            ]);
        }
    }

    private function incrementCampaignProgress(
        NewsletterCampaignRun $campaignRun,
        int $processedRecipients,
        int $sentRecipients,
        int $failedRecipients
    ): void {
        NewsletterCampaignRun::query()
            ->whereKey($campaignRun->id)
            ->update([
                'processed_recipients' => DB::raw('processed_recipients + ' . $processedRecipients),
                'sent_recipients' => DB::raw('sent_recipients + ' . $sentRecipients),
                'failed_recipients' => DB::raw('failed_recipients + ' . $failedRecipients),
                'processed_batches' => DB::raw('processed_batches + 1'),
            ]);
    }

    private function incrementProcessedBatchCount(NewsletterCampaignRun $campaignRun): void
    {
        NewsletterCampaignRun::query()
            ->whereKey($campaignRun->id)
            ->update([
                'processed_batches' => DB::raw('processed_batches + 1'),
            ]);
    }

    private function finalizeCampaignRun(NewsletterCampaignRun $campaignRun): void
    {
        $campaignRun->refresh();

        $unusedQueuedQuota = max(0, $campaignRun->queued_recipients - $campaignRun->processed_recipients);

        if ($unusedQueuedQuota > 0) {
            NewsletterDailyQuota::releaseQueuedForToday((string) $campaignRun->reserved_date, $unusedQueuedQuota);
        }

        if ($campaignRun->status === NewsletterCampaignRun::STATUS_HALTED || $campaignRun->status === NewsletterCampaignRun::STATUS_FAILED) {
            if ($campaignRun->completed_at === null) {
                $campaignRun->update(['completed_at' => now()]);
            }

            return;
        }

        $finalStatus = $campaignRun->failed_recipients > 0
            ? NewsletterCampaignRun::STATUS_COMPLETED_WITH_FAILURES
            : NewsletterCampaignRun::STATUS_COMPLETED;

        $campaignRun->update([
            'status' => $finalStatus,
            'completed_at' => now(),
        ]);
    }

    private function isMailSenderConfigurationFailure(Throwable $exception): bool
    {
        $senderConfigKeywords = [
            'sending from domain',
            'sender address rejected',
            'mail from address rejected',
            'must be authenticated',
            'authentication required',
            'authentication failed',
            'invalid login',
            'relay access denied',
            'not allowed to send from',
            '5.7.1',
        ];

        $current = $exception;

        while ($current instanceof Throwable) {
            $message = strtolower($current->getMessage());

            foreach ($senderConfigKeywords as $keyword) {
                if (str_contains($message, $keyword)) {
                    return true;
                }
            }

            $current = $current->getPrevious();
        }

        return false;
    }

    private function isMailMessageSizeFailure(Throwable $exception): bool
    {
        $sizeFailureKeywords = [
            'message exceeded max message size',
            'message size exceeds fixed maximum message size',
            '552 5.7.0',
            '552 5.3.4',
            'maximum message size',
            'message too large',
        ];

        $current = $exception;

        while ($current instanceof Throwable) {
            $message = strtolower($current->getMessage());

            foreach ($sizeFailureKeywords as $keyword) {
                if (str_contains($message, $keyword)) {
                    return true;
                }
            }

            $current = $current->getPrevious();
        }

        return false;
    }
}
