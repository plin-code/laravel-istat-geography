# Changelog

All notable changes to `laravel-istat-geography` will be documented in this file.

## v1.7.0 - GeographyUpdated event - 2026-12-03

### Features

- `geography:update` dispatches `PlinCode\IstatGeography\Events\GeographyUpdated` after its changes are committed, so an app can react to them: flag addresses of a suppressed municipality, keep the previous name of a renamed one, link a moved one. The event carries the `ComparisonResult`, the counts of records actually created, updated and soft deleted, and the ids of the created records by ISTAT code. It is not dispatched on `--dry-run`, on rollback, or when nothing changed. See "Reacting to changes" in the README. (#26, #33)

### Upgrading

- `GeographyUpdateService::applyNew()` and `applyModifications()` also return the ids of the created records under `created`. Code that only reads the existing keys is not affected.
- The shape of the event and of `ComparisonResult` is now documented as public API.

## v1.6.0 - Keep moved municipalities on update - 2026-12-03

### Fixes

- `geography:update` keeps the record of a municipality whose ISTAT code changes, for example when it moves to another province (Olbia: `104017` → `090047`). Before, the stored municipality was soft deleted and a new one created, so its id changed and every reference to it broke. Municipalities are now matched by `bel_code`, then by ISTAT code, then by name (or name and region for homonyms) for records stored without a `bel_code`. A moved municipality is reported as modified and keeps its id. (#24, #28)
- Moves are applied in an order that never hits the unique index on `istat_code`: chained moves and a new municipality reusing a freed code work in a single run. A move that cannot be applied (codes swapped between two municipalities, a target code held by a soft deleted row, a target province that does not exist) is skipped and shown as a warning instead of failing the whole update.
- `geography:import` and `geography:update` no longer overwrite a stored `bel_code` with an empty or malformed CSV value.

### Upgrading

- A municipality whose new ISTAT code is held by a soft deleted row keeps its current code and needs manual action. The update shows a warning for it.
- `ComparisonResult` exposes a new `skipped` list on each entity, and `GeographyUpdateService::applyModifications()` now also returns `added` and `warnings`. Code that only reads the existing keys is not affected.

Thanks to @rinodrummer for the fix.

## v1.5.1 - bel_code on geography:update - 2026-11-26

### Fixes

- `geography:update` now saves `bel_code` (the Belfiore/cadastral code) on new municipalities and fills it on existing ones. Before, municipalities created by an update had no code and were skipped by the CAP import. (#27)

### Upgrading

- `geography:update` now needs the `bel_code` column: run the `extend_municipalities_with_postal_codes` migration first.
- The first update on a database where `bel_code` is empty reports almost every municipality as modified (about 7,900 records). Later runs report only real changes.

Thanks to @rinodrummer for the fix.

## v1.5.0 - Boost guidelines and config fixes - 2026-10-02

### 🤖 Boost guidelines and config fixes

#### What's new

- AI guidelines for [Laravel Boost](https://github.com/laravel/boost) in `resources/boost/guidelines/core.blade.php`: models, tables, relations, `geography:*` commands and config keys, so an agent uses the package models instead of creating its own geography tables. `laravel/boost` is only suggested, never required. (#20)

#### Fixes

- The `tables` config now renames the tables. The base migration and the models use the configured names. Set them before running the migrations: changing them later does not rename existing tables. A `$table` defined on your own model still wins. (#21)
- Relations (`provinces()`, `region()`, `municipalities()`, `province()`) now return the classes configured under `models`, with unchanged foreign keys. (#21)
- `geography:download-cap --help` now shows the real default output, `storage/app/cap-boundaries.geojson`. The README import example uses the same path. (#21)
- README requirements now say Laravel 12 or 13. (#21)

#### Dependencies

- `guzzlehttp/guzzle` is no longer required. The package only uses Laravel's `Http` facade, so the app's Laravel install picks the Guzzle version (7 on Laravel 12, 7 or 8 on Laravel 13). (#22)

Defaults are unchanged, no new migration.

**Full Changelog**: https://github.com/plin-code/laravel-istat-geography/compare/v1.4.0...v1.5.0

## v1.4.0 - Municipality Coordinates Support - 2026-09-23

### 📍 Municipality Coordinates

This release adds optional latitude and longitude for every Italian municipality.

#### What's new

New fields on municipalities table

- `latitude` - decimal, nullable
- `longitude` - decimal, nullable

One point per municipality: the centroid, or a point on surface when the centroid falls outside the boundary. Coordinates are never overwritten by `geography:update`.

#### New Artisan commands

- `geography:import --coordinates` - imports ISTAT data and coordinates in one shot
- `geography:import --coordinates-only` - updates only coordinates on existing municipalities
- `geography:import --coordinates-file=<path>` - uses a local JSON file (plain or gzipped) instead of downloading
- `geography:download-coordinates` - downloads the coordinates dataset locally for offline use

#### New config

`coordinates.enabled` (`ISTAT_IMPORT_COORDINATES`) imports coordinates on every `geography:import`.

#### New migration

`extend_municipalities_with_coordinates`, run `php artisan migrate` to apply.

#### Recommended usage

```bash
# First time: import everything
php artisan geography:import --cap --coordinates

# Update only coordinates on existing data
php artisan geography:import --coordinates-only





```
#### Data source

Coordinates are computed from the ISTAT administrative boundaries (CC BY 4.0) sourced from [Zornade Data Downloads](https://zornade.com/data-downloads/). A huge thanks to [Zornade](https://github.com/zornade) for their incredible work in making Italian public data freely available as open data. 🙏

CAP and boundaries datasets are derived from OpenStreetMap and licensed under ODbL (© OpenStreetMap contributors).

## ISTAT Coordinates Data v1 - 2026-09-23

One point per Italian municipality (centroid, or point on surface when the centroid falls outside), keyed by ISTAT code. Computed from the ISTAT administrative boundaries, licensed under CC BY 4.0.

The dataset is sourced from https://zornade.com/data-downloads/ | awesome work by Zornade.

## v1.3.0 - Custom Database Connection Support - 2026-06-26

### 🔌 Custom Database Connection Support

This release lets you store ISTAT geographical data on a database connection of your choice, instead of the application default.

#### What's new

Models (Region, Province, Municipality) and the import, update, compare and CAP services now resolve their connection from configuration. You can point the whole package at a dedicated connection (a separate schema, a read replica, a different driver) without touching the rest of your app.

#### Configuration

Set the connection via the new config key or env variable:

```php
// config/istat-geography.php
'connection' => env('ISTAT_DB_CONNECTION', env('DB_CONNECTION')),







```
```dotenv
ISTAT_DB_CONNECTION=geography







```
#### Backward compatibility

Fully backward compatible. If you do not set a connection (including configs published before this option existed), the package falls back to the application default connection. No action needed on existing installs.

## v1.2.0 - CAP (Postal Code) Support - 2026-03-19

### 📮 CAP (Postal Code) Support

This release adds full postal code import support to laravel-istat-geography.

#### What's new

New fields on municipalities table

- `bel_code` - Codice Catastale, used to match municipalities with CAP data
- `postal_code` - primary postal code (CAP)
- `postal_codes` - range of postal codes for large municipalities (e.g. 00118-00199)

#### New Artisan commands

- `geography:import --cap` - imports ISTAT data and postal codes in one shot
- `geography:import --cap-only` - updates only CAP on existing municipalities
- `geography:import --cap-file=<path>` - uses a local JSON file instead of downloading
- `geography:download-cap` - downloads and decompresses the CAP GeoJSON locally for offline use

#### New migration

`extend_municipalities_with_postal_codes`, run `php artisan migrate` to apply.

#### Recommended usage

```bash
# First time: import everything
php artisan geography:import --cap --cap-file=cap-dataset.json

# Update only CAP on existing data
php artisan geography:import --cap-only --cap-file=cap-dataset.json








```
> The remote **GeoJSON** with geometries is ~464 MB. Using --cap-file with the preprocessed properties-only dataset (~3 MB) is strongly recommended.

#### Data source

Postal code data is sourced from [Zornade Data Downloads](https://zornade.com/data-downloads/). A huge thanks to [Zornade](https://github.com/zornade) for their incredible work in making Italian public data freely available as open data. 🙏

## ISTAT GeoJSON Full v1 - 2026-03-17

Full GeoJSON (RFC 7946) with municipality boundaries from OpenStreetMap. Includes polygon geometries for all Italian municipalities.

## ISTAT Properties Data v1 - 2026-03-17

Lightweight JSON with municipality properties only. No geometries included.

## v1.1.0 - Geography update command - 2026-02-28

### Added

- New `geography:update` Artisan command for incremental synchronization of geographical data with ISTAT
  
  - Adds new records (regions, provinces, municipalities) found in ISTAT data
  - Updates modified records (name changes, code changes, relationship changes)
  - Soft-deletes records no longer present in ISTAT data
  - `--dry-run` option to simulate changes without modifying the database
  - `--force` option to continue past non-critical errors
  - Progressive verbosity levels (`-v`, `-vv`, `-vvv`) for detailed output
  - Database transaction wrapping for atomic updates with automatic rollback on failure
  - Progress bar display during operations (with `-v`)
  
- New `GeographyCompareService` for comparing ISTAT CSV data against existing database records
  
  - Detects new, modified, and suppressed records across all entity types
  - Uses ISTAT codes as unique identifiers for comparison
  - Resolves foreign key relationships (region → province → municipality)
  - Ignores soft-deleted records during comparison
  - Daily CSV caching to avoid redundant downloads
  
- New `GeographyUpdateService` for applying detected changes to the database
  
  - Creates new records with proper parent-child relationship linking
  - Updates only ISTAT-sourced fields, preserving custom fields
  - Soft-deletes suppressed records without cascading to child entities
  - Supports ISTAT code-based lookup for newly created parent records
  
- New `ComparisonResult` and `EntityComparisonResult` value objects for structured comparison data
  
- New `istatFields()` static method on `Region`, `Province`, and `Municipality` models
  
  - Returns the list of fields that can be safely overwritten by the update command
  

## v1.0.1 - Readme review - 2025-08-07

Review typos in README file and add art.

## v1.0.0 - Initial Release - 2025-08-07

### 🎉 Initial Release

This is the first stable release of the Laravel ISTAT Geography package.

#### ✨ Features

- Import Italian geographical data from ISTAT (regions, provinces, municipalities)
- Automatic CSV download and caching (daily cache)
- Eloquent models with relationships
- Configurable table names and model classes
- Artisan command for easy data import
- Soft deletes support
- UUID primary keys

#### 🚀 Installation

```bash
composer require plin-code/laravel-istat-geography













```
#### 🔧 Configuration

Publish the configuration file:

```bash
php artisan vendor:publish --tag="istat-geography-config"













```
#### 📦 Usage

Import geographical data:

```bash
php artisan istat:geography:import













```
#### 🏠 Architecture

- **Models**: Region, Province, Municipality with proper relationships
- **Service**: GeographyImportService handles CSV processing and import
- **Command**: IstatGeographyCommand for CLI usage
- **Config**: Fully configurable via `config/istat-geography.php`
