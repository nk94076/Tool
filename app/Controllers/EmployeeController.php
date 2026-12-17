<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Auth;
use App\Models\User;
use App\Models\EmployeeProfile;
use App\Models\Department;
use App\Models\Designation;
use App\Services\AuditService;
use App\Services\NotificationService;
use App\Services\MailService;
use App\Models\EmailTemplate;

final class EmployeeController extends Controller
{
    /**
     * Employee directory: every logged-in user can browse, but only
     * safe/public fields (photo, name, designation, department) are
     * returned — never address, emergency contact, DOB, etc.
     */
    public function directory(): void
    {
        $this->requireLogin();
        $filters = [
            'q' => trim((string) $this->input('q', '')),
            'department_id' => (int) $this->input('department_id', 0) ?: null,
            'designation_id' => (int) $this->input('designation_id', 0) ?: null,
            'joining_year' => (int) $this->input('joining_year', 0) ?: null,
            'birthday_month' => (int) $this->input('birthday_month', 0) ?: null,
            'status' => $this->input('status', '') ?: null,
            'sort' => in_array($this->input('sort', ''), ['name_asc', 'name_desc', 'department', 'designation'], true)
                ? $this->input('sort', '')
                : 'name_asc',
        ];
        $page = max(1, (int) $this->input('page', 1));

        $result = (new User())->search($filters, $page, 24);

        $this->view('employee/directory', [
            'title' => 'Employee Directory',
            'employees' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'perPage' => 24,
            'filters' => $filters,
            'departments' => (new Department())->activeList(),
            'designations' => (new Designation())->activeList(),
        ]);
    }

    /**
     * Admin-facing: list of all employees for management (fuller detail than directory).
     */
    public function adminIndex(): void
    {
        $this->requireLogin();
        $filters = [
            'q' => trim((string) $this->input('q', '')),
            'department_id' => (int) $this->input('department_id', 0) ?: null,
            'status' => $this->input('status', '') ?: null,
        ];
        $page = max(1, (int) $this->input('page', 1));
        $userModel = new User();
        $result = $userModel->search($filters, $page, 25);

        $this->view('admin/employees_index', [
            'title' => 'Manage Employees',
            'employees' => $result['rows'],
            'total' => $result['total'],
            'page' => $page,
            'perPage' => 25,
            'filters' => $filters,
            'departments' => (new Department())->activeList(),
            'counts' => $userModel->counts(),
        ]);
    }

    public function adminCreate(): void
    {
        $this->requireLogin();
        $this->view('admin/employee_create', ['title' => 'Add Employee']);
    }

    /**
     * Admin-created accounts skip both the company-domain restriction that
     * public signup enforces and the signup OTP step: the admin is vouching
     * for the person and hands them the email + password directly, which
     * covers people who don't have an Adhook mailbox.
     */
    public function adminStore(): void
    {
        $this->requireLogin();
        $this->verifyCsrf();

        $fullName = trim((string) $this->input('full_name', ''));
        $email = mb_strtolower(trim((string) $this->input('email', '')));
        $password = (string) $this->input('password', '');
        \App\Core\Session::set('_old', ['full_name' => $fullName, 'email' => $email]);

        $error = null;
        if ($fullName === '' || $email === '' || $password === '') {
            $error = 'Name, email and password are all required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters.';
        } elseif ((new User())->findByEmail($email)) {
            $error = 'An account with this email already exists.';
        }
        if ($error !== null) {
            set_flash('error', $error);
            $this->redirect('/admin/employees/create');
        }

        $userId = (new User())->insert([
            'full_name' => $fullName,
            'official_email' => $email,
            'password_hash' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
            'status' => 'active',
            'email_verified_at' => date('Y-m-d H:i:s'),
        ]);
        (new EmployeeProfile())->createForUser($userId);
        AuditService::log('employee.created_by_admin', $userId, 'official_email', null, $email);

        \App\Core\Session::set('_old', []);
        set_flash('success', "Account created. {$fullName} can now log in at " . url('/login') . " with {$email} and the password you set.");
        $this->redirect('/admin/employees/' . $userId);
    }

    public function adminShow(array $params): void
    {
        $this->requireLogin();
        $userId = (int) $params['id'];
        $user = (new User())->find($userId);
        if (!$user) {
            (new \App\Core\Router())->abort(404);
        }
        $profile = (new EmployeeProfile())->withUser($userId);

        $this->view('admin/employee_show', [
            'title' => $user['full_name'],
            'user' => $user,
            'profile' => $profile,
        ]);
    }

