<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class SecretSantaParticipant extends Model
{
    protected string $table = 'secret_santa_participants';

    public function findForUser(int $eventId, int $userId): ?array
    {
        $stmt = $this->db()->prepare("SELECT * FROM secret_santa_participants WHERE event_id = :e AND user_id = :u");
        $stmt->execute(['e' => $eventId, 'u' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function optedInUserIds(int $eventId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT ssp.user_id FROM secret_santa_participants ssp
             INNER JOIN users u ON u.id = ssp.user_id
             WHERE ssp.event_id = :e AND ssp.opted_in = 1 AND u.status = 'active'"
        );
        $stmt->execute(['e' => $eventId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Names shown scrolling past in the employee's reveal animation. Only
     * who joined — never who is matched with whom.
     */
    public function optedInNames(int $eventId, int $excludeUserId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT u.full_name FROM secret_santa_participants ssp
             INNER JOIN users u ON u.id = ssp.user_id
             WHERE ssp.event_id = :e AND ssp.opted_in = 1 AND u.status = 'active' AND u.id <> :x"
        );
        $stmt->execute(['e' => $eventId, 'x' => $excludeUserId]);
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    /**
     * Admin participants view: everyone who joined or opted out, with their
     * profile details and gift preferences. Deliberately excludes any
     * assignment data.
     */
    public function forEventWithDetails(int $eventId): array
    {
        $stmt = $this->db()->prepare(
            "SELECT ssp.opted_in, ssp.opted_in_at, ssp.opted_out_at,
                    u.id AS user_id, u.full_name, u.official_email,
                    ep.profile_photo_path, d.name AS department_name, ds.name AS designation_name,
                    p.things_i_like, p.things_i_dislike, p.favourite_categories, p.favourite_colours,
                    p.preferred_brands, p.wishlist, p.budget_preference, p.additional_note
             FROM secret_santa_participants ssp
             INNER JOIN users u ON u.id = ssp.user_id
             LEFT JOIN employee_profiles ep ON ep.user_id = u.id
             LEFT JOIN departments d ON d.id = ep.department_id
             LEFT JOIN designations ds ON ds.id = ep.designation_id
             LEFT JOIN secret_santa_preferences p ON p.user_id = u.id
             WHERE ssp.event_id = :e
             ORDER BY ssp.opted_in DESC, u.full_name"
        );
        $stmt->execute(['e' => $eventId]);
        return $stmt->fetchAll();
    }

    public function countForEvent(int $eventId): int
    {
        $stmt = $this->db()->prepare("SELECT COUNT(*) FROM secret_santa_participants WHERE event_id = :e AND opted_in = 1");
        $stmt->execute(['e' => $eventId]);
        return (int) $stmt->fetchColumn();
    }
}
