> [!CAUTION]
> This directory points to my private Python magic.
>
> It contains Deep Learning logic used by the Drupal module `jpf_algo`.

> [!NOTE]
> The base structure is public (as an example).
>
> You can create your own versioned Python file to implement your own logic.
>
> To get started, copy `versions/v5.py.example` → `versions/v5.py` (done by `ddev init`).

> [!TIP]
> This code is inspired by two public GitHub repositories, reviewed, adapted, and improved to fit my needs.
>
> You can take a look at them here:
>
> - [cent-patates](https://github.com/sitegui/cent-patates)
> - [Deep_Learning_et_le_Hasard](https://github.com/berba1995/Deep_Learning_et_le_Hasard)

---

## Algorithm Levels

All algorithm levels listed below are **already implemented privately**.  
They are **made public and integrated into the example progressively with each new release**.

### Level 1
Returns the balls with the highest draw percentage.

### Level 2
Takes into account the best day of the week for draws: balls whose best day is the next draw day come first,
then by draw percentage.

### Level 3
Considers recent draw frequency: after the best day of the week, the balls drawn the most over the last
100 draws come first, then by draw percentage.

### Level 4
Considers the date of the last draw: after the recent frequency, the most delayed balls come first
(whole number of average gaps between two outings elapsed since their last outing, at the date of the last draw),
then by draw percentage.

### Level 5
Takes “friend” balls into account (correlated numbers): the ranking is built ball by ball; after the delay,
the balls drawn the most together with the balls already chosen (over all the draws of the version) come first,
then by draw percentage. The lucky ball (separate drum) has no friends.

### Level 6
Balances the combination: among the best ranked balls, keeps the combinations whose sum lies in the most
frequent range of the observed draws, then balanced between even/odd and low/high numbers.
The sum range goes from the 20th to the 80th percentile of the sums of the version draws; balanced means
2 or 3 even balls and 2 or 3 low balls (1–24). Among the combinations of the 10 best ranked balls,
the one with the best ranks wins (pool widened to 12, then 15 balls, then the balance, then the sum relaxed).

### Level 7
Introduces weighted scoring: the criteria of the levels 1 to 5 are weighted instead of applied one after the other.
At each prediction, the version draws are replayed (each one with the statistics of the previous draws only,
after 100 draws) to measure how often each criterion ranked a drawn ball above an undrawn one; its weight is its
edge over chance (50 %), 0 when not better. Each ball scores the weighted sum of its percentile ranks for each
criterion; the order of the previous levels breaks the ties (and stays the ranking when no criterion beats chance).
The lucky ball has its own weights; the combination of level 6 is unchanged. The weights are returned with the prediction
and shown on the Drupal version page.

### Level 8 *(current release)*
Introduces machine learning with dynamic weights: the weights of the criteria are learned by a linear ranking model
(numpy), trained online on the duels between the drawn and the undrawn balls. While the version draws are replayed
(each one with the statistics of the previous draws only, after 100 draws), a gradient step after each draw
(logistic loss of the score differences) moves the weights toward the criteria that ranked the drawn balls first;
a weight never goes below 0. The learning rate is constant: the recent draws count the most (about the last 100)
and the weights change with every new draw. From 0, the first step follows the edge over chance of level 7; then the
duels already won count less, so a criterion redundant with the weighted ones gains less. The scoring of level 7 and
the combination of level 6 are unchanged.

### Level 9 *(next release)*
Adds new statistical indicators.

### Level 10
Achieves full AI autonomy.

---

## Architecture

`jean-pyarre` is an **internal JSON API** (Flask + Gunicorn): it only computes predictions.
Drupal (`jpf_algo`) renders the pages (`/algo`, `/algo/vN`), checks the access, saves the predictions.

| Endpoint                 | Auth   | Response                                          |
|--------------------------|--------|---------------------------------------------------|
| `GET /health`            | none   | `{"status": "ok"}`                                |
| `POST /<version>/prediction` `{"draw_day": "Saturday"}` | HMAC | `{"version": "v5", "balls": [...], "lucky": n, "weights": {...}}` |

### Engine contract

`versions/vN.py` exposes `predict(conn, draw_day) -> Prediction` (`versions/__init__.py`: classic balls, lucky ball,
weights of the ranking criteria by drum, e.g. `{"balls": {"day": 0.2, …}, "lucky": {…}}`, or `None`).
`draw_day` = English week day of the next draw (sent by Drupal, `jpf_store` `DrawCalendar`), `None` if unknown.
The connection is **read-only** (DB user with `SELECT` on `lotto_*` tables + read-only session):
Drupal validates and saves the prediction.

### Security

- Never exposed: no Nginx proxy, no published port; only Drupal calls it on the internal network
  (in DDEV, the shared `ddev_default` network reaches it too: the HMAC signature is the barrier).
- Requests **and** responses signed: HMAC-SHA256 of `METHOD\nPATH\nTIMESTAMP\nSHA256(BODY)`
  (`X-Jpf-Timestamp`, `X-Jpf-Signature`, ±30 s); a response is bound to its request
  (method `RESPONSE`, path = request signature). Missing/short key (< 32 chars) = everything rejected.
- Read-only DB user (`ddev algo-grants`), read-only container (root filesystem, non-root user,
  no capabilities), no debugger, JSON errors without details.

### Configuration

| Variable                          | DDEV                                   | Hosting                       |
|-----------------------------------|----------------------------------------|-------------------------------|
| `JPF_ALGO_API_KEY`                | `.ddev/secrets/algo_api_key`           | env var (Drupal + Python)     |
| `DB_PASSWORD`                     | `.ddev/secrets/algo_db_password`       | env var                       |
| `DB_HOST`, `DB_NAME`, `DB_USER`   | `db`, `db`, `algo`                     | env vars                      |
| `DB_PORT`                         | `3306`                                 | env var                       |
| `JPF_SECRETS_DIR`                 | `/run/secrets/jpf` (`.ddev/secrets`)   | secret files directory        |
| `JPF_ALGO_API_URL` (Drupal)       | `http://python:5000`                   | env var                       |
| `PYTHON_PORT`                     | `5000`                                 | env var                       |
| `GUNICORN_WORKERS`, `LOG_LEVEL`   | `2`, `INFO`                            | env vars                      |
| `GUNICORN_RELOAD`                 | `1` (code reloaded)                    | unset (never in production)   |

Secrets are generated by the DDEV post-start hook (`.ddev/config.hooks.yaml`, gitignored).
Production image: `.ddev/python/Containerfile` target `prod` (code baked, no dev tools).

### Quality

`ddev python-check`: app check (fails without engine), ruff (lint + format), mypy (strict), pytest, pip-audit
(also run by the CI, on the public example engine). The public example engine is checked too.
