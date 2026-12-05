"""The rebranded include prefix must resolve to the SNEP implementation.

The application and the AGI scripts load classes as ``MatuPBX/Config.php``.
The files kept their original ``lib/Snep`` location during the fork, so the
``lib/MatuPBX`` symlink is what makes every include resolve at runtime.
"""
import unittest
from pathlib import Path


APP_ROOT = Path(__file__).resolve().parents[1]


class IncludePathTests(unittest.TestCase):
    def test_matupbx_include_prefix_resolves(self):
        prefix = APP_ROOT / "lib/MatuPBX"
        self.assertTrue(prefix.exists(), "lib/MatuPBX must exist")
        self.assertTrue(
            (prefix / "Config.php").is_file(),
            "MatuPBX/Config.php must resolve to lib/Snep/Config.php",
        )

    def test_both_legacy_and_rebranded_prefixes_are_available(self):
        self.assertTrue((APP_ROOT / "lib/Snep/Config.php").is_file())
        self.assertTrue((APP_ROOT / "lib/MatuPBX/Config.php").is_file())


if __name__ == "__main__":
    unittest.main()
