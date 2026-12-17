-- Employees already marked Resigned or Terminated lose portal access, the
-- same way the admin edit form now does it on save.
UPDATE users u
INNER JOIN employee_profiles ep ON ep.user_id = u.id
SET u.status = 'inactive'
WHERE ep.employment_status IN ('resigned', 'terminated')
  AND u.is_super_admin = 0
  AND u.status <> 'inactive';
