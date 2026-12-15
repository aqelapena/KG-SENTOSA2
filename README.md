# Kampung Sentosa Issues Tracker

A PHP/MySQL web application for Kampung Sentosa residents to report community issues and for administrators to manage users, admins, and reported issues.

## Folder Structure

```text
KG-SENTOSA2/
├── index.php                  # Public landing page
├── contact.php                # Contact Us page
├── role-select.php            # Resident / Admin portal selection
├── auth/                      # Authentication & session flows
│   ├── login.php              # Resident login
│   ├── register.php           # Resident registration
│   ├── admin-login.php        # Admin login page
│   ├── admin-auth.php         # Admin auth handler
│   └── logout.php             # Logout handler
├── user/                      # Resident portal
│   ├── home.php               # User home
│   ├── report-issue.php       # Submit a new issue
│   ├── issues.php             # View reported issues
│   ├── edit-issue.php         # Edit a reported issue
│   ├── delete-issue.php       # Delete a reported issue
│   └── edit-profile.php       # Edit resident profile
├── admin/                     # Admin portal
│   ├── dashboard.php          # Admin dashboard
│   ├── admins.php             # Admin management
│   ├── users.php              # User management
│   └── issues.php             # Reported issues management
├── config/                    # Database configuration (blocked from web)
├── includes/                  # Shared auth guards & helpers (blocked from web)
├── assets/                    # Static CSS, JS, images, and vendor libraries
├── uploads/                   # Uploaded issue photos
└── database/                  # SQL schema (kg_sentosa.sql)
```

## Local Setup (XAMPP)

1. Import `database/kg_sentosa.sql` into MySQL (phpMyAdmin) under database `kg_sentosa`.
2. Copy `config/database.example.php` to `config/database.php` and set your MySQL credentials.
3. Start Apache & MySQL in XAMPP and open `http://localhost/KG-SENTOSA2/`.
