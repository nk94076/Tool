<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Auth;
use App\Models\SecretSantaEvent;
use App\Models\SecretSantaParticipant;
use App\Models\SecretSantaPreference;
use App\Models\SecretSantaAssignment;
use App\Models\SecretSantaMessage;
use App\Models\User;
use App\Models\EmailTemplate;
use App\Services\SecretSantaService;
use App\Services\AuditService;
use App\Services\NotificationService;
use App\Services\MailService;

final class SecretSantaController extends Controller
{
    // =================================================================
    // Employee-facing
    // =================================================================

    public function index(): void
    {
        $this->requireLogin();
        $userId = (int) Auth::id();
        $eventModel = new SecretSantaEvent();
        $event = $eventModel->activeEvent();
        $participant = null;
        $preferences = (new SecretSantaPreference())->findForUser($userId);

        if ($event) {
            $participant = (new SecretSantaParticipant())->findForUser((int) $event['id'], $userId);
        }

        // Who this person is gifting comes from their latest matched event,
        // not from whichever event is currently open for registration.
        $matchEvent = $eventModel->latestMatchedForUser($userId);
        $myRecipient = $matchEvent ? (new SecretSantaAssignment())->recipientFor((int) $matchEvent['id'], $userId) : null;

        // Until the employee presses Reveal, nothing about their recipient is
        // rendered into the page at all — only that a match exists.
        $revealed = $myRecipient && !empty($myRecipient['santa_revealed_at']);
        $playReveal = $revealed && $this->input('reveal') === '1';

        // The other direction: someone is gifting this employee. Only the
        // fact and the message count — never who it is.
        $hasSecretSanta = false;
        $unreadFromSanta = 0;
        if ($matchEvent) {
            $asRecipientId = (new SecretSantaAssignment())->assignmentIdAsRecipient((int) $matchEvent['id'], $userId);
            if ($asRecipientId) {
                $hasSecretSanta = true;
                $fromSanta = (new SecretSantaMessage())->forRecipient($asRecipientId);
                $unreadFromSanta = count(array_filter($fromSanta, fn($m) => !(int) $m['is_read']));
            }
        }

        $this->view('employee/secret_santa', [
            'title' => 'Secret Santa',
            'event' => $event,
            'matchEvent' => $matchEvent,
            'participant' => $participant,
            'myRecipient' => $myRecipient,
            'revealed' => $revealed,
            'playReveal' => $playReveal,
            'decoyNames' => $playReveal ? (new SecretSantaParticipant())->optedInNames((int) $matchEvent['id'], $userId) : [],
            'recipientPrefs' => $revealed ? (new SecretSantaPreference())->findForUser((int) $myRecipient['recipient_id']) : null,
            'hasSecretSanta' => $hasSecretSanta,
            'unreadFromSanta' => $unreadFromSanta,
            'preferences' => $preferences,
            'messages' => $revealed ? (new SecretSantaMessage())->forSender((int) $myRecipient['assignment_id']) : [],
        ]);
    }

