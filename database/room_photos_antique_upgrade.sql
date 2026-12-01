-- ============================================================================
-- DAYON ROOM PHOTOS & EXPANDED ANTIQUE BOARDING HOUSES / APARTMENTS UPGRADE
-- Additive & idempotent: safe to run multiple times on MariaDB 10.4+ (XAMPP).
-- ============================================================================

USE dayon_db;

-- 1. Add optional per-room description & room_images table
ALTER TABLE rooms
    ADD COLUMN IF NOT EXISTS description VARCHAR(500) NULL AFTER monthly_rate_per_bed;

CREATE TABLE IF NOT EXISTS room_images (
    room_image_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    room_id BIGINT UNSIGNED NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    caption VARCHAR(120) NULL,
    is_primary TINYINT(1) NOT NULL DEFAULT 0,
    uploaded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_room_images_room (room_id, is_primary, room_image_id),
    CONSTRAINT fk_room_image_room FOREIGN KEY (room_id) REFERENCES rooms(room_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 2. Refresh vw_room_vacancy to expose optional room description (backward-compatible)
CREATE OR REPLACE VIEW vw_room_vacancy AS
SELECT
    r.room_id,
    r.property_id,
    r.room_number,
    r.floor_number,
    r.room_type,
    r.max_capacity,
    r.monthly_rate_per_bed,
    r.description,
    r.is_active,
    COUNT(l.lease_id) AS occupied_beds,
    (r.max_capacity - COUNT(l.lease_id)) AS available_beds,
    CASE
        WHEN r.is_active = 0 THEN 'inactive'
        WHEN (r.max_capacity - COUNT(l.lease_id)) <= 0 THEN 'full'
        WHEN (r.max_capacity - COUNT(l.lease_id)) = 1 THEN 'few_slots_left'
        ELSE 'available'
    END AS vacancy_status
FROM rooms r
LEFT JOIN leases l
    ON l.room_id = r.room_id
   AND l.lease_status = 'active'
GROUP BY
    r.room_id,
    r.property_id,
    r.room_number,
    r.floor_number,
    r.room_type,
    r.max_capacity,
    r.monthly_rate_per_bed,
    r.description,
    r.is_active;

-- 3. Seed additional verified Antique boarding houses & apartments across Tibiao,
--    San Jose (ACC), Belison, and Patnongon so every Antique campus/town has nearby listings
SET @verified_landlord = COALESCE(
    (SELECT landlord_id FROM landlord_profiles WHERE landlord_id = 2 AND verification_status = 'verified' LIMIT 1),
    (SELECT landlord_id FROM landlord_profiles WHERE verification_status = 'verified' ORDER BY landlord_id LIMIT 1)
);
SET @admin_approver = COALESCE(
    (SELECT u.user_id FROM users u JOIN roles r USING (role_id) WHERE r.role_name = 'admin' ORDER BY u.user_id LIMIT 1),
    1
);

SET @brgy_tibiao = (
    SELECT b.barangay_id FROM barangays b JOIN municipalities m USING (municipality_id)
    WHERE m.municipality_name = 'Tibiao' AND m.province_name = 'Antique' ORDER BY b.barangay_id LIMIT 1
);
SET @brgy_sj2 = (
    SELECT b.barangay_id FROM barangays b JOIN municipalities m USING (municipality_id)
    WHERE m.municipality_name = 'San Jose de Buenavista' AND b.barangay_name = 'Barangay 2' LIMIT 1
);
SET @brgy_belison = (
    SELECT b.barangay_id FROM barangays b JOIN municipalities m USING (municipality_id)
    WHERE m.municipality_name = 'Belison' AND m.province_name = 'Antique' ORDER BY b.barangay_id LIMIT 1
);
SET @brgy_patnongon = (
    SELECT b.barangay_id FROM barangays b JOIN municipalities m USING (municipality_id)
    WHERE m.municipality_name = 'Patnongon' AND m.province_name = 'Antique' ORDER BY b.barangay_id LIMIT 1
);

-- 3A. Tario-Lim View Boarding House (Tibiao — near UA Tario-Lim Campus)
INSERT INTO properties (
    landlord_id, barangay_id, property_name, property_type, description, street_address,
    nearest_school, nearest_landmark, latitude, longitude, distance_to_campus_m,
    gender_policy, curfew_time, no_curfew, house_rules,
    water_billing, water_notes, electricity_billing, electricity_notes, wifi_policy, wifi_notes,
    furnishing_status, deposit_terms, minimum_stay, payment_methods,
    cooking_policy, visitor_policy, contact_person, contact_phone, viewing_hours,
    approval_status, approved_by, approved_at, is_featured
)
SELECT
    @verified_landlord, @brgy_tibiao,
    'Tario-Lim View Boarding House', 'boarding_house',
    'Breezy two-storey student boarding house steps from UA Tario-Lim Memorial Campus in Poblacion, Tibiao. Quiet study veranda, reliable water tank, and fiber Wi-Fi.',
    'National Highway, Poblacion, Tibiao',
    'University of Antique – Tario-Lim Campus (Tibiao)',
    '180 m from UA Tario-Lim Gate & Tibiao Public Market',
    11.2928000, 122.0372000, 180,
    'all', '22:00:00', 0, 'Observe quiet hours after 10:00 PM. Keep common kitchen clean after use.',
    'included', 'Included in rent with overhead reserve tank',
    'submetered', 'ANTECO room sub-meter',
    'free', 'Fiber Wi-Fi on both floors',
    'semi_furnished', '1 month advance, 1 month deposit', '1 semester (5 months)', 'Cash,GCash',
    'Shared student kitchen with LPG stove and rice cooker area',
    'Daytime visitors in lounge until 8:00 PM',
    'Mila Santos', '09000000102', 'Mon–Sat, 8:00 AM – 6:00 PM',
    'approved', @admin_approver, CURRENT_TIMESTAMP, 1
WHERE @verified_landlord IS NOT NULL AND @brgy_tibiao IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM properties WHERE property_name = 'Tario-Lim View Boarding House');

SET @prop_tib_bh = (SELECT property_id FROM properties WHERE property_name = 'Tario-Lim View Boarding House' LIMIT 1);
INSERT INTO property_images (property_id, image_path, caption, is_primary)
SELECT @prop_tib_bh, 'assets/images/antique-bg-boarding.jpg', 'Tibiao Boarding House Exterior', 1
WHERE @prop_tib_bh IS NOT NULL AND NOT EXISTS (SELECT 1 FROM property_images WHERE property_id = @prop_tib_bh AND is_primary = 1);
INSERT INTO property_images (property_id, image_path, caption, is_primary)
SELECT @prop_tib_bh, 'assets/images/san-jose-reading.webp', 'Quiet Study Corner', 0
WHERE @prop_tib_bh IS NOT NULL AND NOT EXISTS (SELECT 1 FROM property_images WHERE property_id = @prop_tib_bh AND image_path = 'assets/images/san-jose-reading.webp');
INSERT IGNORE INTO property_amenities (property_id, amenity_id)
SELECT @prop_tib_bh, amenity_id FROM amenities
WHERE amenity_name IN ('Free Wi-Fi','Shared Kitchen / Cooking Area','Backup Water Tank','Gated / Fenced Compound','Clothes Drying Area')
  AND @prop_tib_bh IS NOT NULL;
INSERT INTO rooms (property_id, room_number, floor_number, room_type, max_capacity, monthly_rate_per_bed, description)
SELECT @prop_tib_bh, 'TL-101', 1, 'shared', 4, 1750.00, 'Bright ground-floor 4-bed student room with personal lockers, electric fan, and wide jalousie windows.'
WHERE @prop_tib_bh IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rooms WHERE property_id = @prop_tib_bh AND room_number = 'TL-101');
INSERT INTO rooms (property_id, room_number, floor_number, room_type, max_capacity, monthly_rate_per_bed, description)
SELECT @prop_tib_bh, 'TL-201', 2, 'solo', 1, 3100.00, 'Private second-floor solo study room with foam bed, study desk, and cool breeze.'
WHERE @prop_tib_bh IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rooms WHERE property_id = @prop_tib_bh AND room_number = 'TL-201');

