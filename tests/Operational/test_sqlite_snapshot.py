import hashlib
import sqlite3
import tempfile
import unittest
from contextlib import closing
from pathlib import Path
from scripts.sqlite_snapshot import snapshot


class SQLiteSnapshotTest(unittest.TestCase):
    def test_round_trip_includes_committed_wal_and_never_overwrites(self):
        with tempfile.TemporaryDirectory() as temp:
            source, backup, restored = [Path(temp) / name for name in ("source.sqlite", "backup.sqlite", "restored.sqlite")]
            with closing(sqlite3.connect(source)) as live:
                self.assertEqual(live.execute("PRAGMA journal_mode=WAL").fetchone()[0], "wal")
                live.execute("CREATE TABLE occurrence (id INTEGER PRIMARY KEY, paid_cents INTEGER)")
                live.execute("INSERT INTO occurrence VALUES (1, 2390)")
                live.commit()
                self.assertTrue(Path(str(source) + "-wal").exists())
                snapshot(source, backup)
                snapshot(backup, restored)
                with closing(sqlite3.connect(restored)) as connection:
                    self.assertEqual(connection.execute("SELECT * FROM occurrence").fetchall(), [(1, 2390)])
                before = hashlib.sha256(backup.read_bytes()).digest()
                with self.assertRaises(FileExistsError):
                    snapshot(source, backup)
                self.assertEqual(hashlib.sha256(backup.read_bytes()).digest(), before)

    def test_reject_invalid_source_and_foreign_key_violation(self):
        with tempfile.TemporaryDirectory() as temp:
            source, backup = [Path(temp) / name for name in ("source.sqlite", "backup.sqlite")]
            with self.assertRaises(ValueError):
                snapshot(source, backup)
            self.assertFalse(backup.exists())
            with closing(sqlite3.connect(source)) as connection:
                connection.execute("CREATE TABLE owner (id INTEGER PRIMARY KEY)")
                connection.execute("CREATE TABLE child (owner_id INTEGER REFERENCES owner(id))")
                connection.execute("INSERT INTO child VALUES (42)")
                connection.commit()
            with self.assertRaisesRegex(ValueError, "foreign-key"):
                snapshot(source, backup)
            self.assertFalse(backup.exists())


if __name__ == "__main__":
    unittest.main()
