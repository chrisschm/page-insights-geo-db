# page-insights-geo-db

Companion repository for [grav-plugin-page-insights](https://codeberg.org/chschmidt/grav-plugin-page-insights).
Its only job is running the plugin's own `RirStatsParser`/`CountryIndexBuilder` pipeline on a
schedule and publishing the result as a small, ready-to-use country index - so that individual
Page Insights installations can download that directly instead of each downloading and building
from the full ~54 MB raw RIR/NRO data themselves.

## Why this exists

Page Insights resolves visitor IP addresses to countries from a self-built index, sourced from the
public, daily-updated RIR delegated-stats data (RIPE NCC/ARIN/APNIC/LACNIC/AFRINIC via the NRO) -
never a third-party geolocation database, see the main plugin's `docs/ARCHITECTURE.md` for the full
background. Building that index locally on every individual site has two real costs:

- **Traffic:** the combined RIR snapshot is ~54 MB, with no compressed or incremental/delta
  download option offered by the source. Downloading that on every site, on a recurring schedule,
  adds up fast on traffic-limited shared hosting - and multiplies into repeated load on RIPE's own
  infrastructure across every Page Insights installation doing the same thing independently.
- **Memory:** parsing several hundred thousand individual RIR allocation records into PHP arrays
  needs a temporarily raised `memory_limit` (~512M) that a typical shared-hosting PHP-FPM worker
  may not tolerate.

Doing this once, centrally, on a CI runner with far more headroom than typical shared PHP hosting -
and then letting every site just download the small, finished result - removes both costs from the
individual site entirely.

## How it works

`.github/workflows/build-geo-db.yml` runs weekly (and on manual trigger):

1. Checks out this repo, plus `chrisschm/grav-plugin-page-insights`'s `classes/Geolocation/` (`main`
   branch, read-only) - **the actual parsing/building logic lives only in the plugin repo**; this
   repo never forks or duplicates it, so a future bugfix there is picked up automatically on the
   next scheduled run.
2. Runs `build/build-index.php`, which is a thin wrapper calling
   `CountryIndexBuilder::build()` unchanged.
3. Publishes `dist/geo-country-index.bin` as the asset of a single rolling `latest` GitHub Release
   (deleted and recreated each run, not accumulated) - so this repo's git history stays tiny
   forever, unlike the ~47 MB binary the main plugin repo used to commit directly (see its
   `docs/ARCHITECTURE.md` for that story).

The published index is in the `PIGC1` binary format documented in `CountryIndexBuilder.php`'s class
doc comment - country-code range lookups only, nothing else.

## Using this from Page Insights

This is the plugin's **default** geo database source as of the `geo_db_source_mode` config field -
most installations don't need to do anything. The relevant config fields (Settings → Geolocation):

- **Geo database source:** `Pre-built index (recommended)` (default) - fetches from this repo's
  rolling release.
- **Pre-built index URL:** leave empty to use this repo's `latest` release asset
  (`CountryIndexBuilder::DEFAULT_PREBUILT_URL`), or override with a fork/mirror of this repo.
- Switching to `Build from raw RIR data locally` bypasses this repo entirely and builds straight
  from RIPE/NRO on the site itself - the original, self-contained behavior, for anyone who'd rather
  not depend on this repo/CI pipeline as a middleman.

## Setup (for whoever is standing this repo up)

Hosted directly and only on GitHub (`github.com/chrisschm/page-insights-geo-db`) - deliberately
**not** mirrored from/to Codeberg, unlike the main plugin repo. A scheduled GitHub Actions workflow
only ever executes for a repository actually hosted on GitHub (Codeberg/Forgejo has its own,
separate Actions system and doesn't run `.github/workflows/*.yml` at all), so this repo has to live
there directly for the schedule to fire. Keeping the main plugin's source on Codeberg as the
authoritative host still matters; this repo is a small, single-purpose build/CI utility with no
actual project source in it, so there's no equivalent reason to route it through Codeberg too.

1. Push this repo's contents to a new, public GitHub repository at `chrisschm/page-insights-geo-db`
   (or wherever else - see step 4 if the location differs from the default).
2. Enable Actions for the repo (Settings → Actions → General), and make sure the default
   `GITHUB_TOKEN` has `contents: write` - already requested via the `permissions:` block in the
   workflow, but repo-level "Workflow permissions" (Settings → Actions → General → Workflow
   permissions) must allow at least "Read and write permissions" for that to actually take effect.
3. Trigger the workflow once manually (`Actions` tab → "Build geo country index" →
   "Run workflow") to verify it completes and creates the `latest` release before relying on the
   schedule.
4. If this repo doesn't live at `chrisschm/page-insights-geo-db` on GitHub, update
   `CountryIndexBuilder::DEFAULT_PREBUILT_URL` in the plugin repo (or just set the `Pre-built index
   URL` config field per-site) to point at wherever it actually ended up.

## License

Not yet set - add one before making this repo public (MIT, matching the main plugin repo, would be
the obvious consistent choice, but that's your call, not assumed here).
