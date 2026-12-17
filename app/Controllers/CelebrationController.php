<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Models\EmailTemplate;
use App\Models\EmployeeProfile;
use App\Services\AnniversaryService;
use App\Services\AuditService;
use App\Services\BirthdayService;
use App\Services\EmailQueueService;

/**
 * Manual re-run of today's birthday and anniversary wishes. The daily cron
 * job only looks once (06:15), so a date added or fixed later in the day
 * would otherwise be missed until next year. celebration_logs keeps this
 * safe to press: anyone already wished today is not wished again.
 *
 * Unlike the cron path it also sends the queued mail straight away and
 * reports exactly what happened, so the admin isn't left guessing.
 */
final class CelebrationController extends Controller
{
    private const SLUGS = ['birthday_today', 'anniversary_today'];

    public function sendToday(): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        @set_time_limit(300);

        $today = date('Y-m-d');
        $profiles = new EmployeeProfile();
        $people = array_merge($profiles->birthdaysOn($today), $profiles->anniversariesOn($today));
        if ($people === []) {
            set_flash('success', 'No birthdays or work anniversaries today, so there was nothing to send.');
            $this->redirect('/dashboard');
        }

        // Things that silently stop wish emails.
        $problems = [];
        if (!setting('email_notifications_enabled', true)) {
            $problems[] = 'Email notifications are turned off in System Settings.';
        }
        foreach (self::SLUGS as $slug) {
            $tpl = (new EmailTemplate())->findBySlug($slug);
            if (!$tpl || !$tpl['is_active']) {
                $problems[] = "The \"$slug\" email template is missing or inactive (Admin → Email Templates).";
            }
        }

        $queuedBefore = $this->todaysWishJobs();
        $birthdays = (new BirthdayService())->sendTodayWishes();
        $anniversaries = (new AnniversaryService())->sendTodayWishes();
        $newlyQueued = $this->todaysWishJobs() - $queuedBefore;

        $drain = EmailQueueService::drain(60, true);
        $stillPending = $this->pendingWishJobs();
        $sentToday = $this->sentWishJobsToday();

        AuditService::log('celebrations.sent_today_manually', null, 'result', null, json_encode([
            'birthdays' => $birthdays, 'anniversaries' => $anniversaries, 'queued' => $newlyQueued,
            'drain' => $drain, 'pending' => $stillPending,
        ]));

        $lines = [];
        $lines[] = "Today: $birthdays birthday(s), $anniversaries work anniversary(ies).";
        $lines[] = $newlyQueued > 0
            ? "$newlyQueued new wish email(s) were created."
            : 'No new wish emails were created, because today\'s wishes had already been created earlier.';
        if ($drain === null) {
            $lines[] = 'The mail queue was busy with the scheduled worker. Please check Email Logs in a minute.';
        } else {
            $lines[] = "Sent just now: {$drain['sent']}" . ($drain['failed'] ? ", failed: {$drain['failed']}" : '') . '.';
            if ($drain['last_error']) {
                $lines[] = 'Mail server error: ' . rtrim($drain['last_error'], '. ') . '.';
            }
        }
        $lines[] = "Wish emails sent today in total: $sentToday" . ($stillPending ? ", still waiting in the queue: $stillPending" : '') . '.';
        foreach ($problems as $p) {
            $lines[] = 'Problem: ' . $p;
        }

        $ok = $problems === [] && ($drain === null || $drain['failed'] === 0);
        set_flash($ok ? 'success' : 'error', implode(' ', $lines));
        $this->redirect('/dashboard');
    }

    private function countJobs(string $where): int
    {
        $in = "'" . implode("','", self::SLUGS) . "'";
        return (int) Database::connection()
            ->query("SELECT COUNT(*) FROM email_queue WHERE template_slug IN ($in) AND $where")
            ->fetchColumn();
    }

    private function todaysWishJobs(): int
    {
        return $this->countJobs('created_at >= CURDATE()');
    }

    private function pendingWishJobs(): int
    {
        return $this->countJobs("status IN ('pending','processing')");
    }

    private function sentWishJobsToday(): int
    {
        return $this->countJobs("status = 'sent' AND sent_at >= CURDATE()");
    }
}
