<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class SecretSantaAssignment extends Model
{
    protected string $table = 'secret_santa_assignments';

    public function existsForEvent(int $eventId): bool
    {
        $stmt = $this->db()->prepare("SELECT COUNT(*) FROM secret_santa_assignments WHERE event_id = :e");
        $stmt->execute(['e' => $eventId]);
        return ((int) $stmt->fetchColumn()) > 0;
    }

    public function bulkInsert(int $eventId, array $pairs): void
    {
        $stmt = $this->db()->prepare(
            "INSERT INTO secret_santa_assignments (event_id, santa_user_id, recipient_user_id) VALUES (:e, :s, :r)"
        );
        foreach ($pairs as [$santaId, $recipientId]) {
            $stmt->execute(['e' => $eventId, 's' => $santaId, 'r' => $recipientId]);
        }
    }

    /**
     * Returns ONLY what the logged-in employee is allowed to see about their
     * own assignment: their recipient's name + preferences. Never includes
     * who their own santa is.
     */
    public function recipientFor(int $eventId, int $santaUserId): ?array
    {
        $stmt = $this->db()->prepare(
            "SELECT a.id AS assignment_id, a.santa_revealed_at, u.id AS recipient_id, u.full_name AS recipient_name,
                    ep.profile_photo_path, ep.department_id, d.name AS department_name, ds.name AS designation_name
             FROM secret_santa_assignments a
             INNER JOIN users u ON u.id = a.recipient_user_id
             LEFT JOIN employee_profiles ep ON ep.user_id = u.id
             LEFT JOIN departments d ON d.id = ep.department_id
             LEFT JOIN designations ds ON ds.id = ep.designation_id
             WHERE a.event_id = :e AND a.santa_user_id = :s"
        );
        $stmt->execute(['e' => $eventId, 's' => $santaUserId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function markSantaRevealed(int $assignmentId): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE secret_santa_assignments SET santa_revealed_at = NOW() WHERE id = :id AND santa_revealed_at IS NULL"
        );
        $stmt->execute(['id' => $assignmentId]);
    }

    /**
     * The assignment where the current user is the RECIPIENT — used only to
     * let them read anonymous messages from their santa. Never returns the
     * santa's identity.
     */
    public function assignmentIdAsRecipient(int $eventId, int $recipientUserId): ?int
    {
        $stmt = $this->db()->prepare(
            "SELECT id FROM secret_santa_assignments WHERE event_id = :e AND recipient_user_id = :r"
        );
        $stmt->execute(['e' => $eventId, 'r' => $recipientUserId]);
        $id = $stmt->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    public function isSantaOf(int $eventId, int $santaUserId, int $assignmentId): bool
    {
        $stmt = $this->db()->prepare(
            "SELECT COUNT(*) FROM secret_santa_assignments WHERE id = :aid AND event_id = :e AND santa_user_id = :s"
        );
        $stmt->execute(['aid' => $assignmentId, 'e' => $eventId, 's' => $santaUserId]);
        return ((int) $stmt->fetchColumn()) > 0;
    }

    /**
     * Full mapping — restricted to the emergency-reveal admin flow only.
     * Callers MUST enforce re-authentication + audit logging before calling this.
     */
    public function fullMappingForEvent(int $eventId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT a.*, s.full_name AS santa_name, r.full_name AS recipient_name
             FROM secret_santa_assignments a
             INNER JOIN users s ON s.id = a.santa_user_id
             INNER JOIN users r ON r.id = a.recipient_user_id
             WHERE a.event_id = :e"
        );
        $stmt->execute(['e' => $eventId]);
        return $stmt->fetchAll();
    }

    public function markRevealed(int $eventId, int $revealedBy): void
    {
        $stmt = $this->db()->prepare(
            "UPDATE secret_santa_assignments SET revealed_by_admin = 1, revealed_at = NOW(), revealed_by = :by WHERE event_id = :e"
        );
        $stmt->execute(['by' => $revealedBy, 'e' => $eventId]);
    }

    public function historyPairs(int $priorYear): array
    {
        $stmt = $this->db()->prepare("SELECT santa_user_id, recipient_user_id FROM secret_santa_history WHERE event_year = :y");
        $stmt->execute(['y' => $priorYear]);
        return $stmt->fetchAll();
    }

    public function archiveToHistory(int $eventId, int $eventYear): void
    {
        $stmt = $this->db()->prepare(
            "INSERT INTO secret_santa_history (event_year, santa_user_id, recipient_user_id)
             SELECT :y, santa_user_id, recipient_user_id FROM secret_santa_assignments WHERE event_id = :e"
        );
        $stmt->execute(['y' => $eventYear, 'e' => $eventId]);
    }

    /** Remove an event's matching (and its history rows) so it can be redone. */
    public function clearForEvent(int $eventId, int $eventYear): void
    {
        $stmt = $this->db()->prepare(
            "DELETE h FROM secret_santa_history h
             INNER JOIN secret_santa_assignments a
                 ON a.santa_user_id = h.santa_user_id AND a.recipient_user_id = h.recipient_user_id
             WHERE a.event_id = :e AND h.event_year = :y"
        );
        $stmt->execute(['e' => $eventId, 'y' => $eventYear]);
        // Messages go with their assignment via ON DELETE CASCADE.
        $stmt = $this->db()->prepare('DELETE FROM secret_santa_assignments WHERE event_id = :e');
        $stmt->execute(['e' => $eventId]);
    }

    /** santa_user_id => recipient_user_id for the event (Super Admin checks only). */
    public function pairMap(int $eventId): array
    {
        $stmt = $this->db()->prepare('SELECT santa_user_id, recipient_user_id FROM secret_santa_assignments WHERE event_id = :e');
        $stmt->execute(['e' => $eventId]);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['santa_user_id']] = (int) $row['recipient_user_id'];
        }
        return $map;
    }

    /** Active employees who are not in this event's matching at all. */
    public function activeUsersOutsideMatching(int $eventId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT u.id, u.full_name FROM users u
             WHERE u.status = 'active' AND u.deleted_at IS NULL
               AND u.id NOT IN (SELECT santa_user_id FROM secret_santa_assignments WHERE event_id = :e1)
               AND u.id NOT IN (SELECT recipient_user_id FROM secret_santa_assignments WHERE event_id = :e2)
             ORDER BY u.full_name"
        );
        $stmt->execute(['e1' => $eventId, 'e2' => $eventId]);
        return $stmt->fetchAll();
    }

    /** People in this event's matching, for admin pickers. */
    public function matchedUsers(int $eventId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT u.id, u.full_name FROM secret_santa_assignments a
             INNER JOIN users u ON u.id = a.santa_user_id
             WHERE a.event_id = :e ORDER BY u.full_name"
        );
        $stmt->execute(['e' => $eventId]);
        return $stmt->fetchAll();
    }
}
