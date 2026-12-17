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

    public function allOrdered(): array
    {
        return $this->db()->query("SELECT * FROM secret_santa_events ORDER BY event_year DESC, id DESC")->fetchAll();
    }
}
