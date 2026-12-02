-- Idempotent coordinate fix for Hamtic Poblacion 1-5 barangays & properties (verified against Google Maps / OpenStreetMap)
SET @ham = (SELECT municipality_id FROM municipalities WHERE municipality_name = 'Hamtic' AND province_name = 'Antique' LIMIT 1);

UPDATE barangays SET latitude = 10.7007, longitude = 121.9776 WHERE municipality_id = @ham AND barangay_name = 'Poblacion 1';
UPDATE barangays SET latitude = 10.6993, longitude = 121.9794 WHERE municipality_id = @ham AND barangay_name = 'Poblacion 2';
UPDATE barangays SET latitude = 10.7031, longitude = 121.9818 WHERE municipality_id = @ham AND barangay_name = 'Poblacion 3';
UPDATE barangays SET latitude = 10.7025, longitude = 121.9852 WHERE municipality_id = @ham AND barangay_name = 'Poblacion 4';
UPDATE barangays SET latitude = 10.7045, longitude = 121.9875 WHERE municipality_id = @ham AND barangay_name = 'Poblacion 5';

UPDATE properties
SET latitude = 10.7008, longitude = 121.9778
WHERE property_name = 'Hamtic Breeze Student House'
  AND barangay_id = (SELECT barangay_id FROM barangays WHERE municipality_id = @ham AND barangay_name = 'Poblacion 1' LIMIT 1);

UPDATE properties
SET latitude = 10.6995, longitude = 121.9796
WHERE property_name = 'Delgado Family Bedspace'
  AND barangay_id = (SELECT barangay_id FROM barangays WHERE municipality_id = @ham AND barangay_name = 'Poblacion 2' LIMIT 1);
