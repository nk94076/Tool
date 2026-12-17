<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Services\AnniversaryService;
use App\Services\AuditService;
use App\Services\BirthdayService;

/**
 * Manual re-run of today's birthday and anniversary wishes. The daily cron
 * job only looks once (06:15), so a date added or fixed later in the day
 * would otherwise be missed until next year. celebration_logs keeps this
 * safe to press: anyone already wished today is not wished again.
 */
final class CelebrationController extends Controller
{
    public function sendToday(): void
    {
        $this->requireLogin();
        $this->verifyCsrf();

        $birthdays = (new BirthdayService())->sendTodayWishes();
        $anniversaries = (new AnniversaryService())->sendTodayWishes();
        AuditService::log('celebrations.sent_today_manually', null, 'counts', null, "birthdays=$birthdays, anniversaries=$anniversaries");

        if ($birthdays + $anniversaries === 0) {
            set_flash('success', 'No birthdays or work anniversaries today, so nothing was sent.');
        } else {
            set_flash('success', "Today's wishes are on their way (birthdays: $birthdays, anniversaries: $anniversaries). "
                . 'Emails leave with the next run of the mail queue, usually within a minute. Anyone already wished today was skipped.');
        }
        $this->redirect('/dashboard');
    }
}
