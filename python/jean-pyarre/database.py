import os

import mysql.connector


def connection_params() -> dict[str, str | int]:
    return {
        "database": os.environ.get("DB_NAME", "db"),
        "user": os.environ.get("DB_USER", "db"),
        "password": os.environ.get("DB_PASSWORD", "db"),
        "host": os.environ.get("DB_HOST", "db"),
        "port": int(os.environ.get("DB_PORT", "3306")),
    }


def get_connection() -> mysql.connector.MySQLConnection:
    return mysql.connector.connect(**connection_params())
