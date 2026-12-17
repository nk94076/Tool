<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\EmailQueue;

/**
 * Sends queued mail. Shared by cron/email_queue_worker.php and the admin
 * "Send today's wishes now" button; a MySQL named lock makes sure two
 * runners never pick up the same job at the same time.
 */
final class EmailQueueService
{
    /**
     * @return array{sent:int, failed:int, skipped:int, last_error:?string}|null null when another runner holds the lock
     */
    public static function drain(int $limit = 50, bool $stopOnFailure = false): ?array
    {
        $db = Database::connection();
        if ((int) $db->query("SELECT GET_LOCK('adhook_email_queue', 5)")->fetchColumn() !== 1) {
            return null;
        }

        $result = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'last_error' => null];
        try {
            $queue = new EmailQueue();
            foreach ($queue->pendingBatch($limit) as $job) {
                $queue->markProcessing((int) $job['id']);
                if (MailService::isBlockedRecipient($job['recipient_email'])) {
                    $queue->markSkipped((int) $job['id'], 'Skipped: recipient is no longer an active employee.');
                    $result['skipped']++;
                    continue;
                }
                if (MailService::sendRaw($job['recipient_email'], $job['subject'], $job['body_html'], $job['template_slug'])) {
                    $queue->markSent((int) $job['id']);
                    $result['sent']++;
                } else {
                    $queue->markFailed((int) $job['id'], 'SMTP send failed, see email_logs for details.');
                    $result['failed']++;
                    $result['last_error'] = self::lastLoggedError($job['recipient_email']);
                    if ($stopOnFailure) {
                        break; // SMTP is likely down; no point hammering it.
                    }
                }
            }
        } finally {
            $db->query("SELECT RELEASE_LOCK('adhook_email_queue')");
        }
        return $result;
    }

    private static function lastLoggedError(string $email): ?string
    {
        $stmt = Database::connection()->prepare(
            "SELECT error_message FROM email_logs WHERE recipient_email = :e AND status = 'failed' ORDER BY id DESC LIMIT 1"
        );
        $stmt->execute(['e' => $email]);
        $msg = $stmt->fetchColumn();
        return $msg ? (string) $msg : null;
    }
}
