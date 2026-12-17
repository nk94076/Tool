<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

/** Super Admin's pre-set "this person must be that person's Santa" rules. */
final class SecretSantaFixedPair extends Model
{
    protected string $table = 'secret_santa_fixed_pairs';

    public function forEvent(int $eventId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT fp.id, fp.santa_user_id, fp.recipient_user_id,
                    s.full_name AS santa_name, r.full_name AS recipient_name
             FROM secret_santa_fixed_pairs fp
             INNER JOIN users s ON s.id = fp.santa_user_id
             INNER JOIN users r ON r.id = fp.recipient_user_id
             WHERE fp.event_id = :e ORDER BY fp.id"
        );
        $stmt->execute(['e' => $eventId]);
        return $stmt->fetchAll();
    }

    /** @return string|null an error message, or null when added */
    public function add(int $eventId, int $santaId, int $recipientId, ?int $createdBy): ?string
    {
        if ($santaId === $recipientId) {
            return 'Someone cannot be their own Secret Santa.';
        }
        foreach ($this->forEvent($eventId) as $pair) {
            if ((int) $pair['santa_user_id'] === $santaId) {
                return $pair['santa_name'] . ' already has a fixed recipient. Remove that pair first.';
            }
            if ((int) $pair['recipient_user_id'] === $recipientId) {
                return $pair['recipient_name'] . ' already has a fixed Santa. Remove that pair first.';
            }
        }
        $this->insert([
            'event_id' => $eventId,
            'santa_user_id' => $santaId,
            'recipient_user_id' => $recipientId,
            'created_by' => $createdBy,
        ]);
        return null;
    }

    public function removeFromEvent(int $pairId, int $eventId): void
    {
        $stmt = $this->db()->prepare('DELETE FROM secret_santa_fixed_pairs WHERE id = :id AND event_id = :e');
        $stmt->execute(['id' => $pairId, 'e' => $eventId]);
    }
}
