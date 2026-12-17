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
}
