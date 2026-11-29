# Finals ScoreViewer

Laravel 12 and PHP 8.2.4 for LSPU's AY 2026–2027 first semester written exam. Students enter their original ID to view one score out of 50.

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

Select XAMPP PHP as above. Start MySQL in XAMPP and create the `finals_scoreviewer` database in phpMyAdmin. From the app folder, install dependencies and create your local environment file.

```powershell
composer install
Copy-Item .env.example .env
```

Update `DB_USERNAME` and `DB_PASSWORD` in `.env` if your local MySQL credentials differ from the defaults. Then generate the app key and set up the database.

```powershell
php artisan key:generate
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

### Deploy to Railway with TiDB Cloud

1. In TiDB Cloud, open **Connect** for your instance and copy the public hostname, port, and complete database username. TiDB Cloud Starter typically uses port `4000` and a username with an instance prefix. Create the `finals_scoreviewer` database in TiDB and use an account with permission to run migrations on it.
2. In Railway, create a service from this GitHub repository on `main`. Set the service **Root Directory** to `/` and the healthcheck path to `/up`. The repository-root Dockerfile builds the app from `finals-scoreviewer/`. Clear any custom start command so the container can run migrations and start Apache.
3. In **Variables → RAW Editor**, add these settings. Replace the placeholders with your own values. Keep credentials in Railway's variables and your ignored local `.env.production`.

```dotenv
APP_NAME="Finals ScoreViewer"
APP_ENV=production
APP_DEBUG=false
APP_KEY=<Laravel application key>
TRUST_HOSTING_PROXY=true
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=sync
LOG_CHANNEL=stderr
SCOREVIEWER_FILE_ONLY=false
DB_CONNECTION=mysql
DB_HOST=<TiDB public hostname>
DB_PORT=4000
DB_DATABASE=finals_scoreviewer
DB_USERNAME=<TiDB username including the prefix>
DB_PASSWORD=<TiDB password>
MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt
```

For a fresh database, generate an application key locally with `php artisan key:generate --show`. If you are moving encrypted score records, retain the application key that was used to encrypt them. Remove any leftover Neon `DB_URL` variable. The Docker image includes the CA bundle used to verify the TiDB server certificate.

4. Deploy the service, then generate a public domain under **Settings → Networking**. Leave `APP_URL` unset so the app can use the Railway domain, and redeploy if you created the domain after the first deployment. The default container port is `10000`.
5. Open `/up` to check the deployment and `/admin/login` to check the admin page. Startup creates the tables in TiDB. To create the first administrator, open a Railway service shell with `railway ssh` and run `php artisan admin:create your-email@example.com`. To try the app with synthetic data, run `php artisan scores:import database/sample-scores.csv` in that shell.

See the [TiDB Cloud TLS guide](https://docs.pingcap.com/tidbcloud/secure-connections-to-serverless-clusters/) and [Railway deployment guide for monorepos](https://docs.railway.com/deployments/monorepo).

If the build log mentions Railpack, verify that the deployment uses a commit with the repository-root `Dockerfile`. Clear any custom Dockerfile path pointing into `finals-scoreviewer/`, then redeploy. The build log should say `Using detected Dockerfile!`.

### Deploy a demo to Render

In Render, choose **New → Blueprint**, connect this GitHub repository, and select `main`. The repository's `render.yaml` defines the free Docker Web Service with `SCOREVIEWER_FILE_ONLY=true` and requests `APP_KEY` during setup.

For an existing Web Service, set the branch to `main`, clear the root directory to use the repository root, and set the Dockerfile path to `./Dockerfile`, the Docker build context to `.`, and the health check path to `/up`. Clear the Docker command to use the image's startup command.

On an existing service, set `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, and `LOG_CHANNEL=stderr`. When `DB_URL` is blank, the container automatically uses the encrypted CSV with file-backed sessions and rate limiting. Set `SCOREVIEWER_FILE_ONLY=true` to use the CSV even if a database URL is present. For PostgreSQL mode, set `SCOREVIEWER_FILE_ONLY=false`, `DB_CONNECTION=pgsql`, and a working `DB_URL`. Leave `APP_URL` blank to use Render's assigned HTTPS URL.

See the [Render Laravel guide](https://render.com/docs/deploy-php-laravel-docker) and [root directory settings](https://render.com/docs/monorepo-support).

#### Publish the read-only score snapshot

With the normal XAMPP `.env` active and the same `APP_KEY` in `.env.production` as in Render, run this from the app folder:

```powershell
php artisan scores:export-deployment --csv
```

The command exports every score from the local XAMPP database and writes the encrypted CSV to `storage/app/private/scoreviewer-scores.enc`. The optional `--csv` also saves a readable copy at `storage/app/private/scoreviewer-scores.csv`. The columns are `department`, `student_id`, and `written_score`. Treat student IDs as text when opening the CSV in a spreadsheet so leading zeros are preserved.

In Render's **Environment → Secret Files**, create or replace `scoreviewer-scores.enc` with the contents of the encrypted file. Keep the readable CSV local. The app validates the snapshot on startup and requires unique student numbers across classes.

Students enter their original student number, including any leading zeros or hyphens, and see a single matching score. Use the local XAMPP administrator to edit scores, then re-export the snapshot, replace the Render secret file, and redeploy. Keep the encrypted snapshot and `.env.production` private.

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
