-- When the employee themselves pressed "Reveal my Secret Santa" on their
-- page. Kept separate from revealed_at/revealed_by, which record the
-- Super Admin's password-protected emergency reveal of the whole mapping.
ALTER TABLE secret_santa_assignments ADD COLUMN santa_revealed_at DATETIME NULL AFTER recipient_user_id;
