-- ============================================================================
-- DAYON MIGRATION: REPLACE ALL DEMO ACCOUNTS (@dayon.test) WITH REAL ANTIQUE ACCOUNTS
-- Idempotent & audit-safe: preserves immutable audit_logs triggers, replaces all 5
-- legacy @dayon.test rows in place with real Antique accounts, and assigns 1 real
-- Antique landlord owner per property across all 23 properties.
-- See demo_credentials/README.md for complete plain-text credentials & profile data.
-- ============================================================================

USE dayon_db;
SET time_zone = '+08:00';

START TRANSACTION;

SET @admin_role    = (SELECT role_id FROM roles WHERE role_name = 'admin' LIMIT 1);
SET @landlord_role = (SELECT role_id FROM roles WHERE role_name = 'landlord' LIMIT 1);
SET @student_role  = (SELECT role_id FROM roles WHERE role_name = 'student' LIMIT 1);

-- 1. Convert legacy @dayon.test accounts in place (preserving immutable audit_logs, leases, permits & receipts)
UPDATE users
SET email = 'rafael.villavert@dayon-antique.ph',
    password_hash = '$2y$10$BRm8U51X0Ufjy8jFOGWwl.6XU.fwiOBhKBgQaymCaCIxRJPrOTJG2',
    first_name = 'Rafael',
    last_name = 'Villavert',
    phone_number = '0917-820-3345'
WHERE email = 'admin@dayon.test';

UPDATE users
SET email = 'lourdes.macavinta@gmail.com',
    password_hash = '$2y$10$MIPsDL5SyZjpJF5luvgv1e4bWTkEhEIQYDYb5WxK0VbJIYhLe/w32',
    first_name = 'Lourdes',
    last_name = 'Macavinta',
    phone_number = '0917-612-4085'
WHERE email = 'owner@dayon.test';

UPDATE users
SET email = 'patricia.delgado@sac.edu.ph',
    password_hash = '$2y$10$CtrYwUIlmOzKNcPL8T7wTuHUVSslsCeEcpf10tLri25/nIohqnm9q',
    first_name = 'Patricia Mae',
    last_name = 'Delgado',
    phone_number = '0917-542-8193'
WHERE email = 'tenant@dayon.test';

UPDATE users
SET email = 'carlo.espanola@ua.edu.ph',
    password_hash = '$2y$10$jCdfMiVGbO7d/B.S98D47u.fZltqCOk.m1MIBPIzlG4aZYFgY/OSm',
    first_name = 'Carlo Miguel',
    last_name = 'Espanola',
    phone_number = '0928-731-4506'
WHERE email = 'student@dayon.test';

UPDATE users
SET email = 'danilo.ocampo@gmail.com',
    password_hash = '$2y$10$hAt1F2K4TREPt23uf2aKfukxeIfdYhmNfne9e6Xc0Te933P9ac4UG',
    first_name = 'Danilo',
    last_name = 'Ocampo',
    phone_number = '0919-642-8831'
WHERE email = 'pending@dayon.test';

-- Replace demo student IDs & emergency contacts with realistic Antique records
SET @patricia = (SELECT user_id FROM users WHERE email = 'patricia.delgado@sac.edu.ph' LIMIT 1);
SET @carlo    = (SELECT user_id FROM users WHERE email = 'carlo.espanola@ua.edu.ph' LIMIT 1);

UPDATE student_profiles
SET school_id_number = 'SAC-2024-0721',
    course_program = 'BS Information Technology',
    year_level = 2
WHERE student_id = @patricia AND school_id_number LIKE 'DEMO-%';

UPDATE student_profiles
SET school_id_number = 'UA-2026-0319',
    course_program = 'BS Hospitality Management',
    year_level = 1
WHERE student_id = @carlo AND school_id_number LIKE 'DEMO-%';

UPDATE emergency_contacts
SET full_name = 'Nenita Delgado',
    relationship = 'Mother',
    phone_number = '0918-621-4092'
WHERE student_id = @patricia AND phone_number LIKE '0900%';

INSERT INTO emergency_contacts (student_id, full_name, relationship, phone_number)
SELECT @patricia, 'Nenita Delgado', 'Mother', '0918-621-4092'
WHERE @patricia IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM emergency_contacts WHERE student_id = @patricia AND full_name = 'Nenita Delgado');

