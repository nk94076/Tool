<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Model;

final class SecretSantaEvent extends Model
{
    protected string $table = 'secret_santa_events';

    /**
     * The one event employee-facing pages (join, opt-out, matching view,
     * messages) operate on. Prioritizes an open-for-registration event
     * over an older one that's already closed/matched/completed, instead
     * of just whichever has the highest id — otherwise creating a second
     * event (a test, or next year's) while an older one is still matched
     * would silently shadow the newer, actually-open registration (or
     * vice versa) for every employee, with no obvious cause.
     */
    public function activeEvent(): ?array
    {
        $stmt = $this->db()->query(
            "SELECT * FROM secret_santa_events WHERE status IN ('active','registration_closed','matched','completed')
             ORDER BY FIELD(status, 'active', 'registration_closed', 'matched', 'completed'), id DESC LIMIT 1"
        );
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function allOrdered(): array
    {
        return $this->db()->query("SELECT * FROM secret_santa_events ORDER BY event_year DESC, id DESC")->fetchAll();
    }
}