-- 3B. Tibiao Coastal Student Apartments (Tibiao — near UA Tario-Lim Campus)
INSERT INTO properties (
    landlord_id, barangay_id, property_name, property_type, description, street_address,
    nearest_school, nearest_landmark, latitude, longitude, distance_to_campus_m,
    gender_policy, curfew_time, no_curfew, house_rules,
    water_billing, water_notes, electricity_billing, electricity_notes, wifi_policy, wifi_notes,
    furnishing_status, deposit_terms, minimum_stay, payment_methods,
    cooking_policy, visitor_policy, contact_person, contact_phone, viewing_hours,
    approval_status, approved_by, approved_at, is_featured
)
SELECT
    @verified_landlord, @brgy_tibiao,
    'Tibiao Coastal Student Apartments', 'apartment',
    'Clean concrete studio apartments 4 minutes on foot from UA Tario-Lim Campus. Each unit includes a private CR, kitchen sink counter, and dedicated ANTECO meter.',
    'Poblacion Coastal Rd., Tibiao',
    'University of Antique – Tario-Lim Campus (Tibiao)',
    '310 m from UA Tario-Lim Campus & Tibiao Plaza',
    11.2912000, 122.0365000, 310,
    'all', NULL, 1, 'Respect quiet study hours at night. Covered motorcycle bay included.',
    'submetered', 'Individual unit water meter',
    'own_meter', 'Own ANTECO electric meter per unit',
    'free', 'High-speed Wi-Fi included',
    'semi_furnished', '1 month advance, 1 month refundable deposit', '6 months', 'Cash,GCash,Bank Transfer',
    'Private cooking allowed inside each studio apartment',
    'Visitors welcome until 9:00 PM',
    'Mila Santos', '09000000102', 'Daily, 9:00 AM – 5:30 PM',
    'approved', @admin_approver, CURRENT_TIMESTAMP, 0
