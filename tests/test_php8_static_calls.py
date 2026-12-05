"""PHP 8 rejects static calls to instance methods.

The login controller calls Snep_Acl::getCaseSensitive() statically. The method
used no instance state, so it is part of the public contract now.
"""
import re
import unittest
from pathlib import Path


APP_ROOT = Path(__file__).resolve().parents[1]


class StaticCallTests(unittest.TestCase):
    def test_get_case_sensitive_is_static(self):
        acl = (APP_ROOT / "lib/Snep/Acl.php").read_text(encoding="utf-8")
        self.assertRegex(
            acl,
            r"public\s+static\s+function\s+getCaseSensitive\s*\(",
            "AuthController calls Snep_Acl::getCaseSensitive() statically",
        )

    def test_login_uses_the_method_statically(self):
        controller = (
            APP_ROOT / "modules/default/controllers/AuthController.php"
        ).read_text(encoding="utf-8")
        self.assertIn("Snep_Acl::getCaseSensitive", controller)

    def test_adduuid_fills_the_not_null_columns(self):
        manager = (APP_ROOT / "lib/Snep/Auth/Manager.php").read_text(encoding="utf-8")
        body = manager.split("public static function adduuid", 1)[1].split("\n    }", 1)[0]
        for column in ("uuid", "client_key", "api_key", "created"):
            self.assertIn(f"'{column}' =>", body, (
                f"itc_register.{column} is NOT NULL; the insert must supply it"
            ))

    def test_login_path_helpers_are_static(self):
        sources = {
            "lib/Snep/Usuario.php": ("encrypt", "decrypt"),
            "lib/Snep/Auth/Manager.php": (
                "getUser",
                "getPassword",
                "sendEmail",
                "addCode",
                "getUpdatePass",
                "adduuid",
            ),
            "lib/Snep/Locale.php": ("setExtensionsLanguage",),
            "lib/Snep/Config.php": ("getConfiguration",),
            "lib/Snep/Notifications.php": (
                "getAll",
                "getNoView",
                "getNotification",
                "setRead",
                "addNotification",
                "removeNotification",
            ),
            "lib/Snep/Request.php": ("http_context", "send_request", "parseHeaders"),
        }
        for relative, methods in sources.items():
            text = (APP_ROOT / relative).read_text(encoding="utf-8")
            for method in methods:
                self.assertRegex(
                    text,
                    rf"public\s+static\s+function\s+{method}\s*\(",
                    f"{relative}: {method} is called statically by AuthController",
                )


if __name__ == "__main__":
    unittest.main()
