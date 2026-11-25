-- Run against the existing application database. Safe to repeat.
-- Retain historical values and columns for compatibility; neither is an approval policy.
-- Only defaults change. No petition, student, or approval records are updated.
ALTER TABLE subject_offerings ALTER COLUMN min_petitioners SET DEFAULT 1;
ALTER TABLE petition_groups ALTER COLUMN min_petitioners SET DEFAULT 1;