WHERE @verified_landlord IS NOT NULL AND @brgy_tibiao IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM properties WHERE property_name = 'Tibiao Coastal Student Apartments');

SET @prop_tib_apt = (SELECT property_id FROM properties WHERE property_name = 'Tibiao Coastal Student Apartments' LIMIT 1);
INSERT INTO property_images (property_id, image_path, caption, is_primary)
SELECT @prop_tib_apt, 'assets/images/antique-bg-apartment.jpg', 'Two-Storey Apartment Facade', 1
WHERE @prop_tib_apt IS NOT NULL AND NOT EXISTS (SELECT 1 FROM property_images WHERE property_id = @prop_tib_apt AND is_primary = 1);
INSERT INTO property_images (property_id, image_path, caption, is_primary)
SELECT @prop_tib_apt, 'assets/images/san-jose-solo.webp', 'Studio Unit Interior', 0
WHERE @prop_tib_apt IS NOT NULL AND NOT EXISTS (SELECT 1 FROM property_images WHERE property_id = @prop_tib_apt AND image_path = 'assets/images/san-jose-solo.webp');
INSERT IGNORE INTO property_amenities (property_id, amenity_id)
SELECT @prop_tib_apt, amenity_id FROM amenities
WHERE amenity_name IN ('Free Wi-Fi','CCTV Security','Gated / Fenced Compound','Motorcycle / Bike Parking')
  AND @prop_tib_apt IS NOT NULL;
