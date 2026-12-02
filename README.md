# Dayon

Dayon is a PHP and MariaDB web application for finding student **boarding houses, apartments, dormitories, and bedspaces across Antique** (San Jose de Buenavista, Sibalom, Hamtic, and all 18 Antique municipalities), with flexible landlord listings, optional Antique permits, student bookmarking & side-by-side comparison, room/lease/billing tools, and an Admin Control Center.

## Run on XAMPP

1. Start Apache and MySQL in the XAMPP Control Panel.
2. For a fresh installation, import [dayon_db.sql](database/dayon_db.sql), [dayon_demo.sql](database/dayon_demo.sql), [antique_upgrade.sql](database/antique_upgrade.sql), [location_coords_upgrade.sql](database/location_coords_upgrade.sql), [realistic_seed.sql](database/realistic_seed.sql), [room_photos_antique_upgrade.sql](database/room_photos_antique_upgrade.sql), [migration_hamtic_poblacion_coords.sql](database/migration_hamtic_poblacion_coords.sql), and [migration_remove_demo_accounts.sql](database/migration_remove_demo_accounts.sql) in phpMyAdmin.
3. For an existing `dayon_db` installation, run [migration_hamtic_poblacion_coords.sql](database/migration_hamtic_poblacion_coords.sql) and [migration_remove_demo_accounts.sql](database/migration_remove_demo_accounts.sql) to remove all legacy `@dayon.test` accounts and assign individual realistic Antique owner & student accounts.
4. Open [Dayon](http://localhost/WS102_DAVA/) to browse the public finder, or sign in via `login.php` to enter your Student, Landlord, or Admin portal.

## Real Account Credentials

All sample demo accounts (`@dayon.test`) have been removed. Complete realistic Antique account credentials (Administrators, Students, Tenants, and 24 individual Landlords) are stored in the [demo_credentials/](demo_credentials/README.md) folder:

- [demo_credentials/README.md](demo_credentials/README.md) — Quick-start table & login URLs
- [demo_credentials/student_credentials.md](demo_credentials/student_credentials.md) — Student finders & active tenants
- [demo_credentials/landlord_credentials.md](demo_credentials/landlord_credentials.md) — Individual Antique landlords (1 property per owner)
- [demo_credentials/admin_credentials.md](demo_credentials/admin_credentials.md) — Platform administrators
- [demo_credentials/all_accounts.json](demo_credentials/all_accounts.json) — Machine-readable JSON catalog

## Key Capabilities

- **Landlord Account, Room Photos & Tenant Management**: Landlords register and post boarding houses, apartments, dormitories, or bedspaces with **multi-photo property and per-room drag-and-drop uploads**, room descriptions and photo captions, live occupancy boards, tenant lease management (emergency contacts, active rent roll, current-month billing status), shared utility bill splitting, and Cash/GCash/Bank Transfer payment verification & receipt issuance.
- **Nearby Location & Accommodation Discovery**: Students can search nearby Antique campuses, municipalities, barangays, landmarks, or GPS coordinates with an interactive **Nearby Accommodations Map**, Haversine distance & walk/ride estimates, per-room photo lightboxes, and a **Nearby Boarding Houses & Apartments** recommendation panel on every property page.
- **Optional Antique Permits (Business Permit Not Required)**: Landlords can list and get approved with zero permits, or optionally add any Antique local permit (Barangay Clearance, Mayor's/BPLO Business Permit, BFP Fire Safety Certificate / FSIC, Municipal Sanitary Permit, Building/Occupancy Permit, DTI Registration, Gov ID, or Custom Local Permit) to earn verified public trust badges.
- **Student Bookmarking & Comparison**: Students can bookmark any boarding house or apartment directly from search cards or detail pages, save personal reminder notes, and compare up to 4 listings side by side.
- **Admin Control Center**:
  1. Approve landlord accounts (no permit required) and individually verify optional Antique permits.
  2. Review, approve (with 1-click "Verify Owner & Publish"), feature, or request revisions on property listings.
  3. Manage user accounts, reset passwords, and add new Administrator accounts directly in the UI.
  4. Maintain master Amenities/Necessities and Antique Barangays, resolve student reports, and review Audit Logs.
