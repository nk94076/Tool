<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class SecretSantaEvent extends Model
{
    protected string $table = 'secret_santa_events';

    /**
     * The one event employee-facing pages (join, opt-out, matching view,
     * messages) operate on: an event open for registration if there is
     * one, otherwise the most recently created one. Ranking the other
     * statuses against each other (e.g. closed above matched) lets a
     * leftover older event hide the one that was actually just matched.
     */
    public function activeEvent(): ?array
    {
        $stmt = $this->db()->query(
            "SELECT * FROM secret_santa_events WHERE status IN ('active','registration_closed','matched','completed')
             ORDER BY (status = 'active') DESC, id DESC LIMIT 1"
        );
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * The newest matched (or completed) event this user has an assignment
     * in. Used for everything about their recipient/santa, separately from
     * activeEvent(), so opening a new event for registration doesn't make
     * the person they're gifting disappear from their page.
     */
    public function latestMatchedForUser(int $userId): ?array
    {
        $stmt = $this->db()->prepare(
            "SELECT e.* FROM secret_santa_events e
             INNER JOIN secret_santa_assignments a ON a.event_id = e.id AND a.santa_user_id = :u
             WHERE e.status IN ('matched','completed')
             ORDER BY e.id DESC LIMIT 1"
        );
        $stmt->execute(['u' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function allOrdered(): array
    {
        return $this->db()->query("SELECT * FROM secret_santa_events ORDER BY event_year DESC, id DESC")->fetchAll();
    }
}
