"""Create and seed the project's MySQL database."""
import argparse
import json
import os
from pathlib import Path
import re
import sqlite3
import subprocess

import pymysql

PROJECT_ROOT = Path(__file__).resolve().parents[1]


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


def read_legacy_database(path):
    connection = sqlite3.connect(path.resolve().as_uri() + "?mode=ro", uri=True)
    try:
        connection.execute("BEGIN")
        connection.row_factory = sqlite3.Row
        if connection.execute("PRAGMA user_version").fetchone()[0] != 1:
            raise ValueError("Expected a version 1 Madar SQLite database.")
        settings = connection.execute(
            "SELECT email, instagram, address, whatsapp FROM contact_settings WHERE id = 1"
        ).fetchone()
        if settings is None:
            raise ValueError("The legacy database has no contact settings.")
        rows = connection.execute(
            "SELECT kind, id, title, category, description, published, position "
            "FROM content ORDER BY kind, position, id"
        ).fetchall()
        return rows, dict(settings)
    finally:
        connection.close()


def initialize(connection, source):
    with connection.cursor() as cursor:
        # MySQL commits DDL implicitly. Run it before the transaction that imports data.
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS content (
                kind ENUM('programs', 'services') NOT NULL,
                id TEXT NOT NULL CHECK (CHAR_LENGTH(id) > 0),
                id_hash BINARY(32) GENERATED ALWAYS AS (UNHEX(SHA2(id, 256))) STORED,
                title TEXT NOT NULL CHECK (CHAR_LENGTH(TRIM(title)) > 0),
                category TEXT NOT NULL,
                description TEXT NOT NULL CHECK (CHAR_LENGTH(TRIM(description)) > 0),
                published TINYINT NOT NULL CHECK (published IN (0, 1)),
                position INT UNSIGNED NOT NULL,
                UNIQUE KEY content_identity (kind, id_hash),
                KEY content_order (kind, position)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin
        """)
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS contact_settings (
                id TINYINT PRIMARY KEY CHECK (id = 1),
                email TEXT NOT NULL,
                instagram TEXT NOT NULL,
                address TEXT NOT NULL,
                whatsapp TEXT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        """)
        cursor.execute("""
            CREATE TABLE IF NOT EXISTS madar_schema (
                id TINYINT PRIMARY KEY CHECK (id = 1),
                version SMALLINT UNSIGNED NOT NULL
            ) ENGINE=InnoDB
        """)

        connection.begin()
        try:
            cursor.execute(
                "INSERT INTO madar_schema (id, version) VALUES (1, 0) "
                "ON DUPLICATE KEY UPDATE version = version"
            )
            cursor.execute("SELECT version FROM madar_schema WHERE id = 1 FOR UPDATE")
            version = cursor.fetchone()[0]
            if version == 1:
                if source:
                    raise ValueError("SQLite import requires a fresh MySQL database.")
                connection.commit()
                return False
            if version != 0:
                raise ValueError(f"Unsupported MySQL schema version: {version}.")

            if source:
                rows, settings = read_legacy_database(source)
            else:
                defaults = load_defaults()
                rows = [
                    (kind, item["id"], item["title"], item["category"], item["description"],
                     int(item["published"]), position)
                    for kind in ("programs", "services")
                    for position, item in enumerate(defaults[kind])
                ]
                settings = defaults["settings"]

            cursor.executemany(
                """INSERT INTO content (kind, id, title, category, description, published, position)
                   VALUES (%s, %s, %s, %s, %s, %s, %s)""",
                [tuple(row) for row in rows],
            )
            cursor.execute(
                """INSERT INTO contact_settings (id, email, instagram, address, whatsapp)
                   VALUES (1, %(email)s, %(instagram)s, %(address)s, %(whatsapp)s)""",
                settings,
            )
            cursor.execute("UPDATE madar_schema SET version = 1 WHERE id = 1")
            connection.commit()
            return True
        except Exception:
            connection.rollback()
            raise


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--from-sqlite", type=Path, help="Import an existing Madar SQLite database.")
    args = parser.parse_args()
    database = os.getenv("MADAR_MYSQL_DATABASE", "madar")
    if not re.fullmatch(r"[A-Za-z0-9_]{1,64}", database):
        parser.error("MADAR_MYSQL_DATABASE must contain 1–64 ASCII letters, digits, or underscores.")
    user = os.getenv("MADAR_MYSQL_USER")
    password = os.getenv("MADAR_MYSQL_PASSWORD")
    if not user or not password:
        parser.error("Set MADAR_MYSQL_USER and MADAR_MYSQL_PASSWORD.")
    host = os.getenv("MADAR_MYSQL_HOST", "127.0.0.1")
    ca = os.getenv("MADAR_MYSQL_SSL_CA")
    if host not in {"127.0.0.1", "::1", "localhost"} and not ca:
        parser.error("Set MADAR_MYSQL_SSL_CA when connecting to a remote MySQL server.")
    options = {"ssl_ca": ca, "ssl_verify_cert": True, "ssl_verify_identity": True} if ca else {}

    try:
        port = int(os.getenv("MADAR_MYSQL_PORT", "3306"))
        config = dict(host=host, port=port, user=user, password=password, charset="utf8mb4",
                      connect_timeout=10, **options)
        try:
            connection = pymysql.connect(database=database, **config)
        except pymysql.err.OperationalError as error:
            if error.args[0] != 1049:
                raise
            with pymysql.connect(autocommit=True, **config) as bootstrap:
                with bootstrap.cursor() as cursor:
                    cursor.execute(f"CREATE DATABASE IF NOT EXISTS `{database}` CHARACTER SET utf8mb4")
            connection = pymysql.connect(database=database, **config)
        with connection:
            created = initialize(connection, args.from_sqlite)
    except (OSError, sqlite3.Error, subprocess.CalledProcessError, ValueError, pymysql.MySQLError) as error:
        parser.exit(1, f"MySQL setup failed: {error}\n")

    print(f"{database}: {'initialized' if created else 'already initialized'}")


if __name__ == "__main__":
    main()
