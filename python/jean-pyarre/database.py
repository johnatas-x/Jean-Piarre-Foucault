"""Read-only connection of the engines to the Drupal database."""

import os
from contextlib import closing

import mysql.connector
from mysql.connector.abstracts import MySQLConnectionAbstract
from mysql.connector.pooling import PooledMySQLConnection

from config import read_secret

type Connection = MySQLConnectionAbstract | PooledMySQLConnection


def connection_params() -> dict[str, str | int]:
    return {
        "database": os.environ.get("DB_NAME", "db"),
        # Read-only user (SELECT on lotto_* tables, see .ddev/commands/db/algo-grants).
        "user": os.environ.get("DB_USER", "algo"),
        "password": read_secret("algo_db_password", "DB_PASSWORD"),
        "host": os.environ.get("DB_HOST", "db"),
        "port": int(os.environ.get("DB_PORT", "3306")),
        "connection_timeout": 5,
        # The connection timeout only covers the handshake: a stuck query would hold the worker
        # until the Gunicorn timeout (120 s).
        "read_timeout": 30,
        "write_timeout": 30,
    }


def get_connection() -> Connection:
    """Open a connection whose session is read-only (second barrier after the grants)."""
    conn = mysql.connector.connect(**connection_params())
    try:
        with closing(conn.cursor()) as cursor:
            cursor.execute("SET SESSION TRANSACTION READ ONLY")
    except mysql.connector.Error:
        conn.close()
        raise
    return conn
