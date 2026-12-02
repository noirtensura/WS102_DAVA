# Dayon — Real Account Credentials (Antique)

All legacy `@dayon.test` demo accounts and the login auto-fill demo box have been permanently removed. Every account in this folder is an active, realistic Antique account stored in `dayon_db` with unique bcrypt-hashed passwords, real Antique barangays, properties (strictly 1 property per landlord), rooms, photos, leases, billing ledgers, and optional permits.

## Sign-In URLs

- **Student & Landlord Login:** `http://localhost/WS102_DAVA/login.php`
- **Administrator Portal Login:** `http://localhost/WS102_DAVA/login.php?portal=admin`

## Folder Contents

| File | Description | Accounts |
| --- | --- | --- |
| [admin_credentials.md](admin_credentials.md) | Platform administrator (`login.php?portal=admin`) | 1 Admin |
| [student_credentials.md](student_credentials.md) | Student house finders (with bookmarks/requests) & active student tenants (with leases/receipts) | 5 Students |
| [landlord_credentials.md](landlord_credentials.md) | Individual Antique property owners across 7 municipalities (1 property per owner) + 1 brand-new owner with 0 properties | 24 Landlords |
| [all_accounts.json](all_accounts.json) | Complete machine-readable JSON catalog of all 30 accounts & linked records | 30 Total |

## Recommended Quick-Start Accounts (By Scenario)

| Scenario | Role | Name | Email | Password |
| --- | --- | --- | --- | --- |
| Search, bookmark, compare & book housing | Student Finder | Joshua Bautista | `joshua.bautista@sac.edu.ph` | `JoshuaSAC2026!` |
| Active lease, monthly bill, receipts & tickets | Student Tenant | Patricia Mae Delgado | `patricia.delgado@sac.edu.ph` | `PatriciaSAC2026!` |
| Active tenant at Magbanua Residences | Student Tenant | Mark Angelo Soriano | `mark.soriano@sac.edu.ph` | `MarkTenant2026!` |
| Manage property, rooms, room photos, leases & billing | Verified Landlord | Lourdes Macavinta | `lourdes.macavinta@gmail.com` | `LourdesPad2026!` |
| Manage property with 3 verified Antique permits | Verified Landlord | Elena Magbanua | `elena.magbanua@gmail.com` | `ElenaStay2026!` |
| New landlord first-time single-property + rooms setup | New Landlord (0 props) | Danilo Ocampo | `danilo.ocampo@gmail.com` | `DaniloStay2026!` |
| Approve listings, permits, users & audit logs | Administrator | Kim Shanelle Dava | `kimshanelledava@dayon.antique.ph` | `kimshanelledava2026` |

## Re-Applying Migration on a Fresh Database

```powershell
Get-Content database\migration_remove_demo_accounts.sql -Raw | C:\xampp\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 dayon_db
```