    public function reveal(): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) Auth::id();
        $event = (new SecretSantaEvent())->latestMatchedForUser($userId);
        if (!$event || $event['status'] !== 'matched') {
            $this->redirect('/secret-santa');
        }

        $assignments = new SecretSantaAssignment();
        $recipient = $assignments->recipientFor((int) $event['id'], $userId);
        if (!$recipient) {
            (new \App\Core\Router())->abort(403);
        }

        $assignments->markSantaRevealed((int) $recipient['assignment_id']);
        $this->redirect('/secret-santa?reveal=1');
    }

    public function optIn(): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) Auth::id();
        $event = (new SecretSantaEvent())->activeEvent();

        // registration_deadline is shown to employees as a target date, but
        // is not itself an automatic cutoff — the admin is the one who
        // decides registration is closed, via the explicit "Close
        // Registration" action (which flips status away from 'active').
        // Without this, joining would start failing the instant the clock
        // passes midnight on the deadline date, even if the admin wants a
        // bit of slack for stragglers before formally closing it.
        if (!$event || !in_array($event['status'], ['active'], true)) {
            set_flash('error', 'There is no open Secret Santa registration right now.');
            $this->redirect('/secret-santa');
        }

        $user = Auth::user();
        if ($user['status'] !== 'active' && !$event['allow_inactive_employees']) {
            set_flash('error', 'Only active employees may participate in this event.');
            $this->redirect('/secret-santa');
        }

        $model = new SecretSantaParticipant();
        $existing = $model->findForUser((int) $event['id'], $userId);
        if ($existing) {
            $model->update((int) $existing['id'], ['opted_in' => 1, 'opted_in_at' => date('Y-m-d H:i:s'), 'opted_out_at' => null]);
        } else {
            $model->insert(['event_id' => $event['id'], 'user_id' => $userId]);
        }

        AuditService::log('secret_santa.opted_in', $userId, 'event', null, (string) $event['id']);
        set_flash('success', 'You have joined the Secret Santa event! Don\'t forget to fill in your gift preferences.');
        $this->redirect('/secret-santa');
    }

    public function optOut(): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) Auth::id();
        $event = (new SecretSantaEvent())->activeEvent();
        if (!$event || $event['status'] !== 'active') {
            $this->redirect('/secret-santa');
        }

        $model = new SecretSantaParticipant();
        $existing = $model->findForUser((int) $event['id'], $userId);
        if ($existing) {
            $model->update((int) $existing['id'], ['opted_in' => 0, 'opted_out_at' => date('Y-m-d H:i:s')]);
            AuditService::log('secret_santa.opted_out', $userId, 'event', null, (string) $event['id']);
        }

        set_flash('success', 'You have opted out of this Secret Santa event.');
        $this->redirect('/secret-santa');
    }

    public function updatePreferences(): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) Auth::id();

        (new SecretSantaPreference())->upsert($userId, [
            'things_i_like' => trim((string) $this->input('things_i_like', '')) ?: null,
            'things_i_dislike' => trim((string) $this->input('things_i_dislike', '')) ?: null,
            'favourite_categories' => trim((string) $this->input('favourite_categories', '')) ?: null,
            'favourite_colours' => trim((string) $this->input('favourite_colours', '')) ?: null,
            'preferred_brands' => trim((string) $this->input('preferred_brands', '')) ?: null,
            'wishlist' => trim((string) $this->input('wishlist', '')) ?: null,
            'budget_preference' => trim((string) $this->input('budget_preference', '')) ?: null,
            'additional_note' => trim((string) $this->input('additional_note', '')) ?: null,
        ]);

        set_flash('success', 'Your Secret Santa preferences have been saved.');
        $this->redirect('/secret-santa');
    }

    /**
     * Recipient's wishlist — visible ONLY to their assigned Secret Santa,
     * and only while the event is still active (access expires after).
     */
    public function recipientWishlist(): void
    {
        $this->requireLogin();
        $userId = (int) Auth::id();
        $event = (new SecretSantaEvent())->latestMatchedForUser($userId);
        if (!$event) {
            (new \App\Core\Router())->abort(403);
        }

        $recipient = (new SecretSantaAssignment())->recipientFor((int) $event['id'], $userId);
        if (!$recipient) {
            (new \App\Core\Router())->abort(403);
        }

        $prefs = (new SecretSantaPreference())->findForUser((int) $recipient['recipient_id']);

        $this->view('employee/secret_santa_wishlist', [
            'title' => 'Your Recipient\'s Wishlist',
            'recipient' => $recipient,
            'preferences' => $prefs,
        ]);
    }

    public function sendMessage(): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) Auth::id();
        $event = (new SecretSantaEvent())->latestMatchedForUser($userId);
        if (!$event || $event['status'] !== 'matched') {
            (new \App\Core\Router())->abort(403);
        }

        $recipient = (new SecretSantaAssignment())->recipientFor((int) $event['id'], $userId);
        if (!$recipient) {
            (new \App\Core\Router())->abort(403);
        }

        $message = trim((string) $this->input('message', ''));
        if ($message === '' || mb_strlen($message) > 1000) {
            set_flash('error', 'Message must not be empty and under 1000 characters.');
            $this->redirect('/secret-santa');
        }

        (new SecretSantaMessage())->send((int) $event['id'], (int) $recipient['assignment_id'], $userId, $message);

        NotificationService::notify((int) $recipient['recipient_id'], 'secret_santa_message', 'You have a new anonymous Secret Santa message!', null, '/secret-santa/inbox');

        set_flash('success', 'Message sent anonymously to your recipient.');
        $this->redirect('/secret-santa');
    }

    /**
     * Recipient's inbox — messages from their (unidentified) Secret Santa.
     */
    public function inbox(): void
    {
        $this->requireLogin();
        $userId = (int) Auth::id();
        $event = (new SecretSantaEvent())->latestMatchedForUser($userId);
        $messages = [];

        if ($event) {
            $assignmentId = (new SecretSantaAssignment())->assignmentIdAsRecipient((int) $event['id'], $userId);
            if ($assignmentId) {
                $messages = (new SecretSantaMessage())->forRecipient($assignmentId);
                (new SecretSantaMessage())->markRead($assignmentId);
            }
        }

        $this->view('employee/secret_santa_inbox', ['title' => 'Secret Santa Inbox', 'messages' => $messages]);
    }

    // =================================================================
    // Admin-facing
    // =================================================================

    public function adminIndex(): void
    {
        $this->requireLogin();
        $participantModel = new SecretSantaParticipant();
        $eventModel = new SecretSantaEvent();
        $events = $eventModel->allOrdered();
        $liveEvent = $eventModel->activeEvent();
        foreach ($events as &$event) {
            $event['participant_count'] = $participantModel->countForEvent((int) $event['id']);
        }
        unset($event);

        $this->view('admin/secret_santa_index', [
            'title' => 'Secret Santa Events',
            'events' => $events,
            'liveEventId' => $liveEvent ? (int) $liveEvent['id'] : null,
        ]);
    }

    /**
     * Who joined and their gift preferences, for Admin and Super Admin.
     * The santa/recipient mapping is intentionally NOT shown here — that
     * stays behind the Super Admin's password-protected Emergency Reveal.
     */
    public function adminParticipants(array $params): void
    {
        $this->requireLogin();
        $event = (new SecretSantaEvent())->find((int) $params['id']);
        if (!$event) {
            (new \App\Core\Router())->abort(404);
        }

        $isSuperAdmin = Auth::isSuperAdmin();
        $this->view('admin/secret_santa_participants', [
            'title' => 'Participants · ' . $event['name'],
            'event' => $event,
            'participants' => (new SecretSantaParticipant())->forEventWithDetails((int) $event['id']),
            // Fixed pairs reveal who gifts whom, so only the Super Admin sees them.
            'notJoined' => (new SecretSantaParticipant())->notJoined((int) $event['id']),
            'fixedPairs' => $isSuperAdmin ? (new \App\Models\SecretSantaFixedPair())->forEvent((int) $event['id']) : [],
            'currentPairs' => $isSuperAdmin ? (new SecretSantaAssignment())->pairMap((int) $event['id']) : [],
            'matchedUsers' => $isSuperAdmin ? (new SecretSantaAssignment())->matchedUsers((int) $event['id']) : [],
            'outsideMatching' => $isSuperAdmin ? (new SecretSantaAssignment())->activeUsersOutsideMatching((int) $event['id']) : [],
            'lastChange' => $isSuperAdmin && $event['status'] === 'matched' ? $this->describeChange((new SecretSantaService())->lastChange($event)) : null,
        ]);
    }

    /**
     * Opt every active employee who hasn't joined into the event, so the
     * admin doesn't have to wait for each person to press Join. People who
     * deliberately opted out are only added when the admin ticks the box.
     */
    public function adminOptInAll(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $event = $this->findEventOr404((int) $params['id']);
        $back = '/admin/secret-santa/' . $event['id'] . '/participants';
        if (!in_array($event['status'], ['draft', 'active', 'registration_closed'], true)) {
            set_flash('error', 'Employees can only be added before the matching is generated.');
            $this->redirect($back);
        }

        $model = new SecretSantaParticipant();
        $groups = $model->notJoined((int) $event['id']);
        $users = $groups['never_joined'];
        if ($this->input('include_opted_out') === '1') {
            $users = array_merge($users, $groups['opted_out']);
        }
        if ($users === []) {
            set_flash('success', $groups['opted_out']
                ? 'Only people who chose Opt Out are left. Tick "Also add ... who opted out" to add them too.'
                : 'Everyone is already in this event.');
            $this->redirect($back);
        }

        $ids = array_map(fn($u) => (int) $u['id'], $users);
        $added = $model->optInUsers((int) $event['id'], $ids);
        AuditService::log('secret_santa.opted_in_all', null, 'event', null, $event['id'] . ': ' . $added . ' employee(s)');
        NotificationService::notifyMany(
            $ids,
            'secret_santa_added',
            "You've been added to {$event['name']} 🎁",
            'Open Secret Santa to add your gift preferences. You can opt out there while registration is open.',
            '/secret-santa'
        );

        set_flash('success', "$added employee(s) added to {$event['name']}. They have been notified.");
        $this->redirect($back);
    }

    public function adminAddFixedPair(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $event = $this->findEventOr404((int) $params['id']);
        $back = '/admin/secret-santa/' . $event['id'] . '/participants#fixed-pairs';

        $santaId = (int) $this->input('santa_user_id', 0);
        $recipientId = (int) $this->input('recipient_user_id', 0);
        $joined = (new SecretSantaParticipant())->optedInUserIds((int) $event['id']);
        if (!in_array($santaId, $joined, true) || !in_array($recipientId, $joined, true)) {
            set_flash('error', 'Pick two people who have joined this event.');
            $this->redirect($back);
        }

        $error = (new \App\Models\SecretSantaFixedPair())->add((int) $event['id'], $santaId, $recipientId, Auth::id());
        if ($error !== null) {
            set_flash('error', $error);
            $this->redirect($back);
        }
        AuditService::log('secret_santa.fixed_pair_added', null, 'event', null, (string) $event['id']);
        set_flash('success', (new SecretSantaAssignment())->existsForEvent((int) $event['id'])
            ? 'Fixed pair saved. Matching is already done, so press "Redo matching" to apply it.'
            : 'Fixed pair saved. It will be used when you generate the matching.');
        $this->redirect($back);
    }

    public function adminRemoveFixedPair(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $event = $this->findEventOr404((int) $params['id']);
        (new \App\Models\SecretSantaFixedPair())->removeFromEvent((int) $params['pairId'], (int) $event['id']);
        AuditService::log('secret_santa.fixed_pair_removed', null, 'event', null, (string) $event['id']);
        set_flash('success', 'Fixed pair removed.');
        $this->redirect('/admin/secret-santa/' . $event['id'] . '/participants#fixed-pairs');
    }

    public function adminRegenerateMatching(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $event = $this->findEventOr404((int) $params['id']);
        $back = '/admin/secret-santa/' . $event['id'] . '/participants#fixed-pairs';
        if ($event['status'] !== 'matched') {
            set_flash('error', 'Only an event whose matching is done (and not yet completed) can be re-matched.');
            $this->redirect($back);
        }

        try {
            (new SecretSantaService())->regenerateMatching($event);
        } catch (\RuntimeException $e) {
            set_flash('error', $e->getMessage() . ' The previous matching was kept.');
            $this->redirect($back);
        }
        (new SecretSantaEvent())->update((int) $event['id'], ['matched_at' => date('Y-m-d H:i:s'), 'matched_by' => Auth::id()]);
        AuditService::log('secret_santa.matching_regenerated', null, 'event', null, (string) $event['id']);

        $participantIds = (new SecretSantaParticipant())->optedInUserIds((int) $event['id']);
        NotificationService::notifyMany($participantIds, 'secret_santa_matched', 'Secret Santa matching has been updated!', 'Open Secret Santa and press Reveal to see your recipient.', '/secret-santa');

        set_flash('success', 'Matching redone with the fixed pairs. Participants have to press Reveal again.');
        $this->redirect($back);
    }

    public function adminReplaceParticipant(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $event = $this->findEventOr404((int) $params['id']);
        $back = '/admin/secret-santa/' . $event['id'] . '/participants#replace-participant';
        if ($event['status'] !== 'matched') {
            set_flash('error', 'People can only be replaced after matching and before the event is completed.');
            $this->redirect($back);
        }

        $leavingId = (int) $this->input('leaving_user_id', 0);
        $replacementRaw = (string) $this->input('replacement_user_id', '');
        $replacementId = $replacementRaw === '' || $replacementRaw === 'none' ? null : (int) $replacementRaw;

        $userModel = new User();
        $leaving = $userModel->find($leavingId);
        try {
            $result = (new SecretSantaService())->replaceParticipant($event, $leavingId, $replacementId);
        } catch (\RuntimeException $e) {
            set_flash('error', $e->getMessage());
            $this->redirect($back);
        }

        $replacement = $replacementId ? $userModel->find($replacementId) : null;
        AuditService::log('secret_santa.participant_replaced', $leavingId, 'event', (string) $event['id'], $replacementId ? (string) $replacementId : 'removed');

        // The Santa of the person who left now has a different recipient.
        NotificationService::notify($result['changed_santa_id'], 'secret_santa_matched', 'Your Secret Santa recipient has changed', 'Open Secret Santa and press Reveal to see who you are gifting now.', '/secret-santa');
        if ($replacementId) {
            NotificationService::notify($replacementId, 'secret_santa_matched', "You're in {$event['name']}! 🎁", 'Open Secret Santa and press Reveal to see who you will be gifting.', '/secret-santa');
        }

        set_flash('success', $replacement
            ? "{$replacement['full_name']} has taken {$leaving['full_name']}'s place in the matching. Both people whose match changed have been notified to reveal again."
            : "{$leaving['full_name']} has been removed and their Santa now gifts their recipient instead. That Santa has been notified to reveal again.");
        $this->redirect($back);
    }

    public function adminUndoChange(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $event = $this->findEventOr404((int) $params['id']);
        $back = '/admin/secret-santa/' . $event['id'] . '/participants#replace-participant';
        if ($event['status'] !== 'matched') {
            set_flash('error', 'Changes can only be undone while the event is matched.');
            $this->redirect($back);
        }
        try {
            $change = (new SecretSantaService())->undoLastChange($event);
        } catch (\RuntimeException $e) {
            set_flash('error', $e->getMessage());
            $this->redirect($back);
        }
        $desc = $this->describeChange($change);
        AuditService::log('secret_santa.change_undone', null, 'event', (string) $event['id'], $desc['text']);
        foreach ($desc['notify'] as $uid) {
            NotificationService::notify($uid, 'secret_santa_matched', 'Your Secret Santa recipient has changed', 'Open Secret Santa and press Reveal to see who you are gifting now.', '/secret-santa');
        }
        set_flash('success', 'Undone: ' . $desc['text'] . '. The matching is back to how it was before that change.');
        $this->redirect($back);
    }

    public function adminSwapRecipients(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $event = $this->findEventOr404((int) $params['id']);
        $back = '/admin/secret-santa/' . $event['id'] . '/participants#replace-participant';
        if ($event['status'] !== 'matched') {
            set_flash('error', 'Recipients can only be swapped while the event is matched.');
            $this->redirect($back);
        }
        $a = (int) $this->input('santa_a', 0);
        $b = (int) $this->input('santa_b', 0);
        try {
            (new SecretSantaService())->swapRecipients($event, $a, $b);
        } catch (\RuntimeException $e) {
            set_flash('error', $e->getMessage());
            $this->redirect($back);
        }
        AuditService::log('secret_santa.recipients_swapped', null, 'event', (string) $event['id'], "$a<->$b");
        foreach ([$a, $b] as $uid) {
            NotificationService::notify($uid, 'secret_santa_matched', 'Your Secret Santa recipient has changed', 'Open Secret Santa and press Reveal to see who you are gifting now.', '/secret-santa');
        }
        $users = new User();
        set_flash('success', 'Recipients swapped between ' . ($users->find($a)['full_name'] ?? '?') . ' and ' . ($users->find($b)['full_name'] ?? '?') . '. Both have been asked to Reveal again.');
        $this->redirect($back);
    }

    /** Human-readable summary of a change-log row, plus who to notify on undo. */
    private function describeChange(?array $c): ?array
    {
        if (!$c) {
            return null;
        }
        $users = new User();
        $name = fn($id) => $id ? ($users->find((int) $id)['full_name'] ?? 'someone') : 'someone';
        $when = format_date($c['created_at'], 'd M, h:i A');
        switch ($c['action']) {
            case 'replace':
                $text = $name($c['leaving_user_id']) . ' was replaced by ' . $name($c['replacement_user_id']);
                $notify = [(int) $c['santa_user_id'], (int) $c['leaving_user_id']];
                break;
            case 'remove':
                $text = $name($c['leaving_user_id']) . ' was removed (' . $name($c['santa_user_id']) . ' was moved to ' . $name($c['recipient_user_id']) . ')';
                $notify = [(int) $c['santa_user_id'], (int) $c['leaving_user_id']];
                break;
            default:
                $text = 'Recipients of ' . $name($c['leaving_user_id']) . ' and ' . $name($c['replacement_user_id']) . ' were swapped';
                $notify = [(int) $c['leaving_user_id'], (int) $c['replacement_user_id']];
        }
        return ['text' => $text, 'when' => $when, 'notify' => array_values(array_unique(array_filter($notify)))];
    }

    private function findEventOr404(int $id): array
    {
        $event = (new SecretSantaEvent())->find($id);
        if (!$event) {
            (new \App\Core\Router())->abort(404);
        }
        return $event;
    }

    public function adminCreate(): void
    {
        $this->requireLogin();
        $this->view('admin/secret_santa_form', ['title' => 'Create Secret Santa Event', 'event' => null]);
    }

    public function adminStore(): void
    {
        $this->requireLogin();
        $this->verifyCsrf();

        $data = $this->collectEventInput();
        $errors = $this->validateEvent($data);
        if (!empty($errors)) {
            set_flash('error', implode(' ', $errors));
            $this->redirect('/admin/secret-santa/create');
        }

        $data['created_by'] = Auth::id();
        $id = (new SecretSantaEvent())->insert($data);
        AuditService::log('secret_santa.event_created', null, 'event', null, $data['name']);

        $notified = $this->maybeNotifyAllEmployees($data, (int) $id);
        set_flash('success', 'Secret Santa event created.' . ($notified ? ' Announcement email sent to all active employees.' : ''));
        $this->redirect('/admin/secret-santa');
    }

    public function adminEdit(array $params): void
    {
        $this->requireLogin();
        $event = (new SecretSantaEvent())->find((int) $params['id']);
        if (!$event) {
            (new \App\Core\Router())->abort(404);
        }
        $this->view('admin/secret_santa_form', ['title' => 'Edit Secret Santa Event', 'event' => $event]);
    }

    public function adminUpdate(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $model = new SecretSantaEvent();
        $event = $model->find((int) $params['id']);
        if (!$event) {
            (new \App\Core\Router())->abort(404);
        }
        if (in_array($event['status'], ['matched', 'completed'], true)) {
            set_flash('error', 'This event has already been matched and can no longer be edited.');
            $this->redirect('/admin/secret-santa');
        }

        $data = $this->collectEventInput();
        $errors = $this->validateEvent($data);
        if (!empty($errors)) {
            set_flash('error', implode(' ', $errors));
            $this->redirect('/admin/secret-santa/' . $event['id'] . '/edit');
        }

        $model->update((int) $event['id'], $data);
        AuditService::log('secret_santa.event_updated', null, 'event', $event['name'], $data['name']);

        $notified = $this->maybeNotifyAllEmployees($data, (int) $event['id']);
        set_flash('success', 'Event updated.' . ($notified ? ' Announcement email sent to all active employees.' : ''));
        $this->redirect('/admin/secret-santa');
    }

    /**
     * Admin-triggered, explicit-per-save announcement: ticking "Email all
     * employees" on the event form sends it immediately, only when the
     * event is (or is being set to) Active. It is never automatic on a
     * status change alone, so routine edits to an already-active event
     * (budget, rules, etc.) don't re-spam everyone unless the admin
     * deliberately ticks the box again.
     */
    private function maybeNotifyAllEmployees(array $data, int $eventId): bool
    {
        if ($this->input('notify_employees') !== '1' || $data['status'] !== 'active') {
            return false;
        }

        $event = $data;
        $event['id'] = $eventId;

        $activeUsers = (new User())->where('status', 'active');
        $userIds = array_map('intval', array_column($activeUsers, 'id'));
        if (empty($userIds)) {
            return false;
        }

        NotificationService::notifyMany(
            $userIds,
            'secret_santa_announcement',
            '🎁 ' . $event['name'] . ' is open — join now!',
            'Registration closes ' . format_date($event['registration_deadline']) . '.',
            '/secret-santa'
        );

        if (setting('email_notifications_enabled', true)) {
            $template = (new EmailTemplate())->findBySlug('secret_santa_announcement');
            if ($template && $template['is_active']) {
                $vars = [
                    'event_name' => $event['name'],
                    'registration_deadline' => format_date($event['registration_deadline']),
                    'gift_exchange_date' => format_date($event['gift_exchange_date']),
                    'budget' => '₹' . number_format((float) $event['min_budget']),
                    'login_url' => url('/login'),
                ];
                $rendered = (new EmailTemplate())->render($template, $vars);
                foreach ($activeUsers as $user) {
                    MailService::queue($user['official_email'], $rendered['subject'], $rendered['body_html'], 'secret_santa_announcement');
                }
            }
        }

        AuditService::log('secret_santa.announcement_sent', null, 'event', null, (string) $eventId);
        return true;
    }

    private function collectEventInput(): array
    {
        return [
            'name' => trim((string) $this->input('name', '')),
            'description' => trim((string) $this->input('description', '')) ?: null,
            'event_year' => (int) $this->input('event_year', date('Y')),
            'registration_deadline' => $this->input('registration_deadline', ''),
            'gift_exchange_date' => $this->input('gift_exchange_date', ''),
            'min_budget' => (float) $this->input('min_budget', 0),
            'rules' => trim((string) $this->input('rules', '')) ?: null,
            'allow_inactive_employees' => $this->input('allow_inactive_employees') === '1' ? 1 : 0,
            'avoid_previous_year_pairing' => $this->input('avoid_previous_year_pairing', '1') === '1' ? 1 : 0,
            'status' => $this->input('status', 'draft'),
        ];
    }

    private function validateEvent(array $data): array
    {
        $errors = [];
        if ($data['name'] === '') {
            $errors[] = 'Event name is required.';
        }
        if (!$data['registration_deadline'] || !$data['gift_exchange_date']) {
            $errors[] = 'Registration deadline and gift exchange date are required.';
        } elseif (strtotime($data['registration_deadline']) > strtotime($data['gift_exchange_date'])) {
            $errors[] = 'Registration deadline must be before the gift exchange date.';
        }
        return $errors;
    }

    public function adminCloseRegistration(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $model = new SecretSantaEvent();
        $event = $model->find((int) $params['id']);
        if ($event && $event['status'] === 'active') {
            $model->update((int) $event['id'], ['status' => 'registration_closed']);
            AuditService::log('secret_santa.registration_closed', null, 'event', null, (string) $event['id']);
        }
        set_flash('success', 'Registration closed.');
        $this->redirect('/admin/secret-santa');
    }

    public function adminGenerateMatching(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $model = new SecretSantaEvent();
        $event = $model->find((int) $params['id']);
        if (!$event) {
            (new \App\Core\Router())->abort(404);
        }

        try {
            (new SecretSantaService())->generateMatching($event);
            $model->update((int) $event['id'], ['status' => 'matched', 'matched_at' => date('Y-m-d H:i:s'), 'matched_by' => Auth::id()]);
            AuditService::log('secret_santa.matching_generated', null, 'event', null, (string) $event['id']);

            $participantIds = (new SecretSantaParticipant())->optedInUserIds((int) $event['id']);
            NotificationService::notifyMany($participantIds, 'secret_santa_matched', 'Secret Santa matching is ready!', 'Log in to see your recipient.', '/secret-santa');

            set_flash('success', 'Matching generated and locked successfully.');
        } catch (\RuntimeException $e) {
            set_flash('error', $e->getMessage());
        }

        $this->redirect('/admin/secret-santa');
    }

    /**
     * Permanently removes an event and (via ON DELETE CASCADE) everything
     * tied to it: participants, assignments and messages. Available for
     * any status, since a stray draft/test event or a mistaken duplicate
     * needs a way out, not just super-admin cleanup. Gift preferences are
     * per-user, not per-event, so they're unaffected.
     */
    public function adminDelete(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $model = new SecretSantaEvent();
        $event = $model->find((int) $params['id']);
        if (!$event) {
            (new \App\Core\Router())->abort(404);
        }

        $model->delete((int) $event['id']);
        AuditService::log('secret_santa.event_deleted', null, 'event', $event['name'], null);

        set_flash('success', 'Event deleted.');
        $this->redirect('/admin/secret-santa');
    }

    /**
     * Emergency reveal of the FULL mapping. Deliberately not exposed by
     * default: requires re-authentication (password) on this same request,
     * shows an explicit warning in the UI, and is fully audit logged.
     */
    public function adminEmergencyRevealForm(array $params): void
    {
        $this->requireLogin();
        $event = (new SecretSantaEvent())->find((int) $params['id']);
        if (!$event) {
            (new \App\Core\Router())->abort(404);
        }
        $this->view('admin/secret_santa_reveal', ['title' => 'Emergency Reveal', 'event' => $event]);
    }

    public function adminEmergencyReveal(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $event = (new SecretSantaEvent())->find((int) $params['id']);
        if (!$event) {
            (new \App\Core\Router())->abort(404);
        }

        $password = (string) $this->input('password', '');
        $currentUser = (new User())->find((int) Auth::id());
        if (!password_verify($password, $currentUser['password_hash'])) {
            set_flash('error', 'Re-authentication failed. Incorrect password.');
            $this->redirect('/admin/secret-santa/' . $event['id'] . '/reveal');
        }

        $mapping = (new SecretSantaAssignment())->fullMappingForEvent((int) $event['id']);
        (new SecretSantaAssignment())->markRevealed((int) $event['id'], (int) Auth::id());
        AuditService::log('secret_santa.emergency_reveal', null, 'event', null, (string) $event['id']);

        $this->view('admin/secret_santa_reveal_result', [
            'title' => 'Secret Santa Mapping (Emergency Reveal)',
            'event' => $event,
            'mapping' => $mapping,
        ]);
    }
}