    public function adminEdit(array $params): void
    {
        $this->requireLogin();
        $userId = (int) $params['id'];
        $user = (new User())->find($userId);
        if (!$user) {
            (new \App\Core\Router())->abort(404);
        }
        $this->guardLockedEditing($user);

        $profile = (new EmployeeProfile())->findByUser($userId);
        $this->view('admin/employee_edit', [
            'title' => 'Edit ' . $user['full_name'],
            'user' => $user,
            'profile' => $profile,
            'departments' => (new Department())->activeList(),
            'designations' => (new Designation())->activeList(),
            'managers' => (new User())->managerOptions($userId),
        ]);
    }

    /**
     * A locked profile can only be edited by the Super Admin. Admin/Manager
     * are blocked even if they hold employees.edit, unless the Super Admin
     * has unlocked that specific profile.
     */
    private function guardLockedEditing(array $user): void
    {
        if ((int) $user['is_super_admin'] === 1 && Auth::id() !== (int) $user['id']) {
            set_flash('error', 'The Super Admin account cannot be modified.');
            $this->redirect('/admin/employees');
        }
        $profile = (new EmployeeProfile())->findByUser((int) $user['id']);
        $locked = $profile && (bool) $profile['is_locked'];
        $unlocked = (bool) $user['profile_unlocked'];
        if ($locked && !$unlocked && !Auth::isSuperAdmin()) {
            set_flash('error', 'This profile is locked. Only the Super Admin can edit it (or must unlock it first).');
            $this->redirect('/admin/employees/' . $user['id']);
        }
    }

    public function adminUpdate(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) $params['id'];
        $userModel = new User();
        $user = $userModel->find($userId);
        if (!$user) {
            (new \App\Core\Router())->abort(404);
        }
        $this->guardLockedEditing($user);

        $profileModel = new EmployeeProfile();
        $profile = $profileModel->findByUser($userId);

        $fields = [
            'date_of_birth', 'gender', 'mobile_number', 'personal_email', 'current_address',
            'emergency_contact_name', 'emergency_contact_number', 'employee_code', 'date_of_joining',
            'department_id', 'designation_id', 'reporting_manager_id', 'employment_type', 'work_location',
            'employment_status',
        ];
        $newData = [];
        foreach ($fields as $field) {
            $value = trim((string) $this->input($field, ''));
            $newData[$field] = $value === '' ? null : $value;
        }
        foreach (['department_id', 'designation_id', 'reporting_manager_id'] as $intField) {
            if ($newData[$intField] !== null) {
                $newData[$intField] = (int) $newData[$intField];
            }
        }

        if ($newData['reporting_manager_id'] !== null && !$this->isValidManager($newData['reporting_manager_id'], $userId)) {
            set_flash('error', 'Please choose a valid reporting manager.');
            $this->redirect('/admin/employees/' . $userId . '/edit');
        }

        // Field-level audit trail: log only what actually changed.
        foreach ($newData as $field => $newValue) {
            $oldValue = $profile[$field] ?? null;
            if ((string) $oldValue !== (string) $newValue) {
                AuditService::log('employee_profile.field_changed', $userId, $field, $oldValue, $newValue);
            }
        }

        $profileModel->update((int) $profile['id'], $newData);
        $this->syncAccessWithEmployment($user, $profile['employment_status'] ?? null, $newData['employment_status']);

        $fullName = trim((string) $this->input('full_name', $user['full_name']));
        if ($fullName !== $user['full_name']) {
            AuditService::log('user.field_changed', $userId, 'full_name', $user['full_name'], $fullName);
            $userModel->update($userId, ['full_name' => $fullName]);
        }

