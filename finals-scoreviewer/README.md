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

### Deploy a demo to Render

In Render, choose **New → Blueprint**, connect this GitHub repository, and select `main`. The repository's `render.yaml` defines the free Docker Web Service and requests `APP_KEY` and `DB_URL` during setup.

For an existing Web Service, set the branch to `main`, the root directory to `finals-scoreviewer`, the Dockerfile path to `./Dockerfile`, the Docker build context to `.`, and the health check path to `/up`. Clear the Docker command to use the image's startup command. If the build log mentions `scoreviewer.conf`, update the Dockerfile path in the dashboard and save before redeploying. That file configures Apache inside the image.

For a new demo database, use a fresh Laravel key and paste the actual Neon PostgreSQL connection string into `DB_URL`. Existing service settings also need `APP_ENV=production`, `APP_DEBUG=false`, `DB_CONNECTION=pgsql`, `SESSION_SECURE_COOKIE=true`, and `LOG_CHANNEL=stderr`. The container uses Render's assigned HTTPS URL when `APP_URL` is blank or still contains the example URL, then runs Laravel migrations before serving requests.

See the [Render Laravel guide](https://render.com/docs/deploy-php-laravel-docker) and [root directory settings](https://render.com/docs/monorepo-support).

#### Import all departments on startup

With the normal XAMPP `.env` active and the same `APP_KEY` in `.env.production` as in Render, run this from the app folder:

```powershell
php artisan scores:export-deployment
```

The command writes `storage/app/private/scoreviewer-scores.enc`. In Render's **Environment → Secret Files**, create a file named `scoreviewer-scores.enc` and paste the entire encrypted file. In **Environment Variables**, set `DB_SCHEMA=scoreviewer_app` and `DB_PGSQL_DISABLE_PREPARES=true` and use the direct Neon connection string for `DB_URL`. The Blueprint provides the first two settings for new services. Deploy the latest `main`.

Startup creates Laravel's tables in `scoreviewer_app`, imports missing scores with the hosted key, and records the snapshot so restarts skip it. Existing scores in that schema take priority over a later snapshot. Raw tables under `public` remain available as a backup. In Neon's Tables panel, switch the schema selector to `scoreviewer_app` to inspect the results. Keep the encrypted snapshot and `.env.production` private.

The private schema requires a personal access code in addition to the student's class and original Student ID. Create a hosted administrator with the following command after `.env.production` contains the hosted connection and private-schema settings. Use a new email and strong password for deployment.

```powershell
& 'C:\xampp\php\php.exe' -d extension=pdo_pgsql artisan admin:create your-email@example.com --env=production
```

Sign in at `/admin`, choose a class under **Student access codes**, and click **Download new codes**. The CSV contains codes for scores that do not already have one. Import the Student ID column as text if you open the file with spreadsheet software. Send each code privately to its student and keep the CSV out of source control. If a code is lost, open that student's score in **Edit** and issue a replacement.

See [Render Secret Files](https://render.com/docs/configure-environment-variables#secret-files).

### Deploy a demo to Alwaysdata Free

Use an Alwaysdata Free account for a noncommercial demo. Select PHP 8.3 under **Environment → PHP**, and confirm `php -v` over SSH. Under **Databases → MySQL**, create a dedicated database and give its user permissions on that database. Use the database host and names shown in the control panel.

Upload the source archive over SFTP to your account home directory. In this example it is named `scoreviewer-alwaysdata.zip`. Extract it into a fresh directory outside the site's existing document root.

```sh
mkdir "$HOME/scoreviewer"
unzip "$HOME/scoreviewer-alwaysdata.zip" -d "$HOME/scoreviewer"
cd "$HOME/scoreviewer/finals-scoreviewer"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
composer check-platform-reqs --no-dev
umask 077
cp -n .env.example .env
chmod 600 .env
```

Edit `.env` over SSH and use the assigned HTTPS address and the database credentials from the control panel.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://YOUR_ACCOUNT.alwaysdata.net
TRUST_HOSTING_PROXY=true
DB_CONNECTION=mysql
DB_HOST=mysql-YOUR_ACCOUNT.alwaysdata.net
DB_PORT=3306
DB_DATABASE=YOUR_DATABASE
DB_USERNAME=YOUR_DATABASE_USER
DB_PASSWORD="YOUR_DATABASE_PASSWORD"
SESSION_SECURE_COOKIE=true
```

For this new demo database, generate an application key once and load the bundled synthetic records. Keep that key for future releases.

```sh
php artisan key:generate --force
php artisan migrate --force
php artisan scores:import database/sample-scores.csv
php artisan admin:create your-email@example.com
php artisan optimize
```

Under **Web → Sites**, choose a PHP site at your assigned `alwaysdata.net` address. Use `/home/YOUR_ACCOUNT/scoreviewer/finals-scoreviewer/public` as the document root and enable HTTP-to-HTTPS redirection. Verify that HTTPS serves `/up`, `/` looks up the synthetic `00001` record under **BSIT 1**, and `/admin` prompts for the demo administrator's sign-in. Use a fresh password for the hosted administrator.

The proxy option accepts the URL scheme and client IP headers that Alwaysdata sets at its edge. Enable it only when the application's web server receives traffic exclusively through a proxy that strips client-supplied copies of those headers. See [Alwaysdata PHP hosting](https://help.alwaysdata.com/en/docs/web-hosting/languages/php/configuration/), [MariaDB settings](https://help.alwaysdata.com/en/docs/web-hosting/databases/mariadb/), and [the HTTP stack](https://help.alwaysdata.com/en/docs/web-hosting/sites/http-stack/).
