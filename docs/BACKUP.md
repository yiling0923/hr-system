# Backups

`php artisan hr:backup` saves `storage/app/backups/hr-backup-YYYYMMDD-HHMMSS.zip` with the whole database and every uploaded file. The newest 14 are kept (`HR_BACKUP_KEEP`). To save them somewhere else, set `HR_BACKUP_PATH` in `.env` (for example a folder on another drive or a synced cloud folder).

It also runs by itself at 02:00 every night, but only if the Laravel scheduler is running:

* **Windows (XAMPP):** Task Scheduler, new task, repeat every 1 minute, action `C:\xampp\php\php.exe` with arguments `artisan schedule:run`, start in `C:\xampp\htdocs\hr-system`.
* **Linux server:** `* * * * * cd /path/to/hr-system && php artisan schedule:run >> /dev/null 2>&1`

With MySQL the server needs `mysqldump`; if it is not on the path set `HR_MYSQLDUMP` to its full path.

HR can also press Back Up Now and download a backup in Settings.

**Restore:** stop the system, put the database back (SQLite: copy `database.sqlite` from the zip over `database/database.sqlite`; MySQL: import `database.sql`) and copy the `files` folder from the zip into `storage/app/private`.
