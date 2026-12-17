<?php
/**
 * Processes pending rows in email_queue and sends them via SMTP, logging
 * each result to email_logs. Designed to run frequently (e.g. every
 * minute) via cron. Safe to run concurrently thanks to the
 * pending->processing status transition, though a single cron entry is
 * recommended to keep SMTP usage predictable.
 *
 * Usage: php cron/email_queue_worker.php
 */
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

use App\Services\EmailQueueService;

$r = EmailQueueService::drain(50);
if ($r === null) {
    echo "[" . date('Y-m-d H:i:s') . "] Email queue is busy with another runner, skipping.\n";
    exit(0);
}
echo "[" . date('Y-m-d H:i:s') . "] Email queue processed: {$r['sent']} sent, {$r['failed']} failed, {$r['skipped']} skipped.\n";
