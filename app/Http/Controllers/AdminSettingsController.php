<?php

namespace App\Http\Controllers;

use App\Jobs\SendNewsletterCampaignBatchJob;
use App\Models\DonationLink;
use App\Models\HighlightLink;
use App\Models\NewsletterCampaignRun;
use App\Models\NewsletterContact;
use App\Models\SiteSetting;
use App\Models\StaffMember;
use App\Models\SocialLink;
use App\Models\Update;
use App\Support\NewsletterDailyQuota;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Shuchkin\SimpleXLS;
use Shuchkin\SimpleXLSX;
use Symfony\Component\Process\Process;
use Throwable;

class AdminSettingsController extends Controller
{
    public function dashboard(): View
    {
        [
            'settings' => $settings,
            'updates' => $updates,
            'socialLinks' => $socialLinks,
            'donationLinks' => $donationLinks,
            'staffMembers' => $staffMembers,
        ] = $this->buildAdminData();

        return view('admin.dashboard', compact('settings', 'updates', 'socialLinks', 'donationLinks', 'staffMembers'));
    }

    public function settings(): View
    {
        [
            'settings' => $settings,
            'updates' => $updates,
            'highlightLinks' => $highlightLinks,
            'socialLinks' => $socialLinks,
            'donationLinks' => $donationLinks,
            'staffMembers' => $staffMembers,
        ] = $this->buildAdminData();

        return view('admin.settings', compact('settings', 'updates', 'highlightLinks', 'socialLinks', 'donationLinks', 'staffMembers'));
    }

    public function newsletters(Request $request): View
    {
        $search = trim((string) $request->query('search', ''));

        $newsletterContacts = Schema::hasTable('newsletter_contacts')
            ? NewsletterContact::query()
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($innerQuery) use ($search): void {
                        $innerQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
                })
                ->orderByDesc('created_at')
                ->paginate(100)
                ->withQueryString()
            : NewsletterContact::query()->whereRaw('1 = 0')->paginate(100);

        if (Schema::hasTable('newsletter_campaign_runs')) {
            $newsletterCampaignRuns = NewsletterCampaignRun::query()
                ->orderByDesc('id')
                ->limit(20)
                ->get();

            $newsletterCampaignStats = [
                'queued' => NewsletterCampaignRun::query()->where('status', NewsletterCampaignRun::STATUS_QUEUED)->count(),
                'running' => NewsletterCampaignRun::query()->where('status', NewsletterCampaignRun::STATUS_RUNNING)->count(),
                'completed' => NewsletterCampaignRun::query()
                    ->whereIn('status', [
                        NewsletterCampaignRun::STATUS_COMPLETED,
                        NewsletterCampaignRun::STATUS_COMPLETED_WITH_FAILURES,
                    ])
                    ->count(),
                'halted' => NewsletterCampaignRun::query()
                    ->whereIn('status', [
                        NewsletterCampaignRun::STATUS_HALTED,
                        NewsletterCampaignRun::STATUS_FAILED,
                    ])
                    ->count(),
            ];
        } else {
            $newsletterCampaignRuns = collect();
            $newsletterCampaignStats = [
                'queued' => 0,
                'running' => 0,
                'completed' => 0,
                'halted' => 0,
            ];
        }