INSERT INTO rooms (property_id, room_number, floor_number, room_type, max_capacity, monthly_rate_per_bed, description)
SELECT @prop_tib_apt, 'Unit 1A', 1, 'studio', 2, 3600.00, 'Ground-floor studio apartment with private bath, kitchenette sink, and tiled veranda access.'
WHERE @prop_tib_apt IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rooms WHERE property_id = @prop_tib_apt AND room_number = 'Unit 1A');
INSERT INTO rooms (property_id, room_number, floor_number, room_type, max_capacity, monthly_rate_per_bed, description)
SELECT @prop_tib_apt, 'Unit 2A', 2, 'studio', 2, 3900.00, 'Second-floor mountain-view studio apartment with balcony breeze and own comfort room.'
WHERE @prop_tib_apt IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rooms WHERE property_id = @prop_tib_apt AND room_number = 'Unit 2A');

-- 3C. ACC Central Student Apartments (San Jose de Buenavista — near Advance Central College)
INSERT INTO properties (
    landlord_id, barangay_id, property_name, property_type, description, street_address,
    nearest_school, nearest_landmark, latitude, longitude, distance_to_campus_m,
    gender_policy, curfew_time, no_curfew, house_rules,
    water_billing, water_notes, electricity_billing, electricity_notes, wifi_policy, wifi_notes,
    furnishing_status, deposit_terms, minimum_stay, payment_methods,
    cooking_policy, visitor_policy, contact_person, contact_phone, viewing_hours,
    approval_status, approved_by, approved_at, is_featured
)
SELECT
    @verified_landlord, @brgy_sj2,
    'ACC Central Student Apartments', 'apartment',
    'Modern student apartments a 2-minute walk from Advance Central College and close to San Jose town proper eateries, pharmacies, and jeepney routes.',
    'Barangay 2, San Jose de Buenavista',
    'Advance Central College (San Jose)',
    '140 m from Advance Central College & near Town Plaza',
    10.7432000, 121.9438000, 140,
    'all', NULL, 1, '24/7 keyed gate entry. Please keep corridors clear and tidy.',
    'submetered', 'Sub-metered water with pressurized tank',
    'own_meter', 'Individual ANTECO electric meter',
    'free', 'PLDT Fiber 200 Mbps',
    'semi_furnished', '1 month advance, 1 month deposit', '1 semester (5 months)', 'Cash,GCash,Maya,Bank Transfer',
    'Private cooking counter inside apartment units',
    'Visitors allowed until 9:00 PM',
    'Mila Santos', '09000000102', 'Mon–Sat, 8:30 AM – 6:00 PM',
    'approved', @admin_approver, CURRENT_TIMESTAMP, 1
WHERE @verified_landlord IS NOT NULL AND @brgy_sj2 IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM properties WHERE property_name = 'ACC Central Student Apartments');

SET @prop_acc_apt = (SELECT property_id FROM properties WHERE property_name = 'ACC Central Student Apartments' LIMIT 1);
INSERT INTO property_images (property_id, image_path, caption, is_primary)
SELECT @prop_acc_apt, 'assets/images/antique-bg-apartment.jpg', 'Apartment Courtyard & Veranda', 1
WHERE @prop_acc_apt IS NOT NULL AND NOT EXISTS (SELECT 1 FROM property_images WHERE property_id = @prop_acc_apt AND is_primary = 1);
INSERT INTO property_images (property_id, image_path, caption, is_primary)
SELECT @prop_acc_apt, 'assets/images/san-jose-study.webp', 'Furnished Study Area', 0
WHERE @prop_acc_apt IS NOT NULL AND NOT EXISTS (SELECT 1 FROM property_images WHERE property_id = @prop_acc_apt AND image_path = 'assets/images/san-jose-study.webp');
INSERT IGNORE INTO property_amenities (property_id, amenity_id)
SELECT @prop_acc_apt, amenity_id FROM amenities
WHERE amenity_name IN ('Free Wi-Fi','CCTV Security','Gated / Fenced Compound','Backup Water Tank','Caretaker On-Site')
  AND @prop_acc_apt IS NOT NULL;