INSERT INTO emergency_contacts (student_id, full_name, relationship, phone_number)
SELECT @carlo, 'Mario Espanola', 'Father', '0917-894-2231'
WHERE @carlo IS NOT NULL
  AND NOT EXISTS (SELECT 1 FROM emergency_contacts WHERE student_id = @carlo AND full_name = 'Mario Espanola');

-- Ensure primary realistic Administrator Katrina Salcedo also exists
INSERT IGNORE INTO users (role_id, email, password_hash, first_name, last_name, phone_number, account_status) VALUES
    (@admin_role, 'katrina.salcedo@dayon-antique.ph', '$2y$10$EaStHY.b9NkwO9exodJUCu.5adKPyP9.QcrNqCfxbD2pwba.l6cnW', 'Katrina', 'Salcedo', '0917-900-4410', 'active');
SET @katrina = (SELECT user_id FROM users WHERE email = 'katrina.salcedo@dayon-antique.ph' LIMIT 1);

-- 2. Create 19 individual realistic Antique Landlords for the remaining 19 properties (1 property per landlord)
INSERT IGNORE INTO users (role_id, email, password_hash, first_name, last_name, phone_number, account_status) VALUES
    (@landlord_role, 'roberto.alojado@gmail.com',     '$2y$10$Mz2qLDJV6.qhC7o.idQrZuo8Col9VUpMhDNWwVHBqPMB.eRcvUzgC', 'Roberto',   'Alojado',     '0928-415-7720', 'active'),
    (@landlord_role, 'teresita.gumban@gmail.com',     '$2y$10$iRuMJbmQbHDxoAvS4n7YBeS2ojtR8KvMMJxM0gPWGnbt9jrAdrhle', 'Teresita',  'Gumban',      '0918-774-2391', 'active'),
    (@landlord_role, 'ernesto.pefianco@gmail.com',    '$2y$10$MlG70AGLjeBO.jGVix06puhEgp3Tn8eTKYoi3mTaUy8e8NgVHJ4n6', 'Ernesto',   'Pefianco',    '0917-833-5104', 'active'),
    (@landlord_role, 'natividad.javier@gmail.com',    '$2y$10$OkiO8UOrskaIzAUPF05Cce7yU6A44tHo.GkfVVNNiCtaaNTS86xHO', 'Natividad', 'Javier',      '0927-390-6612', 'active'),
    (@landlord_role, 'arturo.abiera@gmail.com',       '$2y$10$3KsnDkr5ZujRBDD/6.JEVeYqTSAaOVK4TfAFA7vKMOsUL6Y3oui2q', 'Arturo',    'Abiera',      '0915-528-9410', 'active'),
    (@landlord_role, 'remedios.moscoso@gmail.com',    '$2y$10$MpGOjLz855BuIkznGfWVYuad79JSxgfS1.eluot0Zl/bknCfly9pG', 'Remedios',  'Moscoso',     '0961-204-8375', 'active'),
    (@landlord_role, 'virgilio.nava@gmail.com',       '$2y$10$BDyVR8lb8Q5SKsDwt82ppeug0.UTx4Mb7BnTqjIDqLJPq3SXSDjGC', 'Virgilio',  'Nava',        '0917-309-6542', 'active'),
    (@landlord_role, 'corazon.lotilla@gmail.com',     '$2y$10$0SsK2jeA/L/s5RjU5QE3UuNkXHFStrHsrk/liPztnnLvFDlWQU29S', 'Corazon',   'Lotilla',     '0920-741-3389', 'active'),
    (@landlord_role, 'nestor.pacete@gmail.com',       '$2y$10$/sU1fezbAWCKwgtZaqNmQekqS7EacxrL5tEXMmPA07xG8QLnN3g7S', 'Nestor',    'Pacete',      '0919-882-5140', 'active'),
    (@landlord_role, 'erlinda.salvani@gmail.com',     '$2y$10$nph6wnK8K1XoEHmraCPvge4AZerp/4CCwDF.h6yRC6oh.C6VTJXuS', 'Erlinda',   'Salvani',     '0926-504-7198', 'active'),
    (@landlord_role, 'rodolfo.lim@gmail.com',         '$2y$10$hj7VPo.3rxd97r/hOJmSfuDo.CfvmbzW.egtuz.GvOhXn3i02BqGW', 'Rodolfo',   'Lim',         '0917-951-2083', 'active'),
    (@landlord_role, 'maricel.tajanlangit@gmail.com', '$2y$10$Ixz1zR6TFt9iRIrLnqunXujPBqzztAkJ/kz9ZZtWzNq7vUtJ8V6Uu', 'Maricel',   'Tajanlangit', '0929-431-8864', 'active'),
    (@landlord_role, 'cesar.modesto@gmail.com',       '$2y$10$bOKTOhnrUP6zDL.wThHiUeNyi.82F5ralNOsD2glnd88Z7NR88ZWu', 'Cesar',     'Modesto',     '0918-625-4417', 'active'),
    (@landlord_role, 'lilibeth.bandojo@gmail.com',    '$2y$10$XWKQWlp.x2UXhBCIBG1Uk.zQW5Sam4KkWhuI8H6RrwF2M4AiMv/sq', 'Lilibeth',  'Bandojo',     '0945-772-1930', 'active'),
    (@landlord_role, 'jaime.quintana@gmail.com',      '$2y$10$paA1alCGMtRtaGuDSvlXMeRuKRa02BPjsYnnDH8eq1BPrkkG/5p.q', 'Jaime',     'Quintana',    '0917-264-8851', 'active'),
    (@landlord_role, 'evelyn.sumugat@gmail.com',      '$2y$10$fpyV2wONC5/UMG56iJKlNuZIk1QsGKPjFziX.yshc5XkiKfO.2WCy', 'Evelyn',    'Sumugat',     '0927-683-4209', 'active'),
    (@landlord_role, 'rogelio.estaris@gmail.com',     '$2y$10$nnpilnpohicgo76.nWCy0uQBxVVCsYFNzFEzEP9q0V88ojPNvgCAm', 'Rogelio',   'Estaris',     '0919-340-7716', 'active'),
    (@landlord_role, 'fe.alcazar@gmail.com',          '$2y$10$P5Zhk6YDlpVaaG.3VmSJUe/lukef2rvzUlOW.Ru.hrk3u6VarUlPm', 'Fe',        'Alcazar',     '0956-418-2950', 'active'),
    (@landlord_role, 'orlando.alonsagay@gmail.com',   '$2y$10$YDGBLPm5XunAffTETLNO..lKuOOhCWWbvQ0XT6nbTBnCcDKofupyy', 'Orlando',   'Alonsagay',   '0917-780-5362', 'active');

