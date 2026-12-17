-- Adds a "Log in & Join Secret Santa" button (with the portal login URL)
-- to the Secret Santa announcement email. Appended, so any wording an
-- admin changed in Email Templates is kept; skipped if already present.
UPDATE email_templates
SET body_html = CONCAT(body_html, '<table role="presentation" cellpadding="0" cellspacing="0" align="center" style="margin:24px auto 4px;"><tr><td align="center" bgcolor="#5b3df6" style="border-radius:10px;background:#5b3df6;"><a href="{{login_url}}" target="_blank" style="display:inline-block;padding:12px 30px;font-family:Segoe UI,Helvetica,Arial,sans-serif;font-size:15px;font-weight:700;color:#ffffff;text-decoration:none;border-radius:10px;">Log in &amp; Join Secret Santa</a></td></tr></table><p style="margin:10px 0 0;text-align:center;font-size:12px;color:#6b7280;">Button not working? Open <a href="{{login_url}}" style="color:#5b3df6;">{{login_url}}</a></p>')
WHERE slug = 'secret_santa_announcement' AND body_html NOT LIKE '%{{login_url}}%';