        return view('admin.newsletters', compact('newsletterContacts', 'search', 'newsletterCampaignRuns', 'newsletterCampaignStats'));
    }

    private function buildAdminData(): array
    {
        $rawSettings = SiteSetting::values(
            ['contact_phone', 'contact_email', 'college_commitments', 'programs_represented'],
            [
                'contact_phone' => '323 383 3758',
                'contact_email' => 'charles.ross@fresnounified.org',
                'college_commitments' => 10,
                'programs_represented' => 2,
            ]
        );

        $settings = [
            'contact_phone' => $rawSettings['contact_phone'],
            'contact_email' => $rawSettings['contact_email'],
            'college_commitments' => (int) $rawSettings['college_commitments'],
            'programs_represented' => (int) $rawSettings['programs_represented'],
        ];

        $updates = Schema::hasTable('updates')
            ? Update::query()->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        if (Schema::hasTable('updates') && $updates->isEmpty()) {
            Update::query()->create([
                'category' => Update::CATEGORY_PROGRAM,
                'title' => 'Splash City West',
                'subtitle' => 'AAU team',
                'description' => 'A dedicated home for the AAU program. Share tryouts, tournament schedules, training priorities, and the values that guide the team.',
                'sort_order' => 0,
            ]);

            Update::query()->create([
                'category' => Update::CATEGORY_PROGRAM,
                'title' => 'Roosevelt High School',
                'subtitle' => 'High school program',
                'description' => 'A high-level Division II program built on high standards, accountability, and preparation for success in the classroom and in life.',
                'sort_order' => 1,
            ]);

            Update::query()->create([
                'category' => Update::CATEGORY_EVENT,
                'title' => 'Splash City West Open Gym',
                'subtitle' => 'Jul 18, 2026',
                'description' => 'Roosevelt Main Gym, 6:00 PM to 8:00 PM',
                'sort_order' => 2,
            ]);

            Update::query()->create([
                'category' => Update::CATEGORY_EVENT,
                'title' => 'Parent and Player Meeting',
                'subtitle' => 'Jul 25, 2026',
                'description' => 'Team expectations, travel plans, and fundraiser goals at 5:30 PM',
                'sort_order' => 3,
            ]);

            Update::query()->create([
                'category' => Update::CATEGORY_SUCCESS_STORY,
                'title' => 'Earned a college roster spot',
                'subtitle' => 'Jalen M.',
                'description' => 'Improved GPA and consistency through daily accountability and skill sessions.',
                'sort_order' => 4,
            ]);

            $updates = Update::query()->orderBy('sort_order')->orderBy('id')->get();
        }

        $socialLinks = Schema::hasTable('social_links')
            ? SocialLink::query()->orderBy('id')->get()
            : collect();

        $highlightLinks = Schema::hasTable('highlight_links')
            ? HighlightLink::query()->orderBy('id')->get()
            : collect();

        if (Schema::hasTable('social_links') && $socialLinks->isEmpty()) {
            SocialLink::query()->create([
                'platform' => 'Instagram',
                'handle' => '@splash_city_west',
                'url' => 'https://www.instagram.com/splash_city_west/',
            ]);

            SocialLink::query()->create([
                'platform' => 'Instagram',
                'handle' => '@charles559209f',
                'url' => 'https://www.instagram.com/charles559209f/',
            ]);

            $socialLinks = SocialLink::query()->orderBy('id')->get();
        }

        $donationLinks = Schema::hasTable('donation_links')
            ? DonationLink::query()->orderBy('id')->get()
            : collect();

        if (Schema::hasTable('donation_links') && $donationLinks->isEmpty()) {
            DonationLink::query()->create([
                'name' => 'PayPal',
                'label' => 'Fast, familiar support',
                'url' => null,
            ]);

            DonationLink::query()->create([
                'name' => 'Cash App',
                'label' => 'Simple cash donations',
                'url' => null,
            ]);

            DonationLink::query()->create([
                'name' => 'Stripe',
                'label' => 'Credit card checkout',
                'url' => null,
            ]);

            $donationLinks = DonationLink::query()->orderBy('id')->get();
        }

        $staffMembers = Schema::hasTable('staff_members')
            ? StaffMember::query()->orderBy('id')->get()
            : collect();

        if (Schema::hasTable('staff_members') && $staffMembers->isEmpty()) {
            StaffMember::query()->create([
                'name' => 'Charles Ross',
                'position' => 'Head Coach',
                'email' => 'charles.ross@fresnounified.org',
            ]);

            $staffMembers = StaffMember::query()->orderBy('id')->get();
        }

        $newsletterContacts = Schema::hasTable('newsletter_contacts')
            ? NewsletterContact::query()->orderByDesc('created_at')->get()
            : collect();

        return compact('settings', 'updates', 'highlightLinks', 'socialLinks', 'donationLinks', 'staffMembers', 'newsletterContacts');
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'contact_phone' => ['required', 'string', 'max:50'],
            'contact_email' => ['required', 'email', 'max:255'],
            'college_commitments' => ['required', 'integer', 'min:0'],
            'programs_represented' => ['required', 'integer', 'min:0'],
        ]);

        foreach ($validated as $key => $value) {
            SiteSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => (string) $value],
            );
        }

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Admin settings updated successfully.');
    }

    public function storeUpdate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', Rule::in(array_keys(Update::categoryOptions()))],
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('updates', 'public');
        }

        $validated['sort_order'] = (int) (Update::query()->max('sort_order') ?? -1) + 1;

        Update::query()->create($validated);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Update created successfully.');
    }

    public function updateUpdate(Request $request, Update $update): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', Rule::in(array_keys(Update::categoryOptions()))],
            'title' => ['required', 'string', 'max:255'],
            'subtitle' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:1000'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('image')) {
            if ($update->image_path && Storage::disk('public')->exists($update->image_path)) {
                Storage::disk('public')->delete($update->image_path);
            }

            $validated['image_path'] = $request->file('image')->store('updates', 'public');
        }

        $update->update($validated);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Update updated successfully.');
    }

    public function destroyUpdate(Update $update): RedirectResponse
    {
        if ($update->image_path && Storage::disk('public')->exists($update->image_path)) {
            Storage::disk('public')->delete($update->image_path);
        }

        $update->delete();

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Update deleted successfully.');
    }

    public function storeSocialLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'platform' => ['required', 'string', 'max:100'],
            'handle' => ['nullable', 'string', 'max:100'],
            'url' => ['required', 'url', 'max:2048'],
        ]);

        SocialLink::query()->create($validated);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Social link created successfully.');
    }

    public function updateSocialLink(Request $request, SocialLink $socialLink): RedirectResponse
    {
        $validated = $request->validate([
            'platform' => ['required', 'string', 'max:100'],
            'handle' => ['nullable', 'string', 'max:100'],
            'url' => ['required', 'url', 'max:2048'],
        ]);

        $socialLink->update($validated);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Social link updated successfully.');
    }

    public function destroySocialLink(SocialLink $socialLink): RedirectResponse
    {
        $socialLink->delete();

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Social link deleted successfully.');
    }

    public function storeHighlightLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'url' => ['required', 'url', 'max:2048'],
        ]);

        HighlightLink::query()->create($validated);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Highlight link created successfully.');
    }

    public function updateHighlightLink(Request $request, HighlightLink $highlightLink): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'url' => ['required', 'url', 'max:2048'],
        ]);

        $highlightLink->update($validated);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Highlight link updated successfully.');
    }

    public function destroyHighlightLink(HighlightLink $highlightLink): RedirectResponse
    {
        $highlightLink->delete();

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Highlight link deleted successfully.');
    }

    public function storeDonationLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'label' => ['required', 'string', 'max:255'],
            'url' => ['nullable', 'url', 'max:2048'],
            'qr_code_image' => ['nullable', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('qr_code_image')) {
            $validated['qr_code_image_path'] = $request->file('qr_code_image')->store('donation-qr-codes', 'public');
        }

        DonationLink::query()->create($validated);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Donation link created successfully.');
    }

    public function updateDonationLink(Request $request, DonationLink $donationLink): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'label' => ['required', 'string', 'max:255'],
            'url' => ['nullable', 'url', 'max:2048'],
            'qr_code_image' => ['nullable', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('qr_code_image')) {
            if ($donationLink->qr_code_image_path && Storage::disk('public')->exists($donationLink->qr_code_image_path)) {
                Storage::disk('public')->delete($donationLink->qr_code_image_path);
            }

            $validated['qr_code_image_path'] = $request->file('qr_code_image')->store('donation-qr-codes', 'public');
        }

        $donationLink->update($validated);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Donation link updated successfully.');
    }

    public function destroyDonationLink(DonationLink $donationLink): RedirectResponse
    {
        if ($donationLink->qr_code_image_path && Storage::disk('public')->exists($donationLink->qr_code_image_path)) {
            Storage::disk('public')->delete($donationLink->qr_code_image_path);
        }

        $donationLink->delete();

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Donation link deleted successfully.');
    }

    public function storeStaffMember(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('image')) {
            $validated['image_path'] = $request->file('image')->store('staff', 'public');
        }

        StaffMember::query()->create($validated);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Staff member created successfully.');
    }

    public function updateStaffMember(Request $request, StaffMember $staffMember): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'position' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        if ($request->hasFile('image')) {
            if ($staffMember->image_path && Storage::disk('public')->exists($staffMember->image_path)) {
                Storage::disk('public')->delete($staffMember->image_path);
            }

            $validated['image_path'] = $request->file('image')->store('staff', 'public');
        }

        $staffMember->update($validated);

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Staff member updated successfully.');
    }

    public function destroyStaffMember(StaffMember $staffMember): RedirectResponse
    {
        if ($staffMember->image_path && Storage::disk('public')->exists($staffMember->image_path)) {
            Storage::disk('public')->delete($staffMember->image_path);
        }

        $staffMember->delete();

        return redirect()
            ->route('admin.settings')
            ->with('status', 'Staff member deleted successfully.');
    }

    public function storeNewsletterContact(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'newsletter_name' => ['required', 'string', 'max:150'],
            'newsletter_email' => ['required', 'email', 'max:255', 'unique:newsletter_contacts,email'],
        ]);

        NewsletterContact::query()->create([
            'name' => $validated['newsletter_name'],
            'email' => strtolower($validated['newsletter_email']),
        ]);

        return redirect()
            ->route('admin.newsletters')
            ->with('status', 'Newsletter contact created successfully.');
    }

    public function sendNewsletterCampaign(Request $request): RedirectResponse
    {
        $today = now()->toDateString();
        $reservedDailyQuota = 0;
        $campaignStoragePath = null;
        $campaignRun = null;

        try {
            $validated = $request->validate($this->newsletterCampaignValidationRules());

            $totalContacts = NewsletterContact::query()->count();

            if ($totalContacts === 0) {
                return redirect()
                    ->route('admin.newsletters')
                    ->with('status', 'No newsletter contacts found. Add contacts before sending an email.');
            }

            $batchSize = max(1, min(100, (int) config('mail.newsletter_send_batch_size', 10)));
            $dailyLimit = max(1, min(100_000, (int) config('mail.newsletter_send_daily_limit', 4000)));
            $randomRecipientTarget = isset($validated['campaign_random_recipient_count'])
                ? (int) $validated['campaign_random_recipient_count']
                : null;
            $maxSentEmailsCount = isset($validated['campaign_max_sent_emails_count'])
                ? (int) $validated['campaign_max_sent_emails_count']
                : null;
            $isSentCountFilterApplied = $maxSentEmailsCount !== null;
            $isRandomRecipientSelection = $randomRecipientTarget !== null;

            $recipientPoolQuery = NewsletterContact::query();

            if ($isSentCountFilterApplied) {
                $recipientPoolQuery->where('sent_emails_count', '<=', $maxSentEmailsCount);
            }

            $recipientPoolCount = (clone $recipientPoolQuery)->count();

            if ($recipientPoolCount === 0) {
                $statusMessage = $isSentCountFilterApplied
                    ? 'No newsletter contacts matched the sent-email filter. Increase the max sent-emails value or clear the filter.'
                    : 'No newsletter contacts found. Add contacts before sending an email.';

                return redirect()
                    ->route('admin.newsletters')
                    ->with('status', $statusMessage);
            }

            $requestedRecipients = $isRandomRecipientSelection
                ? min($recipientPoolCount, max(1, $randomRecipientTarget))
                : $recipientPoolCount;
            $quotaReservation = NewsletterDailyQuota::reserveQueuedForToday($today, $dailyLimit, $requestedRecipients);
            $reservedDailyQuota = $quotaReservation['reserved'];

            if ($reservedDailyQuota === 0) {
                return redirect()
                    ->route('admin.newsletters')
                    ->with('status', "Daily send limit reached ({$dailyLimit}/{$dailyLimit}). Try again tomorrow.");
            }

            $recipientIdsQuery = clone $recipientPoolQuery;

            if ($isRandomRecipientSelection) {
                $recipientIdsQuery->inRandomOrder();
            } else {
                $recipientIdsQuery->orderBy('id');
            }

            $recipientIds = $recipientIdsQuery
                ->limit($reservedDailyQuota)
                ->pluck('id')
                ->map(static fn (int|string $id): int => (int) $id)
                ->values();

            $recipientsToAttempt = $recipientIds->count();

            if ($recipientsToAttempt < $reservedDailyQuota) {
                $releasedQuota = $reservedDailyQuota - $recipientsToAttempt;
                NewsletterDailyQuota::releaseQueuedForToday($today, $releasedQuota);
                $reservedDailyQuota = $recipientsToAttempt;
                $quotaReservation['queued_after'] = max(0, $quotaReservation['queued_after'] - $releasedQuota);
            }

            if ($recipientsToAttempt === 0) {
                $statusMessage = $isSentCountFilterApplied
                    ? 'No newsletter contacts matched the sent-email filter. Increase the max sent-emails value or clear the filter.'
                    : 'No newsletter contacts found. Add contacts before sending an email.';

                return redirect()
                    ->route('admin.newsletters')
                    ->with('status', $statusMessage);
            }

            $attachments = $this->extractNewsletterAttachments($request);
            $embeddedImage = $this->extractNewsletterEmbeddedImage($request->file('campaign_embedded_image'));

            $maxMessageBytes = max(1_000_000, (int) config('mail.newsletter_max_message_bytes', 4_800_000));
            $estimatedPayloadBytes = $this->estimateNewsletterPayloadBytes(
                (string) $validated['campaign_title'],
                (string) $validated['campaign_body'],
                $attachments,
                $embeddedImage
            );

            if ($estimatedPayloadBytes > $maxMessageBytes) {
                $maxMessageMb = round($maxMessageBytes / 1024 / 1024, 2);
                $payloadMb = round($estimatedPayloadBytes / 1024 / 1024, 2);
                NewsletterDailyQuota::releaseQueuedForToday($today, $reservedDailyQuota);
                $reservedDailyQuota = 0;

                return redirect()
                    ->route('admin.newsletters')
                    ->with('status', "Email campaign not sent. Estimated payload size {$payloadMb} MB exceeds SMTP/provider limit of {$maxMessageMb} MB. Reduce embedded image or attachments and try again.");
            }

            $campaignRunId = (string) Str::uuid();
            $campaignStoragePath = 'newsletter-campaigns/' . $campaignRunId;

            $storedAttachments = [];

            foreach ($attachments as $attachment) {
                $storedAttachmentPath = $campaignStoragePath . '/attachments/' . Str::uuid()->toString();

                if (! Storage::put($storedAttachmentPath, (string) $attachment['data'])) {
                    throw new \RuntimeException('Unable to stage campaign attachment for queued delivery.');
                }

                $storedAttachments[] = [
                    'name' => (string) $attachment['name'],
                    'mime' => (string) $attachment['mime'],
                    'path' => $storedAttachmentPath,
                ];
            }

            $storedEmbeddedImage = null;

            if (is_array($embeddedImage)) {
                $storedEmbeddedImagePath = $campaignStoragePath . '/embedded/' . Str::uuid()->toString();

                if (! Storage::put($storedEmbeddedImagePath, (string) $embeddedImage['data'])) {
                    throw new \RuntimeException('Unable to stage campaign embedded image for queued delivery.');
                }

                $storedEmbeddedImage = [
                    'name' => (string) $embeddedImage['name'],
                    'mime' => (string) $embeddedImage['mime'],
                    'path' => $storedEmbeddedImagePath,
                ];
            }

            $campaignManifest = [
                'template' => (string) $validated['campaign_template'],
                'title' => (string) $validated['campaign_title'],
                'body' => (string) $validated['campaign_body'],
                'attachments' => $storedAttachments,
                'embedded_image' => $storedEmbeddedImage,
            ];

            if (! Storage::put(
                $campaignStoragePath . '/manifest.json',
                json_encode($campaignManifest, JSON_THROW_ON_ERROR)
            )) {
                throw new \RuntimeException('Unable to stage campaign manifest for queued delivery.');
            }

            $recipientIdBatches = $recipientIds->chunk($batchSize)->values();
            $batchCount = $recipientIdBatches->count();
            $jobs = [];

            $campaignRun = NewsletterCampaignRun::query()->create([
                'run_uuid' => $campaignRunId,
                'campaign_title' => (string) $validated['campaign_title'],
                'campaign_template' => (string) $validated['campaign_template'],
                'status' => NewsletterCampaignRun::STATUS_QUEUED,
                'reserved_date' => $today,
                'queued_recipients' => $recipientsToAttempt,
                'processed_recipients' => 0,
                'sent_recipients' => 0,
                'failed_recipients' => 0,
                'batch_count' => $batchCount,
                'processed_batches' => 0,
                'queued_at' => now(),
            ]);

            foreach ($recipientIdBatches as $batchIndex => $recipientIdBatch) {
                $jobs[] = new SendNewsletterCampaignBatchJob(
                    $campaignRunId,
                    $recipientIdBatch->all(),
                    $batchIndex === ($batchCount - 1)
                );
            }

            Bus::chain($jobs)->dispatch();
            $queueWorkerAutoStarted = $this->startNewsletterQueueWorker();

            $statusMessage = "Mass email campaign queued in the background for {$recipientsToAttempt} contacts across {$batchCount} batches.";

            if ($isRandomRecipientSelection) {
                if ($recipientsToAttempt < $requestedRecipients) {
                    $deferredCount = $requestedRecipients - $recipientsToAttempt;
                    $statusMessage .= " Random recipient mode requested {$requestedRecipients} contacts, but daily limit capped this run at {$recipientsToAttempt}. {$deferredCount} requested contacts were not queued.";
                } else {
                    $statusMessage .= " Random recipient mode selected {$recipientsToAttempt} contacts.";
                }
            } elseif ($recipientsToAttempt < $recipientPoolCount) {
                $deferredCount = $recipientPoolCount - $recipientsToAttempt;
                $statusMessage .= " Daily limit capped this run at {$recipientsToAttempt} contacts. {$deferredCount} contacts were not queued.";
            }

            if ($isSentCountFilterApplied) {
                $statusMessage .= " Sent-email filter included contacts with {$maxSentEmailsCount} or fewer prior sends ({$recipientPoolCount} eligible of {$totalContacts} total).";
            }

            $statusMessage .= " Daily limit reservation: {$quotaReservation['queued_after']}/{$dailyLimit}.";
            $statusMessage .= $queueWorkerAutoStarted
                ? ' A queue worker was auto-started for this campaign.'
                : ' Keep a queue worker running to process sends (php artisan queue:work).';

            return redirect()
                ->route('admin.newsletters')
                ->with('status', $statusMessage);
        } catch (Throwable $exception) {
            report($exception);

            if ($reservedDailyQuota > 0) {
                NewsletterDailyQuota::releaseQueuedForToday($today, $reservedDailyQuota);
            }

            if (is_string($campaignStoragePath) && $campaignStoragePath !== '') {
                Storage::deleteDirectory($campaignStoragePath);
            }

            if ($campaignRun instanceof NewsletterCampaignRun) {
                $campaignRun->update([
                    'status' => NewsletterCampaignRun::STATUS_FAILED,
                    'error_message' => substr(trim((string) $exception->getMessage()), 0, 1000),
                    'completed_at' => now(),
                ]);
            }

            $statusMessage = 'Email campaign could not be sent due to a server issue.';

            if ($this->isMailSenderConfigurationFailure($exception)) {
                $statusMessage = 'Email campaign could not be sent because SMTP sender authentication failed. Verify MAIL_USERNAME, MAIL_PASSWORD, and MAIL_FROM_ADDRESS.';
            } elseif ($this->isMailMessageSizeFailure($exception)) {
                $statusMessage = 'Email campaign could not be sent because the SMTP provider rejected the message size. Reduce embedded image or attachments and try again.';
            } elseif ($this->isNetworkConnectivityFailure($exception)) {
                $statusMessage = 'Email campaign could not be sent due to SMTP/network connectivity issues. Check MAIL_HOST, MAIL_PORT, firewall, and internet access.';
            } else {
                $exceptionMessage = trim((string) $exception->getMessage());

                if ($exceptionMessage !== '') {
                    $statusMessage .= ' Error: ' . $exceptionMessage;
                }
            }

            return redirect()
                ->route('admin.newsletters')
                ->with('status', $statusMessage);
        }
    }

    public function sendNewsletterTestEmail(Request $request): RedirectResponse
    {
        try {
            $validated = $request->validate(array_merge(
                $this->newsletterCampaignValidationRules(),
                [
                    'test_email' => ['required', 'email', 'max:255'],
                ]
            ));

            $testEmail = strtolower((string) $validated['test_email']);
            $attachments = $this->extractNewsletterAttachments($request);
            $embeddedImage = $this->extractNewsletterEmbeddedImage($request->file('campaign_embedded_image'));
            $maxMessageBytes = max(1_000_000, (int) config('mail.newsletter_max_message_bytes', 4_800_000));
            $estimatedPayloadBytes = $this->estimateNewsletterPayloadBytes(
                (string) $validated['campaign_title'],
                (string) $validated['campaign_body'],
                $attachments,
                $embeddedImage
            );

            if ($estimatedPayloadBytes > $maxMessageBytes) {
                $maxMessageMb = round($maxMessageBytes / 1024 / 1024, 2);
                $payloadMb = round($estimatedPayloadBytes / 1024 / 1024, 2);

                return redirect()
                    ->route('admin.newsletters')
                    ->with('status', "Test email not sent. Estimated payload size {$payloadMb} MB exceeds SMTP/provider limit of {$maxMessageMb} MB. Reduce embedded image or attachments and try again.");
            }

            $this->sendNewsletterEmail(
                (string) $validated['campaign_template'],
                (string) $validated['campaign_title'],
                (string) $validated['campaign_body'],
                $testEmail,
                'Test Recipient',
                $attachments,
                $embeddedImage
            );

            return redirect()
                ->route('admin.newsletters')
                ->with('status', "Test email sent to {$testEmail}.");
        } catch (Throwable $exception) {
            report($exception);

            $statusMessage = 'Test email could not be sent due to a server issue.';

            if ($this->isMailSenderConfigurationFailure($exception)) {
                $statusMessage = 'Test email could not be sent because SMTP sender authentication failed. Verify MAIL_USERNAME, MAIL_PASSWORD, and MAIL_FROM_ADDRESS.';
            } elseif ($this->isMailMessageSizeFailure($exception)) {
                $statusMessage = 'Test email could not be sent because the SMTP provider rejected the message size. Reduce embedded image or attachments and try again.';
            } elseif ($this->isNetworkConnectivityFailure($exception)) {
                $statusMessage = 'Test email could not be sent due to SMTP/network connectivity issues. Check MAIL_HOST, MAIL_PORT, firewall, and internet access.';
            } else {
                $exceptionMessage = trim((string) $exception->getMessage());

                if ($exceptionMessage !== '') {
                    $statusMessage .= ' Error: ' . $exceptionMessage;
                }
            }

            return redirect()
                ->route('admin.newsletters')
                ->with('status', $statusMessage);
        }
    }

    public function updateNewsletterContact(Request $request, NewsletterContact $newsletterContact): RedirectResponse
    {
        $validated = $request->validate([
            'newsletter_name' => ['required', 'string', 'max:150'],
            'newsletter_email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('newsletter_contacts', 'email')->ignore($newsletterContact->id),
            ],
        ]);

        $newsletterContact->update([
            'name' => $validated['newsletter_name'],
            'email' => strtolower($validated['newsletter_email']),
        ]);

        return redirect()
            ->route('admin.newsletters')
            ->with('status', 'Newsletter contact updated successfully.');
    }

    public function destroyNewsletterContact(NewsletterContact $newsletterContact): RedirectResponse
    {
        $newsletterContact->delete();

        return redirect()
            ->route('admin.newsletters')
            ->with('status', 'Newsletter contact deleted successfully.');
    }

    public function destroyAllNewsletterContacts(Request $request): RedirectResponse
    {
        $request->validate([
            'admin_password' => ['required', 'string', 'current_password'],
        ]);

        $deletedCount = NewsletterContact::query()->delete();

        return redirect()
            ->route('admin.newsletters')
            ->with('status', "Deleted {$deletedCount} newsletter contacts.");
    }

    public function testNewsletterContactDeliverability(Request $request): RedirectResponse
    {
        $batchSize = max(25, min(1000, (int) config('mail.newsletter_deliverability_batch_size', 300)));
        $maxRuntimeSeconds = max(5, min(120, (int) config('mail.newsletter_deliverability_max_runtime_seconds', 20)));
        $runTtlMinutes = max(10, min(1440, (int) config('mail.newsletter_deliverability_run_ttl_minutes', 180)));
        $startTime = microtime(true);

        $continueRun = $request->boolean('continue_run');
        $runToken = trim((string) $request->input('run_token', ''));

        if ($continueRun && $runToken === '') {
            return redirect()
                ->route('admin.newsletters')
                ->with('status', 'Deliverability run token is missing. Start a new Email Test run.');
        }

        if (! $continueRun) {
            $totalContacts = NewsletterContact::query()->count();

            if ($totalContacts === 0) {
                return redirect()
                    ->route('admin.newsletters')
                    ->with('status', 'No newsletter contacts found to test.');
            }

            $runToken = bin2hex(random_bytes(16));

            $state = [
                'total' => $totalContacts,
                'checked' => 0,
                'removed' => 0,
                'inconclusive' => 0,
                'removed_samples' => [],
                'last_id' => 0,
            ];
        } else {
            $state = Cache::get($this->newsletterDeliverabilityRunCacheKey($runToken));

            if (! is_array($state)) {
                return redirect()
                    ->route('admin.newsletters')
                    ->with('status', 'Previous deliverability run expired. Start Email Test again.');
            }
        }

        $contacts = NewsletterContact::query()
            ->where('id', '>', (int) $state['last_id'])
            ->orderBy('id')
            ->limit($batchSize)
            ->get(['id', 'email']);

        if ($contacts->isEmpty()) {
            Cache::forget($this->newsletterDeliverabilityRunCacheKey($runToken));

            $statusMessage = "Deliverability test completed. Checked {$state['checked']} contacts.";

            if ((int) $state['removed'] === 0) {
                $statusMessage .= ' No contacts were removed.';
            } else {
                $statusMessage .= " Removed {$state['removed']} contacts that failed validation checks.";

                if (count($state['removed_samples']) > 0) {
                    $statusMessage .= ' Sample removals: ' . implode('; ', $state['removed_samples']) . '.';
                }
            }

            if ((int) $state['inconclusive'] > 0) {
                $statusMessage .= " {$state['inconclusive']} contacts returned inconclusive SMTP checks and were kept.";
            }

            return redirect()
                ->route('admin.newsletters')
                ->with('status', $statusMessage);
        }

        $stoppedEarly = false;

        foreach ($contacts as $contact) {
            if ((microtime(true) - $startTime) >= $maxRuntimeSeconds) {
                $stoppedEarly = true;
                break;
            }

            $state['checked']++;
            $state['last_id'] = (int) $contact->id;
            $inconclusive = false;
            $failureReason = $this->getNewsletterDeliverabilityFailureReason((string) $contact->email, $inconclusive);

            if ($inconclusive) {
                $state['inconclusive']++;
            }

            if ($failureReason === null) {
                continue;
            }

            $contact->delete();
            $state['removed']++;

            if (count($state['removed_samples']) < 5) {
                $state['removed_samples'][] = $contact->email . ' (' . $failureReason . ')';
            }
        }

        $remainingExists = NewsletterContact::query()->where('id', '>', (int) $state['last_id'])->exists();

        if ($remainingExists) {
            Cache::put($this->newsletterDeliverabilityRunCacheKey($runToken), $state, now()->addMinutes($runTtlMinutes));

            $remainingCount = max(0, (int) $state['total'] - (int) $state['checked']);
            $statusMessage = "Deliverability batch running. Checked {$state['checked']} of {$state['total']} contacts.";
            $statusMessage .= " Removed {$state['removed']}.";

            if ((int) $state['inconclusive'] > 0) {
                $statusMessage .= " Inconclusive kept: {$state['inconclusive']}.";
            }

            if ($stoppedEarly) {
                $statusMessage .= ' Paused by runtime guard to avoid gateway timeout.';
            }

            $statusMessage .= " {$remainingCount} contacts remaining. Continuing automatically...";

            return redirect()
                ->route('admin.newsletters')
                ->with('status', $statusMessage)
                ->with('deliverability_auto_continue', true)
                ->with('deliverability_run_token', $runToken);
        }

        Cache::forget($this->newsletterDeliverabilityRunCacheKey($runToken));

        $statusMessage = "Deliverability test completed. Checked {$state['checked']} contacts.";

        if ((int) $state['removed'] === 0) {
            $statusMessage .= ' No contacts were removed.';
        } else {
            $statusMessage .= " Removed {$state['removed']} contacts that failed validation checks.";

            if (count($state['removed_samples']) > 0) {
                $statusMessage .= ' Sample removals: ' . implode('; ', $state['removed_samples']) . '.';
            }
        }

        if ((int) $state['inconclusive'] > 0) {
            $statusMessage .= " {$state['inconclusive']} contacts returned inconclusive SMTP checks and were kept.";
        }

        return redirect()
            ->route('admin.newsletters')
            ->with('status', $statusMessage);
    }

    private function newsletterDeliverabilityRunCacheKey(string $runToken): string
    {
        return 'newsletter-deliverability-run:' . $runToken;
    }

    public function importNewsletterContacts(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'contacts_file' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx,xls,json'],
        ]);

        $file = $validated['contacts_file'];
        $extension = strtolower($file->getClientOriginalExtension());
        $rows = $this->parseImportedRows($file->getRealPath(), $extension);

        [$contacts, $skippedRows] = $this->normalizeImportedContacts($rows);

        if (count($contacts) === 0) {
            return redirect()
                ->route('admin.newsletters')
                ->with('status', 'No valid contacts were found in the uploaded file.');
        }

        $created = 0;
        $updated = 0;

        foreach ($contacts as $contact) {
            $existing = NewsletterContact::query()->firstWhere('email', $contact['email']);

            if ($existing) {
                $existing->update(['name' => $contact['name']]);
                $updated++;
                continue;
            }

            NewsletterContact::query()->create($contact);
            $created++;
        }

        $statusMessage = "Imported {$created} new contacts and updated {$updated} contacts.";

        if ($skippedRows > 0) {
            $statusMessage .= " Skipped {$skippedRows} invalid rows.";
        }

        return redirect()
            ->route('admin.newsletters')
            ->with('status', $statusMessage);
    }

    private function parseImportedRows(string $filePath, string $extension): array
    {
        if ($extension === 'xlsx') {
            $xlsx = SimpleXLSX::parse($filePath);

            return $xlsx ? $xlsx->rows() : [];
        }

        if ($extension === 'xls') {
            $xls = SimpleXLS::parse($filePath);

            return $xls ? $xls->rows() : [];
        }

        if ($extension === 'json') {
            $decoded = json_decode((string) file_get_contents($filePath), true);

            return is_array($decoded) ? $decoded : [];
        }

        $rows = [];
        $handle = fopen($filePath, 'rb');

        if (! $handle) {
            return [];
        }

        $firstLine = fgets($handle);
        $delimiter = $this->detectCsvDelimiter($firstLine ?: '');
        rewind($handle);

        while (($row = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    private function normalizeImportedContacts(array $rows): array
    {
        $contacts = [];
        $seenEmails = [];
        $skippedRows = 0;
        $headerIndexes = null;

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                $skippedRows++;
                continue;
            }

            $name = '';
            $email = '';

            if ($this->isAssocArray($row)) {
                $name = trim((string) ($row['name'] ?? $row['full_name'] ?? $row['first_name'] ?? ''));
                $email = trim((string) ($row['email'] ?? $row['email_address'] ?? ''));
            } else {
                $rowValues = array_map(static fn ($value): string => trim((string) $value), array_values($row));

                if ($index === 0) {
                    $headerIndexes = $this->detectHeaderIndexes($rowValues);

                    if ($headerIndexes !== null) {
                        continue;
                    }
                }

                if ($headerIndexes !== null) {
                    $name = $rowValues[$headerIndexes['name']] ?? '';
                    $email = $rowValues[$headerIndexes['email']] ?? '';
                } else {
                    $name = $rowValues[0] ?? '';
                    $email = $rowValues[1] ?? '';
                }
            }

            $email = strtolower($email);

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $skippedRows++;
                continue;
            }

            if ($name === '') {
                $name = ucwords(str_replace(['.', '_', '-'], ' ', strtok($email, '@') ?: 'Subscriber'));
            }

            if (isset($seenEmails[$email])) {
                continue;
            }

            $contacts[] = [
                'name' => $name,
                'email' => $email,
            ];
            $seenEmails[$email] = true;
        }

        return [$contacts, $skippedRows];
    }

    private function detectHeaderIndexes(array $row): ?array
    {
        $normalized = array_map(static fn (string $value): string => strtolower(trim($value)), $row);
        $nameIndex = array_search('name', $normalized, true);
        $emailIndex = array_search('email', $normalized, true);

        if ($nameIndex === false) {
            $nameIndex = array_search('full name', $normalized, true);
        }

        if ($emailIndex === false) {
            $emailIndex = array_search('email address', $normalized, true);
        }

        if ($nameIndex === false || $emailIndex === false) {
            return null;
        }

        return [
            'name' => $nameIndex,
            'email' => $emailIndex,
        ];
    }

    private function detectCsvDelimiter(string $sampleLine): string
    {
        $delimiters = [',', ';', "\t", '|'];
        $bestDelimiter = ',';
        $bestCount = -1;

        foreach ($delimiters as $delimiter) {
            $count = substr_count($sampleLine, $delimiter);

            if ($count > $bestCount) {
                $bestCount = $count;
                $bestDelimiter = $delimiter;
            }
        }

        return $bestDelimiter;
    }

    private function isAssocArray(array $array): bool
    {
        return array_keys($array) !== range(0, count($array) - 1);
    }

    private function newsletterCampaignValidationRules(): array
    {
        return [
            'campaign_template' => ['required', Rule::in(['informational', 'fundraising'])],
            'campaign_title' => ['required', 'string', 'max:150'],
            'campaign_body' => ['required', 'string', 'max:10000'],
            'campaign_random_recipient_count' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'campaign_max_sent_emails_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'campaign_embedded_image' => ['nullable', 'file', 'max:10240', 'mimes:jpg,jpeg,png,gif,webp,bmp,avif'],
            'campaign_attachments' => ['nullable', 'array', 'max:8'],
            'campaign_attachments.*' => [
                'file',
                'max:10240',
                'mimes:pdf,txt,csv,jpg,jpeg,png,gif,webp,bmp,avif,heic,heif,doc,docx,xls,xlsx,ppt,pptx,zip',
            ],
        ];
    }

    /**
     * @return array<int, array{name:string,mime:string,data:string}>
     */
    private function extractNewsletterAttachments(Request $request): array
    {
        return collect($request->file('campaign_attachments', []))
            ->map(static function (UploadedFile $file): array {
                return [
                    'name' => $file->getClientOriginalName(),
                    'mime' => $file->getMimeType() ?: 'application/octet-stream',
                    'data' => (string) file_get_contents($file->getRealPath()),
                ];
            })
            ->filter(static fn (array $attachment): bool => $attachment['data'] !== '')
            ->values()
            ->all();
    }

    /**
     * @return array{name:string,mime:string,data:string}|null
     */
    private function extractNewsletterEmbeddedImage(?UploadedFile $embeddedImageUpload): ?array
    {
        if (! $embeddedImageUpload instanceof UploadedFile) {
            return null;
        }

        $embeddedImageData = (string) file_get_contents($embeddedImageUpload->getRealPath());
        $embeddedImageMime = $embeddedImageUpload->getMimeType() ?: 'application/octet-stream';

        if ($embeddedImageData === '') {
            return null;
        }

        $embeddedImageAutoShrinkThresholdBytes = 5 * 1024 * 1024;

        if (strlen($embeddedImageData) > $embeddedImageAutoShrinkThresholdBytes) {
            $shrunkenImage = $this->shrinkImageBinaryToMaxBytes($embeddedImageData, $embeddedImageAutoShrinkThresholdBytes);

            if ($shrunkenImage !== null) {
                $embeddedImageData = $shrunkenImage['data'];
                $embeddedImageMime = $shrunkenImage['mime'];
            }
        }

        return [
            'name' => $embeddedImageUpload->getClientOriginalName() ?: 'newsletter-image',
            'mime' => $embeddedImageMime,
            'data' => $embeddedImageData,
        ];
    }

    /**
     * @param array<int, array{name:string,mime:string,data:string}> $attachments
     * @param array{name:string,mime:string,data:string}|null $embeddedImage
     */
    private function sendNewsletterEmail(
        string $template,
        string $title,
        string $body,
        string $recipientEmail,
        string $recipientName,
        array $attachments,
        ?array $embeddedImage
    ): void {
        Mail::send('emails.newsletter-campaign', [
            'template' => $template,
            'title' => $title,
            'body' => $body,
            'embeddedImage' => $embeddedImage,
            'recipientName' => $recipientName,
        ], function ($message) use ($recipientEmail, $recipientName, $title, $attachments): void {
            $message->to($recipientEmail, $recipientName)
                ->subject($title);

            foreach ($attachments as $attachment) {
                $message->attachData($attachment['data'], $attachment['name'], [
                    'mime' => $attachment['mime'],
                ]);
            }
        });
    }

    private function startNewsletterQueueWorker(): bool
    {
        if (! (bool) config('mail.newsletter_auto_start_queue_worker', true)) {
        return false;
        }

        if (app()->runningUnitTests()) {
        return false;
        }

        try {
        $queueConnection = trim((string) config('queue.default', ''));

        if ($queueConnection === 'sync') {
            return false;
        }

        $queueName = trim((string) config('mail.newsletter_auto_start_queue_name', 'default'));
        $maxRuntimeSeconds = max(60, min(3600, (int) config('mail.newsletter_auto_start_queue_worker_max_time_seconds', 900)));
        $command = array_filter([
            PHP_BINARY,
            base_path('artisan'),
            'queue:work',
            $queueConnection !== '' ? $queueConnection : null,
            '--stop-when-empty',
            '--sleep=1',
            '--tries=3',
            '--max-time=' . $maxRuntimeSeconds,
            $queueName !== '' ? '--queue=' . $queueName : null,
        ]);

        $process = new Process(array_values($command), base_path());
        $process->disableOutput();
        $process->start();

        return true;
        } catch (Throwable $exception) {
        report($exception);

        return false;
        }
    }

    private function getNewsletterDeliverabilityFailureReason(string $email, bool &$inconclusive = false): ?string
    {
        $inconclusive = false;
        $normalizedEmail = strtolower(trim($email));

        if (! filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL)) {
            return 'invalid email format';
        }

        [$localPart, $domain] = array_pad(explode('@', $normalizedEmail, 2), 2, '');

        if ($localPart === '' || $domain === '' || ! str_contains($domain, '.')) {
            return 'invalid email domain';
        }

        if ($this->isRoleBasedAddress($localPart)) {
            return 'role-based address';
        }

        if ($this->isDisposableEmailDomain($domain)) {
            return 'disposable email domain';
        }

        if (! $this->hasDeliverableDnsRecords($domain)) {
            return 'domain has no MX/A/AAAA DNS records';
        }

        $activeInboxStatus = $this->checkActiveInboxStatus($normalizedEmail, $domain);

        if ($activeInboxStatus === 'inactive') {
            return 'inactive inbox';
        }

        if ($activeInboxStatus === 'unknown') {
            $inconclusive = true;
        }

        return null;
    }

    private function checkActiveInboxStatus(string $email, string $domain): string
    {
        $activeInboxCheckEnabled = (bool) config('mail.newsletter_active_inbox_check', true);

        if (! $activeInboxCheckEnabled) {
            return 'unknown';
        }

        $mxHosts = [];
        $mxWeights = [];

        if (function_exists('getmxrr')) {
            @getmxrr($domain, $mxHosts, $mxWeights);
        }

        if (count($mxHosts) === 0) {
            return 'unknown';
        }

        $hostEntries = [];

        foreach ($mxHosts as $index => $mxHost) {
            $hostEntries[] = [
                'host' => (string) $mxHost,
                'weight' => (int) ($mxWeights[$index] ?? 0),
            ];
        }

        usort($hostEntries, static fn (array $a, array $b): int => $a['weight'] <=> $b['weight']);

        $timeoutSeconds = max(3, min(15, (int) config('mail.newsletter_smtp_probe_timeout_seconds', 6)));
        $heloHost = (string) (parse_url((string) config('app.url', ''), PHP_URL_HOST) ?: 'localhost');
        $mailFrom = (string) config('mail.from.address', 'mailer@localhost.localdomain');

        if (! filter_var($mailFrom, FILTER_VALIDATE_EMAIL)) {
            $mailFrom = 'mailer@localhost.localdomain';
        }

        $hadUnknown = false;
        $maxHostsToProbe = 3;

        foreach (array_slice($hostEntries, 0, $maxHostsToProbe) as $entry) {
            $probeResult = $this->probeSmtpRecipient($entry['host'], $email, $heloHost, $mailFrom, $timeoutSeconds);

            if ($probeResult === 'active') {
                return 'active';
            }

            if ($probeResult === 'inactive') {
                return 'inactive';
            }

            $hadUnknown = true;
        }

        return $hadUnknown ? 'unknown' : 'active';
    }

    private function probeSmtpRecipient(string $mxHost, string $recipientEmail, string $heloHost, string $mailFrom, int $timeoutSeconds): string
    {
        $socket = @stream_socket_client(
            'tcp://' . $mxHost . ':25',
            $errorNumber,
            $errorMessage,
            $timeoutSeconds,
            STREAM_CLIENT_CONNECT
        );

        if (! is_resource($socket)) {
            return 'unknown';
        }

        stream_set_timeout($socket, $timeoutSeconds);

        try {
            $greetingCode = $this->readSmtpResponseCode($socket);

            if ($greetingCode !== 220) {
                return 'unknown';
            }

            $ehloCode = $this->sendSmtpCommand($socket, 'EHLO ' . $heloHost);

            if ($ehloCode !== 250) {
                $heloCode = $this->sendSmtpCommand($socket, 'HELO ' . $heloHost);

                if ($heloCode !== 250) {
                    return 'unknown';
                }
            }

            $mailCode = $this->sendSmtpCommand($socket, 'MAIL FROM:<' . $mailFrom . '>');

            if (! in_array($mailCode, [250, 251], true)) {
                return 'unknown';
            }

            $rcptCode = $this->sendSmtpCommand($socket, 'RCPT TO:<' . $recipientEmail . '>');

            if (in_array($rcptCode, [250, 251], true)) {
                return 'active';
            }

            if (in_array($rcptCode, [550, 551, 552, 553, 554], true)) {
                return 'inactive';
            }

            return 'unknown';
        } finally {
            @fwrite($socket, "QUIT\r\n");
            @fclose($socket);
        }
    }

    private function sendSmtpCommand($socket, string $command): ?int
    {
        $written = @fwrite($socket, $command . "\r\n");

        if ($written === false) {
            return null;
        }

        return $this->readSmtpResponseCode($socket);
    }

    private function readSmtpResponseCode($socket): ?int
    {
        $lastCode = null;

        for ($i = 0; $i < 30; $i++) {
            $line = @fgets($socket, 512);

            if ($line === false) {
                $meta = stream_get_meta_data($socket);

                if (($meta['timed_out'] ?? false) === true) {
                    return null;
                }

                return $lastCode;
            }

            if (preg_match('/^(\d{3})([\-\s])/', $line, $matches) !== 1) {
                continue;
            }

            $lastCode = (int) $matches[1];

            if ($matches[2] === ' ') {
                return $lastCode;
            }
        }

        return $lastCode;
    }

    private function isRoleBasedAddress(string $localPart): bool
    {
        $rolePrefixes = [
            'admin',
            'support',
            'contact',
            'info',
            'sales',
            'billing',
            'help',
            'team',
            'hello',
            'noreply',
            'no-reply',
            'mailer-daemon',
            'postmaster',
            'abuse',
            'security',
            'webmaster',
        ];

        return in_array(strtolower($localPart), $rolePrefixes, true);
    }

    private function isDisposableEmailDomain(string $domain): bool
    {
        $disposableDomains = [
            'mailinator.com',
            'tempmail.com',
            '10minutemail.com',
            'guerrillamail.com',
            'yopmail.com',
            'trashmail.com',
            'dispostable.com',
            'fakeinbox.com',
            'mintemail.com',
            'throwawaymail.com',
        ];

        $normalizedDomain = strtolower($domain);

        return in_array($normalizedDomain, $disposableDomains, true);
    }

    private function hasDeliverableDnsRecords(string $domain): bool
    {
        $normalizedDomain = strtolower(trim($domain));

        if ($normalizedDomain === '') {
            return false;
        }

        if (function_exists('checkdnsrr') && checkdnsrr($normalizedDomain, 'MX')) {
            return true;
        }

        if (function_exists('getmxrr')) {
            $hosts = [];

            if (getmxrr($normalizedDomain, $hosts) && count($hosts) > 0) {
                return true;
            }
        }

        if (function_exists('checkdnsrr')) {
            if (checkdnsrr($normalizedDomain, 'A') || checkdnsrr($normalizedDomain, 'AAAA')) {
                return true;
            }
        }

        if (function_exists('dns_get_record')) {
            $aRecords = @dns_get_record($normalizedDomain, DNS_A);
            $aaaaRecords = @dns_get_record($normalizedDomain, DNS_AAAA);

            if ((is_array($aRecords) && count($aRecords) > 0) || (is_array($aaaaRecords) && count($aaaaRecords) > 0)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Estimate MIME payload size before SMTP send to avoid provider hard limits.
     *
     * @param array<int, array{name:string,mime:string,data:string}> $attachments
     * @param array{name:string,mime:string,data:string}|null $embeddedImage
     */
    private function estimateNewsletterPayloadBytes(string $title, string $body, array $attachments, ?array $embeddedImage): int
    {
        $bytes = strlen($title) + strlen($body);

        foreach ($attachments as $attachment) {
            $bytes += strlen((string) ($attachment['data'] ?? ''));
        }

        if (is_array($embeddedImage)) {
            $bytes += strlen((string) ($embeddedImage['data'] ?? ''));
        }

        $bytes = (int) ceil($bytes * 1.37);

        return $bytes + 50_000;
    }

    /**
     * Shrink image binary to a target size using GD by converting/resampling to JPEG.
     *
     * @return array{data:string,mime:string}|null
     */
    private function shrinkImageBinaryToMaxBytes(string $binary, int $maxBytes): ?array
    {
        if ($binary === '' || $maxBytes <= 0) {
            return null;
        }

        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return null;
        }

        $sourceImage = @imagecreatefromstring($binary);

        if ($sourceImage === false) {
            return null;
        }

        $width = imagesx($sourceImage);
        $height = imagesy($sourceImage);

        if ($width < 1 || $height < 1) {
            imagedestroy($sourceImage);

            return null;
        }

        $scale = 1.0;
        $quality = 85;
        $bestData = null;

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $targetWidth = max(1, (int) floor($width * $scale));
            $targetHeight = max(1, (int) floor($height * $scale));

            $canvas = imagecreatetruecolor($targetWidth, $targetHeight);

            if ($canvas === false) {
                break;
            }

            // Flatten to white background to preserve readability for transparent PNG/GIF uploads.
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefilledrectangle($canvas, 0, 0, $targetWidth, $targetHeight, $white);

            imagecopyresampled(
                $canvas,
                $sourceImage,
                0,
                0,
                0,
                0,
                $targetWidth,
                $targetHeight,
                $width,
                $height
            );

            ob_start();
            imagejpeg($canvas, null, $quality);
            $candidate = (string) ob_get_clean();

            imagedestroy($canvas);

            if ($candidate === '') {
                continue;
            }

            if ($bestData === null || strlen($candidate) < strlen($bestData)) {
                $bestData = $candidate;
            }

            if (strlen($candidate) <= $maxBytes) {
                imagedestroy($sourceImage);

                return [
                    'data' => $candidate,
                    'mime' => 'image/jpeg',
                ];
            }

            if ($quality > 45) {
                $quality -= 10;
            } else {
                $scale *= 0.82;
            }
        }

        imagedestroy($sourceImage);

        if ($bestData !== null) {
            return [
                'data' => $bestData,
                'mime' => 'image/jpeg',
            ];
        }

        return null;
    }

    private function isNetworkConnectivityFailure(Throwable $exception): bool
    {
        $networkKeywords = [
            'connection timed out',
            'timed out',
            'network is unreachable',
            'could not resolve host',
            'name or service not known',
            'temporary failure in name resolution',
            'failed to connect',
            'connection refused',
            'connection reset',
            'broken pipe',
            'operation timed out',
            'php_network_getaddresses',
        ];

        $current = $exception;

        while ($current instanceof Throwable) {
            $message = strtolower($current->getMessage());

            foreach ($networkKeywords as $keyword) {
                if (str_contains($message, $keyword)) {
                    return true;
                }
            }

            $current = $current->getPrevious();
        }

        return false;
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
