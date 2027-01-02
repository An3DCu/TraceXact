-- This marks who was removed from the staff. Only such an account can come back. The shop never
-- checks who owns an email. Anyone could have registered any other customer's account.
ALTER TABLE users ADD COLUMN was_staff BOOLEAN NOT NULL DEFAULT FALSE AFTER role;
