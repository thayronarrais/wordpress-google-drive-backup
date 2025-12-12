# WordPress Google Drive Backup

Automated backup system for WordPress that exports the database, compresses all site files, and uploads to Google Drive with date-based organization.

## Features

- Full MySQL database export via `mysqldump`
- WordPress files compression in ZIP format
- Automatic upload to Google Drive using API v3
- Folder organization by Year/Month on Google Drive
- Resumable upload in 10MB chunks (ideal for large files)
- Automatic cleanup keeping only the 7 most recent backups (local and Drive)
- Progress bar during compression and upload

## Requirements

- PHP 7.4 or higher
- PHP Extensions: `zip`, `curl`, `json`
- MySQL/MariaDB with access to `mysqldump` command
- Google account with access to Google Cloud Console

## Installation

### 1. Clone the Repository

```bash
git clone https://github.com/your-username/wordpress-google-drive-backup.git
cd wordpress-google-drive-backup
```

### 2. Configure Google Cloud

#### 2.1 Create Project in Google Cloud Console

1. Go to [Google Cloud Console](https://console.cloud.google.com/)
2. Click **Select a project** > **New Project**
3. Name your project and click **Create**

#### 2.2 Enable Google Drive API

1. In the sidebar, go to **APIs & Services** > **Library**
2. Search for "Google Drive API"
3. Click **Google Drive API** and then **Enable**

#### 2.3 Configure OAuth Consent Screen

1. Go to **APIs & Services** > **OAuth consent screen**
2. Select **External** and click **Create**
3. Fill in the required fields:
   - App name: `WordPress Backup`
   - User support email: your email
   - Developer contact email: your email
4. Click **Save and Continue**
5. In **Scopes**, click **Add or Remove Scopes**
6. Add the scope: `https://www.googleapis.com/auth/drive.file`
7. Continue until finished

#### 2.4 Create OAuth 2.0 Credentials

1. Go to **APIs & Services** > **Credentials**
2. Click **Create Credentials** > **OAuth client ID**
3. Application type: **Web application**
4. Name: `WordPress Backup Client`
5. In **Authorized redirect URIs**, add:
   ```
   https://developers.google.com/oauthplayground
   ```
6. Click **Create**
7. Download the JSON file and rename it to `credentials.json`
8. Place the `credentials.json` file in the project root

### 3. Initial Authentication (Generate Token)

Run the authentication script via terminal:

```bash
php google-auth.php
```

The script will:

1. **Display an authorization link** - Copy and open in browser
2. **Request permissions** - Log in with your Google account and authorize access
3. **Display a code** - Copy the authorization code shown
4. **Ask for the code** - Paste the code in the terminal when prompted
5. **Generate token.json** - The file will be created automatically

Example execution:

```
=== Google Drive Authentication ===

1. Open the link below in your browser:
https://accounts.google.com/o/oauth2/auth?response_type=code&client_id=...

2. Log in and authorize the application

3. Copy the authorization code displayed

Enter the authorization code: 4/0AfJo...

Token successfully saved to: token.json
```

### 4. Configure the Backup Script

Edit the `backup-wp.php` file and configure the variables:

```php
// Database Settings
$db_host = 'localhost';
$db_user = 'your_mysql_user';
$db_pass = 'your_mysql_password';
$db_name = 'database_name';

// Backup Settings
$backup_dir = dirname(__DIR__) . '/backup';  // Local backup folder
$max_backups = 7;                             // Number of backups to keep
$site_name = 'MySiteBackup';                  // Root folder name on Google Drive
$wp_path = __DIR__;                           // WordPress path (files to compress)
```

## Usage

### Run Manually

```bash
php backup-wp.php
```

Expected output:

```
=== Starting Backup ===
Timezone: Europe/Lisbon
Date: 2025-12-12 14:30:00

[1/5] Exporting database...
      File: db-2025-12-12-143000.sql (15.2 MB)
      Time: 3.45s

[2/5] Compressing files...
      [##########] 100%
      File: 2025-12-12-14-30.zip (245.8 MB)
      Time: 45.23s

[3/5] Uploading to Google Drive...
      [##########] 100%
      Speed: 2.5 MB/s
      Time: 98.32s

[4/5] Cleaning temporary files...
      OK

[5/5] Managing local backups...
      Backups kept: 7

=== Backup Complete ===
Local: /backup/2025-12-12-14-30.zip
Drive: MySiteBackup/2025/December/2025-12-12.zip
Total time: 147.00s
```

### Schedule with Cron (Linux)

To run daily backup at 3 AM:

```bash
crontab -e
```

Add the line:

```
0 3 * * * /usr/bin/php /path/to/backup-wp.php >> /var/log/backup-wp.log 2>&1
```

### Schedule with Task Scheduler (Windows)

1. Open **Task Scheduler**
2. Click **Create Basic Task**
3. Configure:
   - Name: `WordPress Backup`
   - Trigger: Daily at 03:00
   - Action: Start a program
   - Program: `C:\laragon\bin\php\php-8.x\php.exe`
   - Arguments: `C:\path\to\backup-wp.php`

## Google Drive Structure

Backups are automatically organized:

```
Google Drive/
└── MySiteBackup/
    ├── 2024/
    │   ├── November/
    │   │   ├── 2024-11-15.zip
    │   │   └── 2024-11-30.zip
    │   └── December/
    │       └── 2024-12-31.zip
    └── 2025/
        └── January/
            ├── 2025-01-07.zip
            └── 2025-01-14.zip
```

## Project Files

| File | Description |
|------|-------------|
| `backup-wp.php` | Main script that orchestrates the entire backup process |
| `google-auth.php` | Script for initial OAuth2 authentication |
| `google-drive-upload.php` | Google Drive upload functions |
| `credentials.json` | Google Cloud OAuth2 credentials (create manually) |
| `token.json` | Access tokens (generated automatically) |

## Security

### Sensitive Files

The following files contain confidential information and should **NEVER be committed**:

- `credentials.json` - Contains Google Cloud client_id and client_secret
- `token.json` - Contains Google Drive access tokens

The `.gitignore` file is already configured to ignore these files.

### Best Practices

1. **Keep credentials out of the repository** - Use `.gitignore`
2. **Restrict file permissions**:
   ```bash
   chmod 600 credentials.json token.json
   ```
3. **Use environment variables** for database credentials (optional):
   ```php
   $db_pass = getenv('DB_PASSWORD');
   ```
4. **Revoke tokens** if you suspect compromise at [Google Security](https://myaccount.google.com/permissions)

## Troubleshooting

### Error: "Token expired" or "Invalid credentials"

The access token expires after 1 hour, but the script uses refresh_token automatically. If it persists:

1. Delete the `token.json` file
2. Run `php google-auth.php` again

### Error: "mysqldump command not found"

Make sure MySQL is in the system PATH or use the full path:

```php
$mysqldump = 'C:/laragon/bin/mysql/mysql-8.0/bin/mysqldump.exe';
```

### Error: "ZipArchive class not found"

Enable the zip extension in php.ini:

```ini
extension=zip
```

### Slow upload

The script uses 10MB chunks. For slow connections, you can reduce it in `google-drive-upload.php`:

```php
$chunkSize = 5 * 1024 * 1024; // 5MB
```

## License

MIT License
