from flask import Blueprint, render_template


def create_legacy_blueprint(version: str, end_date: str) -> Blueprint:
    """Build the blueprint of a closed lottery version (no prediction engine)."""
    blueprint = Blueprint(version, __name__)

    @blueprint.get("/")
    def index():
        return render_template("legacy.html", version=version, end_date=end_date)

    return blueprint
