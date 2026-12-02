-- Idempotent migration: Repair legacy CP1252/CP437 double-encoded UTF-8 strings (mojibake)
-- Safe to run multiple times (strictly replaces garbled sequences with valid UTF-8 characters).
SET NAMES utf8mb4;

-- 1. barangays.barangay_name (EgaÃ±a -> Egaña)
UPDATE barangays
SET barangay_name = REPLACE(barangay_name, 'Ã±', 'ñ')
WHERE barangay_name LIKE '%Ã±%';

-- 2. bookmarks.note
UPDATE bookmarks
SET note = REPLACE(REPLACE(REPLACE(REPLACE(note, '├óÔé¼ÔÇØ', '—'), '├óÔé¼ÔÇ£', '–'), 'â€”', '—'), 'â€“', '–')
WHERE note LIKE '%â€%' OR note LIKE '%├ó%';

-- 3. landlord_permits.issuing_office
UPDATE landlord_permits
SET issuing_office = REPLACE(REPLACE(REPLACE(REPLACE(issuing_office, '├óÔé¼ÔÇØ', '—'), '├óÔé¼ÔÇ£', '–'), 'â€”', '—'), 'â€“', '–')
WHERE issuing_office LIKE '%â€%' OR issuing_office LIKE '%├ó%';

-- 4. properties text columns (nearest_school, water_notes, electricity_notes, visitor_policy, viewing_hours, description, house_rules, nearest_landmark)
UPDATE properties
SET nearest_school = REPLACE(REPLACE(REPLACE(REPLACE(nearest_school, '├óÔé¼ÔÇØ', '—'), '├óÔé¼ÔÇ£', '–'), 'â€”', '—'), 'â€“', '–')
WHERE nearest_school LIKE '%â€%' OR nearest_school LIKE '%├ó%';

UPDATE properties
SET water_notes = REPLACE(REPLACE(REPLACE(water_notes, 'Â·', '·'), 'â€“', '–'), 'â€”', '—')
WHERE water_notes LIKE '%Â·%' OR water_notes LIKE '%â€%';

UPDATE properties
SET electricity_notes = REPLACE(REPLACE(REPLACE(electricity_notes, 'Â·', '·'), 'â€“', '–'), 'â€”', '—')
WHERE electricity_notes LIKE '%Â·%' OR electricity_notes LIKE '%â€%';

UPDATE properties
SET visitor_policy = REPLACE(REPLACE(REPLACE(REPLACE(visitor_policy, '├óÔé¼ÔÇØ', '—'), '├óÔé¼ÔÇ£', '–'), 'â€”', '—'), 'â€“', '–')
WHERE visitor_policy LIKE '%â€%' OR visitor_policy LIKE '%├ó%';

UPDATE properties
SET viewing_hours = REPLACE(REPLACE(REPLACE(REPLACE(viewing_hours, '├óÔé¼ÔÇØ', '—'), '├óÔé¼ÔÇ£', '–'), 'â€”', '—'), 'â€“', '–')
WHERE viewing_hours LIKE '%â€%' OR viewing_hours LIKE '%├ó%';

-- 5. room_images.caption
UPDATE room_images
SET caption = REPLACE(REPLACE(REPLACE(REPLACE(caption, '├óÔé¼ÔÇØ', '—'), '├óÔé¼ÔÇ£', '–'), 'â€”', '—'), 'â€“', '–')
WHERE caption LIKE '%â€%' OR caption LIKE '%├ó%';
