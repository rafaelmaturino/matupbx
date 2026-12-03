"""Static security defaults of the shipped application.

These tests do not execute PHP (there is no interpreter in the build
container); they assert the invariants that the audit found broken, so a
regression shows up before the ISO is built.
"""
import re
import unittest
from pathlib import Path


APP_ROOT = Path(__file__).resolve().parents[1]

SHIPPED_CONFIGS = [
    "includes/setup.conf",
    "install/etc/asterisk/manager.conf",
    "install/etc/asterisk/ari.conf",
    "install/etc/asterisk/res_odbc.conf",
    "install/etc/odbc.ini",
    "install/database/database.sql",
]

FIRST_PARTY_DIRS = ["lib/Snep", "modules", "includes", "agi"]


def read(relative):
    return (APP_ROOT / relative).read_text(encoding="utf-8")


def first_party_php():
    for directory in FIRST_PARTY_DIRS:
        for path in (APP_ROOT / directory).rglob("*.php"):
            yield path


class ShippedCredentialTests(unittest.TestCase):
    def test_no_shared_password_ships_with_the_application(self):
        for relative in SHIPPED_CONFIGS:
            text = read(relative)
            self.assertNotIn("sneppass", text, f"{relative} still contains the shared credential")

    def test_credentials_are_placeholders(self):
        placeholders = {
            "includes/setup.conf": "CHANGEME_SETUP_CONF",
            "install/etc/asterisk/manager.conf": "CHANGEME_AMI_SECRET",
            "install/etc/asterisk/res_odbc.conf": "CHANGEME_ODBC_PASSWORD",
            "install/etc/odbc.ini": "CHANGEME_ODBC_PASSWORD",
            "install/database/database.sql": "CHANGEME_DB_PASSWORD",
        }
        for relative, marker in placeholders.items():
            self.assertIn(marker, read(relative), f"{relative} must ship {marker}")

    def test_seed_admin_cannot_log_in(self):
        seed = read("install/database/system_data.sql")
        match = re.search(r"VALUES \('admin','([^']*)'", seed)

        self.assertIsNotNone(match, "the admin seed row must be present")
        self.assertEqual("!", match.group(1), "the seeded hash must be unusable")

    def test_application_account_has_no_global_privileges(self):
        sql = read("install/database/database.sql")

        self.assertNotIn("GRANT ALL", sql)
        self.assertNotIn("WITH GRANT OPTION", sql)
        self.assertIn("ON `snep`.* TO 'snep'@'localhost'", sql)

    def test_asterisk_interfaces_listen_on_loopback_only(self):
        self.assertIn("bindaddr = 127.0.0.1", read("install/etc/asterisk/manager.conf"))
        self.assertIn("enabled=no", read("install/etc/asterisk/http.conf"))
        self.assertIn("enabled = no", read("install/etc/asterisk/ari.conf"))


class PasswordStorageTests(unittest.TestCase):
    def test_user_passwords_use_bcrypt(self):
        helper = read("lib/Snep/Password.php")

        self.assertIn("password_hash(", helper)
        self.assertIn("password_verify(", helper)
        self.assertIn("password_needs_rehash(", helper)

    def test_schema_wide_enough_for_bcrypt(self):
        schema = read("install/database/schema.sql")
        users_table = re.search(
            r"CREATE TABLE IF NOT EXISTS `users` \((.*?)\n\)",
            schema,
            re.DOTALL,
        )

        self.assertIsNotNone(users_table, "the users table must be declared")
        match = re.search(r"`password` VARCHAR\((\d+)\) NOT NULL", users_table.group(1))

        self.assertIsNotNone(match, "users.password must be declared")
        self.assertGreaterEqual(int(match.group(1)), 60, "a bcrypt hash needs 60 characters")

    def test_no_new_md5_password_storage(self):
        allowed = {"lib/Asterisk/AGI.php", "lib/Snep/Password.php",
                   "modules/default/controllers/ConferenceRoomsController.php"}
        offenders = []
        for path in first_party_php():
            relative = path.relative_to(APP_ROOT).as_posix()
            if relative in allowed:
                continue
            if re.search(r"md5\(", path.read_text(encoding="utf-8", errors="ignore")):
                offenders.append(relative)

        self.assertEqual([], offenders, "password hashing must go through Snep_Password")

    def test_login_queries_are_parameterized(self):
        controller = read("modules/default/controllers/AuthController.php")

        self.assertIn("->where('name = ?', $username)", controller)
        self.assertNotIn("md5($password)", controller)
        self.assertNotIn("WHERE name='$username'", controller)


class EndpointExposureTests(unittest.TestCase):
    def test_helper_endpoints_require_a_session(self):
        for name in ("ip_status_peers", "ip_status_trunks", "ip_status_queues"):
            text = read(f"includes/{name}.php")
            self.assertIn("session-guard.php", text, f"{name} must require an authenticated session")
            self.assertNotIn("echo 'ERROR: '", text, f"{name} must not echo driver errors")
            self.assertNotIn('echo $e->', text, f"{name} must not echo driver errors")
            if "PDOException" in text:
                self.assertIn("error_log(", text, f"{name} must log driver errors instead")

    def test_document_root_denies_configuration_files(self):
        htaccess = read(".htaccess")

        self.assertIn("Options -Indexes", htaccess)
        self.assertIn("Require all denied", htaccess)
        self.assertIn("sql", htaccess)

    def test_shell_commands_escape_uploaded_names(self):
        for relative in (
            "modules/default/controllers/CnlController.php",
            "modules/default/controllers/SoundFilesController.php",
            "modules/default/controllers/MusicOnHoldController.php",
            "lib/Snep/SoundFiles/Manager.php",
        ):
            text = read(relative)
            for line in text.splitlines():
                if "exec(" in line and "$" in line and "escapeshellarg" not in line:
                    self.fail(f"unescaped shell command in {relative}: {line.strip()}")


if __name__ == "__main__":
    unittest.main()
