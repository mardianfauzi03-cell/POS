DB Credentials & Security Notes

- Database: pos_beras
- Application DB user: pos_user
- Temporary password (change immediately): pos_pass_2026!
- Root user used for import: root (password previously used: kmzway87aa)

Actions performed
- Imported backup into `pos_beras` from D:\a\bckpos 20260122 2247.sql
- Created DB user `pos_user` and granted privileges on `pos_beras`
- Updated application config: `db.php` now uses `pos_user` (file: db.php)
- Commented out `skip-networking` in MariaDB `my.ini` and restarted service so TCP connections are available.

Recommended next steps
1. Change `pos_user` password to a strong secret immediately:
   - SQL: ALTER USER 'pos_user'@'localhost' IDENTIFIED BY '<NEW_STRONG_PASSWORD>';
   - or from shell:
     & 'C:\Program Files\MariaDB 12.1\bin\mysql.exe' -u root -p -e "ALTER USER 'pos_user'@'localhost' IDENTIFIED BY '<NEW_STRONG_PASSWORD>'; FLUSH PRIVILEGES;"
2. Do NOT commit credentials to version control. Store DB credentials in a secure secrets store or use environment variables.
3. Remove this file or move it to a secure location after you have recorded the new password.
4. If this server is exposed publicly, restrict MariaDB bind-address or firewall to allow only trusted hosts.
5. Consider removing remote root access and use a dedicated admin account for DB maintenance.

Quick commands
- Create/change user:
  & 'C:\Program Files\MariaDB 12.1\bin\mysql.exe' -u root -pkmzway87aa -e "CREATE USER 'pos_user'@'localhost' IDENTIFIED BY 'pos_pass_2026!'; GRANT ALL PRIVILEGES ON pos_beras.* TO 'pos_user'@'localhost'; FLUSH PRIVILEGES;"

- Verify connection from PHP (run in project root):
  & 'C:\xampp\php\php.exe' test_db_connection.php

Contact
- If you want, I can rotate the password now and update `db.php`, or implement environment-based config instead.
