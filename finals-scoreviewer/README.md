# Finals ScoreViewer

Laravel 12 and PHP 8.2.4 for LSPU's AY 2026–2027 first semester written exam. Students select their class and enter a masked ID to view one score out of 50.

## Run locally with XAMPP PHP

From the parent workspace in PowerShell:

```powershell
.\Use-LaravelPhp.ps1 -Laravel 12
cd finals-scoreviewer
php artisan serve --host=127.0.0.1
```

Open http://127.0.0.1:8000. Keep MySQL running in XAMPP. This checkout is configured to use the local MariaDB database `finals_scoreviewer` with synthetic scores.

| Class | Sample Student ID | Score |
| --- | --- | --- |
| BSIT 1 | 00001 | 50 |
| BSIT AMG 3 | 00002 | 43 |
| BS Agribusiness 1 | 00003 | 0 |

## Set up a fresh checkout

Select XAMPP PHP as above, then run the following from the app folder to start with SQLite. Create the local environment and generate a key once per checkout.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
New-Item -ItemType File database/database.sqlite
php artisan migrate
php artisan scores:import database/sample-scores.csv
php artisan test
```

## Use XAMPP MariaDB

Start MySQL in XAMPP and create a database named `finals_scoreviewer` in phpMyAdmin. Configure these values in the ignored `.env` file with your local database credentials.

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=finals_scoreviewer
DB_USERNAME=your_database_user
DB_PASSWORD=your_database_password
```

Run `php artisan config:clear`, `php artisan migrate`, and `php artisan scores:import database/sample-scores.csv`. If you use XAMPP Apache, set its document root to this app's `public` directory and enable the Laravel rewrite rules in `public/.htaccess`.

## CSV format

Use the header `department,student_id,written_score` and class codes `BSIT1`, `BSITAMG3`, `BSITWMAD`, or `BSAB1`. Keep IDs as text so leading zeroes survive spreadsheet export. Scores must be whole numbers from 0 to 50. The importer validates every row before writing and updates an existing score for the same class and ID.

## Administration

Create your first administrator from the app folder in a terminal using XAMPP PHP. The command prompts for a password without echoing it.

```powershell
php artisan admin:create your-email@example.com
```

Sign in at http://127.0.0.1:8000/admin. Use the department cards to filter scores or search for an exact Student ID. The dashboard masks IDs and lets you add, edit, transfer, or delete individual scores. To change a score without changing the ID, leave the edit form's Student ID field blank.

Student IDs are encrypted at rest. Exact lookup uses a keyed hash scoped to the department. Keep a secure backup of the existing `APP_KEY` with your recovery materials. Replacing the key requires re-encrypting stored IDs and rebuilding their lookup hashes.

## Data and hosting

Student ID-only lookup is suitable for synthetic demonstrations. Use authenticated, authorized access before publishing real grades. Keep environment files, database dumps, and real CSV files outside source control and the web document root. The included CSV uses synthetic data.
