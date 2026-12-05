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


if __name__ == "__main__":
    unittest.main()