        set_flash('success', 'Employee updated successfully.');
        $this->redirect('/admin/employees/' . $userId);
    }

    // ---------------------------------------------------------------
    // Lock / Unlock (Super Admin only — enforced via route middleware)
    // ---------------------------------------------------------------
    public function unlock(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) $params['id'];
        $userModel = new User();
        $user = $userModel->find($userId);
        if (!$user) {
            (new \App\Core\Router())->abort(404);
        }

        $userModel->update($userId, ['profile_unlocked' => 1]);
        AuditService::log('profile.unlocked', $userId);

        NotificationService::notify($userId, 'profile_unlock', 'Your profile has been unlocked', 'You may now edit and resubmit your profile.', '/profile/edit');

        $template = (new EmailTemplate())->findBySlug('profile_unlock');
        if ($template && $template['is_active'] && setting('email_notifications_enabled', true)) {
            $rendered = (new EmailTemplate())->render($template, ['employee_name' => $user['full_name']]);
            MailService::queue($user['official_email'], $rendered['subject'], $rendered['body_html'], 'profile_unlock');
        }

        set_flash('success', 'Profile unlocked. The employee can now edit and resubmit.');
        $this->redirect('/admin/employees/' . $userId);
    }

    public function lock(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) $params['id'];
        $userModel = new User();
        $user = $userModel->find($userId);
        if (!$user) {
            (new \App\Core\Router())->abort(404);
        }

        $profileModel = new EmployeeProfile();
        $profile = $profileModel->findByUser($userId);
        if ($profile) {
            $profileModel->update((int) $profile['id'], ['is_locked' => 1]);
        }
        $userModel->update($userId, ['profile_unlocked' => 0, 'profile_status' => 'submitted_locked']);
        AuditService::log('profile.locked', $userId);

        set_flash('success', 'Profile locked.');
        $this->redirect('/admin/employees/' . $userId);
    }

    public function activate(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) $params['id'];
        $this->guardSuperAdminAccount($userId, 'activated');
        $profile = (new EmployeeProfile())->findByUser($userId);
        if (User::employmentEnded($profile['employment_status'] ?? null)) {
            set_flash('error', 'This employee is marked as ' . ucfirst((string) $profile['employment_status']) . '. Change the Employment Status in Edit first.');
            $this->redirect('/admin/employees/' . $userId);
        }
        (new User())->update($userId, ['status' => 'active']);
        AuditService::log('user.activated', $userId);
        set_flash('success', 'Employee activated.');
        $this->redirect('/admin/employees/' . $userId);
    }

    public function deactivate(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) $params['id'];
        $this->guardSuperAdminAccount($userId, 'deactivated');
        (new User())->update($userId, ['status' => 'inactive']);
        AuditService::log('user.deactivated', $userId);
        set_flash('success', 'Employee deactivated.');
        $this->redirect('/admin/employees/' . $userId);
    }

    public function lockAccount(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) $params['id'];
        $this->guardSuperAdminAccount($userId, 'locked');
        (new User())->update($userId, ['status' => 'locked']);
        AuditService::log('user.locked', $userId);
        set_flash('success', 'Employee account locked.');
        $this->redirect('/admin/employees/' . $userId);
    }

    public function delete(array $params): void
    {
        $this->requireLogin();
        $this->verifyCsrf();
        $userId = (int) $params['id'];
        $this->guardSuperAdminAccount($userId, 'deleted');

        // Soft delete: preserves audit trail integrity.
        (new User())->update($userId, ['status' => 'inactive', 'deleted_at' => date('Y-m-d H:i:s')]);
        AuditService::log('user.deleted', $userId);

        set_flash('success', 'Employee deleted.');
        $this->redirect('/admin/employees');
    }

    private function guardSuperAdminAccount(int $userId, string $action): void
    {
        $user = (new User())->find($userId);
        if (!$user) {
            (new \App\Core\Router())->abort(404);
        }
        if ((int) $user['is_super_admin'] === 1) {
            set_flash('error', "The Super Admin account cannot be $action.");
            $this->redirect('/admin/employees/' . $userId);
        }
    }

    private function isValidManager(int $managerId, int $userId): bool
    {
        if ($managerId === $userId) {
            return false;
        }
        $manager = (new User())->find($managerId);
        return $manager !== null && $manager['status'] === 'active';
    }

    /**
     * Resigned or terminated employees lose portal access straight away
     * (Auth re-checks status on every request, so open sessions end too).
     * Moving them back to Active or On Leave restores access, but only when
     * the account was closed by this rule, not by a separate deactivation.
     */
    private function syncAccessWithEmployment(array $user, ?string $oldStatus, ?string $newStatus): void
    {
        if ((int) $user['is_super_admin'] === 1 || $user['deleted_at'] !== null) {
            return;
        }
        $userId = (int) $user['id'];
        $wasEnded = User::employmentEnded($oldStatus);
        $isEnded = User::employmentEnded($newStatus);

        if ($isEnded && $user['status'] !== 'inactive') {
            (new User())->update($userId, ['status' => 'inactive']);
            AuditService::log('user.access_closed_employment_ended', $userId, 'status', $user['status'], 'inactive');
        } elseif ($wasEnded && !$isEnded && $user['status'] === 'inactive') {
            (new User())->update($userId, ['status' => 'active']);
            AuditService::log('user.access_restored_employment_resumed', $userId, 'status', 'inactive', 'active');
        }
    }
}
