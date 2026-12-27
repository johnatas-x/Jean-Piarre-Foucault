# 🧙 Jean-Piarre Foucault – *Will It Make You a Millionaire?*
*...probably not, but you’ll have a blast trying.*

## About the Project 🎩
Welcome to **Jean-Piarre Foucault** – the ultimate tool for predicting French lottery draws. Inspired by the legendary Jean-Pierre Foucault (yes, *that* one from *Who Wants to Be a Millionaire*) and powered by artificial intelligence, this project is here to make you question randomness itself.

This project combines **Docker**, **Python** (for the hidden logic and deep learning magic), and **Drupal 12** (for the web and database side, because, let’s face it, I’m pretty good at it).

## The Mystery of Python Magic 🧪✨
Do you *really* believe in randomness? Think again. This project’s secret sauce is a hefty dose of Python that digs into patterns the average eye can’t see. And here’s something to ponder:

- **49 identical balls** (of which we know the weight and size) spinning in the same jar, at the same speed, in the same room, handled by the same hands in the same order – does that really sound random?
- Some balls seem to **pop up more often** than others. A coincidence? Or a pattern waiting to be cracked?
- And what about those balls that love to come out **together** like old friends?

**Jean-Piarre Foucault** was built with these “coincidences” in mind. With our deep learning algorithms working in the background, it’s less about luck and more about *predictive insight*. Python doesn't believe in chance. Neither should you.

## Installation Guide – Only Three Easy Steps (out of Four) 🚀
1. **Install [DDEV](https://ddev.readthedocs.io/en/stable/users/install/)** – if you can handle *that*, the rest is cake.
2. **Clone the Repo** – like a pro.
3. Run `ddev init` – and watch as the magic unfolds!
4. Realize there’s a hidden **Step 4**: *Implementing your own prediction algorithm* (sorry, mine’s not included – I’ll make it public once I’m a millionaire 😆).

Voilà! You now have Jean-Piarre Foucault running locally… minus that small “predict the future” part. 😄

Need dev mode (no render cache, Twig debug)? `cp .ddev/files/settings.local.example.php web/sites/default/settings.local.php` then `ddev dr cr`. It's opt-in, so caches behave like production by default.

## Web Server: FrankenPHP 🧟
Drupal runs on [FrankenPHP](https://frankenphp.dev) (Caddy + PHP 8.5 ZTS) via the [ddev-frankenphp](https://github.com/ddev/ddev-frankenphp) add-on, in **classic mode**. Drupal-specific denials live in `.ddev/frankenphp/drupal.caddyfile`.

> [!NOTE]
> **Worker mode** (the real speed boost) will be enabled as soon as Drupal core supports it — see [#2218651](https://www.drupal.org/project/drupal/issues/2218651), [#3626107](https://www.drupal.org/project/drupal/issues/3626107) and [#3494917](https://www.drupal.org/project/drupal/issues/3494917).

## Drupal 12? Done. ✅
Running on **Drupal 12** with **Drush 15**, whose commands all live in core's `dr` now. Ultimate Cron has no Drupal 12 release yet, so it runs on its `2.x-dev` branch, patched with [MR !100](https://git.drupalcode.org/project/ultimate_cron/-/merge_requests/100) (its commands ported to `dr`).

> [!NOTE]
> Drush 15 drops `site:install` and `locale:*`: `ddev init` uses core's `dr install --existing-config` (patch of [#3638691](https://www.drupal.org/project/drupal/issues/3638691), extended to the database of `settings.php`) and `ddev trans-import` core's future `dr locale:*` commands (patch of [#3646414](https://www.drupal.org/project/drupal/issues/3646414)). Core releases no longer ship tests: `drupal/core` is installed from source (`preferred-install`).

## Quality Code? You Bet. 🔍
Run `ddev quality` to unleash the *“very hard”* quality check tools. If your code survives this, it's ready for anything.

You can also pass a comma-separated list of tasks as an argument — for example, `ddev quality phpcs,phpmd3` will run only the phpcs and phpmd3 tasks (unknown task names are silently ignored).

## Features 🖇️
- **Real FDJ Data** (shhh...) 📊: Yep, we’re grabbing real lotto draw data via an FDJ API call. Let’s keep this one between us.
- **Enhanced FDJ Stats Views** 📈: Enjoy views that are almost like FDJ’s… but better.
- **Random Number Predictions** 🎲: Because when it comes to the lottery, randomness is really all you need.

## Useful commands 📎
| Description             | Command                                       |
|-------------------------|-----------------------------------------------|
| Start project           | `ddev start`                                  |
| Open project in browser | `ddev launch`                                 |
| Stop project            | `ddev stop`                                   |
| Update project          | `ddev update`                                 |
| Init project            | `ddev init`                                   |
| Check quality           | `ddev quality`                                |
| Force update data       | `ddev dr crun import_dynamic_data --force`    |
| Mock predictions        | `ddev dr mockpred both`                       |
| Mock last result (2/1)  | `ddev dr mockpred last --matches=2 --lucky=1` |

## Disclaimer
This is a **fun project** – no financial advice here. And as for winning, well, *good luck*. 🎰

> [!IMPORTANT]
>**Jean-Piarre Foucault** is a work in progress, but what’s here is fully functional and already delivers *almost-beautiful* predictions. The journey to perfecting lottery insights is just beginning, and this project will keep evolving – expect continuous updates and improvements throughout 2026-2027. Stay tuned, because the best is yet to come! 🎉

## License
GPL-2.0-or-later, like Drupal itself – see [LICENSE.txt](LICENSE.txt).