INSERT INTO rooms (property_id, room_number, floor_number, room_type, max_capacity, monthly_rate_per_bed, description)
SELECT @prop_acc_apt, 'Suite 101', 1, 'studio', 2, 4100.00, 'Ground-floor 2-person apartment suite with private CR, study table, and fiber Wi-Fi.'
WHERE @prop_acc_apt IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rooms WHERE property_id = @prop_acc_apt AND room_number = 'Suite 101');
INSERT INTO rooms (property_id, room_number, floor_number, room_type, max_capacity, monthly_rate_per_bed, description)
SELECT @prop_acc_apt, 'Suite 202', 2, 'solo', 1, 4600.00, 'Private solo studio apartment with aircon provision, private CR, and balcony.'
WHERE @prop_acc_apt IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rooms WHERE property_id = @prop_acc_apt AND room_number = 'Suite 202');

-- 3D. Belison Highway Boarding House (Belison, Antique)
INSERT INTO properties (
    landlord_id, barangay_id, property_name, property_type, description, street_address,
    nearest_school, nearest_landmark, latitude, longitude, distance_to_campus_m,
    gender_policy, curfew_time, no_curfew,
    water_billing, electricity_billing, wifi_policy, furnishing_status, deposit_terms, payment_methods,
    cooking_policy, contact_person, contact_phone,
    approval_status, approved_by, approved_at, is_featured
)
SELECT
    @verified_landlord, @brgy_belison,
    'Belison Highway Boarding House', 'boarding_house',
    'Affordable, peaceful boarding house right along the Antique national highway in Belison with easy 15-minute commute to San Jose campuses.',
    'Poblacion Highway, Belison',
    'San Jose / Belison Commuter Corridor',
    'Near Belison Municipal Hall & Highway Bus Stop',
    10.8384000, 121.9589000, NULL,
    'all', '22:00:00', 0,
    'included', 'submetered', 'free', 'semi_furnished', '1 month advance only', 'Cash,GCash',
    'Shared kitchen and dining table available', 'Mila Santos', '09000000102',
    'approved', @admin_approver, CURRENT_TIMESTAMP, 0
WHERE @verified_landlord IS NOT NULL AND @brgy_belison IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM properties WHERE property_name = 'Belison Highway Boarding House');

SET @prop_bel = (SELECT property_id FROM properties WHERE property_name = 'Belison Highway Boarding House' LIMIT 1);
INSERT INTO property_images (property_id, image_path, caption, is_primary)
SELECT @prop_bel, 'assets/images/antique-bg-boarding.jpg', 'Front Street View', 1
WHERE @prop_bel IS NOT NULL AND NOT EXISTS (SELECT 1 FROM property_images WHERE property_id = @prop_bel AND is_primary = 1);
INSERT INTO rooms (property_id, room_number, floor_number, room_type, max_capacity, monthly_rate_per_bed, description)
SELECT @prop_bel, 'B-1', 1, 'shared', 3, 1650.00, 'Well-ventilated shared room with foam mattresses, cabinets, and ceiling fan.'
WHERE @prop_bel IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rooms WHERE property_id = @prop_bel AND room_number = 'B-1');

-- 3E. Patnongon Plaza Apartments (Patnongon, Antique)
INSERT INTO properties (
    landlord_id, barangay_id, property_name, property_type, description, street_address,
    nearest_school, nearest_landmark, latitude, longitude, distance_to_campus_m,
    gender_policy, no_curfew,
    water_billing, electricity_billing, wifi_policy, furnishing_status, deposit_terms, payment_methods,
    cooking_policy, contact_person, contact_phone,
    approval_status, approved_by, approved_at, is_featured
)
SELECT
    @verified_landlord, @brgy_patnongon,
    'Patnongon Plaza Apartments', 'apartment',
    'Quiet concrete apartments near Patnongon town plaza and public market with private comfort rooms and fenced parking.',
    'Poblacion, Patnongon',
    'Patnongon Town Center',
    'Near Patnongon Plaza & Public Market',
    10.9140000, 121.9946000, NULL,
    'all', 1,
    'included', 'own_meter', 'free', 'semi_furnished', '1 month advance, 1 month deposit', 'Cash,GCash,Bank Transfer',
    'Private cooking counter per apartment', 'Mila Santos', '09000000102',
    'approved', @admin_approver, CURRENT_TIMESTAMP, 0
