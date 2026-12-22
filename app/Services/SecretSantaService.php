<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\SecretSantaAssignment;
use App\Models\SecretSantaFixedPair;
use App\Models\SecretSantaParticipant;

final class SecretSantaService
{
    public function __construct(
        private SecretSantaAssignment $assignments = new SecretSantaAssignment(),
        private SecretSantaParticipant $participants = new SecretSantaParticipant()
    ) {
    }

    /**
     * Generate and lock the Secret Santa matching for an event.
     *
     * Guarantees: no self-assignment, every participant is santa exactly
     * once and recipient exactly once. Best-effort avoids repeating the
     * previous year's pairing (event settings permitting); if that
     * constraint makes a valid derangement impossible, it is relaxed
     * automatically (the self-assignment rule is never relaxed).
     * Fixed pairs set by the Super Admin are always honoured; only the
     * remaining participants are randomised.
     *
     * @throws \RuntimeException if fewer than 2 participants opted in.
     */
    public function generateMatching(array $event): array
    {
        if ($this->assignments->existsForEvent((int) $event['id'])) {
            throw new \RuntimeException('Assignments already generated for this event and are locked.');
        }

        $userIds = $this->participants->optedInUserIds((int) $event['id']);
        if (count($userIds) < 2) {
            throw new \RuntimeException('At least 2 opted-in participants are required to generate a matching.');
        }

        $forbidden = [];
        if (!empty($event['avoid_previous_year_pairing'])) {
            foreach ($this->assignments->historyPairs((int) $event['event_year'] - 1) as $pair) {
                $forbidden[(int) $pair['santa_user_id']][] = (int) $pair['recipient_user_id'];
            }
        }

        // Fixed pairs first: both people must have joined, then they are
        // taken out of the random part entirely.
        $fixedPairs = [];
        foreach ((new SecretSantaFixedPair())->forEvent((int) $event['id']) as $fp) {
            foreach (['santa' => $fp['santa_name'], 'recipient' => $fp['recipient_name']] as $role => $name) {
                if (!in_array((int) $fp[$role . '_user_id'], $userIds, true)) {
                    throw new \RuntimeException("Fixed pair {$fp['santa_name']} → {$fp['recipient_name']}: $name has not joined this event (or is inactive). Remove the pair or ask them to join.");
                }
            }
            $fixedPairs[] = [(int) $fp['santa_user_id'], (int) $fp['recipient_user_id']];
        }
        $freeSantas = array_values(array_diff($userIds, array_column($fixedPairs, 0)));
        $freeRecipients = array_values(array_diff($userIds, array_column($fixedPairs, 1)));

        $randomPairs = $this->attemptDerangement($freeSantas, $freeRecipients, $forbidden)
            ?? $this->attemptDerangement($freeSantas, $freeRecipients, []);
        if ($randomPairs === null) {
            throw new \RuntimeException($fixedPairs
                ? 'Could not generate a matching with these fixed pairs (the remaining people would have to gift themselves). Change or remove a fixed pair and try again.'
                : 'Could not generate a valid matching. Try again.');
        }
        $pairs = array_merge($fixedPairs, $randomPairs);

        $this->assignments->bulkInsert((int) $event['id'], $pairs);
        $this->assignments->archiveToHistory((int) $event['id'], (int) $event['event_year']);

        return $pairs;
    }

    private function attemptDerangement(array $santaIds, array $recipientIds, array $forbidden, int $maxTries = 500): ?array
    {
        if ($santaIds === []) {
            return [];
        }
        for ($try = 0; $try < $maxTries; $try++) {
            $santas = $santaIds;
            $recipients = $recipientIds;
            shuffle($santas);
            shuffle($recipients);

            $pairs = $this->tryAssign($santas, $recipients, $forbidden);
            if ($pairs !== null) {
                return $pairs;
            }
        }
        return null;
    }

    /**
     * Randomized backtracking assignment: for each santa, pick a random
     * still-available recipient that is not themselves and not forbidden.
     */
    private function tryAssign(array $santas, array $recipientPool, array $forbidden): ?array
    {
        $available = $recipientPool;
        $pairs = [];

        foreach ($santas as $santaId) {
            $candidates = array_filter($available, function ($recipientId) use ($santaId, $forbidden) {
                if ($recipientId === $santaId) {
                    return false;
                }
                if (isset($forbidden[$santaId]) && in_array($recipientId, $forbidden[$santaId], true)) {
                    return false;
                }
                return true;
            });

            if (empty($candidates)) {
                return null; // dead end, caller retries with a fresh shuffle
            }

            $chosen = $candidates[array_rand($candidates)];
            $pairs[] = [$santaId, $chosen];
            $available = array_values(array_diff($available, [$chosen]));
        }

        return $pairs;
    }

