import re
import unittest
from pathlib import Path


APP_ROOT = Path(__file__).resolve().parents[1]
CONFIG_TEXT = (APP_ROOT / "application.ini").read_text(encoding="utf-8")


def section_value(section, key):
    section_match = re.search(
        rf"^\[{re.escape(section)}(?:\s*:\s*[^]]+)?\]\s*$([\s\S]*?)(?=^\[|\Z)",
        CONFIG_TEXT,
        re.MULTILINE,
    )
    if section_match is None:
        return None
    value_match = re.search(
        rf"^{re.escape(key)}\s*=\s*(\S+)\s*$",
        section_match.group(1),
        re.MULTILINE,
    )
    return value_match.group(1) if value_match else None


class ProductionConfigTests(unittest.TestCase):
    def test_production_hides_exception_details(self):
        self.assertEqual(
            "0",
            section_value("production", "resources.frontController.params.displayExceptions"),
        )

    def test_development_keeps_exception_details_enabled(self):
        self.assertEqual(
            "1",
            section_value("development", "resources.frontController.params.displayExceptions"),
        )


if __name__ == "__main__":
    unittest.main()