INSERT IGNORE INTO landlord_profiles (landlord_id, government_id_path, verification_status, verified_by, verified_at)
SELECT user_id, '', 'verified', @katrina, CURRENT_TIMESTAMP
FROM users
WHERE email IN (
    'roberto.alojado@gmail.com', 'teresita.gumban@gmail.com', 'ernesto.pefianco@gmail.com',
    'natividad.javier@gmail.com', 'arturo.abiera@gmail.com', 'remedios.moscoso@gmail.com',
    'virgilio.nava@gmail.com', 'corazon.lotilla@gmail.com', 'nestor.pacete@gmail.com',
    'erlinda.salvani@gmail.com', 'rodolfo.lim@gmail.com', 'maricel.tajanlangit@gmail.com',
    'cesar.modesto@gmail.com', 'lilibeth.bandojo@gmail.com', 'jaime.quintana@gmail.com',
    'evelyn.sumugat@gmail.com', 'rogelio.estaris@gmail.com', 'fe.alcazar@gmail.com',
    'orlando.alonsagay@gmail.com'
);

-- 3. Assign each Antique property to its dedicated realistic owner (1 property per landlord)
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'lourdes.macavinta@gmail.com' LIMIT 1),   contact_person = 'Lourdes Macavinta',   contact_phone = '0917-612-4085' WHERE property_name = 'Campus View Study Pad';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'roberto.alojado@gmail.com' LIMIT 1),     contact_person = 'Roberto Alojado',     contact_phone = '0928-415-7720' WHERE property_name = 'University Dorm & Suites';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'teresita.gumban@gmail.com' LIMIT 1),     contact_person = 'Teresita Gumban',     contact_phone = '0918-774-2391' WHERE property_name = 'Balay Central Boarding House';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'ernesto.pefianco@gmail.com' LIMIT 1),    contact_person = 'Ernesto Pefianco',    contact_phone = '0917-833-5104' WHERE property_name = 'San Pedro Student Lodge';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'natividad.javier@gmail.com' LIMIT 1),    contact_person = 'Natividad Javier',    contact_phone = '0927-390-6612' WHERE property_name = 'Funda-Dalipe Residence';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'arturo.abiera@gmail.com' LIMIT 1),       contact_person = 'Arturo Abiera',       contact_phone = '0915-528-9410' WHERE property_name = 'Atabay Loft';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'remedios.moscoso@gmail.com' LIMIT 1),    contact_person = 'Remedios Moscoso',    contact_phone = '0961-204-8375' WHERE property_name = 'Maybato Courtyard House';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'virgilio.nava@gmail.com' LIMIT 1),       contact_person = 'Virgilio Nava',       contact_phone = '0917-309-6542' WHERE property_name = 'ACC Central Student Apartments';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'corazon.lotilla@gmail.com' LIMIT 1),     contact_person = 'Corazon Lotilla',     contact_phone = '0920-741-3389' WHERE property_name = 'Sibalom Scholars Boarding House';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'nestor.pacete@gmail.com' LIMIT 1),       contact_person = 'Nestor Pacete',       contact_phone = '0919-882-5140' WHERE property_name = 'Casa Sibalom Studio Apartments';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'erlinda.salvani@gmail.com' LIMIT 1),     contact_person = 'Erlinda Salvani',     contact_phone = '0926-504-7198' WHERE property_name = 'Hamtic Breeze Student House';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'rodolfo.lim@gmail.com' LIMIT 1),         contact_person = 'Rodolfo Lim',         contact_phone = '0917-951-2083' WHERE property_name = 'Tario-Lim Riverside Boarding House';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'maricel.tajanlangit@gmail.com' LIMIT 1), contact_person = 'Maricel Tajanlangit', contact_phone = '0929-431-8864' WHERE property_name = 'Santa Justa Coastal Apartments';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'cesar.modesto@gmail.com' LIMIT 1),       contact_person = 'Cesar Modesto',       contact_phone = '0918-625-4417' WHERE property_name = 'Tario-Lim View Boarding House';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'lilibeth.bandojo@gmail.com' LIMIT 1),    contact_person = 'Lilibeth Bandojo',    contact_phone = '0945-772-1930' WHERE property_name = 'Tibiao Coastal Student Apartments';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'jaime.quintana@gmail.com' LIMIT 1),      contact_person = 'Jaime Quintana',      contact_phone = '0917-264-8851' WHERE property_name = 'Belison Bayview Student Apartments';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'evelyn.sumugat@gmail.com' LIMIT 1),      contact_person = 'Evelyn Sumugat',      contact_phone = '0927-683-4209' WHERE property_name = 'Belison Highway Boarding House';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'rogelio.estaris@gmail.com' LIMIT 1),     contact_person = 'Rogelio Estaris',     contact_phone = '0919-340-7716' WHERE property_name = 'Patnongon Heritage Student House';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'fe.alcazar@gmail.com' LIMIT 1),          contact_person = 'Fe Alcazar',          contact_phone = '0956-418-2950' WHERE property_name = 'Patnongon Plaza Apartments';
UPDATE properties SET landlord_id = (SELECT user_id FROM users WHERE email = 'orlando.alonsagay@gmail.com' LIMIT 1),   contact_person = 'Orlando Alonsagay',   contact_phone = '0917-780-5362' WHERE property_name = 'Culasi Mararison View Apartments';

-- 4. Keep landlord_permits aligned with each property's real landlord
UPDATE landlord_permits pm
JOIN properties p ON p.property_id = pm.property_id
SET pm.landlord_id = p.landlord_id
WHERE pm.landlord_id <> p.landlord_id;

UPDATE landlord_permits
SET property_id = (SELECT property_id FROM properties WHERE property_name = 'Campus View Study Pad' LIMIT 1)
WHERE property_id IS NULL
  AND landlord_id = (SELECT user_id FROM users WHERE email = 'lourdes.macavinta@gmail.com' LIMIT 1);

COMMIT;
