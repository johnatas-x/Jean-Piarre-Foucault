from contextlib import closing
from flask import Flask, render_template, Blueprint
from werkzeug.middleware.proxy_fix import ProxyFix
from pathlib import Path
from typing import Optional
import importlib.util
import logging
import sys

from database import get_connection

BASE_DIR = Path(__file__).resolve().parent

logger = logging.getLogger(__name__)


class DBManager:
    def get_versions(self) -> list[str]:
        with closing(get_connection()) as conn:
            with closing(conn.cursor()) as cursor:
                cursor.execute("SELECT version FROM lotto_versions")
                return [row[0] for row in cursor.fetchall()]


class VersionManager:
    def __init__(self, versions_dir: str | Path) -> None:
        self.versions_dir = Path(versions_dir)

    def load_module(self, version: str) -> Optional[object]:
        module_path = self.versions_dir / f"{version}.py"
        if not module_path.is_file():
            return None

        spec = importlib.util.spec_from_file_location(version, module_path)
        if not spec or not spec.loader:
            return None

        module = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(module)

        return module

    def register_all_blueprints(self, app: Flask) -> None:
        for file in sorted(self.versions_dir.glob("*.py")):
            version = file.stem
            module = self.load_module(version)
            if not module:
                continue
            bp = getattr(module, "blueprint", None)
            if isinstance(bp, Blueprint):
                bp.url_prefix = f"/algo/{version}"
                app.register_blueprint(bp)


def create_app() -> Flask:
    app = Flask(__name__, root_path=str(BASE_DIR))
    # Nginx sends the Drupal language prefix (e.g. /fr) as X-Forwarded-Prefix:
    # generated URLs keep it.
    app.wsgi_app = ProxyFix(app.wsgi_app, x_for=0, x_proto=0, x_host=0, x_port=0, x_prefix=1)
    db_manager = DBManager()
    version_manager = VersionManager(BASE_DIR / "versions")
    version_manager.register_all_blueprints(app)

    def get_active_versions() -> set[str]:
        return set(db_manager.get_versions())

    @app.route("/algo")
    def algo():
        active_versions = get_active_versions()
        logger.debug("Active: %s", active_versions)
        logger.debug("Blueprints: %s", list(app.blueprints.keys()))
        available_versions = [
            bp for bp in app.blueprints.keys()
            if bp.split(".")[-1] in active_versions
        ]
        logger.debug("Available: %s", available_versions)
        return render_template("algo.html", versions=available_versions)

    return app


def check() -> int:
    """Build the app (no DB access) to validate imports, blueprints and templates."""
    app = create_app()
    for template in app.jinja_env.list_templates():
        app.jinja_env.get_template(template)
    print(f"Check mode: application built successfully ({', '.join(app.blueprints)})")
    return 0


if __name__ == "__main__":
    if "--check" in sys.argv:
        sys.exit(check())
    create_app().run()
