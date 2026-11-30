"""Create and seed the project's SQLite database."""
import argparse
from pathlib import Path
import json
import sqlite3
import subprocess

PROJECT_ROOT = Path(__file__).resolve().parents[1]
DEFAULT_DATABASE = PROJECT_ROOT.parent / "madar-anas-data" / "madar.sqlite3"


def load_defaults():
    result = subprocess.check_output(
        [
            "node",
            "-e",
            "global.window = {}; require('./site-data.js'); "
            "console.log(JSON.stringify(window.MadarData.defaults()));",
        ],
        cwd=PROJECT_ROOT,
        encoding="utf-8",
    )
    return json.loads(result)


def initialize(connection):
    with connection:
        connection.execute("BEGIN IMMEDIATE")
        version = connection.execute("PRAGMA user_version").fetchone()[0]
        if version == 1:
            return
        if version != 0:
            raise ValueError(f"Unsupported database schema version: {version}")

        defaults = load_defaults()
        connection.execute("""
            CREATE TABLE content (
                kind TEXT NOT NULL CHECK (kind IN ('programs', 'services')),
                id TEXT NOT NULL CHECK (length(id) > 0),
                title TEXT NOT NULL CHECK (length(trim(title)) > 0),
                category TEXT NOT NULL,
                description TEXT NOT NULL CHECK (length(trim(description)) > 0),
                published INTEGER NOT NULL CHECK (published IN (0, 1)),
                position INTEGER NOT NULL CHECK (position >= 0),
                PRIMARY KEY (kind, id)
            )
        """)
        connection.execute("""
            CREATE TABLE contact_settings (
                id INTEGER PRIMARY KEY CHECK (id = 1),
                email TEXT NOT NULL,
                instagram TEXT NOT NULL,
                address TEXT NOT NULL,
                whatsapp TEXT NOT NULL
            )
        """)
        connection.executemany(
            """INSERT INTO content (kind, id, title, category, description, published, position)
               VALUES (?, ?, ?, ?, ?, ?, ?)""",
            (
                (kind, item["id"], item["title"], item["category"], item["description"],
                 int(item["published"]), position)
                for kind in ("programs", "services")
                for position, item in enumerate(defaults[kind])
            ),
        )
        connection.execute(
            """INSERT INTO contact_settings (id, email, instagram, address, whatsapp)
               VALUES (1, :email, :instagram, :address, :whatsapp)""",
            defaults["settings"],
        )
        connection.execute("PRAGMA user_version = 1")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--path", type=Path, default=DEFAULT_DATABASE)
    args = parser.parse_args()
    database = args.path.expanduser().resolve()
    if database.is_relative_to(PROJECT_ROOT):
        parser.error("Use a database path outside the repository served by the static web server.")

    try:
        database.parent.mkdir(parents=True, exist_ok=True)
        connection = sqlite3.connect(database)
        try:
            initialize(connection)
        finally:
            connection.close()
    except (OSError, sqlite3.Error, subprocess.CalledProcessError, ValueError) as error:
        parser.exit(1, f"Database setup failed: {error}\n")

    print(database)


if __name__ == "__main__":
    main()
