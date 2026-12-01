# E-Courses Management System – PHP + MySQL backend

```
ecms/
├── index.html            ← your page, now talking to the API (no more hard-coded data)
├── api/                  ← backend (PHP 8+, PDO)
│   ├── index.php         ← router   (api/index.php?r=<route>)
│   ├── handlers.php      ← one function per endpoint
│   ├── bootstrap.php     ← sessions, JSON helpers, auth + CSRF checks
│   ├── db.php, config.php
├── database/schema.sql   ← tables
├── database/seed.php     ← demo users, courses, tasks, books, mentors
└── storage/              ← uploaded .zip assignments + e-book PDFs (blocked from the browser by .htaccess)
```

## Run it (XAMPP / WAMP)
1. Copy the `ecms` folder into `htdocs` and start **Apache + MySQL**.
2. phpMyAdmin → Import → `database/schema.sql`  (creates the `ecms` database).
3. Open a terminal in the folder and run `php database/seed.php`
   (XAMPP: `C:\xampp\php\php.exe database\seed.php`).
4. If your MySQL root has a password, edit `api/config.php`.
5. Browse to `http://localhost/ecms/`.

Demo logins: `student@ecms.test / Student@123` · `admin@ecms.test / Admin@123` · `ravi@ecms.test / Instructor@123`

## API
All routes: `api/index.php?r=<route>`; JSON in / JSON out; login is a session cookie.
Non-GET requests must send header `X-Requested-With: ecms` (CSRF guard – the page does this for you).

| Route | Method | Who | What |
|---|---|---|---|
| auth.register | POST | anyone | `{name,email,password}` → creates a **student** |
| auth.login | POST | anyone | `{email,password,role?}` |
| auth.logout / auth.me | POST / GET | logged in | |
| dashboard | GET | logged in | stats, average progress, 7-day activity |
| courses | GET | logged in | `?q=&category=` search + filter, with your progress |
| courses | POST | instructor, admin | `{title,category,icon,gradient?}` |
| courses&id=N | DELETE | owner / admin | |
| enroll | POST | student | `{course_id}` |
| progress | POST | student | `{course_id,progress}` – at 100 a certificate is issued |
| tasks | GET / POST | all / instructor, admin | students see tasks of their enrolled courses |
| submit | POST | student | quiz: `{task_id}` · assignment: multipart `task_id` + `file` (.zip, ≤10 MB) |
| books / book&id=N | GET | logged in | list / PDF stream (needs ≥1 enrolment) |
| certificates / certificate&id=N | GET | owner | list / printable certificate page |
| mentors / mentors.follow | GET / POST | logged in | follow toggle |

## Security built in
Prepared statements everywhere (no SQL injection) · `password_hash` (bcrypt) · session ID regenerated on login ·
HttpOnly + SameSite cookie · role checks on every write · uploads: extension + magic-byte check, random file names,
stored outside public access · all data is HTML-escaped before rendering (no XSS).

## Notes
- Put real e-book PDFs in `storage/books/` and set `books.file_path` to the file name; until then "Read" says it isn't uploaded.
- The "+25%" button on enrolled course cards is a stand-in for a lesson player: it calls `progress`.
- For production, serve over HTTPS and add login rate-limiting.
