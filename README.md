# ENGINE — Exam Portal

A comprehensive exam management platform for educational institutions, built with PHP, MySQL, and vanilla JavaScript.

**Live URL:** [ep.specanciens.com](https://ep.specanciens.com)

---

## Roles

| Role | Access |
|------|--------|
| **Admin** | Full access — manage users, exams, analytics |
| **Trainer** | Create exams, schedule, view results, manage Q-Bank |
| **Student** | Take exams, view results, track progress |

## Key Features

### Exam Studio
4-step wizard (Details → Upload → Paper Generator → Review) for creating exams from GIFT/CSV files.

### Question Bank
Centralized question management with:
- **Upload** — Drag-drop GIFT/CSV/ZIP files with auto-deduplication
- **Browse** — AJAX-powered table with search, category/difficulty/exam filters, pagination
- **Bulk Ops** — Select all (across pages), bulk delete, bulk export
- **Smart Generator** — Define rules (category + difficulty + count) to auto-generate randomized exams
- **Category Manager** — Rename/merge categories across the entire bank
- **Quick Preview** — Hover tooltip showing full question + options + correct answer
- **Export** — GIFT, XLSX, and print-friendly formats
- **Exam Creation** — Select questions → create exam, or use Smart Generator for one-click random exams

### Scheduling
Time-windowed exam sessions with batch assignment.

### Analytics
Performance heatmaps, time analysis, category breakdowns, trainer feedback.

### Leaderboard
Batch-wise and global rankings.

## Tech Stack

- **Backend:** PHP 8.0+, MySQL/MariaDB
- **Frontend:** Vanilla HTML/CSS/JS, Phosphor Icons, Inter font
- **Dependencies:** PhpSpreadsheet (XLSX export, installed via Composer)
- **Hosting:** GoDaddy shared hosting compatible (Basic plan)

## Security

- CSRF token protection on all forms and API endpoints
- Prepared statements throughout (SQL injection prevention)
- Bcrypt password hashing with auto-upgrade from legacy plaintext
- Session fixation protection (`session_regenerate_id`)
- Rate-limited login (5 attempts / 5-minute cooldown)
- Environment variables for database credentials
- Destructive actions require POST (no GET-based deletes)

## Project Structure

```
├── api/
│   ├── question_bank.php      # Q-Bank API (CRUD, upload, export, generate)
│   ├── create_exam_atomic.php  # Atomic exam creation from wizard
│   ├── parse_exam_file.php     # GIFT/ZIP parser for Exam Studio
│   ├── get_analytics.php       # Dashboard analytics
│   └── manage_students.php     # Student CRUD
├── controllers/
│   ├── ExamController.php      # Exam business logic
│   └── StudentController.php   # Student business logic
├── scripts/
│   └── question_bank.js        # Q-Bank client-side logic
├── styles/
│   └── style.css               # Global stylesheet
├── exam_studio.php             # Exam creation wizard + list
├── question_bank.php           # Question Bank dashboard
├── edit_exam.php               # Exam editor (questions, settings)
├── trainer_dashboard.php       # Trainer home
├── student_dashboard.php       # Student home
├── login.php                   # Auth with bcrypt + rate limiting
├── csrf.php                    # CSRF helper
├── db.php                      # Database connection + schema
└── database_setup.sql          # SQL schema
```

## Environment Variables

Set these on your hosting provider (GoDaddy cPanel → Environment Variables):

```
DB_HOST=localhost
DB_USER=your_db_user
DB_PASS=your_db_password
DB_NAME=your_db_name
```

Local development uses fallback values defined in `db.php`.

## Quick Start

```bash
# 1. Import database
mysql -u root -p < database_setup.sql

# 2. Install PHP dependencies
composer install

# 3. Start local server
php -S localhost:8000

# 4. Login
# Default trainer: trainer1 / trainer123
```