WHERE @verified_landlord IS NOT NULL AND @brgy_patnongon IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM properties WHERE property_name = 'Patnongon Plaza Apartments');

SET @prop_pat = (SELECT property_id FROM properties WHERE property_name = 'Patnongon Plaza Apartments' LIMIT 1);
INSERT INTO property_images (property_id, image_path, caption, is_primary)
SELECT @prop_pat, 'assets/images/san-jose-building.webp', 'Patnongon Apartment Exterior', 1
WHERE @prop_pat IS NOT NULL AND NOT EXISTS (SELECT 1 FROM property_images WHERE property_id = @prop_pat AND is_primary = 1);
INSERT INTO rooms (property_id, room_number, floor_number, room_type, max_capacity, monthly_rate_per_bed, description)
SELECT @prop_pat, 'Apt 1', 1, 'studio', 2, 3400.00, 'Spacious ground-floor apartment with tiled bath, study nook, and kitchen sink.'
WHERE @prop_pat IS NOT NULL AND NOT EXISTS (SELECT 1 FROM rooms WHERE property_id = @prop_pat AND room_number = 'Apt 1');

-- 4. Backfill room descriptions & authentic room photos in room_images for ALL rooms without photos yet
UPDATE rooms SET description = 'Sunlit shared student room with personal lockers, study desks, and wide windows.'
WHERE description IS NULL AND room_type = 'shared';
UPDATE rooms SET description = 'Private solo study room with single bed, study desk, closet, and quiet ventilation.'
WHERE description IS NULL AND room_type = 'solo';
UPDATE rooms SET description = 'Self-contained studio unit with private comfort room, study area, and kitchenette counter.'
WHERE description IS NULL AND room_type = 'studio';

-- Seed primary room photo by room_type (only if room has zero room_images)
INSERT INTO room_images (room_id, image_path, caption, is_primary)
SELECT r.room_id,
       CASE
           WHEN r.room_type = 'studio' THEN 'assets/images/san-jose-solo.webp'
           WHEN r.room_type = 'solo' THEN 'assets/images/san-jose-study.webp'
           WHEN MOD(r.room_id, 2) = 0 THEN 'assets/images/listing-5.webp'
           ELSE 'assets/images/listing-1.webp'
       END,
       CASE
           WHEN r.room_type = 'studio' THEN 'Studio Layout & Bed Area'
           WHEN r.room_type = 'solo' THEN 'Solo Bed & Study Desk'
           ELSE 'Shared Beds & Natural Light'
       END,
       1
FROM rooms r
WHERE NOT EXISTS (SELECT 1 FROM room_images ri WHERE ri.room_id = r.room_id);

-- Seed a complementary second room photo for rooms that currently only have 1 image
INSERT INTO room_images (room_id, image_path, caption, is_primary)
SELECT r.room_id,
       CASE
           WHEN r.room_type = 'studio' THEN 'assets/images/san-jose-kitchen.webp'
           WHEN r.room_type = 'solo' THEN 'assets/images/listing-3.webp'
           ELSE 'assets/images/san-jose-bedroom.webp'
       END,
       CASE
           WHEN r.room_type = 'studio' THEN 'Dining & Kitchenette Access'
           WHEN r.room_type = 'solo' THEN 'Desk & Storage Wall'
           ELSE 'Room Interior & Ventilation'
       END,
       0
FROM rooms r
WHERE (SELECT COUNT(*) FROM room_images ri WHERE ri.room_id = r.room_id) = 1;
