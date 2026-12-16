-- Secret Santa events now use a single Budget amount (min_budget column,
-- reused as-is) instead of a min/max range — simpler for admins to set
-- and for employees to read, and it was never actually enforced as a
-- real upper limit anywhere beyond the form itself.
ALTER TABLE secret_santa_events DROP COLUMN max_budget;

DELETE FROM system_settings WHERE setting_key = 'default_secret_santa_max_budget';

UPDATE email_templates SET body_html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#f6f4ff;background:linear-gradient(135deg,#f6f4ff 0%,#eafaf7 100%);border-radius:14px;"><tr><td align="center" style="padding:30px 20px 26px;"><div style="font-size:38px;line-height:1;margin:0 0 12px;">&#127873;&nbsp;&nbsp;&#127876;&nbsp;&nbsp;&#10024;</div><p style="margin:0 0 6px;color:#6b7280;font-size:13.5px;font-family:''Segoe UI'',Helvetica,Arial,sans-serif;">This year''s Secret Santa is officially open:</p><p style="margin:0;color:#5b3df6;font-size:23px;font-weight:800;font-family:''Segoe UI'',Helvetica,Arial,sans-serif;">{{event_name}}</p></td></tr></table><p style="margin:20px 0 0;">Registration closes <strong>{{registration_deadline}}</strong> and gifts are exchanged on <strong>{{gift_exchange_date}}</strong>. Budget: <strong>{{budget}}</strong>.</p><p style="margin:10px 0 0;">Log in to the portal and join before the deadline &mdash; don''t miss out on the fun!</p>' WHERE slug = 'secret_santa_announcement';
