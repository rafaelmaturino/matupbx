"""Voicemail must use one storage backend, not two.

Asterisk 20 ships app_voicemail.so (file storage) and app_voicemail_odbc.so
(ODBC storage). Loading both makes one of them fail at startup and leaves the
appliance with an unpredictable voicemail backend.
"""
import unittest
from pathlib import Path


APP_ROOT = Path(__file__).resolve().parents[1]


class VoicemailConfigTests(unittest.TestCase):
    def test_file_backed_voicemail_is_not_loaded(self):
        modules = (APP_ROOT / "install/etc/asterisk/modules.conf").read_text(encoding="utf-8")
        self.assertIn("noload => app_voicemail.so", modules)
        self.assertIn("autoload=yes", modules)

    def test_voicemail_uses_odbc_storage(self):
        voicemail = (APP_ROOT / "install/etc/asterisk/voicemail.conf").read_text(
            encoding="utf-8"
        )
        self.assertIn("odbcstorage=snep", voicemail)
        self.assertIn("odbctable=voicemail_messages", voicemail)


if __name__ == "__main__":
    unittest.main()
