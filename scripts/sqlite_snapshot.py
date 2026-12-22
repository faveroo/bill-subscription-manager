"""Copy SQLite to a new file using the consistent online backup API."""
import argparse
import os
import sqlite3
from contextlib import closing
from pathlib import Path


def snapshot(source: Path, destination: Path) -> None:
    source, destination = source.resolve(), destination.absolute()
    if not source.is_file() or source == destination:
        raise ValueError("Choose an existing source and a different new destination")
    fd = os.open(destination, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
    os.close(fd)
    try:
        with closing(sqlite3.connect(source.as_uri() + "?mode=ro", uri=True)) as original:
            with closing(sqlite3.connect(destination)) as copied:
                original.backup(copied)
                if copied.execute("PRAGMA integrity_check").fetchall() != [("ok",)]:
                    raise ValueError("Snapshot failed SQLite integrity check")
                if copied.execute("PRAGMA foreign_key_check").fetchone() is not None:
                    raise ValueError("Snapshot contains a foreign-key violation")
    except BaseException:
        destination.unlink(missing_ok=True)
        raise


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description="Consistent SQLite backup/restore into a NEW file")
    parser.add_argument("source", type=Path)
    parser.add_argument("destination", type=Path)
    args = parser.parse_args()
    snapshot(args.source, args.destination)
    print("Snapshot created and integrity/foreign keys verified.")