    /**
     * Throw away an event's current matching and generate a fresh one (used
     * after fixed pairs change). Messages tied to the old pairs go too, and
     * everyone has to press Reveal again.
     */
    public function regenerateMatching(array $event): array
    {
        $db = \App\Core\Database::connection();
        $db->beginTransaction();
        try {
            $this->assignments->clearForEvent((int) $event['id'], (int) $event['event_year']);
            $pairs = $this->generateMatching($event);
            $db->commit();
            return $pairs;
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Someone drops out after matching. With a replacement, the replacement
     * simply takes their place on both sides (whoever was gifting them now
     * gifts the replacement, and the replacement gifts their recipient), so
     * nobody else's match changes. Without one, the chain is closed: their
     * Santa gifts their recipient instead.
     *
     * @return array{changed_santa_id:int, replacement_id:?int}
     */
    public function replaceParticipant(array $event, int $leavingId, ?int $replacementId): array
    {
        $db = \App\Core\Database::connection();
        $eventId = (int) $event['id'];
        $year = (int) $event['event_year'];

        $q = fn(string $col) => $db->prepare("SELECT * FROM secret_santa_assignments WHERE event_id = :e AND $col = :u");
        $stmt = $q('santa_user_id'); $stmt->execute(['e' => $eventId, 'u' => $leavingId]); $asSanta = $stmt->fetch();
        $stmt = $q('recipient_user_id'); $stmt->execute(['e' => $eventId, 'u' => $leavingId]); $asRecipient = $stmt->fetch();
        if (!$asSanta || !$asRecipient) {
            throw new \RuntimeException('That person is not part of this event\'s matching.');
        }
        $theirRecipient = (int) $asSanta['recipient_user_id'];   // Y: who they were gifting
        $theirSanta = (int) $asRecipient['santa_user_id'];        // X: who was gifting them

        if ($replacementId !== null) {
            if ($replacementId === $leavingId) {
                throw new \RuntimeException('Pick someone else as the replacement.');
            }
            $user = (new \App\Models\User())->find($replacementId);
            if (!$user || $user['status'] !== 'active' || $user['deleted_at'] !== null) {
                throw new \RuntimeException('The replacement must be an active employee.');
            }
            foreach (['santa_user_id', 'recipient_user_id'] as $col) {
                $stmt = $q($col); $stmt->execute(['e' => $eventId, 'u' => $replacementId]);
                if ($stmt->fetch()) {
                    throw new \RuntimeException($user['full_name'] . ' is already in this matching. Pick someone who is not taking part yet.');
                }
            }
        } elseif ($theirSanta === $theirRecipient) {
            throw new \RuntimeException('They are in a two-person swap, so removing them would leave their partner gifting themselves. Pick a replacement instead.');
        }

        $db->beginTransaction();
        try {
            // Messages written to the leaving person are about them, not the newcomer.
            $db->prepare('DELETE FROM secret_santa_messages WHERE assignment_id = :a')->execute(['a' => $asRecipient['id']]);

            if ($replacementId !== null) {
                $db->prepare('UPDATE secret_santa_assignments SET santa_user_id = :n, santa_revealed_at = NULL WHERE id = :id')
                   ->execute(['n' => $replacementId, 'id' => $asSanta['id']]);
                $db->prepare('UPDATE secret_santa_assignments SET recipient_user_id = :n, santa_revealed_at = NULL WHERE id = :id')
                   ->execute(['n' => $replacementId, 'id' => $asRecipient['id']]);
                $db->prepare('UPDATE secret_santa_history SET santa_user_id = :n WHERE event_year = :y AND santa_user_id = :o AND recipient_user_id = :r')
                   ->execute(['n' => $replacementId, 'y' => $year, 'o' => $leavingId, 'r' => $theirRecipient]);
                $db->prepare('UPDATE secret_santa_history SET recipient_user_id = :n WHERE event_year = :y AND santa_user_id = :s AND recipient_user_id = :o')
                   ->execute(['n' => $replacementId, 'y' => $year, 's' => $theirSanta, 'o' => $leavingId]);
                $db->prepare(
                    "INSERT INTO secret_santa_participants (event_id, user_id, opted_in, opted_in_at) VALUES (:e, :u, 1, NOW())
                     ON DUPLICATE KEY UPDATE opted_in = 1, opted_in_at = NOW(), opted_out_at = NULL"
                )->execute(['e' => $eventId, 'u' => $replacementId]);
            } else {
                $db->prepare('DELETE FROM secret_santa_assignments WHERE id = :id')->execute(['id' => $asSanta['id']]);
                $db->prepare('UPDATE secret_santa_assignments SET recipient_user_id = :r, santa_revealed_at = NULL WHERE id = :id')
                   ->execute(['r' => $theirRecipient, 'id' => $asRecipient['id']]);
                $db->prepare('DELETE FROM secret_santa_history WHERE event_year = :y AND santa_user_id = :o AND recipient_user_id = :r')
                   ->execute(['y' => $year, 'o' => $leavingId, 'r' => $theirRecipient]);
                $db->prepare('UPDATE secret_santa_history SET recipient_user_id = :r WHERE event_year = :y AND santa_user_id = :s AND recipient_user_id = :o')
                   ->execute(['r' => $theirRecipient, 'y' => $year, 's' => $theirSanta, 'o' => $leavingId]);
            }

            $db->prepare('UPDATE secret_santa_participants SET opted_in = 0, opted_out_at = NOW() WHERE event_id = :e AND user_id = :u')
               ->execute(['e' => $eventId, 'u' => $leavingId]);
            $db->prepare('DELETE FROM secret_santa_fixed_pairs WHERE event_id = :e AND (santa_user_id = :u1 OR recipient_user_id = :u2)')
               ->execute(['e' => $eventId, 'u1' => $leavingId, 'u2' => $leavingId]);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return ['changed_santa_id' => $theirSanta, 'replacement_id' => $replacementId];
    }
}
